<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

final class SettingsPageTest extends HttpTestCase {

	public function test_page_renders_all_groups_without_notices(): void {
		$cookies = $this->login_cookies( 'admin' );
		$this->new_debug_log();
		foreach ( array( 'speed', 'security', 'content', 'admin', 'agency', 'tools' ) as $tab ) {
			$r = $this->get( '/wp-admin/admin.php?page=wpe-tuo-settings&tab=' . $tab, array(), $cookies );
			$this->assertSame( 200, $r->status, $tab );
			$this->assertStringContainsString( 'class="wrap wpe-tuo"', $r->body, $tab );
		}
		$log = $this->new_debug_log();
		$this->assertStringNotContainsString( 'wp-edits-by-tuonetti', $log, $log );
	}

	public function test_old_url_redirects_and_visitors_are_sent_to_login(): void {
		$r = $this->get( '/wp-admin/options-general.php?page=wpe-tuo-settings', array(), $this->login_cookies( 'admin' ) );
		$this->assertSame( 302, $r->status );
		$this->assertStringContainsString( 'admin.php?page=wpe-tuo-settings', $r->header( 'location' ) );
		$this->assertSame( 302, $this->get( '/wp-admin/admin.php?page=wpe-tuo-settings' )->status );
	}
}
