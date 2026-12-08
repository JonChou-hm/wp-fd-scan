<?php
/**
 * HTTP API client for the FlowAtlas UK Commerce Geo API.
 *
 * Uses wp_remote_post with transient caching. Transmits ONLY anonymous
 * outward postcode districts and aggregate totals (Zero PII).
 *
 * @package FlowAtlas_UK_Order_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Communicates with shopify.siteflow.vip (/api/commerce/v1/*).
 */
class Flowukor_Api_Client {

	/**
	 * Transient holding the shared trade catalog (value + freshness timestamp).
	 */
	const BUSINESS_TYPES_TRANSIENT = 'flowukor_business_types';

	/**
	 * How long a fetched trade catalog counts as fresh, in seconds.
	 */
	const BUSINESS_TYPES_TTL = 3600;

	/**
	 * Build standard request headers. Nothing here identifies the site or any user.
	 *
	 * @return array<string, string>
	 */
	private function build_headers() {
		return array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
			'X-SF-Client'  => 'woo_plugin',
		);
	}

	/**
	 * Perform a POST request to the Commerce Geo API with optional transient caching.
	 *
	 * @param string               $path      Endpoint path (e.g. /api/commerce/v1/enrich-districts).
	 * @param array<string, mixed> $payload   Anonymous JSON payload.
	 * @param int                  $cache_ttl Cache TTL in seconds (0 to disable).
	 * @param int                  $timeout   Request timeout in seconds.
	 * @return array<string, mixed>|WP_Error
	 */
	private function post_commerce( $path, $payload, $cache_ttl = 300, $timeout = 15 ) {
		$cache_key = '';
		if ( $cache_ttl > 0 ) {
			$key_hash  = md5( $path . wp_json_encode( $payload ) );
			$cache_key = 'flowukor_api_' . $key_hash;
			$cached    = get_transient( $cache_key );
			if ( false !== $cached && is_array( $cached ) ) {
				return $cached;
			}
		}

		$url      = rtrim( FLOWUKOR_COMMERCE_API_BASE, '/' ) . $path;
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => $this->build_headers(),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'flowukor_api_error',
				sprintf(
					/* translators: %s: underlying connection error, for troubleshooting. */
					__( 'Could not reach the FlowAtlas UK service. Please try again in a moment. (%s)', 'flowatlas-uk-order-map' ),
					$response->get_error_message()
				),
				array( 'status' => 0 )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'flowukor_api_error',
				self::describe_http_error( $code, $body ),
				array( 'status' => $code )
			);
		}

		if ( ! is_array( $body ) ) {
			return new WP_Error(
				'flowukor_invalid_json',
				__( 'The FlowAtlas UK service returned an unexpected response. Please try again later.', 'flowatlas-uk-order-map' )
			);
		}

		if ( $cache_ttl > 0 && '' !== $cache_key ) {
			set_transient( $cache_key, $body, $cache_ttl );
		}

		return $body;
	}

	/**
	 * Perform a GET request to the Commerce Geo API.
	 *
	 * Same base URL, headers and error handling as post_commerce(), so the
	 * business-types request is authenticated and sandboxed exactly like the
	 * popup-check request.
	 *
	 * @param string $path    Endpoint path (e.g. /api/commerce/v1/business-types).
	 * @param int    $timeout Request timeout in seconds.
	 * @return array<string, mixed>|WP_Error
	 */
	private function get_commerce( $path, $timeout = 15 ) {
		$url      = rtrim( FLOWUKOR_COMMERCE_API_BASE, '/' ) . $path;
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => $this->build_headers(),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'flowukor_api_error',
				sprintf(
					/* translators: %s: underlying connection error, for troubleshooting. */
					__( 'Could not reach the FlowAtlas UK service. Please try again in a moment. (%s)', 'flowatlas-uk-order-map' ),
					$response->get_error_message()
				),
				array( 'status' => 0 )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'flowukor_api_error',
				self::describe_http_error( $code, $body ),
				array( 'status' => $code )
			);
		}

		if ( ! is_array( $body ) ) {
			return new WP_Error(
				'flowukor_invalid_json',
				__( 'The FlowAtlas UK service returned an unexpected response. Please try again later.', 'flowatlas-uk-order-map' )
			);
		}

		return $body;
	}

	/**
	 * Read the shared UK trade catalog from the FlowAtlas UK service.
	 *
	 * Every FlowAtlas client renders its business-type menu from this one
	 * catalog (GET /api/commerce/v1/business-types) instead of a copy baked
	 * into the plugin, so a new trade appears here without a plugin update.
	 * The reply is cached in a transient and counts as fresh for one hour; a
	 * failed refresh keeps serving the last good catalog, and only a site
	 * that has never fetched one gets an error the dashboard renders with a
	 * retry button.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_business_types() {
		$cached = get_transient( self::BUSINESS_TYPES_TRANSIENT );

		if ( $this->is_fresh_catalog_cache( $cached ) ) {
			return $cached['catalog'];
		}

		$fresh = $this->get_commerce( '/api/commerce/v1/business-types' );

		if ( is_wp_error( $fresh ) || ! $this->is_valid_catalog( $fresh ) ) {
			// Keep using the cached catalog, even a stale one, when the refresh fails.
			if ( $this->has_catalog_payload( $cached ) ) {
				return $cached['catalog'];
			}
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			return new WP_Error(
				'flowukor_invalid_json',
				__( 'The FlowAtlas UK service returned an unexpected response. Please try again later.', 'flowatlas-uk-order-map' )
			);
		}

		// No WP expiry on purpose: the timestamp inside the value keeps a last-good
		// copy available for the next refresh if the service ever becomes unreachable.
		set_transient( self::BUSINESS_TYPES_TRANSIENT, array( 'fetched_at' => time(), 'catalog' => $fresh ), 0 );

		return $fresh;
	}

	/**
	 * Whether a business_type value is one the Commerce API accepts.
	 *
	 * The catalog drives the list: a value is accepted when it is one of the
	 * catalog values or one of their aliases. When no catalog is available
	 * (never fetched and the service is down) the value is accepted here and
	 * the service keeps validating it, as it did before the catalog existed.
	 *
	 * @param string               $business_type Sanitized key from the request.
	 * @param array<string, mixed> $catalog       Catalog from get_business_types().
	 * @return bool
	 */
	public function is_accepted_business_type( $business_type, $catalog ) {
		if ( ! is_array( $catalog ) || empty( $catalog['items'] ) ) {
			return true;
		}

		foreach ( $catalog['items'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['value'] ) ) {
				continue;
			}
			$item_value = (string) $item['value'];
			$aliases    = isset( $item['aliases'] ) ? (array) $item['aliases'] : array();
			$aliases    = array_map( 'strval', $aliases );
			if ( $business_type === $item_value || in_array( $business_type, $aliases, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a transient entry holds a catalog this plugin can render.
	 *
	 * @param mixed $cached Transient value.
	 * @return bool
	 */
	private function has_catalog_payload( $cached ) {
		return is_array( $cached ) && isset( $cached['catalog'] ) && $this->is_valid_catalog( $cached['catalog'] );
	}

	/**
	 * Whether a cached catalog is still inside its one-hour freshness window.
	 *
	 * @param mixed $cached Transient value.
	 * @return bool
	 */
	private function is_fresh_catalog_cache( $cached ) {
		return $this->has_catalog_payload( $cached )
			&& isset( $cached['fetched_at'] )
			&& ( time() - (int) $cached['fetched_at'] ) < self::BUSINESS_TYPES_TTL;
	}

	/**
	 * Whether a decoded reply is a business_types_catalog_v1 catalog.
	 *
	 * @param mixed $catalog Decoded reply body.
	 * @return bool
	 */
	private function is_valid_catalog( $catalog ) {
		if ( ! is_array( $catalog ) || ! isset( $catalog['schema'], $catalog['default'], $catalog['items'] ) ) {
			return false;
		}
		if ( 'business_types_catalog_v1' !== $catalog['schema'] ) {
			return false;
		}
		if ( ! is_string( $catalog['default'] ) || '' === $catalog['default'] ) {
			return false;
		}
		if ( ! is_array( $catalog['items'] ) || empty( $catalog['items'] ) ) {
			return false;
		}
		foreach ( $catalog['items'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['value'] ) || ! isset( $item['short'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Turn a non-2xx API response into a message an administrator can act on.
	 *
	 * Validation replies (400/409/422) and fair-use replies (429) carry a specific
	 * reason worth showing. Anything else is a service-side fault, where the raw
	 * body text ("Not Found", "Internal Server Error") would only confuse.
	 *
	 * @param int                        $code HTTP status code.
	 * @param array<string, mixed>|null $body Decoded response body, if any.
	 * @return string
	 */
	public static function describe_http_error( $code, $body ) {
		$detail = '';
		if ( is_array( $body ) && isset( $body['detail'] ) && is_string( $body['detail'] ) ) {
			$detail = sanitize_text_field( $body['detail'] );
		}
		if ( in_array( $code, array( 400, 409, 422, 429 ), true ) && '' !== $detail ) {
			return $detail;
		}
		return sprintf(
			/* translators: %d: HTTP status code. */
			__( 'The FlowAtlas UK service could not complete this request (HTTP %d). Please try again later.', 'flowatlas-uk-order-map' ),
			$code
		);
	}

	/**
	 * Enrich anonymous outward districts with lat/lon, town label, and ONS top tag.
	 *
	 * @param array<int, string> $districts List of outward district codes.
	 * @return array<string, mixed>|WP_Error
	 */
	public function enrich_districts( $districts ) {
		$clean = array_values( array_unique( array_filter( array_map( 'strtoupper', (array) $districts ) ) ) );
		return $this->post_commerce(
			'/api/commerce/v1/enrich-districts',
			array( 'districts' => $clean ),
			3600
		);
	}

	/**
	 * Request ONS Census 2021 7-dimension audience persona and lookalike postcodes.
	 *
	 * @param array<int, array<string, mixed>> $stats Anonymous district stats.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_lookalike( $stats ) {
		$sanitized = $this->sanitize_stats_payload( $stats );
		return $this->post_commerce(
			'/api/commerce/v1/lookalike',
			array( 'stats' => $sanitized ),
			600
		);
	}

	/**
	 * Request Pop-up store location recommendations combining online orders and UK retail signals.
	 *
	 * @param array<int, array<string, mixed>> $stats         Anonymous district stats.
	 * @param string                           $business_type Business type key (e.g. retail, coffee_shop).
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_popup_recommendations( $stats, $business_type = 'retail' ) {
		$sanitized = $this->sanitize_stats_payload( $stats );
		// The service scores up to 12 candidate districts against live data, which takes
		// about 10 seconds on a cold cache, so this request waits longer than the others.
		return $this->post_commerce(
			'/api/commerce/v1/popup-recommend',
			array(
				'stats'         => $sanitized,
				'business_type' => sanitize_key( $business_type ),
			),
			900,
			30
		);
	}

	/**
	 * Evaluate a single UK postcode for Pop-up / Store viability.
	 *
	 * @param string $postcode      Valid UK postcode or outward district.
	 * @param string $business_type Business type key.
	 * @return array<string, mixed>|WP_Error
	 */
	public function check_popup_postcode( $postcode, $business_type = 'retail' ) {
		return $this->post_commerce(
			'/api/commerce/v1/popup-check',
			array(
				'postcode'      => Flowukor_Uk_Postcode::normalize( $postcode ),
				'business_type' => sanitize_key( $business_type ),
			),
			0
		);
	}

	/**
	 * Strip stats down to strictly zero-PII fields before sending to the cloud API.
	 *
	 * @param array<int, array<string, mixed>> $stats Raw district rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_stats_payload( $stats ) {
		$clean = array();
		foreach ( (array) $stats as $row ) {
			if ( empty( $row['outward_district'] ) ) {
				continue;
			}
			$clean[] = array(
				'outward_district' => strtoupper( sanitize_text_field( (string) $row['outward_district'] ) ),
				'order_count'      => max( 0, (int) ( $row['order_count'] ?? 0 ) ),
				'revenue_gbp'      => round( max( 0.0, (float) ( $row['revenue_gbp'] ?? 0.0 ) ), 2 ),
			);
		}
		return $clean;
	}
}