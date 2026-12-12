<?php
/**
 * Public preview links: share an unpublished post with people who have no account.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'            => 'public_previews',
	'group'         => 'content',
	'title'         => __( 'Public preview links', 'wpe-tuo' ),
	'description'   => __( 'Adds a Public preview box to unpublished posts and pages. It makes a link that shows the draft to anyone who has it, without an account. The link expires, can be revoked at any time, tells search engines and caches not to keep the page, and stops working once the post is published.', 'wpe-tuo' ),
	'min_wp'        => '6.6',
	'default_on'    => false,
	'settings'      => array(
		'hours' => array(
			'type'    => 'int',
			'default' => 48,
			'min'     => 1,
			'max'     => 720,
			'label'   => __( 'Link lifetime (hours)', 'wpe-tuo' ),
			'help'    => __( 'How long a new link works, from 1 hour to 720 hours (30 days). Each link can also be given its own lifetime in the box.', 'wpe-tuo' ),
		),
	),
	'overlaps'      => array( 'previews' ),
	'uninstall'     => 'Tuonetti\WPEdits\Modules\PublicPreviews\Links::uninstall',
	'overlap_notes' => array(
		/* translators: %s: plugin names. */
		'previews' => __( '%s also makes public preview links. Keep one of them, so editors see one preview box.', 'wpe-tuo' ),
	),
);
