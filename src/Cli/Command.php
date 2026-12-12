<?php
/**
 * WP-CLI commands: wp wp-edits ...
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Cli;

use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Modules\LoginProtection\Store;
use Tuonetti\WPEdits\Modules\SiteHealth\Result;
use Tuonetti\WPEdits\Modules\SiteHealth\Runner;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Upgrade;

/**
 * Turn modules on and off and read, change, export and import settings from
 * the command line. Changes go through the same checks as the settings page;
 * the actor is 0 (server access). Secrets are never printed.
 */
final class Command {

	/** Command name => method. Later commands are added here. */
	private const COMMANDS = array(
		'wp-edits module list'        => 'module_list',
		'wp-edits module on'          => 'module_on',
		'wp-edits module off'         => 'module_off',
		'wp-edits settings get'       => 'settings_get',
		'wp-edits settings set'       => 'settings_set',
		'wp-edits settings export'    => 'settings_export',
		'wp-edits settings import'    => 'settings_import',
		'wp-edits login unlock'       => 'login_unlock',
		'wp-edits upgrade restore-1x' => 'upgrade_restore_1x',
		'wp-edits health'             => 'health',
	);

	/** What a secret that has a value looks like in output. */
	private const MASK = '(set)';

	/**
	 * Register the commands. Called only under WP-CLI.
	 */
	public static function register(): void {
		$command = new self();
		foreach ( self::COMMANDS as $name => $method ) {
			\WP_CLI::add_command( $name, array( $command, $method ) );
		}
	}

	/**
	 * List the modules and whether each is on.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp wp-edits module list
	 *
	 * @param list<string>         $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function module_list( array $args, array $assoc ): void {
		$rows = array();
		foreach ( ModuleIndex::all() as $id => $entry ) {
			$catalog = Settings::catalogue( $id );
			$status  = Options::is_on( $id ) ? 'on' : 'off';
			if ( 'on' === $status && Options::killed( $id ) ) {
				$status = 'on (disabled by WPE_TUO_DISABLE_MODULES)';
			}
			$rows[] = array(
				'id'     => $id,
				'group'  => $entry['group'],
				'status' => $status,
				'title'  => (string) ( $catalog['title'] ?? $id ),
			);
		}
		\WP_CLI\Utils\format_items( self::format( $assoc ), $rows, array( 'id', 'group', 'status', 'title' ) );
	}

	/**
	 * Turn a module on, optionally changing its settings.
	 *
	 * Give settings as --<key>=<value>, with any setting key.
	 * Lists take commas or JSON; maps take "key=1,other=2" or JSON.
	 * For a key that WP-CLI itself uses, like url, use settings set.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Module id, from `wp wp-edits module list`.
	 *
	 * [--<field>=<value>]
	 * : A setting of the module.
	 *
	 * [--yes]
	 * : Confirm turning on a module whose risk is shown.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wp-edits module on feeds_off --mode=redirect
	 *
	 * @param list<string>         $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function module_on( array $args, array $assoc ): void {
		$id        = (string) ( $args[0] ?? '' );
		$confirmed = ! empty( $assoc['yes'] );
		unset( $assoc['yes'] );
		$catalog = $this->catalogue_or_exit( $id );
		$input   = array();
		foreach ( $assoc as $key => $raw ) {
			$input[ $key ] = self::parse( (array) ( $catalog['settings'][ $key ] ?? array() ), $raw );
		}
		$this->done( Settings::save_module( $id, true, $input, 0, $confirmed ), $catalog );
		\WP_CLI::success( sprintf( '%s is on.', $id ) );
	}

	/**
	 * Turn a module off. Its settings are kept.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Module id.
	 *
	 * @param list<string>         $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function module_off( array $args, array $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI passes both.
		$id      = (string) ( $args[0] ?? '' );
		$catalog = $this->catalogue_or_exit( $id );
		$this->done( Settings::save_module( $id, false, array(), 0 ), $catalog );
		\WP_CLI::success( sprintf( '%s is off.', $id ) );
	}

	/**
	 * Show a module's settings. Secrets show as "(set)" when they have a value.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Module id.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * @param list<string>         $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function settings_get( array $args, array $assoc ): void {
		$id    = (string) ( $args[0] ?? '' );
		$entry = ModuleIndex::get( $id );
		$this->catalogue_or_exit( $id );
		$settings = Options::settings( $id );
		foreach ( (array) ( $entry['secrets'] ?? array() ) as $secret ) {
			if ( array_key_exists( $secret, $settings ) ) {
				$settings[ $secret ] = '' === $settings[ $secret ] || null === $settings[ $secret ] ? '' : self::MASK;
			}
		}
		if ( 'json' === self::format( $assoc ) ) {
			\WP_CLI::line( (string) wp_json_encode( $settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}
		$rows = array();
		foreach ( $settings as $key => $value ) {
			$rows[] = array(
				'key'   => $key,
				'value' => is_scalar( $value ) ? ( is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value ) : (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'key', 'value' ) );
	}

	/**
	 * Change one setting. The module stays on or off as it is.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Module id.
	 *
	 * <key>
	 * : Setting key, from `wp wp-edits settings get <id>`.
	 *
	 * <value>
	 * : New value. Lists take commas or JSON; yes/no for switches.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wp-edits settings set db_cleanup keep_revisions 10
	 *
	 * @param list<string>         $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function settings_set( array $args, array $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI passes both.
		$id      = (string) ( $args[0] ?? '' );
		$key     = (string) ( $args[1] ?? '' );
		$catalog = $this->catalogue_or_exit( $id );
		$value   = self::parse( (array) ( $catalog['settings'][ $key ] ?? array() ), $args[2] ?? '' );
		$this->done( Settings::save_module( $id, Options::is_on( $id ), array( $key => $value ), 0 ), $catalog );
		\WP_CLI::success( sprintf( 'Saved %s for %s.', $key, $id ) );
	}

	/**
	 * Print or save the modules and settings, without secrets, for another site.
	 *
	 * ## OPTIONS
	 *
	 * [--file=<path>]
	 * : Write to this file instead of printing.
	 *
	 * @param list<string>         $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function settings_export( array $args, array $assoc ): void {
		$json = (string) wp_json_encode( Settings::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
		$file = isset( $assoc['file'] ) ? (string) $assoc['file'] : '';
		if ( '' === $file ) {
			\WP_CLI::line( rtrim( $json ) );
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP-CLI writes a local file the operator named.
		if ( false === file_put_contents( $file, $json ) ) {
			\WP_CLI::error( sprintf( 'Could not write %s.', $file ) );
		}
		\WP_CLI::success( sprintf( 'Exported to %s.', $file ) );
	}

	/**
	 * Apply an export file: listed modules on, the rest off. Secrets stay as they are.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : An export file from `wp wp-edits settings export` or the Tools tab.
	 *
	 * [--yes]
	 * : Confirm turning on modules whose risk is shown.
	 *
	 * @param list<string>         $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function settings_import( array $args, array $assoc ): void {
		$file = (string) ( $args[0] ?? '' );
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			\WP_CLI::error( sprintf( 'Cannot read %s.', $file ) );
		}
		if ( (int) filesize( $file ) > Settings::IMPORT_MAX_BYTES ) {
			\WP_CLI::error( sprintf( 'The file is larger than %d KB; an export is far smaller.', Settings::IMPORT_MAX_BYTES / 1024 ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file named by the operator.
		$result = Settings::import_json( (string) file_get_contents( $file ), 0, ! empty( $assoc['yes'] ) );
		$this->done( $result, null );
		\WP_CLI::success( sprintf( 'Imported %s.', $file ) );
	}

	/**
	 * Turn a command-line string into the value a setting's type expects.
	 * Types::validate() still checks the result.
	 *
	 * @param array<string, mixed> $field Catalogue field, or empty for an unknown key.
	 * @param mixed                $raw   Value from WP-CLI (string, or true for a bare flag).
	 */
	public static function parse( array $field, mixed $raw ): mixed {
		if ( ! is_string( $raw ) ) {
			return $raw;
		}
		$type = (string) ( $field['type'] ?? '' );
		switch ( $type ) {
			case 'bool':
				$word = strtolower( trim( $raw ) );
				if ( in_array( $word, array( '1', 'yes', 'on', 'true' ), true ) ) {
					return true;
				}
				return in_array( $word, array( '0', 'no', 'off', 'false' ), true ) ? false : $raw;
			case 'int':
				return trim( $raw );
			case 'strings':
			case 'email_list':
			case 'roles':
			case 'users':
				if ( str_starts_with( ltrim( $raw ), '[' ) ) {
					return json_decode( $raw, true );
				}
				return array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ), static fn( $item ) => '' !== $item ) );
			case 'int_map':
				if ( str_starts_with( ltrim( $raw ), '{' ) ) {
					return json_decode( $raw, true );
				}
				$map = array();
				foreach ( array_filter( array_map( 'trim', explode( ',', $raw ) ), static fn( $pair ) => '' !== $pair ) as $pair ) {
					$parts                    = explode( '=', $pair, 2 );
					$map[ trim( $parts[0] ) ] = trim( $parts[1] ?? '' );
				}
				return $map;
			default:
				return $raw;
		}
	}

	/**
	 * Unlock an address or account that login protection holds back.
	 *
	 * ## OPTIONS
	 *
	 * [<ip-or-user>]
	 * : An IP address, or a user name or email address.
	 *
	 * [--all]
	 * : Unlock every address and account.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wp-edits login unlock 203.0.113.7
	 *     wp wp-edits login unlock --all
	 *
	 * @param list<string>         $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function login_unlock( array $args, array $assoc ): void {
		if ( false === get_option( Store::VERSION_OPTION ) ) {
			\WP_CLI::success( 'Nothing is locked: login protection has never been on.' );
			return;
		}
		if ( ! empty( $assoc['all'] ) ) {
			\WP_CLI::success( sprintf( 'Unlocked everything (%d rows removed).', Store::delete_all() ) );
			return;
		}
		$who = (string) ( $args[0] ?? '' );
		if ( '' === $who ) {
			\WP_CLI::error( 'Name an IP address or a user, or use --all.' );
		}
		if ( false !== filter_var( $who, FILTER_VALIDATE_IP ) ) {
			Store::delete( 'ip', $who );
			\WP_CLI::success( sprintf( 'Unlocked %s.', $who ) );
			return;
		}
		$user = get_user_by( 'login', $who );
		$user = $user instanceof \WP_User ? $user : get_user_by( 'email', $who );
		if ( ! $user instanceof \WP_User ) {
			\WP_CLI::error( sprintf( 'No such IP address or user: %s', $who ) );
		}
		Store::delete( 'user', (string) $user->ID );
		\WP_CLI::success( sprintf( 'Unlocked user %s.', $user->user_login ) );
	}

	/**
	 * A module's catalogue, or an error exit for an unknown id.
	 *
	 * @param string $id Module id.
	 * @return array<string, mixed>
	 */
	private function catalogue_or_exit( string $id ): array {
		$catalog = '' === $id ? null : Settings::catalogue( $id );
		if ( null === $catalog ) {
			\WP_CLI::error( sprintf( 'Unknown module %s. See wp wp-edits module list.', '' === $id ? '""' : $id ) );
		}
		return (array) $catalog;
	}

	/**
	 * Exit with the error's message, or return when the change went through.
	 *
	 * @param true|\WP_Error            $result  What Settings returned.
	 * @param array<string, mixed>|null $catalog The module's catalogue, when one module changed.
	 */
	private function done( bool|\WP_Error $result, ?array $catalog ): void {
		if ( ! is_wp_error( $result ) ) {
			return;
		}
		$message = $result->get_error_message();
		if ( 'wpe_tuo_needs_confirmation' === $result->get_error_code() ) {
			$data    = (array) $result->get_error_data();
			$risk    = (string) ( $data['risk'] ?? $catalog['risk'] ?? '' );
			$message = trim( $message . ' ' . $risk ) . ' Run again with --yes to confirm.';
		}
		\WP_CLI::error( $message );
	}

	/**
	 * The --format value.
	 *
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	private static function format( array $assoc ): string {
		return isset( $assoc['format'] ) && is_string( $assoc['format'] ) ? $assoc['format'] : 'table';
	}

	/**
	 * Put the 1.x settings back, kept when the site moved to 2.0, before going back to 1.1.0.
	 *
	 * Install 1.1.0 right after this: the next page load with 2.0 maps the settings again.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wp-edits upgrade restore-1x
	 *
	 * @param list<string>         $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function upgrade_restore_1x( array $args, array $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI passes both.
		unset( $args );
		$result = Upgrade::restore_1x();
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}
		\WP_CLI::success( 'The 1.x settings are back and the version is 1.1.0. Install WP-Edits 1.1.0 now; with 2.0 the next page load maps them again.' );
	}

	/**
	 * Print the hosting checks, or set the "Hosted by Tuonetti" switch.
	 *
	 * Without --refresh, the cheap checks run now and the network checks show the
	 * last daily run. PHP settings come from the web server, not from WP-CLI's PHP.
	 *
	 * ## OPTIONS
	 *
	 * [<action>]
	 * : Leave out to print the results; "hosted" to set the Hosted by Tuonetti switch.
	 *
	 * [<value>]
	 * : With "hosted": on or off.
	 *
	 * [--refresh]
	 * : Run every check now, including the requests to the site.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp wp-edits health
	 *     wp wp-edits health --refresh --format=json
	 *     wp wp-edits health hosted on
	 *
	 * @param list<string>         $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function health( array $args, array $assoc ): void {
		$action = (string) ( $args[0] ?? '' );
		if ( 'hosted' === $action ) {
			$value = strtolower( (string) ( $args[1] ?? '' ) );
			if ( ! in_array( $value, array( 'on', 'off' ), true ) ) {
				\WP_CLI::error( 'Say on or off: wp wp-edits health hosted on' );
			}
			$this->done( Settings::save_module( 'site_health', Options::is_on( 'site_health' ), array( 'hosted_by_tuonetti' => 'on' === $value ? 'yes' : 'no' ), 0 ), Settings::catalogue( 'site_health' ) );
			\WP_CLI::success( sprintf( 'Hosted by Tuonetti is %s.', $value ) );
			return;
		}
		if ( '' !== $action ) {
			\WP_CLI::error( sprintf( 'Unknown action %s. Leave it out, or use hosted on|off.', $action ) );
		}
		$results = ! empty( $assoc['refresh'] ) ? Runner::run_all() : Runner::results_now();
		$rows    = array_map( static fn( Result $result ): array => $result->to_array(), $results );
		if ( 'json' === self::format( $assoc ) ) {
			\WP_CLI::line( (string) wp_json_encode( $rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'status', 'label', 'actions' ) );
		$checked = Runner::stored()['checked_at'];
		\WP_CLI::line( 0 === $checked ? 'Last full check: never. Run with --refresh.' : sprintf( 'Last full check: %s UTC.', gmdate( 'Y-m-d H:i', $checked ) ) );
	}
}
