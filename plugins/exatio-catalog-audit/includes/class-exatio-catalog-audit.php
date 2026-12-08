<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once EXATIO_CATALOG_AUDIT_PATH . 'includes/class-exatio-catalog-audit-config.php';
require_once EXATIO_CATALOG_AUDIT_PATH . 'includes/class-exatio-catalog-audit-installer.php';
require_once EXATIO_CATALOG_AUDIT_PATH . 'includes/class-exatio-catalog-audit-feature-flags.php';
require_once EXATIO_CATALOG_AUDIT_PATH . 'includes/class-exatio-catalog-audit-settings.php';
require_once EXATIO_CATALOG_AUDIT_PATH . 'includes/class-exatio-catalog-audit-run-repository.php';
require_once EXATIO_CATALOG_AUDIT_PATH . 'includes/class-exatio-catalog-audit-issue-repository.php';
require_once EXATIO_CATALOG_AUDIT_PATH . 'includes/class-exatio-catalog-audit-scanner.php';
require_once EXATIO_CATALOG_AUDIT_PATH . 'includes/class-exatio-catalog-audit-ajax-controller.php';
require_once EXATIO_CATALOG_AUDIT_PATH . 'includes/admin/class-exatio-catalog-audit-admin-page.php';

/**
 * Main Free plugin bootstrap class.
 */
class Exatio_Catalog_Audit {

	/**
	 * Runtime config.
	 *
	 * @var Exatio_Catalog_Audit_Config
	 */
	private $config;

	/**
	 * Feature flags exposed to extension plugins.
	 *
	 * @var Exatio_Catalog_Audit_Feature_Flags
	 */
	private $features;

	/**
	 * Runtime settings.
	 *
	 * @var Exatio_Catalog_Audit_Settings
	 */
	private $settings;

	/**
	 * Scan runs repository.
	 *
	 * @var Exatio_Catalog_Audit_Run_Repository
	 */
	private $run_repository;

	/**
	 * Issues repository.
	 *
	 * @var Exatio_Catalog_Audit_Issue_Repository
	 */
	private $issue_repository;

	/**
	 * Scanner coordinator.
	 *
	 * @var Exatio_Catalog_Audit_Scanner
	 */
	private $scanner;

	/**
	 * AJAX API controller.
	 *
	 * @var Exatio_Catalog_Audit_Ajax_Controller
	 */
	private $ajax_controller;

	/**
	 * Admin page handler.
	 *
	 * @var Exatio_Catalog_Audit_Admin_Page
	 */
	private $admin_page;

	/**
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		$installer = new Exatio_Catalog_Audit_Installer();
		$installer->install_or_upgrade();
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		delete_option( EXATIO_CATALOG_AUDIT_ACTIVE_RUN_OPTION );
	}

	/**
	 * Loads plugin bootstrap hooks.
	 *
	 * @return void
	 */
	public function run() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'render_missing_woocommerce_notice' ) );
			return;
		}

		$this->maybe_upgrade_schema();
		$this->bootstrap_components();
	}

	/**
	 * Ensures DB schema upgrades are applied.
	 *
	 * @return void
	 */
	public function maybe_upgrade_schema() {
		$installer = new Exatio_Catalog_Audit_Installer();
		$installer->install_or_upgrade();
	}

	/**
	 * Instantiates and wires v1 service components.
	 *
	 * @return void
	 */
	private function bootstrap_components() {
		$this->config           = new Exatio_Catalog_Audit_Config();
		$this->features         = new Exatio_Catalog_Audit_Feature_Flags();
		$this->settings         = new Exatio_Catalog_Audit_Settings();
		$this->run_repository   = new Exatio_Catalog_Audit_Run_Repository();
		$this->issue_repository = new Exatio_Catalog_Audit_Issue_Repository();
		$this->scanner          = new Exatio_Catalog_Audit_Scanner( $this->config, $this->features, $this->run_repository, $this->issue_repository, $this->settings );
		$this->ajax_controller  = new Exatio_Catalog_Audit_Ajax_Controller( $this->scanner );
		$this->admin_page       = new Exatio_Catalog_Audit_Admin_Page( $this->scanner, $this->features, $this->settings, $this->run_repository, $this->issue_repository );

		$this->ajax_controller->register_hooks();
		$this->admin_page->register_hooks();
	}

	/**
	 * Displays admin notice when WooCommerce is inactive.
	 *
	 * @return void
	 */
	public function render_missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<?php esc_html_e( 'Exatio Catalog Audit requires WooCommerce to be installed and active.', 'exatio-catalog-audit' ); ?>
			</p>
		</div>
		<?php
	}
}
