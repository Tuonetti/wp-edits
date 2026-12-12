<?php
/**
 * Block control: hiding blocks on the server and in the editor.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\BlockControl;

/**
 * A list of allowed blocks from the server would also drop every block that only the browser
 * registers, so the server narrows a list only when something else already made one. Everything
 * else is hidden in the editor by hide-blocks.js, which takes the blocks out of the inserter
 * while blocks already in content keep working.
 */
final class Blocks {

	/** Script handle. */
	public const HANDLE = 'wpe-tuo-hide-blocks';

	/**
	 * Remove the hidden blocks from a list of allowed ones; true and false pass through.
	 *
	 * @param mixed        $allowed  True, false or a list of block names.
	 * @param list<string> $hidden   Block names to hide.
	 * @return mixed
	 */
	public static function allowed( $allowed, array $hidden ) {
		if ( ! is_array( $allowed ) ) {
			return $allowed;
		}
		return array_values( array_diff( $allowed, $hidden ) );
	}

	/**
	 * The editor script that takes hidden blocks out of the inserter.
	 *
	 * @param list<string> $hidden Block names to hide.
	 */
	public static function assets( array $hidden ): void {
		wp_enqueue_script( self::HANDLE, WPE_TUO_URL . 'assets/editor/hide-blocks.js', array( 'wp-blocks', 'wp-hooks', 'wp-dom-ready' ), WPE_TUO_VERSION, false );
		wp_add_inline_script( self::HANDLE, 'window.wpeTuoHiddenBlocks = ' . wp_json_encode( $hidden ) . ';', 'before' );
	}
}
