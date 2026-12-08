<?php
/**
 * Turn progress helpers and feature flag.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Helpers + feature flag for turn progress.
 */
class Kinedio_Turn_Progress {

	const TRANSIENT_PREFIX = 'kinedio_tp_';

	const TRANSIENT_TTL = 60;

	/**
	 * Minimum seconds a tool / tool_done label stays visible before thinking can replace it.
	 *
	 * @return int
	 */
	public static function tool_pin_seconds() {
		return max( 1, min( 5, (int) apply_filters( 'kinedio_turn_progress_tool_pin_seconds', 2 ) ) );
	}

	/**
	 * Whether shopper-visible turn progress is enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) apply_filters(
			'kinedio_enable_turn_progress',
			(bool) get_option( 'kinedio_show_turn_progress', true )
		);
	}

	/**
	 * Validate client-supplied turn token (UUID-like).
	 *
	 * @param mixed $token Raw token.
	 * @return string Empty when invalid.
	 */
	public static function sanitize_client_token( $token ) {
		$token = is_string( $token ) ? trim( $token ) : '';
		if ( '' === $token || strlen( $token ) > 64 ) {
			return '';
		}
		if ( ! preg_match( '/^[a-zA-Z0-9\-_]+$/', $token ) ) {
			return '';
		}
		return $token;
	}

	/**
	 * Transient key for a client token.
	 *
	 * @param string $token Sanitized token.
	 * @return string
	 */
	public static function transient_key( $token ) {
		return self::TRANSIENT_PREFIX . md5( $token );
	}

	/**
	 * Read current progress snapshot for polling.
	 *
	 * @param string $token Sanitized client token.
	 * @return array<string,mixed>|null
	 */
	public static function read_state( $token ) {
		$token = self::sanitize_client_token( $token );
		if ( '' === $token ) {
			return null;
		}
		$state = get_transient( self::transient_key( $token ) );
		if ( ! is_array( $state ) ) {
			return null;
		}

		return self::resolve_client_state( $state );
	}

	/**
	 * Resolve pinned tool labels vs deferred thinking for polling clients.
	 *
	 * @param array<string,mixed> $state Raw transient payload.
	 * @return array<string,mixed>
	 */
	public static function resolve_client_state( array $state ) {
		$now = time();

		if ( ! empty( $state['pinned_until'] ) && (int) $state['pinned_until'] > $now ) {
			return self::strip_internal_state_keys( $state );
		}

		if ( ! empty( $state['pending'] ) && is_array( $state['pending'] ) ) {
			return self::strip_internal_state_keys( $state['pending'] );
		}

		return self::strip_internal_state_keys( $state );
	}

	/**
	 * Remove server-only keys from a progress snapshot.
	 *
	 * @param array<string,mixed> $state Raw or resolved state.
	 * @return array<string,mixed>
	 */
	public static function strip_internal_state_keys( array $state ) {
		unset( $state['pinned_until'], $state['pending'] );
		return $state;
	}

	/**
	 * Whether a stored state is still pinned for shopper display.
	 *
	 * @param array<string,mixed>|null $state Raw transient payload.
	 * @return bool
	 */
	public static function is_state_pinned( $state ) {
		if ( ! is_array( $state ) || empty( $state['pinned_until'] ) ) {
			return false;
		}

		return (int) $state['pinned_until'] > time();
	}

	/**
	 * Tool steps that should stay visible briefly after completion.
	 *
	 * @param string $type Event type.
	 * @return bool
	 */
	public static function should_pin_event_type( $type ) {
		return in_array( sanitize_key( (string) $type ), array( 'tool', 'tool_done' ), true );
	}

	/**
	 * Delete progress transient.
	 *
	 * @param string $token Sanitized client token.
	 * @return void
	 */
	public static function delete_state( $token ) {
		$token = self::sanitize_client_token( $token );
		if ( '' === $token ) {
			return;
		}
		delete_transient( self::transient_key( $token ) );
	}

	/**
	 * Safe numeric metadata from a tool result (never expose raw payloads).
	 * For search_catalog uses total_found (all matches), not returned (page size).
	 *
	 * @param string               $step   Tool name.
	 * @param array|\WP_Error|null $result Tool output.
	 * @return int|null
	 */
	public static function safe_tool_count( $step, $result ) {
		if ( is_wp_error( $result ) || ! is_array( $result ) ) {
			return null;
		}

		switch ( (string) $step ) {
			case 'search_catalog':
				if ( isset( $result['total_found'] ) ) {
					return max( 0, (int) $result['total_found'] );
				}
				if ( isset( $result['returned'] ) ) {
					return max( 0, (int) $result['returned'] );
				}
				break;
			case 'get_product_recommendations':
				if ( isset( $result['products'] ) && is_array( $result['products'] ) ) {
					return count( $result['products'] );
				}
				break;
			case 'get_product_details':
				if ( isset( $result['products'] ) && is_array( $result['products'] ) ) {
					return count( $result['products'] );
				}
				if ( ! empty( $result['id'] ) ) {
					return 1;
				}
				break;
			case 'get_cart':
				if ( isset( $result['item_count'] ) ) {
					return max( 0, (int) $result['item_count'] );
				}
				break;
		}

		return null;
	}

	/**
	 * Build whitelisted tool_done payload.
	 *
	 * @param string               $step Tool name.
	 * @param int                  $i    Iteration index (1-based).
	 * @param array|\WP_Error|null $result Tool output.
	 * @return array<string,mixed>
	 */
	public static function tool_done_data( $step, $i, $result ) {
		$data = array(
			'step' => sanitize_key( (string) $step ),
			'i'    => max( 1, (int) $i ),
		);

		if ( (bool) get_option( 'kinedio_mention_result_counts', true ) ) {
			$count = self::safe_tool_count( $step, $result );
			if ( null !== $count ) {
				$data['count'] = $count;
			}
		}

		return $data;
	}

	/**
	 * Sanitize emit payload before persistence.
	 *
	 * @param string              $type Event type.
	 * @param array<string,mixed> $data Raw data.
	 * @return array<string,mixed>
	 */
	public static function sanitize_event( $type, array $data ) {
		$type = sanitize_key( (string) $type );
		$out  = array(
			'type' => $type,
			'ts'   => isset( $data['ts'] ) ? absint( $data['ts'] ) : time(),
		);

		if ( isset( $data['i'] ) ) {
			$out['i'] = max( 0, (int) $data['i'] );
		}
		if ( ! empty( $data['step'] ) ) {
			$out['step'] = sanitize_key( (string) $data['step'] );
		}
		if ( isset( $data['count'] ) && (bool) get_option( 'kinedio_mention_result_counts', true ) ) {
			$out['count'] = max( 0, (int) $data['count'] );
		}

		return $out;
	}
}
