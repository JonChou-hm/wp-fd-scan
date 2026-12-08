<?php
/**
 * Live WooCommerce Catalog, Orders, Reviews, Q&A, Pre-Orders & Cart Synchronization Bridge.
 *
 * @package Cartselix_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cartselix_Woo_Bridge {

	/**
	 * Register WooCommerce AJAX, Pre-Order, and Post-Purchase Review Email hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_cartselix_sync_cart', array( __CLASS__, 'ajax_sync_cart' ) );
		add_action( 'wp_ajax_nopriv_cartselix_sync_cart', array( __CLASS__, 'ajax_sync_cart' ) );
		add_action( 'wp_ajax_cartselix_restock_subscribe', array( __CLASS__, 'ajax_restock_subscribe' ) );
		add_action( 'wp_ajax_nopriv_cartselix_restock_subscribe', array( __CLASS__, 'ajax_restock_subscribe' ) );
		add_action( 'wp_ajax_cartselix_submit_review', array( __CLASS__, 'ajax_submit_review' ) );
		add_action( 'wp_ajax_nopriv_cartselix_submit_review', array( __CLASS__, 'ajax_submit_review' ) );
		add_action( 'wp_ajax_cartselix_ask_question', array( __CLASS__, 'ajax_ask_question' ) );
		add_action( 'wp_ajax_nopriv_cartselix_ask_question', array( __CLASS__, 'ajax_ask_question' ) );
		add_action( 'wp_ajax_cartselix_capture_lead', array( __CLASS__, 'ajax_capture_lead' ) );
		add_action( 'wp_ajax_nopriv_cartselix_capture_lead', array( __CLASS__, 'ajax_capture_lead' ) );

		add_filter( 'woocommerce_product_backorders_allowed', array( __CLASS__, 'filter_preorder_backorders' ), 20, 3 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'schedule_post_order_review_email' ), 20, 1 );
		add_action( 'cartselix_send_review_email', array( __CLASS__, 'send_scheduled_review_email' ), 10, 1 );
		add_action( 'woocommerce_new_order', array( __CLASS__, 'flush_recent_orders_cache' ) );
	}

	/**
	 * Allow WooCommerce backorders when Out-of-Stock Pre-Order Mode (#14) is enabled.
	 *
	 * @param bool       $allowed    Current backorder status.
	 * @param int        $product_id Product ID.
	 * @param WC_Product $product    Product object.
	 * @return bool
	 */
	public static function filter_preorder_backorders( $allowed, $product_id, $product ) {
		if ( $allowed || ! is_a( $product, 'WC_Product' ) ) {
			return $allowed;
		}
		$settings = cartselix_get_settings();
		if ( ! empty( $settings['features']['preorder_mode'] ) && ! $product->is_in_stock() ) {
			return true;
		}
		return $allowed;
	}

	/**
	 * Clear recent orders transient when a new WooCommerce order arrives.
	 */
	public static function flush_recent_orders_cache() {
		delete_transient( 'cartselix_recent_orders' );
	}

	/**
	 * Schedule a post-order customer review invitation 3 days after order completion (#33).
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public static function schedule_post_order_review_email( $order_id ) {
		$settings = cartselix_get_settings();
		if ( empty( $settings['features']['auto_review_request'] ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_cartselix_review_email_scheduled' ) ) {
			return;
		}
		$order->update_meta_data( '_cartselix_review_email_scheduled', '1' );
		$order->save();
		wp_schedule_single_event( time() + ( 3 * DAY_IN_SECONDS ), 'cartselix_send_review_email', array( (int) $order_id ) );
	}

	/**
	 * Send scheduled review invitation email for a completed WooCommerce order.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public static function send_scheduled_review_email( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$to = sanitize_email( $order->get_billing_email() );
		if ( ! is_email( $to ) ) {
			return;
		}
		$items = $order->get_items();
		$first = reset( $items );
		if ( ! $first || ! method_exists( $first, 'get_product_id' ) ) {
			return;
		}
		$pid  = (int) $first->get_product_id();
		$link = $pid ? get_permalink( $pid ) . '#reviews' : home_url( '/' );
		$site = wp_strip_all_tags( get_bloginfo( 'name' ) );

		$subject = sprintf(
			/* translators: %s: store name */
			__( 'How was your recent order from %s?', 'cartselix-conversion-suite-for-woocommerce' ),
			$site
		);
		$body = sprintf(
			/* translators: 1: customer first name, 2: product review URL */
			__( "Hi %1\$s,\n\nThank you for your order! Whenever you have a moment, we would appreciate your honest review here:\n%2\$s\n\nWarm regards,\n", 'cartselix-conversion-suite-for-woocommerce' ),
			sanitize_text_field( $order->get_billing_first_name() ? $order->get_billing_first_name() : __( 'there', 'cartselix-conversion-suite-for-woocommerce' ) ),
			esc_url_raw( $link )
		) . $site;

		wp_mail( $to, $subject, $body );
	}

	/**
	 * Build live published catalog array for Instant Search, FBT Bundles & Cross-Sells.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_live_catalog() {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$products = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => 24,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);

		$out = array();
		foreach ( $products as $prod ) {
			if ( ! is_a( $prod, 'WC_Product' ) ) {
				continue;
			}
			$price = (float) $prod->get_price();
			if ( $price <= 0 ) {
				continue;
			}
			$img_id  = $prod->get_image_id();
			$img_url = $img_id ? wp_get_attachment_image_url( $img_id, 'woocommerce_thumbnail' ) : '';
			$out[]   = array(
				'id'    => (string) $prod->get_id(),
				'title' => wp_strip_all_tags( $prod->get_name() ),
				'price' => round( $price, 2 ),
				'img'   => $img_url ? esc_url_raw( $img_url ) : '',
				'url'   => esc_url_raw( get_permalink( $prod->get_id() ) ),
				'inStk' => $prod->is_in_stock(),
			);
		}
		return $out;
	}

	/**
	 * Fetch real recent completed/processing orders for honest social-proof notifications (#9).
	 * Never fabricates orders if a store has zero real sales.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function get_recent_orders() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$cached = get_transient( 'cartselix_recent_orders' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$orders = wc_get_orders(
			array(
				'status' => array( 'wc-processing', 'wc-completed' ),
				'limit'  => 5,
			)
		);
		$list   = array();
		foreach ( $orders as $order ) {
			if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
				continue;
			}
			$items = $order->get_items();
			$first = reset( $items );
			if ( ! $first || ! method_exists( $first, 'get_name' ) ) {
				continue;
			}
			$city   = method_exists( $order, 'get_billing_city' ) ? sanitize_text_field( $order->get_billing_city() ) : '';
			$list[] = array(
				'title' => wp_strip_all_tags( $first->get_name() ),
				'city'  => $city,
			);
		}
		set_transient( 'cartselix_recent_orders', $list, 5 * MINUTE_IN_SECONDS );
		return $list;
	}

	/**
	 * Fetch real approved WooCommerce reviews for the active product.
	 *
	 * @param int $product_id Product post ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_live_reviews( $product_id = 0 ) {
		if ( $product_id <= 0 ) {
			return array();
		}
		$comments = get_comments(
			array(
				'post_id' => $product_id,
				'status'  => 'approve',
				'type'    => 'review',
				'number'  => 12,
			)
		);

		$revs = array();
		foreach ( $comments as $c ) {
			$rating      = (int) get_comment_meta( $c->comment_ID, 'rating', true );
			$content     = wp_strip_all_tags( $c->comment_content );
			$parts       = explode( ' — ', $content, 2 );
			$is_imported = (bool) get_comment_meta( $c->comment_ID, '_cartselix_imported_review', true );
			$is_verified = ! $is_imported && (bool) get_comment_meta( $c->comment_ID, 'verified', true );
			$revs[]      = array(
				'author'   => $c->comment_author ? sanitize_text_field( $c->comment_author ) : __( 'Customer', 'cartselix-conversion-suite-for-woocommerce' ),
				'rating'   => $rating >= 1 && $rating <= 5 ? $rating : 5,
				'title'    => count( $parts ) === 2 ? $parts[0] : __( 'Customer Review', 'cartselix-conversion-suite-for-woocommerce' ),
				'body'     => count( $parts ) === 2 ? $parts[1] : $content,
				'verified' => $is_verified,
			);
		}
		return $revs;
	}

	/**
	 * Fetch approved Q&A items for a WooCommerce product (#35).
	 *
	 * @param int $product_id Product post ID.
	 * @return array<int, array<string, string>>
	 */
	public static function get_live_qa( $product_id = 0 ) {
		if ( $product_id <= 0 ) {
			return array();
		}
		$saved = get_post_meta( $product_id, '_cartselix_product_qa', true );
		if ( ! is_array( $saved ) ) {
			return array();
		}
		$clean = array();
		foreach ( array_slice( $saved, 0, 20 ) as $row ) {
			if ( ! empty( $row['q'] ) && ! empty( $row['a'] ) ) {
				$clean[] = array(
					'q' => sanitize_text_field( $row['q'] ),
					'a' => sanitize_text_field( $row['a'] ),
				);
			}
		}
		return $clean;
	}

	/**
	 * Synchronize Smart Cart Drawer items & active bundle/upsell/promo rules into WC()->cart.
	 */
	public static function ajax_sync_cart() {
		check_ajax_referer( 'cartselix_storefront_nonce', 'nonce' );
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'WooCommerce cart unavailable.', 'cartselix-conversion-suite-for-woocommerce' ) ), 400 );
		}

		$items_raw = isset( $_POST['items'] ) ? sanitize_text_field( wp_unslash( $_POST['items'] ) ) : '[]';
		$items     = json_decode( $items_raw, true );
		if ( ! is_array( $items ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid cart payload.', 'cartselix-conversion-suite-for-woocommerce' ) ), 400 );
		}

		WC()->cart->empty_cart();
		$added         = 0;
		$fbt_active    = ! empty( $_POST['fbt_active'] );
		$vip_upsell_id = 0;

		foreach ( array_slice( $items, 0, 30 ) as $item ) {
			$pid = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			$qty = isset( $item['qty'] ) ? max( 1, min( 50, absint( $item['qty'] ) ) ) : 1;
			if ( $pid > 0 && 'product' === get_post_type( $pid ) ) {
				WC()->cart->add_to_cart( $pid, $qty );
				if ( ! empty( $item['vip'] ) ) {
					$vip_upsell_id = $pid;
				}
				++$added;
			}
		}

		$coupon    = isset( $_POST['coupon'] ) ? sanitize_text_field( wp_unslash( $_POST['coupon'] ) ) : '';
		$promo_pct = isset( $_POST['promo_pct'] ) ? max( 0, min( 30, absint( wp_unslash( $_POST['promo_pct'] ) ) ) ) : 0;
		if ( $coupon && function_exists( 'wc_format_coupon_code' ) ) {
			$clean_code = wc_format_coupon_code( $coupon );
			if ( $clean_code && ! WC()->cart->has_discount( $clean_code ) ) {
				$coupon_obj = new WC_Coupon( $clean_code );
				if ( $coupon_obj->get_id() > 0 ) {
					WC()->cart->apply_coupon( $clean_code );
					$promo_pct = 0;
				}
			}
		}

		if ( WC()->session ) {
			WC()->session->set(
				'cartselix_cart_promos',
				array(
					'fbt_active'    => $fbt_active,
					'vip_upsell_id' => $vip_upsell_id,
					'promo_pct'     => $promo_pct,
				)
			);
		}

		wp_send_json_success(
			array(
				'added'       => $added,
				'checkoutUrl' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/checkout/' ),
			)
		);
	}

	/**
	 * Submit a customer product review into WordPress comment moderation (#31).
	 */
	public static function ajax_submit_review() {
		check_ajax_referer( 'cartselix_storefront_nonce', 'nonce' );
		$pid    = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$author = isset( $_POST['author'] ) ? sanitize_text_field( wp_unslash( $_POST['author'] ) ) : '';
		$body   = isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';
		$rating = isset( $_POST['rating'] ) ? max( 1, min( 5, absint( wp_unslash( $_POST['rating'] ) ) ) ) : 5;

		if ( $pid <= 0 || 'product' !== get_post_type( $pid ) || '' === $body ) {
			wp_send_json_error( array( 'message' => __( 'Valid product and review text required.', 'cartselix-conversion-suite-for-woocommerce' ) ), 400 );
		}

		$cid = wp_insert_comment(
			array(
				'comment_post_ID'  => $pid,
				'comment_author'   => $author ? $author : __( 'Customer', 'cartselix-conversion-suite-for-woocommerce' ),
				'comment_content'  => $body,
				'comment_type'     => 'review',
				'comment_approved' => 0,
			)
		);
		if ( $cid ) {
			update_comment_meta( $cid, 'rating', $rating );
			$is_verified_buyer = false;
			if ( is_user_logged_in() && function_exists( 'wc_customer_bought_product' ) ) {
				$current_user      = wp_get_current_user();
				$is_verified_buyer = (bool) wc_customer_bought_product( $current_user->user_email, get_current_user_id(), $pid );
			}
			update_comment_meta( $cid, 'verified', $is_verified_buyer ? 1 : 0 );
		}
		wp_send_json_success( array( 'submitted' => (bool) $cid ) );
	}

	/**
	 * Save a customer product question to post meta for merchant answer (#35).
	 */
	public static function ajax_ask_question() {
		check_ajax_referer( 'cartselix_storefront_nonce', 'nonce' );
		$pid = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$q   = isset( $_POST['question'] ) ? sanitize_text_field( wp_unslash( $_POST['question'] ) ) : '';
		if ( $pid <= 0 || 'product' !== get_post_type( $pid ) || '' === $q ) {
			wp_send_json_error( array( 'message' => __( 'Valid question required.', 'cartselix-conversion-suite-for-woocommerce' ) ), 400 );
		}
		$pending = get_post_meta( $pid, '_cartselix_pending_qa', true );
		$pending = is_array( $pending ) ? $pending : array();
		if ( count( $pending ) < 200 ) {
			$pending[] = array(
				'q'    => $q,
				'time' => gmdate( 'c' ),
			);
			update_post_meta( $pid, '_cartselix_pending_qa', $pending );
		}
		wp_send_json_success( array( 'logged' => true ) );
	}

	/**
	 * Capture Spin-Wheel subscriber email opt-in (#6).
	 */
	public static function ajax_capture_lead() {
		check_ajax_referer( 'cartselix_storefront_nonce', 'nonce' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Valid email required.', 'cartselix-conversion-suite-for-woocommerce' ) ), 400 );
		}
		$leads = get_option( 'cartselix_captured_leads', array() );
		$leads = is_array( $leads ) ? $leads : array();
		if ( count( $leads ) < 1000 && ! in_array( $email, $leads, true ) ) {
			$leads[] = $email;
			update_option( 'cartselix_captured_leads', $leads, false );
		}
		wp_send_json_success( array( 'captured' => true ) );
	}

	/**
	 * Persist Back-in-Stock restock alert email requests cleanly on the product post meta (#38).
	 */
	public static function ajax_restock_subscribe() {
		check_ajax_referer( 'cartselix_storefront_nonce', 'nonce' );
		$pid   = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email.', 'cartselix-conversion-suite-for-woocommerce' ) ), 400 );
		}
		if ( $pid > 0 && 'product' === get_post_type( $pid ) ) {
			$list = get_post_meta( $pid, '_cartselix_restock_waitlist', true );
			$list = is_array( $list ) ? $list : array();
			if ( count( $list ) < 500 && ! in_array( $email, $list, true ) ) {
				$list[] = $email;
				update_post_meta( $pid, '_cartselix_restock_waitlist', $list );
			}
		}
		wp_send_json_success( array( 'subscribed' => true ) );
	}
}
