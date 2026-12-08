<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WGBP_Loader {

	private static $instance = null;

	public static function init() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->load_dependencies();
		$this->init_hooks();
	}

	private function load_dependencies() {
		require_once WGBP_PLUGIN_DIR . 'core/class-gemini-client.php';
		require_once WGBP_PLUGIN_DIR . 'core/class-ai.php';
		require_once WGBP_PLUGIN_DIR . 'core/class-content-generator.php';
		require_once WGBP_PLUGIN_DIR . 'core/class-image-handler.php';
		require_once WGBP_PLUGIN_DIR . 'core/class-scheduler.php';
		require_once WGBP_PLUGIN_DIR . 'core/class-main-link.php';
		require_once WGBP_PLUGIN_DIR . 'admin/class-admin.php';
		require_once WGBP_PLUGIN_DIR . 'admin/class-settings.php';
		require_once WGBP_PLUGIN_DIR . 'admin/class-topics.php';
	}

	private function init_hooks() {
		WGBP_Scheduler::init();
		WGBP_Main_Link::init(); // Also needed in cron, where posts are written without an admin screen.

		if ( is_admin() ) {
			WGBP_Admin::init();
			WGBP_Settings::init();
			WGBP_Topics::init();
		}
	}
}
