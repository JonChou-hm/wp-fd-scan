<?php
/**
 * What a courier needs to know about a FluentCart cart: how heavy it is and what it is worth.
 *
 * FluentCart hands a carrier the cart lines it is pricing. A line carries the variation's own
 * information, weight included, in the shape AddressHelper::quoteItems() leaves it: object_id, post_id,
 * quantity, fulfillment_type, other_info, unit_price, subtotal. Only what is really shipped counts; a
 * download has no weight and a courier is not asked to carry it.
 *
 * Every measurement here is in the shop's own units, not in the courier's. FluentCart keeps a weight
 * and a size as a number plus a unit, and a line that carries no unit of its own is in the unit the
 * store is set to - which is how FluentCart itself reads it, and where this was reading kilograms and
 * centimetres: a shop keeping its weights in grams was asking the courier to price a 500 kg parcel.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

final class Cart {

	/**
	 * The weight of everything a courier has to carry, in kilograms.
	 *
	 * A line with no weight of its own is counted at the courier's own "default item weight", which is
	 * the same guess the WooCommerce side makes, and the same reason the shop is told to fill its
	 * weights in: a guessed weight is a guessed price.
	 *
	 * @param array<int,array<string,mixed>> $items
	 */
	public static function weight_kg( array $items, float $default_item_weight ): float {
		$total = 0.0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! self::shipped( $item ) ) {
				continue;
			}
			$info   = is_array( $item['other_info'] ?? null ) ? $item['other_info'] : array();
			$qty    = max( 1, (int) ( $item['quantity'] ?? 1 ) );
			$weight = (float) ( $info['weight'] ?? 0 );
			$weight = self::to_kilograms( $weight, self::unit_of( $info, 'weight_unit', self::store_weight_unit() ) );
			$total += ( $weight > 0 ? $weight : $default_item_weight ) * $qty;
		}
		// The boxes too: FluentCart counts the packaging's own weight in its zone prices, and the courier
		// weighs what is handed over, not what is inside it.
		$total += self::packaging_kg( $items );
		return round( $total, 3 );
	}

	/**
	 * The weight of the boxes this cart goes in, in kilograms.
	 *
	 * A line names the packaging it is sold in, and FluentCart counts each box once however many lines
	 * share it. Several boxes of one kind are packed by its own packer, which is not re-done here: one
	 * box of each kind is nearer the truth than none at all, which is what this counted before.
	 *
	 * @param array<int,array<string,mixed>> $items
	 */
	private static function packaging_kg( array $items ): float {
		$total = 0.0;
		foreach ( self::packages( $items ) as $box ) {
			$total += self::to_kilograms( (float) ( $box['weight'] ?? 0 ), self::unit_of( $box, 'weight_unit', 'kg' ) );
		}
		return $total;
	}

	/**
	 * The packaging of the shipped lines, one of each kind.
	 *
	 * @param array<int,array<string,mixed>> $items
	 * @return array<string,array<string,mixed>>
	 */
	private static function packages( array $items ): array {
		// is_callable, not method_exists: an older FluentCart without the packaging helper must leave
		// the cart measured by its lines rather than die looking for its boxes.
		if ( ! is_callable( array( '\FluentCart\App\Helpers\Helper', 'getPackageBySlug' ) ) ) {
			return array();
		}
		$boxes = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! self::shipped( $item ) ) {
				continue;
			}
			$info = is_array( $item['other_info'] ?? null ) ? $item['other_info'] : array();
			$slug = (string) ( $info['package_slug'] ?? '' );
			if ( isset( $boxes[ $slug ] ) ) {
				continue;
			}
			$box = \FluentCart\App\Helpers\Helper::getPackageBySlug( $slug );
			if ( is_array( $box ) ) {
				$boxes[ $slug ] = $box;
			}
		}
		return $boxes;
	}

	/**
	 * What the goods are worth, in minor units, which is what a cash on delivery and a declared value
	 * are. FluentCart keeps money in cents already.
	 *
	 * @param array<int,array<string,mixed>> $items
	 */
	public static function goods_minor( array $items ): int {
		$total = 0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( isset( $item['subtotal'] ) && is_numeric( $item['subtotal'] ) ) {
				$total += (int) round( (float) $item['subtotal'] );
				continue;
			}
			$total += (int) round( (float) ( $item['unit_price'] ?? 0 ) ) * max( 1, (int) ( $item['quantity'] ?? 1 ) );
		}
		return max( 0, $total );
	}

	/**
	 * The outer size of the parcel in centimetres, which is what every courier measures in.
	 *
	 * The box the shop actually packs in, when the whole cart goes in one kind of it: that is the parcel
	 * the courier will be handed, and it is what FluentCart hands over on the shipment too. Otherwise
	 * the goods themselves, when every line is measured.
	 *
	 * @param array<int,array<string,mixed>> $items
	 */
	public static function box_cm( array $items ): ?array {
		$boxes = self::packages( $items );
		if ( 1 === count( $boxes ) ) {
			$box  = reset( $boxes );
			$unit = self::unit_of( $box, 'dimension_unit', 'cm' );
			$size = array(
				'l' => self::to_centimetres( (float) ( $box['length'] ?? 0 ), $unit ),
				'w' => self::to_centimetres( (float) ( $box['width'] ?? 0 ), $unit ),
				'h' => self::to_centimetres( (float) ( $box['height'] ?? 0 ), $unit ),
			);
			if ( $size['l'] > 0 && $size['w'] > 0 && $size['h'] > 0 ) {
				return $size;
			}
		}
		$l = 0.0;
		$w = 0.0;
		$h = 0.0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! self::shipped( $item ) ) {
				continue;
			}
			$info = is_array( $item['other_info'] ?? null ) ? $item['other_info'] : array();
			foreach ( array( 'length', 'width', 'height' ) as $side ) {
				if ( ! isset( $info[ $side ] ) || (float) $info[ $side ] <= 0 ) {
					return null;
				}
			}
			$unit = self::unit_of( $info, 'dimension_unit', self::store_dimension_unit() );
			// The parcel is as long and as wide as its widest item and as tall as all of them stacked,
			// which is how the WooCommerce side measures a box from its products.
			$l  = max( $l, self::to_centimetres( (float) $info['length'], $unit ) );
			$w  = max( $w, self::to_centimetres( (float) $info['width'], $unit ) );
			$h += self::to_centimetres( (float) $info['height'], $unit ) * max( 1, (int) ( $item['quantity'] ?? 1 ) );
		}
		return $l > 0 && $w > 0 && $h > 0 ? array( 'l' => round( $l, 2 ), 'w' => round( $w, 2 ), 'h' => round( $h, 2 ) ) : null;
	}

	/**
	 * The unit written on something, or the one it is in when nothing is written.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function unit_of( array $data, string $key, string $default ): string {
		$unit = strtolower( trim( (string) ( $data[ $key ] ?? '' ) ) );
		return '' !== $unit ? $unit : $default;
	}

	/** The unit the shop keeps its weights in. */
	public static function store_weight_unit(): string {
		return self::shop_unit( 'weight_unit', 'kg' );
	}

	/** The unit the shop keeps its sizes in. */
	public static function store_dimension_unit(): string {
		return self::shop_unit( 'dimension_unit', 'cm' );
	}

	private static function shop_unit( string $key, string $fallback ): string {
		if ( is_callable( array( '\FluentCart\App\Helpers\Helper', 'shopConfig' ) ) ) {
			$unit = strtolower( trim( (string) \FluentCart\App\Helpers\Helper::shopConfig( $key ) ) );
			if ( '' !== $unit ) {
				return $unit;
			}
		}
		return $fallback;
	}

	/**
	 * A size in the unit the shop stores it in, as centimetres.
	 *
	 * FluentCart has no converter of its own for sizes, so the four units it allows are written out.
	 */
	public static function to_centimetres( float $size, string $unit ): float {
		$unit = strtolower( trim( $unit ) );
		if ( $size <= 0 || '' === $unit || 'cm' === $unit ) {
			return max( 0.0, $size );
		}
		$per_cm = array( 'mm' => 0.1, 'm' => 100.0, 'in' => 2.54, 'inch' => 2.54, 'inches' => 2.54 );
		return round( $size * ( $per_cm[ $unit ] ?? 1.0 ), 2 );
	}

	/** @param array<string,mixed> $item */
	private static function shipped( array $item ): bool {
		$type = (string) ( $item['fulfillment_type'] ?? 'physical' );
		return '' === $type || 'physical' === $type;
	}

	/**
	 * A weight in the unit the shop stores it in, as kilograms. FluentCart converts between units
	 * itself, so its own converter is asked whenever it is there and the unit is not already kilograms.
	 */
	public static function to_kilograms( float $weight, string $unit ): float {
		$unit = strtolower( trim( $unit ) );
		if ( $weight <= 0 || '' === $unit || 'kg' === $unit ) {
			return max( 0.0, $weight );
		}
		// FluentCart's own converter when FluentCart is the shop; the table below is for a unit it does
		// not know and for the tests, which run without it. The method is part of the stub this plugin is
		// analysed against, so it is a contract and not a guess.
		if ( class_exists( '\FluentCart\App\Helpers\Helper' ) ) {
			return (float) \FluentCart\App\Helpers\Helper::convertWeight( $weight, $unit, 'kg' );
		}
		$per_kg = array( 'g' => 0.001, 'lbs' => 0.45359237, 'lb' => 0.45359237, 'oz' => 0.028349523 );
		return $weight * ( $per_kg[ $unit ] ?? 1.0 );
	}
}
