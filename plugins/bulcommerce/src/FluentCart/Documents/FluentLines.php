<?php
/**
 * Reads a FluentCart order into document lines.
 *
 * The same two shapes the WooCommerce reader knows, for the same reason:
 *  - "tax":       FluentCart's own tax engine worked the VAT out and recorded it on the order, per rate
 *                 and per line. That VAT is what the shop charged and what its own reports show, so the
 *                 document states it rather than a figure of our own; the line nets are rounded to add
 *                 up to (total - VAT) exactly.
 *  - "inclusive": no tax in FluentCart. Prices are VAT-inclusive and the rate comes from the product or
 *                 the plugin settings, which is how a Bulgarian shop that does not use the tax engine
 *                 prices its goods.
 *
 * Amounts in FluentCart are whole cents, which is what a document works in too, so nothing is parsed
 * out of a decimal string here.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart\Documents;

use BulCommerce\Documents\Document;
use BulCommerce\Settings;
use BulCommerce\Vat\Allocation;
use BulCommerce\Vat\CalculationException;
use BulCommerce\Vat\EuVatRegime;
use BulCommerce\Vat\Line;
use BulCommerce\Vat\Money;
use BulCommerce\Vat\Rate;

final class FluentLines {

	/** Our own VAT rate on a product, the same meta the WooCommerce side reads (both are posts). */
	public const PRODUCT_RATE_META = '_bulcom_vat_rate';

	public const MODE_TAX       = 'tax';
	public const MODE_INCLUSIVE = 'inclusive';

	/**
	 * @param object $order a FluentCart order
	 * @return array{lines:Line[],authoritative_vat:array<int,int>|null}
	 */
	public function for_order( $order ): array {
		$this->assert_documentable( $order );
		$mode  = self::mode( $order );
		$items = $this->items( $order );
		$total = (int) round( (float) ( $order->total_amount ?? 0 ) );

		$charged = 0;
		foreach ( $items as $item ) {
			$charged += (int) $item['gross'];
		}
		$shipping = $this->shipping( $order, $total - $charged );
		if ( null !== $shipping ) {
			$items[] = $shipping;
		}
		if ( ! $items ) {
			throw new CalculationException( __( 'The order has nothing on it to document.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		if ( self::MODE_INCLUSIVE === $mode ) {
			$lines = array();
			foreach ( $items as $item ) {
				$lines[] = Line::gross( $item['kind'], $item['name'], $item['quantity'], (int) $item['gross'], $this->configured_rate( $order, $item ), $item['unit'], $item['sku'], $item['ref'] );
			}
			return array(
				'lines'             => $lines,
				'authoritative_vat' => null,
			);
		}

		$authoritative = $this->recorded_vat( $order );
		$target_base   = $total - array_sum( $authoritative );
		return array(
			'lines'             => $this->net_lines( $items, $target_base ),
			'authoritative_vat' => $authoritative,
		);
	}

	/**
	 * The itemised part of a refund, as positive-magnitude lines.
	 *
	 * FluentCart records which lines a refund took money off and how much off each, so a credit note can
	 * name them. What the refund gave back beyond the lines - delivery, or a plain amount - is left to
	 * the credit note planner, exactly as it is for a WooCommerce refund.
	 *
	 * @param object $order a FluentCart order
	 * @return array{lines:Line[],authoritative_vat:array<int,int>|null}
	 */
	public function for_refund( $order, FluentRefund $refund, ?Document $original ): array {
		$none = array(
			'lines'             => array(),
			'authoritative_vat' => null,
		);
		$per_item = $refund->per_item();
		if ( ! $per_item ) {
			return $none;
		}
		// The same refusal as an invoice gets: a credit note for an order whose 0% cannot be explained
		// would say no more than the invoice that was never issued for it.
		$this->assert_documentable( $order );
		$items = array();
		foreach ( $this->items( $order ) as $item ) {
			$items[ (string) $item['ref'] ] = $item;
		}

		$lines = array();
		foreach ( $per_item as $ref => $amount ) {
			$item = $items[ (string) $ref ] ?? null;
			if ( null === $item || $amount <= 0 ) {
				continue;
			}
			// The rate the document was issued at, not today's setting: the product may have been
			// re-configured since, and a credit note corrects the invoice as it was written.
			$rate = ( $original ? $original->rate_for_item( (int) $ref ) : null )
				?? ( $original ? $original->sole_rate_bp() : null )
				?? $this->rate_of( $order, $item );
			$qty  = $refund->units_of( (int) $ref ) ?: $item['quantity'];
			// Positive: a credit note is told what the refund gave back, and subtracts it itself.
			$lines[] = Line::gross( $item['kind'], $item['name'], $qty, $amount, $rate, $item['unit'], $item['sku'], (string) $ref );
		}
		return $lines ? array(
			'lines'             => $lines,
			'authoritative_vat' => null,
		) : $none;
	}

	/** Whether this order's VAT was worked out by FluentCart, or is inside its prices. */
	public static function mode( $order ): string {
		$recorded = (int) round( (float) ( $order->tax_total ?? 0 ) ) + (int) round( (float) ( $order->shipping_tax ?? 0 ) );
		return 0 !== $recorded || self::tax_rows( $order ) ? self::MODE_TAX : self::MODE_INCLUSIVE;
	}

	/**
	 * Refuse an order whose VAT this plugin cannot state truthfully.
	 *
	 * FluentCart can take an order under the EU reverse charge, where the buyer owes the VAT and the
	 * invoice must say under which article there is none on it. That basis is read off the order by
	 * FluentRegime; when it comes out domestic - the EU regime is switched off here, or the number
	 * FluentCart has is not a confirmed number of another member state - there is nothing to print
	 * under the 0%, and an invoice that cannot say why it carries no VAT is worse than no invoice.
	 *
	 * @param object $order
	 */
	private function assert_documentable( $order ): void {
		if ( ! FluentRegime::reverse_charged( $order ) ) {
			return;
		}
		// Reverse charged and taxed at once. FluentCart decides the reverse charge from its tax rate's
		// own record, whatever was charged, so an order can carry both - and no Bulgarian document can
		// say both at once. Said here in those words: the lines are at 0% by then, and a complaint
		// further down about a rate that could not be read would send the merchant to look at a
		// product's VAT rate instead of at the order.
		$taxed = (int) round( (float) ( $order->tax_total ?? 0 ) ) + (int) round( (float) ( $order->shipping_tax ?? 0 ) );
		if ( 0 !== $taxed ) {
			throw new CalculationException( __( 'This order is recorded as reverse charged and still carries VAT, which no document can state at once. Put the order right in FluentCart, or issue its invoice by hand.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( FluentRegime::statable( $order ) ) {
			return;
		}
		throw new CalculationException(
			EuVatRegime::enabled()
				? __( 'This order was taken under the EU reverse charge, but the buyer\'s VAT number is not a number of another EU member state confirmed in VIES, so an invoice cannot say under which article it carries no VAT. Correct the number on the order, or issue this invoice by hand.', 'bulcommerce' ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				: __( 'This order was taken under the EU reverse charge, and an invoice for it has to name the legal basis for carrying no VAT. Switch "Companies from other EU countries" on in the document settings of BulCommerce, or issue this invoice by hand.', 'bulcommerce' ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		);
	}

	/**
	 * The VAT rate of a line, which is none at all on an order taken under the reverse charge.
	 *
	 * FluentCart keeps the rate rows of such an order with their percent on them and the tax at zero,
	 * because it still has to show the buyer what was taken off. A document cannot: a line at 20%
	 * with no VAT in it is arithmetic that does not reconcile, and the line really is at 0%, under
	 * the article the regime names.
	 *
	 * @param object $order
	 */
	private function rate_bp( $order, ?int $rate_bp ): ?int {
		return FluentRegime::reverse_charged( $order ) ? 0 : $rate_bp;
	}

	/**
	 * The order's lines as plain arrays, each with what it was charged for.
	 *
	 * @param object $order
	 * @return array<int,array{kind:string,name:string,quantity:float|int,gross:int,tax:int,rate_bp:?int,unit:string,sku:string,ref:string,post_id:int}>
	 */
	private function items( $order ): array {
		$out = array();
		foreach ( $this->order_items( $order ) as $item ) {
			$gross = (int) $item->chargedTotal( $order );
			if ( 0 === $gross ) {
				continue; // a trial line on its first order, or a bundle child that was not charged
			}
			$rates = $this->line_rates( $item );
			if ( count( $rates ) > 1 ) {
				throw new CalculationException( sprintf( /* translators: %s: line name */ __( '"%s" has more than one tax rate on it; compound taxes cannot be put on a Bulgarian document.', 'bulcommerce' ), $this->name( $item ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$rate  = $rates ? reset( $rates ) : null;
			$out[] = array(
				'kind'     => 'fee' === (string) $item->payment_type ? Line::KIND_FEE : Line::KIND_PRODUCT,
				'name'     => $this->name( $item ),
				'quantity' => 'fee' === (string) $item->payment_type ? 1 : max( 1, (int) $item->quantity ),
				'gross'    => $gross,
				'tax'      => (int) round( (float) $item->tax_amount ),
				'rate_bp'  => $this->rate_bp( $order, null === $rate ? null : Rate::from_percent( (string) $rate['percent'] ) ),
				'unit'     => 'fee' === (string) $item->payment_type ? '' : 'бр.',
				'sku'      => $this->sku( $item ),
				'ref'      => (string) $item->id,
				'post_id'  => (int) $item->post_id,
			);
		}
		return $out;
	}

	/**
	 * The delivery line, built from what is left of the order total once its lines are paid for.
	 *
	 * The remainder is what the buyer was charged for delivery, tax and all, however FluentCart chose to
	 * keep it; working it out this way needs no guess about whether the tax was added on top or was
	 * already inside the price. It must agree with the delivery FluentCart recorded, or the order does
	 * not add up and nothing is issued: an order-level discount must never end up inside the delivery,
	 * which is a figure the audit file reports on its own.
	 *
	 * @param object $order
	 * @return array{kind:string,name:string,quantity:int,gross:int,tax:int,rate_bp:?int,unit:string,sku:string,ref:string,post_id:int}|null
	 */
	private function shipping( $order, int $remainder ): ?array {
		$total = (int) round( (float) ( $order->shipping_total ?? 0 ) );
		$tax   = (int) round( (float) ( $order->shipping_tax ?? 0 ) );
		if ( 0 === $remainder && 0 === $total ) {
			return null;
		}
		if ( $remainder !== $total && $remainder !== $total + $tax ) {
			throw new CalculationException(
				sprintf(
					/* translators: 1: amount left over, 2: the delivery recorded on the order */
					__( 'The order total leaves %1$s after its lines, but its delivery is %2$s. The document was not issued; check the order\'s discounts, fees and delivery.', 'bulcommerce' ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
					Money::to_decimal( $remainder ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
					Money::to_decimal( $total ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				)
			);
		}
		$percent = $this->shipping_rate_percent( $order );
		return array(
			'kind'     => Line::KIND_SHIPPING,
			'name'     => $this->shipping_name( $order ),
			'quantity' => 1,
			'gross'    => $remainder,
			'tax'      => $tax,
			'rate_bp'  => $this->rate_bp( $order, null === $percent ? null : Rate::from_percent( $percent ) ),
			'unit'     => '',
			'sku'      => '',
			'ref'      => '',
			'post_id'  => 0,
		);
	}

	/**
	 * Net-shaped lines whose nets add up to $target_base.
	 *
	 * @param array<int,array<string,mixed>> $items
	 * @return Line[]
	 */
	private function net_lines( array $items, int $target_base ): array {
		$raw = array();
		foreach ( $items as $i => $item ) {
			// Already whole cents, so micro units are exact: nothing is parsed out of a decimal here.
			$raw[ $i ] = ( (int) $item['gross'] - (int) $item['tax'] ) * 10000;
		}
		try {
			$nets = Allocation::to_sum( $raw, $target_base );
		} catch ( CalculationException $e ) {
			throw new CalculationException( sprintf( /* translators: %s: what did not add up */ __( 'The order total does not match its lines and taxes (%s) - it may have been edited by hand. The document was not issued.', 'bulcommerce' ), $e->getMessage() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$lines = array();
		foreach ( $items as $i => $item ) {
			$tax = (int) $item['tax'];
			$bp  = (int) ( $item['rate_bp'] ?? 0 );
			if ( 0 === $bp && 0 !== $tax ) {
				throw new CalculationException( sprintf( /* translators: %s: line name */ __( '"%s" carries tax but its tax rate could not be read from the order.', 'bulcommerce' ), $item['name'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$lines[] = Line::net( $item['kind'], $item['name'], $item['quantity'], $nets[ $i ], $tax, $bp, $item['unit'], $item['sku'], $item['ref'] );
		}
		return $lines;
	}

	/**
	 * The VAT FluentCart recorded on the order, by rate.
	 *
	 * @param object $order
	 * @return array<int,int> rate_bp => minor units
	 */
	private function recorded_vat( $order ): array {
		$out = array();
		foreach ( self::tax_rows( $order ) as $row ) {
			$meta    = is_array( $row->meta ) ? $row->meta : array();
			$percent = (string) ( $meta['rate_percent'] ?? '0' );
			$bp      = Rate::from_percent( $percent );
			$out[ $bp ] = ( $out[ $bp ] ?? 0 ) + (int) round( (float) $row->order_tax ) + (int) round( (float) $row->shipping_tax );
		}
		return array_filter( $out, static fn( int $vat ): bool => 0 !== $vat );
	}

	/**
	 * The rate of this line in the order's own terms, for a credit note that has no invoice to follow.
	 *
	 * @param object               $order
	 * @param array<string,mixed>  $item
	 */
	private function rate_of( $order, array $item ): int {
		return null !== $item['rate_bp'] ? (int) $item['rate_bp'] : $this->configured_rate( $order, $item );
	}

	/**
	 * The VAT rate of a line whose price already includes it: the product's own, or the setting.
	 *
	 * @param object              $order
	 * @param array<string,mixed> $item
	 */
	private function configured_rate( $order, array $item ): int {
		if ( ! Settings::vat_registered() || FluentRegime::reverse_charged( $order ) ) {
			return 0;
		}
		if ( null !== $item['rate_bp'] ) {
			return (int) $item['rate_bp'];
		}
		return match ( $item['kind'] ) {
			Line::KIND_SHIPPING => Settings::RATE_OF_GOODS === Settings::get( 'shipping_vat_rate' ) ? $this->goods_rate( $order ) : Settings::rate_bp( 'shipping_vat_rate' ),
			Line::KIND_FEE      => Settings::rate_bp( 'fee_vat_rate' ),
			default             => $this->product_rate( (int) $item['post_id'] ),
		};
	}

	/** Delivery is part of the supply of the goods, so it takes the rate of the larger share of them. */
	private function goods_rate( $order ): int {
		$shares = array();
		foreach ( $this->items( $order ) as $item ) {
			if ( Line::KIND_PRODUCT !== $item['kind'] ) {
				continue;
			}
			$bp            = $this->product_rate( (int) $item['post_id'] );
			$shares[ $bp ] = ( $shares[ $bp ] ?? 0 ) + (int) $item['gross'];
		}
		if ( ! $shares ) {
			return Settings::rate_bp( 'default_vat_rate' );
		}
		arsort( $shares );
		return (int) array_key_first( $shares );
	}

	private function product_rate( int $post_id ): int {
		if ( $post_id > 0 ) {
			$value = get_post_meta( $post_id, self::PRODUCT_RATE_META, true );
			if ( '' !== $value && is_numeric( $value ) ) {
				return Rate::from_percent( $value );
			}
		}
		return Settings::rate_bp( 'default_vat_rate' );
	}

	/**
	 * The rates on one line, as FluentCart's tax engine wrote them.
	 *
	 * @param object $item
	 * @return array<int,array{percent:string,tax:int}>
	 */
	private function line_rates( $item ): array {
		$meta  = is_array( $item->line_meta ) ? $item->line_meta : array();
		$rates = (array) ( $meta['tax_config']['rates'] ?? array() );
		$out   = array();
		foreach ( $rates as $rate ) {
			$rate    = (array) $rate;
			$percent = (string) ( $rate['rate_percent'] ?? $rate['rate'] ?? '' );
			if ( '' === $percent ) {
				continue;
			}
			$out[] = array(
				'percent' => $percent,
				'tax'     => (int) round( (float) ( $rate['tax_amount'] ?? 0 ) ),
			);
		}
		return $out;
	}

	/** @param object $item */
	private function name( $item ): string {
		foreach ( array( $item->title, $item->post_title ) as $name ) {
			$name = trim( wp_strip_all_tags( (string) $name ) );
			if ( '' !== $name ) {
				return $name;
			}
		}
		return 'fee' === (string) $item->payment_type ? 'Такса' : 'Артикул';
	}

	/** @param object $item */
	private function sku( $item ): string {
		$info = is_array( $item->other_info ) ? $item->other_info : array();
		return trim( (string) ( $info['sku'] ?? '' ) );
	}

	/** The name of the delivery as the buyer chose it, which is what the document prints. */
	private function shipping_name( $order ): string {
		$config = is_array( $order->config ) ? $order->config : array();
		foreach ( array( $config['shipping_quote']['label'] ?? '', $config['shipping_quote']['name'] ?? '', $config['shipping_method_title'] ?? '' ) as $name ) {
			$name = trim( wp_strip_all_tags( (string) $name ) );
			if ( '' !== $name ) {
				return $name;
			}
		}
		return 'Доставка';
	}

	/** The percentage FluentCart taxed the delivery at, or null when it taxed none of it. */
	private function shipping_rate_percent( $order ): ?string {
		foreach ( self::tax_rows( $order ) as $row ) {
			if ( (int) round( (float) $row->shipping_tax ) <= 0 ) {
				continue;
			}
			$meta = is_array( $row->meta ) ? $row->meta : array();
			if ( isset( $meta['rate_percent'] ) ) {
				return (string) $meta['rate_percent'];
			}
		}
		return null;
	}

	/**
	 * The order's tax rows, as objects.
	 *
	 * @param object $order
	 * @return array<int,object>
	 */
	private static function tax_rows( $order ): array {
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- FluentCart's own property name.
		$rows = $order->orderTaxRates ?? null;
		if ( null === $rows ) {
			return array();
		}
		return is_array( $rows ) ? $rows : array_values( iterator_to_array( $rows ) );
	}

	/**
	 * @param object $order
	 * @return array<int,object>
	 */
	private function order_items( $order ): array {
		$items = $order->order_items ?? null;
		if ( null === $items ) {
			return array();
		}
		return is_array( $items ) ? $items : array_values( iterator_to_array( $items ) );
	}
}
