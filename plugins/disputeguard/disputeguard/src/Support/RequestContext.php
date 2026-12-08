<?php
/**
 * Reads client signals (IP, user agent, Accept-Language, device cookie) from the current request.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitised accessors for request signals.
 */
final class RequestContext {

	const DEVICE_COOKIE = 'dg_device_id';

	/**
	 * Client IP (WooCommerce's proxy-aware detection when available).
	 */
	public static function ip(): ?string {
		$ip = '';
		if ( class_exists( '\WC_Geolocation' ) ) {
			$ip = (string) \WC_Geolocation::get_ip_address();
		} elseif ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : null;
	}

	/**
	 * User agent.
	 */
	public static function user_agent(): ?string {
		$ua = function_exists( 'wc_get_user_agent' ) ? (string) wc_get_user_agent() : '';
		if ( '' === $ua && isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$ua = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
		}
		$ua = substr( trim( $ua ), 0, 512 );
		return '' === $ua ? null : $ua;
	}

	/**
	 * Accept-Language header.
	 */
	public static function accept_language(): ?string {
		if ( ! isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) {
			return null;
		}
		return self::sanitize_accept_language( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by the helper.
	}

	/**
	 * First-party device id from the dg_device_id cookie.
	 */
	public static function device_id(): ?string {
		if ( ! isset( $_COOKIE[ self::DEVICE_COOKIE ] ) ) {
			return null;
		}
		return self::sanitize_device_id( wp_unslash( $_COOKIE[ self::DEVICE_COOKIE ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by the helper.
	}

	/**
	 * Keep only characters valid in an Accept-Language header, capped at 128 chars.
	 *
	 * @param mixed $value Raw header.
	 */
	public static function sanitize_accept_language( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = (string) preg_replace( '/[^A-Za-z0-9,;=.\-\* ]/', '', $value );
		$value = trim( substr( $value, 0, 128 ) );
		return '' === $value ? null : $value;
	}

	/**
	 * Accept only UUID-shaped device ids.
	 *
	 * @param mixed $value Raw cookie.
	 */
	public static function sanitize_device_id( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = strtolower( trim( $value ) );
		return preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value ) ? $value : null;
	}
}
