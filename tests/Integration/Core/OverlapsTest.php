<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\Overlaps;
use Tuonetti\WPEdits\Tests\TestCase;

final class OverlapsTest extends TestCase {

	private function active( array $plugins ): void {
		add_filter( 'pre_option_active_plugins', static fn() => $plugins, 20 );
	}

	public function test_reports_active_plugins_only(): void {
		$this->active( array( 'wp-seopress/seopress.php', 'akismet/akismet.php', 'fluent-smtp/fluent-smtp.php' ) );
		$this->assertSame( array( 'wp-seopress/seopress.php' => 'SEOPress' ), Overlaps::active( 'seo' ) );
		$this->assertSame( array( 'fluent-smtp/fluent-smtp.php' => 'FluentSMTP' ), Overlaps::active( 'smtp' ) );
		$this->assertSame( array(), Overlaps::active( 'image_optim' ) );
	}

	public function test_reports_active_theme(): void {
		$this->active( array() );
		add_filter( 'template', static fn() => 'kadence' );
		$this->assertSame( array( 'theme:kadence' => 'Kadence theme' ), Overlaps::active( 'builder' ) );
	}

	public function test_unknown_category_is_empty(): void {
		$this->active( array( 'wp-seopress/seopress.php' ) );
		$this->assertSame( array(), Overlaps::active( 'nope' ) );
	}

	public function test_every_category_in_the_list_is_known(): void {
		$this->assertSame(
			array( 'builder', 'classic', 'consent', 'image_optim', 'login_limit', 'page_cache', 'previews', 'security', 'seo', 'smtp', 'svg', 'xmlrpc_users' ),
			Overlaps::categories()
		);
	}
}
