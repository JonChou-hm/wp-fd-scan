<?php

namespace Neuroon\Connector\Orders;

defined( 'ABSPATH' ) || exit;

final class OrderLines {
	public const MAX_LINES      = 100;
	public const MAX_CATEGORIES = 20;

	private const NAME_LENGTH = 120;
	private const SKU_LENGTH  = 100;

	public function of( $order ): array {
		$lines = array();
		foreach ( array_slice( $this->items( $order ), 0, self::MAX_LINES ) as $item ) {
			$lines[] = $this->line( $item );
		}
		return $lines;
	}

	public function omitted( $order ): int {
		return max( 0, count( $this->items( $order ) ) - self::MAX_LINES );
	}

	public static function cut( string $text, int $length ): string {
		return function_exists( 'mb_substr' ) ? (string) mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
	}

	public static function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}

	private function items( $order ): array {
		return array_values( (array) $order->get_items() );
	}

	private function line( $item ): array {
		$product_id = (int) $item->get_product_id();
		$variation  = (int) $item->get_variation_id();
		$product    = $item->get_product();
		$name       = self::cut( trim( (string) $item->get_name() ), self::NAME_LENGTH );
		return array(
			'productId'   => (string) $product_id,
			'variationId' => $variation > 0 ? (string) $variation : null,
			'sku'         => $this->sku( $product ),
			'name'        => '' === $name ? '#' . $product_id : $name,
			'quantity'    => max( 1, (int) $item->get_quantity() ),
			'lineTotal'   => max( 0.0, round( (float) $item->get_total(), 2 ) ),
			'categoryIds' => $this->categories( $product ),
		);
	}

	private function sku( $product ): ?string {
		if ( ! $product ) {
			return null;
		}
		$sku = self::cut( trim( (string) $product->get_sku() ), self::SKU_LENGTH );
		return '' === $sku ? null : $sku;
	}

	private function categories( $product ): array {
		if ( ! $product ) {
			return array();
		}
		$source = $product;
		if ( $product->is_type( 'variation' ) && function_exists( 'wc_get_product' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$source = $parent ? $parent : $product;
		}
		return array_slice( array_values( array_map( 'strval', (array) $source->get_category_ids() ) ), 0, self::MAX_CATEGORIES );
	}
}
