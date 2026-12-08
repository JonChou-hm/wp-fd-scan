<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wtym_assets_init() {
	add_action( 'wp_enqueue_scripts', 'wtym_register_assets' );
}

function wtym_register_assets() {
	wp_register_style( 'wtym', WTYM_URL . 'assets/css/wtym.css', array(), WTYM_VERSION );
	wp_register_script( 'wtym', WTYM_URL . 'assets/js/wtym.js', array(), WTYM_VERSION, true );

	wp_localize_script( 'wtym', 'wtymData', array(
		'fieldLabels' => wtym_field_definitions(),
		'messages'    => array(
			'invalid_postcode' => __( 'That postcode does not look right. Please check and try again.', 'japeto-labs-write-to-your-mp' ),
			'no_constituency'  => __( 'We could not match that postcode to a constituency. Please check it and try again.', 'japeto-labs-write-to-your-mp' ),
			'vacant_seat'      => __( 'There is currently no MP for {constituency}. The seat is vacant, so there is no one to write to at the moment.', 'japeto-labs-write-to-your-mp' ),
			'no_email'         => __( 'We found your MP but no public email address is listed. You can contact them via the House of Commons on 020 7219 3000.', 'japeto-labs-write-to-your-mp' ),
			'lookup_failed'    => __( 'Something went wrong looking up your MP. Please try again in a moment.', 'japeto-labs-write-to-your-mp' ),
			'network'          => __( 'We could not reach the lookup service. Please try again in a moment.', 'japeto-labs-write-to-your-mp' ),
			'fill_required'    => __( 'Please fill in the required fields before sending.', 'japeto-labs-write-to-your-mp' ),
			'email_label'      => __( 'email:', 'japeto-labs-write-to-your-mp' ),
			'searching'        => __( 'Searching…', 'japeto-labs-write-to-your-mp' ),
			'find_my_mp'       => __( 'Find my MP', 'japeto-labs-write-to-your-mp' ),
			'required_mark'    => __( '(required)', 'japeto-labs-write-to-your-mp' ),
			'address_help'     => __( 'Including your address helps your MP confirm you are a constituent, so your message carries more weight. It is optional, and your postcode is filled in already.', 'japeto-labs-write-to-your-mp' ),
		),
	) );
}

function wtym_enqueue_assets() {
	wp_enqueue_style( 'wtym' );
	wp_enqueue_script( 'wtym' );
}
