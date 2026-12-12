<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Admin\Fields;
use Tuonetti\WPEdits\ModuleIndex;
use Tuonetti\WPEdits\Modules\UserPrivacy\Nicenames;
use Tuonetti\WPEdits\Modules\UserPrivacy\Privacy;
use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Settings;
use Tuonetti\WPEdits\Tests\TestCase;

final class UserPrivacyTest extends TestCase {

	private const ID = 'user_privacy';

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->set_modules( array( self::ID ) );
		$this->boot( self::ID );
	}

	public function tear_down(): void {
		unset( $_GET['user'], $_REQUEST['user'], $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	private function author( string $login, string $display ): int {
		return self::factory()->user->create(
			array(
				'role'         => 'author',
				'user_login'   => $login,
				'display_name' => $display,
			)
		);
	}

	/**
	 * Call the fix handler as admin-post.php would for $user.
	 */
	private function fix( int $user, bool $with_nonce = true ): string {
		$_GET['user']     = (string) $user;
		$_REQUEST['user'] = (string) $user;
		if ( $with_nonce ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( Nicenames::ACTION . '_' . $user );
		}
		return $this->redirect_of( array( Nicenames::class, 'fix' ) );
	}

	public function test_removed_users_sitemap_answers_404(): void {
		// WordPress before 7.0 serves the home page with 200 for a sitemap whose provider is gone.
		$this->assertSame( 0, has_action( 'template_redirect', array( Privacy::class, 'missing_sitemap' ) ), 'Before core renders sitemaps' );
		set_query_var( 'sitemap', 'posts' );
		Privacy::missing_sitemap();
		$this->assertFalse( is_404() );
		set_query_var( 'sitemap', 'users' );
		Privacy::missing_sitemap();
		$this->assertTrue( is_404() );
	}

	public function test_flags_accounts_whose_url_name_is_the_login(): void {
		$flagged = $this->author( 'jdoe', 'Jane Doe' );
		$fine    = $this->author( 'msmith', 'Mary Smith' );
		wp_update_user(
			array(
				'ID'            => $fine,
				'user_nicename' => 'mary-smith',
			)
		);
		$ids = array_column( Nicenames::flagged(), 'ID' );
		$this->assertContains( $flagged, $ids );
		$this->assertNotContains( $fine, $ids );

		wp_set_current_user( $this->admin );
		ob_start();
		Fields::card( self::ID, ModuleIndex::get( self::ID ), Settings::catalogue( self::ID ), true, Options::settings( self::ID ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'jdoe', $html );
		$this->assertMatchesRegularExpression( '#<a href="[^"]*admin-post\.php\?action=wpe_tuo_fix_nicename&\#038;user=' . $flagged . '&\#038;_wpnonce=[0-9a-f]+"#', $html );
	}

	public function test_nicename_fix_refused_without_nonce_or_cap(): void {
		$user = $this->author( 'jdoe', 'Jane Doe' );
		wp_set_current_user( $this->admin );
		try {
			$this->fix( $user, false );
			$this->fail( 'Fixed without a nonce' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 'jdoe', get_userdata( $user )->user_nicename );
		}

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		try {
			$this->fix( $user );
			$this->fail( 'Fixed by an editor' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertSame( 'jdoe', get_userdata( $user )->user_nicename );
	}

	public function test_nicename_fix_changes_slug(): void {
		$jane  = $this->author( 'jdoe', 'Jane Doe' );
		$same  = $this->author( 'plain', 'plain' );
		$taken = $this->author( 'jsmith', 'Jane Doe' );
		wp_set_current_user( $this->admin );

		$this->assertStringContainsString( 'page=wpe-tuo-settings', $this->fix( $jane ) );
		clean_user_cache( $jane );
		$this->assertSame( 'jane-doe', get_userdata( $jane )->user_nicename );

		$this->fix( $same );
		clean_user_cache( $same );
		$this->assertSame( 'user-' . $same, get_userdata( $same )->user_nicename, 'Display name equal to the login' );

		$this->fix( $taken );
		clean_user_cache( $taken );
		$this->assertSame( 'user-' . $taken, get_userdata( $taken )->user_nicename, 'Display name already used by another account' );
		$this->assertSame( 'jsmith', get_userdata( $taken )->user_login, 'The login stays' );
	}
}
