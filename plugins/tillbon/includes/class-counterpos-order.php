<?php
/**
 * Turning a till basket into a WooCommerce order.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order creation.
 */
class CounterPOS_Order {

	/**
	 * Tell WooCommerce the sale was made at the counter.
	 *
	 * WooCommerce 10 and newer know a "pos" origin and show it as Point of
	 * Sale in the order list and in their attribution reports. Without it a
	 * till sale shows up as "Unknown", because it comes in through REST and
	 * not through the checkout or the order edit screen. Older WooCommerce
	 * versions still show "Unknown", which is no worse than before.
	 *
	 * @param WC_Order $order The order.
	 */
	public static function mark_origin( $order ) {
		// WooCommerce lets the prefix of its attribution fields be filtered.
		$prefix = trim( (string) apply_filters( 'wc_order_attribution_tracking_field_prefix', 'wc_order_attribution_' ), '_' );
		$order->update_meta_data( '_' . $prefix . '_source_type', 'pos' );
	}

	/**
	 * Create the order for a basket.
	 *
	 * @param array  $items    List of array( id, qty ).
	 * @param float  $discount Discount on the whole sale, in shop currency.
	 * @param string $note     Free note from the till.
	 * @param array  $customer Chosen customer: user_id, or email for a guest.
	 * @param string $discount_type 'percent' or 'amount' (amount includes VAT).
	 * @param string $payment  Payment method chosen at the till.
	 * @param array  $extra    Whatever add-ons put on the sale in the browser.
	 * @return WC_Order|WP_Error
	 */
	public static function create( array $items, $discount = 0.0, $note = '', array $customer = array(), $discount_type = 'amount', $payment = '', array $extra = array() ) {
		if ( ! $items ) {
			return new WP_Error( 'counterpos_empty', __( 'There is nothing in the basket.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$settings = CounterPOS_Settings::all();

		$klant_id = absint( $customer['user_id'] ?? 0 );
		if ( ! $klant_id && ! isset( $customer['email'] ) ) {
			$klant_id = absint( $settings['customer_id'] );
		}

		$order = wc_create_order(
			array(
				'customer_id' => $klant_id,
				'created_via' => 'counter-pos',
			)
		);

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		// The details are read from the shop, never taken from the till, so a
		// tampered request cannot write someone else's address onto an order.
		self::apply_customer( $order, $klant_id, isset( $customer['email'] ) ? (string) $customer['email'] : '' );

		foreach ( $items as $item ) {
			$product = wc_get_product( absint( $item['id'] ?? 0 ) );
			$qty     = (int) ( $item['qty'] ?? 0 );

			if ( ! $product || $qty < 1 ) {
				$order->delete( true );
				return new WP_Error( 'counterpos_bad_item', __( 'One of the lines no longer points at a sellable product.', 'tillbon' ), array( 'status' => 400 ) );
			}

			$order->add_product( $product, $qty );
		}

		self::apply_discount( $order, $discount, $discount_type );

		// Only a method the shop actually offers, never whatever the browser sent.
		$toegestaan = CounterPOS_Settings::payment_methods();
		$betaling   = in_array( $payment, $toegestaan, true ) ? $payment : reset( $toegestaan );

		$order->set_payment_method( 'counter-pos' );
		$order->set_payment_method_title( $betaling );
		$order->calculate_totals();

		if ( $note ) {
			$order->add_order_note( sanitize_textarea_field( $note ) );
		}

		$order->update_meta_data( '_counterpos', COUNTERPOS_VERSION );
		self::mark_origin( $order );
		CounterPOS_Shift::stamp( $order );
		$order->set_date_paid( time() );
		$order->save();

		/**
		 * Fires just before the till order gets its final status.
		 *
		 * @param WC_Order $order The order.
		 * @param array    $extra What add-ons sent along from the till, unvalidated.
		 */
		do_action( 'counterpos_before_complete', $order, $extra );

		// Moving to processing or completed is what makes WooCommerce book the
		// stock off, so the status is deliberately the last thing we set.
		$order->update_status(
			$settings['order_status'],
			__( 'Sold at the counter.', 'tillbon' ),
			true
		);

		return $order;
	}

	/**
	 * Take the discount off the sale.
	 *
	 * Not as a negative fee: a fee carries one tax rate, so "ten euro off"
	 * came out as 12.10 off once VAT was added, which is not what anyone means
	 * at a counter. Instead every line is scaled down by the same ratio, so
	 * each article keeps its own rate and the amount the customer hands over
	 * drops by exactly what was typed.
	 *
	 * @param WC_Order $order  The order, with its products already on it.
	 * @param float    $amount Percentage, or an amount including VAT.
	 * @param string   $type   'percent' or 'amount'.
	 */
	private static function apply_discount( $order, $amount, $type ) {
		$amount = (float) $amount;
		if ( $amount <= 0 ) {
			return;
		}

		// First pass, so the totals including tax are known.
		$order->calculate_totals();

		if ( 'percent' === $type ) {
			$deel = min( 100.0, $amount ) / 100;
		} else {
			$totaal = (float) $order->get_total();
			if ( $totaal <= 0 ) {
				return;
			}
			$deel = min( 1.0, $amount / $totaal );
		}

		if ( $deel <= 0 ) {
			return;
		}

		foreach ( $order->get_items() as $item ) {
			// The subtotal stays at the undiscounted value: WooCommerce reads
			// the gap between subtotal and total as the discount and shows it.
			$item->set_total( (float) $item->get_total() * ( 1 - $deel ) );
		}

		$order->calculate_totals();
		$order->update_meta_data( '_counterpos_discount', $amount );
		$order->update_meta_data( '_counterpos_discount_type', 'percent' === $type ? 'percent' : 'amount' );
	}

	/**
	 * Recent sales made at this till, newest first.
	 *
	 * @param int $limit How many.
	 * @return array[]
	 */
	public static function recent( $limit = 20 ) {
		$orders = wc_get_orders(
			array(
				'limit'       => max( 1, min( 50, (int) $limit ) ),
				'orderby'     => 'date',
				'order'       => 'DESC',
				'created_via' => 'counter-pos',
			)
		);

		$lijst = array();
		foreach ( (array) $orders as $order ) {
			$lijst[] = self::summary( $order );
		}
		return $lijst;
	}

	/**
	 * Find the sale a customer brings something back from.
	 *
	 * Three ways in, tried in this order: the barcode on the receipt, the
	 * sale number typed in, or the barcode of the article itself. The last
	 * one is for the customer who lost the receipt: it lists the recent till
	 * sales that had that article in them, newest first.
	 *
	 * @param string $code What was scanned or typed.
	 * @return array{orders: array[], product: string}
	 */
	public static function find_for_return( $code ) {
		$code  = CounterPOS_Lookup::clean( $code );
		$lijst = array();

		if ( '' === $code ) {
			return array(
				'orders'  => array(),
				'product' => '',
			);
		}

		$uit_bon = CounterPOS_Receipt::order_from_code( $code );
		$nummer  = $uit_bon ? $uit_bon : ( ctype_digit( $code ) && strlen( $code ) <= 9 ? (int) $code : 0 );
		if ( $nummer ) {
			$order = wc_get_order( $nummer );
			if ( $order && ! $order instanceof WC_Order_Refund && 'counter-pos' === $order->get_created_via() && 'trash' !== $order->get_status() ) {
				$lijst[] = self::summary( $order );
			}
			if ( $uit_bon || $lijst ) {
				return array(
					'orders'  => $lijst,
					'product' => '',
				);
			}
		}

		$product = CounterPOS_Lookup::find( $code );
		if ( ! $product ) {
			return array(
				'orders'  => array(),
				'product' => '',
			);
		}

		$gezocht = $product->get_id();
		$orders  = wc_get_orders(
			array(
				'limit'        => 300,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'created_via'  => 'counter-pos',
				'date_created' => '>=' . gmdate( 'Y-m-d', time() - 120 * DAY_IN_SECONDS ),
			)
		);

		foreach ( (array) $orders as $order ) {
			if ( in_array( $order->get_status(), array( 'trash', 'cancelled', 'failed' ), true ) ) {
				continue;
			}
			foreach ( $order->get_items() as $item ) {
				if ( (int) $item->get_product_id() === $gezocht || (int) $item->get_variation_id() === $gezocht ) {
					$lijst[] = self::summary( $order );
					break;
				}
			}
			if ( count( $lijst ) >= 20 ) {
				break;
			}
		}

		return array(
			'orders'  => $lijst,
			'product' => wp_strip_all_tags( $product->get_name() ),
		);
	}

	/**
	 * Figures for today, for the start screen.
	 *
	 * @return array
	 */
	public static function today() {
		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'created_via'  => 'counter-pos',
				'date_created' => '>=' . gmdate( 'Y-m-d', current_time( 'timestamp' ) ), // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
			)
		);

		// Net of what was paid back, the same way the day close counts it, so
		// the start screen and the day close never disagree about today.
		$totaal = 0.0;
		$aantal = 0;
		foreach ( (array) $orders as $order ) {
			if ( in_array( $order->get_status(), array( 'trash', 'cancelled', 'failed' ), true ) ) {
				continue;
			}
			$totaal += (float) $order->get_total() - (float) $order->get_total_refunded();
			++$aantal;
		}

		return array(
			'count' => $aantal,
			'total' => round( $totaal, 2 ),
		);
	}

	/**
	 * Short description of an order for a list.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function summary( $order ) {
		$naam  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$datum = $order->get_date_created();

		return array(
			'id'       => $order->get_id(),
			'number'   => $order->get_order_number(),
			'date'     => $datum ? $datum->date_i18n( 'd/m H:i' ) : '',
			'total'    => (float) $order->get_total(),
			'status'   => $order->get_status(),
			'status_label' => wc_get_order_status_name( $order->get_status() ),
			'customer' => $naam,
			'items'    => count( $order->get_items() ),
			'editable' => 'counter-pos' === $order->get_created_via(),
			'receipt'  => CounterPOS_Receipt::url( $order->get_id() ),
			'refunded' => (float) $order->get_total_refunded(),
			'payment'  => $order->get_payment_method_title(),
		);
	}

	/**
	 * Everything the till needs to reopen a sale.
	 *
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function detail( $order_id ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return new WP_Error( 'counterpos_no_order', __( 'That sale no longer exists.', 'tillbon' ), array( 'status' => 404 ) );
		}
		if ( 'counter-pos' !== $order->get_created_via() ) {
			return new WP_Error( 'counterpos_not_ours', __( 'This order was not made at the till, so it can only be changed in WooCommerce itself.', 'tillbon' ), array( 'status' => 400 ) );
		}
		if ( 'trash' === $order->get_status() ) {
			return new WP_Error( 'counterpos_trashed', __( 'This sale is in the trash. Restore it first if you want to change it.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$regels = array();
		foreach ( $order->get_items() as $item ) {
			$product_id = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
			$product    = wc_get_product( $product_id );
			$regel      = $product ? CounterPOS_Lookup::to_line( $product ) : array(
				'id'    => $product_id,
				'name'  => $item->get_name(),
				'sku'   => '',
				'price' => 0,
				'stock' => null,
				'image' => '',
			);
			$regel['qty']          = $item->get_quantity();
			$regel['item_id']      = $item->get_id();
			$regel['qty_refunded'] = (int) abs( (float) $order->get_qty_refunded_for_item( $item->get_id() ) );
			$regel['line_total']   = (float) $item->get_total() + (float) $item->get_total_tax();
			$regels[]              = $regel;
		}

		$korting = (float) $order->get_meta( '_counterpos_discount' );
		$soort   = (string) $order->get_meta( '_counterpos_discount_type' );

		$klant = null;
		if ( $order->get_customer_id() ) {
			$klant = CounterPOS_Lookup::customer_line( $order->get_customer_id() );
		}

		$samenvatting                    = self::summary( $order );
		$samenvatting['lines']           = $regels;
		$samenvatting['discount']        = $korting;
		$samenvatting['discount_type']   = 'percent' === $soort ? 'percent' : 'amount';
		$samenvatting['customer_record'] = $klant;
		$samenvatting['refunded']        = (float) $order->get_total_refunded();
		$samenvatting['payment']         = $order->get_payment_method_title();

		return $samenvatting;
	}

	/**
	 * Change a sale that was already booked.
	 *
	 * Stock only moves when the order is in a state where WooCommerce has
	 * already taken it off; on a pending sale the numbers are left alone.
	 *
	 * @param int    $order_id Order id.
	 * @param array  $items    New basket.
	 * @param float  $discount Discount.
	 * @param string $note     Note to append.
	 * @param string $discount_type 'percent' or 'amount' (amount includes VAT).
	 * @return WC_Order|WP_Error
	 */
	public static function update( $order_id, array $items, $discount = 0.0, $note = '', $discount_type = 'amount' ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return new WP_Error( 'counterpos_no_order', __( 'That sale no longer exists.', 'tillbon' ), array( 'status' => 404 ) );
		}
		if ( 'counter-pos' !== $order->get_created_via() ) {
			return new WP_Error( 'counterpos_not_ours', __( 'This order was not made at the till, so it can only be changed in WooCommerce itself.', 'tillbon' ), array( 'status' => 400 ) );
		}
		if ( 'trash' === $order->get_status() ) {
			return new WP_Error( 'counterpos_trashed', __( 'This sale is in the trash. Restore it first if you want to change it.', 'tillbon' ), array( 'status' => 400 ) );
		}
		if ( ! $items ) {
			return new WP_Error( 'counterpos_empty', __( 'There is nothing in the basket.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$telt_mee = in_array( $order->get_status(), array( 'processing', 'completed', 'on-hold' ), true );

		$oud = array();
		foreach ( $order->get_items() as $item ) {
			$pid = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
			$oud[ $pid ] = ( $oud[ $pid ] ?? 0 ) + $item->get_quantity();
		}

		foreach ( $order->get_items( array( 'line_item', 'fee' ) ) as $item_id => $item ) {
			$order->remove_item( $item_id );
		}

		$nieuw = array();
		foreach ( $items as $regel ) {
			$product = wc_get_product( absint( $regel['id'] ?? 0 ) );
			$aantal  = (int) ( $regel['qty'] ?? 0 );
			if ( ! $product || $aantal < 1 ) {
				return new WP_Error( 'counterpos_bad_item', __( 'One of the lines no longer points at a sellable product.', 'tillbon' ), array( 'status' => 400 ) );
			}
			$order->add_product( $product, $aantal );
			$nieuw[ $product->get_id() ] = ( $nieuw[ $product->get_id() ] ?? 0 ) + $aantal;
		}

		$order->delete_meta_data( '_counterpos_discount' );
		$order->delete_meta_data( '_counterpos_discount_type' );
		self::apply_discount( $order, $discount, $discount_type );

		$order->calculate_totals();
		if ( $note ) {
			$order->add_order_note( sanitize_textarea_field( $note ) );
		}
		$order->save();

		if ( $telt_mee ) {
			foreach ( array_keys( $oud + $nieuw ) as $pid ) {
				$verschil = ( $nieuw[ $pid ] ?? 0 ) - ( $oud[ $pid ] ?? 0 );
				if ( ! $verschil ) {
					continue;
				}
				$product = wc_get_product( $pid );
				if ( $product && $product->managing_stock() ) {
					wc_update_product_stock( $product, abs( $verschil ), $verschil > 0 ? 'decrease' : 'increase' );
				}
			}
		}

		$order->add_order_note( __( 'Changed at the till.', 'tillbon' ) );

		return $order;
	}

	/**
	 * Take goods back and pay the customer out.
	 *
	 * This creates a real WooCommerce refund rather than quietly editing the
	 * sale: the order keeps its history, the refund shows up in the reports,
	 * and the stock of the returned articles goes back on the shelf.
	 *
	 * @param int    $order_id Order id.
	 * @param array  $lines    List of array( item_id, qty ).
	 * @param string $reason   Why it came back.
	 * @param bool   $restock  Put the articles back in stock.
	 * @return WC_Order_Refund|WP_Error
	 */
	public static function refund( $order_id, array $lines, $reason = '', $restock = true ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return new WP_Error( 'counterpos_no_order', __( 'That sale no longer exists.', 'tillbon' ), array( 'status' => 404 ) );
		}
		if ( 'counter-pos' !== $order->get_created_via() ) {
			return new WP_Error( 'counterpos_not_ours', __( 'This order was not made at the till, so it can only be changed in WooCommerce itself.', 'tillbon' ), array( 'status' => 400 ) );
		}
		if ( 'trash' === $order->get_status() ) {
			return new WP_Error( 'counterpos_trashed', __( 'This sale is in the trash. Restore it first if you want to change it.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$regels  = array();
		$bedrag  = 0.0;
		$decimal = wc_get_price_decimals();

		foreach ( $lines as $rij ) {
			$item_id = absint( $rij['item_id'] ?? 0 );
			$aantal  = (int) ( $rij['qty'] ?? 0 );
			if ( $aantal < 1 ) {
				continue;
			}

			$item = $order->get_item( $item_id );
			if ( ! $item ) {
				return new WP_Error( 'counterpos_bad_item', __( 'One of the lines is no longer part of this sale.', 'tillbon' ), array( 'status' => 400 ) );
			}

			$al  = abs( (float) $order->get_qty_refunded_for_item( $item_id ) );
			$max = (int) $item->get_quantity() - (int) $al;
			if ( $aantal > $max ) {
				return new WP_Error(
					'counterpos_too_many',
					sprintf(
						/* translators: 1: article name, 2: how many can still be returned. */
						__( 'You cannot take back more of %1$s than was sold. At most %2$d left.', 'tillbon' ),
						$item->get_name(),
						max( 0, $max )
					),
					array( 'status' => 400 )
				);
			}

			$deel   = $aantal / max( 1, (int) $item->get_quantity() );
			$totaal = round( (float) $item->get_total() * $deel, $decimal );

			$btw     = array();
			$geheven = $item->get_taxes();
			foreach ( (array) ( $geheven['total'] ?? array() ) as $tarief_id => $bedrag_btw ) {
				$btw[ $tarief_id ] = round( (float) $bedrag_btw * $deel, $decimal );
			}

			$regels[ $item_id ] = array(
				'qty'          => $aantal,
				'refund_total' => $totaal,
				'refund_tax'   => $btw,
			);
			$bedrag            += $totaal + array_sum( $btw );
		}

		if ( ! $regels ) {
			return new WP_Error( 'counterpos_nothing_back', __( 'Pick at least one article to take back.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$refund = wc_create_refund(
			array(
				'order_id'       => $order->get_id(),
				'amount'         => round( $bedrag, $decimal ),
				'reason'         => sanitize_text_field( $reason ),
				'line_items'     => $regels,
				'refund_payment' => false,
				// WooCommerce only puts back what it actually took off, so this
				// is safe even on a sale that never reduced stock.
				'restock_items'  => (bool) $restock,
			)
		);

		if ( is_wp_error( $refund ) ) {
			return $refund;
		}

		$order->add_order_note( __( 'Returned at the till.', 'tillbon' ) );

		return $refund;
	}

	/**
	 * Copy the customer's details onto the order, so the sale carries a name
	 * and address rather than just a user id.
	 *
	 * @param WC_Order $order    The order.
	 * @param int      $user_id  Registered customer, or 0.
	 * @param string   $email    Guest email, when no account exists.
	 */
	private static function apply_customer( $order, $user_id, $email = '' ) {
		$velden = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' );

		if ( $user_id ) {
			$klant = new WC_Customer( $user_id );
			foreach ( $velden as $veld ) {
				$lees = "get_billing_$veld";
				$zet  = "set_billing_$veld";
				if ( is_callable( array( $klant, $lees ) ) && is_callable( array( $order, $zet ) ) ) {
					$waarde = $klant->$lees();
					if ( '' !== $waarde && null !== $waarde ) {
						$order->$zet( $waarde );
					}
				}
			}
			if ( ! $order->get_billing_email() ) {
				$gebruiker = get_userdata( $user_id );
				if ( $gebruiker ) {
					$order->set_billing_email( $gebruiker->user_email );
				}
			}
			return;
		}

		if ( ! $email ) {
			return;
		}

		$gast = CounterPOS_Lookup::guest_by_email( $email );
		if ( ! $gast ) {
			return;
		}
		$order->set_billing_email( $gast['email'] );
		if ( $gast['first_name'] ) {
			$order->set_billing_first_name( $gast['first_name'] );
		}
		if ( $gast['last_name'] ) {
			$order->set_billing_last_name( $gast['last_name'] );
		}
		if ( $gast['city'] ) {
			$order->set_billing_city( $gast['city'] );
		}
	}

	/**
	 * Add a new customer from the till.
	 *
	 * A real WooCommerce customer account, so the person is found next time,
	 * can be given a loyalty card and sees their purchases in My account.
	 * WooCommerce normally mails a new account straight away; that only
	 * happens here when the operator ticks it, because someone who just gave
	 * their address at the counter did not ask for an account e-mail.
	 *
	 * An address that already has an account is not an error: that customer
	 * is simply picked.
	 *
	 * @param string $first   First name.
	 * @param string $last    Last name.
	 * @param string $email   E-mail address.
	 * @param bool   $welcome Send WooCommerce's new account e-mail.
	 * @return array|WP_Error The customer as the till shows it, plus 'existed'.
	 */
	public static function create_customer( $first, $last, $email, $welcome = false ) {
		$first = sanitize_text_field( $first );
		$last  = sanitize_text_field( $last );
		$email = sanitize_email( $email );

		if ( '' === $first && '' === $last ) {
			return new WP_Error( 'counterpos_no_name', __( 'Fill in a name.', 'tillbon' ), array( 'status' => 400 ) );
		}
		if ( ! $email || ! is_email( $email ) ) {
			return new WP_Error( 'counterpos_bad_email', __( 'That is not a valid e-mail address.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$bestaand = get_user_by( 'email', $email );
		if ( $bestaand ) {
			$regel            = CounterPOS_Lookup::customer_line( $bestaand->ID );
			$regel['existed'] = true;
			return $regel;
		}

		if ( ! current_user_can( 'create_users' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return new WP_Error( 'counterpos_no_users', __( 'You are not allowed to add customers.', 'tillbon' ), array( 'status' => 403 ) );
		}

		$stil = static function () {
			return false;
		};
		if ( ! $welcome ) {
			add_filter( 'woocommerce_email_enabled_customer_new_account', $stil );
		}

		$user_id = wc_create_new_customer(
			$email,
			'',
			'',
			array(
				'first_name' => $first,
				'last_name'  => $last,
			)
		);

		if ( ! $welcome ) {
			remove_filter( 'woocommerce_email_enabled_customer_new_account', $stil );
		}

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		$klant = new WC_Customer( $user_id );
		$klant->set_first_name( $first );
		$klant->set_last_name( $last );
		$klant->set_billing_first_name( $first );
		$klant->set_billing_last_name( $last );
		$klant->set_billing_email( $email );
		$klant->set_display_name( trim( $first . ' ' . $last ) );
		$klant->update_meta_data( '_counterpos_added', current_time( 'mysql' ) );
		$klant->save();

		$regel            = CounterPOS_Lookup::customer_line( $user_id );
		$regel['existed'] = false;
		return $regel;
	}

	/**
	 * Give a customer their loyalty card number.
	 *
	 * @param int    $user_id User id.
	 * @param string $code    Scanned card code.
	 * @return true|WP_Error
	 */
	public static function link_card( $user_id, $code ) {
		if ( ! CounterPOS_Settings::get( 'allow_card_link' ) ) {
			return new WP_Error( 'counterpos_card_off', __( 'Handing out cards from the till is switched off in the settings.', 'tillbon' ), array( 'status' => 403 ) );
		}
		if ( ! current_user_can( 'edit_users' ) ) {
			return new WP_Error( 'counterpos_no_users', __( 'You are not allowed to edit customers.', 'tillbon' ), array( 'status' => 403 ) );
		}

		$user_id = absint( $user_id );
		if ( ! $user_id || ! get_userdata( $user_id ) ) {
			return new WP_Error( 'counterpos_no_customer', __( 'Pick a customer with an account first. A card cannot be attached to a guest.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$code = CounterPOS_Lookup::clean( $code );
		if ( '' === $code ) {
			return new WP_Error( 'counterpos_no_code', __( 'No barcode given.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$bestaat = CounterPOS_Lookup::find_customer( $code );
		if ( $bestaat && (int) $bestaat['user_id'] !== $user_id ) {
			return new WP_Error(
				'counterpos_card_taken',
				sprintf(
					/* translators: %s: customer name. */
					__( 'That card already belongs to %s.', 'tillbon' ),
					$bestaat['name']
				),
				array( 'status' => 409 )
			);
		}

		update_user_meta( $user_id, CounterPOS_Settings::get( 'card_meta' ), $code );
		return true;
	}

	/**
	 * Write a scanned code onto a product, so the next scan finds it.
	 *
	 * @param int    $product_id Product or variation id.
	 * @param string $code       Cleaned barcode.
	 * @return true|WP_Error
	 */
	public static function attach_barcode( $product_id, $code ) {
		if ( ! CounterPOS_Settings::get( 'allow_attach' ) ) {
			return new WP_Error( 'counterpos_attach_off', __( 'Attaching barcodes is switched off in the settings.', 'tillbon' ), array( 'status' => 403 ) );
		}

		$product = wc_get_product( absint( $product_id ) );
		if ( ! $product ) {
			return new WP_Error( 'counterpos_no_product', __( 'That product no longer exists.', 'tillbon' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return new WP_Error( 'counterpos_no_edit', __( 'You are not allowed to edit this product.', 'tillbon' ), array( 'status' => 403 ) );
		}

		$code = CounterPOS_Lookup::clean( $code );
		if ( '' === $code ) {
			return new WP_Error( 'counterpos_no_code', __( 'No barcode given.', 'tillbon' ), array( 'status' => 400 ) );
		}

		// Refuse if the code is already in use, otherwise one scan would mean
		// two different articles.
		$existing = CounterPOS_Lookup::find( $code );
		if ( $existing && $existing->get_id() !== $product->get_id() ) {
			return new WP_Error(
				'counterpos_code_taken',
				sprintf(
					/* translators: %s: product name. */
					__( 'That barcode already belongs to %s.', 'tillbon' ),
					wp_strip_all_tags( $existing->get_formatted_name() )
				),
				array( 'status' => 409 )
			);
		}

		if ( is_callable( array( $product, 'set_global_unique_id' ) ) ) {
			$product->set_global_unique_id( $code );
			$product->save();
		} else {
			// WooCommerce below 9.2 has no GTIN field of its own.
			$product->update_meta_data( '_global_unique_id', $code );
			$product->save();
		}

		return true;
	}
}
