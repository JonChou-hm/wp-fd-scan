<?php

namespace SoftTent\TodoX\Api\Controllers;

defined( 'ABSPATH' ) || exit;

use SoftTent\TodoX\Abstracts\RestApi;
use SoftTent\TodoX\Helpers\Fns;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the in-app login form.
 *
 * Lets a logged-out visitor authenticate without leaving the SPA, so the
 * hash route they landed on (e.g. `#/projects`) survives the round trip —
 * a server-side redirect through wp-login.php would lose it, since the
 * fragment is never sent to the server.
 *
 * @since 0.3.0
 */
class AuthController extends RestApi {

	protected $base = 'auth';

	public function routes(): void {
		register_rest_route(
            $this->namespace, '/' . $this->base . '/login', [
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'login' ],
					'permission_callback' => '__return_true',
				],
			]
        );
	}

	/**
	 * Authenticate a username/email + password pair and start a WP session.
	 *
	 * On success, `wp_signon()` sets the auth cookie on the response; the
	 * client is expected to reload the page afterwards so PHP re-renders
	 * with a fresh REST nonce tied to the now-logged-in user.
	 */
	public function login( WP_REST_Request $req ): WP_REST_Response|WP_Error {
		if ( is_user_logged_in() ) {
			return $this->ok( Fns::get_current_user_data() );
		}

		$username = sanitize_text_field( (string) $req->get_param( 'username' ) );
		$password = (string) $req->get_param( 'password' );

		if ( $username === '' || $password === '' ) {
			return $this->error( esc_html__( 'Please enter your username/email and password.', 'softtent-todox' ), 400 );
		}

		$user = wp_signon(
            [
				'user_login'    => $username,
				'user_password' => $password,
				'remember'      => (bool) $req->get_param( 'remember' ),
			],
            is_ssl()
        );

		if ( is_wp_error( $user ) ) {
			return $this->error( wp_strip_all_tags( $user->get_error_message() ), 401 );
		}

		wp_set_current_user( $user->ID );

		return $this->ok( Fns::get_current_user_data(), esc_html__( 'Logged in.', 'softtent-todox' ) );
	}
}
