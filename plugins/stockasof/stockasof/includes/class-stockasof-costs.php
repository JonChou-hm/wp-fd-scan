<?php
/**
 * Unit costs: where each product's cost comes from.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce has had its own cost of goods since version 10.3 (off until the store turns it on,
 * WooCommerce, Settings, Advanced, Features). StockAsOf reads it first, then a field the store
 * names, then the fields of two cost plugins, then its own field. A variation without a cost
 * takes its parent's.
 */
class StockAsOf_Costs {

	/** StockAsOf's own cost field. */
	const OWN_KEY = '_stockasof_unit_cost';

	/** Fields of cost plugins, by source name. */
	const PLUGIN_KEYS = array(
		'wc-cog'  => '_wc_cog_cost',
		'alg-cog' => '_alg_wc_cog_cost',
	);

	/**
	 * Parents loaded in this request, so a variable product's variations load it once.
	 *
	 * @var array
	 */
	private static $parents = array();

	/**
	 * Whether WooCommerce's own cost of goods is turned on.
	 *
	 * @return bool
	 */
	public static function core_enabled() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return (bool) \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' );
		}
		return false;
	}

	/**
	 * The ordered cost candidates of a product.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return array List of array( source, value ).
	 */
	public static function candidates( $product ) {
		$out = array();
		if ( self::core_enabled() && is_callable( array( $product, 'get_cogs_total_value' ) ) ) {
			$out[] = array( 'woocommerce', $product->get_cogs_total_value() );
		}
		$parent   = self::parent_of( $product );
		$settings = StockAsOf_Settings::get();
		$keys     = array();
		if ( '' !== $settings['cost_meta_key'] ) {
			$keys['custom'] = $settings['cost_meta_key'];
		}
		$keys              = array_merge( $keys, self::PLUGIN_KEYS );
		$keys['stockasof'] = self::OWN_KEY;
		// The variation's own cost, from any field, comes before its parent's.
		foreach ( $keys as $source => $key ) {
			$out[] = array( $source, $product->get_meta( $key, true ) );
		}
		if ( $parent ) {
			foreach ( $keys as $source => $key ) {
				$out[] = array( $source . ':parent', $parent->get_meta( $key, true ) );
			}
		}
		return $out;
	}

	/**
	 * A product's unit cost now, and where it came from.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return array unit_cost (float|null) and source (string).
	 */
	public static function for_product( $product ) {
		$picked = StockAsOf_Cost_Picker::pick( self::candidates( $product ) );
		/**
		 * Filters a product's unit cost, so another plugin can supply one.
		 *
		 * @param array      $picked  unit_cost (float|null) and source (string).
		 * @param WC_Product $product The product.
		 */
		$filtered = apply_filters( 'stockasof_unit_cost', $picked, $product );
		if ( $filtered === $picked ) {
			return $picked;
		}
		if ( ! is_array( $filtered ) || ! array_key_exists( 'unit_cost', $filtered ) ) {
			return $picked;
		}
		$cost = StockAsOf_Cost_Picker::number( $filtered['unit_cost'] );
		if ( null === $cost || $cost <= 0 ) {
			return array(
				'unit_cost' => null,
				'source'    => '',
			);
		}
		$source = isset( $filtered['source'] ) ? substr( preg_replace( '/[^a-z0-9_:\-]/', '', strtolower( (string) $filtered['source'] ) ), 0, 40 ) : '';
		return array(
			'unit_cost' => $cost,
			'source'    => '' === $source ? 'filter' : $source,
		);
	}

	/**
	 * Words for a cost source.
	 *
	 * @param string $source Source from for_product().
	 * @return string
	 */
	public static function label( $source ) {
		$parent = false;
		if ( ':parent' === substr( (string) $source, -7 ) ) {
			$parent = true;
			$source = substr( (string) $source, 0, -7 );
		}
		switch ( $source ) {
			case 'woocommerce':
				$label = __( 'WooCommerce cost of goods', 'stockasof' );
				break;
			case 'custom':
				$label = __( 'Your cost field', 'stockasof' );
				break;
			case 'wc-cog':
				$label = __( 'Cost of Goods plugin', 'stockasof' );
				break;
			case 'alg-cog':
				$label = __( 'Cost of Goods for WooCommerce plugin', 'stockasof' );
				break;
			case 'stockasof':
				$label = __( 'StockAsOf cost field', 'stockasof' );
				break;
			case '':
				return __( 'No cost', 'stockasof' );
			default:
				$label = __( 'Another plugin', 'stockasof' );
		}
		/* translators: %s: where a cost came from, such as "StockAsOf cost field". */
		return $parent ? sprintf( __( '%s (parent product)', 'stockasof' ), $label ) : $label;
	}

	/**
	 * The parent of a variation, loaded once per request.
	 *
	 * @param WC_Product $product Product.
	 * @return WC_Product|null
	 */
	private static function parent_of( $product ) {
		$parent_id = (int) $product->get_parent_id();
		if ( $parent_id <= 0 ) {
			return null;
		}
		if ( ! array_key_exists( $parent_id, self::$parents ) ) {
			if ( count( self::$parents ) > 200 ) {
				self::$parents = array();
			}
			$parent                      = wc_get_product( $parent_id );
			self::$parents[ $parent_id ] = $parent ? $parent : null;
		}
		return self::$parents[ $parent_id ];
	}

	/**
	 * Forgets loaded parents (after a product is saved, and in tests).
	 */
	public static function reset() {
		self::$parents = array();
	}
}
