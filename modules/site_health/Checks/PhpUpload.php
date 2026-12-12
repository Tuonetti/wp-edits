<?php
/**
 * Site health check: largest upload.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * The smaller of upload_max_filesize and post_max_size; recommended under 32 MB.
 */
final class PhpUpload extends Base {

	public function id(): string {
		return 'php_upload';
	}

	public function title(): string {
		return __( 'Largest upload', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$php    = $this->php( $env );
		$upload = self::bytes( $php['upload_max_filesize'] ?? null );
		$post   = self::bytes( $php['post_max_size'] ?? null );
		if ( null === $upload || null === $post ) {
			return $this->unknown();
		}
		$largest = min( $upload, $post <= 0 ? PHP_INT_MAX : $post );
		/* translators: %s: size, e.g. "32 MB". */
		$label = sprintf( __( 'The largest file that can be uploaded is %s', 'wpe-tuo' ), self::mb( $largest ) );
		return $this->result( $largest < 32 * MB_IN_BYTES ? 'recommended' : 'good', $label );
	}
}
