<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\Plugin;
use Tuonetti\WPEdits\Tests\TestCase;

final class TranslationTest extends TestCase {

	public function tear_down(): void {
		remove_all_filters( 'locale' );
		unload_textdomain( 'wpe-tuo' );
		parent::tear_down();
	}

	private function finnish(): void {
		add_filter( 'locale', static fn(): string => 'fi' );
		unload_textdomain( 'wpe-tuo' );
		Plugin::load_textdomain();
	}

	public function test_finnish_site_reads_finnish(): void {
		$this->finnish();
		$this->assertSame( 'Sivustoa ylläpitää Tuonetti. Tuki: %s', __( 'Site maintained by Tuonetti. Support: %s', 'wpe-tuo' ) );
		$this->assertSame( '%s (kopio)', __( '%s (copy)', 'wpe-tuo' ) );
		$this->assertSame( 'Sivuston toteuttaa Tuonetti', __( 'This site is built by Tuonetti', 'wpe-tuo' ) );
		$this->assertSame( 'Palaamme pian', __( 'We\'ll be back soon', 'wpe-tuo' ) );
		$this->assertSame( 'Avautuu pian', __( 'Opening soon', 'wpe-tuo' ) );
		$this->assertSame( 'Tuonetti valvoo tämän sivuston palvelinympäristöä.', __( 'Tuonetti monitors this site\'s hosting.', 'wpe-tuo' ) );
	}

	public function test_english_site_stays_english(): void {
		unload_textdomain( 'wpe-tuo' );
		Plugin::load_textdomain();
		$this->assertSame( 'Opening soon', __( 'Opening soon', 'wpe-tuo' ) );
	}
}
