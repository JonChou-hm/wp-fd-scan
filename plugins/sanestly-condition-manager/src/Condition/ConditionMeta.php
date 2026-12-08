<?php
/**
 * Meta key contract for product conditions.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Condition;

defined( 'ABSPATH' ) || exit;

/**
 * Single meta key ownership and CRUD helpers.
 */
final class ConditionMeta {

	const KEY = '_sncm_condition';

	/**
	 * Register post meta without REST exposure.
	 *
	 * @return void
	 */
	public function register() {
		$args = array(
			'type'              => 'string',
			'description'       => 'Sanestly product condition override',
			'single'            => true,
			'show_in_rest'      => false,
			'auth_callback'     => static function () {
				return current_user_can( 'edit_products' );
			},

		);
		register_post_meta( 'product', self::KEY, $args );
		register_post_meta( 'product_variation', self::KEY, $args );
	}

	/**
	 * Raw stored value or null when absent/empty.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string|null
	 */
	public function get_raw( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_meta' ) ) {
			return null;
		}
		$value = $product->get_meta( self::KEY, true );
		if ( null === $value || false === $value || '' === $value ) {
			return null;
		}
		return (string) $value;
	}

	/**
	 * Persist allowlisted value, delete for inherit/default, preserve unknown.
	 *
	 * @param \WC_Product $product Product.
	 * @param string|null $value   Registered key, 'none', empty for inherit, or null.
	 * @return void
	 */
	public function write( $product, $value ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'update_meta_data' ) ) {
			return;
		}
		if ( null === $value || '' === $value ) {
			$product->delete_meta_data( self::KEY );
			return;
		}
		$product->update_meta_data( self::KEY, (string) $value );
	}

	/**
	 * Whether stored raw value is an unknown non-empty custom key.
	 *
	 * @param string|null       $raw      Raw meta.
	 * @param ConditionRegistry $registry Registry.
	 * @return bool
	 */
	public function is_unknown( $raw, ConditionRegistry $registry ) {
		if ( null === $raw || '' === $raw || 'none' === $raw ) {
			return false;
		}
		return ! $registry->has( $raw );
	}
}
