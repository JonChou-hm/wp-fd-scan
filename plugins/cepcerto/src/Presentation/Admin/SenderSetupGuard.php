<?php
/** Redirect incomplete installations to sender setup. */

namespace CepCerto\Presentation\Admin;

final class SenderSetupGuard {
	/** @var callable */
	private $complete;

	public function __construct( callable $complete ) {
		$this->complete = $complete;
	}

	public function enforce() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'sender'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'cepcerto' !== $page || 'sender' === $tab || call_user_func( $this->complete ) ) {
			return;
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'cepcerto', 'tab' => 'sender', 'setup_required' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
