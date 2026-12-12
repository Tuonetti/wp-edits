<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Cli;

use Tuonetti\WPEdits\Cli\Command;
use Tuonetti\WPEdits\Tests\TestCase;

/**
 * Command-line strings become the value each setting type expects.
 */
final class ParseTest extends TestCase {

	public function test_switch_words(): void {
		foreach ( array( 'yes', 'on', 'true', '1', 'YES' ) as $word ) {
			$this->assertTrue( Command::parse( array( 'type' => 'bool' ), $word ), $word );
		}
		foreach ( array( 'no', 'off', 'false', '0' ) as $word ) {
			$this->assertFalse( Command::parse( array( 'type' => 'bool' ), $word ), $word );
		}
		$this->assertSame( 'maybe', Command::parse( array( 'type' => 'bool' ), 'maybe' ), 'Left for Types to refuse' );
		$this->assertTrue( Command::parse( array( 'type' => 'bool' ), true ), 'A bare --flag' );
	}

	public function test_lists_and_maps(): void {
		$this->assertSame( '5', Command::parse( array( 'type' => 'int' ), ' 5 ' ) );
		$this->assertSame( array( 'a', 'b' ), Command::parse( array( 'type' => 'strings' ), ' a, ,b ' ) );
		$this->assertSame( array( 'a,b' ), Command::parse( array( 'type' => 'strings' ), '["a,b"]' ) );
		$this->assertSame( array(), Command::parse( array( 'type' => 'roles' ), '' ) );
		$this->assertSame( array( 'feed' => '5', 'search' => '20' ), Command::parse( array( 'type' => 'int_map' ), 'feed=5, search=20' ) );
		$this->assertSame( array( 'feed' => 5 ), Command::parse( array( 'type' => 'int_map' ), '{"feed":5}' ) );
		$this->assertSame( array( 'bad' => '' ), Command::parse( array( 'type' => 'int_map' ), 'bad' ), 'Left for Types to refuse' );
	}

	public function test_other_types_and_unknown_keys_pass_through(): void {
		$this->assertSame( ' keep spaces ', Command::parse( array( 'type' => 'text' ), ' keep spaces ' ) );
		$this->assertSame( 'x', Command::parse( array(), 'x' ) );
	}
}
