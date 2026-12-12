<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Tests\TestCase;

final class SvgUploadsTest extends TestCase {

	private const ID = 'svg_uploads';

	/** @var list<string> Files to remove after the test. */
	private array $files = array();

	public function set_up(): void {
		parent::set_up();
		$this->set_modules( array( self::ID ) );
		$this->boot( self::ID );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		parent::tear_down();
	}

	/** A temporary copy of a fixture, as PHP would leave an upload. */
	private function tmp( string $fixture, ?string $contents = null ): string {
		$tmp = (string) wp_tempnam( 'svg-test' );
		file_put_contents( $tmp, $contents ?? (string) file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/svg/' . $fixture ) );
		$this->files[] = $tmp;
		return $tmp;
	}

	/**
	 * Send a file through WordPress's real upload handling (the sideload path: the
	 * prefilter, the file type and content checks, the move into uploads).
	 *
	 * @return array<string, mixed> wp_handle_sideload() result.
	 */
	private function upload( string $fixture, string $name, string $type = 'image/svg+xml', ?string $contents = null ): array {
		$tmp    = $this->tmp( $fixture, $contents );
		$file   = array(
			'name'     => $name,
			'type'     => $type,
			'tmp_name' => $tmp,
			'error'    => 0,
			'size'     => (int) filesize( $tmp ),
		);
		$result = wp_handle_sideload( $file, array( 'test_form' => false ) );
		if ( isset( $result['file'] ) ) {
			$this->files[] = (string) $result['file'];
		}
		return $result;
	}

	private function saved( array $result ): string {
		$this->assertArrayNotHasKey( 'error', $result, (string) ( $result['error'] ?? '' ) );
		$this->assertSame( 'image/svg+xml', $result['type'] );
		return (string) file_get_contents( (string) $result['file'] );
	}

	public function test_script_and_handlers_removed(): void {
		$clean = $this->saved( $this->upload( 'script.svg', 'logo.svg' ) );
		foreach ( array( '<script', 'svg-script', 'onload', 'onclick', 'javascript:', 'foreignObject', 'iframe' ) as $gone ) {
			$this->assertStringNotContainsStringIgnoringCase( $gone, $clean, $gone );
		}
		$this->assertStringContainsString( '<rect', $clean, 'The drawing stays' );
		$this->assertTrue( has_filter( 'wp_handle_upload_prefilter' ) > 0, 'Normal uploads are cleaned too' );
	}

	public function test_external_references_removed(): void {
		$clean = $this->saved( $this->upload( 'external-href.svg', 'icons.svg' ) );
		$this->assertStringNotContainsString( 'evil.example', $clean );
		$this->assertStringContainsString( '#dot', $clean, 'References inside the file stay' );
	}

	public function test_role_not_listed_refused(): void {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$this->assertArrayNotHasKey( 'svg', get_allowed_mime_types( $editor ), 'Editors are not on the list' );
		$tmp    = $this->tmp( 'clean.svg' );
		$before = (string) file_get_contents( $tmp );
		$result = apply_filters(
			'wp_handle_upload_prefilter',
			array(
				'name'     => 'logo.svg',
				'type'     => 'image/svg+xml',
				'tmp_name' => $tmp,
				'error'    => 0,
				'size'     => strlen( $before ),
			)
		);
		$this->assertIsString( $result['error'] );
		$this->assertStringContainsString( 'not allowed', $result['error'] );
		$this->assertSame( $before, file_get_contents( $tmp ), 'A refusal changes nothing' );
		$this->assertArrayHasKey( 'error', $this->upload( 'clean.svg', 'logo.svg' ) );

		$this->set_modules( array( self::ID ), array( self::ID => array( 'roles' => array( 'administrator', 'editor' ) ) ) );
		$this->_restore_hooks();
		$this->_backup_hooks();
		$this->boot( self::ID );
		$this->assertSame( 'image/svg+xml', get_allowed_mime_types( $editor )['svg'] ?? null, 'Listed roles may upload' );
		$this->saved( $this->upload( 'clean.svg', 'logo.svg' ) );

		$this->set_modules( array( self::ID ), array( self::ID => array( 'roles' => array( 'subscriber' ) ) ) );
		$this->_restore_hooks();
		$this->_backup_hooks();
		$this->boot( self::ID );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertArrayHasKey( 'error', $this->upload( 'clean.svg', 'logo.svg' ), 'A listed role still needs the Upload files permission' );
	}

	public function test_svgz_refused(): void {
		$bomb = (string) file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/svg/bomb.svgz' );
		foreach (
			array(
				array( 'bomb.svgz', 'image/svg+xml' ),
				array( 'bomb.svg', 'image/svg+xml-compressed' ),
				array( 'bomb.svg', 'image/svg+xml' ),
			) as [ $name, $type ]
		) {
			$result = $this->upload( 'bomb.svgz', $name, $type, $bomb );
			$this->assertArrayHasKey( 'error', $result, "{$name} {$type}" );
			$this->assertStringContainsString( 'Compressed', (string) $result['error'], "{$name} {$type}" );
		}
	}

	public function test_broken_svg_refused(): void {
		foreach ( array( '<svg xmlns="http://www.w3.org/2000/svg"><rect', 'not an svg at all', '' ) as $broken ) {
			$result = $this->upload( 'clean.svg', 'broken.svg', 'image/svg+xml', $broken );
			$this->assertArrayHasKey( 'error', $result, $broken );
		}
	}

	public function test_media_library_gets_dimensions(): void {
		$result = $this->upload( 'clean.svg', 'banner.svg' );
		$this->saved( $result );
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => (string) $result['file'],
				'post_mime_type' => 'image/svg+xml',
			)
		);
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, (string) $result['file'] ) );
		$meta = wp_get_attachment_metadata( $id );
		$this->assertSame( 120, $meta['width'] ?? null, 'Width from the viewBox' );
		$this->assertSame( 60, $meta['height'] ?? null );

		$src = wp_get_attachment_image_src( $id, 'full' );
		$this->assertIsArray( $src );
		$this->assertSame( array( wp_get_attachment_url( $id ), 120, 60 ), array_slice( $src, 0, 3 ) );
		$this->assertStringContainsString( 'width="120"', wp_get_attachment_image( $id, 'full' ) );

		$js = wp_prepare_attachment_for_js( $id );
		$this->assertSame( 120, $js['width'] );
		$this->assertSame( 60, $js['height'] );
		$this->assertSame( wp_get_attachment_url( $id ), $js['sizes']['full']['url'] ?? null );

		$sized = $this->upload( 'script.svg', 'sized.svg' );
		$this->saved( $sized );
		$sized_id = self::factory()->attachment->create_object(
			array(
				'file'           => (string) $sized['file'],
				'post_mime_type' => 'image/svg+xml',
			)
		);
		$this->assertSame( array( 200, 100 ), array_slice( (array) wp_get_attachment_image_src( $sized_id, 'full' ), 1, 2 ), 'Width and height attributes win over the viewBox, even without metadata' );
	}

	public function test_cleaned_file_passes_the_content_check_where_fileinfo_disagrees(): void {
		$result = apply_filters(
			'wp_check_filetype_and_ext',
			array(
				'ext'             => false,
				'type'            => false,
				'proper_filename' => false,
			),
			'/tmp/not-cleaned.svg',
			'logo.svg',
			get_allowed_mime_types(),
			'text/xml'
		);
		$this->assertFalse( $result['type'], 'Only files cleaned in this request' );
		$tmp = $this->tmp( 'clean.svg' );
		apply_filters(
			'wp_handle_sideload_prefilter',
			array(
				'name'     => 'logo.svg',
				'type'     => 'image/svg+xml',
				'tmp_name' => $tmp,
				'error'    => 0,
				'size'     => (int) filesize( $tmp ),
			)
		);
		$result = apply_filters(
			'wp_check_filetype_and_ext',
			array(
				'ext'             => false,
				'type'            => false,
				'proper_filename' => false,
			),
			$tmp,
			'logo.svg',
			get_allowed_mime_types(),
			'text/xml'
		);
		$this->assertSame( 'svg', $result['ext'] );
		$this->assertSame( 'image/svg+xml', $result['type'] );
	}

	/**
	 * Write a file the way XML-RPC and importers do (wp_upload_bits, no upload
	 * handler) and attach it with the type the client claimed.
	 */
	private function attach_without_handlers( string $name, string $bits, string $claimed_type ): string {
		$upload = wp_upload_bits( $name, null, $bits );
		$this->assertEmpty( $upload['error'], (string) $upload['error'] );
		$this->files[] = (string) $upload['file'];
		wp_insert_attachment(
			array(
				'post_title'     => $name,
				'post_content'   => '',
				'post_status'    => 'inherit',
				'post_mime_type' => $claimed_type,
			),
			(string) $upload['file']
		);
		return (string) file_get_contents( (string) $upload['file'] );
	}

	public function test_svg_written_outside_the_upload_handlers_is_cleaned_when_attached(): void {
		$dirty = (string) file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/svg/script.svg' );
		foreach ( array( 'image/svg+xml', 'image/png' ) as $claimed ) {
			$stored = $this->attach_without_handlers( 'xmlrpc.svg', $dirty, $claimed );
			$this->assertStringNotContainsStringIgnoringCase( '<script', $stored, $claimed );
			$this->assertStringNotContainsStringIgnoringCase( 'onload', $stored, $claimed );
			$this->assertStringContainsString( '<rect', $stored, "The drawing stays ({$claimed})" );
		}
	}

	public function test_svg_that_cannot_be_cleaned_is_emptied_when_attached_outside_the_handlers(): void {
		$stored = $this->attach_without_handlers( 'broken.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect', 'image/svg+xml' );
		$this->assertSame( '', $stored );
	}
}
