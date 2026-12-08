<?php
/**
 * Widget Token Refresh Endpoint
 *
 * Provides public AJAX endpoint for widget token refresh.
 * Security: Validates Origin header against site domain + rate limiting.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-neuroon-widget-request-guard.php';

class Neuroon_Widget_Token_Endpoint {

	/**
	 * Rate limit: max requests per window
	 * 30 requests per minute = 1 every 2 seconds average
	 */
	const RATE_LIMIT_MAX_REQUESTS = 30;

	const RATE_LIMIT_IP_MAX_REQUESTS = 300;

	/**
	 * Rate limit: window in seconds
	 */
	const RATE_LIMIT_WINDOW = 60;

	/**
	 * Initialize endpoint
	 */
	public static function init() {
		// Public endpoint (no login required)
		add_action( 'wp_ajax_nopriv_neuroon_refresh_token', array( __CLASS__, 'handle_refresh' ) );
		add_action( 'wp_ajax_neuroon_refresh_token', array( __CLASS__, 'handle_refresh' ) );
	}

	/**
	 * Handle token refresh request
	 */
	public static function handle_refresh() {
		// Handle preflight OPTIONS request first (before any validation)
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) {
			$origin = self::get_request_origin();
			if ( $origin && self::is_origin_allowed( $origin ) ) {
				self::set_cors_headers( $origin );
				status_header( 200 );
			} else {
				status_header( 403 );
			}
			exit;
		}

		// Validate request origin
		// Browsers don't send Origin header for same-origin GET requests
		// So we fall back to Referer header for same-origin validation
		$origin = self::get_request_origin();

		if ( empty( $origin ) ) {
			// No Origin header - check if same-origin via Referer
			$referer = self::get_request_referer();
			if ( ! empty( $referer ) && self::is_same_origin( $referer ) ) {
				// Same-origin request without Origin header is OK
				$origin = get_site_url();
			} else {
				// Cross-origin request without Origin header - reject
				status_header( 403 );
				wp_send_json_error( array( 'message' => __( 'Origin validation failed', 'neuroon-search' ) ), 403 );
			}
		} elseif ( ! self::is_origin_allowed( $origin ) ) {
			status_header( 403 );
			wp_send_json_error( array( 'message' => __( 'Origin not allowed', 'neuroon-search' ) ), 403 );
		}

		// Set CORS headers with validated origin
		self::set_cors_headers( $origin );

		// Check rate limit for all users (including admins)
		$rate_limit_check = self::check_rate_limit();
		if ( is_wp_error( $rate_limit_check ) ) {
			status_header( 429 );
			header( 'Retry-After: ' . self::RATE_LIMIT_WINDOW );
			wp_send_json_error(
				array(
					'message'     => $rate_limit_check->get_error_message(),
					'retry_after' => self::RATE_LIMIT_WINDOW,
				),
				429
			);
		}

		// Check widget is configured
		if ( ! class_exists( 'Neuroon_Widget_Token' ) || ! Neuroon_Widget_Token::is_valid_config() ) {
			status_header( 400 );
			wp_send_json_error( array( 'message' => __( 'Widget not configured', 'neuroon-search' ) ), 400 );
		}

		// Generate fresh token
		Neuroon_Widget_Token::clear_cache();
		$token = Neuroon_Widget_Token::generate();

		if ( is_wp_error( $token ) ) {
			status_header( 500 );
			wp_send_json_error( array( 'message' => $token->get_error_message() ), 500 );
		}

		// Prevent caching of token responses by proxies
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Pragma: no-cache' );

		wp_send_json( array( 'token' => $token ) );
	}

	private static function check_rate_limit() {
		return Neuroon_Widget_Request_Guard::check_rate_limit(
			'neuroon_token_rl_',
			self::RATE_LIMIT_MAX_REQUESTS,
			self::RATE_LIMIT_IP_MAX_REQUESTS,
			self::RATE_LIMIT_WINDOW
		);
	}

	private static function get_client_ip() {
		return Neuroon_Widget_Request_Guard::get_client_ip();
	}

	/**
	 * Set CORS headers for widget requests
	 *
	 * @param string $origin Validated origin URL
	 */
	private static function set_cors_headers( $origin ) {
		header( 'Access-Control-Allow-Origin: ' . $origin );
		header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Content-Type' );
		header( 'Access-Control-Max-Age: 86400' ); // 24 hours cache for preflight
		header( 'Vary: Origin' ); // Important for caching with multiple origins
	}

	/**
	 * Get request Origin header
	 *
	 * @return string Origin URL or empty string
	 */
	private static function get_request_origin() {
		if ( isset( $_SERVER['HTTP_ORIGIN'] ) ) {
			return esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) );
		}
		return '';
	}

	/**
	 * Get request Referer header
	 *
	 * @return string Referer URL or empty string
	 */
	private static function get_request_referer() {
		if ( isset( $_SERVER['HTTP_REFERER'] ) ) {
			return esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		}
		return '';
	}

	private static function is_same_origin( $url ) {
		return Neuroon_Widget_Request_Guard::is_same_origin( $url );
	}

	private static function is_origin_allowed( $origin ) {
		return Neuroon_Widget_Request_Guard::is_origin_allowed( $origin );
	}

	private static function is_subdomain( $host, $parent ) {
		return Neuroon_Widget_Request_Guard::is_subdomain( $host, $parent );
	}
}
