<?php
/**
 * Site health check: file editor.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended while the theme and plugin file editor is available.
 */
final class ExposureFileEditor extends Base {

	public function id(): string {
		return 'exposure_file_editor';
	}

	public function title(): string {
		return __( 'Theme and plugin file editor', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$on = $env['file_editor'] ?? null;
		if ( ! is_bool( $on ) ) {
			return $this->unknown();
		}
		return $on
			? $this->result( 'recommended', __( 'The theme and plugin file editor is on', 'wpe-tuo' ), __( 'Anyone who gets into an administrator account can change the site\'s code from the browser.', 'wpe-tuo' ) )
			: $this->result( 'good', __( 'The theme and plugin file editor is off', 'wpe-tuo' ) );
	}
}
