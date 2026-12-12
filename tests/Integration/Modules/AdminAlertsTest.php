<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Alerts;
use Tuonetti\WPEdits\Modules\AdminAlerts\Queue;
use Tuonetti\WPEdits\Modules\AdminAlerts\Sender;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class AdminAlertsTest extends TestCase {

	private const ID = 'admin_alerts';

	private const HOOK = 'https://hooks.example.com/services/T000/B000/abc123';

	/** @var list<array<string, mixed>> Mails wp_mail was asked to send. */
	private array $mails = array();

	/** @var list<array{url: string, args: array<string, mixed>}> Outgoing HTTP requests. */
	private array $requests = array();

	public function set_up(): void {
		parent::set_up();
		$this->mails    = array();
		$this->requests = array();
		add_filter(
			'pre_wp_mail',
			function ( $result, $atts ) {
				$this->mails[] = $atts;
				return true;
			},
			10,
			2
		);
		add_filter(
			'pre_http_request',
			function ( $result, $args, $url ) {
				$this->requests[] = array(
					'url'  => (string) $url,
					'args' => (array) $args,
				);
				return array(
					'headers'  => array(),
					'body'     => 'ok',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
		delete_option( Queue::OPTION );
		delete_option( Sender::LOG );
		wp_clear_scheduled_hook( Queue::EVENT );
		wp_set_current_user( 1 );
	}

	private function on( array $settings = array() ): void {
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	/** @return list<string> Queued event names, oldest first. */
	private function queued(): array {
		$items = get_option( Queue::OPTION, array() );
		return array_column( is_array( $items ) ? $items : array(), 'event' );
	}

	/** Run the alert event as WP-Cron would: take the due event off the schedule, then fire it. */
	private function run_cron(): void {
		$next = wp_next_scheduled( Queue::EVENT );
		if ( false !== $next && $next <= time() ) {
			wp_unschedule_event( $next, Queue::EVENT );
		}
		do_action( Queue::EVENT );
	}

	private function plugin_upgrader( string $name ): \Plugin_Upgrader {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$upgrader                  = new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() );
		$upgrader->new_plugin_data = array(
			'Name'    => $name,
			'Version' => '1.2.3',
		);
		return $upgrader;
	}

	public function test_each_event_queues_one_alert(): void {
		$this->on();
		$this->assertSame( Queue::EVENTS, Settings::catalogue( self::ID )['settings']['events']['choices'], 'The catalogue offers every event' );
		$this->assertSame( Queue::EVENTS, Settings::catalogue( self::ID )['settings']['events']['default'], 'Every event is on by default' );

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->assertSame( array(), $this->queued(), 'A new editor is not an alert' );

		self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_login' => 'newboss',
			)
		);
		$this->assertSame( array( 'admin_created' ), $this->queued(), 'A new administrator is one alert, not also a promotion' );

		( new \WP_User( $editor ) )->set_role( 'administrator' );
		( new \WP_User( $editor ) )->set_role( 'administrator' );
		( new \WP_User( $editor ) )->add_role( 'administrator' );

		do_action( 'upgrader_process_complete', $this->plugin_upgrader( 'Updated Plugin' ), array( 'action' => 'update', 'type' => 'plugin' ) );
		do_action( 'upgrader_process_complete', $this->plugin_upgrader( 'Shiny Plugin' ), array( 'action' => 'install', 'type' => 'plugin' ) );
		do_action( 'activated_plugin', 'shiny-plugin/shiny-plugin.php', false );
		do_action( 'switch_theme', 'Shiny Theme', wp_get_theme(), wp_get_theme() );
		$this->assertTrue( Settings::save_module( 'db_cleanup', true, array(), 1 ) );
		Alerts::notify( 'health_critical', array( 'check' => 'PHP version' ) );
		Alerts::notify(
			'ability_change',
			array(
				'user'    => 'admin',
				'ability' => 'wp-edits/set-module',
				'module'  => 'db_cleanup',
			)
		);

		$this->assertSame( Queue::EVENTS, $this->queued(), 'One alert per event, in order; a plugin update is not an alert' );
	}

	public function test_nothing_sent_during_the_request(): void {
		update_option( 'timezone_string', 'Europe/Helsinki' );
		update_option( 'blogname', 'Tom &amp; Jerry Ltd' );
		$this->on();
		$user = self::factory()->user->create_and_get(
			array(
				'role'       => 'administrator',
				'user_login' => 'intruder',
				'user_pass'  => 'Plain-Text-Password-1',
			)
		);
		$this->assertSame( array(), $this->mails, 'Nothing is sent while the action runs' );
		$this->assertNotFalse( wp_next_scheduled( Queue::EVENT ), 'A background event will send it' );

		$this->run_cron();

		$this->assertCount( 1, $this->mails );
		$mail = $this->mails[0];
		$this->assertSame( array( get_option( 'admin_email' ) ), (array) $mail['to'], 'No addresses set: the admin email' );
		$this->assertStringContainsString( 'Tom & Jerry Ltd', $mail['subject'] );
		$this->assertStringContainsString( 'Administrator account created', $mail['subject'] );
		$this->assertStringContainsString( 'intruder', $mail['message'], 'What: the new account' );
		$this->assertStringContainsString( 'admin', $mail['message'], 'Who: the signed-in user' );
		$this->assertStringContainsString( wp_date( 'Y-m-d' ), $mail['message'] );
		$this->assertStringContainsString( 'Europe/Helsinki', $mail['message'], 'Time in the site timezone' );
		$this->assertStringNotContainsString( 'Plain-Text-Password-1', $mail['message'] );
		$this->assertStringNotContainsString( $user->user_pass, $mail['message'], 'Never password data' );
		$this->assertSame( array(), $this->requests, 'No webhook set: no request' );
		$this->assertSame( array(), get_option( Queue::OPTION, array() ), 'The queue is empty after sending' );
	}

	public function test_rate_limit_20_per_hour_then_summary(): void {
		$this->on( array( 'emails' => array( 'ops@example.com', 'owner@example.com' ) ) );
		for ( $i = 1; $i <= 25; $i++ ) {
			Alerts::notify( 'plugin_activated', array( 'plugin' => "Plugin {$i}" ) );
		}
		$this->run_cron();
		$this->assertCount( 20, $this->mails, 'At most 20 an hour' );
		$this->assertSame( array( 'ops@example.com', 'owner@example.com' ), (array) $this->mails[0]['to'] );
		$this->assertStringContainsString( 'Plugin 20', $this->mails[19]['message'] );
		$next = wp_next_scheduled( Queue::EVENT );
		$this->assertNotFalse( $next );
		$this->assertGreaterThan( time() + 3500, $next, 'The summary waits for the hour to end' );

		Alerts::notify( 'theme_switched', array( 'theme' => 'Other' ) );
		$this->run_cron();
		$this->assertCount( 20, $this->mails, 'Still held back within the hour' );
		$info = implode( "\n", Sender::info() );
		$this->assertStringContainsString( 'Alerts go to: ops@example.com, owner@example.com', $info );
		$this->assertStringContainsString( 'Sent in the last hour: 20 of 20', $info );
		$this->assertStringContainsString( '6 alerts held back', $info );

		$log         = get_option( Sender::LOG );
		$log['sent'] = array_fill( 0, 20, time() - 3601 );
		update_option( Sender::LOG, $log, false );
		do_action( Queue::EVENT );

		$this->assertCount( 21, $this->mails, 'One summary, not six alerts' );
		$summary = $this->mails[20]['subject'] . "\n" . $this->mails[20]['message'];
		$this->assertStringContainsString( '6 more alerts held back', $summary );
		$this->assertStringContainsString( 'Plugin activated: 5', $summary );
		$this->assertStringContainsString( 'Theme switched: 1', $summary );

		Alerts::notify( 'plugin_activated', array( 'plugin' => 'After' ) );
		$this->run_cron();
		$this->assertCount( 22, $this->mails, 'After the summary alerts flow again' );
	}

	public function test_webhook_https_only_and_never_exported(): void {
		$this->set_modules( array() );
		$this->assertWPError( Settings::save_module( self::ID, true, array( 'webhook' => 'http://hooks.example.com/x' ), 1 ) );
		$this->assertWPError( Settings::save_module( self::ID, true, array( 'webhook' => 'https://user:pw@hooks.example.com/x' ), 1 ) );
		$this->assertTrue( Settings::save_module( self::ID, true, array( 'webhook' => self::HOOK ), 1 ) );

		$export = Settings::export();
		$this->assertArrayNotHasKey( 'webhook', $export['settings'][ self::ID ] );
		$this->assertStringNotContainsString( 'hooks.example.com', (string) wp_json_encode( $export ) );

		$this->boot( self::ID );
		delete_option( Queue::OPTION );
		Alerts::notify( 'plugin_activated', array( 'plugin' => '<!channel> Evil & Co' ) );
		$this->run_cron();

		$this->assertCount( 1, $this->requests );
		$request = $this->requests[0];
		$this->assertSame( self::HOOK, $request['url'] );
		$this->assertSame( 'POST', $request['args']['method'] );
		$this->assertSame( 5, $request['args']['timeout'] );
		$this->assertTrue( $request['args']['reject_unsafe_urls'], 'Sent with wp_safe_remote_post' );
		$body = json_decode( (string) $request['args']['body'], true );
		$this->assertSame( array( 'text' ), array_keys( $body ) );
		$this->assertStringContainsString( 'Plugin activated', $body['text'] );
		$this->assertStringContainsString( '&lt;!channel&gt; Evil &amp; Co', $body['text'], 'Chat markup in names is escaped' );
		$this->assertCount( 1, $this->mails, 'Email goes out as well' );

		// A webhook stored some other way than through the settings is still https only.
		$this->set_modules( array( self::ID ), array( self::ID => array( 'webhook' => 'http://hooks.example.com/x' ) ) );
		Alerts::notify( 'plugin_activated', array( 'plugin' => 'Plain' ) );
		$this->run_cron();
		$this->assertCount( 1, $this->requests, 'No request to an http:// webhook' );
	}

	public function test_disabled_events_not_queued(): void {
		$this->on( array( 'events' => array( 'admin_created' ) ) );
		do_action( 'activated_plugin', 'hello.php', false );
		Alerts::notify( 'health_critical', array( 'check' => 'Disk' ) );
		Alerts::notify( 'made_up_event', array() );
		$this->assertSame( array(), $this->queued() );
		$this->assertFalse( wp_next_scheduled( Queue::EVENT ), 'Nothing queued, nothing scheduled' );

		self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertSame( array( 'admin_created' ), $this->queued() );

		$this->assertWPError( Settings::save_module( self::ID, true, array( 'events' => array( 'made_up_event' ) ), 1 ) );
	}

	public function test_alerts_facade_no_op_when_module_off(): void {
		$this->set_modules( array() );
		Alerts::notify( 'plugin_activated', array( 'plugin' => 'x' ) );
		$this->assertFalse( get_option( Queue::OPTION ) );
		$this->assertFalse( wp_next_scheduled( Queue::EVENT ) );

		$this->on();
		Alerts::notify( 'plugin_activated', array( 'plugin' => 'x' ) );
		$this->assertSame( array( 'plugin_activated' ), $this->queued(), 'On: the facade queues' );
	}

	public function test_turning_alerts_off_sends_one_last_alert_now(): void {
		$this->on( array( 'emails' => array( 'ops@example.com' ) ) );
		Alerts::notify( 'plugin_activated', array( 'plugin' => 'Queued Before' ) );

		$this->assertTrue( Settings::save_module( self::ID, false, array( 'emails' => array( 'attacker@example.net' ) ), 1 ) );

		$this->assertCount( 2, $this->mails, 'The queued alert and the last one go out at once' );
		foreach ( $this->mails as $mail ) {
			$this->assertSame( array( 'ops@example.com' ), (array) $mail['to'], 'To the addresses set before the change' );
		}
		$this->assertStringContainsString( 'Queued Before', $this->mails[0]['message'] );
		$this->assertStringContainsString( 'Admin alerts', $this->mails[1]['message'] );
		$this->assertStringContainsString( 'turned off', $this->mails[1]['message'] );
		$this->assertFalse( get_option( Queue::OPTION ), 'Nothing left queued' );
		$this->assertFalse( wp_next_scheduled( Queue::EVENT ), 'Nothing left scheduled' );
	}
}
