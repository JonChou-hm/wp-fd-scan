<?php
/**
 * WooCommerce products → neutral catalog lines.
 *
 * @package LynxCatalog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Published, purchasable simple products and variations (one line per variation).
 */
final class Lynx_Catalog_Items {

	/**
	 * All lines.
	 *
	 * @param string $code_key     Lynx_Catalog_Codes::UNSPSC or ::ECLASS.
	 * @param string $default_unit Unit when the product has none.
	 */
	public static function lines( string $code_key, string $default_unit ): array {
		// Limit: loads every product at once; page through wc_get_products() when catalogs reach tens of thousands.
		$products = wc_get_products(
			array(
				'status' => 'publish',
				'type'   => array( 'simple', 'variable' ),
				'limit'  => -1,
				'order'  => 'ASC',
			)
		);
		$lines    = array();
		foreach ( $products as $product ) {
			if ( 'hidden' === $product->get_catalog_visibility() ) {
				continue; // Not shown in the shop (Dokan's withdrawal payment, private offers).
			}
			$items = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : array( $product );
			foreach ( $items as $item ) {
				// Not is_purchasable(): plugins filter it per visitor (Dokan blocks a vendor's own products).
				if ( 'publish' === $item->get_status() && '' !== $item->get_price() ) {
					$lines[] = self::line( $item, $code_key, $default_unit );
				}
			}
		}
		return $lines;
	}

	/**
	 * One line.
	 *
	 * @param WC_Product $product      Simple product or variation.
	 * @param string     $code_key     Classification meta key.
	 * @param string     $default_unit Unit when the product has none.
	 */
	private static function line( WC_Product $product, string $code_key, string $default_unit ): array {
		$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : null;
		$text   = $product->get_short_description() ?: $product->get_description();
		if ( '' === $text && $parent ) {
			$text = $parent->get_short_description() ?: $parent->get_description();
		}
		$image = $product->get_image_id() ?: ( $parent ? $parent->get_image_id() : 0 );
		$unit  = Lynx_Catalog_Codes::of( $product, Lynx_Catalog_Codes::UNIT );
		return array(
			'sku'            => '' !== $product->get_sku() ? $product->get_sku() : 'WC-' . $product->get_id(),
			'name'           => wp_strip_all_tags( $product->get_name() ),
			'description'    => mb_substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) ), 0, 2000 ),
			'price'          => round( (float) wc_get_price_excluding_tax( $product ), 4 ),
			'tax'            => self::tax_rate( $product ),
			'unit'           => '' !== $unit ? $unit : $default_unit,
			'classification' => Lynx_Catalog_Codes::of( $product, $code_key ),
			'url'            => (string) get_permalink( $product->get_id() ),
			'image'          => $image ? (string) wp_get_attachment_url( $image ) : '',
			'manufacturer'   => self::brand( $parent ?: $product ),
			'mpn'            => '',
		);
	}

	/**
	 * Shop base VAT rate of the product (0.2 for 20 %), or null when taxes are off.
	 *
	 * @param WC_Product $product Product.
	 */
	private static function tax_rate( WC_Product $product ): ?float {
		if ( ! wc_tax_enabled() || ! $product->is_taxable() ) {
			return null;
		}
		$rates = WC_Tax::get_base_tax_rates( $product->get_tax_class() );
		$rate  = reset( $rates );
		return $rate ? round( (float) $rate['rate'] / 100, 4 ) : null;
	}

	/**
	 * First brand (WooCommerce Brands, built in since 9.6), used as manufacturer name.
	 *
	 * @param WC_Product $product Product (parent for variations).
	 */
	private static function brand( WC_Product $product ): string {
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			return '';
		}
		$terms = get_the_terms( $product->get_id(), 'product_brand' );
		return is_array( $terms ) && $terms ? $terms[0]->name : '';
	}
}
