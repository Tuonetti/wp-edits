<?php
/**
 * Admin alerts: sending, at most 20 an hour.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\AdminAlerts;

use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Settings;

/**
 * Sends queued alerts by email and to the webhook, from the background event.
 */
final class Sender {

	/** Rate log: {sent: list<int>, held: int, held_events: array<string, int>}, not autoloaded. */
	public const LOG = 'wpe_tuo_alert_log';

	/** Most alerts in any 60 minutes. */
	public const LIMIT = 20;

	/** The rolling window, in seconds. */
	private const HOUR = 3600;

	/**
	 * Send what is queued, as far as the hourly limit allows; count the rest for one summary
	 * that goes out when the hour ends.
	 *
	 * @param array<string, mixed>|null $settings Module settings; null reads the stored ones.
	 */
	public static function flush( ?array $settings = null ): void {
		$settings = $settings ?? Options::settings( 'admin_alerts' );
		$items    = Queue::items();
		delete_option( Queue::OPTION );
		$log = self::log();

		if ( $log['held'] > 0 && self::room( $log ) > 0 ) {
			self::deliver( self::summary( $log ), $settings );
			$log['sent'][]      = time();
			$log['held']        = 0;
			$log['held_events'] = array();
		}
		foreach ( $items as $item ) {
			$event = is_string( $item['event'] ?? null ) ? $item['event'] : '';
			if ( '' === $event ) {
				continue;
			}
			if ( self::room( $log ) > 0 ) {
				self::deliver( self::message( $event, is_array( $item['context'] ?? null ) ? $item['context'] : array(), (int) ( $item['time'] ?? time() ) ), $settings );
				$log['sent'][] = time();
			} else {
				self::count_held( $log, $event );
			}
		}
		if ( $log['held'] > 0 ) {
			$when = array() === $log['sent'] ? time() : min( $log['sent'] ) + self::HOUR + 1;
			wp_schedule_single_event( $when, Queue::EVENT );
		}
		update_option( self::LOG, $log, false );
	}

	/**
	 * Count an alert that did not fit in the queue.
	 *
	 * @param string $event Event.
	 */
	public static function hold( string $event ): void {
		$log = self::log();
		self::count_held( $log, $event );
		update_option( self::LOG, $log, false );
	}

	/**
	 * Admin alerts was just turned off: send what is queued and this last alert now, with the
	 * settings from before the change, because no background event will run for a module that is off.
	 *
	 * @param array<string, mixed> $context  The settings_changed context.
	 * @param array<string, mixed> $settings Settings from before the change.
	 */
	public static function farewell( array $context, array $settings ): void {
		if ( Queue::wanted( 'settings_changed', $settings ) ) {
			$items   = Queue::items();
			$items[] = Queue::item( 'settings_changed', $context );
			update_option( Queue::OPTION, $items, false );
		}
		self::flush( $settings );
		delete_option( Queue::OPTION );
		wp_clear_scheduled_hook( Queue::EVENT );
	}

	/**
	 * Lines for the module card.
	 *
	 * @return list<string>
	 */
	public static function info(): array {
		$settings = Options::settings( 'admin_alerts' );
		$to       = self::recipients( $settings );
		$log      = self::log();
		$lines    = array(
			/* translators: %s: email addresses. */
			sprintf( __( 'Alerts go to: %s', 'wpe-tuo' ), array() === $to ? __( 'nobody (no valid address)', 'wpe-tuo' ) : implode( ', ', $to ) ),
			'' !== self::webhook( $settings ) ? __( 'Webhook: set', 'wpe-tuo' ) : __( 'Webhook: not set', 'wpe-tuo' ),
			/* translators: 1: alerts sent, 2: the hourly limit. */
			sprintf( __( 'Sent in the last hour: %1$d of %2$d', 'wpe-tuo' ), count( $log['sent'] ), self::LIMIT ),
		);
		if ( $log['held'] > 0 ) {
			/* translators: %d: number of alerts. */
			$lines[] = sprintf( _n( '%d alert held back; a summary follows when the hour ends.', '%d alerts held back; a summary follows when the hour ends.', $log['held'], 'wpe-tuo' ), $log['held'] );
		}
		return $lines;
	}

	/**
	 * Subject and body of one alert.
	 *
	 * @param string               $event   Event.
	 * @param array<string, mixed> $context Context from the queue.
	 * @param int                  $time    When it happened.
	 * @return array{string, string}
	 */
	public static function message( string $event, array $context, int $time ): array {
		$label = self::labels()[ $event ] ?? $event;
		$by    = is_string( $context['by'] ?? null ) && '' !== $context['by'] ? $context['by'] : __( 'nobody signed in (a visitor or a background task)', 'wpe-tuo' );
		$body  = implode(
			"\n",
			array(
				$label,
				'',
				/* translators: 1: site name, 2: site address. */
				sprintf( __( 'Site: %1$s (%2$s)', 'wpe-tuo' ), self::site_name(), home_url( '/' ) ),
				/* translators: %s: what happened. */
				sprintf( __( 'What: %s', 'wpe-tuo' ), self::what( $event, $context ) ),
				/* translators: %s: user login. */
				sprintf( __( 'Who: %s', 'wpe-tuo' ), $by ),
				/* translators: 1: date and time, 2: time zone. */
				sprintf( __( 'When: %1$s (%2$s)', 'wpe-tuo' ), wp_date( 'Y-m-d H:i', $time ), wp_timezone_string() ),
			)
		);
		return array( self::subject( $label ), $body );
	}

	/**
	 * Labels of the events, for messages and the settings.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'admin_created'    => __( 'Administrator account created', 'wpe-tuo' ),
			'admin_promoted'   => __( 'User made administrator', 'wpe-tuo' ),
			'plugin_installed' => __( 'Plugin installed', 'wpe-tuo' ),
			'plugin_activated' => __( 'Plugin activated', 'wpe-tuo' ),
			'theme_switched'   => __( 'Theme switched', 'wpe-tuo' ),
			'settings_changed' => __( 'WP-Edits settings changed', 'wpe-tuo' ),
			'health_critical'  => __( 'Hosting check turned critical', 'wpe-tuo' ),
			'ability_change'   => __( 'Change made through an agent ability', 'wpe-tuo' ),
		);
	}

	/**
	 * The "What" line.
	 *
	 * @param string               $event   Event.
	 * @param array<string, mixed> $context Context.
	 */
	private static function what( string $event, array $context ): string {
		$text = static fn( string $key ): string => is_scalar( $context[ $key ] ?? null ) ? (string) $context[ $key ] : '';
		switch ( $event ) {
			case 'admin_created':
				/* translators: 1: user login, 2: user ID. */
				return sprintf( __( 'new administrator %1$s (user ID %2$s)', 'wpe-tuo' ), $text( 'target' ), $text( 'target_id' ) );
			case 'admin_promoted':
				return 'super_admin' === $text( 'role' )
					? sprintf( /* translators: 1: user login, 2: user ID. */ __( '%1$s (user ID %2$s) is now a network super admin', 'wpe-tuo' ), $text( 'target' ), $text( 'target_id' ) )
					: sprintf( /* translators: 1: user login, 2: user ID. */ __( '%1$s (user ID %2$s) is now an administrator', 'wpe-tuo' ), $text( 'target' ), $text( 'target_id' ) );
			case 'plugin_installed':
				return trim( $text( 'plugin' ) . ' ' . $text( 'version' ) );
			case 'plugin_activated':
				return ! empty( $context['network'] )
					? sprintf( /* translators: %s: plugin name. */ __( '%s, network wide', 'wpe-tuo' ), $text( 'plugin' ) )
					: $text( 'plugin' );
			case 'theme_switched':
				return '' === $text( 'old' )
					? $text( 'theme' )
					: sprintf( /* translators: 1: old theme, 2: new theme. */ __( 'from %1$s to %2$s', 'wpe-tuo' ), $text( 'old' ), $text( 'theme' ) );
			case 'settings_changed':
				return self::settings_what( $context );
		}
		$parts = array();
		foreach ( $context as $key => $value ) {
			if ( 'by' === $key ) {
				continue;
			}
			$parts[] = $key . ': ' . ( is_array( $value ) ? implode( ', ', $value ) : ( is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : (string) $value ) );
		}
		return implode( '; ', $parts );
	}

	/**
	 * The "What" line of a settings change.
	 *
	 * @param array<string, mixed> $context Context: module, change (on, off or settings), keys.
	 */
	private static function settings_what( array $context ): string {
		$id      = is_string( $context['module'] ?? null ) ? $context['module'] : '';
		$catalog = '' === $id ? null : Settings::catalogue( $id );
		$title   = is_array( $catalog ) && is_string( $catalog['title'] ?? null ) ? $catalog['title'] : $id;
		$keys    = is_array( $context['keys'] ?? null ) ? $context['keys'] : array();
		switch ( $context['change'] ?? '' ) {
			case 'on':
				/* translators: %s: module title. */
				return sprintf( __( '"%s" turned on', 'wpe-tuo' ), $title );
			case 'off':
				/* translators: %s: module title. */
				return sprintf( __( '"%s" turned off', 'wpe-tuo' ), $title );
		}
		if ( array() === $keys ) {
			/* translators: %s: module title. */
			return sprintf( __( '"%s" saved with no visible change (a secret such as a key or webhook may have changed)', 'wpe-tuo' ), $title );
		}
		/* translators: 1: module title, 2: setting names. */
		return sprintf( __( '"%1$s" settings changed: %2$s', 'wpe-tuo' ), $title, implode( ', ', $keys ) );
	}

	/**
	 * Subject and body of the "held back" summary.
	 *
	 * @param array{sent: list<int>, held: int, held_events: array<string, int>} $log Rate log.
	 * @return array{string, string}
	 */
	private static function summary( array $log ): array {
		/* translators: %d: number of alerts. */
		$title  = sprintf( _n( '%d more alert held back', '%d more alerts held back', $log['held'], 'wpe-tuo' ), $log['held'] );
		$lines  = array(
			$title,
			'',
			/* translators: 1: site name, 2: site address. */
			sprintf( __( 'Site: %1$s (%2$s)', 'wpe-tuo' ), self::site_name(), home_url( '/' ) ),
			/* translators: %d: the hourly limit. */
			sprintf( __( 'At most %d alerts are sent an hour. These were not sent one by one:', 'wpe-tuo' ), self::LIMIT ),
		);
		$labels = self::labels();
		foreach ( $log['held_events'] as $event => $count ) {
			$lines[] = sprintf( '%s: %d', $labels[ $event ] ?? $event, $count );
		}
		$lines[] = __( 'Check the site\'s users, plugins and WP-Edits settings.', 'wpe-tuo' );
		return array( self::subject( $title ), implode( "\n", $lines ) );
	}

	/**
	 * Email the alert and post it to the webhook.
	 *
	 * @param array{string, string} $message  Subject and body.
	 * @param array<string, mixed>  $settings Module settings.
	 */
	private static function deliver( array $message, array $settings ): void {
		[ $subject, $body ] = $message;
		$to                 = self::recipients( $settings );
		if ( array() !== $to ) {
			wp_mail( $to, $subject, $body );
		}
		$webhook = self::webhook( $settings );
		if ( '' !== $webhook ) {
			wp_safe_remote_post(
				$webhook,
				array(
					'timeout'             => 5,
					'redirection'         => 0,
					'limit_response_size' => 1024,
					'headers'             => array( 'Content-Type' => 'application/json' ),
					'body'                => (string) wp_json_encode( array( 'text' => self::chat_escape( $subject . "\n" . $body ) ) ),
				)
			);
		}
	}

	/**
	 * Valid addresses from the settings, or the site's admin email.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 * @return list<string>
	 */
	private static function recipients( array $settings ): array {
		$emails = array_values( array_filter( (array) ( $settings['emails'] ?? array() ), static fn( $email ) => is_string( $email ) && false !== is_email( $email ) ) );
		if ( array() !== $emails ) {
			return $emails;
		}
		$admin = (string) get_option( 'admin_email' );
		return false !== is_email( $admin ) ? array( $admin ) : array();
	}

	/**
	 * The webhook, only when it is an https:// address.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 */
	private static function webhook( array $settings ): string {
		$url = is_string( $settings['webhook'] ?? null ) ? $settings['webhook'] : '';
		return 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ? $url : '';
	}

	/**
	 * Escape what chat apps such as Slack read as markup (links, mentions).
	 *
	 * @param string $text Text.
	 */
	private static function chat_escape( string $text ): string {
		return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text );
	}

	/**
	 * Subject line: "[Site name] What happened", one line.
	 *
	 * @param string $label Label.
	 */
	private static function subject( string $label ): string {
		return (string) preg_replace( '/[\r\n]+/', ' ', '[' . self::site_name() . '] ' . $label );
	}

	/**
	 * Site name as plain text.
	 */
	private static function site_name(): string {
		return wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	}

	/**
	 * The rate log, with sends older than an hour dropped.
	 *
	 * @return array{sent: list<int>, held: int, held_events: array<string, int>}
	 */
	private static function log(): array {
		$log    = get_option( self::LOG, array() );
		$log    = is_array( $log ) ? $log : array();
		$cutoff = time() - self::HOUR;
		$sent   = array_values( array_filter( array_map( 'intval', (array) ( $log['sent'] ?? array() ) ), static fn( int $time ) => $time > $cutoff ) );
		$held   = array();
		foreach ( (array) ( $log['held_events'] ?? array() ) as $event => $count ) {
			if ( is_string( $event ) ) {
				$held[ $event ] = (int) $count;
			}
		}
		return array(
			'sent'        => $sent,
			'held'        => max( 0, (int) ( $log['held'] ?? 0 ) ),
			'held_events' => $held,
		);
	}

	/**
	 * Alerts that may still go out in this hour.
	 *
	 * @param array{sent: list<int>, held: int, held_events: array<string, int>} $log Rate log.
	 */
	private static function room( array $log ): int {
		return self::LIMIT - count( $log['sent'] );
	}

	/**
	 * Count one held-back alert.
	 *
	 * @param array{sent: list<int>, held: int, held_events: array<string, int>} $log   Rate log.
	 * @param string                                                            $event Event.
	 */
	private static function count_held( array &$log, string $event ): void {
		++$log['held'];
		$log['held_events'][ $event ] = ( $log['held_events'][ $event ] ?? 0 ) + 1;
	}
}
