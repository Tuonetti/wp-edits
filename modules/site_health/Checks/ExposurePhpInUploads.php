<?php
/**
 * Site health check: PHP in uploads.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when the server rules let PHP run in wp-content/uploads. Read from
 * .htaccess on Apache and LiteSpeed; on nginx the rules are outside WordPress.
 */
final class ExposurePhpInUploads extends Base {

	public function id(): string {
		return 'exposure_php_in_uploads';
	}

	public function title(): string {
		return __( 'PHP in the uploads folder', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		switch ( $env['uploads_php'] ?? null ) {
			case 'blocked':
				return $this->result( 'good', __( 'PHP files in the uploads folder do not run', 'wpe-tuo' ) );
			case 'open':
				return $this->result( 'recommended', __( 'PHP files in the uploads folder can run', 'wpe-tuo' ), __( 'If an attacker gets a file uploaded, it could run as code.', 'wpe-tuo' ) );
		}
		return 'nginx' === ( $env['server'] ?? null )
			? $this->unknown( __( 'On nginx the rules live in the server configuration: verify on the server that PHP files in wp-content/uploads do not run.', 'wpe-tuo' ) )
			: $this->unknown( __( 'Could not tell from the server rules: verify on the server that PHP files in wp-content/uploads do not run.', 'wpe-tuo' ) );
	}
}
