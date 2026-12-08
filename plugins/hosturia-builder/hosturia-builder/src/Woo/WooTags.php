<?php
/**
 * WooCommerce dynamic tags.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Woo;

use Hosturia\Builder\Contracts\DynamicTagInterface as Tag;
use Hosturia\Builder\Dynamic\DynamicTag;
use Hosturia\Builder\Dynamic\DynamicTagRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Product fields for any widget: price, sale price, SKU, stock, rating,
 * add-to-cart link, short description, gallery image. They read the
 * current product (the product page, or the product in a Loop grid).
 */
final class WooTags {

	/**
	 * Register hooks (only with WooCommerce active).
	 */
	public function register(): void {
		if ( class_exists( 'WooCommerce' ) ) {
			add_action( 'hosturia_builder/dynamic_tags/register', array( $this, 'add_tags' ) );
		}
	}

	/**
	 * Add the tags.
	 *
	 * @param DynamicTagRegistry $tags Registry.
	 */
	public function add_tags( DynamicTagRegistry $tags ): void {
		$group = 'woocommerce';
		$list  = array(
			new DynamicTag( 'product_price', $group, __( 'Product price', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => self::text( self::product()?->get_price_html() ?? '' ) ),
			new DynamicTag( 'product_regular_price', $group, __( 'Regular price', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => self::price( (string) ( self::product()?->get_regular_price() ?? '' ) ) ),
			new DynamicTag( 'product_sale_price', $group, __( 'Sale price', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => self::price( (string) ( self::product()?->get_sale_price() ?? '' ) ) ),
			new DynamicTag( 'product_sku', $group, __( 'SKU', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => (string) ( self::product()?->get_sku() ?? '' ) ),
			new DynamicTag( 'product_stock', $group, __( 'Stock status', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => self::stock() ),
			new DynamicTag( 'product_rating', $group, __( 'Average rating', 'hosturia-builder' ), Tag::TYPE_NUMBER, static fn(): string => (string) ( self::product()?->get_average_rating() ?? '' ) ),
			new DynamicTag( 'product_reviews', $group, __( 'Number of reviews', 'hosturia-builder' ), Tag::TYPE_NUMBER, static fn(): string => (string) ( self::product()?->get_review_count() ?? '' ) ),
			new DynamicTag( 'product_cart_url', $group, __( 'Add to cart link', 'hosturia-builder' ), Tag::TYPE_URL, static fn(): string => (string) ( self::product()?->add_to_cart_url() ?? '' ) ),
			new DynamicTag( 'product_short_description', $group, __( 'Short description', 'hosturia-builder' ), Tag::TYPE_HTML, static fn(): string => wp_kses_post( (string) ( self::product()?->get_short_description() ?? '' ) ) ),
			new DynamicTag(
				'product_gallery_image',
				$group,
				__( 'Gallery image', 'hosturia-builder' ),
				Tag::TYPE_IMAGE,
				static fn( array $o ): array => self::gallery_image( max( 1, (int) $o['number'] ) ),
				array(
					array(
						'id'      => 'number',
						'label'   => __( 'Image number (1 = first)', 'hosturia-builder' ),
						'type'    => 'text',
						'default' => '1',
					),
				)
			),
		);

		foreach ( $list as $tag ) {
			$tags->add( $tag );
		}
	}

	/**
	 * The product in context, or null (also when it is password-protected).
	 */
	private static function product(): ?\WC_Product {
		$product = $GLOBALS['product'] ?? null;
		if ( ! $product instanceof \WC_Product ) {
			$post    = get_post();
			$product = $post instanceof \WP_Post && 'product' === $post->post_type ? wc_get_product( $post ) : null;
		}

		// A password-protected product keeps its details private until unlocked.
		return $product instanceof \WC_Product && ! post_password_required( $product->get_id() ) ? $product : null;
	}

	/**
	 * Plain text of price HTML ("$9.00 $12.00" for a sale).
	 *
	 * @param string $html Price HTML.
	 */
	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * A price formatted with the shop currency, or ''.
	 *
	 * @param string $amount Raw amount.
	 */
	private static function price( string $amount ): string {
		return '' === $amount ? '' : self::text( wc_price( (float) $amount ) );
	}

	/**
	 * Translated stock status of the product.
	 */
	private static function stock(): string {
		$product = self::product();
		if ( null === $product ) {
			return '';
		}
		$statuses = wc_get_product_stock_status_options();

		return (string) ( $statuses[ $product->get_stock_status() ] ?? '' );
	}

	/**
	 * One image of the product gallery (1 = first), or the main image.
	 *
	 * @param int $number Image number.
	 * @return array<string, mixed>
	 */
	private static function gallery_image( int $number ): array {
		$product = self::product();
		if ( null === $product ) {
			return array();
		}

		$ids = array_merge( array( (int) $product->get_image_id() ), array_map( 'intval', $product->get_gallery_image_ids() ) );
		$id  = $ids[ $number - 1 ] ?? 0;
		$src = $id > 0 ? wp_get_attachment_image_src( $id, 'woocommerce_single' ) : false;

		return is_array( $src ) ? array(
			'id'     => $id,
			'url'    => (string) $src[0],
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
		) : array();
	}
}
