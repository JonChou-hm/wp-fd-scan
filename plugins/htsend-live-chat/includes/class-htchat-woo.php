<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets the HTchat inbox look up WooCommerce customers, orders and products.
 * Requests are signed by HTchat with HMAC-SHA256 keyed by sha256(site token),
 * so only the HTchat business this site is connected to can read them.
 * Read-only: nothing in the store is changed.
 */
class HTchat_Woo {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		// Tell HTchat promptly that orders changed; HTchat then pulls only the changes.
		add_action( 'woocommerce_new_order', array( __CLASS__, 'notify_changed' ) );
		add_action( 'woocommerce_update_order', array( __CLASS__, 'notify_changed' ) );
		add_action( 'woocommerce_trash_order', array( __CLASS__, 'notify_changed' ) );
		add_action( 'woocommerce_before_delete_order', array( __CLASS__, 'notify_deleted' ) );
		add_action( 'shutdown', array( __CLASS__, 'flush_notice' ) );
		// Hourly outbound backfill: works even when a firewall blocks HTchat from calling this site.
		add_action( 'htchat_woo_push', array( __CLASS__, 'push_backfill' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	private static $pending = false;
	private static $deleted = array();
	private static $changed = array();

	public static function schedule() {
		if ( function_exists( 'wc_get_orders' ) && HTchat_Settings::get_token() && ! wp_next_scheduled( 'htchat_woo_push' ) ) {
			wp_schedule_event( time() + 60, 'hourly', 'htchat_woo_push' );
		}
	}

	public static function notify_changed( $order_id = 0 ) {
		self::$pending = true;
		if ( $order_id ) {
			self::$changed[] = (int) $order_id;
		}
	}

	/** Sends orders to HTchat; returns true when HTchat saved them. */
	private static function push( $orders, $deleted, $blocking ) {
		$token = HTchat_Settings::get_token();
		if ( ! $token ) {
			return false;
		}
		$res = wp_remote_post(
			HTchat_API::app_url( '/api/public/wp/woo-push' ),
			array(
				'blocking' => $blocking,
				'timeout'  => $blocking ? 20 : 3,
				'headers'  => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( array( 'orders' => $orders, 'deleted' => $deleted ) ),
			)
		);
		return $blocking && ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res );
	}

	/** Pushes up to 500 orders changed since the last successful push, oldest first. */
	public static function push_backfill() {
		if ( 'woocommerce' !== HTchat_Stores::platform() ) {
			return;
		}
		$since = (int) get_option( 'htchat_woo_push_cursor', 0 );
		for ( $page = 1; $page <= 10; $page++ ) {
			$res = self::orders( $since, $page );
			if ( empty( $res['orders'] ) ) {
				break;
			}
			if ( ! self::push( $res['orders'], array(), true ) ) {
				return; // Retry from the same cursor next hour.
			}
			$last = end( $res['orders'] );
			if ( ! empty( $last['date_modified'] ) ) {
				update_option( 'htchat_woo_push_cursor', max( $since, strtotime( $last['date_modified'] ) - 120 ), false );
			}
			if ( $page >= $res['pages'] ) {
				break;
			}
		}
	}

	public static function notify_deleted( $order_id = 0 ) {
		self::$pending   = true;
		self::$deleted[] = (int) $order_id;
	}

	/** One non-blocking ping per request, never slowing checkout. */
	public static function flush_notice() {
		if ( ! self::$pending ) {
			return;
		}
		$token = HTchat_Settings::get_token();
		if ( ! $token ) {
			return;
		}
		$ids = array_slice( array_diff( array_unique( self::$changed ), self::$deleted ), 0, 20 );
		if ( $ids && function_exists( 'wc_get_order' ) ) {
			$orders = array();
			foreach ( $ids as $id ) {
				$o = wc_get_order( $id );
				if ( $o && is_a( $o, 'WC_Order' ) ) {
					$orders[] = self::order_row( $o );
				}
			}
			self::push( $orders, array_values( array_unique( self::$deleted ) ), false );
		}
		wp_remote_post(
			HTchat_API::app_url( '/api/public/wp/woo-changed' ),
			array(
				'blocking' => false,
				'timeout'  => 2,
				'headers'  => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( array( 'deleted' => array_values( array_unique( self::$deleted ) ) ) ),
			)
		);
	}

	public static function routes() {
		register_rest_route(
			'htchat/v1',
			'/woo',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => array( __CLASS__, 'verify' ),
			)
		);
	}

	public static function verify( $request ) {
		$token = HTchat_Settings::get_token();
		if ( ! $token ) {
			return new WP_Error( 'htchat_not_connected', 'Not connected', array( 'status' => 401 ) );
		}
		$ts  = (int) $request->get_header( 'x_htchat_timestamp' );
		$sig = (string) $request->get_header( 'x_htchat_signature' );
		if ( ! $ts || abs( time() - $ts ) > 300 || ! $sig ) {
			return new WP_Error( 'htchat_bad_signature', 'Bad signature', array( 'status' => 401 ) );
		}
		$expected = hash_hmac( 'sha256', $ts . "\n" . $request->get_body(), hash( 'sha256', $token ) );
		if ( ! hash_equals( $expected, $sig ) ) {
			return new WP_Error( 'htchat_bad_signature', 'Bad signature', array( 'status' => 401 ) );
		}
		return true;
	}

	public static function handle( $request ) {
		$platform = HTchat_Stores::platform();
		if ( '' === $platform ) {
			return rest_ensure_response( array( 'woocommerce' => false ) );
		}
		$p      = $request->get_json_params();
		$action = isset( $p['action'] ) ? (string) $p['action'] : '';
		$email  = isset( $p['email'] ) ? sanitize_email( $p['email'] ) : '';
		$since  = isset( $p['since'] ) ? (int) $p['since'] : 0;
		$page   = isset( $p['page'] ) ? max( 1, (int) $p['page'] ) : 1;
		$q      = isset( $p['q'] ) ? sanitize_text_field( $p['q'] ) : '';
		try {
			if ( 'surecart' === $platform || 'easycart' === $platform ) {
				$pre = 'surecart' === $platform ? 'sc_' : 'ec_';
				if ( 'customer' === $action ) {
					return rest_ensure_response( call_user_func( array( 'HTchat_Stores', $pre . 'customer' ), $email ) );
				}
				if ( 'orders' === $action ) {
					return rest_ensure_response( call_user_func( array( 'HTchat_Stores', $pre . 'orders' ), $since, $page ) );
				}
				if ( 'products' === $action ) {
					return rest_ensure_response( call_user_func( array( 'HTchat_Stores', $pre . 'products' ), $q ) );
				}
			} else {
				if ( 'customer' === $action ) {
					return rest_ensure_response( self::customer( $email ) );
				}
				if ( 'orders' === $action ) {
					return rest_ensure_response( self::orders( $since, $page ) );
				}
				if ( 'products' === $action ) {
					return rest_ensure_response( self::products( $q ) );
				}
			}
		} catch ( \Throwable $e ) {
			return new WP_Error( 'htchat_woo_error', 'Store lookup failed', array( 'status' => 500 ) );
		}
		return new WP_Error( 'htchat_bad_action', 'Unknown action', array( 'status' => 400 ) );
	}

	private static function money( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	private static function customer( $email ) {
		$out = array( 'woocommerce' => true, 'currency' => get_woocommerce_currency(), 'customer' => null, 'orders' => array() );
		if ( ! $email || ! is_email( $email ) ) {
			return $out;
		}
		$user = get_user_by( 'email', $email );
		$args = array( 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order' );
		$ids  = wc_get_orders( array_merge( $args, array( 'billing_email' => $email, 'return' => 'ids' ) ) );
		if ( $user ) {
			$ids = array_merge( $ids, wc_get_orders( array_merge( $args, array( 'customer_id' => $user->ID, 'return' => 'ids' ) ) ) );
		}
		$ids = array_slice( array_unique( array_map( 'intval', $ids ) ), 0, 20 );
		rsort( $ids );

		$spent = 0.0;
		$first = null;
		foreach ( $ids as $id ) {
			$o = wc_get_order( $id );
			if ( ! $o ) {
				continue;
			}
			$items = array();
			foreach ( $o->get_items() as $item ) {
				$items[] = array( 'name' => $item->get_name(), 'qty' => (int) $item->get_quantity(), 'total' => self::money( $item->get_total() ) );
			}
			$paid = $o->get_date_paid();
			if ( $o->is_paid() ) {
				$spent += (float) $o->get_total() - (float) $o->get_total_refunded();
			}
			if ( ! $first ) {
				$first = $o;
			}
			$out['orders'][] = array(
				'id'             => $o->get_id(),
				'number'         => $o->get_order_number(),
				'status'         => $o->get_status(),
				'status_label'   => wc_get_order_status_name( $o->get_status() ),
				'paid'           => (bool) $o->is_paid(),
				'date_paid'      => $paid ? $paid->date( 'c' ) : null,
				'date_created'   => $o->get_date_created() ? $o->get_date_created()->date( 'c' ) : null,
				'total'          => self::money( $o->get_total() ),
				'refunded'       => (float) $o->get_total_refunded() > 0 ? self::money( $o->get_total_refunded() ) : null,
				'payment_method' => $o->get_payment_method_title(),
				'items'          => $items,
				'admin_url'      => $o->get_edit_order_url(),
			);
		}

		if ( $user || $first ) {
			$wc = $user ? new WC_Customer( $user->ID ) : null;
			$out['customer'] = array(
				'name'        => trim( $wc ? $wc->get_first_name() . ' ' . $wc->get_last_name() : $first->get_billing_first_name() . ' ' . $first->get_billing_last_name() ),
				'email'       => $email,
				'phone'       => $wc && $wc->get_billing_phone() ? $wc->get_billing_phone() : ( $first ? $first->get_billing_phone() : '' ),
				'city'        => $wc && $wc->get_billing_city() ? $wc->get_billing_city() : ( $first ? $first->get_billing_city() : '' ),
				'country'     => $wc && $wc->get_billing_country() ? $wc->get_billing_country() : ( $first ? $first->get_billing_country() : '' ),
				'registered'  => $user ? mysql2date( 'c', $user->user_registered ) : null,
				'guest'       => ! $user,
				'order_count' => count( $out['orders'] ),
				'total_spent' => self::money( $spent ),
				'admin_url'   => $user ? admin_url( 'user-edit.php?user_id=' . $user->ID ) : null,
			);
		}
		return $out;
	}

	/** Orders changed after a Unix time, oldest change first, 50 per page (incremental sync). */
	private static function orders( $since, $page ) {
		$statuses = array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) );
		$args     = array(
			'type'     => 'shop_order',
			'status'   => $statuses,
			'limit'    => 50,
			'paged'    => $page,
			'orderby'  => 'modified',
			'order'    => 'ASC',
			'paginate' => true,
		);
		if ( $since > 0 ) {
			$args['date_modified'] = '>=' . $since;
		}
		$res  = wc_get_orders( $args );
		$list = array();
		foreach ( $res->orders as $o ) {
			$list[] = self::order_row( $o );
		}
		return array( 'woocommerce' => true, 'orders' => $list, 'pages' => (int) $res->max_num_pages, 'page' => $page );
	}

	private static function order_row( $o ) {
		$items = array();
		foreach ( $o->get_items() as $item ) {
			$items[] = array( 'name' => $item->get_name(), 'qty' => (int) $item->get_quantity(), 'total' => (float) $item->get_total() );
		}
		return array(
			'id'            => $o->get_id(),
			'number'        => (string) $o->get_order_number(),
			'status'        => $o->get_status(),
			'name'          => trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ),
			'email'         => $o->get_billing_email(),
			'currency'      => $o->get_currency(),
			'total'         => (float) $o->get_total(),
			'refunded'      => (float) $o->get_total_refunded(),
			'items'         => $items,
			'date_created'  => $o->get_date_created() ? $o->get_date_created()->date( 'c' ) : null,
			'date_modified' => $o->get_date_modified() ? $o->get_date_modified()->date( 'c' ) : null,
			'admin_url'     => $o->get_edit_order_url(),
		);
	}

	private static function products( $q ) {
		$args = array( 'status' => 'publish', 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC' );
		if ( '' !== $q ) {
			$args['s'] = $q;
		}
		$list = array();
		foreach ( wc_get_products( $args ) as $prod ) {
			$img    = wp_get_attachment_image_url( $prod->get_image_id(), 'thumbnail' );
			$list[] = array(
				'id'           => $prod->get_id(),
				'name'         => $prod->get_name(),
				'sku'          => $prod->get_sku(),
				'price'        => html_entity_decode( wp_strip_all_tags( $prod->get_price_html() ), ENT_QUOTES, 'UTF-8' ),
				'url'          => get_permalink( $prod->get_id() ),
				'image'        => $img ? $img : null,
				'stock_status' => $prod->get_stock_status(),
			);
		}
		return array( 'woocommerce' => true, 'products' => $list );
	}
}
