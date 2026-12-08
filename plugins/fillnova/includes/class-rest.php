<?php
/**
 * Admin REST API (builder).
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_REST
 */
class Fillnova_REST {

	const NS = 'fillnova/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Capability check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( apply_filters( 'fillnova_capability', 'manage_options' ) );
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/forms',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_forms' ),
					'permission_callback' => function () {
						return current_user_can( 'edit_posts' );
					},
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save_form' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/forms/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_form' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save_form' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'delete_form' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/forms/(?P<id>\\d+)/quick',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'quick_update' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/ai/generate',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ai_generate' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/ai/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'ai_status' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/templates/(?P<id>[a-z0-9_\-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_template' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		do_action( 'fillnova_rest_routes', self::NS );
	}

	/**
	 * GET /forms.
	 *
	 * @return WP_REST_Response
	 */
	public static function list_forms() {
		$out = array();
		foreach ( Fillnova_Forms::all( array( 'post_status' => 'publish' ) ) as $p ) {
			$out[] = array(
				'id'    => $p->ID,
				'title' => $p->post_title,
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * GET /forms/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_form( $req ) {
		$form = Fillnova_Forms::get( (int) $req['id'] );
		if ( ! $form ) {
			return new WP_Error( 'fillnova_not_found', __( 'Form not found.', 'fillnova' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $form );
	}

	/**
	 * POST /forms and /forms/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_form( $req ) {
		$body = $req->get_json_params();
		$data = array(
			'id'       => isset( $req['id'] ) ? (int) $req['id'] : 0,
			'title'    => isset( $body['title'] ) ? $body['title'] : '',
			'fields'   => isset( $body['fields'] ) ? $body['fields'] : array(),
			'settings' => isset( $body['settings'] ) ? $body['settings'] : array(),
			'status'   => isset( $body['status'] ) ? $body['status'] : 'publish',
		);
		$id   = Fillnova_Forms::save( $data );
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		return rest_ensure_response( Fillnova_Forms::get( $id ) );
	}

	/**
	 * POST /forms/{id}/quick – rename or publish / unpublish without touching fields.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function quick_update( $req ) {
		$id   = (int) $req['id'];
		$post = get_post( $id );
		if ( ! $post || Fillnova_Forms::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'fillnova_not_found', __( 'Form not found.', 'fillnova' ), array( 'status' => 404 ) );
		}
		$body = (array) $req->get_json_params();
		$arr  = array( 'ID' => $id );
		if ( isset( $body['title'] ) && '' !== trim( (string) $body['title'] ) ) {
			$arr['post_title'] = sanitize_text_field( (string) $body['title'] );
		}
		if ( isset( $body['status'] ) && in_array( $body['status'], array( 'publish', 'draft' ), true ) ) {
			$arr['post_status'] = $body['status'];
		}
		wp_update_post( $arr );
		$post = get_post( $id );
		return rest_ensure_response(
			array(
				'id'     => $id,
				'title'  => $post->post_title,
				'status' => $post->post_status,
			)
		);
	}

	/**
	 * DELETE /forms/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function delete_form( $req ) {
		Fillnova_Forms::delete( (int) $req['id'] );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * POST /ai/generate.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ai_generate( $req ) {
		$body   = $req->get_json_params();
		$result = Fillnova_AI::generate(
			isset( $body['prompt'] ) ? (string) $body['prompt'] : '',
			array(
				'mode'     => isset( $body['mode'] ) ? sanitize_key( $body['mode'] ) : 'auto',
				'language' => isset( $body['language'] ) ? sanitize_text_field( $body['language'] ) : '',
				'offline'  => ! empty( $body['offline'] ),
			)
		);
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400, 'ai' => Fillnova_AI::status() ) );
			return $result;
		}
		$result['remaining'] = Fillnova_AI::remaining();
		$result['ai']        = Fillnova_AI::status();
		return rest_ensure_response( $result );
	}

	/**
	 * GET /ai/status – which AI is used and how many generations are left.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function ai_status( $req ) {
		return rest_ensure_response( Fillnova_AI::status( ! empty( $req['refresh'] ) ) );
	}

	/**
	 * GET /templates/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_template( $req ) {
		$tpl = Fillnova_Templates::get( sanitize_key( $req['id'] ) );
		if ( ! $tpl ) {
			return new WP_Error( 'fillnova_not_found', __( 'Template not found.', 'fillnova' ), array( 'status' => 404 ) );
		}
		$schema = Fillnova_Forms::sanitize_schema(
			array(
				'fields'   => $tpl['fields'],
				'settings' => wp_parse_args( isset( $tpl['settings'] ) ? $tpl['settings'] : array(), Fillnova_Forms::default_settings() ),
			)
		);
		return rest_ensure_response(
			array(
				'title'    => $tpl['name'],
				'fields'   => $schema['fields'],
				'settings' => $schema['settings'],
			)
		);
	}

}
