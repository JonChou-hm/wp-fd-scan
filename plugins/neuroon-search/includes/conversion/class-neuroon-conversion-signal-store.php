<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Signal_Store {

	private static $last_source = null;

	public static function last_source() {
		return self::$last_source;
	}

	public static function maybe_clear_cookie() {
		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- third-party page-cache constant, intentionally unprefixed by convention
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();

		if ( ! isset( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] ) ) {
			return;
		}

		$order_id = self::resolve_received_order_id();

		if ( apply_filters( 'neuroon_conversion_conditional_cookie_clear', true ) && ! self::is_attribution_secured( $order_id ) ) {
			Neuroon_Conversion_Logger::log( 'Cookie clear deferred, attribution not secured yet', array( 'order_id' => $order_id ) );
			return;
		}

		if ( apply_filters( 'neuroon_conversion_selective_cookie_rewrite', true ) && self::rewrite_cookie_without_attributed( $order_id ) ) {
			return;
		}

		setcookie(
			Neuroon_Conversion_Tracking::COOKIE_NAME,
			'',
			array(
				'expires'  => 1,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);

		Neuroon_Conversion_Logger::log( 'Cookie cleared', array( 'page' => 'order-received' ) );
	}

	private static function rewrite_cookie_without_attributed( $order_id ) {
		if ( ! $order_id ) {
			return false;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		$attributed = json_decode( (string) $order->get_meta( '_neuroon_attributed_products' ), true );
		$rejected   = json_decode( (string) $order->get_meta( '_neuroon_rejected_lines' ), true );
		$settled    = array_merge(
			is_array( $attributed ) ? $attributed : array(),
			is_array( $rejected ) ? array_column( $rejected, 'productId' ) : array()
		);
		if ( empty( $settled ) ) {
			return false;
		}

		if ( ! isset( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] ) ) {
			return false;
		}

		$raw    = sanitize_text_field( wp_unslash( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] ) );
		$clicks = Neuroon_Click_Attribution_Codec::decode( $raw );
		if ( empty( $clicks ) ) {
			return false;
		}

		$delivered_lines = json_decode( (string) $order->get_meta( '_neuroon_delivered_lines' ), true );
		foreach ( $settled as $product_id ) {
			unset( $clicks[ (string) $product_id ] );
		}
		foreach ( $clicks as $click_key => $search_log_id ) {
			if ( self::click_was_delivered( $click_key, $search_log_id, $delivered_lines ) ) {
				unset( $clicks[ $click_key ] );
			}
		}

		if ( empty( $clicks ) ) {
			return false;
		}

		setcookie(
			Neuroon_Conversion_Tracking::COOKIE_NAME,
			Neuroon_Click_Attribution_Codec::encode( $clicks ),
			array(
				'expires'  => time() + ( Neuroon_Conversion_Tracking::PRUNE_DAYS * DAY_IN_SECONDS ),
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);

		Neuroon_Conversion_Logger::log( 'Cookie rewritten, attributed entries removed', array( 'order_id' => $order_id, 'remaining' => count( $clicks ), 'remaining_ids' => array_map( 'strval', array_keys( $clicks ) ) ) );
		Neuroon_Conversion_Metrics::increment( 'cookie_rewritten_partial' );
		return true;
	}

	private static function click_was_delivered( $click_key, $search_log_id, $delivered_lines ) {
		foreach ( is_array( $delivered_lines ) ? $delivered_lines : array() as $line ) {
			if ( ! is_array( $line ) || ! isset( $line['productId'], $line['searchLogId'] ) || (string) $line['searchLogId'] !== (string) $search_log_id ) {
				continue;
			}
			$delivered_product = (string) $line['productId'];
			if ( $delivered_product === (string) $click_key || $delivered_product === (string) Neuroon_Conversion_Builder::resolve_variation_parent( (string) $click_key ) ) {
				return true;
			}
		}

		return false;
	}

	public static function is_buyer_request() {
		return ! is_admin();
	}

	public static function persist_clicks_to_order_meta( $order_id ) {
		Neuroon_Conversion_Signal_Resolver::capture_for_order( $order_id );
	}

	public static function read_cookie_channel( $order_id ) {
		if ( ! isset( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] ) || ! self::is_buyer_request() ) {
			return array();
		}

		$raw = sanitize_text_field( wp_unslash( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] ) );

		if ( strlen( $raw ) > Neuroon_Conversion_Tracking::MAX_COOKIE_SIZE ) {
			Neuroon_Conversion_Logger::log( 'Cookie too large, not persisting', array( 'order_id' => $order_id, 'size' => strlen( $raw ) ), 'warning' );
			return array();
		}

		$clicks = Neuroon_Click_Attribution_Codec::decode( $raw );
		if ( empty( $clicks ) ) {
			Neuroon_Conversion_Logger::log( 'Cookie has invalid/empty payload after sanitization, not persisting', array( 'order_id' => $order_id ), 'error' );
			return array();
		}

		return $clicks;
	}

	public static function persist_clicks_to_order_meta_from_order( $order ) {
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}
		self::persist_clicks_to_order_meta( $order->get_id() );
	}

	public static function get_clicks( $order_id = 0 ) {
		$raw               = null;
		$meta_order        = null;
		self::$last_source = null;

		if ( isset( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] ) && self::is_buyer_request() ) {
			$raw = sanitize_text_field( wp_unslash( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] ) );
		} elseif ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$raw = $order->get_meta( '_neuroon_clicks_raw' );
				if ( $raw ) {
					Neuroon_Conversion_Logger::log( 'Using order meta fallback (cookie lost in redirect)', array( 'order_id' => $order_id ) );
					Neuroon_Conversion_Metrics::increment( 'meta_fallback_used' );
					$meta_order = $order;
				}
			}
		}

		if ( ! $raw ) {
			return array();
		}

		$result = Neuroon_Click_Attribution_Codec::decode_result( $raw );

		if ( 'too_large' === $result['error'] ) {
			Neuroon_Conversion_Logger::log(
				'Cookie too large',
				array(
					'size'   => strlen( $raw ),
					'source' => $meta_order ? 'order_meta' : 'cookie',
				),
				'error'
			);
			self::cleanup_meta( $meta_order );
			return array();
		}

		if ( null !== $result['error'] ) {
			Neuroon_Conversion_Logger::log(
				'Cookie decode failed',
				array(
					'error'  => $result['error'],
					'size'   => strlen( $raw ),
					'source' => $meta_order ? 'order_meta' : 'cookie',
					'raw'    => sanitize_text_field( substr( $raw, 0, 500 ) ),
				),
				'error'
			);
			self::cleanup_meta( $meta_order );
			return array();
		}

		self::cleanup_meta( $meta_order );

		self::$last_source = $meta_order ? 'meta' : 'cookie';

		Neuroon_Conversion_Logger::debug(
			'Cookie decoded',
			array(
				'source'  => $meta_order ? 'order_meta' : 'cookie',
				'entries' => count( $result['clicks'] ),
				'dropped' => $result['dropped'],
			)
		);

		return $result['clicks'];
	}

	public static function prune_stale_click_meta() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}

		$before = '<' . ( time() - ( Neuroon_Conversion_Tracking::PRUNE_DAYS * DAY_IN_SECONDS ) );

		$finished = wc_get_orders(
			array(
				'limit'        => 50,
				'status'       => array( 'cancelled', 'failed', 'refunded' ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded hourly prune (limit 50) of stale attribution meta
				'meta_key'     => '_neuroon_clicks_raw',
				'date_created' => $before,
				'return'       => 'objects',
			)
		);

		$cap_cutoff = '<' . ( time() - ( Neuroon_Conversion_Tracking::FAILED_MAX_DAYS * DAY_IN_SECONDS ) );

		$unpaid_orders = wc_get_orders(
			array(
				'limit'        => 50,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded hourly prune (limit 50) of stale attribution meta
				'meta_key'     => '_neuroon_clicks_raw',
				'date_created' => $cap_cutoff,
				'return'       => 'objects',
			)
		);

		foreach ( array_merge( (array) $finished, (array) $unpaid_orders ) as $order ) {
			$order->delete_meta_data( '_neuroon_clicks_raw' );
			$order->save();
		}
	}

	private static function resolve_received_order_id() {
		$order_id = absint( get_query_var( 'order-received' ) );
		if ( $order_id ) {
			return $order_id;
		}

		global $wp;
		if ( isset( $wp->query_vars['order-received'] ) ) {
			return absint( $wp->query_vars['order-received'] );
		}

		return 0;
	}

	private static function is_attribution_secured( $order_id ) {
		if ( ! $order_id ) {
			return false;
		}

		if ( Neuroon_Conversion_Order_State::is_tracked( $order_id ) ) {
			return true;
		}

		$order = wc_get_order( $order_id );

		return $order && '' !== (string) $order->get_meta( '_neuroon_clicks_raw' );
	}

	private static function cleanup_meta( $order ) {
		if ( $order ) {
			$order->delete_meta_data( '_neuroon_clicks_raw' );
			$order->save();
		}
	}
}
