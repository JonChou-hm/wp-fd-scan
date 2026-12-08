<?php
/**
 * Effective condition resolver.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Condition;

use Sanestly\ConditionManager\Support\Sanitizer;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Single precedence engine for parent and variation products.
 */
final class ConditionResolver {

	/** @var ConditionRegistry */
	private $registry;

	/** @var ConditionMeta */
	private $meta;

	/** @var Sanitizer */
	private $sanitizer;

	/** @var array<int, Condition|null|false> */
	private $cache = array();

	/**
	 * @param ConditionRegistry $registry Registry.
	 * @param ConditionMeta     $meta     Meta access.
	 * @param Sanitizer         $sanitizer Settings reader.
	 */
	public function __construct( ConditionRegistry $registry, ConditionMeta $meta, Sanitizer $sanitizer ) {
		$this->registry  = $registry;
		$this->meta      = $meta;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Resolve effective condition for a product or variation.
	 *
	 * @param WC_Product|null $product Product.
	 * @return Condition|null
	 */
	public function resolve( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		$id = (int) $product->get_id();
		if ( $id && array_key_exists( $id, $this->cache ) ) {
			$cached = $this->cache[ $id ];
			return false === $cached ? null : $cached;
		}

		$result = $this->resolve_uncached( $product );

		/**
		 * Filters the resolved condition for a product.
		 *
		 * @param Condition|null $result  Resolved condition or null.
		 * @param WC_Product     $product Product being resolved.
		 */
		$result = apply_filters( 'sncm_resolved_condition', $result, $product );
		if ( null !== $result && ! $result instanceof Condition ) {
			$result = null;
		}

		if ( $id ) {
			$this->cache[ $id ] = null === $result ? false : $result;
		}
		return $result;
	}

	/**
	 * @param WC_Product $product Product.
	 * @return Condition|null
	 */
	private function resolve_uncached( WC_Product $product ) {
		if ( $product->is_type( 'variation' ) ) {
			return $this->resolve_variation( $product );
		}
		return $this->resolve_parent_level( $product );
	}

	/**
	 * @param WC_Product $product Parent or non-variation.
	 * @return Condition|null
	 */
	private function resolve_parent_level( WC_Product $product ) {
		$raw = $this->meta->get_raw( $product );
		if ( null !== $raw ) {
			return $this->interpret_stored( $raw );
		}
		return $this->global_default();
	}

	/**
	 * @param WC_Product $variation Variation product.
	 * @return Condition|null
	 */
	private function resolve_variation( WC_Product $variation ) {
		$raw = $this->meta->get_raw( $variation );
		if ( null !== $raw ) {
			return $this->interpret_stored( $raw );
		}
		$parent_id = (int) $variation->get_parent_id();
		if ( $parent_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return $this->global_default();
		}
		$parent = wc_get_product( $parent_id );
		if ( ! $parent instanceof WC_Product ) {
			return $this->global_default();
		}
		$parent_raw = $this->meta->get_raw( $parent );
		if ( null !== $parent_raw ) {
			return $this->interpret_stored( $parent_raw );
		}
		return $this->global_default();
	}

	/**
	 * Registered key → Condition; none/unknown → null (stop inheritance).
	 *
	 * @param string $raw Stored value.
	 * @return Condition|null
	 */
	private function interpret_stored( $raw ) {
		if ( 'none' === $raw ) {
			return null;
		}
		$condition = $this->registry->get( $raw );
		if ( $condition instanceof Condition ) {
			return $condition;
		}
		// Unknown non-empty key: stop inheritance, resolve null, keep stored.
		return null;
	}

	/**
	 * @return Condition|null
	 */
	private function global_default() {
		$key = $this->sanitizer->get_settings()['global_default'];
		if ( 'none' === $key || '' === $key ) {
			return null;
		}
		return $this->registry->get( $key );
	}

	/**
	 * Clear request-local cache (tests).
	 *
	 * @return void
	 */
	public function clear_cache() {
		$this->cache = array();
	}
}
