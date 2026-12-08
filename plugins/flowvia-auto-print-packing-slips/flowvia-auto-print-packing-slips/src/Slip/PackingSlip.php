<?php
/**
 * An A4 packing slip for an order: the shop, order number and date, addresses, pickup time,
 * the items with quantities (optionally prices and totals) and the customer note.
 *
 * The content is captured when the job is queued and stored as the job payload (JSON), so a
 * reprint shows exactly the same slip. It is rendered as a PDF for the printer (to_pdf) and
 * as HTML for the preview in the print queue (to_html).
 *
 * Developers can change the content with the "flowvia_auto_print_packing_slips_packing_slip" filter.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Slip;


defined( 'ABSPATH' ) || exit;

final class PackingSlip {

	public const KIND = 'a4';

	/** Order meta key that pickup / delivery plugins commonly use for the chosen time. */
	private const PICKUP_META_KEY = '_chosen_pickup_time';

	private const MARGIN = 48;

	private const GREY = array( 0.42, 0.45, 0.5 );

	private const LIGHT = array( 0.95, 0.96, 0.97 );

	private const RULE = array( 0.82, 0.84, 0.87 );

	/** @param array<string, mixed> $data */
	private function __construct( private array $data ) {}

	/** True when a job payload holds a packing slip. */
	public static function is_payload( string $payload ): bool {
		$data = json_decode( $payload, true );
		return is_array( $data ) && self::KIND === ( $data['kind'] ?? '' );
	}

	public static function from_payload( string $payload ): self {
		$data = json_decode( $payload, true );
		return new self( is_array( $data ) ? $data : array() );
	}

	public function to_json(): string {
		return (string) wp_json_encode( $this->data );
	}

	/** @return array<string, mixed> */
	public function data(): array {
		return $this->data;
	}

	/** Null when the order has no products. */
	public static function from_order( \WC_Order $order, bool $prices = false ): ?self {
		$products = array_values( array_filter( $order->get_items(), static fn( $item ) => $item instanceof \WC_Order_Item_Product ) );
		if ( ! $products ) {
			return null;
		}

		$items = array();
		foreach ( $products as $item ) {
			$product = $item->get_product();
			$meta    = array();
			foreach ( $item->get_formatted_meta_data() as $entry ) {
				$meta[] = trim( Text::clean( (string) $entry->display_key ) . ': ' . Text::clean( (string) $entry->display_value ), ': ' );
			}
			$items[] = array(
				'name'  => Text::clean( $item->get_name() ),
				'sku'   => $product ? Text::clean( (string) $product->get_sku() ) : '',
				'qty'   => (string) $item->get_quantity(),
				'meta'  => array_values( array_filter( $meta ) ),
				'total' => $prices ? Text::clean( $order->get_formatted_line_subtotal( $item ) ) : '',
			);
		}

		$totals = array();
		if ( $prices ) {
			foreach ( $order->get_order_item_totals() as $key => $total ) {
				$totals[] = array(
					'label' => rtrim( Text::clean( (string) $total['label'] ), ':' ),
					'value' => Text::clean( (string) $total['value'] ),
					'main'  => 'order_total' === $key,
				);
			}
		}

		$created = $order->get_date_created();
		$pickup  = $order->get_meta( self::PICKUP_META_KEY );
		$pickup  = is_array( $pickup ) ? implode( ' ', array_filter( array_map( 'strval', $pickup ) ) ) : (string) $pickup;

		$data = array(
			'kind'     => self::KIND,
			'v'        => 1,
			'test'     => false,
			'shop'     => self::shop(),
			'number'   => (string) $order->get_order_number(),
			'date'     => $created ? $created->date_i18n( self::date_format() ) : '',
			'shipping' => self::address_lines( (string) $order->get_formatted_shipping_address( '' ) ),
			'billing'  => self::address_lines( (string) $order->get_formatted_billing_address( '' ) ),
			'email'    => Text::clean( (string) $order->get_billing_email() ),
			'phone'    => Text::clean( (string) $order->get_billing_phone() ),
			'method'   => Text::clean( (string) $order->get_shipping_method() ),
			'payment'  => Text::clean( (string) $order->get_payment_method_title() ),
			'pickup'   => Text::clean( $pickup ),
			'items'    => $items,
			'totals'   => $totals,
			'note'     => Text::clean( trim( (string) $order->get_customer_note() ) ),
		);

		/**
		 * Filters the packing slip content before it is queued.
		 *
		 * @param array     $data  See PackingSlip::from_order().
		 * @param \WC_Order $order
		 */
		$filtered = apply_filters( 'flowvia_auto_print_packing_slips_packing_slip', $data, $order );
		return new self( is_array( $filtered ) ? array_merge( $data, $filtered ) : $data );
	}

	/** A sample slip with Danish characters, to check the printer. */
	public static function test( string $printer_name ): self {
		return new self(
			array(
				'kind'     => self::KIND,
				'v'        => 1,
				'test'     => true,
				'shop'     => self::shop(),
				'number'   => 'TEST',
				'date'     => wp_date( self::date_format() ),
				'shipping' => array( 'Søren Ærø', 'Åboulevard 12, 2. th.', '2200 København N' ),
				'billing'  => array(),
				'email'    => '',
				'phone'    => '',
				/* translators: %s: printer name */
				'method'   => sprintf( __( 'Test print for printer: %s', 'flowvia-auto-print-packing-slips' ), $printer_name ),
				'payment'  => '',
				'pickup'   => '',
				'items'    => array(
					array(
						'name'  => __( 'Sample product', 'flowvia-auto-print-packing-slips' ),
						'sku'   => 'SKU-001',
						'qty'   => '2',
						'meta'  => array( __( 'Colour: Blue', 'flowvia-auto-print-packing-slips' ) ),
						'total' => '',
					),
					array(
						'name'  => 'ÆØÅ æøå ÄÖÜ äöü é ß €',
						'sku'   => '',
						'qty'   => '1',
						'meta'  => array(),
						'total' => '',
					),
				),
				'totals'   => array(),
				'note'     => __( 'If you can read this page, your printer is ready for packing slips.', 'flowvia-auto-print-packing-slips' ),
			)
		);
	}

	public function title(): string {
		return ! empty( $this->data['test'] )
			? __( 'Test print', 'flowvia-auto-print-packing-slips' )
			/* translators: %s: order number */
			: sprintf( __( 'Packing slip – order %s', 'flowvia-auto-print-packing-slips' ), (string) ( $this->data['number'] ?? '' ) );
	}

	/** Suggested file name of the PDF, e.g. "packing-slip-1234.pdf". */
	public function file_name(): string {
		$number = sanitize_file_name( (string) ( $this->data['number'] ?? '' ) );
		return ( ! empty( $this->data['test'] ) ? 'test-print' : 'packing-slip-' . ( '' !== $number ? $number : 'order' ) ) . '.pdf';
	}

	/* ------------------------------------------------------------------
	 * PDF
	 * ------------------------------------------------------------------ */

	public function to_pdf(): string {
		$d      = $this->data + array(
			'shop'     => array(),
			'items'    => array(),
			'totals'   => array(),
			'shipping' => array(),
			'billing'  => array(),
		);
		$pdf    = new Pdf();
		$left   = self::MARGIN;
		$right  = Pdf::WIDTH - self::MARGIN;
		$width  = $right - $left;
		$bottom = Pdf::HEIGHT - self::MARGIN - 20; // Room for the page footer.
		$pdf->add_page();

		// Header: shop on the left, document title, number and date on the right.
		$y    = self::MARGIN + 14;
		$shop = (array) $d['shop'];
		$pdf->text( $left, $y, (string) ( $shop['name'] ?? '' ), 16, true );
		$ly = $y + 16;
		foreach ( (array) ( $shop['lines'] ?? array() ) as $line ) {
			$pdf->text( $left, $ly, (string) $line, 9, false, 'left', self::GREY );
			$ly += 12;
		}
		$heading = ! empty( $d['test'] ) ? __( 'TEST PRINT', 'flowvia-auto-print-packing-slips' ) : __( 'PACKING SLIP', 'flowvia-auto-print-packing-slips' );
		$pdf->text( $right, $y, $heading, 16, true, 'right' );
		$ry = $y + 18;
		if ( empty( $d['test'] ) ) {
			/* translators: %s: order number */
			$pdf->text( $right, $ry, sprintf( __( 'Order #%s', 'flowvia-auto-print-packing-slips' ), (string) ( $d['number'] ?? '' ) ), 12, true, 'right' );
			$ry += 14;
		}
		if ( ! empty( $d['date'] ) ) {
			$pdf->text( $right, $ry, (string) $d['date'], 9, false, 'right', self::GREY );
			$ry += 12;
		}
		$y = max( $ly, $ry ) + 8;
		$pdf->line( $left, $y, $right, $y, 1 );
		$y += 18;

		// Pickup or delivery time, highlighted.
		if ( ! empty( $d['pickup'] ) ) {
			$pdf->rect( $left, $y - 2, $width, 26, self::LIGHT );
			$pdf->text( $left + 10, $y + 15, __( 'PICKUP TIME', 'flowvia-auto-print-packing-slips' ) . ':  ' . mb_strtoupper( (string) $d['pickup'] ), 13, true );
			$y += 40;
		}

		// Addresses: ship to | billing address + contact.
		$col    = ( $width - 20 ) / 2;
		$blocks = array(
			array( __( 'Ship to', 'flowvia-auto-print-packing-slips' ), (array) $d['shipping'] ),
			array( __( 'Billing address', 'flowvia-auto-print-packing-slips' ), array_merge( (array) $d['billing'], array_filter( array( (string) ( $d['email'] ?? '' ), (string) ( $d['phone'] ?? '' ) ) ) ) ),
		);
		if ( ! $blocks[0][1] ) { // No shipping address (e.g. pickup): billing details on the left.
			$blocks = array( $blocks[1], array( '', array() ) );
		}
		$end = $y;
		foreach ( $blocks as $index => $block ) {
			if ( ! $block[1] ) {
				continue;
			}
			$x  = $left + $index * ( $col + 20 );
			$by = $y;
			$pdf->text( $x, $by, mb_strtoupper( $block[0] ), 8, true, 'left', self::GREY );
			$by += 14;
			foreach ( $block[1] as $n => $line ) {
				foreach ( Pdf::wrap( (string) $line, $col, 10, 0 === $n ) as $part ) {
					$pdf->text( $x, $by, $part, 10, 0 === $n );
					$by += 13;
				}
			}
			$end = max( $end, $by );
		}
		$y = $end + 6;

		// Shipping and payment method.
		$facts = array_filter(
			array(
				__( 'Shipping', 'flowvia-auto-print-packing-slips' ) => (string) ( $d['method'] ?? '' ),
				__( 'Payment', 'flowvia-auto-print-packing-slips' )  => (string) ( $d['payment'] ?? '' ),
			)
		);
		foreach ( $facts as $label => $value ) {
			$pdf->text( $left, $y, $label . ':', 9, true, 'left', self::GREY );
			foreach ( Pdf::wrap( $value, $width - 70, 9 ) as $part ) {
				$pdf->text( $left + 70, $y, $part, 9 );
				$y += 12;
			}
		}
		$y += 14;

		// Items table.
		$prices  = (bool) array_filter( array_column( (array) $d['items'], 'total' ) );
		$col_tot = $right;                          // Right edge of the total column.
		$col_qty = $prices ? $right - 90 : $right;  // Right edge of the quantity column.
		$sku_x   = $col_qty - 45 - 90;              // Left edge of the SKU column.
		$name_w  = $sku_x - $left - 16;

		$header = function ( float $y ) use ( $pdf, $left, $width, $sku_x, $col_qty, $col_tot, $prices ): float {
			$pdf->rect( $left, $y, $width, 20, self::LIGHT );
			$pdf->text( $left + 6, $y + 13.5, __( 'Product', 'flowvia-auto-print-packing-slips' ), 9, true );
			$pdf->text( $sku_x, $y + 13.5, __( 'SKU', 'flowvia-auto-print-packing-slips' ), 9, true );
			$pdf->text( $col_qty - 6, $y + 13.5, __( 'Qty', 'flowvia-auto-print-packing-slips' ), 9, true, 'right' );
			if ( $prices ) {
				$pdf->text( $col_tot - 6, $y + 13.5, __( 'Total', 'flowvia-auto-print-packing-slips' ), 9, true, 'right' );
			}
			return $y + 20;
		};
		$y = $header( $y );

		foreach ( (array) $d['items'] as $item ) {
			$name_lines = Pdf::wrap( (string) ( $item['name'] ?? '' ), $name_w, 10, true );
			$meta_lines = array();
			foreach ( (array) ( $item['meta'] ?? array() ) as $meta ) {
				$meta_lines = array_merge( $meta_lines, Pdf::wrap( (string) $meta, $name_w - 10, 8.5 ) );
			}
			$height = 8 + count( $name_lines ) * 13 + count( $meta_lines ) * 11 + 4;
			if ( $y + $height > $bottom ) {
				$pdf->add_page();
				$y = $header( self::MARGIN );
			}
			$row = $y + 8;
			foreach ( $name_lines as $index => $line ) {
				$pdf->text( $left + 6, $row + 10, $line, 10, true );
				if ( 0 === $index ) {
					$pdf->text( $sku_x, $row + 10, (string) ( $item['sku'] ?? '' ), 9, false, 'left', self::GREY );
					$pdf->text( $col_qty - 6, $row + 10, (string) ( $item['qty'] ?? '' ), 12, true, 'right' );
					if ( $prices ) {
						$pdf->text( $col_tot - 6, $row + 10, (string) ( $item['total'] ?? '' ), 10, false, 'right' );
					}
				}
				$row += 13;
			}
			foreach ( $meta_lines as $line ) {
				$pdf->text( $left + 16, $row + 9, $line, 8.5, false, 'left', self::GREY );
				$row += 11;
			}
			$y += $height;
			$pdf->line( $left, $y, $right, $y, 0.5, self::RULE );
		}

		// Totals.
		if ( $d['totals'] ) {
			$y      += 8;
			$value_w = 0;
			foreach ( (array) $d['totals'] as $total ) {
				$value_w = max( $value_w, Pdf::measure( (string) ( $total['value'] ?? '' ), 11, true ) );
			}
			$label_x = $col_tot - 6 - $value_w - 16;
			foreach ( (array) $d['totals'] as $total ) {
				if ( $y + 16 > $bottom ) {
					$pdf->add_page();
					$y = self::MARGIN;
				}
				$main = ! empty( $total['main'] );
				$size = $main ? 11 : 9.5;
				$y   += $main ? 16 : 13;
				$pdf->text( $label_x, $y, (string) ( $total['label'] ?? '' ), $size, $main, 'right' );
				$pdf->text( $col_tot - 6, $y, (string) ( $total['value'] ?? '' ), $size, $main, 'right' );
			}
		}

		// Customer note.
		if ( ! empty( $d['note'] ) ) {
			$lines  = Pdf::wrap( (string) $d['note'], $width - 20, 10 );
			$height = 26 + count( $lines ) * 13;
			$y     += 20;
			if ( $y + $height > $bottom ) {
				$pdf->add_page();
				$y = self::MARGIN;
			}
			$pdf->rect( $left, $y, $width, $height, self::LIGHT );
			$pdf->text( $left + 10, $y + 16, mb_strtoupper( __( 'Customer note', 'flowvia-auto-print-packing-slips' ) ), 8, true, 'left', self::GREY );
			$ny = $y + 30;
			foreach ( $lines as $line ) {
				$pdf->text( $left + 10, $ny, $line, 10 );
				$ny += 13;
			}
		}

		// Footer on every page.
		$count = $pdf->page_count();
		for ( $page = 0; $page < $count; $page++ ) {
			$pdf->set_page( $page );
			$footer = $this->title();
			if ( $count > 1 ) {
				/* translators: 1: page number, 2: number of pages */
				$footer .= '  ·  ' . sprintf( __( 'Page %1$d of %2$d', 'flowvia-auto-print-packing-slips' ), $page + 1, $count );
			}
			$pdf->text( Pdf::WIDTH / 2, Pdf::HEIGHT - self::MARGIN + 8, $footer, 8, false, 'center', self::GREY );
		}

		return $pdf->output( $this->title() );
	}

	/* ------------------------------------------------------------------
	 * HTML preview (admin print queue)
	 * ------------------------------------------------------------------ */

	public function to_html(): string {
		$d    = $this->data + array(
			'shop'     => array(),
			'items'    => array(),
			'totals'   => array(),
			'shipping' => array(),
			'billing'  => array(),
		);
		$shop = (array) $d['shop'];
		$e    = static fn( $value ): string => esc_html( (string) $value );

		$html  = '<div class="fvaps-slip">';
		$html .= '<div class="fvaps-slip__head"><div><strong class="fvaps-slip__shop">' . $e( $shop['name'] ?? '' ) . '</strong>';
		foreach ( (array) ( $shop['lines'] ?? array() ) as $line ) {
			$html .= '<br><span class="fvaps-muted">' . $e( $line ) . '</span>';
		}
		$html .= '</div><div class="fvaps-slip__title"><strong>' . $e( ! empty( $d['test'] ) ? __( 'TEST PRINT', 'flowvia-auto-print-packing-slips' ) : __( 'PACKING SLIP', 'flowvia-auto-print-packing-slips' ) ) . '</strong>';
		if ( empty( $d['test'] ) ) {
			/* translators: %s: order number */
			$html .= '<br><strong>' . $e( sprintf( __( 'Order #%s', 'flowvia-auto-print-packing-slips' ), $d['number'] ?? '' ) ) . '</strong>';
		}
		$html .= '<br><span class="fvaps-muted">' . $e( $d['date'] ?? '' ) . '</span></div></div>';

		if ( ! empty( $d['pickup'] ) ) {
			$html .= '<p class="fvaps-slip__box"><strong>' . $e( __( 'PICKUP TIME', 'flowvia-auto-print-packing-slips' ) . ': ' . mb_strtoupper( (string) $d['pickup'] ) ) . '</strong></p>';
		}

		$contact = array_filter( array( (string) ( $d['email'] ?? '' ), (string) ( $d['phone'] ?? '' ) ) );
		$html   .= '<div class="fvaps-slip__addresses">';
		if ( $d['shipping'] ) {
			$html .= '<div><span class="fvaps-slip__label">' . $e( __( 'Ship to', 'flowvia-auto-print-packing-slips' ) ) . '</span>' . implode( '<br>', array_map( $e, (array) $d['shipping'] ) ) . '</div>';
		}
		if ( $d['billing'] || $contact ) {
			$html .= '<div><span class="fvaps-slip__label">' . $e( __( 'Billing address', 'flowvia-auto-print-packing-slips' ) ) . '</span>' . implode( '<br>', array_map( $e, array_merge( (array) $d['billing'], $contact ) ) ) . '</div>';
		}
		$html .= '</div>';

		foreach ( array_filter( array( __( 'Shipping', 'flowvia-auto-print-packing-slips' ) => $d['method'] ?? '', __( 'Payment', 'flowvia-auto-print-packing-slips' ) => $d['payment'] ?? '' ) ) as $label => $value ) {
			$html .= '<p class="fvaps-slip__fact"><span class="fvaps-muted">' . $e( $label ) . ':</span> ' . $e( $value ) . '</p>';
		}

		$prices = (bool) array_filter( array_column( (array) $d['items'], 'total' ) );
		$html  .= '<table class="fvaps-slip__items"><thead><tr><th>' . $e( __( 'Product', 'flowvia-auto-print-packing-slips' ) ) . '</th><th>' . $e( __( 'SKU', 'flowvia-auto-print-packing-slips' ) ) . '</th><th class="num">' . $e( __( 'Qty', 'flowvia-auto-print-packing-slips' ) ) . '</th>' . ( $prices ? '<th class="num">' . $e( __( 'Total', 'flowvia-auto-print-packing-slips' ) ) . '</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( (array) $d['items'] as $item ) {
			$meta  = array_map( static fn( $m ): string => '<br><small class="fvaps-muted">' . esc_html( (string) $m ) . '</small>', (array) ( $item['meta'] ?? array() ) );
			$html .= '<tr><td><strong>' . $e( $item['name'] ?? '' ) . '</strong>' . implode( '', $meta ) . '</td><td class="fvaps-muted">' . $e( $item['sku'] ?? '' ) . '</td><td class="num"><strong>' . $e( $item['qty'] ?? '' ) . '</strong></td>' . ( $prices ? '<td class="num">' . $e( $item['total'] ?? '' ) . '</td>' : '' ) . '</tr>';
		}
		$html .= '</tbody></table>';

		if ( $d['totals'] ) {
			$html .= '<table class="fvaps-slip__totals">';
			foreach ( (array) $d['totals'] as $total ) {
				$tag   = ! empty( $total['main'] ) ? 'th' : 'td';
				$html .= '<tr><' . $tag . '>' . $e( $total['label'] ?? '' ) . '</' . $tag . '><' . $tag . ' class="num">' . $e( $total['value'] ?? '' ) . '</' . $tag . '></tr>';
			}
			$html .= '</table>';
		}

		if ( ! empty( $d['note'] ) ) {
			$html .= '<p class="fvaps-slip__box"><span class="fvaps-slip__label">' . $e( __( 'Customer note', 'flowvia-auto-print-packing-slips' ) ) . '</span>' . nl2br( $e( $d['note'] ) ) . '</p>';
		}
		return $html . '</div>';
	}

	/* ------------------------------------------------------------------ */

	/** @return array{name: string, lines: string[]} The shop name and address from WooCommerce → Settings → General. */
	private static function shop(): array {
		$city  = trim( (string) get_option( 'woocommerce_store_postcode', '' ) . ' ' . (string) get_option( 'woocommerce_store_city', '' ) );
		$lines = array_filter(
			array_map(
				static fn( $value ) => Text::clean( (string) $value ),
				array(
					get_option( 'woocommerce_store_address', '' ),
					get_option( 'woocommerce_store_address_2', '' ),
					$city,
				)
			)
		);
		return array(
			'name'  => Text::clean( (string) get_bloginfo( 'name' ) ),
			'lines' => array_values( $lines ),
		);
	}

	/** @return string[] */
	private static function address_lines( string $formatted ): array {
		$lines = array();
		foreach ( preg_split( '#<br\s*/?>#i', $formatted ) ?: array() as $part ) {
			$part = Text::clean( $part );
			if ( '' !== $part ) {
				$lines[] = $part;
			}
		}
		return $lines;
	}

	/** Translated, so a Danish shop shows e.g. 02-11-2026 17:42. */
	private static function date_format(): string {
		/* translators: date and time format on packing slips, see https://www.php.net/manual/datetime.format.php */
		return __( 'Y-m-d H:i', 'flowvia-auto-print-packing-slips' );
	}
}
