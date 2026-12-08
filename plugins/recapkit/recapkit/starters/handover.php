<?php
/**
 * Starter: project handover.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

$recapkit_items = static function ( array $labels ) {
	return array_map(
		static function ( $label ) {
			return array( 'label' => $label );
		},
		$labels
	);
};

return array(
	'name'        => __( 'Project handover', 'recapkit' ),
	'description' => __( 'Everything a client needs when a new website goes live.', 'recapkit' ),
	'cover'       => __( 'Project Handover', 'recapkit' ),
	'sections'    => array(
		array(
			'title'  => __( 'Project summary', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'facts',
					'label'  => __( 'Project', 'recapkit' ),
					'config' => array( 'rows' => $recapkit_items( array( __( 'Project', 'recapkit' ), __( 'Launch date', 'recapkit' ), __( 'Live address', 'recapkit' ), __( 'Hosting', 'recapkit' ) ) ) ),
				),
				array(
					'type'  => 'text',
					'label' => __( 'Overview', 'recapkit' ),
				),
			),
		),
		array(
			'title'  => __( 'What was delivered', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'checklist',
					'label'  => __( 'Launch checklist', 'recapkit' ),
					'config' => array(
						'notes' => true,
						'items' => $recapkit_items(
							array(
								__( 'Design signed off', 'recapkit' ),
								__( 'Content added and proofread', 'recapkit' ),
								__( 'Contact forms tested', 'recapkit' ),
								__( 'Mobile layouts checked', 'recapkit' ),
								__( 'Search engine basics set up', 'recapkit' ),
								__( 'Analytics installed', 'recapkit' ),
								__( 'Backups scheduled', 'recapkit' ),
								__( 'Training given', 'recapkit' ),
							)
						),
					),
				),
			),
		),
		array(
			'title'  => __( 'Accounts and access', 'recapkit' ),
			'intro'  => __( 'Where each service lives and who owns it. Passwords are shared separately, never in this report.', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'table',
					'label'  => __( 'Services', 'recapkit' ),
					'help'   => __( 'Never put passwords in a report.', 'recapkit' ),
					'config' => array( 'columns' => $recapkit_items( array( __( 'Service', 'recapkit' ), __( 'Address', 'recapkit' ), __( 'Account owner', 'recapkit' ), __( 'Notes', 'recapkit' ) ) ) ),
				),
			),
		),
		array(
			'title'  => __( 'Looking after your site', 'recapkit' ),
			'blocks' => array(
				array(
					'type'  => 'text',
					'label' => __( 'How to', 'recapkit' ),
				),
				array(
					'type'  => 'links',
					'label' => __( 'Guides and recordings', 'recapkit' ),
				),
				array(
					'type'   => 'note',
					'label'  => __( 'Support', 'recapkit' ),
					'config' => array( 'content' => __( 'Need a hand? Reply to the email this report came with and we will get back to you within one working day.', 'recapkit' ) ),
				),
			),
		),
		array(
			'title'  => __( 'Sign-off', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'signoff',
					'label'  => __( 'Sign-off', 'recapkit' ),
					'config' => array( 'parties' => $recapkit_items( array( __( 'Delivered by', 'recapkit' ), __( 'Accepted by', 'recapkit' ) ) ) ),
				),
			),
		),
	),
);
