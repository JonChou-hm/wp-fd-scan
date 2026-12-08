<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wtym_field_definitions() {
	return array(
		'first_name' => __( 'First name', 'japeto-labs-write-to-your-mp' ),
		'last_name'  => __( 'Last name', 'japeto-labs-write-to-your-mp' ),
		'address'    => __( 'Postal address', 'japeto-labs-write-to-your-mp' ),
	);
}

function wtym_default_fields() {
	return array(
		'first_name' => array( 'show' => true, 'required' => true ),
		'last_name'  => array( 'show' => true, 'required' => true ),
		'address'    => array( 'show' => true, 'required' => false ),
	);
}

function wtym_default_intro() {
	return __( 'Enter your postcode to find your MP and send them a message.', 'japeto-labs-write-to-your-mp' );
}

function wtym_default_subject() {
	return __( 'A message from your constituent', 'japeto-labs-write-to-your-mp' );
}

function wtym_default_body() {
	return __(
		"Dear {mp_name},\n\nI am writing to you as your constituent in {constituency}.\n\n[Replace this paragraph with your campaign ask. Supporters can edit it before sending.]\n\nI would be grateful for your support on this issue and look forward to your response.\n\nYours sincerely,\n{first_name} {last_name}\n\n{address}",
		'japeto-labs-write-to-your-mp'
	);
}

function wtym_default_reply_hint( $org_name = '' ) {
	if ( $org_name ) {
		/* translators: %s: campaigning organisation name. */
		return sprintf( __( 'This opens your own email program with everything filled in. You can review it, then press send. Please consider sharing any reply with %s.', 'japeto-labs-write-to-your-mp' ), $org_name );
	}
	return __( 'This opens your own email program with everything filled in. You can review it, then press send.', 'japeto-labs-write-to-your-mp' );
}
