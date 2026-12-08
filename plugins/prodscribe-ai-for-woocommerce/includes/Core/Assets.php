<?php
namespace ProdScribe_AI\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Assets Handler Class.
 */
class Assets {

	/**
	 * Initialize hooks.
	 */
	public function init() {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
	}

	/**
	 * Enqueue admin scripts and styles.
	 */
	public function enqueue_admin_assets( $hook ) {
		$screen = get_current_screen();
		
		// Enqueue on Product Edit Screen (id='product') OR Plugin Pages.
		$is_product_edit = $screen && 'product' === $screen->id;
		$is_plugin_page  = strpos( $hook, 'prodscribe-ai-for-woocommerce' ) !== false || strpos( $hook, 'ai-pdg-bulk-generator' ) !== false;

		if ( ! $is_product_edit && ! $is_plugin_page ) {
			return;
		}

		wp_enqueue_style(
			'prodscribe-ai-for-woocommerce-admin',
			PRODSCRIBE_AI_URL . 'assets/css/admin.css',
			[],
			PRODSCRIBE_AI_VERSION
		);

		wp_enqueue_script(
			'prodscribe-ai-for-woocommerce-admin',
			PRODSCRIBE_AI_URL . 'assets/js/admin.js',
			[ 'jquery' ],
			PRODSCRIBE_AI_VERSION,
			true
		);

			wp_localize_script( 'prodscribe-ai-for-woocommerce-admin', 'prodscribeAi', [
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'prodscribe_ai_nonce' ),
			] );
	}
}
