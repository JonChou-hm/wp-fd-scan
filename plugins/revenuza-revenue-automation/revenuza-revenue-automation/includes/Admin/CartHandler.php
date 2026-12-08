<?php
/**
 * Admin action handler for Abandoned Cart recovery settings.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

use Revenuza\RevenueAutomation\Support\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Class CartHandler
 */
final class CartHandler {

	/**
	 * Register admin post hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_post_revenuza_save_cart_settings', array( $this, 'handle_save_cart_settings' ) );
	}

	/**
	 * Handle saving abandoned cart settings.
	 *
	 * @return void
	 */
	public function handle_save_cart_settings(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( 'revenuza_save_cart_settings', '_revenuza_cart_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$enabled = isset( $_POST['revenuza_abandoned_cart_enabled'] ) && 'yes' === $_POST['revenuza_abandoned_cart_enabled'] ? 'yes' : 'no';
		update_option( 'revenuza_abandoned_cart_enabled', $enabled, false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified and sanitized below.
		$raw_timeout = isset( $_POST['revenuza_abandonment_timeout'] ) ? intval( wp_unslash( $_POST['revenuza_abandonment_timeout'] ) ) : 30;
		$timeout     = min( 1440, max( 1, $raw_timeout ) );
		update_option( 'revenuza_abandonment_timeout', $timeout, false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified and sanitized below.
		$raw_expiration = isset( $_POST['revenuza_cart_expiration_hours'] ) ? intval( wp_unslash( $_POST['revenuza_cart_expiration_hours'] ) ) : 72;
		$expiration     = min( 720, max( 1, $raw_expiration ) );
		update_option( 'revenuza_cart_expiration_hours', $expiration, false );

		$max_save_steps = (int) apply_filters(
			'revenuza_cart_recovery_max_steps',
			10
		);

		for ( $step = 1; $step <= $max_save_steps; $step++ ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
			$step_enabled = isset( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_enabled' ] ) && 'yes' === $_POST[ 'revenuza_cart_recovery_step_' . $step . '_enabled' ] ? 'yes' : 'no';
			update_option( 'revenuza_cart_recovery_step_' . $step . '_enabled', $step_enabled, false );

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified and sanitized below.
			$raw_delay = isset( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_delay' ] ) ? wp_unslash( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_delay' ] ) : 30;
			$delay     = Helpers::sanitize_int_range( $raw_delay, 1, 10080, 30 );
			update_option( 'revenuza_cart_recovery_step_' . $step . '_delay', $delay, false );

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified and sanitized below.
			$template_id = isset( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_template_id' ] ) ? absint( wp_unslash( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_template_id' ] ) ) : 0;
			update_option( 'revenuza_cart_recovery_step_' . $step . '_template_id', $template_id, false );

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
			$coupon_enabled = isset( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_coupon_enabled' ] ) && 'yes' === $_POST[ 'revenuza_cart_recovery_step_' . $step . '_coupon_enabled' ] ? 'yes' : 'no';
			update_option( 'revenuza_cart_recovery_step_' . $step . '_coupon_enabled', $coupon_enabled, false );

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified below.
			$coupon_type = isset( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_coupon_type' ] ) && 'fixed_cart' === $_POST[ 'revenuza_cart_recovery_step_' . $step . '_coupon_type' ] ? 'fixed_cart' : 'percent';
			update_option( 'revenuza_cart_recovery_step_' . $step . '_coupon_type', $coupon_type, false );

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified below.
			$raw_c_amount  = isset( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_coupon_amount' ] ) ? floatval( wp_unslash( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_coupon_amount' ] ) ) : 10.0;
			$coupon_amount = max( 0.0, $raw_c_amount );
			update_option( 'revenuza_cart_recovery_step_' . $step . '_coupon_amount', $coupon_amount, false );

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified below.
			$raw_c_expiry  = isset( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_coupon_expiry_hours' ] ) ? absint( wp_unslash( $_POST[ 'revenuza_cart_recovery_step_' . $step . '_coupon_expiry_hours' ] ) ) : 24;
			$coupon_expiry = Helpers::sanitize_int_range( $raw_c_expiry, 1, 168, 24 );
			update_option( 'revenuza_cart_recovery_step_' . $step . '_coupon_expiry_hours', $coupon_expiry, false );
		}


		$redirect_url = add_query_arg(
			array(
				'page'       => 'revenuza-carts',
				'revenuza_notice' => 'cart_settings_saved',
			),
			admin_url( 'admin.php' )
		);

		Helpers::redirect_and_exit( $redirect_url );
	}
}
