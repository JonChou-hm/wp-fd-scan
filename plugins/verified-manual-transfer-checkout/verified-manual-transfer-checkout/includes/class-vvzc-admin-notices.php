<?php
/**
 * Plugins-screen notice when both VERIFIED checkout plugins are active, and the
 * plain Auto-Match add-on link shown in the plugin row.
 *
 * @package VerifiedPayPalVenmoZelleCashAppCheckout
 */

defined( 'ABSPATH' ) || exit;

final class VVZC_Admin_Notices {
	const AUTO_MATCH_URL = 'https://license.verifiedcryptocheckout.com/trial';

	public static function bootstrap() {
		add_action( 'admin_notices', array( __CLASS__, 'checkout_overlap_notice' ) );
	}

	/**
	 * Plugin-row link for the optional Auto-Match add-on: its own screen when the
	 * add-on is installed, otherwise the add-on page.
	 *
	 * @return string HTML link.
	 */
	public static function addon_link() {
		if ( is_callable( array( 'VAM_Admin', 'url' ) ) ) {
			return '<a href="' . esc_url( VAM_Admin::url() ) . '">' . esc_html__( 'Auto-Match', 'verified-manual-transfer-checkout' ) . '</a>';
		}
		return '<a href="' . esc_url( self::AUTO_MATCH_URL ) . '">' . esc_html__( 'Auto-Match add-on', 'verified-manual-transfer-checkout' ) . '</a>';
	}

	/**
	 * Guide administrators from the Plugins screen when both checkout plugins are active.
	 */
	public static function checkout_overlap_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->base || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$legacy_owner = class_exists( 'VCCP_Manual_Payments', false );
		$handoff_ready = defined( 'VCCP_MANUAL_HANDOFF_VERSION' ) && VCCP_MANUAL_HANDOFF_VERSION >= 1;
		if ( ! $legacy_owner && ! $handoff_ready ) {
			return;
		}

		$type = 'warning';
		if ( is_plugin_active_for_network( plugin_basename( VVZC_PLUGIN_FILE ) ) ) {
			$message = __( 'Both VERIFIED checkout plugins are active. Ask your network administrator to coordinate which checkout runs on each store.', 'verified-manual-transfer-checkout' );
		} elseif ( defined( 'VAM_FILE' ) && ! $handoff_ready && ! defined( 'VCCP_Manual_Payments::API_VERSION' ) ) {
			$message = __( 'This version of VERIFIED Crypto Checkout takes over the manual payment methods while active and does not support Auto-Match. To resume Auto-Match, deactivate Crypto Checkout. To keep it when switching, wait for an Auto-Match-compatible Crypto Checkout release.', 'verified-manual-transfer-checkout' );
		} elseif ( ! self::crypto_terms_accepted() ) {
			$message = __( 'Both VERIFIED checkout plugins are active. Review and accept the Crypto Checkout terms, then verify your manual methods at checkout before deactivating the standalone plugin.', 'verified-manual-transfer-checkout' );
		} elseif ( self::crypto_lacks_interac() ) {
			$message = __( 'This version of VERIFIED Crypto Checkout has no Interac e-Transfer. Keep VERIFIED Manual Transfer Checkout active, or update Crypto Checkout to 1.57.6 or later before deactivating it, so your Interac orders keep their payment details and confirmation.', 'verified-manual-transfer-checkout' );
		} else {
			$type = 'info';
			$message = __( 'Both VERIFIED checkout plugins are active. To keep VERIFIED Crypto Checkout, deactivate VERIFIED Manual Transfer Checkout for WooCommerce here. Your manual payment settings and orders are stored in WooCommerce. After checking them, you can delete the standalone plugin. If you prefer to keep the standalone checkout, leave it active and deactivate Crypto Checkout.', 'verified-manual-transfer-checkout' );
		}

		// wp_admin_notice() arrived in WordPress 6.4. Keep the notice on older cores.
		if ( function_exists( 'wp_admin_notice' ) ) {
			wp_admin_notice( esc_html( $message ), array( 'type' => $type, 'dismissible' => true ) );
			return;
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}

	/**
	 * Whether the active Crypto Checkout predates Interac e-Transfer (1.57.6) while this
	 * store takes Canadian dollars or has Interac turned on. Agent builds carry a suffix
	 * such as 1.57.6-agentname, so only the numeric part is compared.
	 *
	 * @return bool
	 */
	private static function crypto_lacks_interac() {
		if ( ! defined( 'VCCP_PLUGIN_VERSION' ) ) {
			return false;
		}
		$version = preg_replace( '/[^0-9.].*$/', '', (string) VCCP_PLUGIN_VERSION );
		if ( '' === $version || version_compare( $version, '1.57.6', '>=' ) ) {
			return false;
		}
		$settings = get_option( 'woocommerce_vccp-manual-interac_settings', array() );
		$enabled  = is_array( $settings ) && isset( $settings['enabled'] ) && 'yes' === $settings['enabled'];
		return $enabled || ( function_exists( 'get_woocommerce_currency' ) && 'CAD' === get_woocommerce_currency() );
	}

	/**
	 * Check whether the merchant has accepted the Crypto Checkout terms.
	 *
	 * @return bool
	 */
	private static function crypto_terms_accepted() {
		$terms = get_option( 'vccp_terms_acceptance' );
		return is_array( $terms ) && ! empty( $terms['accepted'] );
	}
}
