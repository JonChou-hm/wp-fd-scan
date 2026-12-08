<?php
/**
 * WooCommerce products as the widget's data: what a Try on button carries.
 *
 * @package MirrorTry
 */

defined( 'ABSPATH' ) || exit;

final class Mirrortry_Woo {

	public static function product_page() {
		global $product;
		self::print_for( $product, 'md' );
	}

	public static function grid_item() {
		global $product;
		self::print_for( $product, 'sm' );
	}

	private static function print_for( $product, $size ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$data = self::data( $product, $size );
		if ( $data ) {
			echo Mirrortry_Trigger::html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every attribute is escaped in Mirrortry_Trigger
		}
	}

	/**
	 * The button's data, or null for a product that gets no button: only simple and variable products that can be
	 * bought (the Store API cannot add the other kinds as one item), and only with something in stock.
	 */
	public static function data( WC_Product $product, $size ) {
		$image  = wp_get_attachment_image_url( $product->get_image_id(), 'full' );
		$images = array();
		foreach ( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) as $id ) {
			$url = $id ? wp_get_attachment_image_url( $id, 'full' ) : false;
			if ( $url && ! in_array( $url, $images, true ) ) {
				$images[] = $url;
			}
		}
		$base = array(
			'product'  => (string) $product->get_id(),
			'image'    => $image ? $image : '',
			'images'   => $image ? array_slice( $images, 0, 6 ) : array(),
			'name'     => $product->get_name(),
			'size'     => $size,
			'variants' => null,
			'selected' => null,
		);
		if ( $product->is_type( 'simple' ) ) {
			if ( ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				return null;
			}
			$base['variants'] = Mirrortry_Variants::simple( $product->get_id(), true );
			return $base;
		}
		if ( ! $product->is_type( 'variable' ) ) {
			return null;
		}
		$attributes = self::attributes( $product );
		$variations = array();
		$any_stock  = false;
		foreach ( $product->get_children() as $child_id ) {
			$v = wc_get_product( $child_id );
			if ( ! $v instanceof WC_Product_Variation || ! $v->exists() || 'publish' !== $v->get_status() ) {
				continue;
			}
			$available    = $v->is_purchasable() && $v->is_in_stock();
			$any_stock    = $any_stock || $available;
			// 'edit': the variation's own image; WooCommerce otherwise answers with the parent's.
			$own          = $v->get_image_id( 'edit' );
			$img          = $own && (int) $own !== (int) $product->get_image_id() ? wp_get_attachment_image_url( $own, 'full' ) : null;
			$variations[] = array(
				'id'         => $v->get_id(),
				'attributes' => $v->get_attributes(),
				'image'      => $img ? $img : null,
				'available'  => $available,
			);
		}
		if ( ! $any_stock ) {
			return null;
		}
		$entries = Mirrortry_Variants::build( $variations, $attributes );
		if ( null === $entries ) {
			// Too many to list: the product page's own form decides; grids get no button.
			return 'md' === $size ? $base : null;
		}
		$base['variants'] = $entries;
		$base['selected'] = Mirrortry_Variants::selected( $entries, $product->get_default_attributes(), $attributes );
		return $base;
	}

	/** The variation attributes, in the product's order: name => label and slug => value label. */
	private static function attributes( WC_Product $product ) {
		$out = array();
		foreach ( $product->get_attributes() as $name => $attr ) {
			if ( ! $attr instanceof WC_Product_Attribute || ! $attr->get_variation() ) {
				continue;
			}
			$options = array();
			if ( $attr->is_taxonomy() ) {
				foreach ( wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'all' ) ) as $term ) {
					$options[ $term->slug ] = $term->name;
				}
			} else {
				foreach ( $attr->get_options() as $value ) {
					$options[ $value ] = $value;
				}
			}
			$out[ $name ] = array(
				'label'   => wc_attribute_label( $attr->get_name(), $product ),
				'options' => $options,
			);
		}
		return $out;
	}
}
