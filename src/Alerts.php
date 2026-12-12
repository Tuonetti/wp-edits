<?php
/**
 * The one entry point for alerts, so callers need not know whether Admin alerts is on.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Hands events to the Admin alerts module when it is on; otherwise does nothing.
 */
final class Alerts {

	/**
	 * Report an event.
	 *
	 * @param string               $event   Event name, e.g. "settings_changed".
	 * @param array<string, mixed> $context What happened; never secrets or password data.
	 */
	public static function notify( string $event, array $context ): void {
		if ( ! Options::is_on( 'admin_alerts' ) || Options::killed( 'admin_alerts' ) ) {
			return;
		}
		$queue = __NAMESPACE__ . '\\Modules\\AdminAlerts\\Queue';
		if ( class_exists( $queue ) ) {
			$queue::push( $event, $context );
		}
	}
}
