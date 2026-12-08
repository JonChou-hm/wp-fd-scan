<?php

defined( 'ABSPATH' ) || exit;

final class PromoTix_Embed_API {
	private const API_BASE = 'https://api.promotix.com/api/v1/';
	private const GATEWAY_BASE = 'https://cmsauth.promotix.com/';

	public function gateway_events( string $token ): array|WP_Error {
		$response = wp_safe_remote_get( self::GATEWAY_BASE . 'events', array( 'headers' => array( 'Accept' => 'application/json', 'Authorization' => 'Bearer ' . $token ), 'timeout' => 20, 'redirection' => 0 ) );
		if ( is_wp_error( $response ) ) return new WP_Error( 'promotix_unavailable', __( 'PromoTix is temporarily unavailable. Your site remains online.', 'promotix-event-tickets' ) );
		$status = wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 || ! is_array( $json ) ) return new WP_Error( 'promotix_rejected', __( 'PromoTix could not refresh this connection.', 'promotix-event-tickets' ) );
		return $this->normalize_events( $json, $token );
	}

	public function revoke_gateway( string $token ): void {
		wp_safe_remote_post( self::GATEWAY_BASE . 'revoke', array( 'headers' => array( 'Accept' => 'application/json', 'Authorization' => 'Bearer ' . $token ), 'timeout' => 10, 'redirection' => 0 ) );
	}

	public function events( string $token, string $user_id ): array|WP_Error {
		$response = $this->request( 'GET', 'get_event_list', $token, null, array( 'user_id' => $user_id, 'page_no' => 1, 'limit' => 100 ) );
		if ( is_wp_error( $response ) ) return $response;
		return $this->normalize_events( $response, $token, $user_id );
	}

	private function normalize_events( array $response, string $token, string $user_id = '' ): array {
		$data = is_array( $response['data'] ?? null ) ? $response['data'] : $response;
		$rows = isset( $data[0] ) && is_array( $data[0] ) ? $data : array();
		foreach ( array( $data['events'] ?? null, $data['event_list'] ?? null, $data['data'] ?? null, $response['events'] ?? null ) as $candidate ) {
			if ( is_array( $candidate ) ) { $rows = $candidate; if ( $candidate ) break; }
		}
		$out = array();
		$detail_budget = 30;
		foreach ( array_slice( $rows, 0, 100 ) as $row ) {
			if ( ! is_array( $row ) ) continue;
			$detail = array();
			$raw_id = (string) ( $row['event_id'] ?? $row['id'] ?? '' );
			$needs_slug = empty( $row['event_unique_id'] ) && empty( $row['slug_url'] ) && empty( $row['event_slug'] );
			$needs_date = empty( $row['event_date'] ) && empty( $row['start_date'] ) && empty( $row['event_start_date'] ) && empty( $row['event_start_date_time'] );
			if ( $user_id && $raw_id && $detail_budget > 0 && ( $needs_slug || $needs_date ) ) {
				--$detail_budget;
				$detail_response = $this->request( 'GET', 'get_event_by_id', $token, null, array( 'user_id' => $user_id, 'event_id' => $raw_id ) );
				if ( ! is_wp_error( $detail_response ) ) $detail = is_array( $detail_response['data'] ?? null ) ? $detail_response['data'] : $detail_response;
			}
			$event_detail = is_array( $detail['event_detail'] ?? null ) ? $detail['event_detail'] : array();
			$merged = array_merge( $row, $detail, $event_detail );
			$id = $merged['event_unique_id'] ?? $merged['slug_url'] ?? $merged['event_slug'] ?? null;
			if ( ! $id && isset( $merged['event_id'] ) && ! ctype_digit( (string) $merged['event_id'] ) ) $id = $merged['event_id'];
			$id = sanitize_text_field( (string) $id );
			if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]{1,199}$/', $id ) ) continue;
			$status = sanitize_text_field( (string) ( $merged['event_status_text'] ?? $merged['event_status'] ?? '' ) );
			if ( is_numeric( $status ) ) $status = '';
			$date_raw = (string) ( $merged['start_date_time'] ?? $merged['event_start_date_time'] ?? $merged['event_date'] ?? $merged['start_date'] ?? $merged['event_start_date'] ?? $merged['min_start_date'] ?? '' );
			// "Dec 30-31, 2026" is a range; strtotime misreads it. Sort by start_date or the first parsed day.
			$range_days = self::expand_date_range( $date_raw );
			if ( count( $range_days ) > 1 ) {
				$stamp_source = (string) ( $merged['start_date'] ?? '' );
				if ( '' === $stamp_source ) $stamp_source = $range_days[0];
			} else {
				$stamp_source = $date_raw;
			}
			$timestamp = $stamp_source ? strtotime( $stamp_source ) : false;
			$image = esc_url_raw( (string) ( $merged['event_image'] ?? $merged['image'] ?? $merged['cover_image'] ?? $merged['event_image_url'] ?? '' ), array( 'https' ) );
			$out[] = array(
				'id' => $id,
				'title' => sanitize_text_field( (string) ( $merged['event_title'] ?? $merged['event_name'] ?? $merged['title'] ?? $id ) ),
				'status' => $status,
				'published' => in_array( strtolower( trim( $status ) ), array( 'live', 'completed' ), true ),
				'recurring' => 1 === (int) ( $merged['is_recurring_event'] ?? 2 ),
				'occurrences' => self::occurrences( $merged ),
				'date' => sanitize_text_field( $date_raw ),
				'timestamp' => false === $timestamp ? 0 : $timestamp,
				'venue' => sanitize_text_field( (string) ( $merged['venue_name'] ?? $merged['address'] ?? $merged['event_address'] ?? '' ) ),
				'image' => $image,
			);
		}
		usort( $out, static fn( $a, $b ) => ( $a['timestamp'] ?: PHP_INT_MAX ) <=> ( $b['timestamp'] ?: PHP_INT_MAX ) );
		return $out;
	}

	/**
	 * Every calendar day in a PromoTix display range such as "Dec 30-31, 2026",
	 * "Dec 30 - Jan 2, 2027" or "Dec 30, 2026 - Jan 2, 2027". Anything else returns an empty array.
	 *
	 * @return array<int, string> YYYY-MM-DD days.
	 */
	public static function expand_date_range( string $text, int $max_days = 62 ): array {
		$raw = trim( (string) preg_replace( '/\s+/', ' ', str_replace( array( '.', "\u{2013}", "\u{2014}" ), array( '', '-', '-' ), $text ) ) );
		$months = array( 'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12 );
		$month = static fn( string $token ): int => $months[ strtolower( substr( $token, 0, 3 ) ) ] ?? 0;
		if ( preg_match( '/^([A-Za-z]{3,9}) (\d{1,2}) ?- ?(\d{1,2}),? (\d{4})$/', $raw, $m ) ) {
			$start = array( (int) $m[4], $month( $m[1] ), (int) $m[2] );
			$end = array( (int) $m[4], $month( $m[1] ), (int) $m[3] );
		} elseif ( preg_match( '/^([A-Za-z]{3,9}) (\d{1,2}) ?- ?([A-Za-z]{3,9}) (\d{1,2}),? (\d{4})$/', $raw, $m ) ) {
			$start_month = $month( $m[1] );
			$end_month = $month( $m[3] );
			$end_year = (int) $m[5];
			$start = array( $start_month > $end_month ? $end_year - 1 : $end_year, $start_month, (int) $m[2] );
			$end = array( $end_year, $end_month, (int) $m[4] );
		} elseif ( preg_match( '/^([A-Za-z]{3,9}) (\d{1,2}),? (\d{4}) ?- ?([A-Za-z]{3,9}) (\d{1,2}),? (\d{4})$/', $raw, $m ) ) {
			$start = array( (int) $m[3], $month( $m[1] ), (int) $m[2] );
			$end = array( (int) $m[6], $month( $m[4] ), (int) $m[5] );
		} else {
			return array();
		}
		if ( ! $start[1] || ! $end[1] || ! checkdate( $start[1], $start[2], $start[0] ) || ! checkdate( $end[1], $end[2], $end[0] ) ) return array();
		$first = gmmktime( 0, 0, 0, $start[1], $start[2], $start[0] );
		$last = gmmktime( 0, 0, 0, $end[1], $end[2], $end[0] );
		$days = (int) round( ( $last - $first ) / 86400 ) + 1;
		if ( $days < 2 || $days > $max_days ) return array();
		$out = array();
		for ( $i = 0; $i < $days; $i++ ) $out[] = gmdate( 'Y-m-d', $first + $i * 86400 );
		return $out;
	}

	private static function occurrences( array $event ): array {
		// Full schedule (recurring or several-date events) when the gateway supplies one.
		$schedule = is_array( $event['cms_occurrences'] ?? null ) ? $event['cms_occurrences'] : array();
		if ( $schedule ) {
			$rows = $schedule;
		} else {
			// A multi-day event arrives as display text ("Dec 30-31, 2026") plus its first day.
			$range = self::expand_date_range( (string) ( $event['event_date'] ?? '' ) );
			$first = (string) ( $event['start_date'] ?? '' );
			if ( count( $range ) > 1 && ( '' === $first || 0 === strpos( $first, $range[0] ) ) ) {
				$rows = array_map( static fn( string $day ): array => array( 'start' => $day ), $range );
			} else {
				$rows = array( array( 'start' => $first ?: (string) ( $event['event_date'] ?? '' ) ) );
			}
		}
		$out = array();
		foreach ( $rows as $row ) {
			// Keep the venue-local date; UTC conversion can move an occurrence to a different day.
			if ( ! preg_match( '~^(\d{4})[-/](\d{1,2})[-/](\d{1,2})~', (string) ( $row['start'] ?? '' ), $match ) ) continue;
			if ( ! checkdate( (int) $match[2], (int) $match[3], (int) $match[1] ) ) continue;
			$out[] = array( 'date' => sprintf( '%04d-%02d-%02d', $match[1], $match[2], $match[3] ), 'time' => sanitize_text_field( $row['time'] ?? '' ), 'timezone' => sanitize_text_field( $row['timezone'] ?? '' ), 'id' => sanitize_text_field( $row['id'] ?? '' ) );
		}
		return $out;
	}

	private function request( string $method, string $path, ?string $token = null, ?array $body = null, array $query = array() ): array|WP_Error {
		$url = add_query_arg( $query, self::API_BASE . ltrim( $path, '/' ) );
		$headers = array( 'Accept' => 'application/json', 'Content-Type' => 'application/json' );
		if ( $token ) $headers['Authorization'] = 'Bearer ' . $token;
		$args = array( 'method' => $method, 'headers' => $headers, 'timeout' => 15, 'redirection' => 0, 'data_format' => 'body' );
		if ( null !== $body ) $args['body'] = wp_json_encode( $body );
		$response = wp_safe_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) return new WP_Error( 'promotix_unavailable', __( 'PromoTix is temporarily unavailable. Your site remains online.', 'promotix-event-tickets' ) );
		$status = wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 || ! is_array( $json ) || false === ( $json['success'] ?? true ) ) {
			return new WP_Error( 'promotix_rejected', sanitize_text_field( (string) ( $json['error']['msg'] ?? __( 'PromoTix could not complete that request.', 'promotix-event-tickets' ) ) ) );
		}
		return $json;
	}
}
