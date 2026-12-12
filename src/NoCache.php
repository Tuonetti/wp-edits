<?php
/**
 * Headers for responses no cache may keep.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * For caches that ignore Cache-Control: nginx set up with fastcgi_ignore_headers,
 * CDNs and LiteSpeed. Sent beside "Cache-Control: no-store, private" on pages that
 * an access link or preview link opens.
 */
final class NoCache {

	public const HEADERS = array(
		'X-Accel-Expires'           => '0',
		'CDN-Cache-Control'         => 'no-store',
		'X-LiteSpeed-Cache-Control' => 'no-cache',
	);
}
