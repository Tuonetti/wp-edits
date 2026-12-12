<?php
/**
 * Site health check: outgoing email.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when no SMTP plugin sends the site's email.
 */
final class Email extends Base {

	public function id(): string {
		return 'email';
	}

	public function title(): string {
		return __( 'Outgoing email', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$plugins = $env['smtp'] ?? null;
		if ( ! is_array( $plugins ) ) {
			return $this->unknown();
		}
		if ( array() === $plugins ) {
			return $this->result( 'recommended', __( 'Email goes out through PHP\'s own mail function', 'wpe-tuo' ), __( 'Email sent that way often lands in spam or is not delivered at all.', 'wpe-tuo' ) );
		}
		/* translators: %s: plugin name. */
		return $this->result( 'good', sprintf( __( 'Email goes out through %s', 'wpe-tuo' ), implode( ', ', array_map( 'strval', $plugins ) ) ) );
	}
}
