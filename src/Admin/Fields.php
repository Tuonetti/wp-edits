<?php
/**
 * Module cards and their fields on the settings page.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Admin;

use Tuonetti\WPEdits\Options;
use Tuonetti\WPEdits\Overlaps;

/**
 * Prints a card per module and turns posted form values into typed input for
 * Settings::save_module(). Values are never printed for secret fields.
 */
final class Fields {

	/**
	 * Print one module's card.
	 *
	 * @param string               $id       Module id.
	 * @param array<string, mixed> $entry    Index entry.
	 * @param array<string, mixed> $catalog  Catalogue.
	 * @param bool                 $on       Whether it is on.
	 * @param array<string, mixed> $settings Current settings.
	 */
	public static function card( string $id, array $entry, array $catalog, bool $on, array $settings ): void {
		$too_old = version_compare( (string) $GLOBALS['wp_version'], (string) $entry['min_wp'], '<' );
		$classes = 'wpe-tuo-card' . ( $on ? ' is-on' : '' ) . ( $too_old ? ' is-unavailable' : '' );
		printf( '<section class="%1$s" id="wpe-tuo-module-%2$s" data-module="%2$s">', esc_attr( $classes ), esc_attr( $id ) );
		echo '<header class="wpe-tuo-card__head">';
		printf(
			'<label class="wpe-tuo-switch"><input type="checkbox" name="modules[%1$s]" value="1"%2$s%3$s> <span class="wpe-tuo-card__title">%4$s</span></label>',
			esc_attr( $id ),
			checked( $on, true, false ),
			disabled( $too_old, true, false ),
			esc_html( (string) $catalog['title'] )
		);
		echo '</header>';
		printf( '<p class="wpe-tuo-card__desc">%s</p>', esc_html( (string) $catalog['description'] ) );

		if ( $too_old ) {
			/* translators: %s: WordPress version. */
			printf( '<p class="wpe-tuo-card__note">%s</p>', esc_html( sprintf( __( 'Needs WordPress %s or newer.', 'wpe-tuo' ), (string) $entry['min_wp'] ) ) );
		}
		if ( Options::killed( $id ) ) {
			printf( '<p class="wpe-tuo-card__note">%s</p>', esc_html__( 'Switched off in wp-config.php (WPE_TUO_DISABLE_MODULES).', 'wpe-tuo' ) );
		}
		$notes = (array) ( $catalog['overlap_notes'] ?? array() );
		foreach ( (array) ( $catalog['overlaps'] ?? array() ) as $category ) {
			$active = Overlaps::active( (string) $category );
			if ( array() === $active ) {
				continue;
			}
			/* translators: %s: plugin names. */
			$note = isset( $notes[ $category ] ) ? (string) $notes[ $category ] : __( 'Also active: %s. Check that they do not both do the same thing.', 'wpe-tuo' );
			printf( '<p class="wpe-tuo-card__overlap">%s</p>', esc_html( sprintf( $note, implode( ', ', $active ) ) ) );
		}
		if ( $on && isset( $catalog['info'] ) && is_string( $catalog['info'] ) && is_callable( $catalog['info'] ) ) {
			$lines = (array) call_user_func( $catalog['info'] );
			if ( array() !== $lines ) {
				echo '<ul class="wpe-tuo-card__info">';
				foreach ( $lines as $line ) {
					// A line is text, or {text, url, link} for a text with an action link after it.
					if ( is_array( $line ) && isset( $line['text'], $line['url'], $line['link'] ) ) {
						printf( '<li>%1$s <a href="%2$s">%3$s</a></li>', esc_html( (string) $line['text'] ), esc_url( (string) $line['url'] ), esc_html( (string) $line['link'] ) );
						continue;
					}
					printf( '<li>%s</li>', esc_html( is_scalar( $line ) ? (string) $line : '' ) );
				}
				echo '</ul>';
			}
		}
		if ( ! empty( $catalog['risk'] ) && ! $on ) {
			printf(
				'<p class="wpe-tuo-card__risk">%1$s</p><label class="wpe-tuo-card__confirm"><input type="checkbox" name="confirm[%2$s]" value="1"> %3$s</label>',
				esc_html( (string) $catalog['risk'] ),
				esc_attr( $id ),
				esc_html__( 'I understand, turn it on.', 'wpe-tuo' )
			);
		}

		$fields = (array) ( $catalog['settings'] ?? array() );
		if ( array() !== $fields ) {
			echo '<div class="wpe-tuo-card__fields">';
			foreach ( $fields as $key => $field ) {
				self::field( $id, (string) $key, (array) $field, $settings[ $key ] ?? null );
			}
			echo '</div>';
		}
		echo '</section>';
	}

	/**
	 * Turn one module's posted values into input for Settings::save_module().
	 * Secret fields left empty keep their stored value unless "clear" is ticked.
	 *
	 * @param array<string, mixed> $catalog Catalogue.
	 * @param mixed                $raw     Posted settings[<id>], unslashed.
	 * @param mixed                $clear   Posted clear[<id>], unslashed.
	 * @return array<string, mixed>
	 */
	public static function from_post( array $catalog, mixed $raw, mixed $clear ): array {
		$raw   = is_array( $raw ) ? $raw : array();
		$clear = is_array( $clear ) ? $clear : array();
		$input = array();
		foreach ( (array) ( $catalog['settings'] ?? array() ) as $key => $field ) {
			$type  = (string) ( $field['type'] ?? '' );
			$value = $raw[ $key ] ?? null;
			if ( ! empty( $field['secret'] ) ) {
				if ( ! empty( $clear[ $key ] ) ) {
					$input[ $key ] = '';
					continue;
				}
				if ( null === $value || '' === $value ) {
					continue;
				}
			}
			switch ( $type ) {
				case 'bool':
					// Every box posts a hidden 0, so a missing value means the field was not on the form.
					if ( null !== $value ) {
						$input[ $key ] = '1' === $value;
					}
					break;
				case 'strings':
				case 'email_list':
					if ( null === $value ) {
						break;
					}
					// A list with choices is ticked boxes, posted after a hidden empty item so "none ticked" arrives too.
					$input[ $key ] = isset( $field['choices'] ) && is_array( $value )
						? array_values( array_filter( $value, static fn( $item ) => '' !== $item ) )
						: self::lines( $value );
					break;
				case 'int_map':
					if ( null !== $value ) {
						$input[ $key ] = self::map( $value );
					}
					break;
				case 'roles':
				case 'users':
					$input[ $key ] = is_array( $value ) ? array_values( $value ) : array();
					break;
				default:
					if ( null === $value ) {
						break;
					}
					$input[ $key ] = is_string( $value ) && in_array( $type, array( 'int', 'url', 'email' ), true ) ? trim( $value ) : $value;
			}
		}
		return $input;
	}

	/**
	 * Print one field.
	 *
	 * @param string               $id    Module id.
	 * @param string               $key   Setting key.
	 * @param array<string, mixed> $field Catalogue field.
	 * @param mixed                $value Current value.
	 */
	private static function field( string $id, string $key, array $field, mixed $value ): void {
		$name  = "settings[{$id}][{$key}]";
		$label = (string) ( $field['label'] ?? $key );
		$type  = (string) ( $field['type'] ?? '' );
		$html  = '';
		switch ( $type ) {
			case 'bool':
				$html  = sprintf(
					'<input type="hidden" name="%1$s" value="0"><label><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label>',
					esc_attr( $name ),
					checked( true === $value, true, false ),
					esc_html( $label )
				);
				$label = '';
				break;
			case 'int':
				$html = sprintf(
					'<input type="number" class="small-text" name="%1$s" value="%2$s" step="1"%3$s%4$s>',
					esc_attr( $name ),
					esc_attr( (string) ( is_int( $value ) ? $value : '' ) ),
					isset( $field['min'] ) ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : '',
					isset( $field['max'] ) ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : ''
				);
				break;
			case 'enum':
				$html   = '<select name="' . esc_attr( $name ) . '">';
				$labels = (array) ( $field['choice_labels'] ?? array() );
				foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) {
					$choice = (string) $choice;
					$text   = isset( $labels[ $choice ] ) ? (string) $labels[ $choice ] : $choice;
					$html  .= sprintf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $choice ), selected( $value, $choice, false ), esc_html( $text ) );
				}
				$html .= '</select>';
				break;
			case 'text':
			case 'url':
			case 'email':
				$input_type = array(
					'text'  => 'text',
					'url'   => 'url',
					'email' => 'email',
				)[ $type ];
				if ( ! empty( $field['secret'] ) ) {
					$html = sprintf(
						'<input type="password" class="regular-text" name="%1$s" value="" autocomplete="new-password" placeholder="%2$s"> <label><input type="checkbox" name="clear[%3$s][%4$s]" value="1"> %5$s</label>',
						esc_attr( $name ),
						esc_attr( '' === $value || null === $value ? __( '(not set)', 'wpe-tuo' ) : __( '(set; leave empty to keep)', 'wpe-tuo' ) ),
						esc_attr( $id ),
						esc_attr( $key ),
						esc_html__( 'Clear', 'wpe-tuo' )
					);
					break;
				}
				$html = sprintf(
					'<input type="%1$s" class="regular-text" name="%2$s" value="%3$s"%4$s>',
					esc_attr( $input_type ),
					esc_attr( $name ),
					esc_attr( is_string( $value ) ? $value : '' ),
					isset( $field['max_length'] ) ? ' maxlength="' . esc_attr( (string) $field['max_length'] ) . '"' : ''
				);
				break;
			case 'code':
				$html = sprintf( '<textarea class="large-text code" rows="6" name="%1$s">%2$s</textarea>', esc_attr( $name ), esc_textarea( is_string( $value ) ? $value : '' ) );
				break;
			case 'strings':
			case 'email_list':
				if ( isset( $field['choices'] ) ) {
					$html   = sprintf( '<input type="hidden" name="%1$s[]" value="">', esc_attr( $name ) );
					$labels = (array) ( $field['choice_labels'] ?? array() );
					foreach ( (array) $field['choices'] as $choice ) {
						$choice = (string) $choice;
						$html  .= sprintf(
							'<label class="wpe-tuo-choice"><input type="checkbox" name="%1$s[]" value="%2$s"%3$s> %4$s</label>',
							esc_attr( $name ),
							esc_attr( $choice ),
							checked( is_array( $value ) && in_array( $choice, $value, true ), true, false ),
							esc_html( isset( $labels[ $choice ] ) ? (string) $labels[ $choice ] : $choice )
						);
					}
					break;
				}
				$lines = is_array( $value ) ? implode( "\n", array_filter( $value, 'is_string' ) ) : '';
				$html  = sprintf( '<textarea class="large-text" rows="4" name="%1$s">%2$s</textarea>', esc_attr( $name ), esc_textarea( $lines ) );
				break;
			case 'int_map':
				$lines = array();
				foreach ( is_array( $value ) ? $value : array() as $map_key => $number ) {
					$lines[] = $map_key . '=' . $number;
				}
				$html = sprintf( '<textarea class="large-text" rows="4" name="%1$s">%2$s</textarea>', esc_attr( $name ), esc_textarea( implode( "\n", $lines ) ) );
				break;
			case 'roles':
				foreach ( wp_roles()->get_names() as $role => $role_name ) {
					$html .= sprintf(
						'<label class="wpe-tuo-choice"><input type="checkbox" name="%1$s[]" value="%2$s"%3$s> %4$s</label>',
						esc_attr( $name ),
						esc_attr( (string) $role ),
						checked( is_array( $value ) && in_array( $role, $value, true ), true, false ),
						esc_html( translate_user_role( (string) $role_name ) )
					);
				}
				break;
			case 'users':
				$selected = is_array( $value ) ? array_map( 'intval', $value ) : array();
				$users    = get_users(
					array(
						'capability' => 'manage_options',
						'number'     => 100,
						'fields'     => array( 'ID', 'user_login' ),
					)
				);
				foreach ( $users as $user ) {
					$html .= sprintf(
						'<label class="wpe-tuo-choice"><input type="checkbox" name="%1$s[]" value="%2$d"%3$s> %4$s</label>',
						esc_attr( $name ),
						(int) $user->ID,
						checked( in_array( (int) $user->ID, $selected, true ), true, false ),
						esc_html( (string) $user->user_login )
					);
				}
				break;
		}
		echo '<div class="wpe-tuo-field">';
		if ( '' !== $label ) {
			printf( '<span class="wpe-tuo-field__label">%s</span>', esc_html( $label ) );
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped above.
		if ( ! empty( $field['help'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( (string) $field['help'] ) );
		}
		echo '</div>';
	}

	/**
	 * Textarea lines → list, empty lines dropped.
	 *
	 * @param mixed $value Posted value.
	 * @return mixed List of lines, or the value unchanged when it is not text (Types refuses it).
	 */
	private static function lines( mixed $value ): mixed {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		return array_values( array_filter( array_map( 'trim', (array) preg_split( '/\R/', $value ) ), static fn( $line ) => '' !== $line ) );
	}

	/**
	 * "key=number" lines → map. A line without "=" becomes a key with an empty value, which Types refuses.
	 *
	 * @param mixed $value Posted value.
	 * @return mixed
	 */
	private static function map( mixed $value ): mixed {
		$lines = self::lines( $value );
		if ( ! is_array( $lines ) ) {
			return $lines;
		}
		$out = array();
		foreach ( $lines as $line ) {
			$parts                    = explode( '=', (string) $line, 2 );
			$out[ trim( $parts[0] ) ] = trim( $parts[1] ?? '' );
		}
		return $out;
	}
}
