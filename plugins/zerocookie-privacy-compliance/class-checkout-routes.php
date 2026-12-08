<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ZeroCookiePC_Checkout_Routes {
	const QUERY_VAR = 'zerocookiepc_checkout';

	public function init() {
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'handle_checkout_return' ) );
	}

	public function register_query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	public static function get_admin_plugin_url( array $args = array() ) {
		$base = admin_url( 'admin.php?page=zerocookiepc-plugin' );
		return ! empty( $args ) ? add_query_arg( $args, $base ) : $base;
	}

	public function handle_checkout_return() {
		$mode = get_query_var( self::QUERY_VAR );
		if ( ! $mode ) return;

		$mode = sanitize_text_field( wp_unslash( $mode ) );

		if ( 'success' === $mode ) {
			$completed = false;

			/*
			 * Always restore the authoritative Dynamo-backed plugin state
			 * before signing /checkout-complete.
			 *
			 * A local billing_secret may exist but be stale (for example
			 * after a reinstall or prior sandbox test). Signing with a
			 * stale secret causes checkout-complete to return
			 * invalid_signature even though Stripe checkout succeeded.
			 */
			if ( function_exists( 'zerocookiepc_restore_plugin_state' ) ) {
				zerocookiepc_restore_plugin_state();
			}

			$billing_secret = get_option( 'zerocookiepc_billing_secret', '' );

			if ( ! empty( $billing_secret ) && function_exists( 'zerocookiepc_checkout_complete' ) ) {
				$completed = zerocookiepc_checkout_complete();
			}

			/*
			 * Refresh remote billing/subscription state after checkout.
			 * This updates the plugin with the backend's latest status.
			 */
			if ( function_exists( 'zerocookiepc_get_remote_state' ) ) {
				zerocookiepc_get_remote_state( true );
			}

			set_transient(
				'zerocookiepc_checkout_notice',
				$completed
					? array(
						'type'    => 'success',
						'message' => __( 'Your ZeroCookie.NET™ subscription has been confirmed.', 'zerocookie-privacy-compliance' ),
					)
					: array(
						'type'    => 'error',
						'message' => __( 'Stripe checkout returned, but ZeroCookie.NET™ could not finish syncing billing state.', 'zerocookie-privacy-compliance' ),
					),
				60
			);

			/*
			 * Purchase/activation belongs on Subscription.
			 * Keep Scan available as a separate operational tab.
			 */
			wp_safe_redirect(
				self::get_admin_plugin_url(
					array(
						'tab' => 'subscription',
					)
				)
			);
			exit;
		}

		if ( 'cancel' === $mode ) {
			set_transient(
				'zerocookiepc_checkout_notice',
				array(
					'type'    => 'warning',
					'message' => __( 'Stripe checkout was canceled.', 'zerocookie-privacy-compliance' ),
				),
				60
			);

			wp_safe_redirect(
				self::get_admin_plugin_url(
					array(
						'tab' => 'subscription',
					)
				)
			);
			exit;
		}

		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
}
