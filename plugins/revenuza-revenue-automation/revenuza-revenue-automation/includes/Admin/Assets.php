<?php
/**
 * Admin asset loader.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class Assets
 */
final class Assets {

	/**
	 * Whether assets hooks have already been registered.
	 *
	 * @var bool
	 */
	private static bool $initialized = false;

	/**
	 * Reset initialization state (used in testing).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$initialized = false;
	}

	/**
	 * Register asset hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend' ) );
	}

	/**
	 * Enqueue frontend checkout contact capture script.
	 *
	 * @return void
	 */
	public function enqueue_frontend(): void {
		if ( ! Settings::is_enabled( 'revenuza_abandoned_cart_enabled' ) ) {
			return;
		}

		$is_supported_page = false;

		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			$is_supported_page = true;
		}

		if ( function_exists( 'is_cart' ) && is_cart() ) {
			$is_supported_page = true;
		}

		if ( ! $is_supported_page && function_exists( 'has_block' ) ) {
			if ( has_block( 'woocommerce/checkout' ) || has_block( 'woocommerce/cart' ) ) {
				$is_supported_page = true;
			}
		}

		if ( ! $is_supported_page ) {
			return;
		}

		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			return;
		}

		wp_enqueue_script(
			'revenuza-frontend-checkout',
			REVENUZA_RA_PLUGIN_URL . 'admin/js/frontend-checkout.js',
			array(),
			REVENUZA_RA_VERSION,
			true
		);

		$label = (string) apply_filters(
			'revenuza_checkout_consent_label',
			__( 'I agree to receive order updates, status notifications, and recovery reminders via WhatsApp.', 'revenuza-revenue-automation' )
		);

		wp_localize_script(
			'revenuza-frontend-checkout',
			'revenuzaFrontendData',
			array(
				'ajax_url'      => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'revenuza_checkout_nonce' ),
				'consent_label' => $label,
			)
		);
	}

	/**
	 * Enqueue admin assets on plugin pages only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( ! $this->is_plugin_screen( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style(
			'revenuza-admin',
			REVENUZA_RA_PLUGIN_URL . 'admin/css/admin.css',
			array(),
			REVENUZA_RA_VERSION
		);

		if ( $this->is_connection_screen( $hook_suffix ) ) {
			wp_enqueue_script(
				'revenuza-connection',
				REVENUZA_RA_PLUGIN_URL . 'admin/js/connection.js',
				array(),
				REVENUZA_RA_VERSION,
				true
			);
		}
	}

	/**
	 * Determine whether the current screen belongs to this plugin.
	 *
	 * @param string $hook_suffix Admin hook suffix.
	 * @return bool
	 */
	private function is_plugin_screen( string $hook_suffix ): bool {
		$plugin_hooks = array(
			'toplevel_page_' . Menu::PARENT_SLUG,
		);

		foreach ( Menu::get_page_slugs() as $slug ) {
			if ( Menu::PARENT_SLUG === $slug ) {
				continue;
			}

			$plugin_hooks[] = Menu::PARENT_SLUG . '_page_' . $slug;
		}

		if ( in_array( $hook_suffix, $plugin_hooks, true ) ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin screen detection only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		return in_array( $page, Menu::get_page_slugs(), true );
	}

	/**
	 * Whether the current screen is the WhatsApp Connection page.
	 *
	 * @param string $hook_suffix Admin hook suffix.
	 * @return bool
	 */
	private function is_connection_screen( string $hook_suffix ): bool {
		if ( Menu::PARENT_SLUG . '_page_revenuza-connection' === $hook_suffix ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen detection only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		return 'revenuza-connection' === $page;
	}
}
