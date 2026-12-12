<?php
/**
 * The maintenance and coming soon page: one self-contained document, no outside requests.
 *
 * @package WP_Edits_By_Tuonetti
 *
 * @var array{lang: string, heading: string, text: string, site: string, built: string, site_url: string, logo: string} $wpe_tuo_page
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $wpe_tuo_page['lang'] ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( '' !== $wpe_tuo_page['site'] ? $wpe_tuo_page['site'] . ' – ' . $wpe_tuo_page['heading'] : $wpe_tuo_page['heading'] ); ?></title>
<style>
*{box-sizing:border-box}
html,body{height:100%;margin:0}
body{display:flex;align-items:center;justify-content:center;padding:2rem;background:#365CF6;background:linear-gradient(135deg,#365CF6 0%,#1D3BB3 100%);color:#fff;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;text-align:center;line-height:1.5}
main{max-width:34rem}
.logo svg{width:min(18rem,70vw);height:auto;display:block;margin:0 auto 2.5rem}
h1{font-size:clamp(1.8rem,5vw,2.6rem);margin:0 0 .75rem;font-weight:700;letter-spacing:-.01em}
p{margin:0 0 .5rem;font-size:1.1rem;opacity:.92}
.site{font-weight:600;opacity:1}
footer{margin-top:3rem;font-size:.9rem;opacity:.8}
a{color:#fff;text-underline-offset:.2em}
a:focus-visible{outline:2px solid #fff;outline-offset:3px}
</style>
</head>
<body>
<main>
	<div class="logo" aria-hidden="true"><?php echo wp_kses( $wpe_tuo_page['logo'], \Tuonetti\WPEdits\Brand::svg_kses() ); ?></div>
	<h1><?php echo esc_html( $wpe_tuo_page['heading'] ); ?></h1>
	<?php if ( '' !== $wpe_tuo_page['site'] ) : ?>
		<p class="site"><?php echo esc_html( $wpe_tuo_page['site'] ); ?></p>
	<?php endif; ?>
	<p><?php echo esc_html( $wpe_tuo_page['text'] ); ?></p>
	<footer><a href="<?php echo esc_url( $wpe_tuo_page['site_url'] ); ?>"><?php echo esc_html( $wpe_tuo_page['built'] ); ?></a></footer>
</main>
</body>
</html>
