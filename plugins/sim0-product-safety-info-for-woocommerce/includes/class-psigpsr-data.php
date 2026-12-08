<?php
/**
 * Reading resolved product safety data.
 *
 * @package Product_Safety_Info_GPSR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves values for a product: the product's own value, then the store default.
 */
final class PSIGPSR_Data {

	/**
	 * Whether a product can carry its own values. Per-product values are stored on simple products.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function supports_own_values( $product ) {
		return $product->is_type( 'simple' );
	}

	/**
	 * Get a product's own stored value for a field.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $key     Field id.
	 * @return string
	 */
	public static function get_own( $product, $key ) {
		$value = $product->get_meta( PSIGPSR_Fields::META_PREFIX . $key, true );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Get the store-wide default for a field.
	 *
	 * @param string $key Field id.
	 * @return string
	 */
	public static function get_default( $key ) {
		if ( ! in_array( $key, PSIGPSR_Fields::get_defaultable_keys(), true ) ) {
			return '';
		}
		$value = get_option( PSIGPSR_Fields::OPTION_PREFIX . $key, '' );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Get the resolved values for a product.
	 *
	 * @param WC_Product $product Product.
	 * @return array<string, string> Non-empty values keyed by field id.
	 */
	public static function get_resolved( $product ) {
		$own_values = self::supports_own_values( $product );

		$values = array();
		foreach ( array_keys( PSIGPSR_Fields::get_fields() ) as $key ) {
			$value = $own_values ? self::get_own( $product, $key ) : '';
			if ( '' === $value ) {
				$value = self::get_default( $key );
			}
			if ( '' !== $value ) {
				$values[ $key ] = $value;
			}
		}

		/**
		 * Filter the resolved product safety values for a product.
		 *
		 * @since 1.0.0
		 *
		 * @param array      $values  Values keyed by field id.
		 * @param WC_Product $product Product.
		 */
		return apply_filters( 'psigpsr_resolved_values', $values, $product );
	}
}
