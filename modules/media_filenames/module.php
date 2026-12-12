<?php
/**
 * Media file names: tidy the names of uploaded files.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'media_filenames',
	'group'       => 'content',
	'title'       => __( 'Media file names', 'wpe-tuo' ),
	'description' => __( 'Tidies the name of every uploaded file, so links never break on a server that tells capitals apart. "Äiti Ö_kuva.JPG" becomes "aiti-o-kuva.jpg". Files already uploaded keep their names.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => false,
	'settings'    => array(
		'lowercase'     => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Lower case, the extension too', 'wpe-tuo' ),
		),
		'transliterate' => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'ä, ö and å to a, o and a; other accents removed', 'wpe-tuo' ),
		),
		'dashes'        => array(
			'type'    => 'bool',
			'default' => true,
			'label'   => __( 'Dashes for spaces and underscores, never two in a row', 'wpe-tuo' ),
		),
	),
);
