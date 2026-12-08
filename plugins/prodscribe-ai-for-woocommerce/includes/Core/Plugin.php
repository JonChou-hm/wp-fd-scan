<?php
namespace ProdScribe_AI\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main Plugin Class.
 */
class Plugin {

	/**
	 * Initialize the plugin.
	 */
	public function run() {
		$this->define_constants();
		$this->init_hooks();
	}

	/**
	 * Define constants if any.
	 */
	private function define_constants() {
		// Define any necessary constants here.
	}

	/**
	 * Initialize hooks and instantiate classes.
	 */
	private function init_hooks() {
		add_action( 'plugins_loaded', [ $this, 'on_plugins_loaded' ] );
	}

	/**
	 * Load components when plugins are loaded.
	 */
	public function on_plugins_loaded() {
		// Initialize Assets
		$assets = new Assets();
		$assets->init();

		// Initialize Classes
		$this->init_classes();
	}

	/**
	 * Initialize classes.
	 */
	private function init_classes() {
		if ( is_admin() ) {
			$metabox = new \ProdScribe_AI\Admin\ProductMetabox();
			$metabox->init();

			$settings = new \ProdScribe_AI\Admin\Settings();
			$settings->init();

			$bulk_generator = new \ProdScribe_AI\Admin\BulkGenerator();
			$bulk_generator->init();
		}

		// Initialize API Controller
		$api = new \ProdScribe_AI\API\GenerateController();
		$api->init();
	}
}
