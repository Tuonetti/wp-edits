<?php
/**
 * REST namespaces of known plugins: namespace (or prefix) => who owns it and
 * whether its visitors need it. Visitor routes of an active plugin stay open
 * in allow-list mode; the others are known, so they raise no notice.
 *
 * Namespaces are matched as prefixes on whole segments: "wc/store" covers
 * "wc/store/v1/cart".
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'wc/store'              => array(
		'plugins' => array( 'woocommerce/woocommerce.php' ),
		'label'   => 'WooCommerce Store API (cart and checkout)',
		'visitor' => true,
	),
	'wc'                    => array(
		'plugins' => array( 'woocommerce/woocommerce.php' ),
		'label'   => 'WooCommerce',
		'visitor' => false,
	),
	'wc-admin'              => array(
		'plugins' => array( 'woocommerce/woocommerce.php' ),
		'label'   => 'WooCommerce admin',
		'visitor' => false,
	),
	'wc-analytics'          => array(
		'plugins' => array( 'woocommerce/woocommerce.php' ),
		'label'   => 'WooCommerce analytics',
		'visitor' => false,
	),
	'contact-form-7/v1'     => array(
		'plugins' => array( 'contact-form-7/wp-contact-form-7.php' ),
		'label'   => 'Contact Form 7',
		'visitor' => true,
	),
	'fluentform/v1'         => array(
		'plugins' => array( 'fluentform/fluentform.php' ),
		'label'   => 'Fluent Forms',
		'visitor' => false,
	),
	'complianz/v1'          => array(
		'plugins' => array( 'complianz-gdpr/complianz-gpdr.php', 'complianz-gdpr-premium/complianz-gpdr-premium.php' ),
		'label'   => 'Complianz consent banner',
		'visitor' => true,
	),
	'kb-lottieanimation/v1' => array(
		'plugins' => array( 'kadence-blocks/kadence-blocks.php' ),
		'label'   => 'Kadence Blocks animations',
		'visitor' => true,
	),
	'kb-design-library/v1'  => array(
		'plugins' => array( 'kadence-blocks/kadence-blocks.php' ),
		'label'   => 'Kadence Blocks design library',
		'visitor' => false,
	),
	'kb-design-tokens/v1'   => array(
		'plugins' => array( 'kadence-blocks/kadence-blocks.php' ),
		'label'   => 'Kadence Blocks',
		'visitor' => false,
	),
	'kb-image-picker/v1'    => array(
		'plugins' => array( 'kadence-blocks/kadence-blocks.php' ),
		'label'   => 'Kadence Blocks',
		'visitor' => false,
	),
	'kb-mailerlite/v1'      => array(
		'plugins' => array( 'kadence-blocks/kadence-blocks.php' ),
		'label'   => 'Kadence Blocks form integrations',
		'visitor' => false,
	),
	'kb-optimizer/v1'       => array(
		'plugins' => array( 'kadence-blocks/kadence-blocks.php' ),
		'label'   => 'Kadence Blocks optimizer',
		'visitor' => false,
	),
	'kb-vector/v1'          => array(
		'plugins' => array( 'kadence-blocks/kadence-blocks.php' ),
		'label'   => 'Kadence Blocks',
		'visitor' => false,
	),
	'kbp/v1'                => array(
		'plugins' => array( 'kadence-blocks-pro/kadence-blocks-pro.php' ),
		'label'   => 'Kadence Blocks Pro',
		'visitor' => false,
	),
	'wpml'                  => array(
		'plugins' => array( 'sitepress-multilingual-cms/sitepress.php' ),
		'label'   => 'WPML',
		'visitor' => false,
	),
	'google-site-kit/v1'    => array(
		'plugins' => array( 'google-site-kit/google-site-kit.php' ),
		'label'   => 'Site Kit by Google',
		'visitor' => false,
	),
	'seopress/v1'           => array(
		'plugins' => array( 'wp-seopress/seopress.php' ),
		'label'   => 'SEOPress',
		'visitor' => false,
	),
);
