<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function zerocookiepc_env_value( $key ) {
	$value = getenv( $key );

	if ( false !== $value && '' !== $value ) {
		return (string) $value;
	}

	if ( isset( $_ENV[ $key ] ) && '' !== $_ENV[ $key ] ) {
		return isset( $_ENV[ $key ] ) ? sanitize_text_field( wp_unslash( $_ENV[ $key ] ) ) : '';
	}

	if ( defined( $key ) ) {
		return (string) constant( $key );
	}

	return '';
}

function zerocookiepc_get_remote_state( $force_refresh = false ) {
	if ( ! $force_refresh ) {
		$cached = get_transient( 'zerocookiepc_remote_state' );
		if ( $cached && is_array( $cached ) ) return $cached;
	}

	$api_base       = zerocookiepc_get_api_base_url();
	$domain         = zerocookiepc_get_license_domain();
	$billing_secret = get_option( 'zerocookiepc_billing_secret', '' );

	if ( empty( $api_base ) || empty( $domain ) || empty( $billing_secret ) ) return array();

	$timestamp = gmdate( 'c' );
	$body = array(
		'domain'    => $domain,
		'timestamp' => $timestamp,
		'signature' => hash_hmac( 'sha256', $domain . '|' . $timestamp, $billing_secret ),
	);

	$response = wp_remote_post(
		rtrim( $api_base, '/' ) . '/verify-signed',
		array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body ),
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $response ) ) {
		zerocookiepc_log( 'Remote state request failed.', array( 'error' => $response->get_error_message() ) );
		return array();
	}

	$code = wp_remote_retrieve_response_code( $response );
	$raw  = wp_remote_retrieve_body( $response );
	$data = json_decode( $raw, true );

	if ( 200 !== (int) $code || ! is_array( $data ) ) {
		zerocookiepc_log( 'Remote state bad response.', array( 'code' => $code, 'body' => $raw ) );
		return array();
	}

	set_transient( 'zerocookiepc_remote_state', $data, 300 );

	if ( ! empty( $data['key'] ) ) {
		update_option( 'zerocookiepc_key', sanitize_text_field( $data['key'] ) );
	}
	if ( ! empty( $data['plan'] ) ) {
		update_option( 'zerocookiepc_plan', sanitize_text_field( $data['plan'] ) );
	}

	return $data;
}

function zerocookiepc_get_billing_management( $state ) {
	$management = $state['billing_management'] ?? '';
	if ( in_array( $management, array( 'agency', 'direct' ), true ) ) {
		return $management;
	}

	if ( true !== ( $state['ok'] ?? false ) ) {
		return '';
	}

	if ( 'portal_entitlement' === ( $state['billing_source'] ?? '' ) ||
		( ! empty( $state['portal_account_id'] ) && ! empty( $state['portal_site_id'] ) ) ) {
		return 'agency';
	}

	$activation = get_option( 'zerocookiepc_agency_activation', array() );
	if ( is_array( $activation ) &&
		zerocookiepc_get_license_domain() === ( $activation['domain'] ?? '' ) &&
		zerocookiepc_get_api_base_url() === ( $activation['api_base'] ?? '' ) &&
		! empty( $activation['license_key'] ) &&
		get_option( 'zerocookiepc_key', '' ) === $activation['license_key'] ) {
		return 'agency';
	}

	return 'unavailable' === $management ? 'unavailable' : '';
}

function zerocookiepc_get_billing_status( $force_refresh = false ) {
	$data = zerocookiepc_get_remote_state( $force_refresh );
	return isset( $data['billing_status'] ) ? strtolower( (string) $data['billing_status'] ) : 'unknown';
}

function zerocookiepc_get_scan_status( $force_refresh = false ) {
	/*
	 * A completed browser scan stored by the plugin is the authoritative
	 * scan state for the current installation. The billing API may still
	 * contain an older scanStatus value, so do not let it overwrite the
	 * freshly completed local result.
	 */
	$local_status = get_option( 'zerocookiepc_scan_status_local', '' );

	if ( '' !== $local_status ) {
		return strtolower( (string) $local_status );
	}

	$data = zerocookiepc_get_remote_state( $force_refresh );
	return isset( $data['scanStatus'] ) ? strtolower( (string) $data['scanStatus'] ) : 'unknown';
}

function zerocookiepc_get_shield_visual_state() {
    $billing_status = zerocookiepc_get_billing_status();
    $scan_status    = zerocookiepc_get_scan_status();

    $scan_clean = function_exists( 'zerocookiepc_scan_status_is_clean' )
        ? zerocookiepc_scan_status_is_clean( $scan_status )
        : in_array( strtolower( trim( (string) $scan_status ) ), array( 'pass', 'passing', 'clean' ), true );

    if ( ! $scan_clean ) return 'red';
    if ( in_array( $billing_status, array( 'past_due', 'trial_expired', 'grace_period' ), true ) ) return 'silver';
    if ( in_array( $billing_status, array( 'active', 'trial', 'paid', 'current' ), true ) ) return 'platinum';

    return 'red';
}

function zerocookiepc_register_site( $plan = 'basic' ) {
	$response = wp_remote_post(
		rtrim( zerocookiepc_get_api_base_url(), '/' ) . '/register',
		array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'domain' => zerocookiepc_get_license_domain(),
					'email'  => get_option( 'admin_email' ),
					'plan'   => $plan,
				)
			),
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $response ) ) return false;

	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( 200 !== (int) $code || empty( $data['key'] ) || empty( $data['billing_secret'] ) ) return false;

	update_option( 'zerocookiepc_key', sanitize_text_field( $data['key'] ) );
	update_option( 'zerocookiepc_billing_secret', sanitize_text_field( $data['billing_secret'] ) );
	update_option( 'zerocookiepc_plan', sanitize_text_field( $data['plan'] ) );
	delete_transient( 'zerocookiepc_remote_state' );

	return true;
}

function zerocookiepc_checkout_complete( $session_id = '' ) {
	$api_base       = zerocookiepc_get_api_base_url();
	$domain         = zerocookiepc_get_license_domain();
	$billing_secret = get_option( 'zerocookiepc_billing_secret', '' );

	if ( empty( $api_base ) || empty( $billing_secret ) ) return false;

	$timestamp = gmdate( 'c' );

	$payload = $domain . '|' . $timestamp;
	if ( ! empty( $session_id ) ) {
		$payload = $domain . '|' . $session_id . '|' . $timestamp;
	}

	$signature = hash_hmac( 'sha256', $payload, $billing_secret );

	$body = array(
		'domain'    => $domain,
		'timestamp' => $timestamp,
		'signature' => $signature,
	);

	if ( ! empty( $session_id ) ) {
		$body['session_id'] = $session_id;
	}

	$response = wp_remote_post(
		rtrim( $api_base, '/' ) . '/checkout-complete',
		array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body ),
			'timeout' => 20,
		)
	);

	if ( is_wp_error( $response ) ) return false;

	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( 200 !== (int) $code || ! is_array( $data ) ) return false;

	set_transient( 'zerocookiepc_remote_state', $data, 300 );
	return ! empty( $data['ok'] );
}

function zerocookiepc_run_scan( $reason = 'manual' ) {
	$scan_api = zerocookiepc_get_scan_api_base_url();
	$domain   = zerocookiepc_get_license_domain();

	if ( empty( $scan_api ) || empty( $domain ) ) {
		return new WP_Error(
			'missing_scan_api',
			__( 'Scan API URL or website domain is missing.', 'zerocookie-privacy-compliance' )
		);
	}

	$body = array(
		'domain' => $domain,
		'source' => 'plugin',
		'reason' => sanitize_key( $reason ),
	);

	$key = get_option( 'zerocookiepc_key', '' );

	if ( ! empty( $key ) ) {
		$body['siteKey'] = sanitize_text_field( (string) $key );
	}

	$response = wp_remote_post(
		rtrim( $scan_api, '/' ) . '/scan',
		array(
			'headers' => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if (
		! in_array( $code, array( 200, 201, 202 ), true ) ||
		! is_array( $data )
	) {
		return new WP_Error(
			'bad_scan_response',
			__( 'Unexpected response while starting the ZeroCookie scan.', 'zerocookie-privacy-compliance' )
		);
	}

	$scan_id = isset( $data['scanId'] )
		? sanitize_text_field( (string) $data['scanId'] )
		: '';

	if ( empty( $scan_id ) ) {
		return new WP_Error(
			'missing_scan_id',
			__( 'ZeroCookie did not return a scan ID.', 'zerocookie-privacy-compliance' )
		);
	}

	update_option( 'zerocookiepc_active_scan_id', $scan_id );
	update_option( 'zerocookiepc_active_scan_started_at', time() );
	update_option( 'zerocookiepc_scan_status_local', 'processing' );

	return array(
		'ok'     => true,
		'scanId' => $scan_id,
		'status' => isset( $data['status'] )
			? sanitize_key( (string) $data['status'] )
			: 'queued',
	);
}

function zerocookiepc_get_scan_result( $scan_id ) {
	$scan_id = sanitize_text_field( (string) $scan_id );

	if ( empty( $scan_id ) ) {
		return new WP_Error(
			'missing_scan_id',
			__( 'The ZeroCookie scan ID is missing.', 'zerocookie-privacy-compliance' )
		);
	}

	$response = wp_remote_get(
		rtrim( zerocookiepc_get_scan_api_base_url(), '/' ) .
		'/scan/' .
		rawurlencode( $scan_id ),
		array(
			'headers' => array(
				'Accept' => 'application/json',
			),
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( 200 !== $code || ! is_array( $data ) ) {
		return new WP_Error(
			'bad_scan_result',
			__( 'Unexpected response while retrieving the ZeroCookie scan.', 'zerocookie-privacy-compliance' )
		);
	}

	return $data;
}

function zerocookiepc_store_scan_report( $data ) {
	if ( ! is_array( $data ) ) {
		return array();
	}

	/*
	 * Orchestrator responses contain the scanner/intelligence payload under
	 * result. Older responses may expose report directly. Normalize both.
	 */
	$payload = isset( $data['result'] ) && is_array( $data['result'] )
		? $data['result']
		: $data;

	$report = isset( $payload['report'] ) && is_array( $payload['report'] )
		? $payload['report']
		: $payload;

	$summary = isset( $report['summary'] ) && is_array( $report['summary'] )
		? $report['summary']
		: array();

	/*
	 * Preserve orchestrator progress if the final result has useful counts
	 * that are not already represented in the report summary.
	 */
	if ( isset( $data['progress'] ) && is_array( $data['progress'] ) ) {
		$progress_map = array(
			'technologiesDetected' => 'technologiesDetected',
			'cookiesObserved'      => 'cookiesObserved',
			'scriptsObserved'      => 'scriptsObserved',
			'pagesObserved'        => 'pagesObserved',
			'requestsObserved'     => 'requestsObserved',
		);

		foreach ( $progress_map as $source_key => $summary_key ) {
			if (
				! isset( $summary[ $summary_key ] ) &&
				isset( $data['progress'][ $source_key ] )
			) {
				$summary[ $summary_key ] = (int) $data['progress'][ $source_key ];
			}
		}

		$report['summary'] = $summary;
	}

	/*
	 * Transport/job status must never be treated as the privacy result.
	 * Prefer the actual Intelligence/Shield classification.
	 */
	$raw_status = '';

	if ( ! empty( $report['shieldStatus'] ) ) {
		$raw_status = strtolower( (string) $report['shieldStatus'] );
	} elseif ( ! empty( $report['shield_status'] ) ) {
		$raw_status = strtolower( (string) $report['shield_status'] );
	} elseif (
		isset( $data['assessment']['shieldStatus'] ) &&
		'' !== $data['assessment']['shieldStatus']
	) {
		$raw_status = strtolower(
			(string) $data['assessment']['shieldStatus']
		);
	}

	if ( in_array( $raw_status, array( 'clean', 'pass', 'passing' ), true ) ) {
		$plugin_status = 'pass';
	} elseif ( in_array( $raw_status, array( 'not_clean', 'fail', 'failing' ), true ) ) {
		$plugin_status = 'fail';
	} elseif ( 'review' === $raw_status ) {
		$plugin_status = 'review';
	} else {
		$privacy_issues = isset( $summary['privacyIssues'] )
			? (int) $summary['privacyIssues']
			: 0;

		$requires_review = isset( $summary['requiresReview'] )
			? (int) $summary['requiresReview']
			: 0;

		if ( $privacy_issues > 0 ) {
			$plugin_status = 'fail';
		} elseif ( $requires_review > 0 ) {
			$plugin_status = 'review';
		} else {
			$plugin_status = 'pass';
		}
	}

	update_option( 'zerocookiepc_scan_status_local', $plugin_status );
	update_option( 'zerocookiepc_scan_last_run_local', time() );
	update_option( 'zerocookiepc_scan_report_local', $report );

	if (
		isset( $report['websiteQualification'] ) &&
		is_array( $report['websiteQualification'] )
	) {
		update_option(
			'zerocookiepc_website_qualification',
			$report['websiteQualification']
		);
	} elseif (
		isset( $data['assessment']['websiteQualification'] ) &&
		is_array( $data['assessment']['websiteQualification'] )
	) {
		update_option(
			'zerocookiepc_website_qualification',
			$data['assessment']['websiteQualification']
		);
	}

	delete_option( 'zerocookiepc_active_scan_id' );
	delete_option( 'zerocookiepc_active_scan_started_at' );

	return $report;
}

function zerocookiepc_restore_plugin_state() {
	$api_base = zerocookiepc_get_api_base_url();
	$domain   = zerocookiepc_get_license_domain();

	if ( empty( $api_base ) || empty( $domain ) ) {
		return false;
	}

	$response = wp_remote_post(
		rtrim( $api_base, '/' ) . '/plugin-state',
		array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'domain' => $domain,
				)
			),
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $response ) ) {
		zerocookiepc_log( 'Plugin state restore failed.', array( 'error' => $response->get_error_message() ) );
		return false;
	}

	$code = wp_remote_retrieve_response_code( $response );
	$raw  = wp_remote_retrieve_body( $response );
	$data = json_decode( $raw, true );

	if ( 200 !== (int) $code || ! is_array( $data ) || empty( $data['ok'] ) ) {
		zerocookiepc_log( 'Plugin state restore bad response.', array( 'code' => $code, 'body' => $raw ) );
		return false;
	}

	if ( ! empty( $data['billing_secret'] ) ) {
		update_option( 'zerocookiepc_billing_secret', sanitize_text_field( $data['billing_secret'] ) );
	}

	if ( ! empty( $data['key'] ) ) {
		update_option( 'zerocookiepc_key', sanitize_text_field( $data['key'] ) );
	}

	if ( ! empty( $data['plan'] ) ) {
		update_option( 'zerocookiepc_plan', sanitize_text_field( $data['plan'] ) );
	}

	set_transient(
		'zerocookiepc_remote_state',
		array(
			'billing_status'       => isset( $data['billing_status'] ) ? $data['billing_status'] : 'unknown',
			'billing_management'   => $data['billing_management'] ?? '',
			'plan'                 => isset( $data['plan'] ) ? $data['plan'] : get_option( 'zerocookiepc_plan', 'basic' ),
			'trial_end'            => isset( $data['trial_end'] ) ? $data['trial_end'] : '',
			'trial_days_remaining' => isset( $data['trial_days_remaining'] ) ? (int) $data['trial_days_remaining'] : 0,
			'key'                  => isset( $data['key'] ) ? $data['key'] : get_option( 'zerocookiepc_key', '' ),
			'lastScanId'           => isset( $data['lastScanId'] ) ? $data['lastScanId'] : null,
			'lastScanAt'           => isset( $data['lastScanAt'] ) ? $data['lastScanAt'] : null,
			'scanStatus'           => isset( $data['scanStatus'] ) ? $data['scanStatus'] : 'unknown',
			'scanTrackers'         => isset( $data['scanTrackers'] ) ? (int) $data['scanTrackers'] : 0,
			'scanCookies'          => isset( $data['scanCookies'] ) ? (int) $data['scanCookies'] : 0,
			'scanIssues'           => isset( $data['scanIssues'] ) && is_array( $data['scanIssues'] ) ? $data['scanIssues'] : array(),
		),
		300
	);

	return true;
}
function zerocookiepc_log( $message, $context = array() ) {
	if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
		return;
	}

	if ( ! is_string( $message ) ) {
		$message = wp_json_encode( $message );
	}

	if ( ! empty( $context ) ) {
		$message .= ' ' . wp_json_encode( $context );
	}

	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	error_log( '[ZeroCookie.NET] ' . $message );
}