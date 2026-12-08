<?php
/**
 * Main Plugin Class
 *
 * @package B2BKit\Core
 */

namespace B2BKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	/**
	 * Run the plugin.
	 */
	public function run() {
		$this->load_dependencies();
		$this->init_hooks();
	}

	/**
	 * Load all core dependencies and instantiate modules.
	 */
	private function load_dependencies() {
		// Initialize the settings framework
		$settings = new \B2BKit\Admin\Settings();
		$settings->init();

		// Initialize Database and Schema (for migrations if needed)
		$schema = new \B2BKit\Database\Schema();
		$schema->init();

		// Initialize Companies Module
		$company_manager = new \B2BKit\Companies\Company_Manager();
		$company_manager->init();

		// Initialize Groups Module
		$group_manager = new \B2BKit\Customers\Group_Manager();
		$group_manager->init();

		// Initialize Registration Module
		$registration = new \B2BKit\Customers\Registration();
		$registration->init();

		// Initialize Store Mode Manager
		$store_mode = new \B2BKit\StoreMode\Manager();
		$store_mode->init();

		// Initialize Universal Rule Engine
		$rule_engine = new \B2BKit\Rules\Rule_Engine();

		// Initialize Pricing Engine
		$pricing_engine = new \B2BKit\Pricing\Pricing_Engine( $rule_engine );
		$pricing_engine->init();

		// Initialize Admin UX for Phase 2
		$rule_builder = new \B2BKit\Admin\Rule_Builder();
		$rule_builder->init();

		$price_simulator = new \B2BKit\Admin\Price_Simulator();
		$price_simulator->init();

		$price_debugger = new \B2BKit\Admin\Price_Debugger();
		$price_debugger->init();

		// Phase 3-10 Initialization
		(new \B2BKit\Catalog\Visibility())->init();
		(new \B2BKit\Catalog\MOQ_MOV())->init();
		(new \B2BKit\Sales\Quick_Order())->init();
		(new \B2BKit\Sales\Purchase_Lists())->init();
		(new \B2BKit\Sales\Sales_Reps())->init();
		(new \B2BKit\Quotes\Quote_Manager())->init();
		(new \B2BKit\Quotes\Quote_Cart())->init();
		(new \B2BKit\CRM\Messaging())->init();
		(new \B2BKit\CRM\CRM_Manager())->init();
		(new \B2BKit\Procurement\PO_Manager())->init();
		(new \B2BKit\Procurement\Approval_Workflow())->init();
		(new \B2BKit\Companies\Departments())->init();
		(new \B2BKit\Companies\Budgets())->init();
		(new \B2BKit\Finance\Credit_Manager())->init();
		(new \B2BKit\Finance\Invoices())->init();
		(new \B2BKit\Finance\Payment_Terms())->init();
		(new \B2BKit\Finance\Tax_Exemptions())->init();
		(new \B2BKit\Automation\Workflow_Engine())->init();
		(new \B2BKit\Reports\Analytics())->init();
		(new \B2BKit\Documents\Document_Generator())->init();
		(new \B2BKit\REST\API_Controller())->init();
		(new \B2BKit\REST\Frontend_API_Controller())->init();
		(new \B2BKit\Frontend\Shortcodes())->init();
	}

	/**
	 * Initialize core plugin hooks.
	 */
	private function init_hooks() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_public_scripts' ) );
	}

	/**
	 * Enqueue admin scripts and styles.
	 */
	public function enqueue_admin_scripts( $hook ) {
		// Enqueue scripts specifically for our plugin pages later
	}

	/**
	 * Enqueue public scripts and styles.
	 */
	public function enqueue_public_scripts() {
		// Enqueue public scripts
	}
}
