<?php
/**
 * Internal REST endpoints for the till screen.
 *
 * These are not the public WooCommerce REST API: they ride on the logged in
 * session plus a nonce, so no API keys ever leave the server.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint registration.
 */
class CounterPOS_REST {

	const NS = 'counter-pos/v1';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'no_cache' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'no_cache_headers' ), 10, 3 );
	}

	/**
	 * Whether a request is one of ours, the Pro add-on's included.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function ours( $request ) {
		return $request instanceof WP_REST_Request && 0 === strpos( ltrim( $request->get_route(), '/' ), self::NS );
	}

	/**
	 * Keep page caches away from the till.
	 *
	 * Everything here is live: an open till, a count in progress, today's
	 * takings. LiteSpeed Cache stores logged-in REST answers privately by
	 * default, so without this the day close kept saying the till was closed
	 * right after it had been opened. Found on a test shop, not in theory.
	 *
	 * @param mixed           $result  Short-circuit result, passed through.
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function no_cache( $result, $server, $request ) {
		if ( self::ours( $request ) ) {
			do_action( 'litespeed_control_set_nocache', 'Tillbon live data' );
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
		return $result;
	}

	/**
	 * The same, as headers, for caches that only listen to those.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_REST_Response
	 */
	public static function no_cache_headers( $response, $server, $request ) {
		if ( self::ours( $request ) && $response instanceof WP_REST_Response ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
			$response->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		}
		return $response;
	}

	/**
	 * Only a logged in till operator gets through.
	 *
	 * @return true|WP_Error
	 */
	public static function guard() {
		if ( counterpos_can_use() ) {
			return true;
		}
		return new WP_Error( 'counterpos_forbidden', __( 'You are not allowed to use the till.', 'tillbon' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * For changing the books afterwards: shop managers only, not every
	 * cashier who may use the till.
	 *
	 * @return true|WP_Error
	 */
	public static function manager_guard() {
		$mag = self::guard();
		if ( is_wp_error( $mag ) ) {
			return $mag;
		}
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		return new WP_Error( 'counterpos_forbidden', __( 'Only a shop manager can change or remove a day close.', 'tillbon' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * The same, for the parts that come with a subscription.
	 *
	 * Server side is where this has to be decided. Hiding a button is for the
	 * look of the thing; this is what actually holds.
	 *
	 * @return true|WP_Error
	 */
	public static function pro_guard() {
		$mag = self::guard();
		if ( is_wp_error( $mag ) ) {
			return $mag;
		}

		if ( counterpos_is_pro() ) {
			return true;
		}

		return new WP_Error(
			'counterpos_not_pro',
			__( 'This is one of the extras that come with a subscription. The till itself carries on as normal.', 'tillbon' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Register the routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/lookup',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'lookup' ),
				'args'                => array(
					'code' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/customers',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'customers' ),
				'args'                => array(
					'q' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/customers/new',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => function ( $request ) {
					$body   = $request->get_json_params();
					$result = CounterPOS_Order::create_customer(
						isset( $body['first_name'] ) ? (string) $body['first_name'] : '',
						isset( $body['last_name'] ) ? (string) $body['last_name'] : '',
						isset( $body['email'] ) ? (string) $body['email'] : '',
						! empty( $body['welcome'] )
					);
					return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 201 );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/card-link',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'card_link' ),
			)
		);

		register_rest_route(
			self::NS,
			'/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'search' ),
				'args'                => array(
					'q' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/order',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'order' ),
			)
		);

		register_rest_route(
			self::NS,
			'/orders',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'orders' ),
			)
		);

		register_rest_route(
			self::NS,
			'/orders/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( __CLASS__, 'guard' ),
					'callback'            => array( __CLASS__, 'order_detail' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( __CLASS__, 'guard' ),
					'callback'            => array( __CLASS__, 'order_update' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/orders/(?P<id>\d+)/refund',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'order_refund' ),
			)
		);

		register_rest_route(
			self::NS,
			'/returns/find',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => function ( $request ) {
					return new WP_REST_Response( CounterPOS_Order::find_for_return( (string) $request->get_param( 'code' ) ), 200 );
				},
				'args'                => array(
					'code' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/parked',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( __CLASS__, 'guard' ),
					'callback'            => function () {
						return new WP_REST_Response( array( 'parked' => CounterPOS_Parked::listing() ), 200 );
					},
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( __CLASS__, 'guard' ),
					'callback'            => function ( $request ) {
						$body   = $request->get_json_params();
						$result = CounterPOS_Parked::add( is_array( $body ) ? $body : array() );
						return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 201 );
					},
				),
			)
		);

		register_rest_route(
			self::NS,
			'/parked/(?P<id>[a-z0-9]+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => function ( $request ) {
					$result = CounterPOS_Parked::take( (string) $request['id'] );
					return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/shift/(?P<id>\d+)/mail',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'manager_guard' ),
				'callback'            => function ( $request ) {
					$result = CounterPOS_Report_Mail::send( (int) $request['id'] );
					return is_wp_error( $result ) ? $result : new WP_REST_Response( array( 'sent' => $result ), 200 );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/shift',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( __CLASS__, 'guard' ),
					'callback'            => function () {
						$open = CounterPOS_Shift::current();
						return new WP_REST_Response(
							array( 'shift' => $open ? CounterPOS_Shift::figures( $open->id ) : null ),
							200
						);
					},
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( __CLASS__, 'guard' ),
					'callback'            => function ( $request ) {
						$body = $request->get_json_params();
						$id   = CounterPOS_Shift::open( isset( $body['float'] ) ? (float) $body['float'] : 0 );
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						return new WP_REST_Response( array( 'id' => $id ), 201 );
					},
				),
			)
		);

		register_rest_route(
			self::NS,
			'/shift/close',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => function ( $request ) {
					$open = CounterPOS_Shift::current();
					if ( ! $open ) {
						return new WP_Error( 'counterpos_no_shift', __( 'The till is not open.', 'tillbon' ), array( 'status' => 400 ) );
					}
					$body   = $request->get_json_params();
					$result = CounterPOS_Shift::close(
						$open->id,
						isset( $body['counted'] ) ? (float) $body['counted'] : 0,
						isset( $body['note'] ) ? (string) $body['note'] : ''
					);
					if ( is_wp_error( $result ) ) {
						return $result;
					}
					return new WP_REST_Response( $result, 200 );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/shift/history',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => function () {
					return new WP_REST_Response( array( 'shifts' => CounterPOS_Shift::history( 30 ) ), 200 );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/shift/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( __CLASS__, 'guard' ),
					'callback'            => function ( $request ) {
						$result = CounterPOS_Shift::figures( (int) $request['id'] );
						return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
					},
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'permission_callback' => array( __CLASS__, 'manager_guard' ),
					'callback'            => function ( $request ) {
						$body   = $request->get_json_params();
						$result = CounterPOS_Shift::update(
							(int) $request['id'],
							isset( $body['float'] ) ? (float) $body['float'] : 0,
							isset( $body['counted'] ) && '' !== $body['counted'] && null !== $body['counted'] ? (float) $body['counted'] : null,
							isset( $body['note'] ) ? (string) $body['note'] : ''
						);
						return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
					},
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'permission_callback' => array( __CLASS__, 'manager_guard' ),
					'callback'            => function ( $request ) {
						$result = CounterPOS_Shift::delete( (int) $request['id'] );
						return is_wp_error( $result ) ? $result : new WP_REST_Response( array( 'deleted' => true ), 200 );
					},
				),
			)
		);

		register_rest_route(
			self::NS,
			'/catalogue',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => function ( $request ) {
					return new WP_REST_Response( CounterPOS_Catalogue::page( (int) $request->get_param( 'page' ) ), 200 );
				},
				'args'                => array(
					'page' => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/diag',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'diag' ),
			)
		);

		register_rest_route(
			self::NS,
			'/scanner-settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'scanner_settings' ),
			)
		);

		register_rest_route(
			self::NS,
			'/reports/(?P<kind>out-of-stock|low-stock)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'report' ),
			)
		);

		register_rest_route(
			self::NS,
			'/attach',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'guard' ),
				'callback'            => array( __CLASS__, 'attach' ),
			)
		);
	}

	/**
	 * Resolve one scanned code.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function lookup( $request ) {
		$code = CounterPOS_Lookup::clean( $request->get_param( 'code' ) );

		// A card prefix settles it in one go; otherwise an article is the far
		// more common case, so that is tried first and the card second.
		$prefix = (string) CounterPOS_Settings::get( 'card_prefix' );
		$kaart  = ( '' !== $prefix && 0 === stripos( $code, $prefix ) );

		if ( $kaart ) {
			$customer = CounterPOS_Lookup::find_customer( $code );
			return new WP_REST_Response(
				array(
					'found'    => (bool) $customer,
					'type'     => $customer ? 'customer' : 'none',
					'code'     => $code,
					'customer' => $customer,
				),
				200
			);
		}

		// The barcode on one of our own receipts: someone is bringing goods back.
		$bon = CounterPOS_Receipt::order_from_code( $code );
		if ( $bon ) {
			return new WP_REST_Response(
				array(
					'found' => true,
					'type'  => 'receipt',
					'code'  => $code,
					'order' => $bon,
				),
				200
			);
		}

		$product = CounterPOS_Lookup::find( $code );

		if ( ! $product ) {
			$customer = CounterPOS_Lookup::find_customer( $code );
			if ( $customer ) {
				return new WP_REST_Response(
					array(
						'found'    => true,
						'type'     => 'customer',
						'code'     => $code,
						'customer' => $customer,
					),
					200
				);
			}

			return new WP_REST_Response(
				array(
					'found' => false,
					'type'  => 'none',
					'code'  => $code,
				),
				200
			);
		}

		if ( ! $product->is_purchasable() ) {
			return new WP_REST_Response(
				array(
					'found'   => false,
					'type'    => 'none',
					'code'    => $code,
					'message' => __( 'Found, but this product cannot be sold as it stands (no price?).', 'tillbon' ),
				),
				200
			);
		}

		return new WP_REST_Response(
			array(
				'found'   => true,
				'type'    => 'product',
				'code'    => $code,
				'product' => CounterPOS_Lookup::to_line( $product ),
			),
			200
		);
	}

	/**
	 * Search customers for the till.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function customers( $request ) {
		return new WP_REST_Response(
			array( 'results' => CounterPOS_Lookup::search_customers( $request->get_param( 'q' ) ) ),
			200
		);
	}

	/**
	 * Hand a loyalty card to a customer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function card_link( $request ) {
		$body   = $request->get_json_params();
		$result = CounterPOS_Order::link_card(
			isset( $body['user_id'] ) ? absint( $body['user_id'] ) : 0,
			isset( $body['code'] ) ? (string) $body['code'] : ''
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'ok'       => true,
				'customer' => CounterPOS_Lookup::customer_line( absint( $body['user_id'] ) ),
			),
			200
		);
	}

	/**
	 * Free text search.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function search( $request ) {
		return new WP_REST_Response(
			array( 'results' => CounterPOS_Lookup::search( $request->get_param( 'q' ) ) ),
			200
		);
	}

	/**
	 * Book the sale.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order( $request ) {
		$body     = $request->get_json_params();
		$items    = isset( $body['items'] ) && is_array( $body['items'] ) ? $body['items'] : array();
		$discount = isset( $body['discount'] ) ? (float) $body['discount'] : 0.0;
		$note     = isset( $body['note'] ) ? (string) $body['note'] : '';
		$customer = isset( $body['customer'] ) && is_array( $body['customer'] ) ? $body['customer'] : array();
		$soort    = isset( $body['discount_type'] ) && 'percent' === $body['discount_type'] ? 'percent' : 'amount';
		$betaling = isset( $body['payment'] ) ? sanitize_text_field( (string) $body['payment'] ) : '';

		$extra    = isset( $body['extra'] ) && is_array( $body['extra'] ) ? $body['extra'] : array();

		$order = CounterPOS_Order::create( $items, $discount, $note, $customer, $soort, $betaling, $extra );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$naam = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		return new WP_REST_Response(
			array(
				'id'      => $order->get_id(),
				'number'  => $order->get_order_number(),
				'total'   => (float) $order->get_total(),
				'status'  => $order->get_status(),
				'buyer'   => '' !== $naam ? $naam : '',
				'receipt' => CounterPOS_Receipt::url( $order->get_id() ),
				'edit'    => $order->get_edit_order_url(),
			),
			201
		);
	}

	/**
	 * Recent till sales plus today's figures, for the start screen.
	 *
	 * @return WP_REST_Response
	 */
	public static function orders() {
		return new WP_REST_Response(
			array(
				'orders' => CounterPOS_Order::recent( 20 ),
				'today'  => CounterPOS_Order::today(),
			),
			200
		);
	}

	/**
	 * One sale, with its lines, ready to be reopened.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order_detail( $request ) {
		$detail = CounterPOS_Order::detail( (int) $request['id'] );
		if ( is_wp_error( $detail ) ) {
			return $detail;
		}
		return new WP_REST_Response( $detail, 200 );
	}

	/**
	 * Save a changed sale.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order_update( $request ) {
		$body  = $request->get_json_params();
		$order = CounterPOS_Order::update(
			(int) $request['id'],
			isset( $body['items'] ) && is_array( $body['items'] ) ? $body['items'] : array(),
			isset( $body['discount'] ) ? (float) $body['discount'] : 0.0,
			isset( $body['note'] ) ? (string) $body['note'] : '',
			isset( $body['discount_type'] ) && 'percent' === $body['discount_type'] ? 'percent' : 'amount'
		);

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$naam = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		return new WP_REST_Response(
			array(
				'id'      => $order->get_id(),
				'number'  => $order->get_order_number(),
				'total'   => (float) $order->get_total(),
				'status'  => $order->get_status(),
				'buyer'   => $naam,
				'receipt' => CounterPOS_Receipt::url( $order->get_id() ),
				'edit'    => $order->get_edit_order_url(),
			),
			200
		);
	}

	/**
	 * Take goods back.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order_refund( $request ) {
		$body   = $request->get_json_params();
		$refund = CounterPOS_Order::refund(
			(int) $request['id'],
			isset( $body['lines'] ) && is_array( $body['lines'] ) ? $body['lines'] : array(),
			isset( $body['reason'] ) ? (string) $body['reason'] : '',
			! isset( $body['restock'] ) || (bool) $body['restock']
		);

		if ( is_wp_error( $refund ) ) {
			return $refund;
		}

		$order = wc_get_order( (int) $request['id'] );

		return new WP_REST_Response(
			array(
				'id'       => $refund->get_id(),
				'amount'   => (float) $refund->get_amount(),
				'order'    => $order ? $order->get_order_number() : '',
				'refunded' => $order ? (float) $order->get_total_refunded() : 0,
				'edit'     => $order ? $order->get_edit_order_url() : '',
			),
			201
		);
	}


	/**
	 * Support diagnostics: what the plugin sees of its own surroundings.
	 *
	 * Mostly there to answer "why is the interface not in my language", which
	 * is nearly always a translation file that WordPress is not picking up.
	 *
	 * @return WP_REST_Response
	 */
	public static function diag() {
		$locale = determine_locale();
		$eigen  = COUNTERPOS_DIR . 'languages/tillbon-' . $locale;
		$globaal = WP_LANG_DIR . '/plugins/tillbon-' . $locale;

		$voor = is_textdomain_loaded( 'tillbon' );
		$weer = load_plugin_textdomain( 'tillbon', false, dirname( plugin_basename( COUNTERPOS_FILE ) ) . '/languages' );

		return new WP_REST_Response(
			array(
				'version'            => COUNTERPOS_VERSION,
				'locale'             => $locale,
				'site_locale'        => get_locale(),
				'user_locale'        => get_user_locale(),
				'plugin_locale'      => apply_filters( 'plugin_locale', $locale, 'tillbon' ),
				'textdomain_before'  => $voor,
				'reload_returned'    => $weer,
				'textdomain_after'   => is_textdomain_loaded( 'tillbon' ),
				'sample_source'      => 'Till',
				'sample_translated'  => __( 'Till', 'tillbon' ),
				'file_plugin_mo'     => $eigen . '.mo',
				'file_plugin_mo_ok'  => is_readable( $eigen . '.mo' ),
				'file_plugin_php'    => $eigen . '.l10n.php',
				'file_plugin_php_ok' => is_readable( $eigen . '.l10n.php' ),
				'file_global_mo_ok'  => is_readable( $globaal . '.mo' ),
				'file_global_php_ok' => is_readable( $globaal . '.l10n.php' ),
				'mofile_filtered'    => apply_filters( 'load_textdomain_mofile', $eigen . '.mo', 'tillbon' ),
				'init_hook'          => has_action( 'init', 'counterpos_textdomain' ),
				'did_init'           => did_action( 'init' ),
			),
			200
		);
	}

	/**
	 * Save what the scanner test screen worked out.
	 *
	 * Only the two numbers that screen can reason about, so a tampered request
	 * cannot reach the rest of the settings through this door.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function scanner_settings( $request ) {
		$alles = CounterPOS_Settings::all();

		$gap = $request->get_param( 'gap' );
		if ( null !== $gap ) {
			$alles['scan_gap'] = max( 20, min( 2000, absint( $gap ) ) );
		}

		$chunk = $request->get_param( 'chunk' );
		if ( null !== $chunk ) {
			$alles['chunk_length'] = max( 0, min( 32, absint( $chunk ) ) );
		}

		update_option( CounterPOS_Settings::OPTION, $alles );

		return new WP_REST_Response(
			array(
				'gap'   => (int) $alles['scan_gap'],
				'chunk' => (int) $alles['chunk_length'],
			),
			200
		);
	}

	/**
	 * One of the stock reports.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function report( $request ) {
		$soort = (string) $request->get_param( 'kind' );
		$csv   = 'csv' === $request->get_param( 'format' );

		$rijen = 'low-stock' === $soort
			? CounterPOS_Reports::low_stock()
			: CounterPOS_Reports::out_of_stock();

		$antwoord = array(
			'rows'    => $rijen,
			'count'   => count( $rijen ),
			'managed' => $rijen ? null : CounterPOS_Reports::managed_count(),
		);

		if ( $csv ) {
			$antwoord['csv'] = CounterPOS_Reports::csv( $rijen );
		}

		return new WP_REST_Response( $antwoord, 200 );
	}


	/**
	 * Attach a scanned code to a product.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function attach( $request ) {
		$body   = $request->get_json_params();
		$result = CounterPOS_Order::attach_barcode(
			isset( $body['id'] ) ? absint( $body['id'] ) : 0,
			isset( $body['code'] ) ? (string) $body['code'] : ''
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$product = wc_get_product( absint( $body['id'] ) );
		return new WP_REST_Response(
			array(
				'ok'      => true,
				'product' => CounterPOS_Lookup::to_line( $product ),
			),
			200
		);
	}
}
