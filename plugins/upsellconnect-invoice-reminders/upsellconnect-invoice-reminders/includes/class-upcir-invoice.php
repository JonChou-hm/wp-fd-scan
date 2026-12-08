<?php
/**
 * Builds invoice PDFs from WooCommerce orders, numbering, downloads and email attachments.
 *
 * @package UpsellConnect_Invoice_Reminders
 */

defined( 'ABSPATH' ) || exit;

class UPCIR_Invoice {

	public static function init() {
		add_filter( 'woocommerce_email_attachments', array( __CLASS__, 'attach_to_email' ), 10, 4 );
		add_action( 'admin_post_upcir_invoice', array( __CLASS__, 'handle_download' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'my_account_action' ), 10, 2 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'ensure_number' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'ensure_number' ) );
	}

	/** Strip WooCommerce HTML (prices, addresses) to plain text. */
	public static function plain( $html ) {
		$html = preg_replace( '#<br\s*/?>#i', "\n", (string) $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( "/[ \t]+/", ' ', $text ) );
	}

	/** Assign (once) and return the sequential invoice number. */
	public static function ensure_number( $order ) {
		$order = is_a( $order, 'WC_Order' ) ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return '';
		}
		$num = $order->get_meta( '_upcir_invoice_number' );
		if ( $num ) {
			return $num;
		}
		// The object may be stale (e.g. loaded before a status hook assigned the number): check the stored order.
		$fresh = $order->get_id() ? wc_get_order( $order->get_id() ) : null;
		if ( $fresh && $fresh !== $order ) {
			$fresh->read_meta_data( true );
			$num = $fresh->get_meta( '_upcir_invoice_number' );
			if ( $num ) {
				$order->update_meta_data( '_upcir_invoice_number', $num );
				$order->update_meta_data( '_upcir_invoice_date', $fresh->get_meta( '_upcir_invoice_date' ) );
				return $num;
			}
		}
		$next = max( 1, (int) get_option( 'upcir_next_number', 1 ) );
		update_option( 'upcir_next_number', $next + 1, false );
		$num = get_option( 'upcir_prefix', 'INV-' ) . str_pad( (string) $next, 4, '0', STR_PAD_LEFT );
		$order->update_meta_data( '_upcir_invoice_number', $num );
		$order->update_meta_data( '_upcir_invoice_date', time() );
		$order->save();
		return $num;
	}

	public static function file_name( $order ) {
		return sanitize_file_name( 'invoice-' . self::ensure_number( $order ) . '.pdf' );
	}

	/** Build the invoice PDF for an order and return the binary string. */
	public static function build( $order ) {
		$number  = self::ensure_number( $order );
		$date_ts = (int) $order->get_meta( '_upcir_invoice_date' );
		$date    = date_i18n( get_option( 'date_format' ), $date_ts ? $date_ts : time() );
		$accent  = get_option( 'upcir_accent', '#7f54b3' );
		$shop    = get_option( 'upcir_shop_name' ) ? get_option( 'upcir_shop_name' ) : get_bloginfo( 'name' );
		$details = (string) get_option( 'upcir_shop_details', '' );
		$footer  = (string) get_option( 'upcir_footer', '' );
		$m       = 50;
		$right   = UPCIR_PDF::W - $m;

		$pdf = new UPCIR_PDF();
		$pdf->add_page();
		$pdf->rect( 0, 0, UPCIR_PDF::W, 8, $accent );

		// Header: shop left, title right.
		$pdf->text( $m, 60, $shop, 18, true, '#111111' );
		$y = 78;
		foreach ( preg_split( "/\r\n|\r|\n/", $details ) as $l ) {
			if ( '' !== trim( $l ) ) {
				$pdf->text( $m, $y, $l, 9, false, '#555555' );
				$y += 12;
			}
		}
		$pdf->text( $right, 60, __( 'INVOICE', 'upsellconnect-invoice-reminders' ), 22, true, $accent, 'right' );
		$meta = array(
			__( 'Invoice number', 'upsellconnect-invoice-reminders' ) => $number,
			__( 'Invoice date', 'upsellconnect-invoice-reminders' )   => $date,
			__( 'Order number', 'upsellconnect-invoice-reminders' )   => $order->get_order_number(),
			__( 'Order date', 'upsellconnect-invoice-reminders' )     => $order->get_date_created() ? date_i18n( get_option( 'date_format' ), $order->get_date_created()->getTimestamp() ) : '',
			__( 'Payment method', 'upsellconnect-invoice-reminders' ) => $order->get_payment_method_title(),
		);
		$my = 82;
		foreach ( $meta as $k => $v ) {
			if ( '' === (string) $v ) {
				continue;
			}
			$pdf->text( $right - 120, $my, $k . ':', 9, false, '#777777', 'right' );
			$pdf->text( $right, $my, $v, 9, true, '#222222', 'right' );
			$my += 13;
		}

		// Bill to / ship to.
		$y = max( $y, $my ) + 20;
		$pdf->text( $m, $y, __( 'Bill to', 'upsellconnect-invoice-reminders' ), 9, true, $accent );
		$ship = $order->get_formatted_shipping_address();
		if ( $ship && get_option( 'upcir_show_shipping', 'yes' ) === 'yes' ) {
			$pdf->text( 310, $y, __( 'Ship to', 'upsellconnect-invoice-reminders' ), 9, true, $accent );
		}
		$by    = $y + 14;
		$bill  = explode( "\n", self::plain( $order->get_formatted_billing_address() ) );
		$extra = array_filter( array( $order->get_billing_email(), $order->get_billing_phone() ) );
		foreach ( array_merge( $bill, $extra ) as $l ) {
			$pdf->text( $m, $by, $l, 10 );
			$by += 13;
		}
		$sy = $y + 14;
		if ( $ship && get_option( 'upcir_show_shipping', 'yes' ) === 'yes' ) {
			foreach ( explode( "\n", self::plain( $ship ) ) as $l ) {
				$pdf->text( 310, $sy, $l, 10 );
				$sy += 13;
			}
		}
		$y = max( $by, $sy ) + 20;

		// Items table.
		$cols   = array(
			'desc'  => $m + 8,
			'qty'   => 370,
			'price' => 455,
			'total' => $right - 8,
		);
		$header = function ( $y ) use ( $pdf, $m, $right, $accent, $cols ) {
			$pdf->rect( $m, $y, $right - $m, 22, $accent );
			$pdf->text( $cols['desc'], $y + 15, __( 'Product', 'upsellconnect-invoice-reminders' ), 9, true, '#ffffff' );
			$pdf->text( $cols['qty'], $y + 15, __( 'Qty', 'upsellconnect-invoice-reminders' ), 9, true, '#ffffff', 'right' );
			$pdf->text( $cols['price'], $y + 15, __( 'Price', 'upsellconnect-invoice-reminders' ), 9, true, '#ffffff', 'right' );
			$pdf->text( $cols['total'], $y + 15, __( 'Total', 'upsellconnect-invoice-reminders' ), 9, true, '#ffffff', 'right' );
			return $y + 22;
		};
		$y         = $header( $y );
		$page_bot  = UPCIR_PDF::H - 90;
		$tax_incl  = 'incl' === get_option( 'woocommerce_tax_display_cart' );
		foreach ( $order->get_items() as $item ) {
			$qty   = $item->get_quantity();
			$line  = $tax_incl ? $item->get_total() + $item->get_total_tax() : $item->get_total();
			$unit  = $qty ? $line / $qty : 0;
			$name  = $item->get_name();
			$prod  = $item->get_product();
			if ( $prod && $prod->get_sku() ) {
				$name .= ' (' . $prod->get_sku() . ')';
			}
			$lines = UPCIR_PDF::wrap( $name, 10, 290 );
			$h     = 10 + 13 * count( $lines );
			if ( $y + $h > $page_bot ) {
				$pdf->add_page();
				$pdf->rect( 0, 0, UPCIR_PDF::W, 8, $accent );
				$y = $header( 50 );
			}
			$ly = $y + 16;
			foreach ( $lines as $l ) {
				$pdf->text( $cols['desc'], $ly, $l, 10 );
				$ly += 13;
			}
			$pdf->text( $cols['qty'], $y + 16, (string) $qty, 10, false, '#222222', 'right' );
			$pdf->text( $cols['price'], $y + 16, self::plain( wc_price( $unit, array( 'currency' => $order->get_currency() ) ) ), 10, false, '#222222', 'right' );
			$pdf->text( $cols['total'], $y + 16, self::plain( wc_price( $line, array( 'currency' => $order->get_currency() ) ) ), 10, false, '#222222', 'right' );
			$y += $h;
			$pdf->line( $m, $y, $right, $y );
		}

		// Totals (exactly as WooCommerce shows them).
		$totals = $order->get_order_item_totals();
		unset( $totals['payment_method'] );
		$need = 16 * count( $totals ) + 20;
		if ( $y + $need > $page_bot ) {
			$pdf->add_page();
			$pdf->rect( 0, 0, UPCIR_PDF::W, 8, $accent );
			$y = 50;
		}
		$y += 22;
		$keys = array_keys( $totals );
		foreach ( $totals as $key => $t ) {
			$last = end( $keys ) === $key;
			if ( $last ) {
				$pdf->rect( 330, $y - 13, $right - 330, 20, '#f3f0f7' );
			}
			$pdf->text( 455, $y, self::plain( $t['label'] ), $last ? 11 : 10, $last, '#333333', 'right' );
			$pdf->text( $right - 8, $y, self::plain( $t['value'] ), $last ? 11 : 10, $last, '#111111', 'right' );
			$y += $last ? 22 : 16;
		}

		// Paid / unpaid stamp.
		$y += 10;
		if ( $order->is_paid() ) {
			$pdf->text( $m, $y, __( 'PAID - thank you!', 'upsellconnect-invoice-reminders' ), 12, true, '#2e7d32' );
		} else {
			$pdf->text( $m, $y, __( 'Payment due', 'upsellconnect-invoice-reminders' ), 12, true, '#c62828' );
			$y += 14;
			$pdf->text( $m, $y, __( 'Pay online:', 'upsellconnect-invoice-reminders' ) . ' ' . $order->get_checkout_payment_url(), 8, false, '#555555' );
		}
		if ( $order->get_customer_note() ) {
			$y += 22;
			$pdf->text( $m, $y, __( 'Note', 'upsellconnect-invoice-reminders' ), 9, true, $accent );
			foreach ( UPCIR_PDF::wrap( $order->get_customer_note(), 9, $right - $m ) as $l ) {
				$y += 12;
				$pdf->text( $m, $y, $l, 9, false, '#444444' );
			}
		}

		// Footer on every page.
		$n = $pdf->page_count();
		for ( $i = 0; $i < $n; $i++ ) {
			$pdf->set_page( $i );
			$pdf->line( $m, UPCIR_PDF::H - 55, $right, UPCIR_PDF::H - 55 );
			if ( $footer ) {
				$pdf->text( $m, UPCIR_PDF::H - 40, $footer, 8, false, '#777777' );
			}
			/* translators: 1: current page, 2: total pages */
			$pdf->text( $right, UPCIR_PDF::H - 40, sprintf( __( 'Page %1$d of %2$d', 'upsellconnect-invoice-reminders' ), $i + 1, $n ), 8, false, '#777777', 'right' );
		}

		return $pdf->output( 'Invoice ' . $number );
	}

	/** Write the PDF to a protected uploads folder and return the path. */
	public static function save_temp( $order ) {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'upcir-invoices';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/.htaccess', "deny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$path = $dir . '/' . self::file_name( $order );
		file_put_contents( $path, self::build( $order ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $path;
	}

	public static function attach_to_email( $attachments, $email_id, $order, $email = null ) {
		$ids = (array) get_option( 'upcir_attach_emails', array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice' ) );
		if ( $order instanceof WC_Order && in_array( $email_id, $ids, true ) ) {
			$attachments[] = self::save_temp( $order );
		}
		return $attachments;
	}

	public static function download_url( $order ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'upcir_invoice',
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			'upcir_invoice_' . $order->get_id()
		);
	}

	public static function handle_download() {
		// Only logged-in users reach this (admin_post_ hook). Verify the nonce first, then the capability.
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is verified on the next lines, its action contains this order ID.
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! $order_id || ! wp_verify_nonce( $nonce, 'upcir_invoice_' . $order_id ) ) {
			wp_die( esc_html__( 'This invoice link has expired. Please go back and try again.', 'upsellconnect-invoice-reminders' ), 403 );
		}
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'view_order', $order_id ) ) {
			wp_die( esc_html__( 'You are not allowed to view this invoice.', 'upsellconnect-invoice-reminders' ), 403 );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'upsellconnect-invoice-reminders' ), 404 );
		}
		$pdf = self::build( $order );
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . self::file_name( $order ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	public static function my_account_action( $actions, $order ) {
		if ( in_array( $order->get_status(), array( 'processing', 'completed', 'on-hold', 'pending' ), true ) ) {
			$actions['upcir_invoice'] = array(
				'url'  => self::download_url( $order ),
				'name' => __( 'Invoice', 'upsellconnect-invoice-reminders' ),
			);
		}
		return $actions;
	}
}
