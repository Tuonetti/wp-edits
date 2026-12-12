<?php
declare(strict_types=1);

namespace Tuonetti\WPEdits\Tests\Core;

use Tuonetti\WPEdits\Tests\TestCase;
use Tuonetti\WPEdits\Types;

final class TypesTest extends TestCase {

	private function refused( array $field, mixed $value ): void {
		$this->assertWPError( Types::validate( $field, $value ), 'Accepted: ' . var_export( $value, true ) );
	}

	public function test_bool_accepts_only_clear_values(): void {
		$field = array( 'type' => 'bool' );
		$this->assertTrue( Types::validate( $field, true ) );
		$this->assertFalse( Types::validate( $field, false ) );
		$this->assertTrue( Types::validate( $field, '1' ) );
		$this->assertFalse( Types::validate( $field, '0' ) );
		foreach ( array( 'yes', 'true', 2, null, array() ) as $bad ) {
			$this->refused( $field, $bad );
		}
	}

	public function test_int_refuses_out_of_range_and_floats(): void {
		$field = array( 'type' => 'int', 'min' => 15, 'max' => 300 );
		foreach ( array( 14, 301, 1.5, '12a', '', ' 60', '6e1', null, true ) as $bad ) {
			$this->refused( $field, $bad );
		}
		$this->assertSame( 60, Types::validate( $field, '60' ) );
		$this->assertSame( 15, Types::validate( $field, 15 ) );
		$this->assertSame( -1, Types::validate( array( 'type' => 'int', 'min' => -1, 'max' => 100 ), '-1' ) );
	}

	public function test_enum_refuses_unlisted(): void {
		$field = array( 'type' => 'enum', 'choices' => array( 'here', 'there' ) );
		$this->assertSame( 'there', Types::validate( $field, 'there' ) );
		foreach ( array( 'everywhere', 'Here', 0, null ) as $bad ) {
			$this->refused( $field, $bad );
		}
	}

	public function test_text_length_and_control_characters(): void {
		$field = array( 'type' => 'text', 'max_length' => 5 );
		$this->assertSame( 'Lisää', Types::validate( $field, 'Lisää' ) );
		foreach ( array( 'toolong', "a\0b", "\xff\xfe", 5 ) as $bad ) {
			$this->refused( $field, $bad );
		}
	}

	public function test_text_pattern_when_given(): void {
		$field = array( 'type' => 'text', 'max_length' => 50, 'pattern' => '#^(|[a-z]+(, [a-z]+)*)$#' );
		$this->assertSame( '', Types::validate( $field, '' ) );
		$this->assertSame( 'ab, cd', Types::validate( $field, 'ab, cd' ) );
		foreach ( array( 'ab; <script>', 'AB', 'ab,cd' ) as $bad ) {
			$this->refused( $field, $bad );
		}
	}

	public function test_url_https_only(): void {
		$field = array( 'type' => 'url' );
		$this->assertSame( '', Types::validate( $field, '' ) );
		$this->assertSame( 'https://example.com/hook?a=1', Types::validate( $field, 'https://example.com/hook?a=1' ) );
		foreach ( array( 'http://x', 'javascript:alert(1)', 'https://', 'https://user:pass@example.com/', 'https://exa mple.com', 'ftp://example.com' ) as $bad ) {
			$this->refused( $field, $bad );
		}
		$this->assertSame( 'http://example.com', Types::validate( array( 'type' => 'url', 'allow_http' => true ), 'http://example.com' ) );
	}

	public function test_email_and_email_list(): void {
		$this->assertSame( 'a@example.com', Types::validate( array( 'type' => 'email' ), 'a@example.com' ) );
		$this->assertSame( '', Types::validate( array( 'type' => 'email' ), '' ) );
		$this->refused( array( 'type' => 'email' ), 'not-an-email' );
		$list = array( 'type' => 'email_list' );
		$this->assertSame( array( 'a@example.com', 'b@example.com' ), Types::validate( $list, array( 'a@example.com', 'b@example.com' ) ) );
		$this->refused( $list, array( 'a@example.com', 'nope' ) );
		$this->refused( $list, 'a@example.com' );
	}

	public function test_strings_pattern_and_limits(): void {
		$field = array( 'type' => 'strings', 'pattern' => '#^/#' );
		$this->assertSame( array( '/a', '/b' ), Types::validate( $field, array( '/a', '/b' ) ) );
		$this->refused( $field, array( '/a', 'b' ) );
		$this->refused( $field, array_fill( 0, 201, '/x' ) );
		$this->refused( $field, array( 'k' => '/a' ) );
		$this->refused( $field, array( '/a', 5 ) );
		$this->refused( $field, array( '' ) );
		$choices = array( 'type' => 'strings', 'choices' => array( 'one', 'two' ) );
		$this->assertSame( array( 'two' ), Types::validate( $choices, array( 'two' ) ) );
		$this->refused( $choices, array( 'three' ) );
	}

	public function test_int_map_keys_and_values(): void {
		$field = array( 'type' => 'int_map', 'min' => -1, 'max' => 100 );
		$this->assertSame( array( 'post' => 5, 'page' => -1 ), Types::validate( $field, array( 'post' => '5', 'page' => -1 ) ) );
		$this->refused( $field, array( 'post' => 101 ) );
		$this->refused( $field, array( 'Bad Key' => 1 ) );
		$this->refused( $field, array( 5 ) );
	}

	public function test_roles_and_users_must_exist(): void {
		$this->assertSame( array( 'administrator', 'editor' ), Types::validate( array( 'type' => 'roles' ), array( 'administrator', 'editor' ) ) );
		$this->refused( array( 'type' => 'roles' ), array( 'ghost-role' ) );
		$user = self::factory()->user->create();
		$this->assertSame( array( $user ), Types::validate( array( 'type' => 'users' ), array( (string) $user ) ) );
		$this->refused( array( 'type' => 'users' ), array( 999999 ) );
		$this->refused( array( 'type' => 'users' ), array( 'admin' ) );
	}

	public function test_code_size_limit(): void {
		$field = array( 'type' => 'code', 'max_length' => 65536 );
		$this->assertSame( str_repeat( 'a', 65536 ), Types::validate( $field, str_repeat( 'a', 65536 ) ) );
		$this->refused( $field, str_repeat( 'a', 65537 ) );
		$this->refused( $field, "<script>\xff</script>" );
	}

	public function test_unknown_type_refused(): void {
		$this->refused( array( 'type' => 'php' ), 'x' );
	}
}
