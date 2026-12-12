<?php
/**
 * Media file names: the clean-up itself.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\MediaFilenames;

/**
 * Works on the name WordPress has already sanitised. Plain string functions only, so a server
 * without the mbstring extension works the same.
 */
final class Name {

	/** Finnish and Swedish letters, mapped before remove_accents() so no locale turns ä into "ae". */
	private const NORDIC = array(
		'ä' => 'a',
		'Ä' => 'A',
		'ö' => 'o',
		'Ö' => 'O',
		'å' => 'a',
		'Å' => 'A',
	);

	/** Capital letters beyond ASCII that strtolower() leaves alone: Latin-1 and common Latin Extended-A. */
	private const LOWER = array(
		'À' => 'à',
		'Á' => 'á',
		'Â' => 'â',
		'Ã' => 'ã',
		'Ä' => 'ä',
		'Å' => 'å',
		'Æ' => 'æ',
		'Ç' => 'ç',
		'È' => 'è',
		'É' => 'é',
		'Ê' => 'ê',
		'Ë' => 'ë',
		'Ì' => 'ì',
		'Í' => 'í',
		'Î' => 'î',
		'Ï' => 'ï',
		'Ð' => 'ð',
		'Ñ' => 'ñ',
		'Ò' => 'ò',
		'Ó' => 'ó',
		'Ô' => 'ô',
		'Õ' => 'õ',
		'Ö' => 'ö',
		'Ø' => 'ø',
		'Ù' => 'ù',
		'Ú' => 'ú',
		'Û' => 'û',
		'Ü' => 'ü',
		'Ý' => 'ý',
		'Þ' => 'þ',
		'Č' => 'č',
		'Ď' => 'ď',
		'Ě' => 'ě',
		'Ł' => 'ł',
		'Ň' => 'ň',
		'Œ' => 'œ',
		'Ř' => 'ř',
		'Š' => 'š',
		'Ť' => 'ť',
		'Ů' => 'ů',
		'Ÿ' => 'ÿ',
		'Ž' => 'ž',
	);

	/**
	 * Clean a file name as the ticked settings say.
	 *
	 * @param string              $name Name as WordPress sanitised it.
	 * @param array<string, mixed> $s    Settings: lowercase, transliterate, dashes.
	 */
	public static function clean( string $name, array $s ): string {
		$clean = $name;
		if ( ! empty( $s['transliterate'] ) ) {
			$clean = remove_accents( strtr( $clean, self::NORDIC ) );
		}
		if ( ! empty( $s['dashes'] ) ) {
			$clean = (string) preg_replace( '/[\s_-]+/', '-', $clean );
			$clean = (string) preg_replace( '/-*\.-*/', '.', $clean );
			$clean = trim( $clean, '-' );
		}
		if ( ! empty( $s['lowercase'] ) ) {
			$clean = strtr( strtolower( $clean ), self::LOWER );
		}
		return '' === trim( $clean, '.-' ) ? $name : $clean;
	}
}
