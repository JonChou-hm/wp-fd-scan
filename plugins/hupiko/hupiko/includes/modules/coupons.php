<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Coupons {

	const SESSION_KEY = 'hupiko_url_coupon';

	const URL_PARAM = 'coupon';

	public static function init() {
		if ( is_admin() ) {

			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_coupons_auto_code', array( __CLASS__, 'sanitize_auto_codes' ), 10, 3 );
			add_action( 'woocommerce_admin_field_hupiko_coupon_select', array( __CLASS__, 'render_coupon_select_field' ) );
			add_action( 'woocommerce_admin_field_hupiko_coupons_combine', array( __CLASS__, 'render_combine_field' ) );

			add_action( 'wp_ajax_hupiko_json_search_coupons', array( __CLASS__, 'ajax_search_coupons' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
			add_action( 'admin_notices', array( __CLASS__, 'unknown_codes_notice' ) );
		}

		if ( self::auto_active() ) {

			add_action( 'woocommerce_applied_coupon', array( __CLASS__, 'keep_one_auto_coupon' ) );
			if ( 'show' !== self::auto_mode() ) {

				add_action( 'woocommerce_after_calculate_totals', array( __CLASS__, 'auto_apply' ), 20 );
			}
		}

		if ( hupiko_on( 'hupiko_coupons_url_enabled' ) ) {
			add_action( 'wp_loaded', array( __CLASS__, 'capture_url_coupon' ), 30 );
			add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'apply_session_coupon' ), 20 );
		}

		add_action( 'admin_post_hupiko_bulk_coupons', array( __CLASS__, 'handle_bulk' ) );

		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'maybe_issue_remainder' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'maybe_issue_remainder' ) );

		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'revoke_remainder' ) );
		add_action( 'woocommerce_order_status_failed', array( __CLASS__, 'revoke_remainder' ) );
	}

	public static function auto_active() {
		return (bool) self::auto_codes();
	}

	private static function auto_codes() {
		$codes = array();
		foreach ( preg_split( '/[\n,]+/', (string) get_option( 'hupiko_coupons_auto_code', '' ) ) as $part ) {
			$code = wc_format_coupon_code( trim( $part ) );
			if ( '' !== $code && ! in_array( $code, $codes, true ) ) {
				$codes[] = $code;
			}
		}
		return $codes;
	}

	private static function raw_auto_codes() {
		$codes = array();
		foreach ( preg_split( '/[\n,]+/', (string) get_option( 'hupiko_coupons_auto_code', '' ) ) as $part ) {
			$code = trim( $part );
			if ( '' !== $code && ! in_array( $code, $codes, true ) ) {
				$codes[] = $code;
			}
		}
		return $codes;
	}

	public static function sanitize_auto_codes( $sanitized, $option, $raw_value ) {
		if ( is_array( $raw_value ) ) {

			$codes = array();
			foreach ( $raw_value as $part ) {
				$code = trim( sanitize_text_field( (string) $part ) );
				if ( '' !== $code && ! in_array( $code, $codes, true ) ) {
					$codes[] = $code;
				}
			}
			$value = implode( "\n", $codes );
		} else {
			$value = sanitize_textarea_field( (string) $raw_value );
		}
		self::flag_unknown_codes( $value );
		return $value;
	}

	private static function flag_unknown_codes( $value ) {
		$unknown = array();
		foreach ( preg_split( '/[\n,]+/', (string) $value ) as $part ) {
			$code = trim( $part );
			if ( '' === $code ) {
				continue;
			}
			if ( wc_get_coupon_id_by_code( $code ) ) {
				continue;
			}
			$coupon = new WC_Coupon( $code );
			if ( ! $coupon->get_virtual() && ! in_array( $code, $unknown, true ) ) {
				$unknown[] = $code;
			}
		}
		$key = 'hupiko_coupons_unknown_' . get_current_user_id();
		if ( $unknown ) {
			set_transient( $key, $unknown, MINUTE_IN_SECONDS );
		} else {
			delete_transient( $key );
		}
	}

	private static function auto_mode() {
		return 'show' === get_option( 'hupiko_coupons_auto_mode', 'auto' ) ? 'show' : 'auto';
	}

	public static function is_auto_mode() {
		return 'show' !== self::auto_mode();
	}

	public static function advertisable_coupons() {
		$out = array();
		$now = time();
		foreach ( self::auto_codes() as $code ) {
			$coupon = new WC_Coupon( $code );
			if ( ! $coupon->get_id() && ! $coupon->get_virtual() ) {
				continue;
			}

			$expires = $coupon->get_date_expires();
			if ( $expires && $now > $expires->getTimestamp() ) {
				continue;
			}
			if ( $coupon->get_usage_limit() > 0 && $coupon->get_usage_count() >= $coupon->get_usage_limit() ) {
				continue;
			}
			$out[] = array(
				'code'     => $code,
				'coupon'   => $coupon,
				'min'      => (float) $coupon->get_minimum_amount(),
				'max'      => (float) $coupon->get_maximum_amount(),
				'expires'  => $expires ? $expires->getTimestamp() : 0,
				'last_day' => $expires ? $expires->getTimestamp() - DAY_IN_SECONDS : 0,
			);
		}
		return $out;
	}

	public static function coupon_amount_label( $coupon, $admin = false ) {
		$amount = (float) $coupon->get_amount();
		$parts  = array();
		if ( $amount > 0 ) {
			if ( 'percent' === $coupon->get_discount_type() ) {
				/* translators: %s: percentage number */
				$parts[] = sprintf( __( '%s%% off', 'hupiko' ), wc_format_localized_decimal( $amount + 0 ) );
			} else {
				/* translators: %s: formatted discount amount */
				$parts[] = sprintf( __( '%s off', 'hupiko' ), $admin ? hupiko_money( $amount ) : wc_price( $amount ) );
			}
		}
		if ( $coupon->get_free_shipping() ) {
			$parts[] = $parts ? __( '+ free shipping', 'hupiko' ) : __( 'Free shipping', 'hupiko' );
		}
		return $parts ? implode( ' ', $parts ) : $coupon->get_code();
	}

	public static function auto_apply( $cart ) {
		static $running = false;
		if ( $running || ! $cart || $cart->is_empty() ) {
			return;
		}

		$codes = self::auto_codes();
		if ( ! $codes ) {
			return;
		}

		$running = true;
		$changed = false;
		$best    = self::best_auto_coupon( $cart );

		foreach ( $codes as $code ) {
			$coupon = new WC_Coupon( $code );
			if ( ! self::is_shipping_only( $coupon ) ) {
				continue;
			}
			$discounts = new WC_Discounts( $cart );
			$valid     = ( $coupon->get_id() || $coupon->get_virtual() ) && ! is_wp_error( $discounts->is_coupon_valid( $coupon ) );
			if ( $valid && ! $cart->has_discount( $code ) && ! self::individual_use_conflict( $coupon, $cart ) ) {
				static $failed_ship = array();
				if ( ! isset( $failed_ship[ $code ] ) ) {
					if ( $cart->apply_coupon( $code ) ) {
						$changed = true;
					} else {
						$failed_ship[ $code ] = true;
					}
				}
			} elseif ( ! $valid && $cart->has_discount( $code ) ) {
				$cart->remove_coupon( $code );
				$changed = true;
			}
		}

		foreach ( $codes as $code ) {
			if ( $code !== $best && $cart->has_discount( $code ) && ! self::is_shipping_only( new WC_Coupon( $code ) ) ) {
				$cart->remove_coupon( $code );
				$changed = true;
			}
		}

		if ( null !== $best && ! $cart->has_discount( $best ) ) {

			static $failed = array();
			if ( ! isset( $failed[ $best ] ) ) {
				if ( $cart->apply_coupon( $best ) ) {
					$changed = true;
				} else {
					$failed[ $best ] = true;
				}
			}
		}

		if ( $changed ) {

			$cart->calculate_totals();
		}

		$running = false;
	}

	public static function is_auto_code( $code ) {
		return in_array( wc_format_coupon_code( $code ), self::auto_codes(), true );
	}

	public static function best_auto_coupon( $cart ) {
		$codes = self::auto_codes();
		if ( ! $codes || ! $cart || $cart->is_empty() ) {
			return null;
		}
		$others = array();
		foreach ( $cart->get_coupons() as $code => $applied ) {

			if ( ! in_array( wc_format_coupon_code( $code ), $codes, true ) || self::is_shipping_only( $applied ) ) {
				$others[] = $applied;
			}
		}
		$best     = null;
		$best_val = -1.0;
		$best_min = -1.0;
		foreach ( $codes as $code ) {
			$coupon = new WC_Coupon( $code );
			if ( ! $coupon->get_id() && ! $coupon->get_virtual() ) {
				continue;
			}
			if ( self::is_shipping_only( $coupon ) ) {
				continue;
			}
			if ( self::conflicts_with( $coupon, $others ) ) {
				continue;
			}
			$discounts = new WC_Discounts( $cart );
			if ( is_wp_error( $discounts->is_coupon_valid( $coupon ) ) ) {
				continue;
			}

			$probe = new WC_Discounts( $cart );
			$probe->apply_coupon( $coupon, false );
			$value = (float) array_sum( $probe->get_discounts_by_item() );
			$min   = (float) $coupon->get_minimum_amount();
			if ( $value > $best_val + 0.001 || ( abs( $value - $best_val ) <= 0.001 && $min > $best_min ) ) {
				$best     = $code;
				$best_val = $value;
				$best_min = $min;
			}
		}
		return $best;
	}

	public static function is_shipping_only( $coupon ) {
		return $coupon instanceof WC_Coupon && $coupon->get_free_shipping() && (float) $coupon->get_amount() <= 0;
	}

	private static function conflicts_with( $coupon, $applied ) {
		if ( ! $applied ) {
			return false;
		}
		if ( $coupon->get_individual_use() ) {
			return true;
		}
		foreach ( $applied as $other ) {
			if ( $other->get_individual_use() ) {
				return true;
			}
		}
		return false;
	}

	public static function keep_one_auto_coupon( $code ) {
		$codes = self::auto_codes();
		$code  = wc_format_coupon_code( $code );
		if ( ! WC()->cart || ! in_array( $code, $codes, true ) || self::is_shipping_only( new WC_Coupon( $code ) ) ) {
			return;
		}
		foreach ( $codes as $other ) {
			if ( $other !== $code && WC()->cart->has_discount( $other ) && ! self::is_shipping_only( new WC_Coupon( $other ) ) ) {
				WC()->cart->remove_coupon( $other );
			}
		}
	}

	public static function individual_use_conflict( $coupon, $cart ) {

		$applied = $cart->get_coupons();
		if ( ! $applied ) {
			return false;
		}
		if ( $coupon->get_individual_use() ) {
			return true;
		}
		foreach ( $applied as $applied_coupon ) {
			if ( $applied_coupon->get_individual_use() ) {
				return true;
			}
		}
		return false;
	}

	public static function capture_url_coupon() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public shareable coupon link (?coupon=CODE); only stores a code for the visitor's own session, WC validates it on apply.
		if ( is_admin() || ! isset( $_GET[ self::URL_PARAM ] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public shareable coupon link, see above.
		$code = wc_format_coupon_code( sanitize_text_field( wp_unslash( $_GET[ self::URL_PARAM ] ) ) );
		if ( '' === $code || ! WC()->session ) {
			return;
		}

		$coupon = new WC_Coupon( $code );
		if ( ! $coupon->get_id() && ! $coupon->get_virtual() ) {
			return;
		}

		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}

		if ( WC()->cart && ! WC()->cart->is_empty() ) {
			self::try_apply( $code );
		} else {
			WC()->session->set( self::SESSION_KEY, $code );
			wc_add_notice(
				sprintf(
					/* translators: %s: coupon code */
					__( 'Your <strong>%s</strong> coupon is ready - it will be applied automatically when you add a product to your cart.', 'hupiko' ),
					esc_html( $code )
				),
				'notice'
			);
		}
	}

	public static function apply_session_coupon() {
		if ( ! WC()->session ) {
			return;
		}
		$code = WC()->session->get( self::SESSION_KEY );
		if ( ! $code ) {
			return;
		}

		if ( self::try_apply( $code ) || ! wc_get_coupon_id_by_code( $code ) ) {
			WC()->session->set( self::SESSION_KEY, null );
		}
	}

	private static function try_apply( $code ) {
		if ( ! WC()->cart ) {
			return false;
		}
		if ( WC()->cart->has_discount( $code ) ) {
			return true;
		}

		return (bool) WC()->cart->apply_coupon( $code );
	}

	public static function handle_bulk() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko-bulk-coupons' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}

		$count      = min( 500, max( 1, absint( wp_unslash( $_POST['hupiko_bulk_count'] ?? 10 ) ) ) );
		$prefix     = strtoupper( preg_replace( '/[^A-Z0-9\-]/i', '', sanitize_text_field( wp_unslash( $_POST['hupiko_bulk_prefix'] ?? '' ) ) ) );
		$type       = sanitize_key( wp_unslash( $_POST['hupiko_bulk_type'] ?? '' ) );
		$type       = in_array( $type, array( 'percent', 'fixed_cart' ), true ) ? $type : 'percent';
		$amount     = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['hupiko_bulk_amount'] ?? '10' ) ) );
		$min_spend  = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['hupiko_bulk_min_spend'] ?? '' ) ) );

		if ( '' === $amount || ! is_numeric( $amount ) || (float) $amount <= 0
			|| ( 'percent' === $type && (float) $amount > 100 ) ) {
			wp_safe_redirect( add_query_arg( array( 'hupiko_error' => 'bulk_amount_invalid', 'section' => 'coupons_bulk' ), Hupiko_Settings::tab_url( 'discounts' ) ) );
			exit;
		}
		$expiry_day = absint( $_POST['hupiko_bulk_expiry_days'] ?? 0 );
		$usage      = absint( $_POST['hupiko_bulk_usage_limit'] ?? 1 );
		$individual = ! empty( $_POST['hupiko_bulk_individual'] );
		$free_ship  = ! empty( $_POST['hupiko_bulk_free_shipping'] );

		$cats = array();
		foreach ( array_filter( array_map( 'absint', (array) ( $_POST['hupiko_bulk_product_cats'] ?? array() ) ) ) as $cat_id ) {
			$term = get_term( $cat_id, 'product_cat' );
			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}
			$cats[] = $cat_id;
			$children = get_term_children( $cat_id, 'product_cat' );
			if ( ! is_wp_error( $children ) ) {
				$cats = array_merge( $cats, array_map( 'absint', $children ) );
			}
		}
		$cats = array_values( array_unique( $cats ) );

		$batch = gmdate( 'YmdHis' );
		$codes = array();

		wc_set_time_limit( 0 );

		for ( $i = 0; $i < $count; $i++ ) {
			$code = self::unique_code( $prefix );

			$coupon = new WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( $type );
			$coupon->set_amount( $amount );
			$coupon->set_individual_use( $individual );
			$coupon->set_free_shipping( $free_ship );
			if ( $cats ) {
				$coupon->set_product_categories( $cats );
			}

			if ( $usage > 0 ) {
				$coupon->set_usage_limit( $usage );
			}
			if ( '' !== $min_spend && (float) $min_spend > 0 ) {
				$coupon->set_minimum_amount( $min_spend );
			}
			if ( $expiry_day > 0 ) {

				$coupon->set_date_expires( gmdate( 'Y-m-d', strtotime( '+' . $expiry_day . ' days' ) ) );
			}

			$coupon->update_meta_data( '_hupiko_batch', $batch );
			$coupon->save();

			$codes[] = $code;
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=hupiko-kuponlar-' . $batch . '.csv' );

		$out = fopen( 'php://output', 'w' );

		fputcsv( $out, array( 'kupon_kodu', 'tip', 'tutar', 'son_kullanma' ), ',', '"', '\\' );

		$expiry_str = $expiry_day > 0 ? gmdate( 'Y-m-d', strtotime( '+' . $expiry_day . ' days' ) - DAY_IN_SECONDS ) : '';
		foreach ( $codes as $code ) {
			fputcsv( $out, array( $code, $type, $amount, $expiry_str ), ',', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output akışı, dosya değil.
		exit;
	}

	public static function create_return_coupon( $amount, $expiry_days = 0, $email = '', $description = '' ) {
		$amount = (float) wc_format_decimal( $amount, wc_get_price_decimals() );
		if ( $amount <= 0 ) {
			return new WP_Error( 'invalid_amount', __( 'Coupon amount must be greater than zero.', 'hupiko' ) );
		}
		$coupon = new WC_Coupon();
		$coupon->set_code( self::unique_code( 'IADE' ) );
		$coupon->set_discount_type( 'fixed_cart' );
		$coupon->set_amount( $amount );
		$coupon->set_usage_limit( 1 );
		if ( '' !== $description ) {
			$coupon->set_description( $description );
		}
		if ( $email && is_email( $email ) ) {
			$coupon->set_email_restrictions( array( $email ) );
		}
		if ( (int) $expiry_days > 0 ) {

			$coupon->set_date_expires( gmdate( 'Y-m-d', strtotime( '+' . (int) $expiry_days . ' days' ) ) );
		}

		$coupon->update_meta_data( '_hupiko_return_coupon', 1 );
		$coupon->save();
		if ( ! $coupon->get_id() ) {
			return new WP_Error( 'save_failed', __( 'The coupon could not be saved.', 'hupiko' ) );
		}
		return $coupon;
	}

	public static function maybe_issue_remainder( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_hupiko_remainder_issued' ) ) {
			return;
		}
		$codes = array();
		foreach ( $order->get_items( 'coupon' ) as $item ) {
			$coupon_id = wc_get_coupon_id_by_code( $item->get_code() );
			$coupon    = $coupon_id ? new WC_Coupon( $coupon_id ) : null;
			if ( ! $coupon || ! $coupon->get_meta( '_hupiko_return_coupon' ) ) {
				continue;
			}

			$used = (float) $item->get_discount();
			if ( wc_prices_include_tax() ) {
				$used += (float) $item->get_discount_tax();
			}
			$remainder = (float) wc_format_decimal( (float) $coupon->get_amount() - $used, wc_get_price_decimals() );
			if ( $remainder < 0.01 ) {
				continue;
			}
			$emails = $coupon->get_email_restrictions();
			$new    = self::create_return_coupon(
				$remainder,
				0,
				$emails ? $emails[0] : $order->get_billing_email(),
				/* translators: 1: original coupon code, 2: order number */
				sprintf( __( 'Remaining balance of return coupon %1$s (order #%2$s)', 'hupiko' ), $coupon->get_code(), $order->get_order_number() )
			);
			if ( is_wp_error( $new ) ) {
				/* translators: %s: error message */
				$order->add_order_note( sprintf( __( 'Hupiko: the remaining balance coupon could not be generated: %s', 'hupiko' ), $new->get_error_message() ) );
				continue;
			}

			if ( $coupon->get_date_expires() ) {
				$new->set_date_expires( $coupon->get_date_expires()->date( 'Y-m-d' ) );
			}
			$new->update_meta_data( '_hupiko_remainder_of', $coupon->get_code() );
			$new->update_meta_data( '_hupiko_remainder_order', $order->get_id() );
			$new->save();
			$codes[] = $new->get_code();
			$order->add_order_note( sprintf(
				/* translators: 1: used amount, 2: original coupon code, 3: remaining amount, 4: new coupon code */
				__( 'Hupiko: %1$s of return coupon %2$s was used; a new coupon was issued for the remaining %3$s: %4$s (emailed to the customer).', 'hupiko' ),
				wp_strip_all_tags( wc_price( $used, array( 'currency' => $order->get_currency() ) ) ),
				$coupon->get_code(),
				wp_strip_all_tags( wc_price( $remainder, array( 'currency' => $order->get_currency() ) ) ),
				$new->get_code()
			) );
			self::send_remainder_email( $order, $new, $remainder );
		}
		if ( $codes ) {
			$order->update_meta_data( '_hupiko_remainder_issued', 1 );
			$order->update_meta_data( '_hupiko_remainder_codes', $codes );
			$order->save();
		}
	}

	private static function send_remainder_email( $order, $coupon, $amount ) {
		$email = $order->get_billing_email();
		if ( ! $email ) {
			return;
		}
		$expires = $coupon->get_date_expires();
		/* translators: %s: coupon code */
		$subject = sprintf( __( 'Your remaining coupon balance: %s', 'hupiko' ), $coupon->get_code() );
		/* translators: 1: coupon code, 2: coupon amount, 3: optional validity line */
		$body = sprintf(
			__( "Hello,\n\nYour order used part of your return coupon. A new coupon was created for the remaining balance:\n\nCoupon code: %1\$s\nAmount: %2\$s\n%3\$s\nYou can use this code on your next order.", 'hupiko' ),
			$coupon->get_code(),
			wp_strip_all_tags( wc_price( $amount, array( 'currency' => $order->get_currency() ) ) ),
			/* translators: %s: expiry date */

			/* translators: %s: expiry date */
			$expires ? sprintf( __( 'Valid until: %s', 'hupiko' ), date_i18n( wc_date_format(), $expires->getTimestamp() - DAY_IN_SECONDS ) ) . "\n" : ''
		);
		wp_mail( $email, $subject, $body );
	}

	public static function revoke_remainder( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_meta( '_hupiko_remainder_issued' ) ) {
			return;
		}
		foreach ( (array) $order->get_meta( '_hupiko_remainder_codes' ) as $code ) {
			$coupon_id = wc_get_coupon_id_by_code( $code );
			$coupon    = $coupon_id ? new WC_Coupon( $coupon_id ) : null;
			if ( ! $coupon ) {
				continue;
			}
			if ( $coupon->get_usage_count() > 0 ) {
				/* translators: %s: coupon code */
				$order->add_order_note( sprintf( __( 'Hupiko: the order was cancelled but the remaining balance coupon %s has already been used - review it manually from WooCommerce > Coupons.', 'hupiko' ), $code ) );
				continue;
			}
			$coupon->delete( true );
			/* translators: %s: coupon code */
			$order->add_order_note( sprintf( __( 'Hupiko: the order was cancelled; the original return coupon is usable again, so the remaining balance coupon %s was cancelled.', 'hupiko' ), $code ) );
		}
		$order->delete_meta_data( '_hupiko_remainder_issued' );
		$order->delete_meta_data( '_hupiko_remainder_codes' );
		$order->save();
	}

	private static function unique_code( $prefix ) {
		$pool = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		do {
			$rand = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$rand .= $pool[ wp_rand( 0, strlen( $pool ) - 1 ) ];
			}
			$code = $prefix ? $prefix . '-' . $rand : $rand;
		} while ( wc_get_coupon_id_by_code( $code ) );

		return $code;
	}

	public static function admin_assets( $hook ) {
		if ( 'woocommerce_page_' . Hupiko_Settings::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}

	private static function coupon_label( $code, &$found = null ) {
		$id = wc_get_coupon_id_by_code( $code );
		if ( ! $id ) {
			$found = false;
			/* translators: %s: coupon code */
			return sprintf( __( '%s (not found)', 'hupiko' ), $code );
		}
		$found  = true;
		$coupon = new WC_Coupon( $id );

		$amount = html_entity_decode( wp_strip_all_tags( self::coupon_amount_label( $coupon, true ) ), ENT_QUOTES, 'UTF-8' );
		if ( '' === $amount || $amount === $coupon->get_code() ) {
			return $code;
		}
		/* translators: 1: coupon code, 2: short discount summary (e.g. "10% off") */
		return sprintf( __( '%1$s (%2$s)', 'hupiko' ), $code, $amount );
	}

	public static function render_coupon_select_field( $value ) {
		$requires = isset( $value['custom_attributes']['data-hupiko-requires'] ) ? $value['custom_attributes']['data-hupiko-requires'] : '';
		$codes    = self::raw_auto_codes();
		$missing = array();
		?>
		<tr>
			<th scope="row" class="titledesc"><?php echo esc_html( $value['title'] ); ?></th>
			<td class="forminp">
				<?php

 ?>
				<select multiple="multiple" class="wc-product-search hupiko-coupon-select"
					name="hupiko_coupons_auto_code[]" id="hupiko_coupons_auto_code"
					style="width:100%;max-width:480px;"
					data-placeholder="<?php echo esc_attr__( 'Search for a coupon…', 'hupiko' ); ?>"
					data-action="hupiko_json_search_coupons" data-allow_clear="true"
					data-minimum_input_length="1"<?php echo '' !== $requires ? ' data-hupiko-requires="' . esc_attr( $requires ) . '"' : ''; ?>>
					<?php foreach ( $codes as $code ) : ?>
						<?php
						$found = false;
						$label = self::coupon_label( $code, $found );
						if ( ! $found ) {
							$missing[] = $code;
						}
						?>
						<option value="<?php echo esc_attr( $code ); ?>" selected="selected"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( $missing ) : ?>
					<p class="description" style="color:#b32d2e;margin-top:6px;">
						<?php
						echo esc_html( sprintf(
							/* translators: %s: comma separated list of coupon codes */
							_n(
								'This code no longer matches a coupon: %s.',
								'These codes no longer match a coupon: %s.',
								count( $missing ),
								'hupiko'
							),
							implode( ', ', $missing )
						) );
						?>
						<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=shop_coupon' ) ); ?>" target="_blank"><?php echo esc_html__( 'Create a new coupon', 'hupiko' ); ?></a>
					</p>
				<?php endif; ?>
				<?php

				$free_ship_codes = false;
				foreach ( $codes as $code ) {
					$cid = wc_get_coupon_id_by_code( $code );
					if ( $cid && ( new WC_Coupon( $cid ) )->get_free_shipping() ) {
						$free_ship_codes = true;
						break;
					}
				}
				if ( $free_ship_codes ) {
					echo wp_kses_post( self::free_shipping_warning_html() );
				}
				?>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description" style="margin-top:6px;"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function ajax_search_coupons() {
		check_ajax_referer( 'search-products', 'security' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( -1 );
		}
		$term = isset( $_GET['term'] ) ? (string) sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
		if ( '' === $term ) {
			wp_send_json( array() );
		}

		$ids = get_posts( array(
			'post_type'        => 'shop_coupon',
			'post_status'      => 'publish',
			'posts_per_page'   => 30,
			's'                => $term,
			'search_columns'   => array( 'post_title' ),
			'orderby'          => 'title',
			'order'            => 'ASC',
			'no_found_rows'    => true,
			'suppress_filters' => false,
			'fields'           => 'ids',
		) );
		$out = array();
		foreach ( $ids as $pid ) {
			$code = trim( get_the_title( $pid ) );
			if ( '' === $code || isset( $out[ $code ] ) ) {
				continue;
			}

			$found = false;
			$out[ $code ] = esc_html( self::coupon_label( $code, $found ) );
		}
		wp_send_json( $out );
	}

	public static function unknown_codes_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'woocommerce_page_' . Hupiko_Settings::SLUG !== $screen->id ) {
			return;
		}
		$key     = 'hupiko_coupons_unknown_' . get_current_user_id();
		$unknown = get_transient( $key );
		if ( ! $unknown || ! is_array( $unknown ) ) {
			return;
		}
		delete_transient( $key );

		Hupiko_Settings::queue_toast(
			'warning',
			sprintf(
				/* translators: %s: comma separated list of coupon codes */
				_n(
					'This automatic coupon code does not match any coupon: %s.',
					'These automatic coupon codes do not match any coupon: %s.',
					count( $unknown ),
					'hupiko'
				),
				implode( ', ', $unknown )
			),
			array(
				'url'     => admin_url( 'post-new.php?post_type=shop_coupon' ),
				'label'   => __( 'Create a new coupon', 'hupiko' ),
				'new_tab' => true,
			)
		);
	}

	public static function coupon_free_shipping_ready() {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return true;
		}
		$zones   = WC_Shipping_Zones::get_zones();
		$zones[] = array( 'zone_id' => 0 );
		foreach ( $zones as $zone ) {
			$obj = WC_Shipping_Zones::get_zone( (int) ( $zone['zone_id'] ?? ( $zone['id'] ?? 0 ) ) );
			if ( ! $obj ) {
				continue;
			}
			foreach ( $obj->get_shipping_methods( true ) as $method ) {
				if ( 'free_shipping' === $method->id && in_array( (string) $method->get_option( 'requires', '' ), array( 'coupon', 'either', 'both' ), true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	public static function free_shipping_warning_html() {
		if ( self::coupon_free_shipping_ready() ) {
			return '';
		}
		return '<p class="description hupiko-free-ship-warn" style="color:#8a6116;margin-top:6px;">'
			. esc_html__( 'Free shipping coupons do not make shipping free on this store yet: no shipping zone has a "Free shipping" method that requires a coupon, so customers still pay the shipping charge.', 'hupiko' )
			. ' <a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '" target="_blank">'
			. esc_html__( 'Add one in WooCommerce > Settings > Shipping', 'hupiko' ) . '</a>'
			. ' ' . esc_html__( '(method "Free shipping", requirement "A valid free shipping coupon").', 'hupiko' )
			. '</p>';
	}

	public static function free_shipping_note_html() {
		$warn = self::free_shipping_warning_html();
		if ( '' !== $warn ) {
			return $warn;
		}
		return '<p class="description hupiko-free-ship-note">'
			. esc_html__( 'Works when a shipping zone has a "Free shipping" method whose requirement is "A valid free shipping coupon".', 'hupiko' )
			. ' <a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '" target="_blank">'
			. esc_html__( 'WooCommerce > Settings > Shipping', 'hupiko' ) . '</a>'
			. '</p>';
	}

	public static function settings_sections() {
		return array(
			'coupons_auto' => __( 'Automatic Coupons', 'hupiko' ),
			'coupons_bulk' => __( 'Generate Coupons in Bulk', 'hupiko' ),
		);
	}

	public static function hub_rows() {
		$rows = array();
		$now  = time();
		foreach ( self::auto_codes() as $code ) {
			$id     = wc_get_coupon_id_by_code( $code );
			$coupon = $id ? new WC_Coupon( $id ) : null;
			$status = 'active';
			$warn   = '';
			$offer  = '';
			if ( ! $coupon ) {
				$status = 'incomplete';
				$warn   = __( 'No coupon with this code exists, so it cannot be applied.', 'hupiko' );
			} else {
				$offer   = html_entity_decode( wp_strip_all_tags( self::coupon_amount_label( $coupon, true ) ), ENT_QUOTES, 'UTF-8' );
				$expires = $coupon->get_date_expires();
				if ( $expires && $now > $expires->getTimestamp() ) {
					$status = 'ended';
				} elseif ( $coupon->get_usage_limit() > 0 && $coupon->get_usage_count() >= $coupon->get_usage_limit() ) {
					$status = 'ended';
					$warn   = __( 'The coupon usage limit is used up.', 'hupiko' );
				}
			}
			$rows[] = array(
				'code'   => $code,
				'name'   => $code,
				'scope'  => __( 'Cart', 'hupiko' ),
				'offer'  => $offer,
				'status' => $status,
				'warn'   => $warn,
			);
		}
		return $rows;
	}

	public static function settings_fields() {

		if ( 'coupons_auto' !== Hupiko_Settings::current_section() ) {
			return array();
		}
		return array(
			array(
				'title' => __( 'Automatic Coupons', 'hupiko' ),
				'desc'  => Hupiko_Settings::flow_notice()
					. __( 'When to use this: for a discount tied to a minimum cart total (e.g. 100 TL off orders over 1,000 TL).', 'hupiko' ) . ' '
					. Hupiko_Discounts_Hub::see_also( 'coupons_auto' ),
				'type'  => 'title',
				'id'    => 'hupiko_coupons_section',
			),
			array(
				'title'       => __( 'Coupon codes to apply automatically', 'hupiko' ),
				'desc'        => __( 'Pick the coupons to apply automatically from your existing coupons.', 'hupiko' ),
				'hupiko_more' => __( 'Search and pick from your existing coupons; only one of them is in the cart at a time - the one with the biggest discount the cart qualifies for, so the tiers switch by themselves as the cart grows or shrinks - and they appear as steps of the "Cart Rewards" bar on product pages and at the top of the cart page. Example: for 100 TL off orders over 1,000 TL, create a coupon with a 1,000 TL minimum and pick it here. Leave the list empty to turn automatic coupons off.', 'hupiko' ),
				'id'          => 'hupiko_coupons_auto_code',
				'type'        => 'hupiko_coupon_select',
				'default'     => '',
			),
			array(
				'title'             => __( 'Application mode', 'hupiko' ),

				'desc'              => __( 'Choose whether the coupon goes into the cart by itself or the customer applies it.', 'hupiko' ),
				'hupiko_more'       => __( '"Apply automatically": a coupon whose conditions are met goes into the cart by itself. "The customer applies it": nothing goes into the cart by itself; the coupon waits in the cart rewards with a "Use coupon" button. Where the cart rewards appear is set under Discounts > Overview > Cart Rewards.', 'hupiko' ),
				'id'                => 'hupiko_coupons_auto_mode',
				'type'              => 'select',
				'default'           => 'auto',
				'options'           => array(
					'auto' => __( 'Apply automatically', 'hupiko' ),
					'show' => __( 'The customer applies it (Use coupon button)', 'hupiko' ),
				),
			),

			array(
				'title'    => __( 'Coupon application via link', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'Visitors arriving with a link like <code>site.com/?coupon=CODE</code> get that coupon applied to their cart.', 'hupiko' ),
				'hupiko_more' => __( 'If the cart is empty the coupon is held and applied when the first product is added.', 'hupiko' ),
				'id'       => 'hupiko_coupons_url_enabled',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_coupons_section',
			),
			array(
				'title' => __( 'Combining', 'hupiko' ),
				'type'  => 'title',
				'desc'  => '',
				'id'    => 'hupiko_coupons_combine_section',
			),
			array(
				'type' => 'hupiko_coupons_combine',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_coupons_combine_section',
			),
		);
	}

	public static function render_combine_field( $value ) {
		$guard = 'yes' === get_option( 'hupiko_bundles_coupon_guard', 'no' );
		$rows  = array(
			array(
				__( 'With campaigns', 'hupiko' ),
				esc_html__( 'Coupons apply on top of the campaign price: with a 30% campaign and a 20% coupon, a 200 TL product drops to 140 TL and then to 112 TL.', 'hupiko' )
					. Hupiko_Discounts_Hub::combine_link( 'general', 'hupiko_campaigns_rules_section-description', __( 'Campaign rules', 'hupiko' ) ),
			),
			array(
				__( 'With Buy More Pay Less', 'hupiko' ),
				esc_html( $guard
					? __( 'Default: percentage coupons do not discount Buy More Pay Less items again.', 'hupiko' )
					: __( 'Default: coupons apply on top of the Buy More Pay Less price.', 'hupiko' ) )
					. ' ' . esc_html__( 'Each Buy More Pay Less rule can choose otherwise under its Combining section; fixed-amount coupons always apply.', 'hupiko' )
					. Hupiko_Discounts_Hub::combine_link( 'offers', 'hupiko_bundles_coupon_guard', __( 'Coupon guard', 'hupiko' ) ),
			),
			array(
				__( 'With cart gifts', 'hupiko' ),
				esc_html__( 'Gift levels look at the cart after coupon discounts, except these automatic coupons: a coupon entered by the customer that takes the cart below a level removes that reward.', 'hupiko' )
					. Hupiko_Discounts_Hub::combine_link( 'unlocks', 'hupiko_bundles_unlocks_section-description', __( 'Cart gift levels', 'hupiko' ) ),
			),
			array(
				__( 'With other coupons', 'hupiko' ),
				esc_html__( 'An "individual use only" coupon is skipped while another coupon is in the cart.', 'hupiko' ),
			),
		);
		foreach ( $rows as $row ) {
			echo '<tr><th scope="row" class="titledesc">' . esc_html( $row[0] ) . '</th><td class="forminp"><p class="hupiko-combine-text">' . wp_kses_post( $row[1] ) . '</p></td></tr>';
		}
		echo '<tr><th scope="row" class="titledesc"></th><td class="forminp">' . wp_kses_post( Hupiko_Discounts_Hub::payment_combine_note() ) . '</td></tr>';
	}

	public static function settings_extra() {

		if ( 'coupons_bulk' !== Hupiko_Settings::current_section() ) {
			return;
		}

		Hupiko_Settings::tool_card_open();
		?>
		<?php  ?>
		<p class="description" style="margin-top:0;"><?php echo esc_html__( 'When to use this: when you need many separate codes at once, e.g. 50 single-use codes for an Instagram giveaway. For one coupon that applies by itself in the cart, use Automatic Coupons.', 'hupiko' ); ?>
			<?php echo esc_html__( 'Coupons are created under WooCommerce &gt; Marketing &gt; Coupons; the code list downloads as a CSV.', 'hupiko' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="hupiko-bulk-form">
			<?php wp_nonce_field( 'hupiko-bulk-coupons' ); ?>
			<input type="hidden" name="action" value="hupiko_bulk_coupons">
			<table class="form-table">
				<tr>
					<th><label for="hupiko_bulk_count"><?php echo esc_html__( 'Quantity', 'hupiko' ); ?></label></th>
					<td><input type="number" name="hupiko_bulk_count" id="hupiko_bulk_count" value="10" min="1" max="500" class="small-text"> <span class="description"><?php echo esc_html__( '(maximum 500)', 'hupiko' ); ?></span></td>
				</tr>
				<tr>
					<th><label for="hupiko_bulk_prefix"><?php echo esc_html__( 'Code prefix', 'hupiko' ); ?></label></th>
					<td><input type="text" name="hupiko_bulk_prefix" id="hupiko_bulk_prefix" value="HUPIKO" class="regular-text"> <span class="description"><?php echo esc_html__( 'E.g. HUPIKO → HUPIKO-A3K9ZP', 'hupiko' ); ?></span></td>
				</tr>
				<tr>
					<th><label for="hupiko_bulk_type"><?php echo esc_html__( 'Discount type', 'hupiko' ); ?></label></th>
					<td>
						<select name="hupiko_bulk_type" id="hupiko_bulk_type">
							<option value="percent"><?php echo esc_html__( 'Percentage discount (%)', 'hupiko' ); ?></option>
							<option value="fixed_cart"><?php echo esc_html__( 'Fixed cart discount (₺)', 'hupiko' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th><label for="hupiko_bulk_amount"><?php echo esc_html__( 'Discount amount', 'hupiko' ); ?></label></th>
					<td><input type="text" name="hupiko_bulk_amount" id="hupiko_bulk_amount" value="10" class="small-text"></td>
				</tr>
				<tr>
					<th><label for="hupiko_bulk_min_spend"><?php echo esc_html__( 'Minimum cart total', 'hupiko' ); ?></label></th>
					<td><input type="text" name="hupiko_bulk_min_spend" id="hupiko_bulk_min_spend" value="" class="small-text"> <span class="description"><?php echo esc_html__( 'Empty = no condition', 'hupiko' ); ?></span></td>
				</tr>
				<tr>
					<th><label for="hupiko_bulk_expiry_days"><?php echo esc_html__( 'Validity (days)', 'hupiko' ); ?></label></th>
					<td><input type="number" name="hupiko_bulk_expiry_days" id="hupiko_bulk_expiry_days" value="30" min="0" class="small-text"> <span class="description"><?php echo esc_html__( '0 = no expiry', 'hupiko' ); ?></span></td>
				</tr>
				<tr>
					<?php  ?>
					<th><label for="hupiko_bulk_usage_limit"><?php echo esc_html__( 'Uses per code', 'hupiko' ); ?></label></th>
					<td><input type="number" name="hupiko_bulk_usage_limit" id="hupiko_bulk_usage_limit" value="1" min="0" class="small-text"> <span class="description"><?php echo esc_html__( '1 = single use; 0 = unlimited', 'hupiko' ); ?>
</span></td>
				</tr>
				<tr>
					<th><label for="hupiko_bulk_product_cats"><?php echo esc_html__( 'Category restriction', 'hupiko' ); ?></label></th>
					<td>
						<?php  ?>
						<select class="wc-category-search" multiple="multiple" name="hupiko_bulk_product_cats[]" id="hupiko_bulk_product_cats"
							style="width:100%;max-width:480px;" data-placeholder="<?php echo esc_attr__( 'Search for a category…', 'hupiko' ); ?>"
							data-action="woocommerce_json_search_categories" data-return_id="1" data-minimum_input_length="2"></select>
						<p class="description"><?php echo esc_html__( 'Empty = no restriction. The coupons only apply to products in the selected categories, subcategories included.', 'hupiko' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php echo esc_html__( 'Options', 'hupiko' ); ?></th>
					<?php
 ?>
					<td class="hupiko-bulk-options">
						<label><input type="checkbox" name="hupiko_bulk_individual" value="1" checked> <?php echo esc_html__( 'Cannot be used together with another coupon', 'hupiko' ); ?></label>
						<label><input type="checkbox" name="hupiko_bulk_free_shipping" value="1"> <?php echo esc_html__( 'Grant free shipping', 'hupiko' ); ?></label>
						<?php echo wp_kses_post( self::free_shipping_note_html() ); ?>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Generate Coupons and Download CSV', 'hupiko' ), 'secondary', 'hupiko_bulk_submit' ); ?>
			<?php  ?>
			<p class="description hupiko-bulk-submit-note"><?php echo esc_html__( 'This button creates the coupons right away. The settings Save button does not use this form.', 'hupiko' ); ?></p>

		</form>
		<?php
		Hupiko_Settings::tool_card_close();

		$inline_vars = array(
			/* translators: %d: number of coupons */
			'__HUPIKO_JS_0__' => wp_json_encode( __( 'This will create %d real coupons under WooCommerce > Marketing > Coupons. Continue?', 'hupiko' ) ),
		);
		$inline_js = <<<'HUPIKOJS'
		( function () {
			var f = document.getElementById( 'hupiko-bulk-form' );
			if ( ! f ) { return; }
			var tpl = __HUPIKO_JS_0__;
			var approved = false;
			f.addEventListener( 'submit', function ( e ) {
				if ( approved ) { approved = false; return; }
				var field = document.getElementById( 'hupiko_bulk_count' );
				var n = field ? ( parseInt( field.value, 10 ) || 0 ) : 0;
				if ( n <= 50 ) { return; }
				var msg = tpl.replace( '%d', n );
				if ( ! window.hupikoConfirm ) {
					if ( ! window.confirm( msg ) ) { e.preventDefault(); }
					return;
				}
				e.preventDefault();
				var submitter = e.submitter || f.querySelector( '[name="hupiko_bulk_submit"]' );
				window.hupikoConfirm( {
					message: msg,
					tone: 'default',
					confirmLabel: submitter ? ( submitter.value || submitter.textContent ) : ''
				}, function () {
					approved = true;
					if ( f.requestSubmit ) {
						f.requestSubmit( submitter || undefined );
					} else {
						f.submit();
					}
				} );
			} );
		} )();
HUPIKOJS;
		wp_print_inline_script_tag( strtr( $inline_js, $inline_vars ) );
	}
}
