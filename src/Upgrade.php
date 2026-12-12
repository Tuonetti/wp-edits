<?php
/**
 * One-time data changes after an update, and the defaults of a fresh install.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Runs once per version, on the first request after an update. A 1.x option is
 * kept as a non-autoloaded backup before it is replaced, so the update can be undone.
 */
final class Upgrade {

	/** The last version whose changes have run (1.1.0 used the same option). */
	public const VERSION_OPTION = 'wpe_tuo_db_version';

	/** The 1.x option as it was before the 2.0 mapping. */
	public const BACKUP_OPTION = 'wpe_tuo_options_1x';

	/** Modules on after a fresh install and after the upgrade from 1.x. */
	public const DEFAULT_ON = array( 'admin_branding', 'site_health' );

	/** Coming Soon access key that versions before 1.1.0 used by default. */
	private const OLD_DEFAULT_ACCESS_KEY = 'tuonetti-dev';

	/** Dashboard widgets 1.1.0 could remove that the 2.0 list still has, in its order. */
	private const WIDGETS = array( 'dashboard_right_now', 'dashboard_activity', 'dashboard_quick_press', 'dashboard_primary', 'dashboard_recent_drafts' );

	/** 1.1.0 remove_bloat tick => 2.0 frontend_cleanup setting. */
	private const BLOAT = array(
		'emojis'           => 'emojis',
		'embeds'           => 'embeds',
		'rsd'              => 'rsd',
		'wlw'              => 'wlw',
		'shortlink'        => 'shortlink',
		'rest_output_link' => 'rest_link',
		'feed_links'       => 'feed_links',
		'adjacent_posts'   => 'adjacent_posts',
		'generator'        => 'generators',
	);

	/**
	 * Run the changes the stored version has not had yet.
	 */
	public static function maybe_upgrade(): void {
		$version = get_option( self::VERSION_OPTION );
		$stored  = get_option( Options::KEY );
		if ( false === $version && false === $stored ) {
			Options::write(
				array(
					'modules'  => array_fill_keys( self::DEFAULT_ON, true ),
					'settings' => array(),
				)
			);
			update_option( self::VERSION_OPTION, WPE_TUO_VERSION, true );
			return;
		}
		$version = is_string( $version ) ? $version : '0';
		if ( version_compare( $version, '1.1.0', '<' ) && self::is_1x( $stored ) ) {
			self::to_1_1_0();
		}
		if ( version_compare( $version, '2.0.0-dev', '<' ) ) {
			$old = get_option( Options::KEY );
			if ( self::is_1x( $old ) ) {
				$old = is_array( $old ) ? $old : array( 'raw' => $old );
				update_option( self::BACKUP_OPTION, $old, false );
				Options::write( self::map_1x( $old ) );
			}
		}
		update_option( self::VERSION_OPTION, WPE_TUO_VERSION, true );
	}

	/**
	 * Put the 1.x option back and mark the version as 1.1.0, before going back to 1.1.0.
	 * The next page load with 2.0 maps it again.
	 *
	 * @return true|\WP_Error
	 */
	public static function restore_1x(): bool|\WP_Error {
		$backup = get_option( self::BACKUP_OPTION );
		if ( ! is_array( $backup ) ) {
			return new \WP_Error( 'wpe_tuo_no_backup', __( 'There is no 1.x backup on this site.', 'wpe-tuo' ) );
		}
		update_option( Options::KEY, $backup, true );
		update_option( self::VERSION_OPTION, '1.1.0', true );
		return true;
	}

	/**
	 * The 2.0 option for a 1.1.0 option. Pure apart from reading the registered roles.
	 * Every setting of a module it turns on is written out; a module is on only when the
	 * 1.1.0 feature it comes from was on.
	 *
	 * @param array<mixed>      $old   The 1.1.0 option, any shape.
	 * @param list<string>|null $roles Registered role ids; read from WordPress when null.
	 * @return array{modules: array<string, true>, settings: array<string, array<string, mixed>>}
	 */
	public static function map_1x( array $old, ?array $roles = null ): array {
		$on  = static fn( string $id ): bool => self::flag( self::section( $old, 'features' )[ $id ] ?? 0 );
		$set = static fn( string $id ): array => self::section( self::section( $old, 'feature_settings' ), $id );
		$out = array(
			'modules'  => array(),
			'settings' => array(),
		);

		// Coming soon: also written when off, so the access link keeps working if it is turned on again.
		$coming = $set( 'coming_soon' );
		if ( $on( 'coming_soon' ) || array() !== $coming ) {
			$roles                          = $roles ?? array_keys( wp_roles()->get_names() );
			$out['settings']['maintenance'] = array(
				'mode'        => 'coming_soon',
				'roles'       => self::flag( $coming['bypass_logged_in'] ?? 0 ) ? $roles : array( 'administrator' ),
				'access_key'  => self::access_key( $coming['access_key'] ?? '' ),
				'cookie_days' => self::number( $coming['cookie_days'] ?? 30, 30, 1, 365 ),
			);
			if ( $on( 'coming_soon' ) ) {
				$out['modules']['maintenance'] = true;
			}
		}

		$rest = (string) self::scalar( $set( 'restrict_rest_api' )['mode'] ?? 'disabled' );
		if ( $on( 'restrict_rest_api' ) && in_array( $rest, array( 'logged_in', 'admins' ), true ) ) {
			self::put(
				$out,
				'rest_access',
				array(
					'mode'  => $rest,
					'allow' => array(),
					'block' => array(),
				)
			);
		}

		$hardening = $on( 'security_hardening' ) ? $set( 'security_hardening' ) : array();
		if ( $on( 'disable_xmlrpc' ) || $on( 'security_hardening' ) ) {
			self::put(
				$out,
				'hardening',
				array(
					'no_file_editor' => self::flag( $hardening['disable_file_editor'] ?? 0 ),
					'xmlrpc'         => $on( 'disable_xmlrpc' ) ? 'off' : 'on',
					'app_passwords'  => self::flag( $hardening['disable_application_passwords'] ?? 0 ) ? 'off' : 'on',
					'hide_version'   => self::flag( $hardening['remove_version_feeds'] ?? 0 ),
					'remember_days'  => 0,
				)
			);
		}
		if ( self::flag( $hardening['disable_user_enum'] ?? 0 ) ) {
			self::put(
				$out,
				'user_privacy',
				array(
					'authors'       => 'lookup',
					'users_rest'    => true,
					'users_sitemap' => true,
					'embed_author'  => true,
				)
			);
		}

		if ( $on( 'duplicate_post' ) ) {
			self::put( $out, 'duplicate_posts', array( 'post_types' => array() ) );
		}

		if ( $on( 'excerpt_length' ) || $on( 'year_shortcode' ) ) {
			self::put(
				$out,
				'content_tweaks',
				array(
					'excerpt_length'      => $on( 'excerpt_length' ) ? self::number( $set( 'excerpt_length' )['length'] ?? 55, 55, 0, 500 ) : 0,
					'read_more'           => '',
					'shortcodes'          => $on( 'year_shortcode' ),
					'copyright_from'      => 0,
					'no_attachment_pages' => false,
					'no_editor_extras'    => false,
				)
			);
		}

		if ( $on( 'force_lowercase_uploads' ) ) {
			self::put(
				$out,
				'media_filenames',
				array(
					'lowercase'     => true,
					'transliterate' => false,
					'dashes'        => false,
				)
			);
		}

		$performance = $on( 'performance' ) ? $set( 'performance' ) : array();
		if ( $on( 'performance' ) ) {
			self::put( $out, 'heartbeat_autosave', self::heartbeat( $performance ) );
		}

		$bloat     = $on( 'remove_bloat' ) ? $set( 'remove_bloat' ) : array();
		$pingbacks = self::flag( $performance['self_pingbacks'] ?? 0 );
		$block_css = self::flag( $performance['block_css'] ?? 0 );
		$global    = self::flag( $performance['global_styles'] ?? 0 );
		if ( $on( 'remove_bloat' ) || $pingbacks || $block_css || $global ) {
			$cleanup = array();
			foreach ( self::BLOAT as $from => $to ) {
				$cleanup[ $to ] = self::flag( $bloat[ $from ] ?? 0 );
			}
			self::put(
				$out,
				'frontend_cleanup',
				$cleanup + array(
					'jquery_migrate' => false,
					'dashicons'      => false,
					'global_styles'  => $global,
					'self_pingbacks' => $pingbacks,
					'block_css'      => $block_css ? 'remove' : 'keep',
				)
			);
		}

		$widgets = array_values( array_filter( self::WIDGETS, static fn( string $id ): bool => self::flag( $bloat[ $id ] ?? 0 ) ) );
		if ( array() !== $widgets ) {
			self::put(
				$out,
				'admin_cleanup',
				array(
					'widgets'               => $widgets,
					'no_howdy'              => false,
					'admin_bar_admins_only' => false,
					'notices_admins_only'   => false,
				)
			);
		}

		if ( $on( 'remove_comments' ) ) {
			self::put( $out, 'comments_off', array() );
		}
		if ( $on( 'svg_support' ) ) {
			self::put( $out, 'svg_uploads', array( 'roles' => array( 'administrator' ) ) );
		}

		foreach ( self::DEFAULT_ON as $id ) {
			$out['modules'][ $id ] = true;
		}
		return $out;
	}

	/**
	 * 1.1.0: no access token is kept, and the Coming Soon key has no shared default
	 * (a port of 1.1.0's upgrade_to_1_1_0).
	 */
	private static function to_1_1_0(): void {
		$opts = get_option( Options::KEY, array() );
		$opts = is_array( $opts ) ? $opts : array();
		unset( $opts['plugin'] );

		$settings = isset( $opts['feature_settings'] ) && is_array( $opts['feature_settings'] ) ? $opts['feature_settings'] : array();
		$coming   = isset( $settings['coming_soon'] ) && is_array( $settings['coming_soon'] ) ? $settings['coming_soon'] : null;
		$features = isset( $opts['features'] ) && is_array( $opts['features'] ) ? $opts['features'] : array();
		$key      = is_array( $coming ) ? (string) self::scalar( $coming['access_key'] ?? '' ) : '';
		if ( ( ! empty( $features['coming_soon'] ) || null !== $coming ) && ( '' === trim( $key ) || self::OLD_DEFAULT_ACCESS_KEY === $key ) ) {
			$coming                   = is_array( $coming ) ? $coming : array();
			$coming['access_key']     = strtolower( wp_generate_password( 20, false, false ) );
			$settings['coming_soon']  = $coming;
			$opts['feature_settings'] = $settings;
		}
		update_option( Options::KEY, $opts );
		delete_option( 'external_updates-' . WPE_TUO_SLUG );
		delete_site_option( 'external_updates-' . WPE_TUO_SLUG );
	}

	/**
	 * Whether a stored option is from 1.x: anything that is not already the 2.0 shape.
	 *
	 * @param mixed $stored Stored option.
	 */
	private static function is_1x( mixed $stored ): bool {
		return ! is_array( $stored ) || isset( $stored['features'] ) || isset( $stored['feature_settings'] ) || ! isset( $stored['modules'] );
	}

	/**
	 * @param array<mixed>         $performance 1.1.0 performance settings.
	 * @return array<string, mixed>
	 */
	private static function heartbeat( array $performance ): array {
		$mode     = (string) self::scalar( $performance['heartbeat'] ?? 'default' );
		$mode     = in_array( $mode, array( 'default', 'admin_only', 'disabled' ), true ) ? $mode : 'default';
		$interval = self::number( $performance['heartbeat_interval'] ?? 60, 60, 15, 300 );
		$running  = 60 === $interval ? 'normal' : 'custom';
		$revs     = (string) self::scalar( $performance['post_revisions'] ?? 'default' );
		return array(
			'heartbeat_dashboard' => 'disabled' === $mode ? 'off' : $running,
			'heartbeat_editor'    => 'disabled' === $mode ? 'off' : $running,
			'heartbeat_front'     => 'default' === $mode ? $running : 'off',
			'interval'            => $interval,
			'autosave'            => 0,
			'revisions'           => in_array( $revs, array( '0', '3', '5', '10' ), true ) ? (int) $revs : -1,
			'revisions_by_type'   => array(),
		);
	}

	/**
	 * Turn a module on with its settings.
	 *
	 * @param array{modules: array<string, true>, settings: array<string, array<string, mixed>>} $out      The result so far.
	 * @param string                                                                            $id       Module id.
	 * @param array<string, mixed>                                                              $settings Settings.
	 */
	private static function put( array &$out, string $id, array $settings ): void {
		$out['modules'][ $id ]  = true;
		$out['settings'][ $id ] = $settings;
	}

	/**
	 * A sub-array of the 1.1.0 option, or [] for anything else.
	 *
	 * @param array<mixed> $from Array.
	 * @param string       $key  Key.
	 * @return array<mixed>
	 */
	private static function section( array $from, string $key ): array {
		return isset( $from[ $key ] ) && is_array( $from[ $key ] ) ? $from[ $key ] : array();
	}

	/**
	 * 1.1.0 stored ticks as 1 or 0; anything truthy that is not an array counts.
	 *
	 * @param mixed $value Value.
	 */
	private static function flag( mixed $value ): bool {
		return ! is_array( $value ) && ! is_object( $value ) && ! empty( $value );
	}

	/**
	 * A whole number in a range, or the default when the value is not a number.
	 *
	 * @param mixed $value   Value.
	 * @param int   $fallback Default.
	 * @param int   $min     Smallest.
	 * @param int   $max     Largest.
	 */
	private static function number( mixed $value, int $fallback, int $min, int $max ): int {
		if ( is_string( $value ) && 1 === preg_match( '/^-?\d{1,9}$/', trim( $value ) ) ) {
			$value = (int) trim( $value );
		}
		if ( ! is_int( $value ) ) {
			return $fallback;
		}
		return max( $min, min( $max, $value ) );
	}

	/**
	 * A scalar value, or '' for arrays and objects.
	 *
	 * @param mixed $value Value.
	 * @return string|int|float|bool
	 */
	private static function scalar( mixed $value ): string|int|float|bool {
		return is_scalar( $value ) ? $value : '';
	}

	/**
	 * The 1.1.0 access key, if it is one the 2.0 setting accepts; '' otherwise (a new one is made when saved).
	 *
	 * @param mixed $value Stored key.
	 */
	private static function access_key( mixed $value ): string {
		$key = is_string( $value ) ? trim( $value ) : '';
		return strlen( $key ) <= 64 && 1 !== preg_match( '/[\x00-\x1F\x7F]/', $key ) ? $key : '';
	}
}
