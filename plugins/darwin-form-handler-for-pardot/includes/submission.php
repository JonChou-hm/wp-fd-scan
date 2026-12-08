<?php
/**
 * Submission handler for CF7 Pardot Integration.
 *
 * @package DarwinCF7PardotIntegration
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

add_action( 'wpcf7_mail_sent', 'cf7_pardot_handle_mail_sent' );

/**
 * Send Contact Form 7 submissions to Salesforce Pardot Form Handler.
 *
 * @param object $contact_form The contact form object.
 */
function cf7_pardot_handle_mail_sent( $contact_form ) {
	$submission = WPCF7_Submission::get_instance();

	if ( ! $submission ) {
		return;
	}

	$posted_data = $submission->get_posted_data();

	// =========================
	// PARDOT ENDPOINT.
	// =========================
	$endpoint = get_post_meta( $contact_form->id(), '_cf7_pardot_url', true );

	if ( empty( $endpoint ) ) {
		return;
	}

	// =========================
	// DYNAMIC DATA MAPPING.
	// =========================
	$user_data = array();

	// Get the public URLs for uploaded files.
	$pardot_file_urls = isset( $GLOBALS['cf7_pardot_uploaded_file_urls'] ) && is_array( $GLOBALS['cf7_pardot_uploaded_file_urls'] )
		? $GLOBALS['cf7_pardot_uploaded_file_urls']
		: array();

	foreach ( $posted_data as $key => $value ) {

		// Skip CF7 internal/system fields (like _wpcf7, _wpcf7_unit_tag etc.).
		if ( strpos( $key, '_' ) === 0 ) {
			continue;
		}

		// If this field has uploaded files with public URLs, use them.
		if ( isset( $pardot_file_urls[ $key ] ) ) {
			$user_data[ $key ] = implode( ', ', array_map( 'esc_url_raw', $pardot_file_urls[ $key ] ) );
			continue;
		}

		// Convert array values (checkbox, multi-select).
		if ( is_array( $value ) ) {
			$user_data[ $key ] = implode( ', ', $value );
		} else {
			$user_data[ $key ] = $value;
		}
	}

	// Find multifile fields in the form to set dynamic file keys.
	$multifile_tags       = $contact_form->scan_form_tags( array( 'type' => array( 'multifile', 'multifile*' ) ) );
	$multifile_keys_added = array();

	if ( ! empty( $multifile_tags ) ) {
		foreach ( $multifile_tags as $tag ) {
			$field_name = $tag->name;
			if ( ! empty( $field_name ) ) {
				$multifile_keys_added[] = $field_name;
				if ( isset( $pardot_file_urls[ $field_name ] ) ) {
					$user_data[ $field_name ] = implode( ', ', array_map( 'esc_url_raw', $pardot_file_urls[ $field_name ] ) );
				} else {
					$user_data[ $field_name ] = '';
				}
			}
		}
	}

	// For backwards compatibility and general purpose, create a combined list of all file URLs.
	$all_file_urls = array();
	if ( ! empty( $pardot_file_urls ) ) {
		foreach ( $pardot_file_urls as $field_urls ) {
			if ( is_array( $field_urls ) ) {
				$all_file_urls = array_merge( $all_file_urls, $field_urls );
			}
		}
	}

	// If no specific multifile fields were mapped, fallback to 'file_urls'.
	if ( empty( $multifile_keys_added ) && ! empty( $all_file_urls ) ) {
		$user_data['file_urls'] = implode( ', ', array_map( 'esc_url_raw', $all_file_urls ) );
	}

	// =========================
	// SEND TO PARDOT.
	// =========================
	$response = wp_remote_post(
		$endpoint,
		array(
			'method'  => 'POST',
			'timeout' => 20,
			'body'    => $user_data,
		)
	);

	if ( is_wp_error( $response ) ) {
		set_transient(
			'cf7_pardot_submission_error',
			array(
				'code' => $response->get_error_message(),
				'time' => time(),
			),
			DAY_IN_SECONDS
		);
		return;
	}

	$response_code = wp_remote_retrieve_response_code( $response );
	if ( $response_code < 200 || $response_code >= 300 ) {
		set_transient(
			'cf7_pardot_submission_error',
			array(
				'code' => $response_code,
				'time' => time(),
			),
			DAY_IN_SECONDS
		);
	}
}
