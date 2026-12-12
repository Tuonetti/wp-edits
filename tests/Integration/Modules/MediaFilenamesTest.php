<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Modules;

use Tuonetti\WPEdits\Modules\MediaFilenames\Name;
use Tuonetti\WPEdits\Tests\TestCase;

final class MediaFilenamesTest extends TestCase {

	private const ID = 'media_filenames';

	private const SAMPLE = 'Äiti Ö_kuva  Å.JPG';

	/** What WordPress 6.6 hands the filter for the sample; newer versions strip the accents first. */
	private const FROM_CORE = 'Äiti-Ö_kuva-Å.JPG';

	private const OFF = array(
		'lowercase'     => false,
		'transliterate' => false,
		'dashes'        => false,
	);

	/**
	 * @param array<string, bool> $settings Settings.
	 */
	private function on( array $settings = array() ): void {
		$this->set_modules( array( self::ID ), array( self::ID => $settings ) );
		$this->boot( self::ID );
	}

	public function test_finnish_name(): void {
		$this->on();
		$this->assertSame( 'aiti-o-kuva-a.jpg', sanitize_file_name( self::SAMPLE ) );
		$this->assertSame( 'cafe-uber-ole.png', sanitize_file_name( 'Café Über__Olé.PNG' ) );
		$this->assertSame( 'kuva-2.webp', sanitize_file_name( 'kuva _-_ 2.WebP' ) );
		$this->assertSame( 'readme', sanitize_file_name( 'README' ) );
		$this->assertSame( 'a.jpg', sanitize_file_name( 'Ä.jpg' ) );
		$this->assertSame( 'kesa-2026.tar.gz', sanitize_file_name( 'Kesä_2026_.tar.gz' ) );
		$this->assertSame( 'aiti-o-kuva-a.jpg', Name::clean( self::FROM_CORE, array( 'lowercase' => true, 'transliterate' => true, 'dashes' => true ) ), 'Also where WordPress leaves the letters' );
	}

	public function test_ticks_independent(): void {
		$this->assertSame( 'äiti-ö_kuva-å.jpg', Name::clean( self::FROM_CORE, array( 'lowercase' => true ) + self::OFF ), 'Only lower case, Nordic letters too' );
		$this->assertSame( 'Aiti-O_kuva-A.JPG', Name::clean( self::FROM_CORE, array( 'transliterate' => true ) + self::OFF ) );
		$this->assertSame( 'Äiti-Ö-kuva-Å.JPG', Name::clean( self::FROM_CORE, array( 'dashes' => true ) + self::OFF ) );
		$this->assertSame( self::FROM_CORE, Name::clean( self::FROM_CORE, self::OFF ) );

		$core = sanitize_file_name( self::SAMPLE );
		$this->on( self::OFF );
		$this->assertSame( $core, sanitize_file_name( self::SAMPLE ), 'All unticked: WordPress alone' );
		$this->on( array( 'lowercase' => true ) + self::OFF );
		$this->assertSame( Name::clean( $core, array( 'lowercase' => true ) + self::OFF ), sanitize_file_name( self::SAMPLE ) );
		$this->assertStringContainsString( '_', sanitize_file_name( self::SAMPLE ), 'Underscores kept without the dashes tick' );
	}

	public function test_no_mbstring_needed(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 3 ) . '/modules/media_filenames/Name.php' );
		$this->assertNotSame( '', $source );
		$this->assertDoesNotMatchRegularExpression( '/\b(mb_[a-z_]+|iconv|transliterator_[a-z_]+)\s*\(/i', $source );
	}
}
