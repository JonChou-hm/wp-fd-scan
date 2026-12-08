<?php
/**
 * REST API endpoints used by the order screen.
 *
 * @package Mivaq_Order_Screen
 */

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints: list active orders, accept an order, complete an order.
 * All endpoints need a logged-in user with the order screen capability
 * and a valid REST nonce (cookie authentication).
 */
class Mivaq_OS_Rest {

	const REST_NAMESPACE = 'mivaq-os/v1';
	const META_STAGE     = '_mivaq_os_stage';
	const META_BY        = '_mivaq_os_accepted_by';
	const META_AT        = '_mivaq_os_accepted_at';
	const STATS_KEY      = 'mivaq_os_stats';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Order statuses shown on the screen.
	 *
	 * @return string[]
	 */
	public static function active_statuses() {
		$statuses = array( 'processing' );
		if ( mivaq_os_get_setting( 'show_on_hold' ) ) {
			$statuses[] = 'on-hold';
		}
		$statuses = apply_filters( 'mivaq_os_active_statuses', $statuses );
		return array_values( array_filter( array_map( 'sanitize_key', (array) $statuses ) ) );
	}

	/**
	 * Register routes.
	 */
	public static function register_routes() {
		$id_arg = array(
			'id' => array(
				'required'          => true,
				'validate_callback' => static function ( $value ) {
					return is_numeric( $value ) && (int) $value > 0;
				},
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/orders',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_orders' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/layout',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_layout' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
				'args'                => array(
					'layout' => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array( 'standalone', 'website' ),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/orders/(?P<id>\d+)/accept',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'accept_order' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
				'args'                => $id_arg,
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/orders/(?P<id>\d+)/complete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'complete_order' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
				'args'                => $id_arg,
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public static function can_use() {
		return is_user_logged_in() && current_user_can( MIVAQ_OS_CAP );
	}

	/**
	 * GET /orders – active orders, oldest first.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_orders() {
		$orders = wc_get_orders(
			array(
				'type'    => 'shop_order',
				'status'  => self::active_statuses(),
				'limit'   => 100,
				'orderby' => 'date',
				'order'   => 'ASC',
			)
		);

		$settings = mivaq_os_settings();
		$data     = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof WC_Order ) {
				$data[] = self::format_order( $order, $settings );
			}
		}

		$body = array(
			'serverTime'      => time(),
			'settingsVersion' => self::settings_version(),
			'orders'          => $data,
		);
		if ( $settings['show_stats'] ) {
			$body['stats'] = self::stats();
		}

		return self::no_cache( rest_ensure_response( $body ) );
	}

	/**
	 * A short fingerprint of the settings, so open screens can reload after a change.
	 *
	 * @return string
	 */
	public static function settings_version() {
		return substr( md5( (string) wp_json_encode( mivaq_os_settings() ) ), 0, 12 );
	}

	/**
	 * Today's summary (site time zone), cached for one minute.
	 *
	 * @return array
	 */
	private static function stats() {
		$cached = get_transient( self::STATS_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$midnight = ( new DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp();

		$today_ids = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array( 'processing', 'completed', 'on-hold' ),
				'date_created' => '>=' . $midnight,
				'limit'        => -1,
				'return'       => 'ids',
			)
		);

		$completed = wc_get_orders(
			array(
				'type'           => 'shop_order',
				'status'         => array( 'completed' ),
				'date_completed' => '>=' . $midnight,
				'limit'          => 500,
			)
		);

		$prep_total = 0;
		$prep_count = 0;
		foreach ( $completed as $order ) {
			if ( ! $order instanceof WC_Order || ! $order->get_date_completed() ) {
				continue;
			}
			$start = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
			if ( ! $start ) {
				continue;
			}
			$seconds = $order->get_date_completed()->getTimestamp() - $start->getTimestamp();
			if ( $seconds > 0 && $seconds < 6 * HOUR_IN_SECONDS ) {
				$prep_total += $seconds;
				++$prep_count;
			}
		}

		$stats = array(
			'today'      => is_array( $today_ids ) ? count( $today_ids ) : 0,
			'completed'  => count( $completed ),
			'avgMinutes' => $prep_count ? (int) round( $prep_total / $prep_count / 60 ) : 0,
		);

		set_transient( self::STATS_KEY, $stats, MINUTE_IN_SECONDS );
		return $stats;
	}

	/**
	 * POST /layout – remember this user's choice of showing the site header and footer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function save_layout( WP_REST_Request $request ) {
		$layout = 'website' === $request['layout'] ? 'website' : 'standalone';
		update_user_meta( get_current_user_id(), 'mivaq_os_layout', $layout );
		return self::no_cache( rest_ensure_response( array( 'ok' => true ) ) );
	}

	/**
	 * POST /orders/{id}/accept – move a new order to "preparing".
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function accept_order( WP_REST_Request $request ) {
		$order = self::get_active_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		if ( 'preparing' !== $order->get_meta( self::META_STAGE ) ) {
			$user = wp_get_current_user();
			$order->update_meta_data( self::META_STAGE, 'preparing' );
			$order->update_meta_data( self::META_BY, (int) $user->ID );
			$order->update_meta_data( self::META_AT, time() );
			$order->save();
			/* translators: %s: staff member name. */
			$order->add_order_note( sprintf( __( 'Accepted on the order screen by %s.', 'mivaq-order-screen' ), $user->display_name ) );
			delete_transient( self::STATS_KEY );
		}

		return self::no_cache( rest_ensure_response( array( 'ok' => true ) ) );
	}

	/**
	 * POST /orders/{id}/complete – mark an order as completed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function complete_order( WP_REST_Request $request ) {
		$order = self::get_active_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$user = wp_get_current_user();
		/* translators: %s: staff member name. */
		$order->update_status( 'completed', sprintf( __( 'Marked as completed on the order screen by %s.', 'mivaq-order-screen' ), $user->display_name ) );
		delete_transient( self::STATS_KEY );

		return self::no_cache( rest_ensure_response( array( 'ok' => true ) ) );
	}

	/**
	 * Load an order that is currently shown on the screen.
	 *
	 * @param int $order_id Order ID.
	 * @return WC_Order|WP_Error
	 */
	private static function get_active_order( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return new WP_Error( 'mivaq_os_not_found', __( 'Order not found.', 'mivaq-order-screen' ), array( 'status' => 404 ) );
		}

		if ( ! in_array( $order->get_status(), self::active_statuses(), true ) ) {
			return new WP_Error( 'mivaq_os_not_active', __( 'This order was already updated.', 'mivaq-order-screen' ), array( 'status' => 409 ) );
		}

		return $order;
	}

	/**
	 * Convert an order into the data the screen needs (plain text only).
	 *
	 * Fields switched off in the settings are never sent to the browser.
	 *
	 * @param WC_Order $order    Order.
	 * @param array    $settings Plugin settings.
	 * @return array
	 */
	private static function format_order( WC_Order $order, array $settings ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$meta = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $meta_row ) {
				$meta[] = array(
					'key'   => self::plain( $meta_row->display_key ),
					'value' => self::plain( $meta_row->display_value ),
				);
			}
			$image = '';
			if ( $settings['show_images'] ) {
				$product  = $item->get_product();
				$image_id = $product ? (int) $product->get_image_id() : 0;
				$url      = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
				$image    = $url ? esc_url_raw( $url ) : '';
			}
			$items[] = array(
				'name'  => self::plain( $item->get_name() ),
				'qty'   => (int) $item->get_quantity(),
				'meta'  => $meta,
				'image' => $image,
			);
		}

		if ( $order->has_shipping_address() ) {
			$address = $order->get_formatted_shipping_address();
			$name    = trim( $order->get_formatted_shipping_full_name() );
			$phone   = $order->get_shipping_phone();
		} else {
			$address = $order->get_formatted_billing_address();
			$name    = '';
			$phone   = '';
		}

		if ( '' === $name ) {
			$name = trim( $order->get_formatted_billing_full_name() );
		}
		if ( '' === $phone ) {
			$phone = $order->get_billing_phone();
		}

		$date = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();

		$accepted_by_name = '';
		$accepted_by      = (int) $order->get_meta( self::META_BY );
		if ( $accepted_by ) {
			$accepted_user    = get_userdata( $accepted_by );
			$accepted_by_name = $accepted_user ? $accepted_user->display_name : '';
		}

		return array(
			'id'         => $order->get_id(),
			'number'     => self::plain( $order->get_order_number() ),
			'stage'      => 'preparing' === $order->get_meta( self::META_STAGE ) ? 'preparing' : 'new',
			'createdAt'  => $date ? $date->getTimestamp() : time(),
			'acceptedAt' => (int) $order->get_meta( self::META_AT ),
			'acceptedBy' => self::plain( $accepted_by_name ),
			'status'     => $order->get_status(),
			'customer'   => self::plain( $name ),
			'phone'      => $settings['show_phone'] ? self::plain( $phone ) : '',
			'address'    => $settings['show_address'] ? self::plain( preg_replace( '#<br\s*/?>#i', "\n", (string) $address ) ) : '',
			'shipping'   => self::plain( $order->get_shipping_method() ),
			'payment'    => $settings['show_payment'] ? self::plain( $order->get_payment_method_title() ) : '',
			'total'      => self::plain( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ),
			'note'       => $settings['show_note'] ? self::plain( $order->get_customer_note() ) : '',
			'items'      => $items,
		);
	}

	/**
	 * Strip tags and decode entities so the browser only ever receives plain text.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function plain( $value ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );
		$text = str_replace( "\xc2\xa0", ' ', $text );
		return trim( preg_replace( "/[ \t]+/", ' ', $text ) );
	}

	/**
	 * Add no-cache headers to a response.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return WP_REST_Response
	 */
	private static function no_cache( $response ) {
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
		return $response;
	}
}
