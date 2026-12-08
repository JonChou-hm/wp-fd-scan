<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NUHELLO_REST_NAMESPACE = 'nuhello/v1';
const NUHELLO_REST_CHATBOT_ROUTE = '/chatbot';
const NUHELLO_STATUS_BAD_REQUEST = 400;

function nuhello_chatbot_rest_url() {
	return rest_url( NUHELLO_REST_NAMESPACE . NUHELLO_REST_CHATBOT_ROUTE );
}

function nuhello_owned_chatbots() {
	$chatbots = nuhello_api_request(
		array(
			'method' => 'GET',
			'path'   => '/wordpress/chatbots/my',
		)
	);

	return is_array( $chatbots ) ? $chatbots : array();
}

function nuhello_find_owned_chatbot( $bot_id ) {
	foreach ( nuhello_owned_chatbots() as $chatbot ) {
		if ( isset( $chatbot['id'] ) && (string) $chatbot['id'] === $bot_id ) {
			return $chatbot;
		}
	}

	return null;
}

function nuhello_can_manage_rest() {
	return current_user_can( NUHELLO_CAPABILITY );
}

function nuhello_register_chatbot_route() {
	register_rest_route(
		NUHELLO_REST_NAMESPACE,
		NUHELLO_REST_CHATBOT_ROUTE,
		array(
			'methods'             => 'POST',
			'callback'            => 'nuhello_save_chatbot',
			'permission_callback' => 'nuhello_can_manage_rest',
			'args'                => array(
				'botId' => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'nuhello_register_chatbot_route' );

function nuhello_save_chatbot( $request ) {
	$bot_id  = sanitize_text_field( (string) $request->get_param( 'botId' ) );
	$chatbot = nuhello_find_owned_chatbot( $bot_id );

	if ( null === $chatbot ) {
		return new WP_Error(
			'nuhello_unknown_chatbot',
			__( 'That chatbot is not available on this account.', 'nuhello' ),
			array( 'status' => NUHELLO_STATUS_BAD_REQUEST )
		);
	}

	nuhello_store_chatbot_choice( $chatbot );

	return array(
		'botId'          => nuhello_selected_bot(),
		'organizationId' => nuhello_organization_id(),
	);
}

function nuhello_store_chatbot_choice( $chatbot ) {
	update_option( NUHELLO_OPTION_BOT, sanitize_text_field( (string) $chatbot['id'] ) );

	$organization_id = isset( $chatbot['organizationId'] )
		? sanitize_text_field( (string) $chatbot['organizationId'] )
		: '';

	if ( '' !== $organization_id ) {
		update_option( NUHELLO_OPTION_ORGANIZATION, $organization_id );
	}

	nuhello_link_chatbot_to_connection();
	nuhello_store_embed();
}

function nuhello_link_chatbot_to_connection() {
	nuhello_api_request(
		array(
			'method' => 'PUT',
			'path'   => '/wordpress/connection/chatbot',
			'body'   => array(
				'website'   => get_site_url(),
				'chatbotId' => nuhello_selected_bot(),
			),
		)
	);
}
