<?php
/**
 * Security headers: add the protective headers the server and CDN do not send already.
 *
 * @package WP_Edits_By_Tuonetti
 */

$wpe_tuo_ws     = '[ \t]';
$wpe_tuo_origin = '"https?://(?:\*\.)?[a-z0-9.-]+(?::[0-9]{1,5})?"';
$wpe_tuo_item   = '[a-z][a-z0-9-]*=(?:\*|self|src|\((?:' . $wpe_tuo_ws . '*(?:self|src|\*|' . $wpe_tuo_origin . '))*' . $wpe_tuo_ws . '*\))';
$wpe_tuo_dir    = '[a-z][a-z-]*(?:' . $wpe_tuo_ws . '+[^\s;,]+)*';

return array(
	'id'            => 'security_headers',
	'group'         => 'security',
	'title'         => __( 'Security headers', 'wpe-tuo' ),
	'description'   => __( 'Adds X-Content-Type-Options, Referrer-Policy, frame protection, Permissions-Policy, HSTS (optional) and a Content Security Policy (optional, report-only first). Host-aware: only the headers that the server or Cloudflare do not already send, and nothing until the host has been checked.', 'wpe-tuo' ),
	'min_wp'        => '6.6',
	'default_on'    => false,
	'settings'      => array(
		'nosniff'          => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'X-Content-Type-Options: nosniff', 'wpe-tuo' ),
		),
		'referrer'         => array(
			'type'          => 'enum',
			'default'       => 'strict-origin-when-cross-origin',
			'choices'       => array( 'strict-origin-when-cross-origin', 'same-origin', 'no-referrer', 'off' ),
			'choice_labels' => array(
				'strict-origin-when-cross-origin' => __( 'strict-origin-when-cross-origin (recommended)', 'wpe-tuo' ),
				'off'                             => __( 'Do not send', 'wpe-tuo' ),
			),
			'label'         => __( 'Referrer-Policy', 'wpe-tuo' ),
		),
		'frames'           => array(
			'type'          => 'enum',
			'default'       => 'sameorigin',
			'choices'       => array( 'sameorigin', 'deny', 'off' ),
			'choice_labels' => array(
				'sameorigin' => __( 'Only this site may show its pages in a frame (recommended)', 'wpe-tuo' ),
				'deny'       => __( 'No site may show its pages in a frame', 'wpe-tuo' ),
				'off'        => __( 'Do not send', 'wpe-tuo' ),
			),
			'label'         => __( 'Frame protection', 'wpe-tuo' ),
			'help'          => __( 'X-Frame-Options, and frame-ancestors in the Content Security Policy when that is on.', 'wpe-tuo' ),
		),
		'permissions'      => array(
			'type'       => 'text',
			'default'    => 'camera=(), microphone=(), geolocation=(), payment=()',
			'max_length' => 500,
			'pattern'    => '#^(?:|' . $wpe_tuo_item . '(?:' . $wpe_tuo_ws . '*,' . $wpe_tuo_ws . '*' . $wpe_tuo_item . ')*)$#iD',
			'label'      => __( 'Permissions-Policy', 'wpe-tuo' ),
			'help'       => __( 'Features no page may use, such as camera=(). Empty: not sent. A shop with Apple Pay or Google Pay buttons needs payment=() removed.', 'wpe-tuo' ),
		),
		'hsts'             => array(
			'type'          => 'enum',
			'default'       => 'off',
			'choices'       => array( 'off', '300', '86400', '31536000' ),
			'choice_labels' => array(
				'off'      => __( 'Off', 'wpe-tuo' ),
				'300'      => __( '5 minutes (start here)', 'wpe-tuo' ),
				'86400'    => __( '1 day', 'wpe-tuo' ),
				'31536000' => __( '1 year', 'wpe-tuo' ),
			),
			'label'         => __( 'HSTS (Strict-Transport-Security)', 'wpe-tuo' ),
			'help'          => __( 'Browsers then refuse plain http for this long. Sent only over https and once the site address is https. Start short; raise it when everything works over https.', 'wpe-tuo' ),
		),
		'hsts_subdomains'  => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'HSTS covers subdomains too', 'wpe-tuo' ),
			'help'    => __( 'Only when every subdomain works over https.', 'wpe-tuo' ),
		),
		'csp'              => array(
			'type'          => 'enum',
			'default'       => 'off',
			'choices'       => array( 'off', 'report_only', 'enforce' ),
			'choice_labels' => array(
				'off'         => __( 'Off', 'wpe-tuo' ),
				'report_only' => __( 'Report only: nothing is blocked, browsers report what would be', 'wpe-tuo' ),
				'enforce'     => __( 'Enforce: browsers block what the policy does not allow', 'wpe-tuo' ),
			),
			'label'         => __( 'Content Security Policy', 'wpe-tuo' ),
			'help'          => __( 'Start with Report only and read the reports on this card. Enforce once they stay empty through normal use.', 'wpe-tuo' ),
		),
		'csp_policy'       => array(
			'type'       => 'text',
			'default'    => "default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' https:; script-src 'self' 'unsafe-inline' https:; font-src 'self' data: https:; connect-src 'self' https:; frame-src https:; object-src 'none'; base-uri 'self'; form-action 'self' https:",
			'max_length' => 4000,
			'pattern'    => '#^(?!(?:.*;)?' . $wpe_tuo_ws . '*(?:report-uri|report-to|frame-ancestors)(?![a-z-]))(?:|' . $wpe_tuo_ws . '*' . $wpe_tuo_dir . '(?:' . $wpe_tuo_ws . '*;' . $wpe_tuo_ws . '*' . $wpe_tuo_dir . ')*' . $wpe_tuo_ws . '*;?' . $wpe_tuo_ws . '*)$#iD',
			'label'      => __( 'Policy', 'wpe-tuo' ),
			'help'       => __( 'Directives separated by semicolons, on one line. frame-ancestors and the report address are added for you. Changing the policy clears the reports.', 'wpe-tuo' ),
		),
		'add_when_unknown' => array(
			'type'    => 'bool',
			'default' => false,
			'label'   => __( 'Add the headers even when the host could not be checked', 'wpe-tuo' ),
			'help'    => __( 'When the site cannot ask itself for its home page (a firewall challenge, for example), nothing is added, so no header is sent twice. Tick to add them anyway.', 'wpe-tuo' ),
		),
	),
	'overlaps'      => array( 'security' ),
	'overlap_notes' => array(
		/* translators: %s: plugin names. */
		'security' => __( '%s may send security headers too. WP-Edits adds only the ones missing when the host was last checked, so check the host again after changing that plugin\'s settings.', 'wpe-tuo' ),
	),
	'install'       => 'Tuonetti\WPEdits\Modules\SecurityHeaders\Headers::install',
	'uninstall'     => 'Tuonetti\WPEdits\Modules\SecurityHeaders\Headers::uninstall',
	'normalize'     => 'Tuonetti\WPEdits\Modules\SecurityHeaders\Headers::normalize',
	'info'          => 'Tuonetti\WPEdits\Modules\SecurityHeaders\Headers::info',
);
