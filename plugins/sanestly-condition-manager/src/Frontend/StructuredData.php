<?php
/**
 * Additive Offer structured data merge.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Frontend;

use Sanestly\ConditionManager\Condition\Condition;
use Sanestly\ConditionManager\Condition\ConditionResolver;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Adds itemCondition to concrete WooCommerce offers without replacing the graph.
 */
final class StructuredData {

	/** @var ConditionResolver */
	private $resolver;

	/**
	 * @param ConditionResolver $resolver Resolver.
	 */
	public function __construct( ConditionResolver $resolver ) {
		$this->resolver = $resolver;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_structured_data_product_offer', array( $this, 'filter_offer' ), 10, 2 );
	}

	/**
	 * @param array<string, mixed> $markup  Offer markup.
	 * @param WC_Product           $product Product argument from WooCommerce.
	 * @return array<string, mixed>
	 */
	public function filter_offer( $markup, $product ) {
		if ( ! is_array( $markup ) ) {
			return $markup;
		}
		$type = isset( $markup['@type'] ) ? $markup['@type'] : '';
		if ( 'AggregateOffer' === $type ) {
			return $this->maybe_annotate_aggregate( $markup, $product );
		}
		if ( 'Offer' !== $type ) {
			return $markup;
		}
		$target = $this->resolve_offer_product( $markup, $product );
		if ( ! $target instanceof WC_Product ) {
			return $markup;
		}
		// Variable parent Offer without a matched variation is ambiguous when children differ.
		if ( $target->is_type( 'variable' ) ) {
			return $this->maybe_annotate_aggregate( $markup, $target );
		}
		$condition = $this->resolver->resolve( $target );
		if ( ! $condition instanceof Condition ) {
			return $markup;
		}
		$url = $this->schema_url_for( $condition, $target );
		if ( '' === $url ) {
			return $markup;
		}
		$markup['itemCondition'] = $url;
		return $markup;
	}

	/**
	 * Annotate AggregateOffer only when all represented variations share one URL.
	 *
	 * @param array<string, mixed> $markup  Markup.
	 * @param WC_Product|null      $product Parent product.
	 * @return array<string, mixed>
	 */
	private function maybe_annotate_aggregate( array $markup, $product ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
			return $markup;
		}
		if ( ! method_exists( $product, 'get_children' ) ) {
			return $markup;
		}
		$children = $product->get_children();
		if ( empty( $children ) || ! function_exists( 'wc_get_product' ) ) {
			return $markup;
		}
		$shared = null;
		foreach ( $children as $child_id ) {
			$child = wc_get_product( (int) $child_id );
			if ( ! $child instanceof WC_Product ) {
				return $markup;
			}
			$condition = $this->resolver->resolve( $child );
			$url       = $condition instanceof Condition ? $this->schema_url_for( $condition, $child ) : '';
			if ( '' === $url ) {
				return $markup;
			}
			if ( null === $shared ) {
				$shared = $url;
			} elseif ( $shared !== $url ) {
				return $markup;
			}
		}
		if ( null !== $shared ) {
			$markup['itemCondition'] = $shared;
		}
		return $markup;
	}

	/**
	 * Prefer matching a variation from offer URL sku when present; else use callback product.
	 *
	 * @param array<string, mixed> $markup  Offer.
	 * @param WC_Product|null      $product Callback product.
	 * @return WC_Product|null
	 */
	private function resolve_offer_product( array $markup, $product ) {
		if ( isset( $markup['sku'] ) && is_string( $markup['sku'] ) && $product instanceof WC_Product && $product->is_type( 'variable' ) && function_exists( 'wc_get_product_id_by_sku' ) ) {
			$found = wc_get_product_id_by_sku( $markup['sku'] );
			if ( $found ) {
				$by_sku = wc_get_product( (int) $found );
				if ( $by_sku instanceof WC_Product ) {
					return $by_sku;
				}
			}
		}
		if ( $product instanceof WC_Product ) {
			return $product;
		}
		return null;
	}

	/**
	 * @param Condition  $condition Condition.
	 * @param WC_Product $product   Product.
	 * @return string
	 */
	private function schema_url_for( Condition $condition, WC_Product $product ) {
		$url = $condition->schema_url();
		/**
		 * Filters the Schema.org itemCondition URL.
		 *
		 * @param string     $url       URL.
		 * @param Condition  $condition Condition.
		 * @param WC_Product $product   Product.
		 */
		$filtered = apply_filters( 'sncm_schema_condition_url', $url, $condition, $product );
		return is_string( $filtered ) ? $filtered : $url;
	}
}
