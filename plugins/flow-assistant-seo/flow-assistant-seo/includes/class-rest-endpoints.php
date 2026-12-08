<?php
namespace FlowAssistantSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rest_Endpoints {

	const NAMESPACE_ID = 'flow-assistant-seo/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function url() {
		return esc_url_raw( rest_url( self::NAMESPACE_ID . '/articles' ) );
	}

	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_ID,
			'/articles',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_article' ),
				'permission_callback' => array( __CLASS__, 'can_generate' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_ID,
			'/posts/(?P<id>\d+)/seo',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'apply_seo' ),
				'permission_callback' => array( __CLASS__, 'can_edit_post' ),
			)
		);
	}

	public static function seo_url( $post_id ) {
		return esc_url_raw( rest_url( self::NAMESPACE_ID . '/posts/' . (int) $post_id . '/seo' ) );
	}

	public static function can_generate() {
		return Access::can_generate();
	}

	public static function can_edit_post( \WP_REST_Request $request ) {
		return Access::can_generate() && current_user_can( 'edit_post', (int) $request['id'] );
	}

	/**
	 * Saves the SEO fields of a post and sends them to the active SEO
	 * plugin(s). The values come from the box of the edit screen (reviewed by
	 * the user); without values, the ones saved with the post are sent.
	 */
	public static function apply_seo( \WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		$data    = $request->get_json_params();

		if ( is_array( $data ) && ( isset( $data['seo_title'] ) || isset( $data['description'] ) || isset( $data['keyword'] ) ) ) {
			$fields = Article_Generator::seo_fields(
				isset( $data['seo_title'] ) ? $data['seo_title'] : '',
				isset( $data['description'] ) ? $data['description'] : '',
				isset( $data['keyword'] ) ? $data['keyword'] : ''
			);
			update_post_meta( $post_id, '_flow_assistant_seo_title', wp_slash( $fields['seo_title'] ) );
			update_post_meta( $post_id, '_flow_assistant_seo_description', wp_slash( $fields['description'] ) );
			update_post_meta( $post_id, '_flow_assistant_seo_keyword', wp_slash( $fields['keyword'] ) );
		}

		$values  = Meta_Box::values( $post_id );
		$plugins = Seo_Adapter::apply( $post_id, $values['seo_title'], $values['description'], $values['keyword'] );

		// The featured image gets the keyword as alternative text, only when it has none.
		$image_id  = (int) get_post_thumbnail_id( $post_id );
		$image_alt = $image_id && current_user_can( 'edit_post', $image_id ) && Article_Generator::fill_image_alt( $image_id, $values['keyword'] );

		return rest_ensure_response(
			array(
				'plugins'   => $plugins,
				'values'    => $values,
				'image_alt' => $image_alt,
			)
		);
	}

	public static function create_article( \WP_REST_Request $request ) {
		$data = $request->get_json_params();
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'flow_assistant_seo_bad_request', __( 'Invalid request.', 'flow-assistant-seo' ), array( 'status' => 400 ) );
		}

		$result = Article_Generator::create( $data );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}
}
