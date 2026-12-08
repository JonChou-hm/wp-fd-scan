<?php
/**
 * Reads a WooCommerce order (or refund) into document lines.
 *
 * Two pricing configurations are handled explicitly:
 *  - "wc":        WooCommerce's tax engine computed tax. Line totals are net and
 *                 may carry fractions of a cent; the order's tax items are the
 *                 authoritative VAT and the order total is what was charged, so
 *                 line nets are rounded to add up to (total − VAT) exactly.
 *  - "inclusive": no WooCommerce tax; amounts are VAT-inclusive and the rate
 *                 comes from product / plugin settings.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Settings;
use BulCommerce\Vat\Allocation;
use BulCommerce\Vat\CalculationException;
use BulCommerce\Vat\Line;
use BulCommerce\Vat\Money;
use BulCommerce\Vat\Rate;

final class OrderLines {

	public const MODE_WC        = 'wc';
	public const MODE_INCLUSIVE = 'inclusive';

	public const PRODUCT_RATE_META = '_bulcom_vat_rate';
	public const FEE_RATE_META     = '_bulcom_vat_rate_bp';
	public const ORDER_MODE_META   = '_bulcom_tax_mode';

	/** Record the pricing configuration in force when the order was placed. */
	public static function remember_mode( \WC_Order $order ): void {
		if ( ! $order->get_meta( self::ORDER_MODE_META ) ) {
			$order->update_meta_data( self::ORDER_MODE_META, wc_tax_enabled() ? self::MODE_WC : self::MODE_INCLUSIVE );
		}
	}

	/**
	 * Whether the order says, itself, how its prices were put together. Every order saved since the mode
	 * has been recorded carries it; one without it was placed before that and can only be guessed at.
	 */
	public static function mode_recorded( \WC_Order $order ): bool {
		$mode = (string) $order->get_meta( self::ORDER_MODE_META );
		return self::MODE_WC === $mode || self::MODE_INCLUSIVE === $mode;
	}

	/**
	 * The order item types a document is made of.
	 *
	 * WooCommerce's own three, and the types another plugin registers for a part of the order paid with
	 * something else - a gift card above all, which PW WooCommerce Gift Cards records as its own
	 * 'pw_gift_card' line with a negative amount. Read only the three, the lines added up to more than
	 * the order was charged and the document was refused outright: a shop whose buyers pay part of an
	 * order with a voucher could not issue a single document.
	 *
	 * A plugin that adds a kind of line registers it in WooCommerce's own type-to-group map, or its own
	 * get_items() would not find it either, so that map is the list: every such plugin is read without
	 * knowing its name. Tax and coupon lines are left out - WooCommerce keeps them beside the order,
	 * not inside its total. The known names are added in case a plugin writes the rows without
	 * registering, and the filter is there for the rest.
	 *
	 * @return string[]
	 */
	public static function item_types(): array {
		$core     = array( 'line_item', 'shipping', 'fee' );
		$defaults = array(
			'line_item' => 'line_items',
			'tax'       => 'tax_lines',
			'shipping'  => 'shipping_lines',
			'fee'       => 'fee_lines',
			'coupon'    => 'coupon_lines',
		);
		$groups     = function_exists( 'apply_filters' ) ? (array) apply_filters( 'woocommerce_order_type_to_group', $defaults ) : $defaults;
		$registered = array_diff( array_map( 'strval', array_keys( $groups ) ), array( 'tax', 'coupon' ) );
		/**
		 * Order item types beyond WooCommerce's own that belong on the document.
		 *
		 * @param string[] $types
		 */
		$types = (array) apply_filters( 'bulcommerce_document_item_types', array_merge( $core, $registered, array( 'pw_gift_card', 'gift_card', 'gift_cards' ) ) );
		return array_values( array_unique( array_merge( $core, array_filter( array_map( 'strval', $types ) ) ) ) );
	}

	/**
	 * Whether a line's own class answers the three questions a document line is made of.
	 *
	 * WooCommerce's own three always do. A type another plugin added may not: WooCommerce's base
	 * item class has none of get_total(), get_total_tax() or get_taxes(), so a class that extends
	 * it directly has none either, and asking would be a fatal error on the shop - which is no way
	 * to find out that a plugin is unusual.
	 */
	private static function has_totals( \WC_Order_Item $item ): bool {
		return in_array( $item->get_type(), array( 'line_item', 'shipping', 'fee' ), true )
			|| ( is_callable( array( $item, 'get_total' ) ) && is_callable( array( $item, 'get_total_tax' ) ) && is_callable( array( $item, 'get_taxes' ) ) );
	}

	/**
	 * What a line is worth on the document, VAT included, in minor units. Null when the line cannot
	 * be read at all, which is the one case the merchant has to be told about rather than guessed at.
	 *
	 * Every reading of money off an order line goes through here. That is the point of it: a line
	 * whose class cannot be asked what it costs has to be read some other way, and having one place
	 * that knows it means nothing else has to.
	 */
	public static function gross_minor( \WC_Order_Item $item ): ?int {
		if ( self::has_totals( $item ) ) {
			return Money::to_minor( (float) $item->get_total() ) + Money::to_minor( (float) $item->get_total_tax() );
		}
		return self::foreign_minor( $item );
	}

	/**
	 * A line written by a plugin whose class cannot say what it costs.
	 *
	 * There is one such line in the wild often enough to be worth knowing by name: PW WooCommerce
	 * Gift Cards writes its 'pw_gift_card' row with a class that extends WooCommerce's base item
	 * directly, so none of the three questions can be put to it. What it does carry is an `amount`,
	 * and the plugin's own author says to read it exactly this way - get_data()['amount']. It is
	 * stored as a positive number and taken off the order total, so on the document it is a
	 * deduction and is read as a negative one.
	 *
	 * Anything else is left alone and the merchant is told which plugin wrote it, rather than the
	 * document quietly coming out wrong. A shop with such a plugin teaches it through the filter
	 * without waiting for a release.
	 */
	private static function foreign_minor( \WC_Order_Item $item ): ?int {
		// Its own getter first, where there is one, and get_data() after it: a line that has been
		// changed in this request but not saved yet keeps the new amount in its changes, which
		// get_data() does not show, while the getter answers with it.
		$amount = null;
		if ( self::asks_nothing( $item, 'get_amount' ) ) {
			$own    = $item->get_amount();
			$amount = is_numeric( $own ) ? abs( (float) $own ) : null;
		}
		if ( null === $amount ) {
			$data   = (array) $item->get_data();
			$amount = isset( $data['amount'] ) && is_numeric( $data['amount'] ) ? abs( (float) $data['amount'] ) : null;
		}
		$minor = null !== $amount && 'pw_gift_card' === $item->get_type() ? -Money::to_minor( $amount ) : null;
		/**
		 * What a line of a kind this plugin cannot read is worth on the document, in minor units,
		 * VAT included. Negative for a line that takes an amount off the order, such as a voucher.
		 * Null leaves the line unread, and the merchant is told the document does not know it.
		 *
		 * @param int|null       $minor
		 * @param \WC_Order_Item $item
		 */
		$filtered = apply_filters( 'bulcommerce_document_line_amount_minor', $minor, $item );
		return is_numeric( $filtered ) ? (int) $filtered : null;
	}

	/**
	 * Whether a method of this line's own can be called with no argument at all.
	 *
	 * is_callable() says a method can be reached, not that it needs nothing: a class whose getter
	 * takes a required argument passes it and the call is a fatal error on the shop, which is the
	 * one thing none of this is allowed to do. A class that answers through __call() has no method
	 * to look at, and is left alone for the same reason.
	 */
	private static function asks_nothing( \WC_Order_Item $item, string $method ): bool {
		if ( ! is_callable( array( $item, $method ) ) ) {
			return false;
		}
		try {
			return 0 === ( new \ReflectionMethod( $item, $method ) )->getNumberOfRequiredParameters();
		} catch ( \ReflectionException $e ) {
			return false;
		}
	}

	/** Whether a line can be read at all, however its class is written. */
	private static function readable( \WC_Order_Item $item ): bool {
		return null !== self::gross_minor( $item );
	}

	/**
	 * A line of a kind WooCommerce did not write earns its row on the document only by carrying an
	 * amount: a plugin that keeps a note of its own beside the order has nothing to say on a document,
	 * and a row for 0.00 in the middle of the goods is a question the reader cannot answer.
	 */
	private static function countable( \WC_Order_Item $item ): bool {
		$minor = self::gross_minor( $item );
		if ( null === $minor ) {
			return false;
		}
		return in_array( $item->get_type(), array( 'line_item', 'shipping', 'fee' ), true ) || 0 !== $minor;
	}

	/**
	 * A line in the shape the WooCommerce-tax mode needs it: its rate, its net in micro units (so
	 * the rounding can make the nets add up exactly) and the VAT on it.
	 *
	 * A line whose class keeps all three answers them itself. A line no part of WooCommerce wrote
	 * carries no tax of its own, but it takes its amount off goods that do, and takes their VAT off
	 * with it: read as a whole amount at no rate it would cut the taxable base and leave the VAT of
	 * the order standing, and the document would declare VAT the shop never collected. So it is
	 * split at the rate of the order itself. An order taxed at more than one rate cannot say how
	 * such a deduction divides between them, and is refused rather than guessed at.
	 *
	 * @param array<int,string> $rate_map
	 * @return array{0:int,1:int,2:int} rate in basis points, net in micro units, VAT in minor units
	 */
	private function split( \WC_Order_Item $item, array $rate_map, string $name ): array {
		if ( self::has_totals( $item ) ) {
			$taxes    = (array) $item->get_taxes();
			$rate_ids = array_keys( array_filter( (array) ( $taxes['total'] ?? array() ), static fn( $v ) => '' !== $v && null !== $v ) );
			if ( count( $rate_ids ) > 1 ) {
				throw new CalculationException( sprintf( '"%s" has more than one tax rate applied (compound taxes are not supported on Bulgarian documents).', $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$bp = $rate_ids ? $this->bp_for_rate_id( (int) $rate_ids[0], $rate_map ) : 0;
			return array( $bp, Money::to_micro( (float) $item->get_total() ), Money::to_minor( (float) $item->get_total_tax() ) );
		}
		if ( count( $rate_map ) > 1 ) {
			throw new CalculationException( sprintf( '"%s" takes an amount off an order taxed at more than one rate; which part of it belongs to each rate cannot be told from the order, so the document was not issued.', $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$ids   = array_keys( $rate_map );
		$bp    = $ids ? $this->bp_for_rate_id( (int) $ids[0], $rate_map ) : 0;
		$gross = (int) self::gross_minor( $item );
		$vat   = Rate::extract( abs( $gross ), $bp );
		$tax   = $gross < 0 ? -$vat : $vat;
		// A minor unit is ten thousand micro units, which is what the allocation counts in.
		return array( $bp, 10000 * ( $gross - $tax ), $tax );
	}

	/**
	 * The kinds of line this order has that the document does not read.
	 *
	 * Asked only when the totals disagree, where it is the one fact that explains the refusal: some
	 * plugin wrote a line of its own and only the shop knows which plugin that is. Coupons are left out
	 * - WooCommerce keeps them beside the order, not inside its total.
	 *
	 * @return string[]
	 */
	public static function unread_types( \WC_Order $order ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return array();
		}
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT order_item_type FROM {$wpdb->prefix}woocommerce_order_items WHERE order_id = %d", $order->get_id() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the order's own items; the id is prepared.
		$core  = array( 'line_item', 'shipping', 'fee' );
		$known = self::item_types();
		$out   = array();
		foreach ( array_diff( array_map( 'strval', (array) $rows ), $core, array( 'tax', 'coupon' ) ) as $type ) {
			// Being named in the list of kinds is not the same as having been read: a plugin can register
			// its kind and still write it with a class that cannot say what the line costs, and one that
			// registers nothing is skipped by WooCommerce itself. Either way the rows are in the order and
			// not in the document, which is exactly what the merchant has to be told.
			$items = in_array( $type, $known, true ) ? $order->get_items( $type ) : array();
			$read  = array_filter( $items, static fn( $item ): bool => $item instanceof \WC_Order_Item && self::readable( $item ) );
			if ( ! $read ) {
				$out[] = $type;
			}
		}
		return $out;
	}

	/**
	 * The lines of the order that could be a payment rather than something sold: a kind of line no
	 * part of WooCommerce writes, carrying a negative amount. Which of them really is a payment is
	 * a question of the tax treatment, so only the paid edition answers it; this says where to look,
	 * and with how much, so that nothing outside this class has to read money off an order line.
	 *
	 * @return array<int,int> order item id => its amount in minor units, always negative
	 */
	public static function settlement_amounts( \WC_Order $order ): array {
		// Asked for one kind at a time, because the kind is then the one the row is stored under: a
		// plugin is free to name a class of WooCommerce's own for its rows, and that class reports
		// itself as a fee whatever the row says.
		$out = array();
		foreach ( array_diff( self::item_types(), array( 'line_item', 'shipping', 'fee' ) ) as $type ) {
			foreach ( $order->get_items( $type ) as $id => $item ) {
				$minor = $item instanceof \WC_Order_Item ? self::gross_minor( $item ) : null;
				if ( null !== $minor && $minor < 0 ) {
					$out[ (int) $id ] = $minor;
				}
			}
		}
		return $out;
	}

	public static function mode( \WC_Order $order ): string {
		$mode = (string) $order->get_meta( self::ORDER_MODE_META );
		if ( self::MODE_WC === $mode || self::MODE_INCLUSIVE === $mode ) {
			return $mode;
		}
		return ( $order->get_items( 'tax' ) || wc_tax_enabled() ) ? self::MODE_WC : self::MODE_INCLUSIVE;
	}

	/**
	 * @return array{lines:Line[],authoritative_vat:array<int,int>|null}
	 */
	public function for_order( \WC_Order $order ): array {
		$mode     = self::mode( $order );
		$rate_map = $this->tax_rate_percents( $order );
		// A line that settled part of the order instead of being sold on it (a voucher for multiple uses,
		// whose VAT falls due on the whole order when it is redeemed) is a payment, not a row of the
		// document: it is printed under the amount, with what is left to pay. The free edition settles
		// nothing, so this takes nothing out of a free document.
		$settled  = Settlements::item_ids( $order );
		$items    = array_values(
			array_filter(
				$order->get_items( self::item_types() ),
				static fn( \WC_Order_Item $item ): bool => self::countable( $item ) && ! in_array( $item->get_id(), $settled, true )
			)
		);
		if ( \BulCommerce\Settings::yes( 'hide_free_shipping_lines' ) ) {
			// Only delivery lines without any amount: leaving them out cannot change a total.
			$items = array_values(
				array_filter(
					$items,
					static fn( \WC_Order_Item $item ): bool => ! ( $item instanceof \WC_Order_Item_Shipping && 0 === Money::to_minor( (float) $item->get_total() ) && 0 === Money::to_minor( (float) $item->get_total_tax() ) )
				)
			);
		}

		if ( self::MODE_INCLUSIVE === $mode ) {
			return array(
				'lines'             => array_map( fn( \WC_Order_Item $item ) => $this->gross_line( $item, $order, 1 ), $items ),
				'authoritative_vat' => null,
			);
		}

		$authoritative = $this->tax_totals( $order, $rate_map );
		// The tax items of the order still carry the whole VAT of the goods: a line that takes an amount
		// off the order takes its VAT off with it, or the document would declare VAT nobody paid.
		foreach ( $items as $item ) {
			if ( self::has_totals( $item ) ) {
				continue;
			}
			[ $bp, , $tax ] = $this->split( $item, $rate_map, $this->describe( $item )[1] );
			if ( 0 !== $tax && isset( $authoritative[ $bp ] ) ) {
				$authoritative[ $bp ] += $tax;
			}
		}
		$target_base = Settlements::charged_minor( $order ) - array_sum( $authoritative );
		return array(
			'lines'             => $this->net_lines( $items, $rate_map, 1, $target_base ),
			'authoritative_vat' => $authoritative,
		);
	}

	/**
	 * Positive-magnitude lines for the itemised part of a refund, with the VAT
	 * WooCommerce recorded on the refund when its tax engine is in use.
	 *
	 * @return array{lines:Line[],authoritative_vat:array<int,int>|null}
	 */
	public function for_refund( \WC_Order_Refund $refund, \WC_Order $order, ?Document $original ): array {
		$mode  = self::mode( $order );
		$items = array_values(
			array_filter(
				$refund->get_items( self::item_types() ),
				static fn( \WC_Order_Item $item ): bool => 0 !== ( self::gross_minor( $item ) ?? 0 )
			)
		);
		if ( ! $items ) {
			return array(
				'lines'             => array(),
				'authoritative_vat' => null,
			);
		}

		if ( self::MODE_INCLUSIVE === $mode ) {
			$lines = array();
			foreach ( $items as $item ) {
				$line             = $this->gross_line( $item, $order, -1 );
				$original_item_id = (int) $item->get_meta( '_refunded_item_id' );
				// Use the rate printed on the corrected document, not today's product setting. When the exact
				// line cannot be matched (an amount-only refund, or a line added after the invoice), fall back to
				// the invoice's own rate when it billed a single rate, and only then to today's — never crediting
				// VAT at a rate the product was re-configured to after the invoice.
				$rate    = ( $original && $original_item_id ? $original->rate_for_item( $original_item_id ) : null )
					?? ( $original ? $original->sole_rate_bp() : null )
					?? $line->rate_bp;
				$lines[] = Line::gross( $line->kind, $line->name, $line->quantity, $line->gross_minor, $rate, $line->unit, $line->sku, $original_item_id ? (string) $original_item_id : $line->ref );
			}
			return array(
				'lines'             => $lines,
				'authoritative_vat' => null,
			);
		}

		$rate_map = $this->tax_rate_percents( $order );
		$raw_net  = array_sum( array_map( fn( \WC_Order_Item $item ): int => -$this->split( $item, $rate_map, $this->describe( $item )[1] )[1], $items ) );
		$lines    = $this->net_lines( $items, $rate_map, -1, Money::micro_to_minor( $raw_net ) );

		$vat = array();
		foreach ( $refund->get_items( 'tax' ) as $tax_item ) {
			/** @var \WC_Order_Item_Tax $tax_item */
			$bp         = $this->bp_for_rate_id( $tax_item->get_rate_id(), $rate_map );
			$vat[ $bp ] = ( $vat[ $bp ] ?? 0 ) - Money::to_minor( (float) $tax_item->get_tax_total() ) - Money::to_minor( (float) $tax_item->get_shipping_tax_total() );
		}
		return array(
			'lines'             => $lines,
			'authoritative_vat' => $vat ?: null,
		);
	}

	/**
	 * Net-shaped lines whose nets are rounded to add up to $target_base.
	 *
	 * @param \WC_Order_Item[]  $items
	 * @param array<int,string> $rate_map
	 * @return Line[]
	 */
	private function net_lines( array $items, array $rate_map, int $sign, int $target_base ): array {
		$raw   = array();
		$split = array();
		$about = array();
		foreach ( $items as $i => $item ) {
			$about[ $i ] = $this->describe( $item );
			$split[ $i ] = $this->split( $item, $rate_map, $about[ $i ][1] );
			$raw[ $i ]   = $sign * $split[ $i ][1];
		}
		try {
			$nets = Allocation::to_sum( $raw, $target_base );
		} catch ( CalculationException $e ) {
			throw new CalculationException( 'The order total does not match its lines and taxes (' . $e->getMessage() . ') - it may have been edited by hand. The document was not issued.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		$lines = array();
		foreach ( $items as $i => $item ) {
			[ $kind, $name, $qty, $unit, $sku ] = $about[ $i ];
			[ $bp, , $tax_minor ]               = $split[ $i ];

			$tax = $sign * $tax_minor;
			if ( 0 === $bp && 0 !== $tax ) {
				throw new CalculationException( sprintf( '"%s" carries tax but its tax rate could not be read from the order.', $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$lines[] = Line::net( $kind, $name, $qty, $nets[ $i ], $tax, $bp, $unit, $sku, $this->ref( $item ) );
		}
		return $lines;
	}

	private function gross_line( \WC_Order_Item $item, \WC_Order $order, int $sign ): Line {
		[ $kind, $name, $qty, $unit, $sku ] = $this->describe( $item );
		$gross = $sign * (int) self::gross_minor( $item );
		return Line::gross( $kind, $name, $qty, $gross, $this->configured_rate( $item, $order, $kind ), $unit, $sku, $this->ref( $item ) );
	}

	/** @return array{0:string,1:string,2:float|int,3:string,4:string} kind, name, quantity, unit, sku */
	private function describe( \WC_Order_Item $item ): array {
		$kind = match ( $item->get_type() ) {
			'line_item' => Line::KIND_PRODUCT,
			'shipping'  => Line::KIND_SHIPPING,
			'fee'       => Line::KIND_FEE,
			// A type another plugin wrote, the voucher part of an order above all: an amount that belongs
			// on the document, but not a product of the shop with a quantity and a unit.
			default     => Line::KIND_FEE,
		};
		$qty = Line::KIND_PRODUCT === $kind ? abs( (float) $item->get_quantity() ) : 1;
		if ( 0.0 === (float) $qty ) {
			$qty = 1; // an amount-only refund of a line
		}
		$sku = '';
		if ( $item instanceof \WC_Order_Item_Product && $item->get_product() ) {
			$sku = (string) $item->get_product()->get_sku();
		}
		$name = trim( wp_strip_all_tags( $item->get_name() ) );
		if ( '' === $name ) {
			$name = Line::KIND_SHIPPING === $kind ? 'Доставка' : 'Такса';
		}
		return array( $kind, $name, $qty, Line::KIND_PRODUCT === $kind ? 'бр.' : '', $sku );
	}

	private function ref( \WC_Order_Item $item ): string {
		$refunded = (int) $item->get_meta( '_refunded_item_id' );
		return (string) ( $refunded ?: $item->get_id() );
	}

	/**
	 * @param array<int,string> $rate_map
	 * @return array<int,int> rate_bp => VAT recorded on the order
	 */
	private function tax_totals( \WC_Order $order, array $rate_map ): array {
		$totals = array();
		foreach ( $order->get_items( 'tax' ) as $tax_item ) {
			/** @var \WC_Order_Item_Tax $tax_item */
			$bp            = $this->bp_for_rate_id( $tax_item->get_rate_id(), $rate_map );
			$totals[ $bp ] = ( $totals[ $bp ] ?? 0 ) + Money::to_minor( (float) $tax_item->get_tax_total() ) + Money::to_minor( (float) $tax_item->get_shipping_tax_total() );
		}
		return $totals;
	}

	private function configured_rate( \WC_Order_Item $item, \WC_Order $order, string $kind ): int {
		if ( ! Settings::vat_registered() ) {
			return 0;
		}
		// Reverse charge or intra-Community supply: no Bulgarian VAT on this line.
		if ( \BulCommerce\Vat\EuVatRegime::DOMESTIC !== \BulCommerce\Vat\EuVatRegime::item_regime( $item, \BulCommerce\Vat\EuVatRegime::for_order( $order ), $order ) ) {
			return 0;
		}
		$bp = match ( $kind ) {
			Line::KIND_SHIPPING => Settings::RATE_OF_GOODS === Settings::get( 'shipping_vat_rate' ) ? $this->goods_rate( $order ) : Settings::rate_bp( 'shipping_vat_rate' ),
			Line::KIND_FEE      => self::has_totals( $item ) ? $this->fee_rate( $item ) : $this->deduction_rate( $order, $item ),
			default             => $this->product_rate( $item ),
		};
		/**
		 * Filter the VAT rate (basis points) used for a VAT-inclusive document line.
		 *
		 * @param int            $bp
		 * @param \WC_Order_Item $item
		 * @param \WC_Order      $order
		 */
		return (int) apply_filters( 'bulcommerce_line_vat_rate_bp', $bp, $item, $order );
	}

	/**
	 * What the goods of the order are worth at each of their VAT rates, the largest share first.
	 *
	 * @return array<int,float> rate in basis points => the value of the goods at that rate
	 */
	private function goods_shares( \WC_Order $order ): array {
		$shares = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$bp            = $this->product_rate( $item );
			$shares[ $bp ] = ( $shares[ $bp ] ?? 0 ) + (float) $item->get_total();
		}
		arsort( $shares );
		return $shares;
	}

	/**
	 * The rate of an amount another plugin takes off the order, a voucher above all.
	 *
	 * What it pays for is the goods, so it carries their rate. Read at the rate for fees it would
	 * credit VAT at a rate nothing on the order was sold at: in a shop whose goods are at 9 per cent
	 * and whose fee rate is left at the standard 20, a voucher the size of the order brings the VAT
	 * of the whole document out negative. Goods at more than one rate cannot say how the deduction
	 * divides between them, so the document is refused rather than guessed at.
	 */
	private function deduction_rate( \WC_Order $order, \WC_Order_Item $item ): int {
		$shares = $this->goods_shares( $order );
		if ( count( $shares ) > 1 ) {
			throw new CalculationException( sprintf( '"%s" takes an amount off goods at more than one VAT rate; which part of it belongs to each rate cannot be told from the order, so the document was not issued.', trim( wp_strip_all_tags( $item->get_name() ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $shares ? (int) array_key_first( $shares ) : Settings::rate_bp( 'default_vat_rate' );
	}

	/**
	 * Delivery is part of the supply of the goods and takes their VAT rate. When the goods
	 * are at different rates, the rate of the larger share is used and the merchant is told,
	 * since a split by the value of each rate may be expected.
	 */
	private function goods_rate( \WC_Order $order ): int {
		$shares = $this->goods_shares( $order );
		if ( ! $shares ) {
			return Settings::rate_bp( 'default_vat_rate' );
		}
		if ( count( $shares ) > 1 && function_exists( 'get_option' ) ) {
			\BulCommerce\Support\Alerts::raise_once(
				'shipping_mixed_rates_' . $order->get_id(),
				__( 'The order has goods at different VAT rates; its delivery took the rate of the larger share. If your accountant splits delivery by the value at each rate, correct the document.', 'bulcommerce' ),
				DAY_IN_SECONDS,
				$order
			);
		}
		return (int) array_key_first( $shares );
	}

	private function fee_rate( \WC_Order_Item $item ): int {
		$meta = $item->get_meta( self::FEE_RATE_META );
		return '' !== $meta && is_numeric( $meta ) ? (int) $meta : Settings::rate_bp( 'fee_vat_rate' );
	}

	private function product_rate( \WC_Order_Item $item ): int {
		if ( $item instanceof \WC_Order_Item_Product ) {
			foreach ( array( $item->get_variation_id(), $item->get_product_id() ) as $product_id ) {
				if ( ! $product_id ) {
					continue;
				}
				$value = get_post_meta( $product_id, self::PRODUCT_RATE_META, true );
				if ( '' !== $value && is_numeric( $value ) ) {
					return Rate::from_percent( $value );
				}
			}
		}
		return Settings::rate_bp( 'default_vat_rate' );
	}

	/** @return array<int,string> rate_id => percent, from the order's own tax items */
	private function tax_rate_percents( \WC_Order $order ): array {
		$map = array();
		foreach ( $order->get_items( 'tax' ) as $tax_item ) {
			/** @var \WC_Order_Item_Tax $tax_item */
			$map[ (int) $tax_item->get_rate_id() ] = (string) $tax_item->get_rate_percent();
		}
		return $map;
	}

	/**
	 * The rate stored on the order at the time of sale. Today's rate table is
	 * never used: the rate may have changed since.
	 *
	 * @param array<int,string> $rate_map
	 */
	private function bp_for_rate_id( int $rate_id, array $rate_map ): int {
		$percent = $rate_map[ $rate_id ] ?? '';
		if ( '' === $percent ) {
			throw new CalculationException( sprintf( 'The order does not record the percentage of tax rate #%d, so its VAT rate cannot be printed reliably.', $rate_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return Rate::from_percent( $percent );
	}
}
