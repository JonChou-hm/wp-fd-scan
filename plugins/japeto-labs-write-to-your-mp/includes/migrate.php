<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wtym_migrate_init() {
	add_action( 'admin_init', 'wtym_maybe_migrate' );
}

function wtym_maybe_migrate() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( get_option( 'wtym_migrated' ) ) {
		return;
	}

	$old_body = get_option( 'wilpf_wtmp_body', false );
	if ( false === $old_body ) {
		update_option( 'wtym_migrated', 1 );
		return;
	}

	$post_id = wp_insert_post( array(
		'post_type'   => 'wtym_campaign',
		'post_status' => 'publish',
		'post_title'  => __( 'Imported campaign', 'japeto-labs-write-to-your-mp' ),
	) );

	if ( $post_id && ! is_wp_error( $post_id ) ) {
		update_post_meta( $post_id, '_wtym_intro', get_option( 'wilpf_wtmp_intro', wtym_default_intro() ) );
		update_post_meta( $post_id, '_wtym_subject', get_option( 'wilpf_wtmp_subject', wtym_default_subject() ) );
		update_post_meta( $post_id, '_wtym_body', $old_body );
		update_post_meta( $post_id, WTYM_FIELDS_META, wtym_default_fields() );
	}

	update_option( 'wtym_migrated', 1 );
}
