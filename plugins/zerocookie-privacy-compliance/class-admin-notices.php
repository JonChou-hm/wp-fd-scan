<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ZeroCookiePC_Admin_Notices {
	const PAGE_SLUG = 'zerocookiepc-plugin';

	public function init() {
		add_action( 'admin_notices', array( $this, 'render_notices' ) );
	}

	public function render_notices() {
		if ( ! $this->is_plugin_page() ) return;

		// Checkout success/cancel notices are rendered directly by the admin page so the
		// correct tab can stay in focus without duplicate notice banners.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only checkout error display; sanitized before output.
		if ( ! empty( $_GET['checkout_error'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only checkout error display; sanitized before output.
			$message = sanitize_text_field( wp_unslash( $_GET['checkout_error'] ) );
			$this->render_notice( 'error', 'Unable to start checkout: ' . esc_html( $message ) );
		}
	}

	private function is_plugin_page() {
		if ( ! is_admin() ) return false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing; no action is performed.
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		return $page === self::PAGE_SLUG;
	}

	private function render_notice( $type, $message ) {
		$type = in_array( $type, array( 'success', 'warning', 'error', 'info' ), true ) ? $type : 'info';
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			wp_kses_post( $message )
		);
	}
}
