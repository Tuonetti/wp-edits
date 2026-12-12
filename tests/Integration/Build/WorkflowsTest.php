<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Build;

use Tuonetti\WPEdits\Tests\TestCase;

/**
 * Every workflow that runs the HTTP suite must really run the 1.1.0 upgrade test:
 * full history, so the 1.1.0 commit is there, and the flag that turns a missing commit
 * into a failure instead of a skip.
 */
final class WorkflowsTest extends TestCase {

	public function test_workflows_that_run_the_http_suite_cannot_skip_the_real_upgrade_test(): void {
		$checked = 0;
		foreach ( glob( WPE_TUO_DIR . '/.github/workflows/*.yml' ) ?: array() as $file ) {
			$yaml = (string) file_get_contents( $file );
			if ( 1 !== preg_match( '/composer test\b(?!:int)|test:http|--testsuite http/', $yaml ) ) {
				continue;
			}
			++$checked;
			$name = basename( $file );
			$this->assertMatchesRegularExpression( '/actions\/checkout@[^\n]*\n(?:\s+#[^\n]*\n|\s+[a-z-]+:[^\n]*\n)*?\s+fetch-depth: 0\n/', $yaml, $name . ': checkout with full history' );
			$this->assertMatchesRegularExpression( '/^\s+WPE_TUO_REQUIRE_LEGACY: \'1\'$/m', $yaml, $name . ': a missing 1.1.0 commit fails the run' );
		}
		$this->assertGreaterThanOrEqual( 3, $checked, 'CI, nightly and release all run the HTTP suite' );
	}
}
