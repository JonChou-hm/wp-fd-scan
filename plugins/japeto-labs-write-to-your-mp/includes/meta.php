<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WTYM_STRING_META = array( '_wtym_intro', '_wtym_subject', '_wtym_body', '_wtym_org_name', '_wtym_reply_hint' );
const WTYM_FIELDS_META = '_wtym_fields';

function wtym_meta_init() {
	add_action( 'init', 'wtym_register_campaign_meta' );
}

function wtym_register_campaign_meta() {
	foreach ( WTYM_STRING_META as $key ) {
		register_post_meta( 'wtym_campaign', $key, array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => false,
			'sanitize_callback' => ( '_wtym_body' === $key ) ? 'sanitize_textarea_field' : 'sanitize_text_field',
			'auth_callback'     => 'wtym_can_edit_campaigns',
		) );
	}
}

function wtym_can_edit_campaigns() {
	return current_user_can( 'edit_posts' );
}

function wtym_get_meta( $post_id, $key, $default = '' ) {
	$value = get_post_meta( $post_id, $key, true );
	return ( '' === $value || null === $value ) ? $default : $value;
}

function wtym_get_fields_config( $post_id ) {
	$stored   = get_post_meta( $post_id, WTYM_FIELDS_META, true );
	$defaults = wtym_default_fields();
	if ( ! is_array( $stored ) ) {
		return $defaults;
	}
	$config = array();
	foreach ( $defaults as $key => $default ) {
		$config[ $key ] = array(
			'show'     => ! empty( $stored[ $key ]['show'] ),
			'required' => ! empty( $stored[ $key ]['required'] ),
		);
	}
	return $config;
}

function wtym_sanitize_fields_config( $raw ) {
	$config = array();
	foreach ( wtym_default_fields() as $key => $default ) {
		$config[ $key ] = array(
			'show'     => ! empty( $raw[ $key ]['show'] ),
			'required' => ! empty( $raw[ $key ]['required'] ),
		);
	}
	return $config;
}

function wtym_resolve_campaign( $slug = '', $id = 0 ) {
	if ( $id ) {
		$post = get_post( (int) $id );
	} elseif ( $slug ) {
		$post = get_page_by_path( $slug, OBJECT, 'wtym_campaign' );
	} else {
		$latest = get_posts( array(
			'post_type'   => 'wtym_campaign',
			'post_status' => current_user_can( 'edit_posts' )
				? array( 'publish', 'draft', 'pending', 'private', 'future' )
				: array( 'publish' ),
			'numberposts' => 1,
		) );
		$post = $latest ? $latest[0] : null;
	}

	if ( ! $post || 'wtym_campaign' !== $post->post_type ) {
		return null;
	}

	if ( 'publish' === $post->post_status ) {
		return $post;
	}
	return current_user_can( 'read_post', $post->ID ) ? $post : null;
}

function wtym_campaign_payload( $post ) {
	$id        = $post->ID;
	$org_name  = wtym_get_meta( $id, '_wtym_org_name', '' );
	return array(
		'subject'    => wtym_get_meta( $id, '_wtym_subject', wtym_default_subject() ),
		'body'       => wtym_get_meta( $id, '_wtym_body', wtym_default_body() ),
		'fields'     => wtym_get_fields_config( $id ),
		'reply_hint' => wtym_get_meta( $id, '_wtym_reply_hint', wtym_default_reply_hint( $org_name ) ),
	);
}
