<?php
/**
 * Widget Cart Integration
 *
 * Provides AJAX endpoints for WooCommerce cart operations used by the Neuroon widget.
 * Security: Origin/Referer validation, rate limiting, CORS headers.
 * No nonces in HTML (page-cache safe). Follows Neuroon_Widget_Token_Endpoint pattern.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-neuroon-widget-request-guard.php';
require_once NEUROON_PLUGIN_DIR . 'includes/sync/class-neuroon-product-options.php';
require_once NEUROON_PLUGIN_DIR . 'includes/sync/class-neuroon-product-combinations.php';

class Neuroon_Widget_Cart {

	/**
	 * Rate limit: max cart operations per window
	 */
	const RATE_LIMIT_MAX_REQUESTS = 60;

	const RATE_LIMIT_IP_MAX_REQUESTS = 600;

	/**
	 * Rate limit: window in seconds
	 */
	const RATE_LIMIT_WINDOW = 60;

	/**
	 * Cart count cookie name
	 */
	const COOKIE_NAME = 'neuroon_cart_count';

	/**
	 * Cart count cookie TTL in seconds (24 hours)
	 */
	const COOKIE_TTL = 86400;

	/**
	 * Initialize cart endpoints
	 */
	public static function init() {
		// Defer registration to plugins_loaded so WooCommerce is guaranteed to be loaded
		// (plugin load order is alphabetical: neuroon-search < woocommerce)
		add_action( 'plugins_loaded', array( __CLASS__, 'register_ajax_handlers' ) );
	}

	/**
	 * Register AJAX handlers (called from plugins_loaded hook)
	 */
	public static function register_ajax_handlers() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Sync cookie on page load when WC cart changes via native WC pages
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'sync_cart_count_cookie' ), 99 );

		$actions = array(
			'neuroon_cart_get'         => 'handle_get_cart',
			'neuroon_cart_add'         => 'handle_add_to_cart',
			'neuroon_cart_remove'      => 'handle_remove_from_cart',
			'neuroon_cart_update'      => 'handle_update_quantity',
			'neuroon_cart_set_country' => 'handle_set_destination_country',
		);

		foreach ( $actions as $action => $handler ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $handler ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $handler ) );
		}
	}

	/**
	 * Handle get cart request
	 */
	public static function handle_get_cart() {
		if ( ! self::validate_request() ) {
			return;
		}

		if ( ! self::ensure_cart() ) {
			wp_send_json_success( array(
				'success' => false,
				'code'    => 'cart_unavailable',
				'error'   => __( 'Cart is temporarily unavailable. Please refresh and try again.', 'neuroon-search' ),
				'cart'    => self::build_cart_state( false ),
			) );
			return;
		}

		wp_send_json_success( array(
			'success' => true,
			'cart'    => self::build_cart_state(),
		) );
	}

	/**
	 * Handle add to cart request
	 */
	public static function handle_add_to_cart() {
		if ( ! self::validate_request() ) {
			return;
		}

		$body     = self::get_json_body();
		$raw_pid  = isset( $body['productId'] ) ? sanitize_text_field( $body['productId'] ) : '';
		$raw_ext  = isset( $body['externalProductId'] ) ? sanitize_text_field( $body['externalProductId'] ) : '';
		$target   = self::resolve_cart_target( $raw_pid, $raw_ext );
		$quantity = isset( $body['quantity'] ) ? intval( $body['quantity'] ) : 1;

		$failure = self::request_failure( $raw_pid, $raw_ext, $target, $quantity );
		if ( null !== $failure ) {
			self::send_add_failure( $failure );
			return;
		}

		$product_id = $target['id'];
		$max_qty    = apply_filters( 'neuroon_cart_max_quantity', 9999, $product_id );
		if ( $quantity > $max_qty ) {
			$quantity = $max_qty;
		}

		$product = null;
		$failure = self::cart_failure();
		if ( null === $failure ) {
			$product  = wc_get_product( $product_id );
			$quantity = $product && $product->is_sold_individually() ? 1 : $quantity;
			$failure  = self::product_failure( $product, $product_id, $quantity );
		}
		if ( null !== $failure ) {
			self::send_add_failure( $failure );
			return;
		}

		$add_args = self::build_add_to_cart_args( $product, $quantity, $target['attributes'] );
		$result   = WC()->cart->add_to_cart(
			$add_args['product_id'],
			$add_args['quantity'],
			$add_args['variation_id'],
			$add_args['variation'],
			$add_args['cart_item_data']
		);

		if ( false === $result ) {
			self::send_add_failure( self::cart_error_failure() );
			return;
		}

		self::set_cart_count_cookie();

		$cart_item = WC()->cart->get_cart_item( $result );

		wp_send_json_success( array(
			'success' => true,
			'cart'    => self::build_cart_state(),
			'notice'  => sprintf(
				/* translators: %s: product name */
				__( '"%s" added to cart.', 'neuroon-search' ),
				self::added_product_label( $product, is_array( $cart_item ) ? $cart_item : array() )
			),
		) );
	}

	/**
	 * Handle remove from cart request
	 */
	public static function handle_remove_from_cart() {
		if ( ! self::validate_request() ) {
			return;
		}

		try {
			$body        = self::get_json_body();
			$item_key    = isset( $body['itemKey'] ) ? sanitize_text_field( $body['itemKey'] ) : '';
			$product_id  = isset( $body['productId'] ) ? sanitize_text_field( $body['productId'] ) : '';

			if ( empty( $item_key ) && empty( $product_id ) ) {
				wp_send_json_success( array(
					'success' => false,
					'code'    => 'cart_error',
					'error'   => __( 'Cart item key or product id is required.', 'neuroon-search' ),
					'cart'    => self::build_cart_state( false ),
				) );
				return;
			}

			if ( ! self::ensure_cart() ) {
				wp_send_json_success( array(
					'success' => false,
					'code'    => 'cart_unavailable',
					'error'   => __( 'Cart is temporarily unavailable. Please refresh and try again.', 'neuroon-search' ),
					'cart'    => self::build_cart_state( false ),
				) );
				return;
			}

			$resolved_key = self::resolve_cart_item_key( $item_key, $product_id );

			if ( empty( $resolved_key ) ) {
				wp_send_json_success( array(
					'success' => false,
					'code'    => 'item_not_found',
					'error'   => __( 'Item no longer exists in cart.', 'neuroon-search' ),
					'cart'    => self::build_cart_state(),
				) );
				return;
			}

			$result = WC()->cart->remove_cart_item( $resolved_key );

			if ( false === $result ) {
				wp_send_json_success( array(
					'success' => false,
					'code'    => 'cart_error',
					'error'   => __( 'Could not remove item from cart.', 'neuroon-search' ),
					'cart'    => self::build_cart_state( false ),
				) );
				return;
			}

			self::set_cart_count_cookie();

			wp_send_json_success( array(
				'success' => true,
				'cart'    => self::build_cart_state(),
			) );
		} catch ( \Throwable $e ) {
			neuroon_log( '[neuroon_cart_remove] uncaught: ' . $e->getMessage() );
			wp_send_json_success( array(
				'success' => false,
				'code'    => 'cart_error',
				'error'   => __( 'Could not remove item from cart.', 'neuroon-search' ),
				'cart'    => self::build_cart_state( false ),
			) );
		}
	}

	/**
	 * Handle update quantity request
	 */
	public static function handle_update_quantity() {
		if ( ! self::validate_request() ) {
			return;
		}

		try {
			$request = self::update_request();
			$failure = self::update_request_failure( $request );

			if ( null !== $failure ) {
				self::send_update_failure( $failure );
				return;
			}

			$outcome = self::update_cart_line( $request );

			if ( null !== $outcome['failure'] ) {
				self::send_update_failure( $outcome['failure'] );
				return;
			}

			if ( false === $outcome['result'] ) {
				self::send_update_failure( self::update_failure( 'cart_error', __( 'Could not update cart.', 'neuroon-search' ), false ) );
				return;
			}

			self::set_cart_count_cookie();

			wp_send_json_success( array(
				'success' => true,
				'cart'    => self::build_cart_state(),
			) );
		} catch ( \Throwable $e ) {
			neuroon_log( '[neuroon_cart_update] uncaught: ' . $e->getMessage() );
			self::send_update_failure( self::update_failure( 'cart_error', __( 'Could not update cart.', 'neuroon-search' ), false ) );
		}
	}

	private static function update_request() {
		$body = self::get_json_body();

		return array(
			'item_key'   => isset( $body['itemKey'] ) ? sanitize_text_field( $body['itemKey'] ) : '',
			'product_id' => isset( $body['productId'] ) ? sanitize_text_field( $body['productId'] ) : '',
			'quantity'   => isset( $body['quantity'] ) ? intval( $body['quantity'] ) : 0,
		);
	}

	private static function update_request_failure( array $request ) {
		$failure = null;

		if ( $request['quantity'] < 0 ) {
			$failure = self::update_failure( 'invalid_quantity', __( 'Quantity must be zero or greater.', 'neuroon-search' ), false );
		} elseif ( empty( $request['item_key'] ) && empty( $request['product_id'] ) ) {
			$failure = self::update_failure( 'cart_error', __( 'Cart item key or product id is required.', 'neuroon-search' ), false );
		} elseif ( ! self::ensure_cart() ) {
			$failure = self::update_failure( 'cart_unavailable', __( 'Cart is temporarily unavailable. Please refresh and try again.', 'neuroon-search' ), false );
		}

		return $failure;
	}

	private static function update_cart_line( array $request ) {
		$resolved_key = self::resolve_cart_item_key( $request['item_key'], $request['product_id'] );

		if ( empty( $resolved_key ) ) {
			return self::update_outcome( self::missing_item_failure() );
		}

		if ( 0 === $request['quantity'] ) {
			return self::update_outcome( null, WC()->cart->remove_cart_item( $resolved_key ) );
		}

		return self::set_line_quantity( $resolved_key, $request['quantity'] );
	}

	private static function set_line_quantity( $resolved_key, $requested_quantity ) {
		$cart_item = WC()->cart->get_cart_item( $resolved_key );

		if ( empty( $cart_item ) ) {
			return self::update_outcome( self::missing_item_failure() );
		}

		$quantity = self::limit_line_quantity( $cart_item, $requested_quantity );

		if ( self::exceeds_line_stock( $cart_item, $quantity ) ) {
			return self::update_outcome( self::update_failure( 'stock_exceeded', sprintf(
				/* translators: %d: available stock quantity */
				__( 'Only %d available in stock.', 'neuroon-search' ),
				$cart_item['data']->get_stock_quantity()
			), false ) );
		}

		return self::update_outcome( null, WC()->cart->set_quantity( $resolved_key, $quantity ) );
	}

	private static function missing_item_failure() {
		return self::update_failure( 'item_not_found', __( 'Item no longer exists in cart.', 'neuroon-search' ), true );
	}

	private static function limit_line_quantity( array $cart_item, $quantity ) {
		if ( ! isset( $cart_item['data'] ) ) {
			return $quantity;
		}

		if ( $cart_item['data']->is_sold_individually() && $quantity > 1 ) {
			$quantity = 1;
		}

		$max_qty = apply_filters( 'neuroon_cart_max_quantity', 9999, self::update_line_item_id( $cart_item ) );

		return $quantity > $max_qty ? $max_qty : $quantity;
	}

	private static function exceeds_line_stock( array $cart_item, $quantity ) {
		if ( ! isset( $cart_item['data'] ) ) {
			return false;
		}

		$product = $cart_item['data'];

		if ( ! $product->managing_stock() || $product->backorders_allowed() ) {
			return false;
		}

		$total_in_cart = self::get_product_quantity_in_cart( self::update_line_item_id( $cart_item ), $product );
		$new_total     = $total_in_cart - $cart_item['quantity'] + $quantity;

		return $new_total > $product->get_stock_quantity();
	}

	private static function update_line_item_id( array $cart_item ) {
		return ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];
	}

	private static function update_outcome( $failure, $result = null ) {
		return array( 'failure' => $failure, 'result' => $result );
	}

	private static function update_failure( $code, $error, $recalculate ) {
		return array( 'code' => $code, 'error' => $error, 'recalculate' => $recalculate );
	}

	private static function send_update_failure( array $failure ) {
		wp_send_json_success( array(
			'success' => false,
			'code'    => $failure['code'],
			'error'   => $failure['error'],
			'cart'    => self::build_cart_state( $failure['recalculate'] ),
		) );
	}

	/**
	 * Resolve a cart_item_key from either a real WC hash or a product/variation id.
	 *
	 * Priority:
	 *   1. If $item_key matches a real entry in WC()->cart->get_cart() → use it (botón X del cart UI).
	 *   2. Else try $item_key as a product/variation id (agente conversacional suele enviar
	 *      el mismo id duplicado en itemKey y productId).
	 *   3. Else use $product_id.
	 *
	 * Returns the resolved hash or empty string when nothing matches.
	 *
	 * @param string $item_key   Incoming itemKey from request body (may be hash or product id).
	 * @param string $product_id Incoming productId from request body (optional).
	 * @return string
	 */
	private static function request_failure( $raw_pid, $raw_ext, $target, $quantity ) {
		$failure = null;
		if ( $target && $target['not_found'] ) {
			$failure = self::failure( 'not_found', __( 'Product not found.', 'neuroon-search' ) );
		} elseif ( ! $target || ! $target['id'] ) {
			neuroon_log( '[neuroon_cart_add] non-numeric productId received: productId="' . $raw_pid . '" externalProductId="' . $raw_ext . '"' );
			$failure = self::failure( 'invalid_product_id', __( 'Product ID is required and must be numeric.', 'neuroon-search' ) );
		} elseif ( $quantity < 1 ) {
			$failure = self::failure( 'invalid_quantity', __( 'Quantity must be at least 1.', 'neuroon-search' ) );
		}
		return $failure;
	}

	private static function failure( $code, $error ) {
		return array( 'code' => $code, 'error' => $error );
	}

	private static function send_add_failure( array $failure ) {
		wp_send_json_success( array(
			'success' => false,
			'code'    => $failure['code'],
			'error'   => $failure['error'],
			'cart'    => self::build_cart_state( false ),
		) );
	}

	private static function cart_failure() {
		$failure = null;
		if ( ! self::ensure_cart() ) {
			$failure = self::failure( 'cart_unavailable', __( 'Cart is temporarily unavailable. Please refresh and try again.', 'neuroon-search' ) );
		}
		return $failure;
	}

	private static function product_failure( $product, $product_id, $quantity ) {
		$failure = null;
		if ( ! $product ) {
			$failure = self::failure( 'not_found', __( 'Product not found.', 'neuroon-search' ) );
		} elseif ( in_array( $product->get_type(), array( 'variable', 'grouped', 'external' ), true ) ) {
			$failure = self::failure( 'not_directly_purchasable', self::not_directly_purchasable_message( $product->get_type() ) );
		} elseif ( ! $product->is_purchasable() ) {
			$failure = self::failure( 'not_purchasable', __( 'This product cannot be purchased.', 'neuroon-search' ) );
		} elseif ( ! $product->is_in_stock() ) {
			$failure = self::failure( 'out_of_stock', __( 'This product is out of stock.', 'neuroon-search' ) );
		} elseif ( $product->is_sold_individually() && self::is_line_in_cart( $product_id ) ) {
			$failure = self::failure( 'sold_individually', sprintf(
				/* translators: %s: product name */
				__( '"%s" is already in your cart and can only be purchased once.', 'neuroon-search' ),
				$product->get_name()
			) );
		} elseif ( self::exceeds_stock( $product, $product_id, $quantity ) ) {
			$failure = self::failure( 'stock_exceeded', sprintf(
				/* translators: %d: available stock quantity */
				__( 'Only %d available in stock.', 'neuroon-search' ),
				$product->get_stock_quantity()
			) );
		}
		return $failure;
	}

	private static function exceeds_stock( $product, $product_id, $quantity ) {
		$exceeds = false;
		if ( $product->managing_stock() && ! $product->backorders_allowed() ) {
			$exceeds = ( self::get_product_quantity_in_cart( $product_id, $product ) + $quantity ) > $product->get_stock_quantity();
		}
		return $exceeds;
	}

	private static function not_directly_purchasable_message( $type ) {
		$messages = array(
			'variable' => __( 'This product has options. Please visit the product page to select.', 'neuroon-search' ),
			'grouped'  => __( 'This is a grouped product. Please visit the product page to select items.', 'neuroon-search' ),
			'external' => __( 'This product is sold externally. Please visit the product page.', 'neuroon-search' ),
		);
		return $messages[ $type ];
	}

	private static function cart_error_failure() {
		$notices   = wc_get_notices( 'error' );
		$error_msg = ! empty( $notices ) ? wp_strip_all_tags( $notices[0]['notice'] ) : __( 'Could not add to cart.', 'neuroon-search' );
		wc_clear_notices();
		return self::failure( 'cart_error', $error_msg );
	}

	private static function resolve_cart_target( $raw_pid, $raw_ext ) {
		$target = null;
		foreach ( array_filter( array( $raw_ext, $raw_pid ), 'strlen' ) as $candidate ) {
			$target = null === $target ? self::target_for_candidate( $candidate ) : $target;
		}
		return $target;
	}

	private static function target_for_candidate( $candidate ) {
		$target = null;
		if ( ctype_digit( $candidate ) ) {
			$target = array( 'id' => absint( $candidate ), 'attributes' => array(), 'not_found' => false );
		} elseif ( self::is_combination_id( $candidate ) ) {
			$target = self::combination_target( $candidate );
		}
		return $target;
	}

	private static function combination_target( $candidate ) {
		$resolved = Neuroon_Product_Combinations::resolve( $candidate );
		$target = array( 'id' => 0, 'attributes' => array(), 'not_found' => true );
		if ( null !== $resolved ) {
			$target = array( 'id' => $resolved['variation_id'], 'attributes' => $resolved['attributes'], 'not_found' => false );
		}
		return $target;
	}

	private static function is_combination_id( $candidate ) {
		return 1 === preg_match( '/^\d+:[\da-f]{64}$/', (string) $candidate );
	}

	private static function same_variation( array $first, array $second ) {
		ksort( $first );
		ksort( $second );
		return $first === $second;
	}

	private static function is_expanded_variation( $product ) {
		if ( ! $product->is_type( 'variation' ) ) {
			return false;
		}
		foreach ( $product->get_variation_attributes() as $value ) {
			if ( '' === (string) $value ) {
				return true;
			}
		}
		return false;
	}

	private static function resolve_cart_item_key( $item_key, $product_id ) {
		$cart_contents = function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart() : array();
		$cart_contents = is_array( $cart_contents ) ? $cart_contents : array();
		$key           = '';

		if ( ! empty( $item_key ) && isset( $cart_contents[ $item_key ] ) ) {
			$key = $item_key;
		} elseif ( self::is_combination_id( (string) $product_id ) ) {
			$key = self::cart_key_for_combination( $cart_contents, (string) $product_id );
		} else {
			$key = self::cart_key_for_candidates( $cart_contents, $item_key, $product_id );
		}

		return $key;
	}

	private static function cart_key_for_combination( $cart_contents, $combination_id ) {
		$key      = '';
		$resolved = Neuroon_Product_Combinations::resolve( $combination_id );

		if ( null !== $resolved ) {
			foreach ( $cart_contents as $hash => $item ) {
				if ( self::is_line_of_combination( $item, $resolved ) ) {
					$key = $hash;
					break;
				}
			}
		}

		return $key;
	}

	private static function is_line_of_combination( $item, array $resolved ) {
		$item_variation = isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array();

		return is_array( $item )
			&& isset( $item['variation_id'] )
			&& (int) $item['variation_id'] === $resolved['variation_id']
			&& self::same_variation( $item_variation, $resolved['attributes'] );
	}

	private static function cart_key_for_candidates( $cart_contents, $item_key, $product_id ) {
		$candidates = array();
		if ( ! empty( $product_id ) ) {
			$candidates[] = (string) $product_id;
		}
		if ( ! empty( $item_key ) ) {
			$candidates[] = (string) $item_key;
		}

		$key = '';
		foreach ( $candidates as $candidate ) {
			if ( '' !== $candidate && '0' !== $candidate && '' === $key ) {
				$key = self::cart_key_for_product_id( $cart_contents, $candidate );
			}
		}

		return $key;
	}

	private static function cart_key_for_product_id( $cart_contents, $candidate ) {
		$key = '';
		foreach ( $cart_contents as $hash => $item ) {
			if ( is_array( $item ) && self::line_matches_product_id( $item, $candidate ) ) {
				$key = $hash;
				break;
			}
		}

		return $key;
	}

	private static function line_matches_product_id( array $item, $candidate ) {
		$variation_id = isset( $item['variation_id'] ) ? (string) $item['variation_id'] : '';
		$product_key  = isset( $item['product_id'] ) ? (string) $item['product_id'] : '';

		return ( '' !== $variation_id && $variation_id === $candidate )
			|| ( '' !== $product_key && $product_key === $candidate );
	}

	/**
	 * Handle the set destination country request.
	 *
	 * Persists the user's shipping country into WooCommerce customer session so
	 * the shipping calculator picks it up on next cart recalculation. Returns the
	 * cart state with the freshly resolved shipping info.
	 */
	public static function handle_set_destination_country() {
		if ( ! self::validate_request() ) {
			return;
		}

		$body = self::get_json_body();
		$country_code = isset( $body['countryCode'] ) ? strtoupper( sanitize_text_field( $body['countryCode'] ) ) : '';

		if ( ! preg_match( '/^[A-Z]{2}$/', $country_code ) ) {
			wp_send_json_error(
				array(
					'success' => false,
					'code'    => 'invalid_country',
					'error'   => __( 'Country code must be a 2-letter ISO-3166 code.', 'neuroon-search' ),
				),
				400
			);
			return;
		}

		if ( ! self::ensure_cart() ) {
			wp_send_json_success( array(
				'success' => false,
				'code'    => 'cart_unavailable',
				'error'   => __( 'Cart is temporarily unavailable. Please refresh and try again.', 'neuroon-search' ),
				'cart'    => self::build_cart_state( false ),
			) );
			return;
		}

		$customer = WC()->customer;
		if ( $customer ) {
			$customer->set_shipping_country( $country_code );
			$customer->set_billing_country( $country_code );
			$customer->save();
		}

		wp_send_json_success( array(
			'success' => true,
			'cart'    => self::build_cart_state(),
		) );
	}

	// ─── Security ──────────────────────────────────────────────

	/**
	 * Validate request: origin, rate limit, CORS headers, cache headers.
	 *
	 * @return bool True if request is valid, false if rejected (response already sent).
	 */
	private static function validate_request() {
		// Reset cached raw input for long-running PHP runtimes (FrankenPHP, Swoole, RoadRunner)
		self::$raw_input = null;

		// Handle preflight OPTIONS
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

		// Validate origin (same logic as Token Endpoint)
		$origin = self::get_request_origin();

		if ( empty( $origin ) ) {
			$referer = self::get_request_referer();
			if ( ! empty( $referer ) && self::is_same_origin( $referer ) ) {
				$origin = get_site_url();
			} else {
				status_header( 403 );
				wp_send_json_error( array( 'message' => __( 'Origin validation failed', 'neuroon-search' ) ), 403 );
				return false;
			}
		} elseif ( ! self::is_origin_allowed( $origin ) ) {
			status_header( 403 );
			wp_send_json_error( array( 'message' => __( 'Origin not allowed', 'neuroon-search' ) ), 403 );
			return false;
		}

		self::set_cors_headers( $origin );

		// No-cache headers
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Pragma: no-cache' );

		// Rate limit
		$rate_check = self::check_rate_limit();
		if ( is_wp_error( $rate_check ) ) {
			status_header( 429 );
			header( 'Retry-After: ' . self::RATE_LIMIT_WINDOW );
			wp_send_json_error(
				array(
					'message'     => $rate_check->get_error_message(),
					'retry_after' => self::RATE_LIMIT_WINDOW,
				),
				429
			);
			return false;
		}

		return true;
	}

	private static function check_rate_limit() {
		return Neuroon_Widget_Request_Guard::check_rate_limit(
			'neuroon_cart_rl_',
			self::RATE_LIMIT_MAX_REQUESTS,
			self::RATE_LIMIT_IP_MAX_REQUESTS,
			self::RATE_LIMIT_WINDOW
		);
	}

	private static function get_client_ip() {
		return Neuroon_Widget_Request_Guard::get_client_ip();
	}

	/**
	 * Set CORS headers for cart requests
	 *
	 * @param string $origin Validated origin URL.
	 */
	private static function set_cors_headers( $origin ) {
		header( 'Access-Control-Allow-Origin: ' . $origin );
		header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Content-Type' );
		header( 'Access-Control-Allow-Credentials: true' );
		header( 'Access-Control-Max-Age: 86400' );
		header( 'Vary: Origin' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: DENY' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	}

	/**
	 * Get request Origin header
	 *
	 * @return string Origin URL or empty string.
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
	 * @return string Referer URL or empty string.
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

	// ─── WooCommerce Helpers ───────────────────────────────────

	/**
	 * Ensure WooCommerce cart is loaded (handles AJAX and guest users).
	 *
	 * In wp_ajax_nopriv_* handlers, WooCommerce session and cart may not be
	 * initialized. We must initialize session first, then cart, and verify
	 * the cart object exists afterward.
	 *
	 * @return bool True if cart is available, false otherwise.
	 */
	private static function ensure_cart() {
		// Guard: WooCommerce must be loaded.
		if ( ! function_exists( 'WC' ) || null === WC() ) {
			return false;
		}

		if ( null !== WC()->cart ) {
			return true;
		}

		// For WC 3.6+, wc_load_cart() handles session + cart initialization.
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		} else {
			// Fallback for WC < 3.6 (unlikely but defensive).
			if ( is_null( WC()->session ) ) {
				WC()->initialize_session();
			}
			WC()->initialize_cart();
		}

		// Verify cart was actually created.
		if ( null === WC()->cart ) {
			return false;
		}

		return true;
	}

	/**
	 * Cached raw input per request (php://input is read-once).
	 * Reset on each validate_request() call to prevent stale data
	 * in long-running PHP runtimes (FrankenPHP, Swoole, RoadRunner).
	 *
	 * @var string|null
	 */
	private static $raw_input = null;

	/**
	 * Parse JSON body from php://input (cached to handle read-once stream).
	 * When running under PHPUnit (NEUROON_TEST_MODE), tests may override the body
	 * via Neuroon_Widget_Cart::set_test_json_body() to avoid php://input plumbing.
	 *
	 * @return array Parsed body or empty array.
	 */
	private static function get_json_body() {
		if ( defined( 'NEUROON_TEST_MODE' ) && NEUROON_TEST_MODE && null !== self::$test_json_body ) {
			$body = self::$test_json_body;
			self::$test_json_body = null;
			return is_array( $body ) ? $body : array();
		}
		if ( null === self::$raw_input ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading php://input stream, not filesystem
			self::$raw_input = file_get_contents( 'php://input' );
		}
		$body = json_decode( self::$raw_input, true );
		return is_array( $body ) ? $body : array();
	}

	/**
	 * Test-only hook: inject a JSON body so handlers can be unit-tested
	 * without plumbing php://input. No-op when NEUROON_TEST_MODE is not defined
	 * (production path).
	 *
	 * @param array|null $body Parsed body or null to clear.
	 */
	public static function set_test_json_body( $body ) {
		if ( ! defined( 'NEUROON_TEST_MODE' ) || ! NEUROON_TEST_MODE ) {
			return;
		}
		self::$test_json_body = $body;
	}

	/**
	 * @var array|null Test-only body override, guarded by NEUROON_TEST_MODE.
	 */
	private static $test_json_body = null;

	/**
	 * Build add_to_cart arguments handling simple products and variations
	 *
	 * @param WC_Product $product  The product object.
	 * @param int        $quantity Quantity to add.
	 * @return array Arguments for WC()->cart->add_to_cart().
	 */
	private static function build_add_to_cart_args( $product, $quantity, $chosen_attributes = array() ) {
		$args = array(
			'product_id'     => $product->get_id(),
			'quantity'       => $quantity,
			'variation_id'   => 0,
			'variation'      => array(),
			'cart_item_data' => array(),
		);

		if ( $product->is_type( 'variation' ) ) {
			$args['variation_id'] = $product->get_id();
			$args['product_id']   = $product->get_parent_id();
			$args['variation']    = array_merge( array_filter( $product->get_variation_attributes(), 'strlen' ), $chosen_attributes );
		}

		return $args;
	}

	private static function stock_pool_id( $product, $fallback_id ) {
		if ( is_object( $product ) && method_exists( $product, 'get_stock_managed_by_id' ) ) {
			$managed_by = (int) $product->get_stock_managed_by_id();
			if ( $managed_by > 0 ) {
				return $managed_by;
			}
		}

		return (int) $fallback_id;
	}

	/**
	 * Get total quantity of a product already in cart
	 *
	 * @param int $product_id Product or variation ID.
	 * @return int Quantity in cart.
	 */
	private static function get_product_quantity_in_cart( $product_id, $product = null ) {
		$pool     = self::stock_pool_id( $product, $product_id );
		$quantity = 0;

		if ( ! function_exists( 'WC' ) || null === WC() || null === WC()->cart ) {
			return $quantity;
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$item_id = ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];
			if ( self::stock_pool_id( isset( $cart_item['data'] ) ? $cart_item['data'] : null, $item_id ) === $pool ) {
				$quantity += $cart_item['quantity'];
			}
		}

		return $quantity;
	}

	private static function is_line_in_cart( $item_id ) {
		if ( ! function_exists( 'WC' ) || null === WC() || null === WC()->cart ) {
			return false;
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$line_id = ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];
			if ( (int) $line_id === (int) $item_id ) {
				return true;
			}
		}

		return false;
	}

	private static function cart_line( $cart_item_key, $cart_item ) {
		$product = $cart_item['data'];
		$item_id = ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];
		$line_id = self::cart_line_id( $product, $item_id, $cart_item );

		return array(
			'key'         => $cart_item_key,
			'id'          => $line_id,
			'externalId'  => $line_id,
			'name'        => self::cart_line_name( $product ),
			'price'       => self::format_price( $product->get_price() ),
			'quantity'    => $cart_item['quantity'],
			'image'       => self::cart_line_image_url( $product ),
			'url'         => get_permalink( $cart_item['product_id'] ) ?: '',
			'variant'     => self::cart_line_variant_label( $cart_item, $product ),
			'maxQuantity' => self::cart_line_max_quantity( $product, $item_id, $cart_item ),
		);
	}

	private static function cart_line_id( $product, $item_id, $cart_item ) {
		$line_id = (string) $item_id;
		if ( self::is_expanded_variation( $product ) ) {
			$variation = isset( $cart_item['variation'] ) && is_array( $cart_item['variation'] ) ? $cart_item['variation'] : array();
			$line_id   = Neuroon_Product_Combinations::combination_id( (int) $item_id, $variation );
		}
		return $line_id;
	}

	private static function cart_line_image_url( $product ) {
		$image_id = $product->get_image_id();
		if ( ! $image_id && $product->is_type( 'variation' ) ) {
			$parent_product = wc_get_product( $product->get_parent_id() );
			$image_id       = $parent_product ? $parent_product->get_image_id() : $image_id;
		}
		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : '';
		return $image_url ? $image_url : '';
	}

	private static function cart_line_name( $product ) {
		$parent = self::cart_line_parent_product( $product );
		return $parent ? $parent->get_name() : $product->get_name();
	}

	private static function cart_line_parent_product( $product ) {
		if ( ! $product->is_type( 'variation' ) ) {
			return null;
		}
		$parent = wc_get_product( $product->get_parent_id() );
		return $parent ? $parent : null;
	}

	private static function cart_line_variant_label( $cart_item, $product ) {
		$labels = array();
		foreach ( self::cart_line_variant_parts( $cart_item, $product ) as $part ) {
			$labels[] = $part['label'] . ': ' . $part['value'];
		}
		return implode( ', ', $labels );
	}

	private static function added_product_label( $product, $cart_item ) {
		$values = array();
		foreach ( self::cart_line_variant_parts( $cart_item, $product ) as $part ) {
			$values[] = $part['value'];
		}
		$name = self::cart_line_name( $product );
		return empty( $values ) ? $name : $name . ' — ' . implode( ', ', $values );
	}

	private static function cart_line_variant_parts( $cart_item, $product ) {
		$chosen      = ! empty( $cart_item['variation'] ) && is_array( $cart_item['variation'] ) ? $cart_item['variation'] : array();
		$parent      = self::cart_line_parent_product( $product );
		$source      = $parent ? $parent : $product;
		$chosen_keys = array_keys( $chosen );
		$ordered     = $chosen_keys;
		if ( $parent ) {
			$attribute_keys = array();
			foreach ( array_keys( $parent->get_attributes() ) as $attribute_name ) {
				$attribute_keys[] = 'attribute_' . $attribute_name;
			}
			$ordered = array_merge( array_intersect( $attribute_keys, $chosen_keys ), array_diff( $chosen_keys, $attribute_keys ) );
		}
		$parts = array();
		foreach ( $ordered as $attr_key ) {
			if ( empty( $chosen[ $attr_key ] ) ) {
				continue;
			}
			$taxonomy = str_replace( 'attribute_', '', $attr_key );
			$term     = get_term_by( 'slug', $chosen[ $attr_key ], $taxonomy );
			$parts[]  = array(
				'label' => wc_attribute_label( $taxonomy, $source ),
				'value' => $term ? $term->name : ucfirst( $chosen[ $attr_key ] ),
			);
		}
		return $parts;
	}

	private static function cart_line_max_quantity( $product, $item_id, $cart_item ) {
		$max_quantity = null;
		if ( $product->is_sold_individually() ) {
			$max_quantity = 1;
		} elseif ( $product->managing_stock() && ! $product->backorders_allowed() ) {
			$other_in_cart = self::get_product_quantity_in_cart( $item_id, $product ) - $cart_item['quantity'];
			$max_quantity  = max( 0, $product->get_stock_quantity() - $other_in_cart );
		}
		return $max_quantity;
	}

	/**
	 * Build cart state for widget consumption
	 *
	 * Maps WC cart to the widget's CartState interface:
	 * { items: CartItem[], totalItems: number, subtotal: string, total: string, currency: string }
	 *
	 * @param bool $recalculate Whether to recalculate totals. Pass false on error paths
	 *                          where totals are irrelevant (avoids expensive WC recalculation).
	 * @return array Cart state.
	 */
	private static function build_cart_state( $recalculate = true ) {
		if ( ! self::ensure_cart() ) {
			return array(
				'items'      => array(),
				'totalItems' => 0,
				'subtotal'   => '',
				'total'      => '',
				'currency'   => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			);
		}

		$cart = WC()->cart;

		// Recalculate totals so subtotal/total reflect the current cart contents.
		// Skipped on error paths where totals are irrelevant (saves 100-500ms on complex stores).
		if ( $recalculate ) {
			$cart->calculate_totals();
		}

		$items = array();

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( $cart_item['data'] ) {
				$items[] = self::cart_line( $cart_item_key, $cart_item );
			}
		}

		// Calculate totalItems from actual items array (handles deleted/orphaned products
		// that WC still counts but we skipped above with the !$product guard).
		$total_items = 0;
		foreach ( $items as $item ) {
			$total_items += $item['quantity'];
		}

		$state = array(
			'items'      => $items,
			'totalItems' => $total_items,
			'subtotal'   => self::format_price( self::displayed_subtotal( $cart ) ),
			'total'      => self::format_price( $cart->get_total( 'edit' ) ),
			'currency'   => get_woocommerce_currency(),
		);

		// Shipping info is opt-in via widget settings (Features tab). Default on.
		$shipping_enabled = (bool) get_option( 'neuroon_widget_show_shipping', true );
		if ( $shipping_enabled && apply_filters( 'neuroon_enable_shipping_info', true ) ) {
			$shipping = self::build_shipping_info( $cart );
			if ( null !== $shipping ) {
				$state['shipping'] = $shipping;
			}
		}

		return $state;
	}

	/**
	 * Build shipping information for the widget.
	 *
	 * Resolution cascade (robust to any WC shipping plugin, any zone layout):
	 *   1. WC customer has a shipping/billing country   -> use it
	 *   2. WC_Geolocation detects country from IP        -> use it
	 *   3. Shop has exactly 1 zone with free shipping    -> assume it
	 *   4. Multi-zone shop without country               -> needsCountryResolution + availableCountries
	 *   5. No free shipping configured anywhere          -> return null (widget hides banner)
	 *
	 * Always wrapped in try/catch: a shipping calc edge case must never break the cart.
	 *
	 * @param WC_Cart $cart Current WooCommerce cart.
	 * @return array|null   Normalized shipping info or null when N/A.
	 */
	public static function build_shipping_info( $cart ) {
		if ( ! $cart || ! class_exists( 'WC_Shipping_Zones' ) || ! function_exists( 'WC' ) ) {
			return null;
		}
		try {
			return self::compute_shipping_info( $cart );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	public static function displayed_subtotal( $cart ) {
		if ( method_exists( $cart, 'get_displayed_subtotal' ) ) {
			return (float) $cart->get_displayed_subtotal();
		}
		return (float) $cart->get_subtotal();
	}

	private static function compute_shipping_info( $cart ) {
		$current_amount = self::displayed_subtotal( $cart );

		$country     = self::resolve_confirmed_country();
		$resolved_by = 'customer';

		if ( empty( $country ) ) {
			$geo = self::geolocate_country();
			if ( $geo ) {
				$country     = $geo;
				$resolved_by = 'geoip';
			}
		}

		if ( $country ) {
			return self::build_shipping_for_country( $cart, $current_amount, $country, $resolved_by );
		}

		$available = self::list_shippable_countries_with_free();
		if ( empty( $available ) ) {
			return null;
		}
		if ( 1 === count( $available ) ) {
			$single = $available[0];
			return self::build_shipping_for_country( $cart, $current_amount, $single['code'], 'single-zone',
				$single['label'], $single['threshold'] );
		}

		return array(
			'needsCountryResolution' => true,
			'currentAmount'          => $current_amount,
			'thresholdMet'           => false,
			'availableCountries'     => $available,
		);
	}

	/**
	 * Resolve the confirmed shipping country from the WooCommerce customer.
	 * Returns uppercase ISO-3166 alpha-2 code or empty string when unknown.
	 *
	 * @return string
	 */
	private static function resolve_confirmed_country() {
		if ( ! function_exists( 'WC' ) || ! WC()->customer ) {
			return '';
		}
		$country = WC()->customer->get_shipping_country();
		if ( empty( $country ) ) {
			$country = WC()->customer->get_billing_country();
		}
		return $country ? strtoupper( $country ) : '';
	}

	/**
	 * Detect the visitor country via WooCommerce's own IP geolocation.
	 * Never throws: failures return empty string.
	 *
	 * @return string
	 */
	private static function geolocate_country() {
		try {
			if ( class_exists( 'WC_Geolocation' ) && method_exists( 'WC_Geolocation', 'geolocate_ip' ) ) {
				$loc = \WC_Geolocation::geolocate_ip();
				if ( is_array( $loc ) && ! empty( $loc['country'] ) ) {
					return strtoupper( $loc['country'] );
				}
			}
		} catch ( \Throwable $e ) {
			// swallow
		}
		return '';
	}

	/**
	 * Build a resolved-country shipping payload.
	 *
	 * Delegates rate calculation to WC itself (WC_Shipping::calculate_shipping), so it works with
	 * any shipping plugin (Flat Rate, Table Rate, Advanced Flat Rate, Weight Based, free_shipping,
	 * coupon-triggered free shipping, etc.) and any zone layout (country/state/continent).
	 *
	 * @param WC_Cart     $cart           Current cart.
	 * @param float       $current_amount Cart subtotal.
	 * @param string      $country_code   Uppercase ISO-3166 alpha-2.
	 * @param string      $resolved_by    How the country was obtained: customer|geoip|single-zone|manual.
	 * @param string|null $label_override Optional pre-resolved country label.
	 * @param float|null  $threshold_override Optional pre-resolved threshold (from mono-zone fast path).
	 * @return array
	 */
	private static function build_shipping_for_country( $cart, $current_amount, $country_code, $resolved_by,
		$label_override = null, $threshold_override = null ) {
		$label     = null !== $label_override ? $label_override : self::resolve_country_label( $country_code );
		$rates     = self::calculate_rates_for_country( $cart, $country_code );
		$threshold = null !== $threshold_override ? (float) $threshold_override
			: self::resolve_threshold_for_country( $country_code );

		$free_available = false;
		$current_cost   = null;

		foreach ( $rates as $rate ) {
			if ( ! $rate || ! method_exists( $rate, 'get_cost' ) ) {
				continue;
			}
			$cost    = (float) $rate->get_cost();
			$id      = method_exists( $rate, 'get_method_id' ) ? $rate->get_method_id() : '';
			$is_free = 'free_shipping' === $id || 0.0 === $cost;

			if ( $is_free ) {
				$free_available = true;
			}
			if ( ! $is_free && ( null === $current_cost || $cost < $current_cost ) ) {
				$current_cost = $cost;
			}
		}

		$payload = array(
			'needsCountryResolution' => false,
			'currentAmount'          => $current_amount,
			'thresholdMet'           => $free_available,
			'destinationCountry'     => $country_code,
			'destinationLabel'       => $label,
			'resolvedBy'             => $resolved_by,
		);

		if ( null !== $current_cost ) {
			$payload['currentShippingCost']    = $current_cost;
			$payload['formattedShippingCost']  = self::format_price( $current_cost );
		}

		if ( null !== $threshold ) {
			$delta                                 = max( 0.0, $threshold - $current_amount );
			$payload['freeShippingThreshold']      = $threshold;
			$payload['delta']                      = $delta;
			$payload['formattedThreshold']         = self::format_price( $threshold );
			$payload['formattedDelta']             = self::format_price( $delta );
			if ( ! $payload['thresholdMet'] && $current_amount >= $threshold ) {
				$payload['thresholdMet'] = true;
			}
		}

		return $payload;
	}

	/**
	 * Ask WC for the shipping rates applicable to this cart assuming a given destination country.
	 * Returns an array of WC_Shipping_Rate (possibly empty). Never throws: failures return [].
	 *
	 * @param WC_Cart $cart Current cart.
	 * @param string  $country_code Uppercase ISO-3166 alpha-2.
	 * @return array
	 */
	private static function calculate_rates_for_country( $cart, $country_code ) {
		try {
			if ( ! function_exists( 'WC' ) || ! WC() || ! method_exists( 'WC', 'shipping' ) || ! WC()->shipping() ) {
				return array();
			}
			if ( ! method_exists( $cart, 'get_shipping_packages' ) ) {
				return array();
			}
			$packages = $cart->get_shipping_packages();
			if ( empty( $packages ) || ! is_array( $packages ) ) {
				return array();
			}
			foreach ( $packages as &$pkg ) {
				if ( ! isset( $pkg['destination'] ) || ! is_array( $pkg['destination'] ) ) {
					$pkg['destination'] = array();
				}
				$pkg['destination']['country']  = $country_code;
				$pkg['destination']['state']    = $pkg['destination']['state']    ?? '';
				$pkg['destination']['postcode'] = $pkg['destination']['postcode'] ?? '';
				$pkg['destination']['city']     = $pkg['destination']['city']     ?? '';
				$pkg['destination']['address']  = $pkg['destination']['address']  ?? '';
			}
			unset( $pkg );
			$calculated = WC()->shipping()->calculate_shipping( $packages );
			$rates = array();
			if ( is_array( $calculated ) ) {
				foreach ( $calculated as $pkg ) {
					if ( ! empty( $pkg['rates'] ) && is_array( $pkg['rates'] ) ) {
						foreach ( $pkg['rates'] as $rate ) {
							$rates[] = $rate;
						}
					}
				}
			}
			return $rates;
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * Look up the lowest free-shipping `min_amount` across zones that cover the given country.
	 * Returns null when no zone with free shipping applies.
	 *
	 * @param string $country_code ISO-3166 alpha-2.
	 * @return float|null
	 */
	private static function resolve_threshold_for_country( $country_code ) {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return null;
		}
		$best = null;
		foreach ( WC_Shipping_Zones::get_zones() as $zone_data ) {
			if ( ! self::zone_covers_country( $zone_data, $country_code ) ) {
				continue;
			}
			$min = self::extract_free_shipping_min_amount( $zone_data );
			if ( null === $min ) {
				continue;
			}
			$best = ( null === $best || $min < $best ) ? $min : $best;
		}
		return $best;
	}

	/**
	 * List countries shippable with free shipping across all zones.
	 * Each entry: { code: "ES", label: "España", threshold: 50.0 }.
	 *
	 * @return array
	 */
	private static function list_shippable_countries_with_free() {
		$countries = array();
		if ( ! function_exists( 'WC' ) || ! WC()->countries || ! class_exists( 'WC_Shipping_Zones' ) ) {
			return $countries;
		}
		$catalog = WC()->countries->get_countries();
		$seen    = array();

		foreach ( WC_Shipping_Zones::get_zones() as $zone_data ) {
			$threshold = self::extract_free_shipping_min_amount( $zone_data );
			if ( null === $threshold ) {
				continue;
			}
			foreach ( self::extract_zone_country_codes( $zone_data ) as $code ) {
				if ( isset( $seen[ $code ] ) && $seen[ $code ] <= $threshold ) {
					continue;
				}
				$seen[ $code ]       = $threshold;
				$countries[ $code ]  = array(
					'code'      => $code,
					'label'     => isset( $catalog[ $code ] ) ? $catalog[ $code ] : $code,
					'threshold' => (float) $threshold,
				);
			}
		}

		return array_values( $countries );
	}

	/**
	 * Extract min_amount from the first enabled free_shipping method in a zone.
	 * Returns null when the zone does not offer free shipping.
	 * Returns 0.0 when free_shipping is enabled without a minimum (always free).
	 *
	 * @param array $zone_data Output of WC_Shipping_Zones::get_zones().
	 * @return float|null
	 */
	private static function extract_free_shipping_min_amount( $zone_data ) {
		if ( empty( $zone_data['shipping_methods'] ) || ! is_array( $zone_data['shipping_methods'] ) ) {
			return null;
		}
		foreach ( $zone_data['shipping_methods'] as $method ) {
			if ( ! $method || ! isset( $method->id ) || 'free_shipping' !== $method->id ) {
				continue;
			}
			if ( method_exists( $method, 'is_enabled' ) && ! $method->is_enabled() ) {
				continue;
			}
			$min_amount = method_exists( $method, 'get_option' ) ? $method->get_option( 'min_amount' ) : null;
			return null !== $min_amount && '' !== $min_amount ? (float) $min_amount : 0.0;
		}
		return null;
	}

	/**
	 * Return true when a zone covers the given country code.
	 * Accepts country, state (format "ES:A"), and continent locations.
	 *
	 * @param array  $zone_data Zone descriptor.
	 * @param string $country_code Uppercase ISO-3166 alpha-2.
	 * @return bool
	 */
	private static function zone_covers_country( $zone_data, $country_code ) {
		return in_array( strtoupper( $country_code ), self::extract_zone_country_codes( $zone_data ), true );
	}

	/**
	 * Extract the ISO-3166 alpha-2 codes covered by a zone.
	 * Supports country, state (expands "ES:A" -> "ES"), and continent (expands to all member countries).
	 *
	 * @param array $zone_data Zone descriptor.
	 * @return array
	 */
	private static function extract_zone_country_codes( $zone_data ) {
		$codes = array();
		if ( empty( $zone_data['zone_locations'] ) || ! is_array( $zone_data['zone_locations'] ) ) {
			return $codes;
		}
		foreach ( $zone_data['zone_locations'] as $loc ) {
			if ( ! $loc || ! isset( $loc->type, $loc->code ) ) {
				continue;
			}
			if ( 'country' === $loc->type ) {
				$codes[] = strtoupper( $loc->code );
			} elseif ( 'state' === $loc->type && false !== strpos( $loc->code, ':' ) ) {
				list( $country_part ) = explode( ':', $loc->code, 2 );
				if ( '' !== $country_part ) {
					$codes[] = strtoupper( $country_part );
				}
			} elseif ( 'continent' === $loc->type ) {
				foreach ( self::expand_continent( $loc->code ) as $cc ) {
					$codes[] = strtoupper( $cc );
				}
			}
		}
		return array_values( array_unique( $codes ) );
	}

	private static function expand_continent( $continent_code ) {
		if ( ! function_exists( 'WC' ) || ! WC()->countries || ! method_exists( WC()->countries, 'get_continents' ) ) {
			return array();
		}
		$continents = WC()->countries->get_continents();
		$code       = strtoupper( $continent_code );
		if ( isset( $continents[ $code ]['countries'] ) && is_array( $continents[ $code ]['countries'] ) ) {
			return $continents[ $code ]['countries'];
		}
		return array();
	}

	/**
	 * Resolve country label via WC()->countries or fall back to the raw code.
	 *
	 * @param string $country_code ISO-3166 alpha-2.
	 * @return string
	 */
	private static function resolve_country_label( $country_code ) {
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$catalog = WC()->countries->get_countries();
			if ( isset( $catalog[ $country_code ] ) ) {
				return $catalog[ $country_code ];
			}
		}
		return $country_code;
	}

	/**
	 * Set cart count cookie (client-readable for initial badge count)
	 */
	private static function set_cart_count_cookie() {
		if ( ! self::ensure_cart() ) {
			return;
		}

		if ( headers_sent() ) {
			return;
		}

		$count  = WC()->cart->get_cart_contents_count();
		$path   = defined( 'COOKIEPATH' ) ? COOKIEPATH : '/';
		$expire = time() + self::COOKIE_TTL;

		$domain = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';

		setcookie( self::COOKIE_NAME, (string) $count, array(
			'expires'  => $expire,
			'path'     => $path,
			'domain'   => $domain,
			'secure'   => is_ssl(),
			'httponly'  => false,
			'samesite' => 'Lax',
		) );
	}

	/**
	 * Sync cart count cookie on page load (covers native WC cart changes).
	 *
	 * When the cart is modified via WooCommerce's own pages (full POST,
	 * not through Neuroon AJAX), the neuroon_cart_count cookie becomes stale.
	 * This hook runs after WC loads the cart from session, updating the cookie.
	 */
	public static function sync_cart_count_cookie() {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}

		if ( null === WC()->cart || headers_sent() ) {
			return;
		}

		$count        = WC()->cart->get_cart_contents_count();
		$cookie_count = isset( $_COOKIE[ self::COOKIE_NAME ] )
			? absint( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) )
			: -1;

		if ( $count !== $cookie_count ) {
			self::set_cart_count_cookie();
		}
	}

	/**
	 * Format a WC price as plain text (decode HTML entities, normalize NBSP).
	 *
	 * @param float $amount Amount to format.
	 * @return string Formatted price string.
	 */
	private static function format_price( $amount ) {
		$raw = html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
		// Normalize non-breaking space (U+00A0) to regular space
		$result = preg_replace( '/\xc2\xa0/', ' ', $raw );
		// preg_replace can return null on failure
		return is_string( $result ) ? $result : $raw;
	}
}
