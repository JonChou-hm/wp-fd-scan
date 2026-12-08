<?php
/**
 * Data-sharing settings — the single source of truth for what this store sends.
 *
 * Each category starts off. Releases through 2.1.1 pre-selected operational
 * categories in the settings form. Those old values need fresh opt-in.
 *
 * @package Inboxy_WooCommerce_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, validates and persists the merchant's data-sharing choices (product
 * catalog, orders, customers, tracking data) and translates them into the
 * flag names the Inboxy API expects.
 */
class Inboxy_Consent {

	/** Option key holding the whole settings array. */
	const OPTION = 'inboxy_wc_data_sharing';

	/** Limit this connector independently of WooCommerce's user credentials. */
	public static function init() {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'guard_rest_sync' ), 20, 3 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'begin_request' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'end_request' ) );
		add_filter( 'woocommerce_rest_check_permissions', array( __CLASS__, 'allow_record' ), 10, 4 );
	}

	/** Verify the pair only over HTTPS. Never set a WordPress current user. */
	private static function authenticated() {
		if ( ! is_ssl() || ! isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
			return false;
		}
		$key    = sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) );
		$secret = sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_PW'] ) );
		if ( ! preg_match( '/^ck_[a-f0-9]{40}$/D', $key ) || ! preg_match( '/^cs_[a-f0-9]{40}$/D', $secret ) ) {
			return false;
		}
		$access = get_option( Inboxy_WooCommerce::ACCESS );
		return ! empty( $access['hash'] ) && hash_equals( $access['hash'], hash( 'sha256', wc_api_hash( $key ) . ':' . $secret ) );
	}

	/**
	 * Match a single commerce operation to its native WooCommerce controller.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return string Empty for anything outside the merchant's selection.
	 */
	private static function controller( $request ) {
		$route  = untrailingslashit( $request->get_route() );
		$method = $request->get_method();
		if ( self::is_enabled( 'manage_coupons' ) && self::resource( $request, 'coupons', array( 'code', 'discount_type', 'amount', 'description', 'usage_limit', 'usage_limit_per_user', 'date_expires', 'date_expires_gmt', 'minimum_amount', 'maximum_amount', 'product_ids', 'excluded_product_ids', 'product_categories', 'excluded_product_categories', 'email_restrictions', 'individual_use', 'free_shipping', 'exclude_sale_items', 'limit_usage_to_x_items' ) ) ) {
			return 'WC_REST_Coupons_Controller';
		}
		if ( self::is_enabled( 'sync_products' ) && self::is_enabled( 'edit_products' ) ) {
			if ( self::resource( $request, 'products', array( 'name', 'type', 'status', 'regular_price', 'sale_price', 'description', 'short_description', 'sku', 'manage_stock', 'stock_quantity', 'stock_status', 'categories', 'images', 'attributes' ) ) ) {
				return 'WC_REST_Products_Controller';
			}
			if ( 'POST' === $method && '/wc/v3/products/categories' === $route && self::only_fields( $request, array( 'name', 'slug', 'parent', 'description', 'image' ) ) ) {
				return 'WC_REST_Product_Categories_Controller';
			}
		}
		if ( self::is_enabled( 'sync_orders' ) ) {
			if ( 'GET' !== $method && 'refunded' === $request->get_param( 'status' ) && ! self::is_enabled( 'refund_orders' ) ) {
				return '';
			}
			if ( self::is_enabled( 'edit_orders' ) && self::resource( $request, 'orders', array( 'billing', 'shipping', 'line_items', 'shipping_lines', 'fee_lines', 'coupon_lines', 'status', 'payment_method', 'payment_method_title', 'set_paid', 'customer_note', 'meta_data' ) ) && self::order_metadata( $request ) ) {
				return 'WC_REST_Orders_Controller';
			}
			if ( self::is_enabled( 'refund_orders' ) && preg_match( '#^/wc/v3/orders/[0-9]+/refunds$#D', $route ) ) {
				if ( 'GET' === $method ) {
					return 'WC_REST_Order_Refunds_Controller';
				}
				if ( 'POST' === $method && self::only_fields( $request, array( 'amount', 'reason', 'api_refund', 'api_restock', 'line_items' ) ) ) {
					$data = $request->get_json_params();
					if ( isset( $data['api_refund'], $data['amount'] ) && is_bool( $data['api_refund'] ) && is_numeric( $data['amount'] ) && (float) $data['amount'] > 0 && ( ! $data['api_refund'] || self::is_enabled( 'gateway_refunds' ) ) ) {
						return 'WC_REST_Order_Refunds_Controller';
					}
				}
			}
			if ( 'GET' === $method && preg_match( '#^/wc/v3/orders(?:/[0-9]+)?$#D', $route ) ) {
				return 'WC_REST_Orders_Controller';
			}
			if ( 'PUT' === $method && preg_match( '#^/wc/v3/orders/[0-9]+$#D', $route ) && self::only_fields( $request, array( 'status' ) ) && in_array( $request->get_param( 'status' ), array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'failed', 'refunded' ), true ) ) {
				return 'WC_REST_Orders_Controller';
			}
			if ( preg_match( '#^/wc/v3/orders/[0-9]+/notes$#D', $route ) && ( 'GET' === $method || ( 'POST' === $method && self::only_fields( $request, array( 'note', 'customer_note' ) ) ) ) ) {
				return 'WC_REST_Order_Notes_Controller';
			}
		}
		if ( 'GET' !== $method ) {
			return '';
		}
		if ( self::is_enabled( 'sync_products' ) ) {
			if ( preg_match( '#^/wc/v3/products(?:/[0-9]+)?$#D', $route ) ) {
				return 'WC_REST_Products_Controller';
			}
			if ( preg_match( '#^/wc/v3/products/[0-9]+/variations$#D', $route ) ) {
				return 'WC_REST_Product_Variations_Controller';
			}
			if ( '/wc/v3/products/categories' === $route ) {
				return 'WC_REST_Product_Categories_Controller';
			}
		}
		if ( self::is_enabled( 'sync_customers' ) && preg_match( '#^/wc/v3/customers(?:/([0-9]+))?$#D', $route, $matches ) ) {
			if ( isset( $matches[1] ) ) {
				$user = get_userdata( (int) $matches[1] );
				if ( ! $user || array( 'customer' ) !== array_values( $user->roles ) || (int) $request->get_param( 'id' ) !== (int) $matches[1] ) {
					return '';
				}
			} else {
				$request->set_param( 'role', 'customer' );
			}
			return 'WC_REST_Customers_Controller';
		}
		return '';
	}

	/**
	 * Check requested quantities against the remaining units on this order.
	 * The record may have been partially refunded since the automation ran.
	 *
	 * @param WP_REST_Request $request Validated refund creation request.
	 * @return bool
	 */
	private static function valid_refund( $request ) {
		$data  = $request->get_json_params();
		$order = wc_get_order( $request->get_param( 'order_id' ) );
		if ( ! $order || (float) $data['amount'] > (float) $order->get_remaining_refund_amount() ) {
			return false;
		}
		if ( ! isset( $data['line_items'] ) ) {
			return true;
		}
		if ( ! is_array( $data['line_items'] ) || ! $data['line_items'] ) {
			return false;
		}
		$items = $order->get_items();
		$total = 0.0;
		foreach ( $data['line_items'] as $line ) {
			if ( ! is_array( $line ) || ! isset( $line['id'], $line['quantity'], $line['refund_total'] ) || array_diff( array_keys( $line ), array( 'id', 'quantity', 'refund_total' ) ) || ! is_numeric( $line['refund_total'] ) || (float) $line['refund_total'] <= 0 ) {
				return false;
			}
			$id  = $line['id'];
			$qty = $line['quantity'];
			if ( ! is_int( $id ) || ! isset( $items[ $id ] ) || ! is_int( $qty ) || $qty < 1 || $qty > $items[ $id ]->get_quantity() - abs( $order->get_qty_refunded_for_item( $id ) ) ) {
				return false;
			}
			$total += (float) $line['refund_total'];
			unset( $items[ $id ] );
		}
		return wc_format_decimal( $total, wc_get_price_decimals() ) === wc_format_decimal( $data['amount'], wc_get_price_decimals() );
	}

	/**
	 * Restrict writes to the collection or one numeric ID, never batches.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @param string          $name Resource name.
	 * @param array           $fields Accepted JSON fields.
	 * @return bool
	 */
	private static function resource( $request, $name, $fields ) {
		$route = untrailingslashit( $request->get_route() );
		$base  = '/wc/v3/' . $name;
		$item  = preg_match( '#^' . $base . '/[0-9]+$#D', $route );
		switch ( $request->get_method() ) {
			case 'GET':
				return $base === $route || $item;
			case 'POST':
				return $base === $route && self::only_fields( $request, $fields );
			case 'PUT':
				return $item && self::only_fields( $request, $fields );
			case 'DELETE':
				return $item && ! array_diff( array_keys( $request->get_query_params() ), array( 'force' ) ) && ! $request->get_body();
		}
		return false;
	}

	/**
	 * Only the order attribution and tracking fields used by Inboxy.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return bool
	 */
	private static function order_metadata( $request ) {
		if ( 'GET' === $request->get_method() ) {
			return true;
		}
		$data = $request->get_json_params();
		$keys = array( '_tracking_number', '_tracking_carrier', '_tracking_url', '_inboxy_source', '_inboxy_order_number', '_inboxy_conversation_id', 'inboxy_attempt', '_inboxy_attempt' );
		foreach ( (array) ( $data['meta_data'] ?? array() ) as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['key'], $entry['value'] ) || ! is_scalar( $entry['value'] ) || ! in_array( $entry['key'], $keys, true ) || array_diff( array_keys( $entry ), array( 'key', 'value' ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Accept only the named JSON fields for a write. Route IDs come from the URL.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @param array           $fields Allowed fields.
	 * @return bool
	 */
	private static function only_fields( $request, $fields ) {
		$json = $request->get_json_params();
		return is_array( $json ) && $json && ! array_diff( array_keys( $json ), $fields )
			&& ! $request->get_query_params() && ! $request->get_body_params() && ! $request->get_file_params();
	}

	/**
	 * Keep each grant inside its own REST dispatch, including nested requests.
	 *
	 * @var array
	 */
	private static $scopes = array();

	/**
	 * Scope WooCommerce's normal permission checks to this native handler.
	 *
	 * @param mixed           $response Previous response.
	 * @param array           $handler Selected endpoint.
	 * @param WP_REST_Request $request Validated request.
	 * @return mixed
	 */
	public static function begin_request( $response, $handler, $request ) {
		self::$scopes[] = null;
		if ( is_wp_error( $response ) || ! self::authenticated() ) {
			return $response;
		}
		$permission = $handler['permission_callback'] ?? null;
		$controller = self::controller( $request );
		if ( ! $controller || ! is_array( $permission ) || ! is_object( $permission[0] ) || get_class( $permission[0] ) !== $controller ) {
			return self::denied();
		}
		// Earlier Inboxy clients send an unzoned UTC date. WooCommerce reads
		// date_expires_gmt but persists only date_expires on coupon writes.
		if ( 'WC_REST_Coupons_Controller' === $controller && in_array( $request->get_method(), array( 'POST', 'PUT' ), true ) ) {
			$data = $request->get_json_params();
			if ( array_key_exists( 'date_expires_gmt', $data ) && ! array_key_exists( 'date_expires', $data ) ) {
				$utc = $data['date_expires_gmt'];
				$request->set_param( 'date_expires', $utc ? gmdate( 'Y-m-d\TH:i:s\Z', rest_parse_date( $utc, true ) ) : '' );
			}
		}
		if ( 'WC_REST_Order_Refunds_Controller' === $controller && 'POST' === $request->get_method() && ! self::valid_refund( $request ) ) {
			return new WP_Error( 'inboxy_invalid_refund', __( 'Check the remaining refundable amount, order line and quantity.', 'inboxy-for-woocommerce' ), array( 'status' => 400 ) );
		}
		self::$scopes[ count( self::$scopes ) - 1 ] = array( $controller, $request );
		return $response;
	}

	/**
	 * Restore the parent request's permissions.
	 *
	 * @param mixed $response Endpoint response.
	 * @return mixed
	 */
	public static function end_request( $response ) {
		array_pop( self::$scopes );
		return $response;
	}

	/**
	 * WooCommerce checks both the collection and individual records. Grant
	 * only the current operation, without assigning any WordPress capabilities.
	 *
	 * @param bool   $allowed Original decision.
	 * @param string $context WooCommerce operation.
	 * @param int    $id Object being accessed.
	 * @param string $type WooCommerce object type.
	 * @return bool
	 */
	public static function allow_record( $allowed, $context, $id, $type ) {
		$scope = end( self::$scopes );
		if ( ! $scope ) {
			return $allowed;
		}
		list( $controller, $request ) = $scope;
		$types                        = array(
			'WC_REST_Orders_Controller'             => 'shop_order',
			'WC_REST_Order_Notes_Controller'        => 'shop_order',
			'WC_REST_Order_Refunds_Controller'      => 'shop_order_refund',
			'WC_REST_Products_Controller'           => 'product',
			'WC_REST_Product_Categories_Controller' => 'product_cat',
			'WC_REST_Coupons_Controller'            => 'shop_coupon',
		);
		$method                       = $request->get_method();
		if ( 'GET' !== $method ) {
			if ( ( $types[ $controller ] ?? '' ) !== $type ) {
				return false;
			}
			if ( 'POST' === $method ) {
				return 'create' === $context && ! $id;
			}
			$operation = 'PUT' === $method ? 'edit' : 'delete';
			return $operation === $context && $id && (int) $id === (int) $request->get_param( 'id' );
		}
		if ( 'read' !== $context ) {
			return false;
		}
		switch ( $controller ) {
			case 'WC_REST_Order_Refunds_Controller':
			case 'WC_REST_Coupons_Controller':
				return $types[ $controller ] === $type;
			case 'WC_REST_Orders_Controller':
			case 'WC_REST_Order_Notes_Controller':
				return 'shop_order' === $type;
			case 'WC_REST_Products_Controller':
				return 'product' === $type;
			case 'WC_REST_Product_Variations_Controller':
				return in_array( $type, array( 'product', 'product_variation' ), true );
			case 'WC_REST_Product_Categories_Controller':
				return 'product_cat' === $type;
			case 'WC_REST_Customers_Controller':
				if ( 'user' !== $type || ! $id ) {
					return 'user' === $type;
				}
				$user = get_userdata( $id );
				return $user && array( 'customer' ) === array_values( $user->roles );
		}
		return false;
	}

	/** Local policy denial. */
	private static function denied() {
		return new WP_Error( 'inboxy_sharing_disabled', __( 'Sharing this record with Inboxy is disabled.', 'inboxy-for-woocommerce' ), array( 'status' => 403 ) );
	}

	/**
	 * Default deny, including settings, users, batch operations and other plugins.
	 *
	 * @param mixed           $result Previous result.
	 * @param WP_REST_Server  $server REST server.
	 * @param WP_REST_Request $request Current request.
	 * @return mixed
	 */
	public static function guard_rest_sync( $result, $server, $request ) {
		if ( is_wp_error( $result ) || ! self::authenticated() ) {
			return $result;
		}
		$route = untrailingslashit( $request->get_route() );
		if ( 'GET' === $request->get_method() && '/wc/v3/orders' === $route && '1' === (string) $request->get_param( 'per_page' ) && ! self::is_enabled( 'sync_orders' ) ) {
			return new WP_REST_Response( array() );
		}
		// WordPress populates URL parameters only after pre-dispatch.
		if ( 'GET' === $request->get_method() && self::is_enabled( 'sync_customers' ) && preg_match( '#^/wc/v3/customers/[0-9]+$#D', $route ) ) {
			return $result;
		}
		if ( self::controller( $request ) ) {
			return $result;
		}
		return self::denied();
	}

	/**
	 * Settings offered to the merchant.
	 */
	private static function schema() {
		return array(
			'sync_products'       => array(
				'default' => false,
				'api_key' => 'syncProducts',
				'label'   => __( 'Product catalog', 'inboxy-for-woocommerce' ),
				'desc'    => __( 'Product names, descriptions, prices, stock levels and images. Required for the AI agent to answer questions about what you sell.', 'inboxy-for-woocommerce' ),
			),
			'sync_orders'         => array(
				'default' => false,
				'api_key' => 'syncOrders',
				'label'   => __( 'Orders', 'inboxy-for-woocommerce' ),
				'desc'    => __( 'Order contents, totals, status and the billing details attached to each order. Required for order-status questions and order confirmations.', 'inboxy-for-woocommerce' ),
			),
			'sync_customers'      => array(
				'default' => false,
				'api_key' => 'syncCustomers',
				'label'   => __( 'Customer records', 'inboxy-for-woocommerce' ),
				'desc'    => __( 'Names, email addresses, phone numbers and billing/shipping addresses — both from scheduled syncs and from live customer webhooks. Turning this off stops both.', 'inboxy-for-woocommerce' ),
			),
			'edit_orders'         => array(
				'default' => false,
				'api_key' => null,
				'label'   => __( 'Manage orders', 'inboxy-for-woocommerce' ),
				'desc'    => __( 'Requires Orders. Create, edit or delete orders, including items, addresses, shipping, fees and payment details.', 'inboxy-for-woocommerce' ),
			),
			'refund_orders'       => array(
				'default' => false,
				'api_key' => null,
				'label'   => __( 'Record refunds', 'inboxy-for-woocommerce' ),
				'desc'    => __( 'Requires Orders. Record full or partial refunds, including individual items, and optionally restock them.', 'inboxy-for-woocommerce' ),
			),
			'gateway_refunds'     => array(
				'default' => false,
				'api_key' => null,
				'label'   => __( 'Refund through the payment gateway', 'inboxy-for-woocommerce' ),
				'desc'    => __( 'Requires Orders and Record refunds. Allow actual payments to be returned through a supported gateway when explicitly requested.', 'inboxy-for-woocommerce' ),
			),
			'edit_products'       => array(
				'default' => false,
				'api_key' => null,
				'label'   => __( 'Manage products', 'inboxy-for-woocommerce' ),
				'desc'    => __( 'Requires Product catalog. Create, edit or delete products, change prices and stock, and create categories.', 'inboxy-for-woocommerce' ),
			),
			'manage_coupons'      => array(
				'default' => false,
				'api_key' => null,
				'label'   => __( 'Manage coupons', 'inboxy-for-woocommerce' ),
				'desc'    => __( 'Read, create, edit and delete WooCommerce discount coupons.', 'inboxy-for-woocommerce' ),
			),
			'share_versions'      => array(
				'default' => false,
				'api_key' => null,
				'label'   => __( 'Support diagnostics', 'inboxy-for-woocommerce' ),
				'desc'    => __( 'Share this site URL and the WordPress, WooCommerce and Inboxy plugin versions with Inboxy support after connecting, after updates and once a day.', 'inboxy-for-woocommerce' ),
			),
			'share_tracking_data' => array(
				'default' => false,
				'api_key' => null, // Plugin-side only; never leaves as a flag.
				'label'   => __( 'Shopper IP address and browser', 'inboxy-for-woocommerce' ),
				'desc'    => __( 'Attached to abandoned-cart consent records as proof of when and where consent was given. Off by default — it is evidence, not something the product needs to work.', 'inboxy-for-woocommerce' ),
			),
		);
	}

	/** Public schema accessor for the admin page. */
	public static function get_schema() {
		return self::schema();
	}

	/**
	 * Current settings, defaults filled in for anything never saved.
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$out = array();
		foreach ( self::schema() as $key => $spec ) {
			// A preselected box saved on 2.1.1 did not record an opt-in.
			if ( null !== $spec['api_key'] && empty( $stored['explicit_sync_opt_in'] ) ) {
				$out[ $key ] = false;
				continue;
			}
			$out[ $key ] = array_key_exists( $key, $stored )
				? (bool) $stored[ $key ]
				: (bool) $spec['default'];
		}
		return $out;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Schema key from self::schema(), e.g. 'sync_orders'.
	 */
	public static function is_enabled( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : false;
	}

	/**
	 * Persist a settings array. Unknown keys are dropped rather than stored —
	 * a settings blob that accepts arbitrary input is a place for bugs to hide.
	 *
	 * @param array $input Raw settings submission, keyed like self::schema(); any key not in the schema is silently discarded.
	 * @return array The settings actually saved, i.e. $input reduced to known keys and cast to bool.
	 */
	public static function save( $input ) {
		$clean = array();
		foreach ( self::schema() as $key => $spec ) {
			$clean[ $key ] = ! empty( $input[ $key ] );
		}
		update_option( self::OPTION, array_merge( $clean, array( 'explicit_sync_opt_in' => true ) ) );
		return $clean;
	}

	/**
	 * The sync flags in the shape the Inboxy API expects.
	 *
	 * Sent EXPLICITLY on every connect and every save. The API preserves a
	 * stored value when a flag is omitted, but relying on that would mean the
	 * merchant's choice depends on an absence — and this plugin used to re-POST
	 * its config on reconnect without the flags at all, which is exactly how a
	 * merchant-set `false` used to get erased.
	 */
	public static function api_flags() {
		$all   = self::all();
		$flags = array();
		foreach ( self::schema() as $key => $spec ) {
			if ( null !== $spec['api_key'] ) {
				$flags[ $spec['api_key'] ] = $all[ $key ];
			}
		}
		return $flags;
	}
}
