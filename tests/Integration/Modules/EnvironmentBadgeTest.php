<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\EnvironmentBadge\Badge;
use Tuonetti\WPEdits\Modules\EnvironmentBadge\Mailer;
use Tuonetti\WPEdits\Modules\EnvironmentBadge\Safety;
use Tuonetti\WPEdits\Tests\TestCase;

final class EnvironmentBadgeTest extends TestCase {

	private const ID = 'environment_badge';

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'pre_option_blog_public', 'pre_wp_mail', 'wp_mail', 'wp_headers', 'admin_bar_menu', 'admin_notices' ) as $hook ) {
			remove_all_filters( $hook );
		}
		reset_phpmailer_instance();
		delete_option( Safety::HELD );
		update_option( 'blog_public', '1' );
	}

	/**
	 * @param array<string, mixed> $over Settings to change.
	 * @return array<string, mixed>
	 */
	private function settings( array $over = array() ): array {
		return $over + array(
			'production_url' => '',
			'mail'           => 'hold',
			'mail_to'        => '',
			'noindex'        => true,
		);
	}

	public function test_badge_per_environment(): void {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$colours = array(
			'production'  => '#008a20',
			'staging'     => '#b45309',
			'development' => '#2271b1',
			'local'       => '#646970',
		);
		$labels  = array();
		foreach ( $colours as $env => $colour ) {
			$bar = new \WP_Admin_Bar();
			Badge::add( $bar, $env );
			$node = $bar->get_node( 'wpe-tuo-env' );
			$this->assertNotNull( $node, $env );
			$this->assertStringContainsString( $colour, (string) $node->title, $env );
			$this->assertStringContainsString( Badge::label( $env ), (string) $node->title, $env );
			$labels[] = Badge::label( $env );
		}
		$this->assertCount( 4, array_unique( $labels ) );

		$this->set_modules( array( self::ID ), array( self::ID => $this->settings() ) );
		$this->boot( self::ID );
		$this->assertNotFalse( has_action( 'admin_bar_menu', array( Badge::class, 'admin_bar' ) ) );
	}

	public function test_production_untouched(): void {
		$this->assertSame( 'production', wp_get_environment_type(), 'The test site is production' );
		$this->set_modules( array( self::ID ), array( self::ID => $this->settings() ) );
		$this->boot( self::ID );

		$this->assertSame( '1', (string) get_option( 'blog_public' ) );
		$this->assertArrayNotHasKey( 'X-Robots-Tag', (array) apply_filters( 'wp_headers', array() ) );
		$this->assertTrue( wp_mail( 'someone@example.com', 'Hello', 'Body' ) );
		$this->assertSame( 'someone@example.com', tests_retrieve_phpmailer_instance()->get_recipient( 'to' )->address );
		$this->assertSame( array(), get_option( Safety::HELD, array() ) );
	}

	public function test_staging_noindex_and_mail_held(): void {
		Safety::register( $this->settings(), 'staging', 'pre' );

		$this->assertSame( '0', (string) get_option( 'blog_public' ) );
		$headers = (array) apply_filters( 'wp_headers', array() );
		$this->assertSame( 'noindex, nofollow', $headers['X-Robots-Tag'] ?? null );

		$this->assertTrue( wp_mail( 'client@example.com', 'Order 1', 'Body' ), 'Held mail reports success, so forms carry on' );
		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent(), 'Nothing was sent' );
		$held = get_option( Safety::HELD );
		$this->assertIsArray( $held );
		$this->assertCount( 1, $held );
		$this->assertSame( 'client@example.com', $held[0]['to'] );
		$this->assertSame( 'Order 1', $held[0]['subject'] );
		$this->assertIsInt( $held[0]['time'] );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertArrayNotHasKey( Safety::HELD, wp_load_alloptions(), 'Not autoloaded' );

		for ( $i = 2; $i <= 25; $i++ ) {
			wp_mail( array( 'a@example.com', 'b@example.com' ), "Order {$i}", 'Body' );
		}
		$held = (array) get_option( Safety::HELD );
		$this->assertCount( 20, $held, 'Only the last 20 are kept' );
		$this->assertSame( 'Order 25', end( $held )['subject'] );
		$this->assertSame( 'a@example.com, b@example.com', end( $held )['to'] );
	}

	public function test_noindex_off_keeps_search_engines(): void {
		Safety::register( $this->settings( array( 'noindex' => false ) ), 'staging', 'pre' );
		$this->assertSame( '1', (string) get_option( 'blog_public' ) );
		$this->assertArrayNotHasKey( 'X-Robots-Tag', (array) apply_filters( 'wp_headers', array() ) );
	}

	public function test_redirect_mode(): void {
		Safety::register(
			$this->settings(
				array(
					'mail'    => 'redirect',
					'mail_to' => 'tuonetti-test@example.com',
				)
			),
			'development',
			'pre'
		);
		$this->assertTrue( wp_mail( 'client@example.com', 'Hello', 'Body', array( 'Cc: other@example.com', 'Bcc: hidden@example.com', 'Reply-To: reply@example.com' ) ) );
		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertSame( 'tuonetti-test@example.com', $mailer->get_recipient( 'to' )->address );
		$this->assertCount( 1, $mailer->getToAddresses() );
		$this->assertSame( array(), $mailer->getCcAddresses() );
		$this->assertSame( array(), $mailer->getBccAddresses() );
		$this->assertStringStartsWith( '[development] ', (string) $mailer->get_sent()->subject );

		$refused = Safety::normalize( $this->settings( array( 'mail' => 'redirect' ) ), 1, true );
		$this->assertWPError( $refused );
		$this->assertSame( 'wpe_tuo_mail_to_needed', $refused->get_error_code() );
	}

	public function test_copy_detected_when_host_changes(): void {
		$filled = Safety::normalize( $this->settings(), 1, true );
		$this->assertIsArray( $filled );
		$this->assertSame( home_url(), $filled['production_url'], 'Filled on first turn-on' );
		$kept = Safety::normalize( $this->settings( array( 'production_url' => 'https://www.example-production.fi' ) ), 1, true );
		$this->assertIsArray( $kept );
		$this->assertSame( 'https://www.example-production.fi', $kept['production_url'] );

		$this->assertFalse( Safety::copy_suspected( home_url() ) );
		$this->assertFalse( Safety::copy_suspected( '' ) );
		$this->assertTrue( Safety::copy_suspected( 'https://www.example-production.fi' ) );

		$settings = $this->settings( array( 'production_url' => 'https://www.example-production.fi' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		Safety::notice( $settings, 'production' );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'www.example-production.fi', $html );
		$this->assertStringContainsString( (string) wp_parse_url( home_url(), PHP_URL_HOST ), $html );
		$this->assertStringContainsString( 'WP_ENVIRONMENT_TYPE', $html );

		ob_start();
		Safety::notice( $settings, 'staging' );
		$this->assertSame( '', (string) ob_get_clean(), 'A copy already marked as staging needs no warning' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		ob_start();
		Safety::notice( $settings, 'production' );
		$this->assertSame( '', (string) ob_get_clean(), 'Only for users who manage WP-Edits' );
	}

	public function test_production_address_filled_only_on_production(): void {
		$staging = Safety::normalize( $this->settings(), 1, true, 'staging' );
		$this->assertIsArray( $staging );
		$this->assertSame( '', $staging['production_url'], 'A staging address is never taken for production' );
		$production = Safety::normalize( $this->settings(), 1, true, 'production' );
		$this->assertIsArray( $production );
		$this->assertSame( home_url(), $production['production_url'] );
	}

	public function test_fallback_when_wp_mail_is_replaced(): void {
		require_once dirname( __DIR__ ) . '/fixtures/replaced-mailers.php';
		$this->assertSame( 'pre', Mailer::support( new \ReflectionFunction( 'wp_mail' ) ), 'Core honours pre_wp_mail' );
		$this->assertSame( 'pre', Mailer::support( new \ReflectionFunction( 'wpe_tuo_fixture_mail_with_pre' ) ) );
		$this->assertSame( 'filter', Mailer::support( new \ReflectionFunction( 'wpe_tuo_fixture_mail_filter_only' ) ) );
		$this->assertSame( 'none', Mailer::support( new \ReflectionFunction( 'wpe_tuo_fixture_mail_bare' ) ) );
		$this->assertSame( 'pre', Mailer::support( new \ReflectionFunction( 'wpe_tuo_fixture_mail_wrapper' ) ), 'FluentSMTP style: the filters run one call deeper' );
		$this->assertSame( 'none', Mailer::support( new \ReflectionFunction( 'wpe_tuo_fixture_mail_wrapper_bare' ) ) );

		$with_to = array(
			'mail'    => 'hold',
			'mail_to' => 'tuonetti-test@example.com',
		);
		$this->assertSame( 'hold', Safety::effective_mail( $with_to, 'pre' ) );
		$this->assertSame( 'redirect', Safety::effective_mail( $with_to, 'filter' ), 'Hold falls back to the address' );
		$this->assertSame( 'none', Safety::effective_mail( array( 'mail' => 'hold' ) + $with_to, 'none' ) );
		$this->assertSame( 'none', Safety::effective_mail( array( 'mail_to' => '' ) + $with_to, 'filter' ) );
		$this->assertSame( 'send', Safety::effective_mail( array( 'mail' => 'send' ) + $with_to, 'none' ) );

		$this->assertSame( '', Safety::mail_warning( $with_to, 'pre', '' ) );
		$this->assertStringContainsString( 'tuonetti-test@example.com', Safety::mail_warning( $with_to, 'filter', 'fluent-smtp' ) );
		$warning = Safety::mail_warning( array( 'mail_to' => '' ) + $with_to, 'filter', 'fluent-smtp' );
		$this->assertStringContainsString( 'fluent-smtp', $warning );
		$this->assertNotSame( '', $warning );

		Safety::register( $this->settings( $with_to ), 'staging', 'filter' );
		$this->assertFalse( has_filter( 'pre_wp_mail' ) );
		$this->assertTrue( wp_mail( 'client@example.com', 'Hello', 'Body' ) );
		$this->assertSame( 'tuonetti-test@example.com', tests_retrieve_phpmailer_instance()->get_recipient( 'to' )->address );
	}
}
