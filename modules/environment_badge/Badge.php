<?php
/**
 * Environment badge: the admin bar item.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\EnvironmentBadge;

/**
 * One coloured label per environment type, white text on a colour with enough contrast.
 */
final class Badge {

	/** Colour per environment type. */
	public const COLOURS = array(
		'production'  => '#008a20',
		'staging'     => '#b45309',
		'development' => '#2271b1',
		'local'       => '#646970',
	);

	/**
	 * @param mixed $bar The admin bar.
	 */
	public static function admin_bar( $bar ): void {
		if ( $bar instanceof \WP_Admin_Bar ) {
			self::add( $bar, wp_get_environment_type() );
		}
	}

	/**
	 * Add the badge for an environment type.
	 *
	 * @param \WP_Admin_Bar $bar The admin bar.
	 * @param string        $env Environment type.
	 */
	public static function add( \WP_Admin_Bar $bar, string $env ): void {
		$env    = isset( self::COLOURS[ $env ] ) ? $env : 'production';
		$colour = self::COLOURS[ $env ];
		$bar->add_node(
			array(
				'id'     => 'wpe-tuo-env',
				'parent' => 'top-secondary',
				'title'  => '<span style="display:inline-block;padding:0 8px;border-radius:3px;background:' . esc_attr( $colour ) . ';color:#fff;font-weight:600;line-height:24px;margin-top:4px;">' . esc_html( self::label( $env ) ) . '</span>',
				'meta'   => array( 'title' => __( 'Environment type of this site', 'wpe-tuo' ) ),
			)
		);
	}

	/**
	 * The label shown for an environment type.
	 *
	 * @param string $env Environment type.
	 */
	public static function label( string $env ): string {
		switch ( $env ) {
			case 'staging':
				return __( 'Staging', 'wpe-tuo' );
			case 'development':
				return __( 'Development', 'wpe-tuo' );
			case 'local':
				return __( 'Local', 'wpe-tuo' );
			default:
				return __( 'Production', 'wpe-tuo' );
		}
	}
}
