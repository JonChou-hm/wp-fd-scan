<?php
defined( 'ABSPATH' ) || exit;

class Wpcfc {
	function __construct() {
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
		add_filter( 'plugin_action_links', [ $this, 'action_links' ], 10, 2 );
	}

	function admin_enqueue_scripts( $page ) {
		// Enqueue on order edit pages and the orders list (HPOS and legacy)
		$order_pages = [
			'post.php',
			'post-new.php',
			'edit.php',                         // Legacy order list
			'woocommerce_page_wc-orders',        // HPOS: both list and edit
		];

		global $typenow;

		$is_order_page    = ( $typenow === 'shop_order' ) ||
		                    in_array( $page, $order_pages, true );
		$is_settings_page = ( Wpcfc_Options::$page_hook !== '' && $page === Wpcfc_Options::$page_hook );

		if ( $is_order_page ) {
			wp_enqueue_style( 'wpcfc-backend', WPCFC_URI . 'assets/css/backend.css', [], WPCFC_VERSION );
			wp_enqueue_script( 'wpcfc-backend', WPCFC_URI . 'assets/js/backend.js', [
				'jquery',
			], WPCFC_VERSION, true );

			// Pass data to JS
			wp_localize_script( 'wpcfc-backend', 'wpcfc_params', [
				'ajax_url'      => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'wpcfc_save_checklist' ),
				'saving'        => esc_html__( 'Saving...', 'wpc-order-fulfillment-checklist' ),
				'saved'         => esc_html__( 'Saved!', 'wpc-order-fulfillment-checklist' ),
				'error'         => esc_html__( 'Error saving. Please try again.', 'wpc-order-fulfillment-checklist' ),
				'steps_label'   => esc_html__( 'steps completed', 'wpc-order-fulfillment-checklist' ),
				'confirm_reset' => esc_html__( 'Reset the fulfillment checklist for this order? All checked steps will be cleared.', 'wpc-order-fulfillment-checklist' ),
				'loading'       => esc_html__( 'Loading checklist\u2026', 'wpc-order-fulfillment-checklist' ),
			] );
		}

		if ( $is_settings_page ) {
			// Enqueue CSS, jQuery UI Sortable and settings JS for the settings page
			wp_enqueue_style( 'wpcfc-backend', WPCFC_URI . 'assets/css/backend.css', [], WPCFC_VERSION );
			wp_enqueue_script( 'jquery-ui-sortable' );
			wp_enqueue_script( 'wpcfc-settings', WPCFC_URI . 'assets/js/settings.js', [
				'jquery',
				'jquery-ui-sortable',
			], WPCFC_VERSION, true );

			// Localize translatable strings (dynamic data added later via wp_add_inline_script)
			wp_localize_script( 'wpcfc-settings', 'wpcfc_settings_params', [
				'placeholder'      => esc_html__( 'Step label...', 'wpc-order-fulfillment-checklist' ),
				'confirm_remove'   => esc_html__( 'Remove this step?', 'wpc-order-fulfillment-checklist' ),
				'confirm_reset'    => esc_html__( 'Reset all steps to default? This will remove your custom steps.', 'wpc-order-fulfillment-checklist' ),
				'remove_btn_title' => esc_html__( 'Remove step', 'wpc-order-fulfillment-checklist' ),
			] );
		}
	}

	function action_links( $links, $file ) {
		static $plugin;

		if ( ! isset( $plugin ) ) {
			$plugin = plugin_basename( WPCFC_FILE );
		}

		if ( $plugin === $file ) {
			$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=wpcfc' ) ) . '">' . esc_html__( 'Settings', 'wpc-order-fulfillment-checklist' ) . '</a>';
			array_unshift( $links, $settings );
		}

		return (array) $links;
	}
}

new Wpcfc();
