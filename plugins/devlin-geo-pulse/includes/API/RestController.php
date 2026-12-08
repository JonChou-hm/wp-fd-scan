<?php
/**
 * Privacy-first live presence REST API controller.
 *
 * @package DevlinGeoPulse\API
 */

declare(strict_types=1);

namespace DevlinGeoPulse\API;

use DevlinGeoPulse\Presence\CountryResolver;
use DevlinGeoPulse\Presence\DeviceResolver;
use DevlinGeoPulse\Presence\PresenceService;
use DevlinGeoPulse\Support\Environment;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class RestController {

	private const API_NAMESPACE            = 'devlin-geo-pulse/v1';
	private const MAX_REQUEST_BYTES        = 1024;
	private const MAX_SIMULATED_VISITORS   = 25;
	private const SIMULATED_VISITOR_PREFIX = 'devlin_geo_pulse_sim_';
	private const RATE_LIMIT_TRANSIENT_KEY = 'devlin_geo_pulse_rate_';
	private const RATE_LIMIT_WINDOW        = 60;
	private const RATE_LIMIT_MAX_REQUESTS  = 12;

	private PresenceService $presence_service;

	private CountryResolver $country_resolver;

	private DeviceResolver $device_resolver;

	public function __construct( PresenceService $presence_service, CountryResolver $country_resolver, DeviceResolver $device_resolver ) {
		$this->presence_service = $presence_service;
		$this->country_resolver = $country_resolver;
		$this->device_resolver  = $device_resolver;

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST API routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::API_NAMESPACE,
			'/presence/heartbeat',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'track_presence' ),
					'permission_callback' => array( $this, 'check_presence_permissions' ),
					'args'                => array(
						'visitor_id' => array(
							'required'          => true,
							'validate_callback' => static function ( $value ): bool {
								return is_string( $value ) && '' !== trim( $value );
							},
							'sanitize_callback' => 'sanitize_text_field',
						),
						'page_type'  => array(
							'required'          => false,
							'default'           => 'storefront',
							'validate_callback' => static function ( $value ): bool {
								return is_string( $value );
							},
							'sanitize_callback' => 'sanitize_text_field',
						),
						'nonce'      => array(
							'required'          => false,
							'validate_callback' => static function ( $value ): bool {
								return is_string( $value );
							},
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/presence/summary',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_presence_summary' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/presence/simulation',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'manage_simulation' ),
					'permission_callback' => array( $this, 'check_simulation_permissions' ),
					'args'                => array(
						'action'        => array(
							'required'          => true,
							'validate_callback' => static function ( $value ): bool {
								return is_string( $value ) && in_array( $value, array( 'clear', 'pulse', 'start', 'stop' ), true );
							},
							'sanitize_callback' => 'sanitize_text_field',
						),
						'session_id'    => array(
							'required'          => true,
							'validate_callback' => static function ( $value ): bool {
								return is_string( $value ) && '' !== trim( $value );
							},
							'sanitize_callback' => 'sanitize_text_field',
						),
						'visitor_count' => array(
							'required'          => false,
							'default'           => 8,
							'validate_callback' => static function ( $value ): bool {
								return is_numeric( $value );
							},
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}

	/**
	 * Check whether a public heartbeat request is authorized.
	 *
	 * @return bool|\WP_Error
	 */
	public function check_presence_permissions( WP_REST_Request $request ) {
		if ( get_option( 'devlin_geo_pulse_enable', 'yes' ) !== 'yes' ) {
			return true;
		}

		if ( $this->is_valid_presence_nonce( $this->get_presence_nonce( $request ) ) ) {
			return true;
		}

		return new \WP_Error(
			'invalid_presence_nonce',
			__( 'The presence tracking request could not be verified.', 'devlin-geo-pulse' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Check if current user has WooCommerce management permissions.
	 */
	public function check_permissions(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Check if preview traffic controls should be available on this request.
	 */
	public function check_simulation_permissions(): bool {
		return $this->check_permissions() && Environment::is_simulation_enabled();
	}

	/**
	 * Track a visitor heartbeat.
	 */
	public function track_presence( WP_REST_Request $request ): WP_REST_Response {
		if ( get_option( 'devlin_geo_pulse_enable', 'yes' ) !== 'yes' ) {
			return new WP_REST_Response(
				array(
					'tracked' => false,
					'reason'  => 'tracking_disabled',
				),
				200
			);
		}

		if ( strlen( $request->get_body() ) > self::MAX_REQUEST_BYTES ) {
			return new WP_REST_Response(
				array(
					'code'    => 'payload_too_large',
					'message' => __( 'The presence heartbeat exceeded the 1KB limit.', 'devlin-geo-pulse' ),
				),
				413
			);
		}

		$nonce = $this->get_presence_nonce( $request );
		if ( ! $this->is_valid_presence_nonce( $nonce ) ) {
			return new WP_REST_Response(
				array(
					'code'    => 'invalid_presence_nonce',
					'message' => __( 'The presence tracking request could not be verified.', 'devlin-geo-pulse' ),
				),
				403
			);
		}

		$visitor_id = (string) $request->get_param( 'visitor_id' );

		if ( $this->is_presence_rate_limited( $visitor_id ) ) {
			return new WP_REST_Response(
				array(
					'code'    => 'presence_rate_limited',
					'message' => __( 'Too many presence heartbeats were received for this visitor.', 'devlin-geo-pulse' ),
				),
				429
			);
		}

		$page_type = (string) $request->get_param( 'page_type' );
		$summary   = $this->presence_service->record_presence(
			$visitor_id,
			$this->country_resolver->resolve_current_request(),
			$this->device_resolver->resolve_current_request(),
			$page_type
		);

		return new WP_REST_Response(
			array(
				'tracked'      => true,
				'country_code' => $this->country_resolver->resolve_current_request(),
				'summary'      => $summary,
			)
		);
	}

	/**
	 * Return the live presence dashboard summary.
	 */
	public function get_presence_summary( WP_REST_Request $request ): WP_REST_Response {
		if ( ! $this->is_valid_admin_rest_nonce( $this->get_admin_rest_nonce( $request ) ) ) {
			return $this->get_invalid_admin_rest_nonce_response();
		}

		return new WP_REST_Response( $this->presence_service->get_summary() );
	}

	/**
	 * Start, pulse, or stop preview traffic for the admin dashboard.
	 */
	public function manage_simulation( WP_REST_Request $request ): WP_REST_Response {
		if ( ! $this->check_simulation_permissions() ) {
			return new WP_REST_Response(
				array(
					'code'    => 'simulation_not_available',
					'message' => __( 'Preview traffic is available only to WooCommerce managers while this feature remains enabled.', 'devlin-geo-pulse' ),
				),
				403
			);
		}

		if ( ! $this->is_valid_admin_rest_nonce( $this->get_admin_rest_nonce( $request ) ) ) {
			return $this->get_invalid_admin_rest_nonce_response();
		}

		$action     = (string) $request->get_param( 'action' );
		$session_id = $this->sanitize_simulation_session_id( (string) $request->get_param( 'session_id' ) );

		if ( '' === $session_id ) {
			return new WP_REST_Response(
				array(
					'code'    => 'invalid_simulation_session',
					'message' => __( 'A valid simulation session identifier is required.', 'devlin-geo-pulse' ),
				),
				400
			);
		}

		if ( 'stop' === $action || 'clear' === $action ) {
			$summary = $this->presence_service->remove_visitors_by_prefix( $this->get_simulation_prefix( $session_id ) );

			return new WP_REST_Response(
				array(
					'active'             => false,
					'simulated_visitors' => 0,
					'summary'            => $summary,
				),
			);
		}

		$visitor_count = $this->get_simulation_visitor_count( $request );
		$summary       = $this->record_simulated_presence( $session_id, $visitor_count );

		return new WP_REST_Response(
			array(
				'active'             => true,
				'simulated_visitors' => $visitor_count,
				'summary'            => $summary,
			)
		);
	}

	/**
	 * Extract the guest nonce from a request.
	 */
	private function get_presence_nonce( WP_REST_Request $request ): string {
		$header_nonce = $request->get_header( 'X-LVGP-Nonce' );
		if ( is_string( $header_nonce ) && '' !== $header_nonce ) {
			return sanitize_text_field( wp_unslash( $header_nonce ) );
		}

		$param_nonce = $request->get_param( 'nonce' );

		return is_string( $param_nonce ) ? sanitize_text_field( $param_nonce ) : '';
	}

	/**
	 * Validate the guest tracking nonce.
	 */
	private function is_valid_presence_nonce( string $nonce ): bool {
		return '' !== $nonce && (bool) wp_verify_nonce( $nonce, 'devlin_geo_pulse_presence' );
	}

	/**
	 * Extract the authenticated admin REST nonce from a request.
	 */
	private function get_admin_rest_nonce( WP_REST_Request $request ): string {
		$header_nonce = $request->get_header( 'X-WP-Nonce' );
		if ( is_string( $header_nonce ) && '' !== $header_nonce ) {
			return sanitize_text_field( wp_unslash( $header_nonce ) );
		}

		$param_nonce = $request->get_param( '_wpnonce' );

		return is_string( $param_nonce ) ? sanitize_text_field( $param_nonce ) : '';
	}

	/**
	 * Validate the authenticated admin REST nonce.
	 */
	private function is_valid_admin_rest_nonce( string $nonce ): bool {
		return '' !== $nonce && (bool) wp_verify_nonce( $nonce, 'wp_rest' );
	}

	/**
	 * Build a consistent response for invalid admin REST nonces.
	 */
	private function get_invalid_admin_rest_nonce_response(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'code'    => 'invalid_rest_nonce',
				'message' => __( 'The authenticated REST request could not be verified.', 'devlin-geo-pulse' ),
			),
			403
		);
	}

	/**
	 * Sanitize the current simulation session identifier.
	 */
	private function sanitize_simulation_session_id( string $session_id ): string {
		$normalized = strtolower( sanitize_text_field( $session_id ) );

		return preg_replace( '/[^a-z0-9_-]/', '', $normalized ) ?? '';
	}

	/**
	 * Clamp the requested simulation visitor count.
	 */
	private function get_simulation_visitor_count( WP_REST_Request $request ): int {
		$count = max( 0, (int) $request->get_param( 'visitor_count' ) );

		if ( $count < 1 ) {
			$count = 8;
		}

		return min( self::MAX_SIMULATED_VISITORS, $count );
	}

	/**
	 * Generate a unique simulation prefix for one admin browser session.
	 */
	private function get_simulation_prefix( string $session_id ): string {
		return self::SIMULATED_VISITOR_PREFIX . $session_id . '_';
	}

	private function is_presence_rate_limited( string $visitor_id ): bool {
		$key     = self::RATE_LIMIT_TRANSIENT_KEY . hash( 'sha256', $visitor_id );
		$current = (int) get_transient( $key );

		if ( $current >= self::RATE_LIMIT_MAX_REQUESTS ) {
			return true;
		}

		set_transient( $key, $current + 1, self::RATE_LIMIT_WINDOW );

		return false;
	}

	/**
	 * Record a synthetic set of visitors for the current simulation session.
	 *
	 * @return array<string, mixed>
	 */
	private function record_simulated_presence( string $session_id, int $visitor_count ): array {
		$countries  = array( 'US', 'CA', 'GB', 'DE', 'FR', 'AU', 'PH', 'JP' );
		$devices    = array( 'desktop', 'mobile', 'tablet' );
		$page_types = array( 'home', 'archive', 'product', 'cart', 'checkout' );
		$prefix     = $this->get_simulation_prefix( $session_id );
		$summary    = $this->presence_service->get_summary();

		for ( $index = 0; $index < $visitor_count; ++$index ) {
			$summary = $this->presence_service->record_presence(
				$prefix . $index,
				$countries[ $index % count( $countries ) ],
				$devices[ $index % count( $devices ) ],
				$page_types[ $index % count( $page_types ) ]
			);
		}

		return $summary;
	}
}
