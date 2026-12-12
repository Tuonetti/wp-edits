<?php
/**
 * Header and footer code: boxes for the head, the start of the body and the footer.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'header_footer_code',
	'group'       => 'content',
	'title'       => __( 'Header and footer code', 'wpe-tuo' ),
	'description' => __( 'Adds HTML and JavaScript, such as an analytics or verification tag, to every page: in the head, at the start of the body or in the footer. The code is printed as it is and never run as PHP. Only users who may post unfiltered HTML can change it.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'head'        => array(
			'type'       => 'code',
			'default'    => '',
			'max_length' => 65536,
			'label'      => __( 'In the head', 'wpe-tuo' ),
			'help'       => __( 'Before </head>. For meta tags, styles and most tracking scripts.', 'wpe-tuo' ),
		),
		'body'        => array(
			'type'       => 'code',
			'default'    => '',
			'max_length' => 65536,
			'label'      => __( 'At the start of the body', 'wpe-tuo' ),
			'help'       => __( 'Right after <body>, for tags that ask for it, such as a tag manager\'s noscript part. The theme must support it (most do).', 'wpe-tuo' ),
		),
		'footer'      => array(
			'type'       => 'code',
			'default'    => '',
			'max_length' => 65536,
			'label'      => __( 'In the footer', 'wpe-tuo' ),
			'help'       => __( 'Before </body>. For scripts that can wait until the page has loaded.', 'wpe-tuo' ),
		),
		'skip_admins' => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Leave the code out for administrators', 'wpe-tuo' ),
			'help'    => __( 'So your own visits are not counted.', 'wpe-tuo' ),
		),
	),
	'normalize'   => 'Tuonetti\WPEdits\Modules\HeaderFooterCode\Code::normalize',
);
