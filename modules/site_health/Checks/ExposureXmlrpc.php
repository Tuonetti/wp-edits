<?php
/**
 * Site health check: XML-RPC.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when xmlrpc.php answers. Good without a request when WP-Edits Hardening turned it off.
 */
final class ExposureXmlrpc extends NetworkBase {

	public function id(): string {
		return 'exposure_xmlrpc';
	}

	public function title(): string {
		return __( 'XML-RPC', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		if ( true === ( $env['xmlrpc_off'] ?? null ) ) {
			return $this->result( 'good', __( 'XML-RPC is turned off by WP-Edits Hardening', 'wpe-tuo' ) );
		}
		return parent::run( $env );
	}

	protected function assess( array $net, array $env ): Result {
		$answers = $net['xmlrpc'] ?? null;
		if ( ! is_bool( $answers ) ) {
			return $this->unknown();
		}
		return $answers
			? $this->result( 'recommended', __( 'xmlrpc.php answers requests', 'wpe-tuo' ), __( 'Attackers use XML-RPC to guess passwords many at a time and to send pingback spam.', 'wpe-tuo' ) )
			: $this->result( 'good', __( 'xmlrpc.php does not answer', 'wpe-tuo' ) );
	}
}
