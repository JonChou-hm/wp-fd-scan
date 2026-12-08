<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central wiring point. Everything else in the plugin is loaded from here
 * so quickout.php stays a thin bootstrap.
 */
class Quickout_Core {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->includes();
		$this->init_hooks();
	}

	private function includes() {
		require_once QUICKOUT_PATH . 'includes/class-quickout-funnel-cpt.php';
		require_once QUICKOUT_PATH . 'includes/class-quickout-limits.php';
		require_once QUICKOUT_PATH . 'includes/class-quickout-step-cpt.php';
		require_once QUICKOUT_PATH . 'includes/class-quickout-checkout-fields.php';
		require_once QUICKOUT_PATH . 'includes/class-quickout-checkout-renderer.php';
		require_once QUICKOUT_PATH . 'includes/class-quickout-funnel-products.php';
		require_once QUICKOUT_PATH . 'includes/class-quickout-buybox-renderer.php';
		require_once QUICKOUT_PATH . 'includes/class-quickout-step-router.php';
		require_once QUICKOUT_PATH . 'includes/class-quickout-tracking.php';
		require_once QUICKOUT_PATH . 'includes/class-quickout-product-checkout.php';

		if ( is_admin() ) {
			require_once QUICKOUT_PATH . 'admin/class-quickout-admin.php';
			require_once QUICKOUT_PATH . 'includes/class-quickout-import-export.php';
			require_once QUICKOUT_PATH . 'includes/class-quickout-cartflows-import.php';
		}

		require_once QUICKOUT_PATH . 'builders/gutenberg/class-quickout-gutenberg.php';
		require_once QUICKOUT_PATH . 'builders/elementor/class-quickout-elementor.php';

		require_once QUICKOUT_PATH . 'pro/class-quickout-pro-loader.php';
	}

	private function init_hooks() {
		Quickout_Funnel_CPT::init();
		Quickout_Limits::init();
		Quickout_Step_CPT::init();
		Quickout_Checkout_Fields::init();
		Quickout_Checkout_Renderer::init();
		Quickout_Funnel_Products::init();
		Quickout_Step_Router::init();
		Quickout_Tracking::init();
		Quickout_Product_Checkout::init();

		if ( is_admin() ) {
			Quickout_Admin::init();
			Quickout_Import_Export::init();
			Quickout_CartFlows_Import::init();
		}

		Quickout_Gutenberg::init();
		Quickout_Elementor::init();

		Quickout_Pro_Loader::init();

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_front_assets' ) );
	}

	public function enqueue_front_assets() {
		wp_register_style( 'quickout-checkout', QUICKOUT_URL . 'assets/css/checkout.css', array(), QUICKOUT_VERSION );
	}
}
