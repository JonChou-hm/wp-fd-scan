<?php
/**
 * Invoice template.
 *
 * Copy this file to yourtheme/invoice-for-woocommerce/invoice.php to customize it.
 * Always escape output: the result is rendered by a PDF engine but still parsed as HTML.
 *
 * Available variables:
 *
 * @var WC_Order $order       The order.
 * @var array    $items       Invoice lines: [ [ 'name' => '', 'qty' => '', 'price' => '' ], ... ].
 * @var string   $currency    Currency text.
 * @var string   $logo        Logo as data URI (or empty).
 * @var string   $vat_number  Customer VAT number.
 * @var bool     $vat_enabled Whether VAT fields are enabled in the settings.
 * @var callable $meta        $meta( 'key' ) returns order meta as string.
 * @var callable $opt         $opt( 'field_1' ) returns the label/option for the current invoice language.
 * @var callable $money       $money( $amount ) formats an amount (converted with the exchange rate for the second language).
 * @var string   $footer      Footer text.
 * @var string   $lang        '' for the main invoice, 'lang' for the second-language invoice (premium).
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Print a "<b>label</b> value" cell.
 */
$cell = function ( $label, $value = '' ) {
	echo '<td><b>' . esc_html( $label ) . '</b> ' . esc_html( $value ) . '</td>';
};

$invoice_number = $meta( 'invoice_number' );
$customer_id    = '' !== $vat_number ? substr( $vat_number, 2 ) : '';
$percent        = $meta( 'ifv_get_procent' );
$fee            = $meta( 'ifv_get_fee' );
?>
<html>
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
	<style>
		* { font-family: "DejaVu Sans", sans-serif; }
		b { font-weight: bold; color: #222222; }
		table { border: none; vertical-align: top; font-size: 12px; border-collapse: separate; }
		table td { border: 1px solid #eee; padding: 5px; }
		.table td { width: 50%; }
		.ifw-logo { width: 50%; text-align: center; margin-left: 25%; margin-right: 25%; max-height: 100px; }
		.ifw-logo img { display: inline-table; text-align: center; }
		.num { white-space: nowrap; }
	</style>
</head>
<body>
	<?php if ( '' !== $logo ) : ?>
		<div class="ifw-logo"><img style="height: 80px; text-align: center;" alt="" src="<?php echo esc_attr( $logo ); ?>"/></div>
	<?php endif; ?>

	<?php if ( '' !== $opt( 'field_1' ) ) : ?>
		<h1 style="text-align: center;"><?php echo esc_html( $opt( 'field_1' ) ); ?></h1>
	<?php endif; ?>
	<?php if ( '' !== $opt( 'field_2' ) ) : ?>
		<h5 style="text-align: center;"><?php echo esc_html( $opt( 'field_2' ) ); ?></h5>
	<?php endif; ?>

	<table style="width: 100%;">
		<tr>
			<?php
			if ( '' !== $opt( 'field_4' ) && '' !== $invoice_number ) {
				$cell( $opt( 'field_4' ), $invoice_number );
			}
			if ( '' !== $opt( 'field_6' ) && '' !== $meta( 'get_date_created' ) ) {
				$cell( $opt( 'field_6' ), $meta( 'get_date_created' ) );
			}
			if ( '' !== $opt( 'field_7' ) && '' !== $meta( 'get_date_complate' ) ) {
				$cell( $opt( 'field_7' ), $meta( 'get_date_complate' ) );
			}
			?>
		</tr>
	</table>

	<table class="table" style="width: 100%;">
		<tr>
			<?php
			$cell( $opt( 'field_8' ), $meta( 'ifv_customer' ) );
			$cell( $opt( 'field_14' ), $opt( 'field_49' ) );
			?>
		</tr>
		<?php if ( $vat_enabled ) : ?>
			<tr>
				<?php
				$cell( $opt( 'field_9' ), $vat_number );
				$cell( $opt( 'field_15' ), $opt( 'field_16' ) );
				?>
			</tr>
			<tr>
				<?php
				$cell( $opt( 'field_10' ), $customer_id );
				$cell( $opt( 'field_17' ), $opt( 'field_18' ) );
				?>
			</tr>
		<?php endif; ?>
		<tr>
			<?php
			$cell( $opt( 'field_11' ), $meta( 'ifv_city' ) );
			$cell( $opt( 'field_19' ), $opt( 'field_20' ) );
			?>
		</tr>
		<tr>
			<?php
			$cell( $opt( 'field_12' ), $meta( 'ifv_address' ) );
			$cell( $opt( 'field_21' ), $opt( 'field_22' ) );
			?>
		</tr>
		<tr>
			<?php
			$cell( $opt( 'field_13' ), $meta( 'ifv_customer_name' ) );
			$cell( $opt( 'field_23' ), $opt( 'field_24' ) );
			?>
		</tr>
	</table>

	<table style="width: 100%;">
		<tr>
			<td><b><?php echo esc_html( $opt( 'field_28' ) ); ?></b></td>
			<td><b><?php echo esc_html( $opt( 'field_30' ) ); ?></b></td>
			<td><b><?php echo esc_html( $opt( 'field_31' ) ); ?></b></td>
		</tr>
		<?php foreach ( $items as $item ) : ?>
			<tr>
				<td><?php echo esc_html( isset( $item['name'] ) ? $item['name'] : '' ); ?></td>
				<td class="num"><?php echo esc_html( isset( $item['qty'] ) ? $item['qty'] : '' ); ?></td>
				<td class="num"><?php echo esc_html( isset( $item['price'] ) ? $money( $item['price'] ) : '' ); ?></td>
			</tr>
		<?php endforeach; ?>
	</table>

	<table style="width: 100%;">
		<tr>
			<?php
			$cell( $opt( 'field_26' ), '#' . $meta( 'ifv_order_id' ) );
			$cell( $opt( 'field_32' ), $money( $meta( 'ifv_get_base_price' ) ) );
			$cell( $opt( 'field_33' ), $currency );
			?>
		</tr>
	</table>

	<table style="width: 100%;">
		<tr>
			<td><b><?php echo esc_html( $opt( 'field_34' ) ); ?></b></td>
			<td class="num"><?php echo '' !== $meta( 'ifv_get_price' ) ? esc_html( $money( $meta( 'ifv_get_price' ) ) . ' ' . $currency ) : ''; ?></td>
		</tr>
		<?php if ( $vat_enabled ) : ?>
			<tr>
				<td><b><?php echo esc_html( trim( $opt( 'field_35' ) . ' ' . $percent ) ); ?></b></td>
				<td class="num"><?php echo '' !== $opt( 'field_35' ) ? esc_html( $money( $fee ) . ' ' . $currency ) : ''; ?></td>
			</tr>
		<?php endif; ?>
		<tr>
			<td><b><?php echo esc_html( $opt( 'field_36' ) ); ?></b></td>
			<td class="num"><?php echo '' !== $meta( 'ifv_get_total' ) ? esc_html( $money( $meta( 'ifv_get_total' ) ) . ' ' . $currency ) : ''; ?></td>
		</tr>
	</table>

	<?php
	$payment = '' !== $opt( 'custom_payment_method' ) ? $opt( 'custom_payment_method' ) : $meta( 'ifv_get_payment_method' );
	if ( '' !== $opt( 'field_38' ) && '' !== $payment ) :
		?>
		<table style="width: 100%;">
			<tr><?php $cell( $opt( 'field_38' ), $payment ); ?></tr>
		</table>
	<?php endif; ?>

	<table style="width: 100%;">
		<tr>
			<td><b><?php echo esc_html( $opt( 'field_40' ) ); ?></b></td>
			<td><?php echo esc_html( $meta( 'get_date_created' ) ); ?></td>
		</tr>
		<?php if ( get_option( 'activate_grounds_for_zero' ) ) : ?>
			<tr>
				<?php if ( '' !== $opt( 'field_41' ) ) : ?>
					<td><b><?php echo esc_html( $opt( 'field_41' ) ); ?></b></td>
				<?php endif; ?>
				<?php if ( '' !== $opt( 'field_42' ) && '' !== $fee && '0%' === $percent ) : ?>
					<td><?php echo esc_html( $opt( 'field_42' ) ); ?></td>
				<?php endif; ?>
			</tr>
		<?php endif; ?>
		<?php if ( '' !== $opt( 'field_43' ) ) : ?>
			<tr>
				<td><b><?php echo esc_html( $opt( 'field_43' ) ); ?></b></td>
				<td><?php echo esc_html( $opt( 'field_44' ) ); ?></td>
			</tr>
		<?php endif; ?>
		<?php if ( '' !== $opt( 'field_45' ) && '' !== $meta( 'ifv_place' ) ) : ?>
			<tr>
				<td><b><?php echo esc_html( $opt( 'field_45' ) ); ?></b></td>
				<td><?php echo esc_html( $meta( 'ifv_place' ) ); ?></td>
			</tr>
		<?php endif; ?>
	</table>

	<table style="width: 100%;">
		<tr>
			<?php
			if ( '' !== $opt( 'field_46' ) && '' !== $meta( 'ifv_customer' ) ) {
				$cell( $opt( 'field_46' ), $meta( 'ifv_customer' ) );
			}
			if ( '' !== $opt( 'field_47' ) ) {
				$cell( $opt( 'field_47' ), $opt( 'field_49' ) );
			}
			?>
		</tr>
	</table>

	<?php if ( '' !== $footer ) : ?>
		<table style="width: 100%; border: 0;">
			<tr><td style="border: 0; text-align: center;"><?php echo nl2br( esc_html( $footer ) ); ?></td></tr>
		</table>
	<?php endif; ?>

	<?php do_action( 'ifw_invoice_template_end', $order, $lang ); ?>
</body>
</html>
