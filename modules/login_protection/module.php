<?php
/**
 * Login protection: limit password guessing on every door.
 *
 * @package WP_Edits_By_Tuonetti
 */

$wpe_tuo_ip_list = array(
	'type'    => 'strings',
	'default' => array(),
	'pattern' => '#^[0-9a-f:.]+(/[0-9]{1,3})?$#i',
);

return array(
	'id'            => 'login_protection',
	'group'         => 'security',
	'title'         => __( 'Login protection', 'wpe-tuo' ),
	'description'   => __( 'Five failed logins in 15 minutes lock that address for 15 minutes, doubling up to a day. Failures on one account slow it down instead of locking it, never for an address that signed in to it recently. Covers the login form, XML-RPC and application passwords, gives the same message for a wrong user name and a wrong password, and logs each failure for fail2ban.', 'wpe-tuo' ),
	'min_wp'        => '6.6',
	'default_on'    => false,
	'settings'      => array(
		'allow_ips'       => $wpe_tuo_ip_list + array(
			'label' => __( 'Never lock these addresses', 'wpe-tuo' ),
			'help'  => __( 'One address or range per line, such as 203.0.113.7 or 203.0.113.0/24. Use for an office with a fixed address.', 'wpe-tuo' ),
		),
		'proxy'           => array(
			'type'          => 'enum',
			'default'       => 'auto',
			'choices'       => array( 'auto', 'remote_addr', 'cloudflare', 'forwarded' ),
			'choice_labels' => array(
				'auto'        => __( 'Detect automatically (recommended)', 'wpe-tuo' ),
				'remote_addr' => __( 'No proxy: use the connecting address', 'wpe-tuo' ),
				'cloudflare'  => __( 'Cloudflare', 'wpe-tuo' ),
				'forwarded'   => __( 'Another proxy (X-Forwarded-For)', 'wpe-tuo' ),
			),
			'label'         => __( 'Visitor address', 'wpe-tuo' ),
			'help'          => __( 'A forwarded address is believed only when the request comes from a trusted proxy.', 'wpe-tuo' ),
		),
		'trusted_proxies' => $wpe_tuo_ip_list + array(
			'label' => __( 'Trusted proxies', 'wpe-tuo' ),
			'help'  => __( 'Addresses of proxies in front of this server, besides Cloudflare and private addresses, which are always trusted.', 'wpe-tuo' ),
		),
		'log'             => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Log failed logins', 'wpe-tuo' ),
			'help'    => __( 'One line per failure to the server\'s auth log ("Authentication failure for <user> from <ip>"), or to the PHP error log where that is not available.', 'wpe-tuo' ),
		),
	),
	'overlaps'      => array( 'login_limit' ),
	'overlap_notes' => array(
		/* translators: %s: plugin names. */
		'login_limit' => __( '%s also limits logins. Keep one of them, or failed logins are counted twice and lock-outs get confusing.', 'wpe-tuo' ),
	),
	'install'       => 'Tuonetti\WPEdits\Modules\LoginProtection\Store::install',
	'uninstall'     => 'Tuonetti\WPEdits\Modules\LoginProtection\Store::uninstall',
	'info'          => 'Tuonetti\WPEdits\Modules\LoginProtection\Limiter::info',
);
