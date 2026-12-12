<?php
/**
 * Plugins and themes that already do part of what a module does, by category:
 * plugin file (or theme:<folder>) => name.
 * Modules list the categories they overlap with in their catalogue key "overlaps".
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'security'     => array(
		'wordfence/wordfence.php'                   => 'Wordfence Security',
		'better-wp-security/better-wp-security.php' => 'Solid Security',
		'sucuri-scanner/sucuri.php'                 => 'Sucuri Security',
		'all-in-one-wp-security-and-firewall/wp-security.php' => 'All-In-One Security',
		'jetpack-protect/jetpack-protect.php'       => 'Jetpack Protect',
	),
	'login_limit'  => array(
		'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php' => 'Limit Login Attempts Reloaded',
		'wordfence/wordfence.php'                   => 'Wordfence Security',
		'better-wp-security/better-wp-security.php' => 'Solid Security',
		'all-in-one-wp-security-and-firewall/wp-security.php' => 'All-In-One Security',
		'loginizer/loginizer.php'                   => 'Loginizer',
		'jetpack/jetpack.php'                       => 'Jetpack',
	),
	'smtp'         => array(
		'fluent-smtp/fluent-smtp.php'   => 'FluentSMTP',
		'wp-mail-smtp/wp_mail_smtp.php' => 'WP Mail SMTP',
		'post-smtp/postman-smtp.php'    => 'Post SMTP',
		'easy-wp-smtp/easy-wp-smtp.php' => 'Easy WP SMTP',
	),
	'seo'          => array(
		'wp-seopress/seopress.php'                    => 'SEOPress',
		'wp-seopress-pro/seopress-pro.php'            => 'SEOPress PRO',
		'wordpress-seo/wp-seo.php'                    => 'Yoast SEO',
		'seo-by-rank-math/rank-math.php'              => 'Rank Math SEO',
		'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All in One SEO',
		'autodescription/autodescription.php'         => 'The SEO Framework',
	),
	'classic'      => array(
		'classic-editor/classic-editor.php'       => 'Classic Editor',
		'classic-widgets/classic-widgets.php'     => 'Classic Widgets',
		'disable-gutenberg/disable-gutenberg.php' => 'Disable Gutenberg',
	),
	'consent'      => array(
		'complianz-gdpr/complianz-gpdr.php'   => 'Complianz',
		'complianz-gdpr-premium/complianz-gpdr-premium.php' => 'Complianz Premium',
		'cookiebot/cookiebot.php'             => 'Cookiebot',
		'cookie-law-info/cookie-law-info.php' => 'CookieYes',
		'real-cookie-banner/index.php'        => 'Real Cookie Banner',
	),
	'image_optim'  => array(
		'shortpixel-image-optimiser/wp-shortpixel.php'  => 'ShortPixel Image Optimizer',
		'imagify/imagify.php'                           => 'Imagify',
		'ewww-image-optimizer/ewww-image-optimizer.php' => 'EWWW Image Optimizer',
		'wp-smushit/wp-smush.php'                       => 'Smush',
		'optimole-wp/optimole-wp.php'                   => 'Optimole',
		'webp-express/webp-express.php'                 => 'WebP Express',
	),
	'builder'      => array(
		'breakdance/plugin.php'                      => 'Breakdance',
		'elementor/elementor.php'                    => 'Elementor',
		'kadence-blocks/kadence-blocks.php'          => 'Kadence Blocks',
		'beaver-builder-lite-version/fl-builder.php' => 'Beaver Builder',
		'oxygen/functions.php'                       => 'Oxygen',
		'theme:kadence'                              => 'Kadence theme',
	),
	'page_cache'   => array(
		'wp-rocket/wp-rocket.php'             => 'WP Rocket',
		'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache',
		'w3-total-cache/w3-total-cache.php'   => 'W3 Total Cache',
		'wp-super-cache/wp-cache.php'         => 'WP Super Cache',
		'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache',
		'breeze/breeze.php'                   => 'Breeze',
		'sg-cachepress/sg-cachepress.php'     => 'SiteGround Speed Optimizer',
		'cache-enabler/cache-enabler.php'     => 'Cache Enabler',
		'runcloud-hub/runcloud-hub.php'       => 'RunCloud Hub',
	),
	'xmlrpc_users' => array(
		'jetpack/jetpack.php' => 'Jetpack',
	),
	'previews'     => array(
		'public-post-preview/public-post-preview.php' => 'Public Post Preview',
	),
	'svg'          => array(
		'safe-svg/safe-svg.php'       => 'Safe SVG',
		'svg-support/svg-support.php' => 'SVG Support',
	),
);
