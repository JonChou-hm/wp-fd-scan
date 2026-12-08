<?php
/**
 * Admin notices.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Admin;

use Sanestly\ConditionManager\Condition\ConditionMeta;
use Sanestly\ConditionManager\Condition\ConditionRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Dependency and unknown-condition notices.
 */
final class Notices {

	/**
	 * Register WooCommerce-missing notice for authorized users.
	 *
	 * @return void
	 */
	public function register_missing_woocommerce() {
		add_action( 'admin_notices', array( $this, 'render_missing_woocommerce' ) );
	}

	/**
	 * @return void
	 */
	public function render_missing_woocommerce() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		// Keep dependency notices on the Plugins screen, where they can be acted on.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		echo '<div class="notice notice-warning is-dismissible"><p>';
		echo esc_html__( 'Sanestly Condition Manager for WooCommerce requires WooCommerce to be installed and active. Condition features stay dormant until WooCommerce is available.', 'sanestly-condition-manager' );
		echo '</p></div>';
	}

	/**
	 * Neutral warning on product edit screens with unknown stored keys.
	 *
	 * @param ConditionRegistry $registry Registry.
	 * @param ConditionMeta     $meta     Meta.
	 * @return void
	 */
	public function register_unknown_condition_warnings( ConditionRegistry $registry, ConditionMeta $meta ) {
		add_action(
			'admin_notices',
			function () use ( $registry, $meta ) {
				$this->maybe_unknown_notice( $registry, $meta );
			}
		);
	}

	/**
	 * @param ConditionRegistry $registry Registry.
	 * @param ConditionMeta     $meta     Meta.
	 * @return void
	 */
	private function maybe_unknown_notice( ConditionRegistry $registry, ConditionMeta $meta ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'product', 'edit-product' ), true ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only product ID for notice.
		$product_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( ! $product_id || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}
		$raw = $meta->get_raw( $product );
		if ( ! $meta->is_unknown( $raw, $registry ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>';
		echo esc_html__( 'This product has a condition value from an unavailable extension. The value is preserved but not shown to shoppers until a matching condition is registered again.', 'sanestly-condition-manager' );
		echo '</p></div>';
	}
}
