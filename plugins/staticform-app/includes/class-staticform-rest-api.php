<?php
/**
 * REST API endpoints for the Gutenberg block editor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StaticForm_REST_API {

    public function __construct() {
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
    }

    public function register_routes() {
        register_rest_route( 'staticform/v1', '/forms', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [ $this, 'get_forms' ],
            'permission_callback' => [ $this, 'editor_permission' ],
        ] );

        register_rest_route( 'staticform/v1', '/forms/(?P<id>[^/]+)', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [ $this, 'get_form' ],
            'permission_callback' => [ $this, 'editor_permission' ],
            'args'                => [
                'id' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ] );
    }

    public function editor_permission() {
        return current_user_can( 'edit_posts' );
    }

    public function get_forms( WP_REST_Request $request ) {
        $auth = new StaticForm_API_Key_Auth();
        if ( ! $auth->is_authenticated() ) {
            return new WP_Error( 'not_connected', __( 'StaticForm is not connected.', 'staticform-app' ), [ 'status' => 403 ] );
        }

        $api    = new StaticForm_API();
        $result = $api->list_forms( 1, 100 );

        if ( is_wp_error( $result ) ) {
            return new WP_Error( 'api_error', $result->get_error_message(), [ 'status' => 500 ] );
        }

        $forms = [];
        if ( isset( $result['data'] ) && is_array( $result['data'] ) ) {
            foreach ( $result['data'] as $form ) {
                $forms[] = [
                    'id'   => $form['id'],
                    'name' => $form['name'],
                ];
            }
        }

        return rest_ensure_response( $forms );
    }

    public function get_form( WP_REST_Request $request ) {
        $auth = new StaticForm_API_Key_Auth();
        if ( ! $auth->is_authenticated() ) {
            return new WP_Error( 'not_connected', __( 'StaticForm is not connected.', 'staticform-app' ), [ 'status' => 403 ] );
        }

        $api    = new StaticForm_API();
        $result = $api->get_form( $request['id'] );

        if ( is_wp_error( $result ) ) {
            return new WP_Error( 'api_error', $result->get_error_message(), [ 'status' => 500 ] );
        }

        $captcha_type = StaticForm_Public::normalize_captcha_type_static( $result['captchaType'] ?? 0 );

        return rest_ensure_response( [
            'id'               => $result['id']               ?? '',
            'name'             => $result['name']             ?? '',
            'fields'           => $result['fields']           ?? [],
            'captchaType'      => $captcha_type,
            'captchaKeyType'   => StaticForm_Public::normalize_captcha_key_type_static( $captcha_type, $result['captchaKeyType'] ?? '' ),
            'submissionMode'   => $result['submissionMode']   ?? null,
            'redirectSettings' => $result['redirectSettings'] ?? null,
        ] );
    }
}
