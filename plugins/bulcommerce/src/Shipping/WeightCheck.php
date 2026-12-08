<?php
/**
 * Products with no weight, while a courier is asked for its real price.
 *
 * A courier prices by weight. A product that carries none is sent to the courier at the weight set in
 * that courier's settings ("Default item weight"), which is a guess - and the shop never learns it is
 * guessing, because a price does come back and the checkout looks right. It is wrong in both
 * directions and both cost money: too light and the courier bills the shop the real price on the
 * waybill, too heavy and the buyer is quoted more than the delivery costs and some of them leave.
 *
 * So once a day, while live pricing is on anywhere, the shop is told how many products are being
 * priced on that guess.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Support\Alerts;

final class WeightCheck {

	private const SEEN = 'bulcom_weight_check';

	/**
	 * Counting stops here; past it the shop is told "500+", which says as much as an exact figure would.
	 *
	 * Public because it is half of what without_weight() promises - one more product adds one, until
	 * here - and a test that cannot read the cap cannot hold the standing still that follows it.
	 */
	public const CAP = 500;

	public static function register(): void {
		if ( is_admin() ) {
			add_action( 'admin_init', array( self::class, 'run' ) );
		}
	}

	/** Once a day at most, and only on a shop that asks a courier for its prices. */
	public static function run(): void {
		if ( get_transient( self::SEEN ) || ! function_exists( 'WC' ) || ! class_exists( \WC_Shipping_Zones::class ) ) {
			return;
		}
		set_transient( self::SEEN, 1, DAY_IN_SECONDS );
		if ( ! self::live_pricing_on() ) {
			return;
		}
		$count = self::without_weight();
		if ( $count < 1 ) {
			return;
		}
		Alerts::raise_once(
			'weights-missing',
			sprintf(
				/* translators: %s: how many products carry no weight, as a number or as "500+" */
				_n(
					'%s product has no weight, so the courier prices it by the weight set in its own settings ("Default item weight") rather than the real one. The price the buyer is quoted is a guess: too low and the courier bills you the difference on the waybill, too high and the delivery looks dearer than it is. Fill in the weights, or set that default close to what you really send.',
					'%s products have no weight, so the courier prices them by the weight set in its own settings ("Default item weight") rather than the real one. The price the buyer is quoted is a guess: too low and the courier bills you the difference on the waybill, too high and the delivery looks dearer than it is. Fill in the weights, or set that default close to what you really send.',
					$count,
					'bulcommerce'
				),
				$count > self::CAP ? self::CAP . '+' : (string) $count
			),
			DAY_IN_SECONDS
		);
	}

	/** Whether any delivery method in any zone is asking its courier for the real price. */
	public static function live_pricing_on(): bool {
		foreach ( array_merge( \WC_Shipping_Zones::get_zones(), array( array( 'id' => 0 ) ) ) as $zone ) {
			$methods = ( new \WC_Shipping_Zone( (int) ( $zone['id'] ?? 0 ) ) )->get_shipping_methods( true );
			foreach ( $methods as $method ) {
				if ( $method instanceof Methods\CourierMethod && 'yes' === $method->get_option( 'live_quote' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * How many things a buyer can actually order carry no weight.
	 *
	 * What is counted is what the courier would have to price: a simple product, and a variation of a
	 * variable one. The variable product itself is not counted - it is never shipped, its variations
	 * are, and they carry their own weights. A virtual product is not shipped at all.
	 */
	public static function without_weight(): int {
		global $wpdb;
		// Counting stops at one past the cap: the message only has to say how many there are to fill in, and
		// a shop with a very large catalogue should not pay for an exact figure on an admin page load. Without
		// it this walked every product and variation in the shop, three times over its meta table.
		//
		// NOT EXISTS, not NOT IN (SELECT ...): correlated, so it is answered per row and stops with the LIMIT,
		// where the list form was built in full first and could spill to a temporary table on disk. An
		// anti-join is not usable here - a product has a term_relationships row per category and tag, so a
		// LEFT JOIN on it would count the same product many times over.
		//
		// DISTINCT because nothing stops a product from having two rows for the same meta key; a bad
		// import leaves them, and then the joins below count that product twice.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- counted once a day, and there is no API that answers this in one query.
		$sql = 'SELECT COUNT(*) FROM ( SELECT DISTINCT p.ID ' . self::shippable_from() . ' WHERE ' . self::shippable_where() . ' AND ' . self::no_weight_where() . ' LIMIT %d ) counted';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table names are WordPress's own; the only value is bound here.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, self::CAP + 1 ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * The FROM and WHERE for "things a buyer can order that a courier has to price", without the weight
	 * test: a simple product and a variation of a variable one, neither virtual, and never the variable
	 * product itself - it is not shipped, its variations are.
	 *
	 * It is here, in one place, because the paid edition's bulk product screen lists exactly what this
	 * counts. Two copies of the rule would drift, and a screen that disagrees with the alert that sent
	 * the merchant to it is worse than no screen: they would fill in every weight it shows and be told
	 * again that weights are missing.
	 *
	 * The joins only; the test is shippable_where(). The joins it declares are w (this row's weight),
	 * v (virtual) and pw (the parent's weight).
	 */
	public static function shippable_from(): string {
		global $wpdb;
		return "FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} w ON w.post_id = p.ID AND w.meta_key = '_weight'
			LEFT JOIN {$wpdb->postmeta} v ON v.post_id = p.ID AND v.meta_key = '_virtual'
			LEFT JOIN {$wpdb->postmeta} pw ON pw.post_id = p.post_parent AND pw.meta_key = '_weight'";
	}

	/**
	 * The test itself, without the weight part. It is returned apart from the joins so a caller can add
	 * joins of its own - a query cannot join after its WHERE has started.
	 */
	public static function shippable_where(): string {
		global $wpdb;
		return "p.post_type IN ('product','product_variation')
			AND p.post_status IN ('publish','private')
			AND ( v.meta_value IS NULL OR v.meta_value <> 'yes' )
			AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_type' AND t.slug = 'variable'
			)";
	}

	/**
	 * Carries no weight the courier could use. A variation with none of its own inherits the parent
	 * product's, so it counts only when the parent has none either.
	 */
	public static function no_weight_where(): string {
		return "( w.meta_value IS NULL OR TRIM(w.meta_value) = '' )
			AND ( p.post_type <> 'product_variation' OR pw.meta_value IS NULL OR TRIM(pw.meta_value) = '' )";
	}

	/** Asks again on the next admin page load - after the weights have been filled in, say. */
	public static function forget(): void {
		delete_transient( self::SEEN );
	}
}
