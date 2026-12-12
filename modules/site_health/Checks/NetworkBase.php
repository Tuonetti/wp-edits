<?php
/**
 * Site health: shared rules for checks that need requests to the site.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Unknown, never a problem, when the site could not ask itself (a firewall or a
 * Cloudflare challenge in the way) or the daily run has not read the facts yet.
 */
abstract class NetworkBase extends Base {

	/**
	 * Network check.
	 */
	public function network(): bool {
		return true;
	}

	/**
	 * @param array<string, mixed> $env Facts.
	 */
	public function run( array $env ): Result {
		if ( 'ok' !== ( $env['loopback'] ?? null ) ) {
			return $this->unknown( __( 'The site could not request its own pages (a firewall, a login or a Cloudflare challenge may be in the way), so this was not checked. WordPress\'s own loopback test in Tools > Site Health shows more.', 'wpe-tuo' ) );
		}
		$net = isset( $env['net'] ) && is_array( $env['net'] ) ? $env['net'] : null;
		if ( null === $net ) {
			return $this->unknown( __( 'Not checked yet. These checks run once a day in the background, or after "Check now".', 'wpe-tuo' ) );
		}
		return $this->assess( $net, $env );
	}

	/**
	 * @param array<string, mixed> $net Facts from Probe::collect().
	 * @param array<string, mixed> $env All facts.
	 */
	abstract protected function assess( array $net, array $env ): Result;
}
