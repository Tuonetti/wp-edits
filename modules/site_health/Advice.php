<?php
/**
 * Site health: what to do, written for the detected host.
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

namespace Tuonetti\WPEdits\Modules\SiteHealth;

/**
 * One sentence per problem. Host settings name the place in the detected panel
 * (RunCloud, Plesk, cPanel), or say what to ask a managed host's support. On sites
 * Tuonetti hosts, the sentence is addressed to Tuonetti.
 */
final class Advice {

	/** Where each check's fix lives: a php.ini setting, the PHP version, a PHP extension, the server, the certificate or cron. */
	private const KIND = array(
		'php_eol'            => 'version',
		'php_memory'         => 'ini',
		'php_time'           => 'ini',
		'php_upload'         => 'ini',
		'php_display_errors' => 'ini',
		'php_opcache'        => 'extension',
		'php_image'          => 'extension',
		'php_extensions'     => 'extension',
		'db_version'         => 'server',
		'ttfb'               => 'server',
		'http_features'      => 'server',
		'disk'               => 'server',
		'certificate'        => 'certificate',
		'cron'               => 'cron',
	);

	/**
	 * @param string               $check_id Check id.
	 * @param array<string, mixed> $env      Facts: panel, managed, hosted.
	 */
	public static function for( string $check_id, array $env ): string {
		$what = self::what( $check_id );
		$kind = self::KIND[ $check_id ] ?? null;
		if ( null === $kind ) {
			return $what;
		}
		$where = self::where( $kind, is_string( $env['panel'] ?? null ) ? $env['panel'] : '' );
		if ( ! empty( $env['hosted'] ) ) {
			if ( null === $where ) {
				/* translators: %s: what to do. */
				return sprintf( __( 'Tuonetti: %s.', 'wpe-tuo' ), $what );
			}
			/* translators: 1: what to do, 2: where, e.g. "in Plesk, Websites & Domains > PHP Settings". */
			return sprintf( __( 'Tuonetti: %1$s %2$s.', 'wpe-tuo' ), $what, $where );
		}
		if ( null !== $where ) {
			/* translators: 1: what to do, 2: where, e.g. "in Plesk, Websites & Domains > PHP Settings". */
			return ucfirst( sprintf( __( '%1$s %2$s.', 'wpe-tuo' ), $what, $where ) );
		}
		if ( is_string( $env['managed'] ?? null ) && '' !== $env['managed'] ) {
			/* translators: 1: host name, e.g. Kinsta, 2: what to do. */
			return sprintf( __( 'Ask %1$s support to %2$s.', 'wpe-tuo' ), $env['managed'], $what );
		}
		/* translators: %s: what to do. */
		return sprintf( __( 'Ask your hosting provider to %s.', 'wpe-tuo' ), $what );
	}

	/**
	 * The fix, as a phrase that fits after "Ask your hosting provider to".
	 *
	 * @param string $check_id Check id.
	 */
	private static function what( string $check_id ): string {
		switch ( $check_id ) {
			case 'php_eol':
				return __( 'switch the site to PHP 8.4 or newer', 'wpe-tuo' );
			case 'php_memory':
				return __( 'raise memory_limit to at least 256M', 'wpe-tuo' );
			case 'php_time':
				return __( 'raise max_execution_time to at least 30 seconds', 'wpe-tuo' );
			case 'php_upload':
				return __( 'raise upload_max_filesize and post_max_size to at least 64M', 'wpe-tuo' );
			case 'php_display_errors':
				return __( 'turn display_errors off', 'wpe-tuo' );
			case 'php_opcache':
				return __( 'turn on PHP OPcache', 'wpe-tuo' );
			case 'php_image':
				return __( 'install ImageMagick or GD with WebP and AVIF support', 'wpe-tuo' );
			case 'php_extensions':
				return __( 'install the missing PHP extensions', 'wpe-tuo' );
			case 'db_version':
				return __( 'upgrade the database server to MariaDB 11.4 or MySQL 8.4 or newer', 'wpe-tuo' );
			case 'ttfb':
				return __( 'add a page cache and a persistent object cache, or move the site to a faster server', 'wpe-tuo' );
			case 'http_features':
				return __( 'turn on HTTP/2, gzip or Brotli compression and a long browser cache for CSS and JavaScript (Cloudflare in front does all three)', 'wpe-tuo' );
			case 'disk':
				return __( 'free disk space (old backups and logs) or move to a bigger plan, and let the web server write to wp-content/uploads', 'wpe-tuo' );
			case 'certificate':
				return __( 'renew the HTTPS certificate and check that its automatic renewal works', 'wpe-tuo' );
			case 'cron':
				return __( 'run wp-cron.php from a server cron job every 5 minutes and add define( \'DISABLE_WP_CRON\', true ); to wp-config.php', 'wpe-tuo' );
			case 'db_charset':
				return __( 'Back up the database, then convert the listed tables to utf8mb4 (utf8mb4_unicode_ci) with a database tool, or ask your hosting provider.', 'wpe-tuo' );
			case 'email':
				return __( 'Install an SMTP plugin such as FluentSMTP and send through a real mail service.', 'wpe-tuo' );
			case 'exposure_debug_log':
				return __( 'Delete wp-content/debug.log now, then set WP_DEBUG_LOG to a file outside the public folder, or turn logging off.', 'wpe-tuo' );
			case 'exposure_uploads_listing':
				return __( 'Turn directory listing off: "Options -Indexes" in .htaccess on Apache, "autoindex off;" on nginx.', 'wpe-tuo' );
			case 'exposure_xmlrpc':
				return __( 'Turn XML-RPC off in WP-Edits Hardening, unless an app such as the WordPress mobile app or Jetpack needs it.', 'wpe-tuo' );
			case 'exposure_admin_user':
				return __( 'Create an administrator with another name, give the posts of "admin" to it, then delete "admin".', 'wpe-tuo' );
			case 'exposure_file_editor':
				return __( 'Turn on "File editor off" in WP-Edits Hardening, or add define( \'DISALLOW_FILE_EDIT\', true ); to wp-config.php.', 'wpe-tuo' );
			case 'exposure_php_in_uploads':
				return __( 'Stop PHP from running in wp-content/uploads: on Apache, a .htaccess file there that denies .php files; on nginx, a location rule that does the same.', 'wpe-tuo' );
		}
		return __( 'Check the details above.', 'wpe-tuo' );
	}

	/**
	 * Where the fix lives in the detected panel, or null when the panel is unknown.
	 *
	 * @param string $kind  Kind from KIND.
	 * @param string $panel Panel from Environment.
	 */
	private static function where( string $kind, string $panel ): ?string {
		$places = array(
			'runcloud'  => array(
				'ini'         => __( 'in RunCloud, under the web application\'s Settings (PHP settings)', 'wpe-tuo' ),
				'version'     => __( 'in RunCloud, under the web application\'s Settings (PHP version)', 'wpe-tuo' ),
				'extension'   => __( 'on the RunCloud server (PHP packages)', 'wpe-tuo' ),
				'server'      => __( 'on the RunCloud server', 'wpe-tuo' ),
				'certificate' => __( 'in RunCloud, on the web application\'s SSL/TLS page', 'wpe-tuo' ),
				'cron'        => __( 'in RunCloud, on the server\'s Cron Job page', 'wpe-tuo' ),
			),
			'plesk'     => array(
				'ini'         => __( 'in Plesk, under Websites & Domains > PHP Settings', 'wpe-tuo' ),
				'version'     => __( 'in Plesk, under Websites & Domains > PHP Settings (PHP version)', 'wpe-tuo' ),
				'extension'   => __( 'in Plesk, under Tools & Settings > PHP Settings', 'wpe-tuo' ),
				'server'      => __( 'on the Plesk server', 'wpe-tuo' ),
				'certificate' => __( 'in Plesk, under SSL/TLS Certificates', 'wpe-tuo' ),
				'cron'        => __( 'in Plesk, under Scheduled Tasks', 'wpe-tuo' ),
			),
			'cpanel'    => array(
				'ini'         => __( 'in cPanel, in the MultiPHP INI Editor', 'wpe-tuo' ),
				'version'     => __( 'in cPanel, in the MultiPHP Manager', 'wpe-tuo' ),
				'certificate' => __( 'in cPanel, under SSL/TLS Status (AutoSSL)', 'wpe-tuo' ),
				'cron'        => __( 'in cPanel, under Cron Jobs', 'wpe-tuo' ),
			),
			'container' => array(
				'ini'       => __( 'in the container\'s php.ini', 'wpe-tuo' ),
				'version'   => __( 'in the container image', 'wpe-tuo' ),
				'extension' => __( 'in the container image', 'wpe-tuo' ),
			),
		);
		return $places[ $panel ][ $kind ] ?? null;
	}
}
