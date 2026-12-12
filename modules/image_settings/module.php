<?php
/**
 * Image settings: big-image limit, quality, output format and which sizes are made.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'            => 'image_settings',
	'group'         => 'content',
	'title'         => __( 'Image settings', 'wpe-tuo' ),
	'description'   => __( 'Sets how WordPress handles uploaded images: the size above which it scales an image down, JPEG and WebP quality, saving as WebP or AVIF (offered only when the server can write them), and which image sizes are made at all. Applies to new uploads.', 'wpe-tuo' ),
	'min_wp'        => '6.6',
	'default_on'    => false,
	'settings'      => array(
		'big_image'      => array(
			'type'          => 'enum',
			'default'       => 'default',
			'choices'       => array( 'default', 'off', '1920', '2560', 'custom' ),
			'choice_labels' => array(
				'default' => __( 'As WordPress does (2560 pixels)', 'wpe-tuo' ),
				'off'     => __( 'Never scale down', 'wpe-tuo' ),
				'1920'    => __( '1920 pixels', 'wpe-tuo' ),
				'2560'    => __( '2560 pixels', 'wpe-tuo' ),
				'custom'  => __( 'Custom, below', 'wpe-tuo' ),
			),
			'label'         => __( 'Scale down images larger than', 'wpe-tuo' ),
			'help'          => __( 'The longer side, in pixels. The original stays in the uploads folder.', 'wpe-tuo' ),
		),
		'big_image_px'   => array(
			'type'    => 'int',
			'default' => 2560,
			'min'     => 800,
			'max'     => 10000,
			'label'   => __( 'Custom limit (pixels)', 'wpe-tuo' ),
		),
		'jpeg_quality'   => array(
			'type'    => 'int',
			'default' => 0,
			'min'     => 0,
			'max'     => 100,
			'label'   => __( 'JPEG quality', 'wpe-tuo' ),
			'help'    => __( '1 to 100. 0 keeps the WordPress default (82).', 'wpe-tuo' ),
		),
		'webp_quality'   => array(
			'type'    => 'int',
			'default' => 0,
			'min'     => 0,
			'max'     => 100,
			'label'   => __( 'WebP quality', 'wpe-tuo' ),
			'help'    => __( '1 to 100. 0 keeps the WordPress default (86).', 'wpe-tuo' ),
		),
		'output'         => array(
			'type'          => 'enum',
			'default'       => 'none',
			'choices'       => array( 'none', 'webp', 'avif' ),
			'choice_labels' => array(
				'none' => __( 'Keep the uploaded format', 'wpe-tuo' ),
				'webp' => __( 'WebP', 'wpe-tuo' ),
				'avif' => __( 'AVIF', 'wpe-tuo' ),
			),
			'label'         => __( 'Save JPEG and PNG images as', 'wpe-tuo' ),
			'help'          => __( 'The sizes WordPress makes are saved in this format; the uploaded file is kept as it is. GIF images are left alone, as they may move.', 'wpe-tuo' ),
		),
		'disabled_sizes' => array(
			'type'    => 'strings',
			'default' => array(),
			'pattern' => '#^[A-Za-z0-9_.-]{1,100}$#',
			'label'   => __( 'Image sizes not to make', 'wpe-tuo' ),
			'help'    => __( 'One size name per line, from the list on this card. Fewer sizes save disk space; a theme that needs a missing size uses the next larger one.', 'wpe-tuo' ),
		),
	),
	'overlaps'      => array( 'image_optim' ),
	'overlap_notes' => array(
		/* translators: %s: plugin names. */
		'image_optim' => __( '%s may already convert images to WebP or AVIF. If it does, keep "Save JPEG and PNG images as" on the uploaded format, so images are not converted twice.', 'wpe-tuo' ),
	),
	'normalize'     => 'Tuonetti\WPEdits\Modules\ImageSettings\Images::normalize',
	'info'          => 'Tuonetti\WPEdits\Modules\ImageSettings\Images::info',
);
