<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Brand;
use Tuonetti\WPEdits\Modules\LoginBranding\Login;
use Tuonetti\WPEdits\Tests\TestCase;

final class LoginBrandingTest extends TestCase {

	private const ID = 'login_branding';

	private function on(): void {
		remove_all_actions( 'login_enqueue_scripts' );
		remove_all_actions( 'login_footer' );
		remove_all_filters( 'login_headerurl' );
		remove_all_filters( 'login_headertext' );
		$this->set_modules( array( self::ID ) );
		$this->boot( self::ID );
	}

	public function test_login_logo_links_home_and_footer_line(): void {
		update_option( 'blogname', 'Leipomo & Kahvila <b>' );
		$this->on();
		$this->assertSame( home_url(), apply_filters( 'login_headerurl', 'https://wordpress.org/' ) );
		// Core prints this text without escaping, so it must arrive escaped.
		$text = (string) apply_filters( 'login_headertext', 'Powered by WordPress' );
		$this->assertStringContainsString( 'Leipomo &amp; Kahvila', $text );
		$this->assertStringNotContainsString( '<b>', $text );

		ob_start();
		do_action( 'login_footer' );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Site maintained by Tuonetti', $html );
		$this->assertStringContainsString( 'href="mailto:' . Brand::SUPPORT_EMAIL . '"', $html );
	}

	public function test_no_external_assets(): void {
		$this->on();
		do_action( 'login_enqueue_scripts' );
		$this->assertTrue( wp_style_is( Login::HANDLE, 'enqueued' ) );
		foreach ( wp_styles()->queue as $handle ) {
			$src = (string) wp_styles()->registered[ $handle ]->src;
			if ( '' !== $src && str_starts_with( $handle, 'wpe-tuo' ) ) {
				$this->assertStringStartsWith( WPE_TUO_URL, $src );
			}
		}
		$css = (string) file_get_contents( WPE_TUO_DIR . 'assets/login.css' );
		$this->assertDoesNotMatchRegularExpression( '#(https?:)?//#', $css, 'No outside requests from the login page' );
		$this->assertStringContainsString( 'brand/horizontal.svg', $css, 'The colour logo comes from the plugin' );
		$this->assertStringContainsString( strtolower( Brand::BLUE ), strtolower( $css ) );
	}
}
