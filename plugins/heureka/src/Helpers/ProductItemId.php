<?php

namespace Heureka\Helpers;

use Heureka\Repositories\SettingsRepository;
use HeurekaDeps\Wpify\Model\OrderItemLine;
use WC_Product;

/**
 * Resolves the Heureka-facing product ID used in both the XML feed and conversion tracking.
 *
 * Keeps both sides in sync — mirrors the chain used by `ProductDataTrait::get_item_id()`.
 * Resolution priority:
 *
 *   0. (Optional) `_Q_` generic combination ID when the caller provides the order item and
 *      the expand-generic-variations feature is enabled. Takes precedence over everything
 *      below — combinations need unique IDs regardless of merchant's custom ID strategy.
 *   1. Custom field from feed settings (`item_id_custom_field`) on the product or its parent.
 *   2. `_heureka_product_id` variation-only meta.
 *   3. `_heureka_feed.id` per-product override.
 *   4. WooCommerce product / variation ID (fallback).
 */
class ProductItemId {

	public function __construct(
		private SettingsRepository $settings_repository,
		private VariationCombinations $combinations
	) {
	}

	/**
	 * @param WC_Product         $product    WooCommerce product or variation.
	 * @param OrderItemLine|null $order_item When present and the product is a variation of
	 *                                       a generic (any) parent, the helper builds a
	 *                                       `_Q_` combination ID from the item's attribute
	 *                                       meta. Without it, the regular 4-step chain is
	 *                                       used.
	 *
	 * @return string Heureka ITEM_ID as string (never empty — WC product ID is the guaranteed fallback).
	 */
	public function resolve( WC_Product $product, ?OrderItemLine $order_item = null ): string {
		$expand_generic = (bool) $this->settings_repository->get_feed_setting( 'expand_generic_variations' );

		if ( $expand_generic && null !== $order_item && $product->is_type( 'variation' ) ) {
			$combo_id = $this->combinations->id_from_order_item( $order_item );
			if ( '' !== $combo_id ) {
				return $combo_id;
			}
		}

		$item_id      = '';
		$custom_field = (string) $this->settings_repository->get_feed_setting( 'item_id_custom_field' );
		$parent_id    = (int) $product->get_parent_id();

		if ( '' !== $custom_field ) {
			$item_id = (string) get_post_meta( $product->get_id(), $custom_field, true );
			if ( '' === $item_id && $parent_id > 0 ) {
				$item_id = (string) get_post_meta( $parent_id, $custom_field, true );
			}
		}

		if ( '' === $item_id && $parent_id > 0 ) {
			$item_id = (string) $product->get_meta( '_heureka_product_id' );
		}

		if ( '' === $item_id ) {
			$feed_data = $product->get_meta( '_heureka_feed' );
			if ( is_array( $feed_data ) && ! empty( $feed_data['id'] ) ) {
				$item_id = (string) $feed_data['id'];
			}
		}

		if ( '' === $item_id ) {
			$item_id = (string) $product->get_id();
		}

		return $item_id;
	}
}
