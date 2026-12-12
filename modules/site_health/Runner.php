<?php
/**
 * Site health: gathering facts, running checks, keeping results, alerting.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth;

use Tuonetti\WPEdits\Alerts;
use Tuonetti\WPEdits\Environment;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Overlaps;
use Tuonetti\WPEdits\Signer;

/**
 * Cheap checks can run on the Site Health screen; the full run, with requests to
 * the site, runs only from the daily event, "Check now" or WP-CLI.
 *
 * PHP facts (version, limits, extensions) are read in a web request, because
 * WP-CLI and server cron run a different PHP with other settings. WP-CLI uses
 * the facts the last web request saw, and asks the site for fresh ones when it can.
 */
final class Runner {

	public const OPTION     = 'wpe_tuo_health';
	public const PHP_OPTION = 'wpe_tuo_health_php';
	public const EVENT      = 'wpe_tuo_health_run';
	public const FACTS_ARG  = 'wpe_tuo_facts';

	private const CHECKS = array(
		Checks\PhpEol::class,
		Checks\PhpMemory::class,
		Checks\PhpTime::class,
		Checks\PhpUpload::class,
		Checks\PhpOpcache::class,
		Checks\PhpImage::class,
		Checks\PhpExtensions::class,
		Checks\PhpDisplayErrors::class,
		Checks\DbVersion::class,
		Checks\DbCharset::class,
		Checks\Ttfb::class,
		Checks\HttpFeatures::class,
		Checks\Certificate::class,
		Checks\Cron::class,
		Checks\Disk::class,
		Checks\Email::class,
		Checks\ExposureDebugLog::class,
		Checks\ExposureUploadsListing::class,
		Checks\ExposureXmlrpc::class,
		Checks\ExposureAdminUser::class,
		Checks\ExposureFileEditor::class,
		Checks\ExposurePhpInUploads::class,
	);

	private const RECOMMENDED_EXTENSIONS = array( 'intl', 'sodium', 'zip', 'exif' );

	/** Rules in .htaccess that stop PHP from running in a folder. */
	private const PHP_BLOCK_RULES = '/php_(?:admin_)?flag\s+engine\s+off|RemoveHandler\s[^\n]*\.php|RemoveType\s[^\n]*\.php|SetHandler\s+none|<Files(?:Match)?[^>]*php[^>]*>[^<]*(?:deny\s+from\s+all|Require\s+all\s+denied)/i';

	/**
	 * Every check, in the order they are shown.
	 *
	 * @return list<Check>
	 */
	public static function checks(): array {
		return array_map( static fn( string $class_name ): Check => new $class_name(), self::CHECKS );
	}

	/**
	 * @param string $id Check id.
	 */
	public static function check( string $id ): ?Check {
		foreach ( self::checks() as $check ) {
			if ( $check->id() === $id ) {
				return $check;
			}
		}
		return null;
	}

	/**
	 * Run one check and add advice to a problem.
	 *
	 * @param Check                $check Check.
	 * @param array<string, mixed> $env   Facts.
	 */
	public static function run_check( Check $check, array $env ): Result {
		$result = $check->run( $env );
		return $result->is_problem() ? $result->with_actions( Advice::for( $check->id(), $env ) ) : $result;
	}

	/**
	 * Every local fact the checks read. No requests.
	 *
	 * @return array<string, mixed>
	 */
	public static function env(): array {
		$env = Environment::get();

		$env['hosted']      = 'yes' === ( Options::settings( 'site_health' )['hosted_by_tuonetti'] ?? '' );
		$env['env_type']    = wp_get_environment_type();
		$env['now']         = time();
		$env['php']         = self::php_facts();
		$env['db']          = self::db_facts();
		$env['cron']        = self::cron_facts();
		$env['disk']        = self::disk_facts();
		$env['smtp']        = array_values( Overlaps::active( 'smtp' ) );
		$env['admin_user']  = false !== username_exists( 'admin' );
		$env['file_editor'] = self::file_editor_on();
		$env['uploads_php'] = self::uploads_php( is_string( $env['server'] ?? null ) ? $env['server'] : 'other' );
		$env['xmlrpc_off']  = self::module_on( 'hardening' ) && 'off' === self::module_setting( 'hardening', 'xmlrpc', 'off' );
		return $env;
	}

	/**
	 * The checks that need no requests.
	 *
	 * @return list<Result>
	 */
	public static function run_cheap(): array {
		$env = self::env();
		$out = array();
		foreach ( self::checks() as $check ) {
			if ( ! $check->network() ) {
				$out[] = self::run_check( $check, $env );
			}
		}
		return $out;
	}

	/**
	 * Cheap checks now, network checks as last stored: what the Site Health screen and WP-CLI show.
	 *
	 * @param array<string, mixed>|null $env Facts, when already gathered.
	 * @return list<Result>
	 */
	public static function results_now( ?array $env = null ): array {
		$env    = $env ?? self::env();
		$stored = self::stored_results();
		$out    = array();
		foreach ( self::checks() as $check ) {
			$out[] = $check->network() ? ( $stored[ $check->id() ] ?? $check->run( $env ) ) : self::run_check( $check, $env );
		}
		return $out;
	}

	/**
	 * Everything, including requests to the site. The daily event, "Check now" and
	 * `wp wp-edits health --refresh` run it; never a page view.
	 *
	 * @return list<Result>
	 */
	public static function run_all(): array {
		$host = Environment::refresh();
		if ( 'cli' === PHP_SAPI && 'ok' === ( $host['loopback'] ?? null ) ) {
			self::ask_for_php_facts();
		}
		$env        = self::env();
		$env['net'] = Probe::collect( $env );
		if ( array() === $env['net'] ) {
			unset( $env['net'] );
		}
		$results = array();
		foreach ( self::checks() as $check ) {
			$results[] = self::run_check( $check, $env );
		}
		self::store( $results );
		return $results;
	}

	/**
	 * What the last full run stored.
	 *
	 * @return array{checked_at: int, results: array<string, array<string, mixed>>, alerted: list<string>}
	 */
	public static function stored(): array {
		$stored = get_option( self::OPTION );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'checked_at' => is_int( $stored['checked_at'] ?? null ) ? $stored['checked_at'] : 0,
			'results'    => is_array( $stored['results'] ?? null ) ? $stored['results'] : array(),
			'alerted'    => is_array( $stored['alerted'] ?? null ) ? array_values( array_filter( $stored['alerted'], 'is_string' ) ) : array(),
		);
	}

	/**
	 * @return array<string, Result> Check id => result.
	 */
	public static function stored_results(): array {
		$out = array();
		foreach ( self::stored()['results'] as $data ) {
			$result = Result::from_array( $data );
			if ( null !== $result ) {
				$out[ $result->id ] = $result;
			}
		}
		return $out;
	}

	/**
	 * PHP facts for the checks: this request's own in a web request, the last
	 * stored ones in WP-CLI, or null when WP-CLI has none.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function php_facts(): ?array {
		if ( 'cli' !== PHP_SAPI ) {
			return self::capture_php();
		}
		wp_cache_delete( self::PHP_OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$stored = get_option( self::PHP_OPTION );
		return is_array( $stored ) && is_string( $stored['version'] ?? null ) ? $stored : null;
	}

	/**
	 * Read this request's PHP facts and keep them for WP-CLI.
	 *
	 * @return array<string, mixed>
	 */
	public static function capture_php(): array {
		$facts  = array(
			'version'             => PHP_VERSION,
			'sapi'                => PHP_SAPI,
			'memory_limit'        => self::memory_limit(),
			'max_execution_time'  => (int) ini_get( 'max_execution_time' ),
			'upload_max_filesize' => (string) ini_get( 'upload_max_filesize' ),
			'post_max_size'       => (string) ini_get( 'post_max_size' ),
			'display_errors'      => (string) ini_get( 'display_errors' ),
			'opcache'             => extension_loaded( 'Zend OPcache' ) && filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN ),
			'webp'                => wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ),
			'avif'                => wp_image_editor_supports( array( 'mime_type' => 'image/avif' ) ),
			'missing_extensions'  => array_values( array_filter( self::RECOMMENDED_EXTENSIONS, static fn( string $name ): bool => ! extension_loaded( $name ) ) ),
		);
		$stored = get_option( self::PHP_OPTION );
		$same   = is_array( $stored ) && array_diff_key( $stored, array( 'at' => 0 ) ) === $facts && ( $stored['at'] ?? 0 ) > time() - DAY_IN_SECONDS;
		if ( $same ) {
			return $stored;
		}
		$facts['at'] = time();
		update_option( self::PHP_OPTION, $facts, false );
		return $facts;
	}

	/**
	 * Answer a signed request from WP-CLI on this site: save the web server's PHP facts.
	 */
	public static function facts_request(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a signed token, verified here.
		$token = isset( $_GET[ self::FACTS_ARG ] ) ? wp_unslash( $_GET[ self::FACTS_ARG ] ) : null;
		if ( ! is_string( $token ) || ! Signer::verify( 'health_facts', 'home', $token ) ) {
			return;
		}
		self::capture_php();
		nocache_headers();
		status_header( 204 );
		exit;
	}

	/**
	 * Hook the daily run and schedule it once.
	 */
	public static function schedule(): void {
		if ( false === wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::EVENT );
		}
	}

	/**
	 * "Check now": keep this request's PHP facts and run everything in the background soon.
	 */
	public static function check_now(): void {
		self::capture_php();
		wp_schedule_single_event( time(), self::EVENT );
	}

	/**
	 * When the module is turned on.
	 *
	 * @param array<string, mixed> $settings Settings (unused).
	 */
	public static function install( array $settings = array() ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the catalogue passes settings.
		self::schedule();
	}

	/**
	 * When the module is turned off: forget results and stop the daily run.
	 *
	 * @param array<string, mixed> $settings Settings (unused).
	 */
	public static function uninstall( array $settings = array() ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the catalogue passes settings.
		wp_clear_scheduled_hook( self::EVENT );
		delete_option( self::OPTION );
		delete_option( self::PHP_OPTION );
	}

	/**
	 * Store results; alert once for each check that turned critical, and forget the alert once it is good.
	 *
	 * @param list<Result> $results Results.
	 */
	private static function store( array $results ): void {
		$alerted = self::stored()['alerted'];
		$data    = array();
		foreach ( $results as $result ) {
			$data[ $result->id ] = $result->to_array();
			if ( 'critical' === $result->status && ! in_array( $result->id, $alerted, true ) ) {
				Alerts::notify(
					'health_critical',
					array(
						'check' => $result->id,
						'found' => $result->label,
					)
				);
				$alerted[] = $result->id;
			} elseif ( 'good' === $result->status ) {
				$alerted = array_values( array_diff( $alerted, array( $result->id ) ) );
			}
		}
		update_option(
			self::OPTION,
			array(
				'checked_at' => time(),
				'results'    => $data,
				'alerted'    => $alerted,
			),
			false
		);
	}

	/**
	 * Ask the web server for its PHP facts with a signed, short-lived request.
	 */
	private static function ask_for_php_facts(): void {
		wp_remote_get(
			add_query_arg( self::FACTS_ARG, Signer::sign( 'health_facts', 'home', time() + 60 ), home_url( '/' ) ),
			array(
				'timeout'             => 10,
				'redirection'         => 3,
				'limit_response_size' => 1024,
			)
		);
	}

	/**
	 * The memory limit front-end requests get: WordPress raises it later on admin screens.
	 */
	private static function memory_limit(): string {
		if ( class_exists( 'WP_Site_Health', false ) ) {
			$limit = \WP_Site_Health::get_instance()->php_memory_limit;
			if ( is_string( $limit ) && '' !== $limit ) {
				return $limit;
			}
		}
		return (string) ini_get( 'memory_limit' );
	}

	/**
	 * Database server, version, tables that are not utf8mb4 and the largest tables.
	 *
	 * @return array{server: string|null, version: string|null, not_utf8mb4: list<string>|null, largest: list<array{0: string, 1: int}>|null}
	 */
	private static function db_facts(): array {
		global $wpdb;
		$facts = array(
			'server'      => null,
			'version'     => null,
			'not_utf8mb4' => null,
			'largest'     => null,
		);
		if ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) {
			return $facts;
		}
		$info             = (string) $wpdb->db_server_info();
		$facts['server']  = false !== stripos( $info, 'mariadb' ) ? 'mariadb' : 'mysql';
		$info             = (string) preg_replace( '/^5\.5\.5-/', '', $info );
		$facts['version'] = 1 === preg_match( '/^(\d+)\.(\d+)/', $info, $parts ) ? $parts[1] . '.' . $parts[2] : null;

		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- information_schema has no API and the result is cached by the daily run.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT TABLE_NAME AS name, TABLE_COLLATION AS collation, DATA_LENGTH + INDEX_LENGTH AS size FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME LIKE %s', DB_NAME, $wpdb->esc_like( $wpdb->base_prefix ) . '%' ), ARRAY_A );
		$wpdb->suppress_errors( $suppress );
		if ( ! is_array( $rows ) || array() === $rows ) {
			return $facts;
		}
		$not  = array();
		$size = array();
		foreach ( $rows as $row ) {
			$name = (string) ( $row['name'] ?? '' );
			if ( '' !== (string) ( $row['collation'] ?? '' ) && ! str_starts_with( (string) $row['collation'], 'utf8mb4' ) ) {
				$not[] = $name;
			}
			$size[ $name ] = (int) ( $row['size'] ?? 0 );
		}
		arsort( $size );
		$facts['not_utf8mb4'] = $not;
		$facts['largest']     = array();
		foreach ( array_slice( $size, 0, 5, true ) as $name => $bytes ) {
			$facts['largest'][] = array( (string) $name, $bytes );
		}
		return $facts;
	}

	/**
	 * Whether visits trigger WordPress's scheduled tasks, and how late the oldest one is.
	 *
	 * @return array{visitor: bool, overdue: int}
	 */
	private static function cron_facts(): array {
		$crons  = _get_cron_array();
		$oldest = array() !== $crons ? min( array_map( 'intval', array_keys( $crons ) ) ) : null;
		return array(
			'visitor' => ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
			'overdue' => null === $oldest ? 0 : max( 0, time() - $oldest ),
		);
	}

	/**
	 * Free and total disk space where WordPress lives, and whether uploads can be written.
	 *
	 * @return array{free: float|null, total: float|null, uploads_writable: bool}
	 */
	private static function disk_facts(): array {
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged -- hosts that forbid these answer with a warning; unknown is the answer.
		$free  = function_exists( 'disk_free_space' ) ? @disk_free_space( ABSPATH ) : false;
		$total = function_exists( 'disk_total_space' ) ? @disk_total_space( ABSPATH ) : false;
		// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged
		$base = (string) wp_get_upload_dir()['basedir'];
		return array(
			'free'             => false === $free ? null : (float) $free,
			'total'            => false === $total ? null : (float) $total,
			'uploads_writable' => wp_is_writable( is_dir( $base ) ? $base : WP_CONTENT_DIR ),
		);
	}

	/**
	 * Whether administrators can edit theme and plugin files from the browser.
	 */
	private static function file_editor_on(): bool {
		if ( ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
			return false;
		}
		return ! ( self::module_on( 'hardening' ) && ! empty( self::module_setting( 'hardening', 'no_file_editor', false ) ) );
	}

	/**
	 * Whether PHP is stopped in uploads by .htaccess rules: blocked, open, or unknown when the server does not read .htaccess.
	 *
	 * @param string $server Web server from Environment.
	 */
	private static function uploads_php( string $server ): string {
		if ( ! in_array( $server, array( 'apache', 'litespeed' ), true ) ) {
			return 'unknown';
		}
		$base  = (string) wp_get_upload_dir()['basedir'];
		$rules = array( $base . '/.htaccess', ABSPATH . '.htaccess' );
		foreach ( $rules as $file ) {
			if ( ! is_readable( $file ) ) {
				continue;
			}
			$text = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
			if ( $file === $rules[0] && 1 === preg_match( self::PHP_BLOCK_RULES, $text ) ) {
				return 'blocked';
			}
			if ( $file === $rules[1] && 1 === preg_match( '#uploads/[^\n]*\\\\?\.php[^\n]*\[[^\]\n]*F#i', $text ) ) {
				return 'blocked';
			}
		}
		return 'open';
	}

	/**
	 * @param string $id Module id.
	 */
	private static function module_on( string $id ): bool {
		return Options::is_on( $id ) && ! Options::killed( $id );
	}

	/**
	 * @param string $id       Module id.
	 * @param string $key      Setting.
	 * @param mixed  $fallback Value when unset.
	 */
	private static function module_setting( string $id, string $key, mixed $fallback ): mixed {
		return Options::settings( $id )[ $key ] ?? $fallback;
	}
}
