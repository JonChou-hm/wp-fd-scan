<?php
/**
 * Order to FreeAgent sync: contact, invoice, mark as sent, payment explanation.
 *
 * @package SKM_SFA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends paid orders to FreeAgent. Each step stores its FreeAgent URL on the order, so a retry never repeats a finished step.
 */
class SKM_SFA_Sync {

	const HOOK         = 'skm_sfa_sync_order';
	const GROUP        = 'skillmerc-sync-for-freeagent';
	const MAX_ATTEMPTS = 5;

	/**
	 * Contact pages (100 each, newest first) scanned for a matching email before a new contact is created.
	 */
	const CONTACT_SCAN_PAGES = 3;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 20, 4 );
		add_action( self::HOOK, array( __CLASS__, 'run_scheduled' ), 10, 2 );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_skm_sfa_sync_now', array( __CLASS__, 'order_action_sync_now' ) );
	}

	/**
	 * Order statuses that trigger a sync (without the wc- prefix).
	 *
	 * @return array
	 */
	public static function trigger_statuses() {
		$s = get_option( 'skm_sfa_statuses', array( 'processing', 'completed' ) );
		$s = is_array( $s ) ? $s : array();
		return array_map(
			function ( $v ) {
				return 0 === strpos( $v, 'wc-' ) ? substr( $v, 3 ) : $v;
			},
			$s
		);
	}

	/**
	 * Queue a sync when an order reaches a trigger status.
	 *
	 * @param int      $order_id Order id.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function on_status_changed( $order_id, $from, $to, $order = null ) {
		if ( ! in_array( $to, self::trigger_statuses(), true ) || ! SKM_SFA_OAuth::is_connected() ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order || self::is_done( $order ) ) {
			return;
		}
		self::queue( $order_id, 1, 0 );
	}

	/**
	 * Whether every step is finished for this order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_done( $order ) {
		if ( '' === (string) $order->get_meta( '_skm_sfa_invoice' ) || 'yes' !== $order->get_meta( '_skm_sfa_sent' ) ) {
			return false;
		}
		return ! self::wants_payment( $order ) || '' !== (string) $order->get_meta( '_skm_sfa_payment' );
	}

	/**
	 * Whether to record the payment for this order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function wants_payment( $order ) {
		return 'no' !== get_option( 'skm_sfa_record_payment', 'yes' ) && (float) $order->get_total() > 0;
	}

	/**
	 * Schedule a background sync.
	 *
	 * @param int $order_id Order id.
	 * @param int $attempt  Attempt number (1 based).
	 * @param int $delay    Delay in seconds.
	 */
	public static function queue( $order_id, $attempt, $delay ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		$args = array(
			'order_id' => (int) $order_id,
			'attempt'  => (int) $attempt,
		);
		if ( as_next_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
			return;
		}
		as_schedule_single_action( time() + $delay, self::HOOK, $args, self::GROUP );
	}

	/**
	 * Backoff before attempt N (2..5): 5 min, 30 min, 2 h, 6 h.
	 *
	 * @param int $attempt Next attempt number.
	 * @return int Seconds.
	 */
	public static function backoff( $attempt ) {
		$table = array(
			2 => 5 * MINUTE_IN_SECONDS,
			3 => 30 * MINUTE_IN_SECONDS,
			4 => 2 * HOUR_IN_SECONDS,
			5 => 6 * HOUR_IN_SECONDS,
		);
		return isset( $table[ $attempt ] ) ? $table[ $attempt ] : 6 * HOUR_IN_SECONDS;
	}

	/**
	 * Action Scheduler callback.
	 *
	 * @param int $order_id Order id.
	 * @param int $attempt  Attempt number.
	 */
	public static function run_scheduled( $order_id, $attempt = 1 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || self::is_done( $order ) ) {
			return;
		}
		$result = self::sync_order( $order );
		if ( is_wp_error( $result ) ) {
			self::handle_failure( $order, (int) $attempt, $result );
		}
	}

	/**
	 * Note the failure and schedule the next attempt with backoff, up to MAX_ATTEMPTS.
	 *
	 * @param WC_Order $order   Order.
	 * @param int      $attempt Attempt that failed.
	 * @param WP_Error $error   Error.
	 */
	public static function handle_failure( $order, $attempt, $error ) {
		$data  = $error->get_error_data();
		$retry = ! is_array( $data ) || ! isset( $data['retry'] ) || $data['retry'];
		$msg   = $error->get_error_message();
		$order->update_meta_data( '_skm_sfa_last_error', $msg );
		$order->update_meta_data( '_skm_sfa_attempts', $attempt );
		$order->save();
		if ( $retry && $attempt < self::MAX_ATTEMPTS ) {
			$next  = $attempt + 1;
			$delay = self::backoff( $next );
			self::queue( $order->get_id(), $next, $delay );
			/* translators: 1: attempt number, 2: error message, 3: minutes until the next try */
			$order->add_order_note( sprintf( __( 'FreeAgent sync attempt %1$d failed: %2$s. Trying again in %3$d minutes.', 'skillmerc-sync-for-freeagent' ), $attempt, $msg, (int) round( $delay / 60 ) ) );
		} else {
			/* translators: 1: attempt number, 2: error message */
			$order->add_order_note( sprintf( __( 'FreeAgent sync stopped after attempt %1$d: %2$s. Fix the cause, then use the order action "Sync to FreeAgent now".', 'skillmerc-sync-for-freeagent' ), $attempt, $msg ) );
		}
	}

	/**
	 * Add the manual order action.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order (WooCommerce 8.1+).
	 * @return array
	 */
	public static function order_actions( $actions, $order = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Filter signature.
		if ( SKM_SFA_OAuth::is_connected() ) {
			$actions['skm_sfa_sync_now'] = __( 'Sync to FreeAgent now', 'skillmerc-sync-for-freeagent' );
		}
		return $actions;
	}

	/**
	 * Manual sync from the order screen.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_action_sync_now( $order ) {
		if ( self::is_done( $order ) ) {
			$order->add_order_note( __( 'Already in FreeAgent, nothing to send.', 'skillmerc-sync-for-freeagent' ) );
			return;
		}
		$result = self::sync_order( $order );
		if ( is_wp_error( $result ) ) {
			// Count the failed try, so the next one checks FreeAgent before creating anything again.
			$order->update_meta_data( '_skm_sfa_attempts', max( 1, (int) $order->get_meta( '_skm_sfa_attempts' ) ) );
			$order->update_meta_data( '_skm_sfa_last_error', $result->get_error_message() );
			$order->save();
			/* translators: %s: error message */
			$order->add_order_note( sprintf( __( 'FreeAgent sync failed: %s', 'skillmerc-sync-for-freeagent' ), $result->get_error_message() ) );
		}
	}

	/**
	 * Run all steps for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	public static function sync_order( $order ) {
		$base = (string) get_option( 'skm_sfa_company_currency', '' );
		if ( '' !== $base && $order->get_currency() !== $base ) {
			/* translators: 1: order currency, 2: FreeAgent company currency */
			return new WP_Error( 'skm_sfa_currency', sprintf( __( 'Order currency %1$s differs from the FreeAgent company currency %2$s. Version 0.1 only sends orders in the company currency.', 'skillmerc-sync-for-freeagent' ), $order->get_currency(), $base ), array( 'retry' => false ) );
		}

		$contact = self::ensure_contact( $order );
		if ( is_wp_error( $contact ) ) {
			return $contact;
		}
		$invoice = self::ensure_invoice( $order, $contact );
		if ( is_wp_error( $invoice ) ) {
			return $invoice;
		}
		$sent = self::ensure_sent( $order );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		if ( self::wants_payment( $order ) ) {
			$payment = self::ensure_payment( $order );
			if ( is_wp_error( $payment ) ) {
				return $payment;
			}
		}
		$order->delete_meta_data( '_skm_sfa_last_error' );
		$order->save();
		return true;
	}

	/**
	 * Country name for FreeAgent from a WooCommerce country code (FreeAgent stores names, not codes).
	 *
	 * @param string $code ISO country code.
	 * @return string
	 */
	public static function country_name( $code ) {
		$names = WC()->countries ? WC()->countries->get_countries() : array();
		if ( ! isset( $names[ $code ] ) ) {
			return $code;
		}
		$name = html_entity_decode( wp_strip_all_tags( $names[ $code ] ), ENT_QUOTES, 'UTF-8' );
		// WooCommerce labels some countries "United Kingdom (UK)"; FreeAgent uses the plain name.
		return trim( preg_replace( '/\s*\([A-Z]{2,3}\)$/', '', $name ) );
	}

	/**
	 * POST /contacts body.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function contact_payload( $order ) {
		$type    = '' !== (string) $order->get_billing_address_1() || '' === (string) $order->get_shipping_address_1() ? 'billing' : 'shipping';
		$get     = function ( $field ) use ( $order, $type ) {
			$m = 'get_' . $type . '_' . $field;
			return trim( (string) $order->$m() );
		};
		$country = $get( 'country' );
		if ( '' === $country ) {
			$country = WC()->countries ? WC()->countries->get_base_country() : 'GB';
		}
		$contact = array(
			'first_name'        => trim( (string) $order->get_billing_first_name() ),
			'last_name'         => trim( (string) $order->get_billing_last_name() ),
			'organisation_name' => trim( (string) $order->get_billing_company() ),
			'email'             => trim( (string) $order->get_billing_email() ),
			'phone_number'      => trim( (string) $order->get_billing_phone() ),
			'address1'          => $get( 'address_1' ),
			'address2'          => $get( 'address_2' ),
			'town'              => $get( 'city' ),
			'region'            => $get( 'state' ),
			'postcode'          => $get( 'postcode' ),
			'country'           => self::country_name( $country ),
		);
		$contact = array_filter(
			$contact,
			function ( $v ) {
				return '' !== $v;
			}
		);
		if ( empty( $contact['organisation_name'] ) && ( empty( $contact['first_name'] ) || empty( $contact['last_name'] ) ) ) {
			// FreeAgent needs an organisation name or both first and last name.
			$contact['organisation_name'] = ! empty( $contact['email'] ) ? $contact['email'] : __( 'WooCommerce customer', 'skillmerc-sync-for-freeagent' );
		}
		return array( 'contact' => apply_filters( 'skm_sfa_contact_payload', $contact, $order ) );
	}

	/**
	 * Contact used by an earlier synced order with the same billing email, if any.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $email Lower-case email.
	 * @return string Contact URL or empty.
	 */
	public static function contact_from_earlier_order( $order, $email ) {
		$ids = wc_get_orders(
			array(
				'billing_email' => $email,
				'limit'         => 5,
				'orderby'       => 'date',
				'order'         => 'DESC',
				'exclude'       => array( $order->get_id() ),
				'return'        => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One indexed lookup per synced order.
				'meta_query'    => array(
					array(
						'key'     => '_skm_sfa_contact',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		foreach ( (array) $ids as $id ) {
			$o = wc_get_order( $id );
			if ( $o && strtolower( trim( (string) $o->get_billing_email() ) ) === $email ) {
				$url = (string) $o->get_meta( '_skm_sfa_contact' );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		return '';
	}

	/**
	 * Find the contact by email (earlier orders, then recent FreeAgent contacts), or create it.
	 *
	 * @param WC_Order $order Order.
	 * @return string|WP_Error FreeAgent contact URL.
	 */
	public static function ensure_contact( $order ) {
		$url = (string) $order->get_meta( '_skm_sfa_contact' );
		if ( '' !== $url ) {
			return $url;
		}
		$email = strtolower( trim( (string) $order->get_billing_email() ) );
		if ( '' !== $email ) {
			$url = self::contact_from_earlier_order( $order, $email );
			for ( $page = 1; '' === $url && $page <= self::CONTACT_SCAN_PAGES; $page++ ) {
				$res = SKM_SFA_API::request(
					'GET',
					'/contacts',
					null,
					array(
						'view'     => 'all',
						'sort'     => '-updated_at',
						'per_page' => '100',
						'page'     => (string) $page,
					)
				);
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$list = isset( $res['contacts'] ) && is_array( $res['contacts'] ) ? $res['contacts'] : array();
				foreach ( $list as $c ) {
					if ( isset( $c['email'], $c['url'] ) && strtolower( trim( (string) $c['email'] ) ) === $email ) {
						$url = (string) $c['url'];
						break;
					}
				}
				if ( count( $list ) < 100 ) {
					break;
				}
			}
		}
		if ( '' === $url ) {
			$res = SKM_SFA_API::request( 'POST', '/contacts', self::contact_payload( $order ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			if ( empty( $res['contact']['url'] ) ) {
				return new WP_Error( 'skm_sfa_contact', 'FreeAgent returned no contact.' );
			}
			$url = (string) $res['contact']['url'];
		}
		$order->update_meta_data( '_skm_sfa_contact', $url );
		$order->save();
		return $url;
	}

	/**
	 * VAT percentage for a WooCommerce line: the sum of the WooCommerce rates that taxed it, 0 when untaxed.
	 *
	 * @param WC_Order_Item $item Item.
	 * @param float         $tax  Line tax.
	 * @return float
	 */
	public static function tax_rate_for( $item, $tax ) {
		if ( abs( (float) $tax ) < 0.005 ) {
			return 0.0;
		}
		$rate  = 0.0;
		$taxes = $item->get_taxes();
		if ( ! empty( $taxes['total'] ) ) {
			foreach ( $taxes['total'] as $rate_id => $amount ) {
				if ( '' !== (string) $amount && abs( (float) $amount ) >= 0.005 ) {
					$r = WC_Tax::_get_tax_rate( $rate_id );
					if ( is_array( $r ) && isset( $r['tax_rate'] ) ) {
						$rate += (float) $r['tax_rate'];
					}
				}
			}
		}
		return round( $rate, 3 );
	}

	/**
	 * One invoice item. Uses the discounted line total; falls back to quantity 1 when total / qty is not a whole penny.
	 *
	 * @param string        $description Description.
	 * @param string        $item_type   FreeAgent item type (Products, Services).
	 * @param float         $qty         Quantity.
	 * @param float         $total       Net line total.
	 * @param float         $tax         Line tax.
	 * @param string        $category    FreeAgent income category URL, or empty for the default.
	 * @param WC_Order_Item $item        Item.
	 * @return array
	 */
	public static function line( $description, $item_type, $qty, $total, $tax, $category, $item ) {
		$total = round( (float) $total, 2 );
		$qty   = (float) $qty;
		$unit  = $qty > 0 ? round( $total / $qty, 2 ) : $total;
		if ( $qty <= 0 || abs( $unit * $qty - $total ) >= 0.005 ) {
			if ( $qty > 1 ) {
				$description .= ' x ' . wc_format_decimal( $qty );
			}
			$qty  = 1;
			$unit = $total;
		}
		$line = array(
			'item_type'   => $item_type,
			'quantity'    => $qty,
			'price'       => $unit,
			'description' => $description,
		);
		if ( 'yes' === get_option( 'skm_sfa_vat_registered', 'yes' ) ) {
			$line['sales_tax_rate'] = self::tax_rate_for( $item, $tax );
		}
		if ( '' !== $category ) {
			$line['category'] = $category;
		}
		return $line;
	}

	/**
	 * Invoice reference stored in FreeAgent (FreeAgent shows it as the invoice number).
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function invoice_reference( $order ) {
		return 'WC-' . $order->get_order_number();
	}

	/**
	 * Order date for FreeAgent (paid date, else created), site timezone.
	 *
	 * @param WC_Order $order Order.
	 * @return string Y-m-d
	 */
	public static function order_date( $order ) {
		$d = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
		return $d ? $d->date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	}

	/**
	 * POST /invoices body.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $contact FreeAgent contact URL.
	 * @return array
	 */
	public static function invoice_payload( $order, $contact ) {
		$sales = (string) get_option( 'skm_sfa_sales_category', '' );
		$ship  = (string) get_option( 'skm_sfa_shipping_category', '' );
		$lines = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$name    = $item->get_name();
			$product = $item->get_product();
			if ( $product && '' !== (string) $product->get_sku() ) {
				$name .= ' (' . $product->get_sku() . ')';
			}
			$lines[] = self::line( $name, 'Products', $item->get_quantity(), $item->get_total(), $item->get_total_tax(), $sales, $item );
		}
		foreach ( $order->get_items( 'fee' ) as $item ) {
			$lines[] = self::line( $item->get_name(), 'Services', 1, $item->get_total(), $item->get_total_tax(), $sales, $item );
		}
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			/* translators: %s: shipping method name */
			$lines[] = self::line( sprintf( __( 'Shipping: %s', 'skillmerc-sync-for-freeagent' ), $item->get_name() ), 'Services', 1, $item->get_total(), $item->get_total_tax(), $ship, $item );
		}
		$invoice = array(
			'contact'               => $contact,
			'dated_on'              => self::order_date( $order ),
			'payment_terms_in_days' => 0,
			'currency'              => $order->get_currency(),
			'reference'             => self::invoice_reference( $order ),
			'invoice_items'         => $lines,
		);
		/* translators: %s: order number */
		$invoice['comments'] = sprintf( __( 'WooCommerce order %s', 'skillmerc-sync-for-freeagent' ), $order->get_order_number() );
		return array( 'invoice' => apply_filters( 'skm_sfa_invoice_payload', $invoice, $order ) );
	}

	/**
	 * Invoice for this order already in FreeAgent (lost response or earlier attempt), looked up by contact and reference.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $contact Contact URL.
	 * @return array|null|WP_Error
	 */
	public static function find_invoice( $order, $contact ) {
		$res = SKM_SFA_API::request(
			'GET',
			'/invoices',
			null,
			array(
				'view'     => 'all',
				'contact'  => $contact,
				'per_page' => '100',
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$ref = self::invoice_reference( $order );
		foreach ( isset( $res['invoices'] ) && is_array( $res['invoices'] ) ? $res['invoices'] : array() as $inv ) {
			if ( isset( $inv['reference'], $inv['url'] ) && $inv['reference'] === $ref ) {
				return $inv;
			}
		}
		return null;
	}

	/**
	 * Find an invoice already created for this order, or create it.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $contact Contact URL.
	 * @return array|WP_Error {url, reference, total, status}
	 */
	public static function ensure_invoice( $order, $contact ) {
		$url = (string) $order->get_meta( '_skm_sfa_invoice' );
		if ( '' !== $url ) {
			return array(
				'url'   => $url,
				'total' => (string) $order->get_meta( '_skm_sfa_invoice_total' ),
			);
		}
		$inv = null;
		if ( (int) $order->get_meta( '_skm_sfa_attempts' ) > 0 ) {
			$inv = self::find_invoice( $order, $contact );
			if ( is_wp_error( $inv ) ) {
				return $inv;
			}
		}
		if ( null === $inv ) {
			$res = SKM_SFA_API::request( 'POST', '/invoices', self::invoice_payload( $order, $contact ) );
			if ( is_wp_error( $res ) && false !== stripos( $res->get_error_message(), 'already been used' ) ) {
				// The reference exists: an earlier request created the invoice but the response was lost.
				$inv = self::find_invoice( $order, $contact );
				if ( null === $inv ) {
					return $res;
				}
			} elseif ( is_wp_error( $res ) ) {
				return $res;
			} else {
				$inv = isset( $res['invoice'] ) ? $res['invoice'] : array();
			}
			if ( is_wp_error( $inv ) ) {
				return $inv;
			}
		}
		if ( empty( $inv['url'] ) ) {
			return new WP_Error( 'skm_sfa_invoice', 'FreeAgent returned no invoice.' );
		}
		$out = array(
			'url'   => (string) $inv['url'],
			'total' => isset( $inv['total_value'] ) ? (string) $inv['total_value'] : '',
		);
		$order->update_meta_data( '_skm_sfa_invoice', $out['url'] );
		$order->update_meta_data( '_skm_sfa_invoice_ref', isset( $inv['reference'] ) ? (string) $inv['reference'] : self::invoice_reference( $order ) );
		$order->update_meta_data( '_skm_sfa_invoice_total', $out['total'] );
		if ( isset( $inv['status'] ) && ! in_array( $inv['status'], array( 'Draft', 'Scheduled' ), true ) ) {
			$order->update_meta_data( '_skm_sfa_sent', 'yes' );
		}
		$order->save();
		/* translators: 1: FreeAgent invoice reference, 2: total */
		$note = sprintf( __( 'FreeAgent invoice %1$s created (total %2$s).', 'skillmerc-sync-for-freeagent' ), (string) $order->get_meta( '_skm_sfa_invoice_ref' ), $out['total'] );
		if ( '' !== $out['total'] && abs( (float) $out['total'] - (float) $order->get_total() ) >= 0.01 ) {
			/* translators: %s: order total */
			$note .= ' ' . sprintf( __( 'Warning: the WooCommerce order total is %s. Check the VAT rates on this invoice in FreeAgent.', 'skillmerc-sync-for-freeagent' ), wc_format_decimal( $order->get_total(), 2 ) );
		}
		$order->add_order_note( $note );
		return $out;
	}

	/**
	 * Mark the invoice as sent (FreeAgent only takes payments on sent invoices). Sends no email.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	public static function ensure_sent( $order ) {
		if ( 'yes' === $order->get_meta( '_skm_sfa_sent' ) ) {
			return true;
		}
		$res = SKM_SFA_API::request( 'PUT', (string) $order->get_meta( '_skm_sfa_invoice' ) . '/transitions/mark_as_sent' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$order->update_meta_data( '_skm_sfa_sent', 'yes' );
		$order->save();
		return true;
	}

	/**
	 * POST /bank_transaction_explanations body that pays the invoice.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $invoice Invoice URL.
	 * @param float    $amount  Amount.
	 * @return array
	 */
	public static function payment_payload( $order, $invoice, $amount ) {
		$desc = self::invoice_reference( $order );
		if ( '' !== (string) $order->get_payment_method_title() ) {
			$desc .= ' ' . $order->get_payment_method_title();
		}
		return array(
			'bank_transaction_explanation' => apply_filters(
				'skm_sfa_payment_payload',
				array(
					'bank_account' => (string) get_option( 'skm_sfa_bank_account', '' ),
					'dated_on'     => self::order_date( $order ),
					'paid_invoice' => $invoice,
					'gross_value'  => round( (float) $amount, 2 ),
					'description'  => function_exists( 'mb_substr' ) ? mb_substr( $desc, 0, 100 ) : substr( $desc, 0, 100 ),
				),
				$order
			),
		);
	}

	/**
	 * Record the payment so the invoice shows as paid. Checks the invoice first, so a lost response never pays it twice.
	 *
	 * @param WC_Order $order Order.
	 * @return string|WP_Error Explanation URL.
	 */
	public static function ensure_payment( $order ) {
		$done = (string) $order->get_meta( '_skm_sfa_payment' );
		if ( '' !== $done ) {
			return $done;
		}
		if ( '' === (string) get_option( 'skm_sfa_bank_account', '' ) ) {
			return new WP_Error( 'skm_sfa_settings', __( 'Choose the FreeAgent bank account for payments in the FreeAgent Sync settings.', 'skillmerc-sync-for-freeagent' ), array( 'retry' => false ) );
		}
		$invoice = (string) $order->get_meta( '_skm_sfa_invoice' );
		$amount  = (string) $order->get_meta( '_skm_sfa_invoice_total' );
		$amount  = '' !== $amount ? (float) $amount : (float) $order->get_total();
		if ( (int) $order->get_meta( '_skm_sfa_attempts' ) > 0 ) {
			$cur = SKM_SFA_API::request( 'GET', $invoice );
			if ( is_wp_error( $cur ) ) {
				return $cur;
			}
			if ( isset( $cur['invoice']['due_value'] ) && (float) $cur['invoice']['due_value'] < 0.005 ) {
				$order->update_meta_data( '_skm_sfa_payment', 'already-paid' );
				$order->save();
				$order->add_order_note( __( 'The FreeAgent invoice is already paid. No new payment recorded.', 'skillmerc-sync-for-freeagent' ) );
				return 'already-paid';
			}
			if ( isset( $cur['invoice']['due_value'] ) ) {
				$amount = (float) $cur['invoice']['due_value'];
			}
		}
		$res = SKM_SFA_API::request( 'POST', '/bank_transaction_explanations', self::payment_payload( $order, $invoice, $amount ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['bank_transaction_explanation']['url'] ) ) {
			return new WP_Error( 'skm_sfa_payment', 'FreeAgent returned no payment.' );
		}
		$url = (string) $res['bank_transaction_explanation']['url'];
		$order->update_meta_data( '_skm_sfa_payment', $url );
		$order->save();
		/* translators: 1: amount, 2: FreeAgent invoice reference */
		$order->add_order_note( sprintf( __( 'Payment of %1$s recorded in FreeAgent against invoice %2$s.', 'skillmerc-sync-for-freeagent' ), wc_format_decimal( $amount, 2 ), (string) $order->get_meta( '_skm_sfa_invoice_ref' ) ) );
		return $url;
	}
}
