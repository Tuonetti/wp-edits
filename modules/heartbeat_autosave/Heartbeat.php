<?php
/**
 * Callbacks of the heartbeat and autosave module.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\HeartbeatAutosave;

/**
 * Where the heartbeat runs and what each filter returns.
 */
final class Heartbeat {

	/** Admin screens counted as the editor. */
	private const EDITOR_SCREENS = array( 'post.php', 'post-new.php', 'site-editor.php' );

	/** Custom heartbeat interval in seconds. */
	public static int $interval = 60;

	/** Autosave interval in seconds. */
	public static int $autosave = 0;

	/** Revisions to keep for every type; -1 leaves WordPress's own limit. */
	public static int $revisions = -1;

	/** @var array<string, int> Revisions to keep per post type. */
	public static array $by_type = array();

	/**
	 * The place a request belongs to: front, editor or dashboard.
	 *
	 * @param bool   $is_admin Whether this is a wp-admin request.
	 * @param string $pagenow  The admin file requested.
	 */
	public static function place( bool $is_admin, string $pagenow ): string {
		if ( ! $is_admin ) {
			return 'front';
		}
		return in_array( $pagenow, self::EDITOR_SCREENS, true ) ? 'editor' : 'dashboard';
	}

	/**
	 * Heartbeat off here: scripts that need it (autosave, login check) are not printed either.
	 */
	public static function deregister(): void {
		wp_deregister_script( 'heartbeat' );
	}

	/**
	 * @param mixed $settings Heartbeat settings.
	 * @return array<string, mixed>
	 */
	public static function interval( mixed $settings ): array {
		$settings             = is_array( $settings ) ? $settings : array();
		$settings['interval'] = self::$interval;
		return $settings;
	}

	/**
	 * @param mixed $settings Block editor settings.
	 * @return mixed
	 */
	public static function autosave( mixed $settings ): mixed {
		if ( is_array( $settings ) ) {
			$settings['autosaveInterval'] = self::$autosave;
		}
		return $settings;
	}

	/**
	 * @param mixed $num  Revisions WordPress would keep.
	 * @param mixed $post The post.
	 * @return mixed
	 */
	public static function revisions( mixed $num, mixed $post ): mixed {
		$type = $post instanceof \WP_Post ? $post->post_type : '';
		if ( isset( self::$by_type[ $type ] ) ) {
			return self::$by_type[ $type ];
		}
		return -1 === self::$revisions ? $num : self::$revisions;
	}
}
