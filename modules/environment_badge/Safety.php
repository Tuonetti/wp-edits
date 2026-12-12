<?php
/**
 * Staging safety: search engines and email off production, and the copy warning.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\EnvironmentBadge;

use Tuonetti\WPEdits\Access;
use Tuonetti\WPEdits\Options;

/**
 * Nothing here changes a production site, apart from the copy warning.
 */
final class Safety {

	/** Held messages: list of array{to: string, subject: string, time: int}. Not autoloaded. */
	public const HELD = 'wpe_tuo_held_mail';

	public const HELD_MAX = 20;

	/**
	 * Hook the safety measures for a non-production site.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 * @param string               $env      Environment type.
	 * @param string|null          $support  Mailer::support() result; read from the active wp_mail() when null.
	 */
	public static function register( array $settings, string $env, ?string $support = null ): void {
		if ( 'production' === $env ) {
			return;
		}
		if ( ! empty( $settings['noindex'] ) ) {
			add_filter( 'pre_option_blog_public', array( self::class, 'not_public' ) );
			add_filter( 'wp_headers', array( self::class, 'robots_header' ) );
		}
		$mode = self::effective_mail( $settings, $support ?? Mailer::support() );
		if ( 'hold' === $mode ) {
			// First, so a mail plugin that sends from pre_wp_mail sees the message as handled.
			add_filter( 'pre_wp_mail', array( self::class, 'hold' ), -9999, 2 );
		} elseif ( 'redirect' === $mode ) {
			$to = (string) $settings['mail_to'];
			add_filter(
				'wp_mail',
				static function ( $atts ) use ( $to, $env ) {
					return self::redirect( $atts, $to, $env );
				},
				PHP_INT_MAX
			);
		}
	}

	/**
	 * What happens to email: 'hold', 'redirect', 'send', or 'none' when the chosen way is impossible
	 * with this site's wp_mail() and email goes out as usual.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 * @param string               $support  Mailer::support() result.
	 */
	public static function effective_mail( array $settings, string $support ): string {
		$mail = (string) ( $settings['mail'] ?? 'hold' );
		$to   = (string) ( $settings['mail_to'] ?? '' );
		if ( 'send' === $mail ) {
			return 'send';
		}
		if ( 'redirect' === $mail ) {
			return '' !== $to && 'none' !== $support ? 'redirect' : 'none';
		}
		if ( 'pre' === $support ) {
			return 'hold';
		}
		return '' !== $to && 'filter' === $support ? 'redirect' : 'none';
	}

	/**
	 * A warning for the module card when the chosen way of handling email can't be used.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 * @param string               $support  Mailer::support() result.
	 * @param string               $plugin   Mailer::replaced_by() result.
	 */
	public static function mail_warning( array $settings, string $support, string $plugin ): string {
		$mail      = (string) ( $settings['mail'] ?? 'hold' );
		$effective = self::effective_mail( $settings, $support );
		$plugin    = '' === $plugin ? __( 'unknown', 'wpe-tuo' ) : $plugin;
		if ( 'hold' === $mail && 'redirect' === $effective ) {
			/* translators: 1: plugin folder name, 2: email address. */
			return sprintf( __( 'The mail plugin (%1$s) can\'t hold email, so email off production goes to %2$s instead.', 'wpe-tuo' ), $plugin, (string) $settings['mail_to'] );
		}
		if ( 'none' !== $effective ) {
			return '';
		}
		if ( 'filter' === $support ) {
			/* translators: %s: plugin folder name. */
			return sprintf( __( 'The mail plugin (%s) can\'t hold email. Set an address for email off production, or email goes out as usual.', 'wpe-tuo' ), $plugin );
		}
		/* translators: %s: plugin folder name. */
		return sprintf( __( 'The mail plugin (%s) replaces WordPress\'s mail function in a way that can\'t be held or redirected. Email off production goes out as usual.', 'wpe-tuo' ), $plugin );
	}

	/**
	 * Off production, search engines are asked to stay away.
	 */
	public static function not_public(): string {
		return '0';
	}

	/**
	 * @param mixed $headers Response headers.
	 * @return mixed
	 */
	public static function robots_header( $headers ) {
		if ( is_array( $headers ) ) {
			$headers['X-Robots-Tag'] = 'noindex, nofollow';
		}
		return $headers;
	}

	/**
	 * Keep the message instead of sending it, and tell wp_mail() it went fine.
	 *
	 * @param mixed $result Null, or what an earlier filter decided.
	 * @param mixed $atts   The message.
	 * @return mixed
	 */
	public static function hold( $result, $atts ) {
		if ( null !== $result ) {
			return $result;
		}
		$atts   = is_array( $atts ) ? $atts : array();
		$to     = $atts['to'] ?? '';
		$held   = get_option( self::HELD, array() );
		$held   = is_array( $held ) ? array_values( $held ) : array();
		$held[] = array(
			'to'      => is_array( $to ) ? implode( ', ', array_map( 'strval', $to ) ) : (string) $to,
			'subject' => (string) ( $atts['subject'] ?? '' ),
			'time'    => time(),
		);
		update_option( self::HELD, array_slice( $held, -self::HELD_MAX ), false );
		return true;
	}

	/**
	 * Send the message to one address only, without copies, marked with the environment.
	 *
	 * @param mixed  $atts The message.
	 * @param string $to   Where to send it.
	 * @param string $env  Environment type.
	 * @return mixed
	 */
	public static function redirect( $atts, string $to, string $env ) {
		if ( ! is_array( $atts ) ) {
			return $atts;
		}
		$headers = $atts['headers'] ?? array();
		if ( is_string( $headers ) ) {
			$headers = explode( "\n", str_replace( "\r\n", "\n", $headers ) );
		}
		$atts['headers'] = array_values(
			array_filter(
				(array) $headers,
				static fn( $line ) => is_string( $line ) && 1 !== preg_match( '/^\s*b?cc\s*:/i', $line )
			)
		);
		$atts['to']      = $to;
		$atts['subject'] = '[' . $env . '] ' . (string) ( $atts['subject'] ?? '' );
		return $atts;
	}

	/**
	 * Whether this site's address differs from the production address, ignoring "www.".
	 *
	 * @param string $production_url The production address.
	 */
	public static function copy_suspected( string $production_url ): bool {
		if ( '' === $production_url ) {
			return false;
		}
		return self::host( $production_url ) !== self::host( home_url() );
	}

	/**
	 * The copy warning, for users who manage WP-Edits on a site that says it is production.
	 *
	 * @param array<string, mixed> $settings Module settings.
	 * @param string               $env      Environment type.
	 */
	public static function notice( array $settings, string $env ): void {
		$production = (string) ( $settings['production_url'] ?? '' );
		if ( 'production' !== $env || ! Access::can_manage() || ! self::copy_suspected( $production ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		printf(
			/* translators: 1: this site's address, 2: production address, 3: the constant name, 4: the value. */
			esc_html__( 'This site\'s address (%1$s) is not the production address it was set up on (%2$s). If this is a copy, set %3$s to %4$s in wp-config.php, so email is held and search engines stay out. If the site moved for good, update the production address in WP-Edits.', 'wpe-tuo' ),
			'<code>' . esc_html( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</code>',
			'<code>' . esc_html( (string) wp_parse_url( $production, PHP_URL_HOST ) ) . '</code>',
			'<code>WP_ENVIRONMENT_TYPE</code>',
			'<code>staging</code>'
		);
		echo '</p></div>';
	}

	/**
	 * The production address is filled in only on production, so a staging copy never
	 * takes its own address for the live one.
	 *
	 * @param array<string, mixed> $settings Settings to store.
	 * @param int                  $actor    User ID; 0 means WP-CLI.
	 * @param bool                 $on       Whether the module will be on.
	 * @param string|null          $env      Environment type; null for WordPress's own.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function normalize( array $settings, int $actor = 0, bool $on = true, ?string $env = null ): array|\WP_Error {
		unset( $actor );
		if ( ! $on ) {
			return $settings;
		}
		if ( '' === (string) ( $settings['production_url'] ?? '' ) && 'production' === ( $env ?? wp_get_environment_type() ) ) {
			$settings['production_url'] = home_url();
		}
		if ( 'redirect' === ( $settings['mail'] ?? '' ) && '' === (string) ( $settings['mail_to'] ?? '' ) ) {
			return new \WP_Error( 'wpe_tuo_mail_to_needed', __( 'Sending all email to one address needs that address.', 'wpe-tuo' ) );
		}
		return $settings;
	}

	/**
	 * The environment, the copy check, mail warnings and held messages, for the module card.
	 *
	 * @return list<string>
	 */
	public static function info(): array {
		$settings = Options::settings( 'environment_badge' );
		$env      = wp_get_environment_type();
		/* translators: %s: environment label such as Staging. */
		$out = array( sprintf( __( 'WordPress says this site is: %s.', 'wpe-tuo' ), Badge::label( $env ) ) );
		if ( self::copy_suspected( (string) $settings['production_url'] ) ) {
			/* translators: %s: production address. */
			$out[] = sprintf( __( 'This site\'s address differs from the production address (%s).', 'wpe-tuo' ), (string) $settings['production_url'] );
		}
		if ( 'production' !== $env ) {
			$warning = self::mail_warning( $settings, Mailer::support(), Mailer::replaced_by() );
			if ( '' !== $warning ) {
				$out[] = $warning;
			}
		}
		$held = get_option( self::HELD, array() );
		if ( is_array( $held ) && array() !== $held ) {
			/* translators: %d: number of messages. */
			$out[] = sprintf( _n( '%d email held.', '%d emails held (the last 20 are kept).', count( $held ), 'wpe-tuo' ), count( $held ) );
			foreach ( array_slice( array_reverse( $held ), 0, 5 ) as $message ) {
				if ( is_array( $message ) ) {
					/* translators: 1: date and time, 2: subject, 3: recipients. */
					$out[] = sprintf( __( '%1$s: "%2$s" to %3$s', 'wpe-tuo' ), wp_date( 'Y-m-d H:i', (int) ( $message['time'] ?? 0 ) ), (string) ( $message['subject'] ?? '' ), (string) ( $message['to'] ?? '' ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Remove the held messages.
	 *
	 * @param mixed $settings Module settings (unused).
	 */
	public static function uninstall( mixed $settings = null ): void {
		unset( $settings );
		delete_option( self::HELD );
	}

	/**
	 * Lower-case host without a leading "www.".
	 *
	 * @param string $url Address.
	 */
	private static function host( string $url ): string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}
}
