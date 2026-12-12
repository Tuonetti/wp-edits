<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Http;

final class ZeroCostTest extends HttpTestCase {

	/**
	 * What the plugin costs a page view, from the probe mu-plugin.
	 *
	 * @return array{files: list<string>, hooks: list<string>, assets: list<string>}
	 */
	protected function probe( string $path = '/' ): array {
		$body = $this->get( $path, array( 'X-WPE-Probe' => '1' ) )->body;
		$this->assertSame( 1, preg_match( '/<!--wpe-probe:(\{.*\})-->/s', $body, $m ), 'probe output missing' );
		return json_decode( $m[1], true );
	}

	public function test_all_off_matches_baseline(): void {
		$this->set_modules( array() );
		$this->wp( 'option', 'update', 'wpe_tuo_db_version', $this->wp( 'eval', 'echo WPE_TUO_VERSION;' ) );
		$probe    = $this->probe();
		$baseline = json_decode( (string) file_get_contents( __DIR__ . '/baselines/zero-cost.json' ), true );
		$this->assertSame( $baseline, $probe );
		$this->assertSame( array(), $probe['assets'] );
	}
}
