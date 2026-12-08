<?php
/**
 * Price Calculator — the jewellery pricing engine.
 *
 * Formula (3.0):
 *
 *   Karat Rate        = Pure Metal Rate × Purity %
 *   Metal Price       = Weight × Karat Rate
 *   Wastage           = Metal Price × Wastage %                      (optional)
 *   Stones            = Σ ( Carats × Rate per carat )
 *   Material          = Metal + Wastage + Stones                     → cart line price
 *   Making Charge     = Material × Making %   OR   fixed per piece
 *   MC Discount       = Making × % OR fixed                          (optional, MCD add-on meta)
 *   Price Before Tax  = Material + Net Making                        → cart line + "Making Charge" fee
 *   GST               = Price Before Tax × GST %
 *   Overall Discount  = Price Before Tax × % OR fixed                (optional, MCD add-on meta)
 *   Display Total     = Price Before Tax + GST − Overall Discount
 *
 * 3.0 fix: wastage is now part of the product-page total, matching what the cart charges.
 *
 * The array keys are unchanged from 2.x so add-ons that read the breakdown keep working.
 *
 * @package WDJP_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class WDJP_Price_Calculator {

	/** @var array<string,array> per-request memo */
	private static $memo = [];

	public static function flush(): void {
		self::$memo = [];
	}

	/**
	 * Calculate the breakdown for a product or variation ID.
	 * Returns [] when jewellery pricing is not enabled.
	 */
	public static function calculate( int $product_id, ?float $weight_override = null ): array {
		$memo_key = $product_id . '|' . ( $weight_override === null ? '' : (string) $weight_override );
		if ( isset( self::$memo[ $memo_key ] ) ) {
			return self::$memo[ $memo_key ];
		}

		$cfg = self::read_config( $product_id );
		if ( ! $cfg['enabled'] ) {
			return self::$memo[ $memo_key ] = [];
		}
		if ( $weight_override !== null ) {
			$cfg['weight'] = $weight_override;
		}

		$b = self::compute( $cfg );
		$b = (array) apply_filters( 'wdjp_price_breakdown', $b, $product_id, $cfg );
		return self::$memo[ $memo_key ] = $b;
	}

	/**
	 * Read the pricing configuration stored on a product / variation.
	 */
	public static function read_config( int $id ): array {
		$enabled = (string) get_post_meta( $id, '_wdjp_enabled', true ) === '1';
		$metal   = (string) get_post_meta( $id, '_wdjp_metal_id', true );
		return [
			'enabled'         => $enabled,
			'metal_id'        => $metal,
			'karat'           => (string) get_post_meta( $id, '_wdjp_karat', true ),
			'weight'          => (float) get_post_meta( $id, '_wdjp_metal_weight', true ),
			'wastage_enabled' => (string) get_post_meta( $id, '_wdjp_wastage_enabled', true ) === '1',
			'wastage_percent' => (float) get_post_meta( $id, '_wdjp_wastage_percent', true ),
			'stones'          => (array) ( get_post_meta( $id, '_wdjp_stones', true ) ?: [] ),
			'making_type'     => (string) get_post_meta( $id, '_wdjp_making_charge_type', true ) ?: 'percentage',
			'making_value'    => (float) get_post_meta( $id, '_wdjp_making_charge_value', true ),
			'gst_percent'     => $enabled ? self::get_gst( $id, $metal ) : 0.0,
			// Optional "Making Charge Discount" add-on fields.
			'mcd_type'        => (string) get_post_meta( $id, '_making_charge_discount_type', true ),
			'mcd_value'       => (float) get_post_meta( $id, '_making_charge_discount_value', true ),
			'disc_type'       => (string) get_post_meta( $id, '_discount_type', true ),
			'disc_value'      => (float) get_post_meta( $id, '_discount_value', true ),
		];
	}

	/**
	 * Pure calculation from a config array.
	 */
	public static function compute( array $cfg ): array {
		$metal_id     = (string) ( $cfg['metal_id'] ?? '' );
		$karat        = (string) ( $cfg['karat'] ?? '' );
		$weight       = max( 0, (float) ( $cfg['weight'] ?? 0 ) );
		$wastage_on   = ! empty( $cfg['wastage_enabled'] );
		$wastage_pct  = max( 0, (float) ( $cfg['wastage_percent'] ?? 0 ) );
		$making_type  = ( $cfg['making_type'] ?? 'percentage' ) === 'per_piece' ? 'per_piece' : 'percentage';
		$making_value = max( 0, (float) ( $cfg['making_value'] ?? 0 ) );
		$gst_pct      = max( 0, (float) ( $cfg['gst_percent'] ?? 0 ) );
		$mcd_type     = (string) ( $cfg['mcd_type'] ?? '' );
		$mcd_value    = (float) ( $cfg['mcd_value'] ?? 0 );
		$disc_type    = (string) ( $cfg['disc_type'] ?? '' );
		$disc_value   = (float) ( $cfg['disc_value'] ?? 0 );

		$metal       = WDJP_Metal_Manager::get_metal_by_id( $metal_id );
		$karat_rate  = WDJP_Metal_Manager::get_karat_rate( $metal_id, $karat );
		$metal_price = $weight * $karat_rate;

		$wastage_amount = ( $wastage_on && $wastage_pct > 0 ) ? $metal_price * ( $wastage_pct / 100 ) : 0.0;

		$stone_total     = 0.0;
		$stone_breakdown = [];
		$stone_carats    = 0.0;
		foreach ( (array) ( $cfg['stones'] ?? [] ) as $item ) {
			if ( empty( $item['stone_id'] ) || empty( $item['weight'] ) ) { continue; }
			$stone = WDJP_Stone_Manager::get_stone_by_id( (string) $item['stone_id'] );
			if ( ! $stone ) { continue; }
			$wt            = (float) $item['weight'];
			$price         = $wt * (float) $stone['rate'];
			$stone_total  += $price;
			$stone_carats += $wt;
			$stone_breakdown[] = [
				'name'   => $stone['name'],
				'weight' => $wt,
				'rate'   => (float) $stone['rate'],
				'price'  => $price,
			];
		}

		$material = $metal_price + $wastage_amount + $stone_total;

		$making = ( $making_type === 'per_piece' ) ? $making_value : $material * ( $making_value / 100 );

		$mc_discount = 0.0;
		if ( $mcd_type !== '' && $mcd_value > 0 && $making > 0 ) {
			$mc_discount = ( $mcd_type === 'percentage' ) ? $making * ( min( 100, $mcd_value ) / 100 ) : min( $mcd_value, $making );
		}
		$net_making = $making - $mc_discount;

		$before_tax = $material + $net_making;
		$gst_amount = $before_tax * ( $gst_pct / 100 );

		$overall_discount = 0.0;
		if ( $disc_type !== '' && $disc_value > 0 ) {
			$overall_discount = ( $disc_type === 'percentage' ) ? $before_tax * ( min( 100, $disc_value ) / 100 ) : min( $disc_value, $before_tax );
		}

		$display_total = $before_tax + $gst_amount - $overall_discount;

		$b = [
			'enabled'            => true,
			'is_valid'           => $metal !== null && $karat_rate > 0 && $weight > 0,
			'metal_id'           => $metal_id,
			'metal_name'         => $metal ? (string) $metal['name'] : '',
			'metal_pure_rate'    => $metal ? (float) $metal['rate'] : 0.0,
			'metal_updated'      => $metal ? (int) ( $metal['updated'] ?? 0 ) : 0,
			'karat'              => $karat,
			'karat_rate'         => round( $karat_rate, 2 ),
			'metal_weight'       => $weight,
			'metal_price'        => round( $metal_price, 2 ),
			'wastage_enabled'    => $wastage_on,
			'wastage_percent'    => $wastage_pct,
			'wastage_amount'     => round( $wastage_amount, 2 ),
			'stone_breakdown'    => $stone_breakdown,
			'stone_total'        => round( $stone_total, 2 ),
			'stone_carats'       => $stone_carats,
			'making_base'        => round( $material, 2 ),
			'making_type'        => $making_type,
			'making_value'       => $making_value,
			'making_charges'     => round( $making, 2 ),
			'mc_discount_type'   => $mcd_type,
			'mc_discount_value'  => $mcd_value,
			'mc_discount_amount' => round( $mc_discount, 2 ),
			'net_making_charge'  => round( $net_making, 2 ),
			'gst_percent'        => $gst_pct,
			'gst_amount'         => round( $gst_amount, 2 ),
			'discount_type'      => $disc_type,
			'discount_value'     => $disc_value,
			'overall_discount'   => round( $overall_discount, 2 ),
			// Material = metal + wastage + stones (cart line price).
			'material_total'     => round( $material, 2 ),
			'subtotal'           => round( $material, 2 ),
			'product_price'      => round( $material, 2 ),
			'total'              => round( $material, 2 ),
			// Material + net making.
			'cart_subtotal'      => round( $before_tax, 2 ),
			'price_before_tax'   => round( $before_tax, 2 ),
			// Customer-facing total.
			'display_total'      => round( $display_total, 2 ),
		];
		$b['display_price'] = self::display_price( $b );
		return $b;
	}

	/**
	 * The price WooCommerce shows on shop / product pages (per settings).
	 */
	public static function display_price( array $b ): float {
		switch ( wdjp_setting( 'display_price_mode', 'display_total' ) ) {
			case 'material':
				return (float) $b['material_total'];
			case 'before_tax':
				return (float) $b['price_before_tax'];
			default:
				return (float) $b['display_total'];
		}
	}

	/**
	 * GST precedence: product/variation → legacy slab meta → metal default → global default.
	 */
	public static function get_gst( int $product_id, string $metal_id ): float {
		$per_product = get_post_meta( $product_id, '_wdjp_gst_percent', true );
		if ( $per_product !== '' && $per_product !== false && (float) $per_product > 0 ) {
			return (float) $per_product;
		}
		$legacy = get_post_meta( $product_id, '_wdjp_gst_slab', true );
		if ( $legacy !== '' && $legacy !== false && (float) $legacy > 0 ) {
			return (float) $legacy;
		}
		$metal = WDJP_Metal_Manager::get_metal_by_id( $metal_id );
		if ( $metal && isset( $metal['gst'] ) && (float) $metal['gst'] > 0 ) {
			return (float) $metal['gst'];
		}
		$default = (float) wdjp_setting( 'gst_default', 3 );
		return $default > 0 ? $default : 3.0;
	}
}
