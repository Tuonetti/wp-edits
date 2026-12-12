<?php
/**
 * Site health check: user called admin.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Recommended when a user is called "admin", the first name password guessers try.
 */
final class ExposureAdminUser extends Base {

	public function id(): string {
		return 'exposure_admin_user';
	}

	public function title(): string {
		return __( 'User called admin', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$found = $env['admin_user'] ?? null;
		if ( ! is_bool( $found ) ) {
			return $this->unknown();
		}
		return $found
			? $this->result( 'recommended', __( 'A user is called "admin"', 'wpe-tuo' ), __( 'It is the first user name password guessers try.', 'wpe-tuo' ) )
			: $this->result( 'good', __( 'No user is called "admin"', 'wpe-tuo' ) );
	}
}
