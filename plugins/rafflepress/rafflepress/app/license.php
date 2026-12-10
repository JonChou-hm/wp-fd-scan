<?php
// Prevent direct file access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}



/**
 * Welcome Page On Activation
 */
add_action( 'admin_init', 'rafflepress_lite_welcome_screen_do_activation_redirect' );

function rafflepress_lite_welcome_screen_do_activation_redirect() {
	// Check PHP Version
	if ( version_compare( phpversion(), '5.3.3', '<=' ) ) {
		wp_die( wp_kses( __( "The minimum required version of PHP to run this plugin is PHP Version 5.3.3<br>Please contact your hosting company and ask them to upgrade this site's php verison.", 'rafflepress' ), array( 'br' => array() ) ), esc_html__( 'Upgrade PHP', 'rafflepress' ), 200 );
	}

	// Bail if no activation redirect
	if ( ! get_transient( '_rafflepress_welcome_screen_activation_redirect' ) ) {
		return;
	}

	// Delete the redirect transient
	delete_transient( '_rafflepress_welcome_screen_activation_redirect' );

	// Bail if activating from network, or bulk
	if ( is_network_admin() || isset( $_GET['activate-multi'] ) ) {
		return;
	}

	// Redirect to our page
	wp_safe_redirect( add_query_arg( array( 'page' => 'rafflepress_lite' ), admin_url( 'admin.php' ) ) . '#/welcome' );
}



/**
 * Save API Key
 *
 * @param string|null $api_key         A key to verify. Null reads the key from the settings page request.
 * @param bool        $return_response True returns the response and never sends JSON. The activate-license ability uses it.
 */
function rafflepress_lite_save_api_key( $api_key = null, $return_response = false ) {
	if ( check_ajax_referer( 'rafflepress_lite_save_api_key', '_wpnonce', false ) || ! empty( $api_key ) ) {
		// A request from the settings page needs the settings capability. Internal calls pass a key that was already verified.
		if ( empty( $api_key ) ) {
			if ( ! current_user_can( apply_filters( 'rafflepress_manage_options_capability', 'manage_options' ) ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to change the license.', 'rafflepress' ) ), 403 );
			}
			$api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
		}

		// get token and generate one if one does not exist
		$token = get_option( 'rafflepress_token' );
		if ( empty( $token ) ) {
			$token = strtolower( wp_generate_password( 32, false, false ) );
			update_option( 'rafflepress_token', $token );
		}

		// Validate the api key
		$data = array(
			'action'            => 'get-plugin-info',
			'api_key'           => $api_key,
			'token'             => $token,
			'wp_version'        => get_bloginfo( 'version' ),
			'domain'            => home_url(),
			'installed_version' => RAFFLEPRESS_VERSION,
			'slug'              => 'rafflepress',
		);

		if ( empty( $data['api_key'] ) ) {
			$response = array(
				'status' => 'false',
				'msg'    => 'License Key is Required.',
			);
			wp_send_json( $response );
			exit;
		}

		$headers = array();

		// Build the headers of the request.
		$headers = wp_parse_args(
			$headers,
			array(
				'Accept' => 'application/json',
			)
		);

		$url      = RAFFLEPRESS_API_URL . 'plugin-info';
		$response = wp_remote_post(
			$url,
			array(
				'body'    => $data,
				'headers' => $headers,
			)
		);

		if ( is_wp_error( $response ) ) {
			$response = array(
				'status' => 'false',
				'msg'    => $response->get_error_message(),
			);
			if ( $return_response ) {
				return $response;
			}
			wp_send_json( $response );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ) );

		// The server answers about a key with a 200 response and a JSON object. Anything else is a server error.
		$answered = 200 === wp_remote_retrieve_response_code( $response ) && is_object( $body );

		if ( $answered && ! empty( $body->valid ) && $body->valid == 'true' ) {
			// Store API key
			update_option( 'rafflepress_license_name', $body->plugin_name );
			update_option( 'rafflepress_api_token', $body->api_token );
			update_option( 'rafflepress_api_key', $data['api_key'] );
			update_option( 'rafflepress_api_message', $body->message );
			update_option( 'rafflepress_a', true );
			update_option( 'rafflepress_per', $body->per );
			$response = array(
				'status' => 'true',
				'msg'    => $body->message,
				'body'   => $body,
			);
		} elseif ( ! $answered ) {
			// Keep the stored license. No 'body' key tells the caller that the server gave no answer.
			$response = array(
				'status' => 'false',
				'msg'    => __( 'We couldn\'t reach the license server, so your license was not changed. Please try again in a few minutes.', 'rafflepress' ),
			);
		} else {
			$api_msg = __( 'Invalid License Key.', 'rafflepress' );
			if ( ! empty( $body->message ) && $body->message != 'Unauthenticated.' ) {
				$api_msg = $body->message;
			}
			update_option( 'rafflepress_license_name', '' );
			update_option( 'rafflepress_api_token', '' );
			update_option( 'rafflepress_api_key', '' );
			update_option( 'rafflepress_api_message', $api_msg );
			update_option( 'rafflepress_a', false );
			update_option( 'rafflepress_per', '' );
			$response = array(
				'status' => 'false',
				'msg'    => $api_msg,
				'body'   => $body,
			);
		}

		// Send Response
		if ( ! $return_response && ! empty( $_POST['api_key'] ) ) {
			wp_send_json( $response );
			exit;
		} else {
			return $response;
		}
	}
}


