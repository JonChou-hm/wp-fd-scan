<?php
/**
 * Builds label sheets as PDF.
 *
 * @package RM24_Paket_Label_For_Swiss_Post
 */

defined( 'ABSPATH' ) || exit;

/**
 * RM24 Paket-Label for Swiss Post – labels.
 */
class RM24_SPL_Labels {

	/**
	 * Position of a label on the sheet (1 = top left, row by row).
	 *
	 * @param array $sheet    Sheet definition.
	 * @param int   $position Position.
	 * @param array $o        Settings (offsets).
	 * @return array{x:float, y:float, w:float, h:float}
	 */
	public static function slot( array $sheet, $position, array $o = array() ) {
		$per = $sheet['cols'] * $sheet['rows'];
		$p   = max( 1, min( $per, (int) $position ) ) - 1;
		$col = $p % $sheet['cols'];
		$row = (int) floor( $p / $sheet['cols'] );
		$mx  = ( 210 - $sheet['cols'] * $sheet['w'] ) / 2;
		$my  = ( 297 - $sheet['rows'] * $sheet['h'] ) / 2;
		return array(
			'x' => $mx + $col * $sheet['w'] + ( isset( $o['offset_x'] ) ? (float) $o['offset_x'] : 0 ),
			'y' => $my + $row * $sheet['h'] + ( isset( $o['offset_y'] ) ? (float) $o['offset_y'] : 0 ),
			'w' => $sheet['w'],
			'h' => $sheet['h'],
		);
	}

	/**
	 * Recipient address lines of an order (shipping address, billing address as fallback).
	 *
	 * @param WC_Order $order    Order.
	 * @param string   $home     Sender country (the country line is left out for it).
	 * @return string[]
	 */
	public static function recipient_lines( $order, $home = 'CH' ) {
		$type = $order->get_shipping_address_1() ? 'shipping' : 'billing';
		$get  = static function ( $field ) use ( $order, $type ) {
			$method = 'get_' . $type . '_' . $field;
			return is_callable( array( $order, $method ) ) ? trim( (string) $order->$method() ) : '';
		};
		$name    = trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) );
		$country = $get( 'country' );
		$lines   = array_filter(
			array(
				$get( 'company' ),
				$name,
				$get( 'address_1' ),
				$get( 'address_2' ),
				trim( $get( 'postcode' ) . ' ' . $get( 'city' ) ),
			),
			'strlen'
		);
		if ( $country && strtoupper( $country ) !== strtoupper( $home ) ) {
			$countries = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
			$lines[]   = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( isset( $countries[ $country ] ) ? $countries[ $country ] : $country ) : strtoupper( $country );
		}
		return array_values( $lines );
	}

	/**
	 * Draw an address label.
	 *
	 * @param RM24_SPL_PDF $pdf   PDF.
	 * @param WC_Order     $order Order.
	 * @param array        $s     Slot.
	 * @param array        $o     Settings.
	 */
	public static function draw_address( $pdf, $order, array $s, array $o ) {
		$pad   = 7;
		$x     = $s['x'] + $pad;
		$y     = $s['y'] + $pad;
		$w     = $s['w'] - 2 * $pad;
		$large = $s['h'] > 100;

		if ( ! empty( $o['show_sender'] ) ) {
			$sender = implode( ', ', array_filter( array( $o['sender_company'], $o['sender_name'], $o['sender_street'], trim( $o['sender_zip'] . ' ' . $o['sender_city'] ) ), 'strlen' ) );
			$pdf->font( false, 6.5 );
			$pdf->color( array( 80, 80, 80 ) );
			$pdf->text( $x, $y, $pdf->fit( $sender, $w ) );
			$pdf->color( array( 160, 160, 160 ), 'stroke' );
			$pdf->line( $x, $y + 3.6, $x + $w, $y + 3.6, 0.15 );
			$y += 7;
		}

		$lines = self::recipient_lines( $order, $o['sender_country'] );
		if ( ! empty( $o['show_phone'] ) ) {
			$phone = $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone();
			if ( $phone ) {
				$lines[] = $phone;
			}
		}
		$size  = $large ? 14 : 11.5;
		$lh    = $size * 0.45;
		$avail = $s['y'] + $s['h'] - $pad - 6 - $y;
		$x2    = $x + ( $large ? 6 : 10 );
		$top   = $y + max( 0, ( $avail - count( $lines ) * $lh ) / ( $large ? 3 : 2 ) );
		$pdf->color( array( 0, 0, 0 ) );
		$zip   = trim( $order->get_shipping_address_1() ? $order->get_shipping_postcode() . ' ' . $order->get_shipping_city() : $order->get_billing_postcode() . ' ' . $order->get_billing_city() );
		foreach ( $lines as $line ) {
			$pdf->font( $line === $zip, $size );
			$pdf->text( $x2, $top, $pdf->fit( $line, $w - ( $x2 - $x ) ) );
			$top += $lh;
		}

		if ( ! empty( $o['show_order'] ) ) {
			$pdf->font( false, 7 );
			$pdf->color( array( 90, 90, 90 ) );
			/* translators: %s: order number */
			$pdf->text( $x + $w, $s['y'] + $s['h'] - $pad - 2.5, sprintf( __( 'Order %s', 'rm24-paket-label-for-swiss-post' ), $order->get_order_number() ), 'right' );
		}
	}

	/**
	 * PDF with one label per order.
	 *
	 * @param WC_Order[] $orders Orders.
	 * @param string     $sheet  Sheet key.
	 * @param int        $start  First position on the first sheet.
	 * @param array      $args   Print arguments (also passed to add-ons).
	 * @return string PDF.
	 */
	public static function pdf( array $orders, $sheet, $start = 1, array $args = array() ) {
		$o      = RM24_SPL_Settings::all();
		$sheets = RM24_SPL_Settings::sheets();
		$def    = isset( $sheets[ $sheet ] ) ? $sheets[ $sheet ] : reset( $sheets );
		$per    = $def['cols'] * $def['rows'];
		$pos    = max( 1, min( $per, (int) $start ) );
		$pdf    = new RM24_SPL_PDF();
		$pdf->add_page();
		foreach ( $orders as $order ) {
			if ( $pos > $per ) {
				$pdf->add_page();
				$pos = 1;
			}
			$slot = self::slot( $def, $pos, $o );
			/**
			 * Draw the label yourself (RM24 Paket-Label for Swiss Post PRO: franked label).
			 *
			 * @param bool         $done  True when the label has been drawn.
			 * @param RM24_SPL_PDF $pdf   PDF.
			 * @param WC_Order     $order Order.
			 * @param array        $slot  x, y, w, h in mm.
			 * @param array        $args  Print arguments.
			 */
			if ( ! apply_filters( 'rm24_spl_draw_label', false, $pdf, $order, $slot, $args ) ) {
				self::draw_address( $pdf, $order, $slot, $o );
			}
			++$pos;
		}
		return $pdf->output( __( 'Shipping labels', 'rm24-paket-label-for-swiss-post' ) );
	}
}
