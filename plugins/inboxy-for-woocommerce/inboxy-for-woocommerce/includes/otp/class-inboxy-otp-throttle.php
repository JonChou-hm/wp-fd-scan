<?php
/**
 * Inboxy OTP Local Throttle
 *
 * Transient-based local rate limiting for the public (nopriv) OTP AJAX
 * endpoints. First line of defense against WhatsApp/SMS bombing and OTP
 * brute force (WP-SEC-001). The per-IP rate limit at api.inboxy.chat is
 * the second line, but it sees the WP server's egress IP, so it cannot
 * distinguish attackers from legitimate store visitors — this local
 * throttle is the only place per-visitor limits can be enforced.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Per-phone and per-IP request counters, stored as WordPress transients, that
 * cap how often the OTP send/verify AJAX endpoints can be called before the
 * remote Inboxy API is ever contacted.
 */
class Inboxy_OTP_Throttle {

	/** Window size for every bucket, in seconds (10 minutes). */
	const WINDOW_SECONDS = 600;

	/** OTP send: max requests per phone per window. */
	const MAX_SEND_PER_PHONE = 3;

	/** OTP send: max requests per client IP per window. */
	const MAX_SEND_PER_IP = 10;

	/** OTP verify: max attempts per phone per window. */
	const MAX_VERIFY_PER_PHONE = 5;

	/** OTP verify: max attempts per client IP per window. */
	const MAX_VERIFY_PER_IP = 15;

	/**
	 * Check + consume one OTP-send slot for this phone and the client IP.
	 *
	 * @param string $phone Raw phone input.
	 * @return bool True if the request is allowed, false if throttled.
	 */
	public function allow_send( $phone ) {
		return $this->consume( 'send', $phone, self::MAX_SEND_PER_PHONE, self::MAX_SEND_PER_IP );
	}

	/**
	 * Check + consume one OTP-verify slot for this phone and the client IP.
	 *
	 * @param string $phone Raw phone input.
	 * @return bool True if the attempt is allowed, false if throttled.
	 */
	public function allow_verify( $phone ) {
		return $this->consume( 'verify', $phone, self::MAX_VERIFY_PER_PHONE, self::MAX_VERIFY_PER_IP );
	}

	/**
	 * Fail-closed counter check across the per-phone and per-IP buckets.
	 * Both buckets are read first and only incremented when the request
	 * is allowed, so a denied request never inflates either counter.
	 *
	 * @param string $action    'send' or 'verify'.
	 * @param string $phone     Raw phone input (normalized to digits here).
	 * @param int    $max_phone Per-phone cap for the window.
	 * @param int    $max_ip    Per-IP cap for the window.
	 * @return bool
	 */
	private function consume( $action, $phone, $max_phone, $max_ip ) {
		$digits    = preg_replace( '/\D/', '', (string) $phone );
		$phone_key = $this->key( $action, 'phone', $digits );
		$ip_key    = $this->key( $action, 'ip', $this->client_ip() );

		$phone_count = (int) get_transient( $phone_key );
		$ip_count    = (int) get_transient( $ip_key );

		if ( $phone_count >= $max_phone || $ip_count >= $max_ip ) {
			return false;
		}

		// set_transient() refreshes the expiry on every allowed request, so
		// a steady stream keeps the bucket alive longer than a fixed window.
		// Stricter-than-advertised is the right bias for an abuse control.
		set_transient( $phone_key, $phone_count + 1, self::WINDOW_SECONDS );
		set_transient( $ip_key, $ip_count + 1, self::WINDOW_SECONDS );

		return true;
	}

	/**
	 * Build a sanitized transient key. The variable part is md5-hashed so
	 * raw phone numbers / IPs never appear in the options table and the key
	 * always fits WP's transient-name length limit.
	 *
	 * @param string $action    'send' or 'verify'.
	 * @param string $dimension 'phone' or 'ip'.
	 * @param string $value     Raw bucket value.
	 * @return string
	 */
	private function key( $action, $dimension, $value ) {
		return 'iotp_' . $action . '_' . $dimension . '_' . md5( (string) $value );
	}

	/**
	 * Client IP for bucketing. REMOTE_ADDR only — X-Forwarded-For and
	 * similar headers are attacker-controlled and must not be trusted.
	 *
	 * @return string
	 */
	private function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';
		return '' !== $ip ? $ip : 'unknown';
	}
}
