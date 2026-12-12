<?php
/**
 * Setting types. A value either is exactly what its field allows, or it is refused.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits;

/**
 * Checks one value against one catalogue field. Nothing is ever "cleaned" into
 * something else; the only conversions are digit strings to integers (forms send
 * text) and "1"/"0" to booleans.
 */
final class Types {

	/** Most items a list may hold. */
	public const MAX_ITEMS = 200;

	/** Longest item in a list of strings, in characters. */
	public const MAX_ITEM_LENGTH = 200;

	/** Longest URL, in bytes. */
	public const MAX_URL_LENGTH = 2048;

	/**
	 * Check a value against a field.
	 *
	 * @param array<string, mixed> $field Catalogue field: type, and min, max, choices, pattern (strings and text), max_length, allow_http as the type needs.
	 * @param mixed                $value The value to check.
	 * @return mixed|\WP_Error The value (digit strings as integers), or why it was refused.
	 */
	public static function validate( array $field, mixed $value ): mixed {
		$type = is_string( $field['type'] ?? null ) ? $field['type'] : '';
		switch ( $type ) {
			case 'bool':
				return self::bool( $field, $value );
			case 'int':
				return self::int( $field, $value );
			case 'enum':
				return self::enum( $field, $value );
			case 'text':
				return self::text( $field, $value );
			case 'code':
				return self::code( $field, $value );
			case 'url':
				return self::url( $field, $value );
			case 'email':
				return self::email( $field, $value );
			case 'email_list':
				return self::each( $field, $value, static fn( $item ) => '' === $item ? self::refuse( $field, __( 'an address is empty.', 'wpe-tuo' ) ) : self::email( $field, $item ) );
			case 'strings':
				return self::each( $field, $value, static fn( $item ) => self::string_item( $field, $item ) );
			case 'roles':
				return self::each( $field, $value, static fn( $item ) => self::role( $field, $item ) );
			case 'users':
				return self::each( $field, $value, static fn( $item ) => self::user( $field, $item ) );
			case 'int_map':
				return self::int_map( $field, $value );
		}
		return self::refuse( $field, __( 'unknown setting type.', 'wpe-tuo' ) );
	}

	/**
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return bool|\WP_Error
	 */
	private static function bool( array $field, mixed $value ): bool|\WP_Error {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( 1 === $value || '1' === $value ) {
			return true;
		}
		if ( 0 === $value || '0' === $value ) {
			return false;
		}
		return self::refuse( $field, __( 'must be on or off.', 'wpe-tuo' ) );
	}

	/**
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return int|\WP_Error
	 */
	private static function int( array $field, mixed $value ): int|\WP_Error {
		if ( is_string( $value ) && 1 === preg_match( '/^-?[0-9]{1,10}$/', $value ) ) {
			$value = (int) $value;
		}
		if ( ! is_int( $value ) ) {
			return self::refuse( $field, __( 'must be a whole number.', 'wpe-tuo' ) );
		}
		$min = isset( $field['min'] ) ? (int) $field['min'] : PHP_INT_MIN;
		$max = isset( $field['max'] ) ? (int) $field['max'] : PHP_INT_MAX;
		if ( $value < $min || $value > $max ) {
			/* translators: 1: smallest allowed number, 2: largest allowed number. */
			return self::refuse( $field, sprintf( __( 'must be between %1$d and %2$d.', 'wpe-tuo' ), $min, $max ) );
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return string|\WP_Error
	 */
	private static function enum( array $field, mixed $value ): string|\WP_Error {
		$choices = (array) ( $field['choices'] ?? array() );
		if ( ! is_string( $value ) || ! in_array( $value, $choices, true ) ) {
			return self::refuse( $field, __( 'is not one of the choices.', 'wpe-tuo' ) );
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return string|\WP_Error
	 */
	private static function text( array $field, mixed $value ): string|\WP_Error {
		if ( ! is_string( $value ) || ! self::is_utf8( $value ) || 1 === preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value ) ) {
			return self::refuse( $field, __( 'must be plain text.', 'wpe-tuo' ) );
		}
		$max = (int) ( $field['max_length'] ?? 1000 );
		if ( mb_strlen( $value, 'UTF-8' ) > $max ) {
			/* translators: %d: most characters allowed. */
			return self::refuse( $field, sprintf( __( 'may be at most %d characters long.', 'wpe-tuo' ), $max ) );
		}
		if ( isset( $field['pattern'] ) && 1 !== preg_match( (string) $field['pattern'], $value ) ) {
			return self::refuse( $field, __( 'is not in the expected format.', 'wpe-tuo' ) );
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return string|\WP_Error
	 */
	private static function code( array $field, mixed $value ): string|\WP_Error {
		if ( ! is_string( $value ) || ! self::is_utf8( $value ) || str_contains( $value, "\0" ) ) {
			return self::refuse( $field, __( 'must be text.', 'wpe-tuo' ) );
		}
		$max = (int) ( $field['max_length'] ?? 65536 );
		if ( strlen( $value ) > $max ) {
			/* translators: %d: most bytes allowed. */
			return self::refuse( $field, sprintf( __( 'may be at most %d bytes long.', 'wpe-tuo' ), $max ) );
		}
		return $value;
	}

	/**
	 * An https address (http too when the field allows it), without user name or password. Empty means not set.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return string|\WP_Error
	 */
	private static function url( array $field, mixed $value ): string|\WP_Error {
		if ( '' === $value ) {
			return '';
		}
		$schemes = empty( $field['allow_http'] ) ? array( 'https' ) : array( 'https', 'http' );
		if ( ! is_string( $value ) || strlen( $value ) > self::MAX_URL_LENGTH || 1 === preg_match( '/[\s\x00-\x1F\x7F]/', $value ) || false === filter_var( $value, FILTER_VALIDATE_URL ) ) {
			return self::refuse( $field, __( 'must be a web address.', 'wpe-tuo' ) );
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), $schemes, true ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return self::refuse( $field, empty( $field['allow_http'] ) ? __( 'must be an https:// address without a user name or password.', 'wpe-tuo' ) : __( 'must be an http:// or https:// address without a user name or password.', 'wpe-tuo' ) );
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return string|\WP_Error
	 */
	private static function email( array $field, mixed $value ): string|\WP_Error {
		if ( '' === $value ) {
			return '';
		}
		if ( ! is_string( $value ) || strlen( $value ) > 254 || is_email( $value ) !== $value ) {
			return self::refuse( $field, __( 'must be an email address.', 'wpe-tuo' ) );
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $item  One item.
	 * @return string|\WP_Error
	 */
	private static function string_item( array $field, mixed $item ): string|\WP_Error {
		if ( ! is_string( $item ) || '' === $item || ! self::is_utf8( $item ) || mb_strlen( $item, 'UTF-8' ) > self::MAX_ITEM_LENGTH || 1 === preg_match( '/[\x00-\x1F\x7F]/', $item ) ) {
			/* translators: %d: most characters allowed. */
			return self::refuse( $field, sprintf( __( 'each item must be text of 1 to %d characters.', 'wpe-tuo' ), self::MAX_ITEM_LENGTH ) );
		}
		if ( isset( $field['pattern'] ) && 1 !== preg_match( (string) $field['pattern'], $item ) ) {
			/* translators: %s: the refused item. */
			return self::refuse( $field, sprintf( __( '"%s" is not in the expected form.', 'wpe-tuo' ), $item ) );
		}
		if ( isset( $field['choices'] ) && ! in_array( $item, (array) $field['choices'], true ) ) {
			/* translators: %s: the refused item. */
			return self::refuse( $field, sprintf( __( '"%s" is not one of the choices.', 'wpe-tuo' ), $item ) );
		}
		return $item;
	}

	/**
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $item  One role slug.
	 * @return string|\WP_Error
	 */
	private static function role( array $field, mixed $item ): string|\WP_Error {
		if ( ! is_string( $item ) || ! wp_roles()->is_role( $item ) ) {
			return self::refuse( $field, __( 'names a role that does not exist.', 'wpe-tuo' ) );
		}
		return $item;
	}

	/**
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $item  One user ID.
	 * @return int|\WP_Error
	 */
	private static function user( array $field, mixed $item ): int|\WP_Error {
		if ( is_string( $item ) && 1 === preg_match( '/^[1-9][0-9]{0,18}$/', $item ) ) {
			$item = (int) $item;
		}
		if ( ! is_int( $item ) || $item < 1 || false === get_userdata( $item ) ) {
			return self::refuse( $field, __( 'names a user that does not exist.', 'wpe-tuo' ) );
		}
		return $item;
	}

	/**
	 * Post type slug => whole number.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return array<string, int>|\WP_Error
	 */
	private static function int_map( array $field, mixed $value ): array|\WP_Error {
		if ( ! is_array( $value ) || count( $value ) > self::MAX_ITEMS ) {
			return self::refuse( $field, __( 'must be a list of post types and numbers.', 'wpe-tuo' ) );
		}
		$out = array();
		foreach ( $value as $key => $number ) {
			if ( ! is_string( $key ) || 1 !== preg_match( '/^[a-z0-9_-]{1,20}$/', $key ) ) {
				return self::refuse( $field, __( 'names a post type in the wrong form.', 'wpe-tuo' ) );
			}
			$number = self::int( $field, $number );
			if ( is_wp_error( $number ) ) {
				return $number;
			}
			$out[ $key ] = $number;
		}
		return $out;
	}

	/**
	 * Check a plain list item by item.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @param callable             $check One item → value or WP_Error.
	 * @return list<mixed>|\WP_Error
	 */
	private static function each( array $field, mixed $value, callable $check ): array|\WP_Error {
		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			return self::refuse( $field, __( 'must be a list.', 'wpe-tuo' ) );
		}
		if ( count( $value ) > self::MAX_ITEMS ) {
			/* translators: %d: most items allowed. */
			return self::refuse( $field, sprintf( __( 'may hold at most %d items.', 'wpe-tuo' ), self::MAX_ITEMS ) );
		}
		$out = array();
		foreach ( $value as $item ) {
			$item = $check( $item );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * @param string $value Text.
	 */
	private static function is_utf8( string $value ): bool {
		return 1 === preg_match( '//u', $value );
	}

	/**
	 * @param array<string, mixed> $field  Field.
	 * @param string               $reason Why, starting in lower case.
	 */
	private static function refuse( array $field, string $reason ): \WP_Error {
		$label = is_string( $field['label'] ?? null ) ? $field['label'] : __( 'Value', 'wpe-tuo' );
		/* translators: 1: setting name, 2: why the value was refused. */
		return new \WP_Error( 'wpe_tuo_invalid_value', sprintf( __( '%1$s %2$s', 'wpe-tuo' ), $label, $reason ) );
	}
}
