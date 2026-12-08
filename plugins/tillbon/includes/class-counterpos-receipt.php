<?php
/**
 * The printable receipt.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders a narrow receipt, sized for an 80 mm thermal printer.
 */
class CounterPOS_Receipt {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_post_counterpos_receipt', array( __CLASS__, 'render' ) );
	}

	/**
	 * Link to the receipt for an order.
	 *
	 * @param int $order_id Order id.
	 * @return string
	 */
	public static function url( $order_id ) {
		// Deliberately not wp_nonce_url(): that returns an HTML escaped URL,
		// and the &amp; in it survives into the href when the link is handed
		// to the browser through JSON, which breaks the nonce.
		return add_query_arg(
			array(
				'action'   => 'counterpos_receipt',
				'order'    => absint( $order_id ),
				'_wpnonce' => wp_create_nonce( 'counterpos_receipt_' . absint( $order_id ) ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * The barcode printed on the receipt, so a return starts with one scan.
	 *
	 * An EAN-13 in the GS1 range 980, which is set aside for refund receipts
	 * and is never on a product, followed by the order id. Digits only: a
	 * scanner set to US on an AZERTY keyboard turns letters into nonsense,
	 * and digits are repaired reliably.
	 *
	 * @param int $order_id Order id.
	 * @return string 13 digits, or an empty string for an id that does not fit.
	 */
	public static function code( $order_id ) {
		$order_id = absint( $order_id );
		if ( ! $order_id || $order_id > 999999999 ) {
			return '';
		}
		$basis = '980' . str_pad( (string) $order_id, 9, '0', STR_PAD_LEFT );
		return $basis . self::check_digit( $basis );
	}

	/**
	 * The order a scanned receipt code points at.
	 *
	 * @param string $code Scanned code.
	 * @return int Order id, or 0 when this is not one of our receipt codes.
	 */
	public static function order_from_code( $code ) {
		$code = (string) $code;
		if ( ! preg_match( '/^980\d{10}$/', $code ) ) {
			return 0;
		}
		if ( self::check_digit( substr( $code, 0, 12 ) ) !== (int) substr( $code, 12 ) ) {
			return 0;
		}
		return (int) substr( $code, 3, 9 );
	}

	/**
	 * EAN check digit for twelve digits.
	 *
	 * @param string $digits Twelve digits.
	 * @return int
	 */
	private static function check_digit( $digits ) {
		$som = 0;
		for ( $i = 0; $i < 12; $i++ ) {
			$som += (int) $digits[ $i ] * ( $i % 2 ? 3 : 1 );
		}
		return ( 10 - $som % 10 ) % 10;
	}

	/**
	 * An EAN-13 as SVG, sharp on a thermal printer at any size.
	 *
	 * @param string $code Thirteen digits with a valid check digit.
	 * @return string
	 */
	public static function barcode_svg( $code ) {
		if ( ! preg_match( '/^\d{13}$/', $code ) ) {
			return '';
		}
		$l = array( '0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011' );
		$g = array( '0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111' );
		$r = array( '1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100' );
		$p = array( 'LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL' );

		$pariteit = $p[ (int) $code[0] ];
		$m        = '101';
		for ( $i = 1; $i <= 6; $i++ ) {
			$m .= 'G' === $pariteit[ $i - 1 ] ? $g[ (int) $code[ $i ] ] : $l[ (int) $code[ $i ] ];
		}
		$m .= '01010';
		for ( $i = 7; $i <= 12; $i++ ) {
			$m .= $r[ (int) $code[ $i ] ];
		}
		$m .= '101';

		$rust = 9;
		$pad  = '';
		$len  = strlen( $m );
		for ( $i = 0; $i < $len; ) {
			if ( '1' !== $m[ $i ] ) {
				++$i;
				continue;
			}
			$start = $i;
			while ( $i < $len && '1' === $m[ $i ] ) {
				++$i;
			}
			$pad .= 'M' . ( $start + $rust ) . ' 0h' . ( $i - $start ) . 'v40h-' . ( $i - $start ) . 'z';
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . ( $len + 2 * $rust ) . ' 40" preserveAspectRatio="none" shape-rendering="crispEdges" aria-hidden="true"><path d="' . esc_attr( $pad ) . '" fill="#000"/></svg>';
	}

	/**
	 * VAT per rate: the rate, the amount it was charged on, and the VAT.
	 *
	 * Worked out per line from the taxes WooCommerce stored on it, so a
	 * discount spread over the lines is already in the base. Lines without
	 * any tax are grouped as 0%, but only when the order has tax at all:
	 * a shop that does not charge VAT gets no table.
	 *
	 * @param WC_Order $order The order.
	 * @return array[] Each with rate (label), base and tax, highest rate first.
	 */
	public static function vat_breakdown( $order ) {
		$tarieven = array();
		foreach ( $order->get_items( 'tax' ) as $tax_item ) {
			$tarieven[ (int) $tax_item->get_rate_id() ] = (float) $tax_item->get_rate_percent();
		}
		if ( ! $tarieven ) {
			return array();
		}

		$per = array();
		foreach ( $order->get_items( array( 'line_item', 'fee', 'shipping' ) ) as $item ) {
			$belast = $item->get_taxes();
			$totaal = isset( $belast['total'] ) ? array_filter( (array) $belast['total'], 'strlen' ) : array();
			$basis  = (float) $item->get_total();

			if ( ! $totaal ) {
				$totaal = array( 0 => 0 );
			}
			foreach ( $totaal as $rate_id => $bedrag ) {
				$pct = isset( $tarieven[ (int) $rate_id ] ) ? $tarieven[ (int) $rate_id ] : 0.0;
				$key = (string) $pct;
				if ( ! isset( $per[ $key ] ) ) {
					$per[ $key ] = array(
						'pct'  => $pct,
						'base' => 0.0,
						'tax'  => 0.0,
					);
				}
				$per[ $key ]['base'] += $basis;
				$per[ $key ]['tax']  += (float) $bedrag;
				// A line taxed at two rates at once (rare, compound tax) must
				// not count its base twice.
				$basis = 0.0;
			}
		}

		usort(
			$per,
			static function ( $a, $b ) {
				return $b['pct'] <=> $a['pct'];
			}
		);

		$uit = array();
		foreach ( $per as $rij ) {
			$uit[] = array(
				'rate' => str_replace( '.', wc_get_price_decimal_separator(), rtrim( rtrim( number_format( $rij['pct'], 2, '.', '' ), '0' ), '.' ) ) . '%',
				'base' => round( $rij['base'], 2 ),
				'tax'  => round( $rij['tax'], 2 ),
			);
		}
		return $uit;
	}

	/**
	 * Output the receipt as a standalone page.
	 */
	public static function render() {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;

		if ( ! counterpos_can_use() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tillbon' ) );
		}
		check_admin_referer( 'counterpos_receipt_' . $order_id );

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'tillbon' ) );
		}

		$settings = CounterPOS_Settings::all();
		$created  = $order->get_date_created();
		$stamp    = $created ? $created->date_i18n( 'd/m/Y H:i' ) : '';
		$koper    = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		// A page of its own, outside the admin screens, so its two small
		// files are registered here and printed in place below.
		wp_register_style( 'counter-pos-receipt', COUNTERPOS_URL . 'assets/counterpos-receipt.css', array(), COUNTERPOS_VERSION );
		wp_register_script( 'counter-pos-receipt', COUNTERPOS_URL . 'assets/counterpos-receipt.js', array(), COUNTERPOS_VERSION, true );

		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( sprintf( /* translators: %s: order number. */ __( 'Receipt %s', 'tillbon' ), $order->get_order_number() ) ); ?></title>
	<?php wp_print_styles( 'counter-pos-receipt' ); ?>
</head>
<body>
	<h1><?php echo esc_html( $settings['shop_name'] ); ?></h1>
	<div class="meta">
		<?php echo esc_html( $stamp ); ?><br>
		<?php echo esc_html( sprintf( /* translators: %s: order number. */ __( 'Order %s', 'tillbon' ), $order->get_order_number() ) ); ?>
		<?php if ( $koper ) : ?><br><?php echo esc_html( $koper ); ?><?php endif; ?>
		<?php
		/**
		 * Extra lines under the order number, for example who served.
		 * Print escaped text, each line starting with a <br>.
		 *
		 * @param WC_Order $order The order.
		 */
		do_action( 'counterpos_receipt_meta', $order );
		?>
	</div>
	<div class="rule"></div>
	<table>
		<?php foreach ( $order->get_items() as $item ) : ?>
			<tr>
				<td class="q"><?php echo esc_html( $item->get_quantity() ); ?>&times;</td>
				<td><?php echo esc_html( $item->get_name() ); ?></td>
				<td class="a"><?php echo wp_kses_post( wc_price( $order->get_line_subtotal( $item, true ), array( 'currency' => $order->get_currency() ) ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		<?php foreach ( $order->get_items( 'fee' ) as $fee ) : ?>
			<tr>
				<td class="q"></td>
				<td><?php echo esc_html( $fee->get_name() ); ?></td>
				<td class="a"><?php echo wp_kses_post( wc_price( (float) $fee->get_total() + (float) $fee->get_total_tax(), array( 'currency' => $order->get_currency() ) ) ); ?></td>
			</tr>
		<?php endforeach; ?>
	</table>
	<div class="rule"></div>
	<table>
		<tr class="tot">
			<td colspan="2"><?php esc_html_e( 'Total', 'tillbon' ); ?></td>
			<td class="a"><?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?></td>
		</tr>
		<tr>
			<td colspan="2"><?php esc_html_e( 'Paid by', 'tillbon' ); ?></td>
			<td class="a"><?php echo esc_html( $order->get_payment_method_title() ); ?></td>
		</tr>
	</table>
	<?php $btw = self::vat_breakdown( $order ); ?>
	<?php if ( $btw ) : ?>
		<div class="rule"></div>
		<table class="vat">
			<tr>
				<th><?php esc_html_e( 'VAT', 'tillbon' ); ?></th>
				<th class="a"><?php esc_html_e( 'Excl. VAT', 'tillbon' ); ?></th>
				<th class="a"><?php esc_html_e( 'VAT amount', 'tillbon' ); ?></th>
			</tr>
			<?php foreach ( $btw as $rij ) : ?>
				<tr>
					<td><?php echo esc_html( $rij['rate'] ); ?></td>
					<td class="a"><?php echo wp_kses_post( wc_price( $rij['base'], array( 'currency' => $order->get_currency() ) ) ); ?></td>
					<td class="a"><?php echo wp_kses_post( wc_price( $rij['tax'], array( 'currency' => $order->get_currency() ) ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
	<?php endif; ?>
	<?php if ( $settings['receipt_footer'] ) : ?>
		<footer><?php echo esc_html( $settings['receipt_footer'] ); ?></footer>
	<?php endif; ?>
	<?php $code = self::code( $order->get_id() ); ?>
	<?php if ( $code ) : ?>
		<div class="code">
			<?php echo self::barcode_svg( $code ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from digits only, path escaped inside. ?>
			<span><?php echo esc_html( $code ); ?></span>
		</div>
	<?php endif; ?>
	<div class="noprint"><button type="button" class="cp-print"><?php esc_html_e( 'Print', 'tillbon' ); ?></button></div>
	<?php wp_print_scripts( 'counter-pos-receipt' ); ?>
</body>
</html>
		<?php
		exit;
	}
}
