<?php
// Prevent direct file access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Save Settings
 */
function rafflepress_lite_save_settings() {
	if ( check_ajax_referer( 'rafflepress_lite_save_settings' ) ) {
		if ( ! current_user_can( apply_filters( 'rafflepress_manage_options_capability', 'manage_options' ) ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to change these settings.', 'rafflepress' ) ), 403 );
		}

		$_POST = stripslashes_deep( $_POST );

		if ( ! empty( $_POST['settings'] ) && is_array( $_POST['settings'] ) ) {
			$input = map_deep( $_POST['settings'], 'sanitize_text_field' );
			$value = function ( $key ) use ( $input ) {
				return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? $input[ $key ] : '';
			};

			// Store only the keys that the settings page saves. Keep the slug and the recipients as saved
			// text, so that existing links and mail recipients stay the same.
			$settings = array(
				'updates'                           => in_array( $value( 'updates' ), array( 'none', 'daily', 'weekly' ), true ) ? $value( 'updates' ) : 'none',
				'updates_to'                        => $value( 'updates_to' ),
				'slug'                              => $value( 'slug' ),
				'disable_rafflepress_notifications' => 'true' === $value( 'disable_rafflepress_notifications' ),
				// Accept the older zone names too, so that a value saved by an earlier version stays valid.
				'default_timezone'                  => in_array( $value( 'default_timezone' ), timezone_identifiers_list( DateTimeZone::ALL_WITH_BC ), true ) ? $value( 'default_timezone' ) : 'UTC',
			);

			if ( '' === $settings['slug'] ) {
				$settings['slug'] = 'rafflepress';
			}
			if ( 'rafflepress' !== $settings['slug'] ) {
				rafflepress_lite_add_custom_slug( $settings['slug'] );
			}

			update_option( 'rafflepress_settings', wp_json_encode( $settings ) );

			$response = array(
				'status' => 'true',
				'msg'    => __( 'Settings Updated', 'rafflepress' ),
			);
		} else {
			$response = array(
				'status' => 'false',
				'msg'    => __( 'Error Updating Settings', 'rafflepress' ),
			);
		}

		// Send Response
		wp_send_json( $response );
		exit;
	}
}

/**
 * Dismiss Settings Lite CTA
 */
function rafflepress_lite_dismiss_settings_lite_cta() {
	if ( check_ajax_referer( 'rafflepress_lite_dismiss_settings_lite_cta' ) ) {
		$_POST = stripslashes_deep( $_POST );

		if ( ! empty( $_POST['dismiss'] ) ) {
			update_option( 'rafflepress_dismiss_settings_lite_cta', true );

			$response = array(
				'status' => 'true',

			);
		}

		// Send Response
		wp_send_json( $response );
		exit;
	}
}
