<?php
/**
 * SVG uploads: chosen roles may upload SVG files, each one cleaned first.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'            => 'svg_uploads',
	'group'         => 'security',
	'title'         => __( 'SVG uploads', 'wpe-tuo' ),
	'description'   => __( 'Lets the chosen roles upload SVG files. Every file is cleaned when it is uploaded: scripts, event handlers and references to other sites are removed, and a file that cannot be read as SVG is refused, as is compressed .svgz. SVGs show with their real size in the media library.', 'wpe-tuo' ),
	'min_wp'        => '6.6',
	'default_on'    => false,
	'settings'      => array(
		'roles' => array(
			'type'    => 'roles',
			'default' => array( 'administrator' ),
			'label'   => __( 'Who may upload SVG files', 'wpe-tuo' ),
			'help'    => __( 'They also need permission to upload files.', 'wpe-tuo' ),
		),
	),
	'overlaps'      => array( 'svg' ),
	'overlap_notes' => array(
		/* translators: %s: plugin names. */
		'svg' => __( '%s also handles SVG uploads. Keep one of them: with both, the stricter rule decides who may upload.', 'wpe-tuo' ),
	),
);
