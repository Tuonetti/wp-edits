<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\Alerts;
use Tuonetti\WPEdits\Tests\TestCase;

final class AlertsFacadeTest extends TestCase {

	public function test_notify_is_silent_when_admin_alerts_off(): void {
		$this->set_modules( array() );
		Alerts::notify( 'settings_changed', array( 'module' => 'alpha' ) );
		$this->assertFalse( get_option( 'wpe_tuo_alert_queue' ) );
		$this->assertFalse( wp_next_scheduled( 'wpe_tuo_send_alerts' ) );
	}
}
