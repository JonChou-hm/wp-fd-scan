<?php
/**
 * Custom product data handler.
 *
 * Centralizes reading and writing custom product meta. Using a dedicated
 * class keeps product data logic reusable across admin, frontend, and API.
 *
 * @package DevlinGeoPulse\Data
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Data;

defined( 'ABSPATH' ) || exit;

final class ProductData {

	/**
	 * Get the custom subtitle for a product.
	 */
	public static function get_subtitle( \WC_Product $product ): string {
		return (string) $product->get_meta( '_devlin_geo_pulse_subtitle' );
	}

	/**
	 * Set the custom subtitle for a product.
	 */
	public static function set_subtitle( \WC_Product $product, string $subtitle ): void {
		$product->update_meta_data( '_devlin_geo_pulse_subtitle', sanitize_text_field( $subtitle ) );
	}

	/**
	 * Check if a product has the featured badge enabled.
	 */
	public static function has_featured_badge( \WC_Product $product ): bool {
		return $product->get_meta( '_devlin_geo_pulse_featured_badge' ) === 'yes';
	}

	/**
	 * Set the featured badge status for a product.
	 */
	public static function set_featured_badge( \WC_Product $product, bool $enabled ): void {
		$product->update_meta_data( '_devlin_geo_pulse_featured_badge', $enabled ? 'yes' : 'no' );
	}
}
