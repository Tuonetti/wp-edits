<?php
/**
 * Signed tokens for links and requests that must not be forged.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Tokens look like "<expires>.<hex HMAC-SHA256>". The key is derived from the
 * site's auth salt and the token's purpose, so a token made for one use never
 * works for another. Expires 0 means the token does not expire.
 */
final class Signer {

	/** Longest token looked at; anything longer is refused unread. */
	private const MAX_TOKEN_LENGTH = 80;

	/**
	 * Sign a payload for one purpose.
	 *
	 * @param string $purpose What the token is for, e.g. "preview".
	 * @param string $payload What it vouches for, e.g. a post ID.
	 * @param int    $expires Unix time after which it fails; 0 for never.
	 */
	public static function sign( string $purpose, string $payload, int $expires = 0 ): string {
		$expires = max( 0, $expires );
		return $expires . '.' . self::mac( $purpose, $payload, $expires );
	}

	/**
	 * Check a token in constant time. Malformed or expired tokens fail.
	 *
	 * @param string $purpose What the token must be for.
	 * @param string $payload What it must vouch for.
	 * @param string $token   The token as received.
	 */
	public static function verify( string $purpose, string $payload, string $token ): bool {
		if ( strlen( $token ) > self::MAX_TOKEN_LENGTH || 1 !== preg_match( '/^(0|[1-9][0-9]{0,11})\.([0-9a-f]{64})$/D', $token, $parts ) ) {
			return false;
		}
		$expires = (int) $parts[1];
		if ( 0 !== $expires && $expires < time() ) {
			return false;
		}
		return hash_equals( self::mac( $purpose, $payload, $expires ), $parts[2] );
	}

	/**
	 * @param string $purpose Purpose.
	 * @param string $payload Payload.
	 * @param int    $expires Expiry.
	 */
	private static function mac( string $purpose, string $payload, int $expires ): string {
		$key = hash_hmac( 'sha256', 'wpe_tuo:' . $purpose, wp_salt( 'auth' ) );
		return hash_hmac( 'sha256', $expires . "\n" . strlen( $payload ) . "\n" . $payload, $key );
	}
}
