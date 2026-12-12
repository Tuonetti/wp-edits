<?php
/**
 * Header and footer code: printing it, and who may change it.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\HeaderFooterCode;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Options;

/**
 * The code is stored and printed as text. Nothing here evaluates it.
 */
final class Code {

	/** Setting key => [hook, priority]. */
	public const PLACES = array(
		'head'   => array( 'wp_head', 99 ),
		'body'   => array( 'wp_body_open', 1 ),
		'footer' => array( 'wp_footer', 99 ),
	);

	/**
	 * Print one box's code, unless the visitor is an administrator and they are skipped.
	 *
	 * @param string $code Code as stored.
	 * @param bool   $skip Leave it out for users who may manage options.
	 */
	public static function print( string $code, bool $skip ): void {
		if ( $skip && current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the box exists to print code as written; only unfiltered_html users can change it (normalize()).
		echo "\n" . $code . "\n";
	}

	/**
	 * Refuse a change to any code box from someone who may not post unfiltered HTML, or who is
	 * not on the allow-list while Client mode is on. WP-CLI may change it.
	 *
	 * @param array<string, mixed> $settings Settings about to be stored.
	 * @param int                  $actor    Who saves; 0 for WP-CLI.
	 * @param bool                 $on       Whether the module will be on.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function normalize( array $settings, int $actor = 0, bool $on = true ): array|\WP_Error {
		unset( $on );
		$stored  = Options::settings( 'header_footer_code' );
		$changed = false;
		foreach ( array_keys( self::PLACES ) as $key ) {
			if ( (string) ( $settings[ $key ] ?? '' ) !== (string) ( $stored[ $key ] ?? '' ) ) {
				$changed = true;
			}
		}
		if ( ! $changed || self::may_edit( $actor ) ) {
			return $settings;
		}
		return new \WP_Error( 'wpe_tuo_code_forbidden', __( 'Only users who may post unfiltered HTML can change the header and footer code.', 'wpe-tuo' ) );
	}

	/**
	 * @param int $actor User ID; 0 for WP-CLI.
	 */
	private static function may_edit( int $actor ): bool {
		if ( 0 === $actor ) {
			return defined( 'WP_CLI' ) && WP_CLI;
		}
		if ( ! user_can( $actor, 'unfiltered_html' ) ) {
			return false;
		}
		return ! Access::client_mode_on() || Access::is_allowlisted( $actor );
	}
}
