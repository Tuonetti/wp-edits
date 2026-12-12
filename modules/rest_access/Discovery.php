<?php
/**
 * Finds REST namespaces that appeared since the last look.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\RestAccess;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Admin\Page;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Settings;

/**
 * Once a day (and shortly after a plugin is activated) lists the
 * registered namespaces and who registered them, judged by the files their
 * callbacks live in. A namespace that is not core's, not on the map and
 * not on either list gets a notice with Allow and Keep blocked buttons.
 */
final class Discovery {

	/** Daily cron hook. */
	public const EVENT = 'wpe_tuo_rest_discover';

	/** Option: namespace => {owner, name, time}. Not autoloaded. */
	public const OPTION = 'wpe_tuo_rest_seen';

	/** admin-post action and nonce prefix. */
	public const ACTION = 'wpe_tuo_rest_decide';

	/** A namespace as the lists accept it. */
	private const PATTERN = '#^[a-z0-9._-]+(/[a-z0-9._-]+)*$#';

	/**
	 * Schedule the daily look; the first one a minute from now.
	 *
	 * @param mixed $settings Module settings (unused).
	 */
	public static function install( mixed $settings = null ): void {
		unset( $settings );
		if ( false === wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'daily', self::EVENT );
		}
	}

	/**
	 * Remove the events and what the module stored.
	 *
	 * @param mixed $settings Module settings (unused).
	 */
	public static function uninstall( mixed $settings = null ): void {
		unset( $settings );
		wp_clear_scheduled_hook( self::EVENT );
		delete_option( self::OPTION );
		delete_option( Counter::OPTION );
	}

	/**
	 * Look again soon, after a plugin was activated.
	 */
	public static function soon(): void {
		wp_schedule_single_event( time() + 30, self::EVENT );
	}

	/**
	 * List the namespaces and their owners.
	 */
	public static function run(): void {
		$server = rest_get_server();
		$old    = get_option( self::OPTION );
		$old    = is_array( $old ) ? $old : array();
		$seen   = array();
		foreach ( $server->get_namespaces() as $ns ) {
			$ns = Gate::normalise( (string) $ns );
			if ( '' === $ns ) {
				continue;
			}
			[ $owner, $name ] = self::owner( $ns, $server );
			$seen[ $ns ]      = array(
				'owner' => $owner,
				'name'  => $name,
				'time'  => isset( $old[ $ns ]['time'] ) ? (int) $old[ $ns ]['time'] : time(),
			);
		}
		update_option( self::OPTION, $seen, false );
	}

	/**
	 * Namespaces still waiting for a decision.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 * @return array<string, array{owner: string, name: string, time: int}>
	 */
	public static function pending( array $settings ): array {
		$seen  = get_option( self::OPTION );
		$lists = array_merge( (array) ( $settings['allow'] ?? array() ), (array) ( $settings['block'] ?? array() ), array_keys( Map::all() ) );
		$out   = array();
		foreach ( is_array( $seen ) ? $seen : array() as $ns => $info ) {
			if ( ! is_array( $info ) || 'core' === ( $info['owner'] ?? '' ) ) {
				continue;
			}
			foreach ( $lists as $prefix ) {
				if ( Gate::matches( (string) $ns, (string) $prefix ) ) {
					continue 2;
				}
			}
			$out[ (string) $ns ] = array(
				'owner' => (string) ( $info['owner'] ?? '' ),
				'name'  => (string) ( $info['name'] ?? '' ),
				'time'  => (int) ( $info['time'] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * admin_notices: one notice per waiting namespace, for people who manage WP-Edits.
	 */
	public static function notice(): void {
		if ( ! Access::can_manage() ) {
			return;
		}
		foreach ( self::pending( Options::settings( 'rest_access' ) ) as $ns => $info ) {
			$button = static fn( string $decision, string $text, string $css ): string => sprintf(
				'<a class="button %1$s" href="%2$s">%3$s</a>',
				esc_attr( $css ),
				esc_url(
					wp_nonce_url(
						add_query_arg(
							array(
								'action'   => self::ACTION,
								'ns'       => rawurlencode( $ns ),
								'decision' => $decision,
							),
							admin_url( 'admin-post.php' )
						),
						self::ACTION . '_' . $ns
					)
				),
				esc_html( $text )
			);
			printf(
				'<div class="notice notice-warning wpe-tuo-rest-notice"><p>%1$s</p><p>%2$s %3$s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: plugin or theme name, 2: REST namespace. */
						__( 'WP-Edits: %1$s added REST API routes (%2$s). Visitors cannot use them until they are allowed.', 'wpe-tuo' ),
						'' !== $info['name'] ? $info['name'] : __( 'An unknown plugin', 'wpe-tuo' ),
						$ns
					)
				),
				$button( 'allow', __( 'Allow', 'wpe-tuo' ), 'button-primary' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
				$button( 'block', __( 'Keep blocked', 'wpe-tuo' ), '' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			);
		}
	}

	/**
	 * admin-post handler: put a namespace on the allow or block list.
	 */
	public static function decide(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce names the namespace and is checked next.
		$ns       = isset( $_GET['ns'] ) ? Gate::normalise( sanitize_text_field( wp_unslash( (string) $_GET['ns'] ) ) ) : '';
		$decision = isset( $_GET['decision'] ) && 'allow' === $_GET['decision'] ? 'allow' : 'block';
		// phpcs:enable
		check_admin_referer( self::ACTION . '_' . $ns );
		if ( ! Access::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to change WP-Edits.', 'wpe-tuo' ), 403 );
		}
		if ( 1 !== preg_match( self::PATTERN, $ns ) ) {
			wp_die( esc_html__( 'That is not a REST namespace.', 'wpe-tuo' ), 400 );
		}
		$list   = array_values( array_unique( array_merge( (array) Options::settings( 'rest_access' )[ $decision ], array( $ns ) ) ) );
		$result = Settings::save_module( 'rest_access', Options::is_on( 'rest_access' ), array( $decision => $list ), get_current_user_id() );
		Page::finish(
			'security',
			array(
				is_wp_error( $result )
					? array(
						'type'    => 'error',
						'message' => $result->get_error_message(),
					)
					: array(
						'type'    => 'success',
						'message' => 'allow' === $decision
							? sprintf( /* translators: %s: REST namespace. */ __( 'Visitors can now use %s.', 'wpe-tuo' ), $ns )
							: sprintf( /* translators: %s: REST namespace. */ __( '%s stays blocked for visitors.', 'wpe-tuo' ), $ns ),
					),
			)
		);
	}

	/**
	 * Card lines: refused calls per namespace, and what waits for a decision.
	 *
	 * @return list<string>
	 */
	public static function info(): array {
		$lines = array();
		foreach ( Counter::summary() as $ns => $n ) {
			$lines[] = sprintf(
				/* translators: 1: REST namespace and its owner, 2: calls today, 3: calls in seven days. */
				__( '%1$s: %2$d blocked visitor calls today, %3$d this week.', 'wpe-tuo' ),
				self::label( $ns ),
				$n['today'],
				$n['week']
			);
		}
		if ( array() === $lines ) {
			$lines[] = __( 'No visitor calls blocked in the last seven days.', 'wpe-tuo' );
		}
		$pending = self::pending( Options::settings( 'rest_access' ) );
		if ( array() !== $pending ) {
			/* translators: %s: REST namespaces. */
			$lines[] = sprintf( __( 'Waiting for a decision (see the notice at the top): %s', 'wpe-tuo' ), implode( ', ', array_keys( $pending ) ) );
		}
		return $lines;
	}

	/**
	 * "namespace (owner)" for the card.
	 *
	 * @param string $ns Namespace.
	 */
	private static function label( string $ns ): string {
		$entry = Map::entry( $ns );
		$seen  = get_option( self::OPTION );
		$name  = null !== $entry ? $entry['label'] : ( is_array( $seen ) && ! empty( $seen[ $ns ]['name'] ) ? (string) $seen[ $ns ]['name'] : '' );
		return '' === $name ? $ns : $ns . ' (' . $name . ')';
	}

	/**
	 * Who registered a namespace, from the files its callbacks live in.
	 *
	 * @param string           $ns Normalised namespace.
	 * @param \WP_REST_Server  $server    REST server.
	 * @return array{string, string} Owner ("core", "plugin:<folder>", "theme:<folder>", "mu-plugin" or "") and a readable name.
	 */
	private static function owner( string $ns, \WP_REST_Server $server ): array {
		$core = false;
		foreach ( $server->get_routes( $ns ) as $handlers ) {
			foreach ( (array) $handlers as $handler ) {
				$file = is_array( $handler ) ? self::file_of( $handler['callback'] ?? null ) : '';
				if ( '' === $file ) {
					continue;
				}
				$owner = self::owner_of_file( $file );
				// Every namespace has an index route served by core; look past it.
				if ( 'core' !== $owner[0] ) {
					return $owner;
				}
				$core = true;
			}
		}
		return $core ? array( 'core', 'WordPress' ) : array( '', '' );
	}

	/**
	 * @param mixed $callback A callable.
	 */
	private static function file_of( mixed $callback ): string {
		try {
			if ( $callback instanceof \Closure || ( is_string( $callback ) && function_exists( $callback ) ) ) {
				$file = ( new \ReflectionFunction( $callback ) )->getFileName();
			} elseif ( is_array( $callback ) && isset( $callback[0], $callback[1] ) && is_string( $callback[1] ) && method_exists( $callback[0], $callback[1] ) ) {
				$file = ( new \ReflectionMethod( $callback[0], $callback[1] ) )->getFileName();
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$file = ( new \ReflectionMethod( $callback, '__invoke' ) )->getFileName();
			} else {
				return '';
			}
		} catch ( \ReflectionException $e ) {
			return '';
		}
		return is_string( $file ) ? wp_normalize_path( $file ) : '';
	}

	/**
	 * @param string $file Normalised file path.
	 * @return array{string, string}
	 */
	private static function owner_of_file( string $file ): array {
		$under = static function ( string $dir ) use ( $file ): ?string {
			$dir = trailingslashit( wp_normalize_path( $dir ) );
			return str_starts_with( $file, $dir ) ? substr( $file, strlen( $dir ) ) : null;
		};
		if ( null !== $under( ABSPATH . WPINC ) ) {
			return array( 'core', 'WordPress' );
		}
		$rest = $under( WP_PLUGIN_DIR );
		if ( null !== $rest ) {
			$folder = strtok( $rest, '/' );
			$folder = false === $folder ? $rest : $folder;
			$name   = $folder;
			foreach ( function_exists( 'get_plugins' ) ? get_plugins() : array() as $plugin => $data ) {
				if ( dirname( (string) $plugin ) === $folder && ! empty( $data['Name'] ) ) {
					$name = (string) $data['Name'];
				}
			}
			return array( 'plugin:' . $folder, $name );
		}
		if ( null !== $under( WPMU_PLUGIN_DIR ) ) {
			return array( 'mu-plugin', __( 'A must-use plugin', 'wpe-tuo' ) );
		}
		$rest = $under( get_theme_root() );
		if ( null !== $rest ) {
			$folder = (string) strtok( $rest, '/' );
			return array( 'theme:' . $folder, wp_get_theme( $folder )->get( 'Name' ) );
		}
		return array( '', '' );
	}
}
