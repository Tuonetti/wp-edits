<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\Tests\TestCase;
use Tuonetti\WPEdits\Updater;

final class UpdaterTest extends TestCase {

	private const QUERY_FILTER = 'puc_request_info_query_args-wp-edits-by-tuonetti';

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		if ( ! is_file( WPE_TUO_DIR . 'lib/plugin-update-checker/plugin-update-checker.php' ) ) {
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( WPE_TUO_DIR . 'scripts/build-lib.php' ) . ' 2>&1' );
		}
	}

	public function test_trusted_urls(): void {
		foreach ( array( 'v2.0.0', 'v1.1.0', 'v10.20.30' ) as $tag ) {
			$this->assertTrue( Updater::is_trusted_package_url( "https://github.com/Tuonetti/wp-edits/releases/download/{$tag}/wp-edits-by-tuonetti.zip" ), $tag );
		}
	}

	public function test_untrusted_urls(): void {
		$base = 'https://github.com/Tuonetti/wp-edits/releases/download/';
		foreach ( array(
			'http://github.com/Tuonetti/wp-edits/releases/download/v2.0.0/wp-edits-by-tuonetti.zip',
			'https://github.com/Tuonetti/wp-edits-fork/releases/download/v2.0.0/wp-edits-by-tuonetti.zip',
			'https://github.com/Someone/wp-edits/releases/download/v2.0.0/wp-edits-by-tuonetti.zip',
			$base . 'v2.0.0/other.zip',
			$base . 'v2.0.0/../x.zip',
			$base . 'v2.0.0/../../../x/wp-edits-by-tuonetti.zip',
			$base . 'v2.0.0/wp-edits-by-tuonetti.zip?x=1',
			$base . 'v2.0.0/wp-edits-by-tuonetti.zip#x',
			$base . 'v2.0/wp-edits-by-tuonetti.zip',
			$base . "v2.0.0/wp-edits-by-tuonetti.zip\n",
			'https://github.com.evil.example/Tuonetti/wp-edits/releases/download/v2.0.0/wp-edits-by-tuonetti.zip',
			'',
		) as $url ) {
			$this->assertFalse( Updater::is_trusted_package_url( $url ), $url );
		}
	}

	public function test_not_registered_on_front_end(): void {
		remove_all_filters( self::QUERY_FILTER );
		Updater::register();
		$this->assertFalse( has_filter( self::QUERY_FILTER ) );
	}

	/**
	 * MainWP reads and applies updates in a signed front-end request, not in
	 * wp-admin. The first read of the update list there must still carry the
	 * plugin's update.
	 */
	public function test_update_list_read_on_the_front_end_carries_the_update(): void {
		remove_all_filters( self::QUERY_FILTER );
		remove_all_filters( 'site_transient_update_plugins' );
		$file = plugin_basename( WPE_TUO_FILE );
		update_site_option(
			'external_updates-wp-edits-by-tuonetti',
			(object) array(
				'lastCheck'       => time(),
				'checkedVersion'  => WPE_TUO_VERSION,
				'update'          => (object) array(
					'slug'         => 'wp-edits-by-tuonetti',
					'version'      => '9.9.9',
					'download_url' => 'https://github.com/Tuonetti/wp-edits/releases/download/v9.9.9/wp-edits-by-tuonetti.zip',
					'filename'     => $file,
					'translations' => array(),
				),
				'updateBaseClass' => 'Plugin\\Update',
			)
		);
		set_site_transient(
			'update_plugins',
			(object) array(
				'last_checked' => time(),
				'response'     => array(),
				'no_update'    => array(),
				'checked'      => array( $file => WPE_TUO_VERSION ),
			)
		);

		Updater::register();
		$this->assertFalse( has_filter( self::QUERY_FILTER ), 'A visitor\'s page view builds nothing' );

		$updates = get_site_transient( 'update_plugins' );
		$this->assertSame( '9.9.9', $updates->response[ $file ]->new_version ?? null, 'The first read already carries the update' );
		delete_site_option( 'external_updates-wp-edits-by-tuonetti' );
	}

	public function test_request_sends_no_site_details(): void {
		set_current_screen( 'dashboard' );
		Updater::register();
		$this->assertNotFalse( has_filter( self::QUERY_FILTER ) );
		$seen = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$seen ) {
				$seen[] = array( $url, $args );
				return array(
					'headers'  => array(),
					'body'     => (string) wp_json_encode(
						array(
							'name'         => 'WP-Edits by Tuonetti',
							'version'      => '1.0.0',
							'download_url' => 'https://github.com/Tuonetti/wp-edits/releases/download/v1.0.0/wp-edits-by-tuonetti.zip',
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
		delete_site_option( 'external_updates-wp-edits-by-tuonetti' );
		do_action( 'puc_cron_check_updates-wp-edits-by-tuonetti' );
		$this->assertNotEmpty( $seen, 'No update request was made' );
		[ $url, $args ] = $seen[0];
		$this->assertSame( WPE_TUO_UPDATE_METADATA_URL, $url );
		$this->assertSame( 'WP-Edits-by-Tuonetti/' . WPE_TUO_VERSION, $args['user-agent'] );
		$this->assertSame( 10, $args['timeout'] );
		$this->assertTrue( $args['sslverify'] );
	}

	public function test_result_with_foreign_package_is_dropped(): void {
		set_current_screen( 'dashboard' );
		Updater::register();
		$info               = new \stdClass();
		$info->download_url = 'https://example.com/wp-edits-by-tuonetti.zip';
		$this->assertNull( apply_filters( 'puc_request_info_result-wp-edits-by-tuonetti', $info, array() ) );
		$info->download_url = 'https://github.com/Tuonetti/wp-edits/releases/download/v2.0.1/wp-edits-by-tuonetti.zip';
		$this->assertSame( $info, apply_filters( 'puc_request_info_result-wp-edits-by-tuonetti', $info, array() ) );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		parent::tear_down();
	}
}
