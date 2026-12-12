<?php
/**
 * Admin alerts: the queue. Alerts are only stored during the request; a background event sends them.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\AdminAlerts;

use Tuonetti\WPEdits\Options;

/**
 * Keeps alerts waiting to be sent in an option that is not autoloaded.
 */
final class Queue {

	/** Waiting alerts: list of {event, context, time}. */
	public const OPTION = 'wpe_tuo_alert_queue';

	/** The background event that sends them. */
	public const EVENT = 'wpe_tuo_send_alerts';

	/** Most alerts kept waiting; any more are only counted, for the "held back" summary. */
	public const MAX = 100;

	/** Every event, in the order the settings show them. */
	public const EVENTS = array( 'admin_created', 'admin_promoted', 'plugin_installed', 'plugin_activated', 'theme_switched', 'settings_changed', 'health_critical', 'ability_change' );

	/** Longest text kept from a context value, in characters. */
	private const MAX_TEXT = 200;

	/**
	 * Queue an alert, if its event is ticked, and make sure the background event will run.
	 *
	 * @param string               $event   One of EVENTS.
	 * @param array<string, mixed> $context What happened. Keys naming passwords, secrets or tokens are dropped.
	 */
	public static function push( string $event, array $context ): void {
		if ( ! in_array( $event, self::EVENTS, true ) || ! self::wanted( $event, Options::settings( 'admin_alerts' ) ) ) {
			return;
		}
		$items = self::items();
		if ( count( $items ) >= self::MAX ) {
			Sender::hold( $event );
		} else {
			$items[] = self::item( $event, $context );
			update_option( self::OPTION, $items, false );
		}
		if ( false === wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_single_event( time(), self::EVENT );
		}
	}

	/**
	 * Whether the settings tick an event.
	 *
	 * @param string               $event    Event.
	 * @param array<string, mixed> $settings Module settings.
	 */
	public static function wanted( string $event, array $settings ): bool {
		return in_array( $event, (array) ( $settings['events'] ?? array() ), true );
	}

	/**
	 * One queue entry, with who did it filled in.
	 *
	 * @param string               $event   Event.
	 * @param array<string, mixed> $context Context.
	 * @return array{event: string, context: array<string, string|int|bool|list<string>>, time: int}
	 */
	public static function item( string $event, array $context ): array {
		$context = self::clean( $context );
		if ( ! isset( $context['by'] ) ) {
			$context['by'] = isset( $context['user'] ) && is_string( $context['user'] ) ? $context['user'] : self::who( get_current_user_id() );
		}
		return array(
			'event'   => $event,
			'context' => $context,
			'time'    => time(),
		);
	}

	/**
	 * The login of a user, "WP-CLI" for no user in WP-CLI, or '' for nobody.
	 *
	 * @param int $user_id User ID, 0 for none.
	 */
	public static function who( int $user_id ): string {
		if ( $user_id > 0 ) {
			$user = get_userdata( $user_id );
			if ( $user instanceof \WP_User ) {
				return (string) $user->user_login;
			}
		}
		return defined( 'WP_CLI' ) && WP_CLI ? 'WP-CLI' : '';
	}

	/**
	 * Every waiting alert.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function items(): array {
		$items = get_option( self::OPTION, array() );
		return is_array( $items ) ? array_values( array_filter( $items, 'is_array' ) ) : array();
	}

	/**
	 * Clear the schedule. The catalogue's uninstall hook; the queue itself is sent or dropped by Sender::farewell().
	 */
	public static function uninstall(): void {
		wp_clear_scheduled_hook( self::EVENT );
	}

	/**
	 * Keep short scalars and lists of strings; drop anything that could hold password data.
	 *
	 * @param array<mixed> $context Context; callers outside this plugin may pass anything.
	 * @return array<string, string|int|bool|list<string>>
	 */
	private static function clean( array $context ): array {
		$out = array();
		foreach ( $context as $key => $value ) {
			if ( ! is_string( $key ) || 1 === preg_match( '/pass|secret|token|cookie|nonce/i', $key ) ) {
				continue;
			}
			if ( is_string( $value ) ) {
				$out[ $key ] = self::text( $value );
			} elseif ( is_int( $value ) || is_bool( $value ) ) {
				$out[ $key ] = $value;
			} elseif ( is_array( $value ) ) {
				$out[ $key ] = array_values( array_map( array( self::class, 'text' ), array_filter( array_slice( $value, 0, 50 ), 'is_string' ) ) );
			}
		}
		return $out;
	}

	/**
	 * One line of plain text: control characters removed, at most MAX_TEXT characters.
	 *
	 * @param string $value Text.
	 */
	private static function text( string $value ): string {
		$value = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', wp_check_invalid_utf8( $value, true ) );
		return mb_substr( trim( $value ), 0, self::MAX_TEXT, 'UTF-8' );
	}
}
