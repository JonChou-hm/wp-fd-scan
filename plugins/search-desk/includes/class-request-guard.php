<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Request_Guard {

	const MAX_RAW_BYTES = 512;
	const CLIENT_LIMIT  = 60;
	const GLOBAL_LIMIT  = 600;
	const CACHE_GROUP   = 'search_desk_guard';
	const KEY_OPTION    = 'search_desk_guard_key';

	public static function validate( $raw ) {
		if ( null === $raw ) {
			$raw = '';
		}
		if ( ! is_string( $raw ) && ! is_int( $raw ) && ! is_float( $raw ) ) {
			return self::invalid( 'invalid_query', 400 );
		}
		$raw = (string) $raw;
		if ( strlen( $raw ) > self::MAX_RAW_BYTES ) {
			return self::invalid( 'request_too_large', 413 );
		}
		$query = trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( $raw ) ) );
		if ( Text::length( $query ) > Text::MAX_QUERY_CHARS ) {
			return self::invalid( 'query_too_long', 400 );
		}
		$words = preg_split( '/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY );
		if ( count( (array) $words ) > Text::MAX_TOKENS ) {
			return self::invalid( 'too_many_words', 400 );
		}
		return array(
			'valid'  => true,
			'reason' => '',
			'status' => 200,
			'query'  => $query,
		);
	}

	public static function is_rate_limited() {
		$visitor = self::client_key();
		if ( '' === $visitor ) {
			return false;
		}
		$client = max( 1, (int) apply_filters( 'search_desk_client_rate_limit', self::CLIENT_LIMIT ) );
		if ( ! wp_using_ext_object_cache() ) {
			return self::over_transient_limit( $visitor, $client );
		}
		$global = max( $client, (int) apply_filters( 'search_desk_global_rate_limit', self::GLOBAL_LIMIT ) );
		$bucket = (string) floor( time() / MINUTE_IN_SECONDS );
		$mine   = self::increment( 'c:' . $visitor . ':' . $bucket );
		$all    = self::increment( 'g:' . $bucket );
		return $mine > $client || ( $all > $global && $mine > max( 1, intdiv( $client, 2 ) ) );
	}

	private static function over_transient_limit( $visitor, $limit ) {
		$name  = self::transient_name( $visitor );
		$state = get_transient( $name );
		$now   = time();
		$count = is_array( $state ) && isset( $state['n'], $state['t'] ) && $now - (int) $state['t'] < MINUTE_IN_SECONDS ? (int) $state['n'] : 0;
		$start = $count > 0 ? (int) $state['t'] : $now;
		if ( $count >= $limit ) {
			return true;
		}
		set_transient(
			$name,
			array(
				'n' => $count + 1,
				't' => $start,
			),
			max( 1, MINUTE_IN_SECONDS - ( $now - $start ) )
		);
		return false;
	}

	public static function transient_name( $visitor = null ) {
		return 'search_desk_rl_' . substr( null === $visitor ? self::client_key() : (string) $visitor, 0, 24 );
	}

	public static function retry_after() {
		return max( 1, MINUTE_IN_SECONDS - ( time() % MINUTE_IN_SECONDS ) );
	}

	public static function client_identifier() {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( false === filter_var( $address, FILTER_VALIDATE_IP ) ) {
			$address = '';
		}
		return (string) apply_filters( 'search_desk_client_identifier', $address );
	}

	public static function client_key() {
		$id = self::client_identifier();
		if ( '' === $id ) {
			return '';
		}
		if ( 0 === stripos( $id, '::ffff:' ) && filter_var( substr( $id, 7 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$id = substr( $id, 7 );
		} elseif ( filter_var( $id, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $id );
			$id     = false === $packed ? $id : bin2hex( substr( $packed, 0, 8 ) ) . '::/64';
		}
		return substr( hash_hmac( 'sha256', $id, self::secret() ), 0, 32 );
	}

	private static function secret() {
		$key = get_option( self::KEY_OPTION, '' );
		if ( is_string( $key ) && strlen( $key ) >= 32 ) {
			return $key;
		}
		$key = wp_generate_password( 64, true, true );
		if ( ! add_option( self::KEY_OPTION, $key, '', false ) ) {
			$stored = get_option( self::KEY_OPTION, '' );
			$key    = is_string( $stored ) && strlen( $stored ) >= 32 ? $stored : $key;
		}
		return $key;
	}

	private static function increment( $key ) {
		if ( wp_cache_add( $key, 0, self::CACHE_GROUP, 2 * MINUTE_IN_SECONDS ) || false !== wp_cache_get( $key, self::CACHE_GROUP ) ) {
			$count = wp_cache_incr( $key, 1, self::CACHE_GROUP );
			return false === $count ? 1 : (int) $count;
		}
		return 1;
	}

	private static function invalid( $reason, $status ) {
		return array(
			'valid'  => false,
			'reason' => $reason,
			'status' => $status,
			'query'  => '',
		);
	}
}
