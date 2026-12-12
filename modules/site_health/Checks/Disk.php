<?php
/**
 * Site health check: disk space.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth\Checks;

use Tuonetti\WPEdits\Modules\SiteHealth\Result;

/**
 * Critical under 3% free or when uploads cannot be written, recommended under 10% free.
 */
final class Disk extends Base {

	public function id(): string {
		return 'disk';
	}

	public function title(): string {
		return __( 'Disk space', 'wpe-tuo' );
	}

	public function run( array $env ): Result {
		$disk = isset( $env['disk'] ) && is_array( $env['disk'] ) ? $env['disk'] : array();
		if ( false === ( $disk['uploads_writable'] ?? null ) ) {
			return $this->result( 'critical', __( 'The uploads folder cannot be written to', 'wpe-tuo' ), __( 'New images and files cannot be uploaded.', 'wpe-tuo' ) );
		}
		$free  = $disk['free'] ?? null;
		$total = $disk['total'] ?? null;
		if ( ! is_numeric( $free ) || ! is_numeric( $total ) || (float) $total <= 0 ) {
			return $this->unknown();
		}
		$percent = (float) $free / (float) $total * 100;
		/* translators: %s: percentage. */
		$label = sprintf( __( '%s%% of the disk is free', 'wpe-tuo' ), number_format_i18n( $percent, $percent < 10 ? 1 : 0 ) );
		if ( $percent < 3 ) {
			return $this->result( 'critical', $label, __( 'When the disk fills up, the site, its database and its backups stop working.', 'wpe-tuo' ) );
		}
		return $this->result( $percent < 10 ? 'recommended' : 'good', $label );
	}
}
