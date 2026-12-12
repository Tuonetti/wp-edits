<?php
/**
 * Site health.
 *
 * @package WP_Edits_By_Tuonetti
 */

return array(
	'id'          => 'site_health',
	'group'       => 'security',
	'title'       => __( 'Site health', 'wpe-tuo' ),
	'description' => __( 'Checks the hosting once a day: PHP version and limits, the database, speed, the HTTPS certificate, scheduled tasks, disk space, email and files that should not be public. The results appear in Tools > Site Health and in the Tuonetti dashboard box for those who manage WP-Edits, with advice written for the detected host. Clients see one calm line. It only reports and changes nothing.', 'wpe-tuo' ),
	'min_wp'      => '6.6',
	'default_on'  => true,
	'settings'    => array(
		'hosted_by_tuonetti' => array(
			'type'          => 'enum',
			'default'       => 'unknown',
			'choices'       => array( 'unknown', 'yes', 'no' ),
			'choice_labels' => array(
				'unknown' => __( 'Not set yet', 'wpe-tuo' ),
				'yes'     => __( 'Yes, Tuonetti hosts this site', 'wpe-tuo' ),
				'no'      => __( 'No, another host runs it', 'wpe-tuo' ),
			),
			'label'         => __( 'Hosted by Tuonetti', 'wpe-tuo' ),
			'help'          => __( 'Yes: advice is written for Tuonetti. No: when the host holds the site back, the site\'s administrators see the offer to move it to Tuonetti\'s hosting. Until this is set, nobody sees the offer.', 'wpe-tuo' ),
		),
	),
	'normalize'   => 'Tuonetti\WPEdits\Modules\SiteHealth\Presenter::normalize',
	'install'     => 'Tuonetti\WPEdits\Modules\SiteHealth\Runner::install',
	'uninstall'   => 'Tuonetti\WPEdits\Modules\SiteHealth\Runner::uninstall',
	'info'        => 'Tuonetti\WPEdits\Modules\SiteHealth\Presenter::info',
);
