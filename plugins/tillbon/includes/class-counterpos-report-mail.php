<?php
/**
 * The day report by e-mail.
 *
 * Sent the moment the till is closed, to the shop owner, the accountant or
 * both: what was taken, how it was paid, what came back, the VAT per rate
 * and whether the drawer matched. Whoever was not in the shop that day
 * still knows how it went, and the accountant gets the same figures every
 * evening without anyone having to remember to forward them.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds and sends the report.
 */
class CounterPOS_Report_Mail {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'counterpos_shift_closed', array( __CLASS__, 'on_close' ), 10, 1 );
	}

	/**
	 * The addresses from the settings, cleaned.
	 *
	 * @return string[]
	 */
	public static function recipients() {
		$ruw = (string) CounterPOS_Settings::get( 'report_email' );
		$uit = array();
		foreach ( preg_split( '/[\s,;]+/', $ruw ) as $adres ) {
			$adres = sanitize_email( $adres );
			if ( $adres && is_email( $adres ) ) {
				$uit[] = $adres;
			}
		}
		return array_values( array_unique( $uit ) );
	}

	/**
	 * Mail the report when the till closes, if anyone asked for it.
	 *
	 * @param int $id Shift id.
	 */
	public static function on_close( $id ) {
		if ( self::recipients() ) {
			self::send( $id );
		}
	}

	/**
	 * Send the report of one session.
	 *
	 * @param int $id Shift id.
	 * @return string[]|WP_Error The addresses it went to.
	 */
	public static function send( $id ) {
		$aan = self::recipients();
		if ( ! $aan ) {
			return new WP_Error( 'counterpos_no_report_email', __( 'No address to send the day report to. Fill one in under Settings, Day report by e-mail.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$cijfers = CounterPOS_Shift::figures( $id );
		if ( is_wp_error( $cijfers ) ) {
			return $cijfers;
		}

		$winkel = (string) CounterPOS_Settings::get( 'shop_name' );
		$datum  = $cijfers['closed'] ? $cijfers['closed'] : $cijfers['opened'];
		$onderwerp = sprintf(
			/* translators: 1: shop name, 2: date and time of the close, 3: turnover. */
			__( '%1$s: day close %2$s, %3$s taken', 'tillbon' ),
			$winkel,
			$datum,
			html_entity_decode( wp_strip_all_tags( wc_price( $cijfers['turnover'] ) ) )
		);

		$verstuurd = wp_mail(
			$aan,
			$onderwerp,
			self::html( $cijfers, CounterPOS_Shift::orders( $id ) ),
			array( 'Content-Type: text/html; charset=UTF-8' )
		);

		if ( ! $verstuurd ) {
			return new WP_Error( 'counterpos_mail_failed', __( 'WordPress could not send the e-mail. Check that this site can send mail at all, for instance with a password reset.', 'tillbon' ), array( 'status' => 500 ) );
		}
		return $aan;
	}

	/**
	 * VAT per rate over a set of sales, with what was paid back taken off.
	 *
	 * @param WC_Order[] $orders Sales.
	 * @return array[] Each with pct, base and tax, highest rate first.
	 */
	public static function vat( array $orders ) {
		$per = array();

		foreach ( $orders as $order ) {
			$tarieven = array();
			foreach ( $order->get_items( 'tax' ) as $tax_item ) {
				$tarieven[ (int) $tax_item->get_rate_id() ] = (float) $tax_item->get_rate_percent();
			}

			$bronnen = array_merge( array( $order ), $order->get_refunds() );
			foreach ( $bronnen as $bron ) {
				foreach ( $bron->get_items( array( 'line_item', 'fee', 'shipping' ) ) as $item ) {
					$belast = $item->get_taxes();
					$totaal = isset( $belast['total'] ) ? array_filter( (array) $belast['total'], 'strlen' ) : array();
					$basis  = (float) $item->get_total();
					if ( ! $totaal ) {
						$totaal = array( 0 => 0 );
					}
					foreach ( $totaal as $rate_id => $bedrag ) {
						$pct = $tarieven[ (int) $rate_id ] ?? 0.0;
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
						$basis                = 0.0;
					}
				}
			}
		}

		usort(
			$per,
			static function ( $a, $b ) {
				return $b['pct'] <=> $a['pct'];
			}
		);
		return $per;
	}

	/**
	 * The best sellers of the session, by pieces, returns taken off.
	 *
	 * @param WC_Order[] $orders Sales.
	 * @param int        $max    How many.
	 * @return array[]
	 */
	public static function top( array $orders, $max = 10 ) {
		$per = array();
		foreach ( $orders as $order ) {
			foreach ( $order->get_items() as $item_id => $item ) {
				$sleutel = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
				$netto   = (int) $item->get_quantity() - (int) abs( (float) $order->get_qty_refunded_for_item( $item_id ) );
				if ( ! isset( $per[ $sleutel ] ) ) {
					$per[ $sleutel ] = array(
						'name'  => $item->get_name(),
						'qty'   => 0,
						'total' => 0.0,
					);
				}
				$per[ $sleutel ]['qty']   += $netto;
				$per[ $sleutel ]['total'] += ( (float) $item->get_total() + (float) $item->get_total_tax() ) * ( $netto / max( 1, (int) $item->get_quantity() ) );
			}
		}
		$per = array_filter(
			$per,
			static function ( $r ) {
				return $r['qty'] > 0;
			}
		);
		usort(
			$per,
			static function ( $a, $b ) {
				return array( $b['qty'], $b['total'] ) <=> array( $a['qty'], $a['total'] );
			}
		);
		return array_slice( $per, 0, $max );
	}

	/**
	 * The mail itself. Inline styles only: mail programs ignore style sheets.
	 *
	 * @param array      $c      Figures from CounterPOS_Shift::figures().
	 * @param WC_Order[] $orders The sales of the session.
	 * @return string
	 */
	public static function html( array $c, array $orders ) {
		$th  = 'text-align:left;padding:6px 10px;border-bottom:2px solid #ddd;font-weight:600';
		$thr = 'text-align:right;padding:6px 10px;border-bottom:2px solid #ddd;font-weight:600';
		$td  = 'padding:6px 10px;border-bottom:1px solid #eee';
		$tdr = 'padding:6px 10px;border-bottom:1px solid #eee;text-align:right;white-space:nowrap';
		$h2  = 'font-size:16px;margin:24px 0 8px';
		$tab = 'border-collapse:collapse;width:100%;max-width:640px;font-size:14px';

		$geld = static function ( $bedrag ) {
			return wp_strip_all_tags( wc_price( $bedrag ) );
		};

		ob_start();
		?>
<div style="font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1d2327;max-width:640px">
	<h1 style="font-size:20px;margin:0 0 4px"><?php echo esc_html( (string) CounterPOS_Settings::get( 'shop_name' ) ); ?></h1>
	<p style="margin:0 0 16px;color:#50575e">
		<?php
		printf(
			/* translators: 1: opened at, 2: closed at. */
			esc_html__( 'Till session from %1$s to %2$s', 'tillbon' ),
			esc_html( $c['opened'] ),
			esc_html( $c['closed'] ? $c['closed'] : '…' )
		);
		?>
	</p>

	<table style="<?php echo esc_attr( $tab ); ?>">
		<tr><td style="<?php echo esc_attr( $td ); ?>"><?php esc_html_e( 'Sales', 'tillbon' ); ?></td><td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( (string) $c['orders'] ); ?></td></tr>
		<tr><td style="<?php echo esc_attr( $td ); ?>"><?php esc_html_e( 'Sold', 'tillbon' ); ?></td><td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( $c['gross'] ) ); ?></td></tr>
		<tr><td style="<?php echo esc_attr( $td ); ?>"><?php esc_html_e( 'Paid back', 'tillbon' ); ?></td><td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( -1 * $c['refunded'] ) ); ?></td></tr>
		<tr><td style="<?php echo esc_attr( $td ); ?>"><strong><?php esc_html_e( 'Turnover', 'tillbon' ); ?></strong></td><td style="<?php echo esc_attr( $tdr ); ?>"><strong><?php echo esc_html( $geld( $c['turnover'] ) ); ?></strong></td></tr>
	</table>

	<?php if ( $c['methods'] ) : ?>
		<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php esc_html_e( 'By payment method', 'tillbon' ); ?></h2>
		<table style="<?php echo esc_attr( $tab ); ?>">
			<tr>
				<th style="<?php echo esc_attr( $th ); ?>"><?php esc_html_e( 'Method', 'tillbon' ); ?></th>
				<th style="<?php echo esc_attr( $thr ); ?>"><?php esc_html_e( 'Sales', 'tillbon' ); ?></th>
				<th style="<?php echo esc_attr( $thr ); ?>"><?php esc_html_e( 'Paid back', 'tillbon' ); ?></th>
				<th style="<?php echo esc_attr( $thr ); ?>"><?php esc_html_e( 'Net', 'tillbon' ); ?></th>
			</tr>
			<?php foreach ( $c['methods'] as $m ) : ?>
				<tr>
					<td style="<?php echo esc_attr( $td ); ?>"><?php echo esc_html( $m['method'] ); ?></td>
					<td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( (string) $m['count'] ); ?></td>
					<td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( -1 * $m['refunded'] ) ); ?></td>
					<td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( $m['total'] - $m['refunded'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
	<?php endif; ?>

	<?php if ( null !== $c['expected'] ) : ?>
		<?php $verschil = null === $c['counted'] ? null : round( $c['counted'] - $c['expected'], 2 ); ?>
		<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php esc_html_e( 'Cash drawer', 'tillbon' ); ?></h2>
		<table style="<?php echo esc_attr( $tab ); ?>">
			<tr><td style="<?php echo esc_attr( $td ); ?>"><?php esc_html_e( 'Float at the start', 'tillbon' ); ?></td><td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( $c['float_start'] ) ); ?></td></tr>
			<tr><td style="<?php echo esc_attr( $td ); ?>"><?php esc_html_e( 'Should be in the drawer', 'tillbon' ); ?></td><td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( $c['expected'] ) ); ?></td></tr>
			<tr><td style="<?php echo esc_attr( $td ); ?>"><?php esc_html_e( 'Counted', 'tillbon' ); ?></td><td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( null === $c['counted'] ? '—' : $geld( $c['counted'] ) ); ?></td></tr>
			<?php if ( null !== $verschil ) : ?>
				<tr>
					<td style="<?php echo esc_attr( $td ); ?>"><strong><?php esc_html_e( 'Difference', 'tillbon' ); ?></strong></td>
					<td style="padding:6px 10px;border-bottom:1px solid #eee;text-align:right;white-space:nowrap;font-weight:600;color:<?php echo abs( $verschil ) < 0.005 ? '#008a20' : '#b32d2e'; ?>"><?php echo esc_html( ( $verschil > 0 ? '+' : '' ) . $geld( $verschil ) ); ?></td>
				</tr>
			<?php endif; ?>
		</table>
	<?php endif; ?>

	<?php $btw = self::vat( $orders ); ?>
	<?php if ( $btw && ( count( $btw ) > 1 || $btw[0]['tax'] > 0 ) ) : ?>
		<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php esc_html_e( 'VAT', 'tillbon' ); ?></h2>
		<table style="<?php echo esc_attr( $tab ); ?>">
			<tr>
				<th style="<?php echo esc_attr( $th ); ?>"><?php esc_html_e( 'Rate', 'tillbon' ); ?></th>
				<th style="<?php echo esc_attr( $thr ); ?>"><?php esc_html_e( 'Excl. VAT', 'tillbon' ); ?></th>
				<th style="<?php echo esc_attr( $thr ); ?>"><?php esc_html_e( 'VAT amount', 'tillbon' ); ?></th>
				<th style="<?php echo esc_attr( $thr ); ?>"><?php esc_html_e( 'Incl. VAT', 'tillbon' ); ?></th>
			</tr>
			<?php foreach ( $btw as $rij ) : ?>
				<tr>
					<td style="<?php echo esc_attr( $td ); ?>"><?php echo esc_html( rtrim( rtrim( number_format( $rij['pct'], 2, wc_get_price_decimal_separator(), '' ), '0' ), wc_get_price_decimal_separator() ) . '%' ); ?></td>
					<td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( $rij['base'] ) ); ?></td>
					<td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( $rij['tax'] ) ); ?></td>
					<td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( $rij['base'] + $rij['tax'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
	<?php endif; ?>

	<?php foreach ( (array) $c['breakdowns'] as $deel ) : ?>
		<?php if ( empty( $deel['rows'] ) ) : ?>
			<?php continue; ?>
		<?php endif; ?>
		<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php echo esc_html( (string) $deel['title'] ); ?></h2>
		<table style="<?php echo esc_attr( $tab ); ?>">
			<?php foreach ( $deel['rows'] as $rij ) : ?>
				<tr>
					<td style="<?php echo esc_attr( $td ); ?>"><?php echo esc_html( (string) $rij['label'] ); ?></td>
					<td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( (string) $rij['count'] ); ?></td>
					<td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( (float) $rij['total'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
	<?php endforeach; ?>

	<?php $top = self::top( $orders ); ?>
	<?php if ( $top ) : ?>
		<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php esc_html_e( 'Best sellers', 'tillbon' ); ?></h2>
		<table style="<?php echo esc_attr( $tab ); ?>">
			<?php foreach ( $top as $rij ) : ?>
				<tr>
					<td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $rij['qty'] . '×' ); ?></td>
					<td style="<?php echo esc_attr( $td ); ?>"><?php echo esc_html( $rij['name'] ); ?></td>
					<td style="<?php echo esc_attr( $tdr ); ?>"><?php echo esc_html( $geld( $rij['total'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
	<?php endif; ?>

	<?php if ( '' !== $c['note'] ) : ?>
		<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php esc_html_e( 'Note', 'tillbon' ); ?></h2>
		<p style="white-space:pre-line;margin:0"><?php echo esc_html( $c['note'] ); ?></p>
	<?php endif; ?>

	<p style="margin:28px 0 0;font-size:12px;color:#787c82">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . CounterPOS_Shift_Page::SLUG ) ); ?>" style="color:#2271b1"><?php esc_html_e( 'Open the day close', 'tillbon' ); ?></a>
		&nbsp;·&nbsp; <?php esc_html_e( 'Sent by Tillbon', 'tillbon' ); ?>
	</p>
</div>
		<?php
		return (string) ob_get_clean();
	}
}
