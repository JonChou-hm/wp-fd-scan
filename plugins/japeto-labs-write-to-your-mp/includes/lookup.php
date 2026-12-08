<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wtym_lookup_mp_data( $raw_postcode ) {
	$raw = strtoupper( preg_replace( '/\s+/', '', (string) $raw_postcode ) );
	if ( ! preg_match( '/^[A-Z]{1,2}\d[A-Z\d]?\d[A-Z]{2}$/', $raw ) ) {
		return array( 'error' => 'invalid_postcode' );
	}

	$cache_key = 'wtym_' . md5( $raw );
	$cached    = get_transient( $cache_key );
	if ( false !== $cached ) {
		return $cached;
	}

	$pc = wtym_get_json( 'https://api.postcodes.io/postcodes/' . rawurlencode( $raw ) );
	if ( is_wp_error( $pc ) || empty( $pc['result'] ) ) {
		return array( 'error' => 'invalid_postcode' );
	}

	$result = $pc['result'];
	// 2024 boundary field first, legacy field as fallback.
	$constituency = $result['parliamentary_constituency_2024']
		?? $result['parliamentary_constituency']
		?? '';
	if ( ! $constituency ) {
		return array( 'error' => 'no_constituency' );
	}

	$search = wtym_get_json(
		'https://members-api.parliament.uk/api/Location/Constituency/Search?searchText='
		. rawurlencode( $constituency ) . '&skip=0&take=1'
	);
	if ( is_wp_error( $search ) || empty( $search['items'][0]['value'] ) ) {
		return array( 'error' => 'lookup_failed', 'constituency' => $constituency );
	}

	$value          = $search['items'][0]['value'];
	$constituency    = $value['name'] ?? $constituency;
	$member          = $value['currentRepresentation']['member']['value'] ?? null;

	if ( empty( $member ) || empty( $member['id'] ) ) {
		$payload = array( 'error' => 'vacant_seat', 'constituency' => $constituency );
		set_transient( $cache_key, $payload, DAY_IN_SECONDS );
		return $payload;
	}

	$mp_id   = (int) $member['id'];
	$mp_name = $member['nameDisplayAs'] ?? '';
	$party   = $member['latestParty']['name'] ?? '';

	$contact = wtym_get_json( 'https://members-api.parliament.uk/api/Members/' . $mp_id . '/Contact' );
	$email   = '';
	if ( ! is_wp_error( $contact ) && ! empty( $contact['value'] ) ) {
		foreach ( $contact['value'] as $c ) {
			if ( empty( $c['email'] ) ) {
				continue;
			}
			// Upstream records sometimes carry stray surrounding whitespace.
			$candidate = trim( $c['email'] );
			if ( '' === $candidate ) {
				continue;
			}
			$email = $candidate;
			if ( false !== stripos( $candidate, 'parliament.uk' ) ) {
				break;
			}
		}
	}

	$payload = array(
		'mp_name'      => $mp_name,
		'constituency' => $constituency,
		'party'        => $party,
		'email'        => $email,
	);
	if ( ! $email ) {
		$payload['error'] = 'no_email';
	}

	set_transient( $cache_key, $payload, DAY_IN_SECONDS );
	return $payload;
}

function wtym_get_json( $url ) {
	$response = wp_remote_get( $url, array(
		'timeout' => 8,
		'headers' => array(
			'Accept'     => 'application/json',
			'User-Agent' => 'Write-to-Your-MP/' . WTYM_VERSION . ' (' . home_url() . ')',
		),
	) );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code = wp_remote_retrieve_response_code( $response );
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'http_error', 'Upstream returned ' . $code );
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( null === $data ) {
		return new WP_Error( 'json_error', 'Could not decode response' );
	}
	return $data;
}
