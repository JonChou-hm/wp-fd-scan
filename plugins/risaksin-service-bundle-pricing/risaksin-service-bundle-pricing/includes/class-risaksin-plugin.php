<?php
/**
 * Main plugin class - wires up all components.
 *
 * @package RisaksinServiceBundlePricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class RISAKSIN_Plugin
 *
 * Singleton that owns the service-groups registry, rules engine, and cart handler.
 */
final class RISAKSIN_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var RISAKSIN_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Service groups config (service-group slug => definition).
	 *
	 * @var array
	 */
	private $service_groups = array();

	/**
	 * Discount rules config.
	 *
	 * @var array
	 */
	private $rules = array();

	/**
	 * Rules engine.
	 *
	 * @var RISAKSIN_Rules_Engine|null
	 */
	private $rules_engine = null;

	/**
	 * Cart handler.
	 *
	 * @var RISAKSIN_Cart_Handler|null
	 */
	private $cart_handler = null;

	/**
	 * Whether the groups and discounts have been loaded.
	 *
	 * @var bool
	 */
	private $config_loaded = false;

	/**
	 * Last rule that was applied - useful for debugging / admin page.
	 *
	 * @var array|null
	 */
	private $last_applied_rule = null;

	/**
	 * Get singleton.
	 *
	 * @return RISAKSIN_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {}

	/**
	 * Initialize the plugin.
	 */
	public function init() {
		$this->cart_handler = new RISAKSIN_Cart_Handler( $this );
		$this->cart_handler->register_hooks();

		if ( is_admin() ) {
			$admin = new RISAKSIN_Admin( $this );
			$admin->register_hooks();
		}

		// Saved or deleted groups and discounts apply straight away, even later in the same request.
		foreach ( array( RISAKSIN_Store::GROUPS_OPTION, RISAKSIN_Store::RULES_OPTION ) as $option ) {
			add_action( 'add_option_' . $option, array( $this, 'reload_config' ) );
			add_action( 'update_option_' . $option, array( $this, 'reload_config' ) );
			add_action( 'delete_option_' . $option, array( $this, 'reload_config' ) );
		}
	}

	/**
	 * Forget the loaded groups and discounts, so the next use reads them again.
	 */
	public function reload_config() {
		$this->config_loaded = false;
	}

	/**
	 * Load the service groups and discounts saved in the admin, and expose
	 * them through filters so developers can change them from code.
	 *
	 * This runs the first time they are needed (when the cart is loaded or an
	 * admin screen uses them), after the theme has loaded, so filters added in
	 * a theme's functions.php apply too.
	 */
	private function load_config() {
		if ( $this->config_loaded ) {
			return;
		}
		$this->config_loaded = true;

		/**
		 * Filter the service groups.
		 *
		 * @since 0.1.0
		 *
		 * @param array $service_groups Service groups keyed by slug. Each has a label,
		 *                              category_ids (int[]) and products (int[]).
		 *                              A categories key with category slugs also works.
		 */
		$this->service_groups = (array) apply_filters( 'risaksin_service_groups', RISAKSIN_Store::get_groups() );

		/**
		 * Filter the discount rules.
		 *
		 * @since 0.1.0
		 *
		 * @param array $rules List of discount rules. See docs/RULES.md for the shape.
		 */
		$this->rules = (array) apply_filters( 'risaksin_discount_rules', RISAKSIN_Store::get_rules() );

		$this->rules_engine = new RISAKSIN_Rules_Engine( $this->service_groups, $this->rules );
	}

	/**
	 * Service groups, after the risaksin_service_groups filter.
	 *
	 * @return array
	 */
	public function get_service_groups() {
		$this->load_config();
		return $this->service_groups;
	}

	/**
	 * Discount rules, after the risaksin_discount_rules filter.
	 *
	 * @return array
	 */
	public function get_rules() {
		$this->load_config();
		return $this->rules;
	}

	/**
	 * Rules engine built from the groups and discounts.
	 *
	 * @return RISAKSIN_Rules_Engine
	 */
	public function get_rules_engine() {
		$this->load_config();
		return $this->rules_engine;
	}

	/**
	 * Record the most recently applied rule (for debugging / admin display).
	 *
	 * @param array|null $rule The winning rule, or null if no rule matched.
	 */
	public function set_last_applied_rule( $rule ) {
		$this->last_applied_rule = $rule;
	}

	/**
	 * The rule applied in the last cart calculation of this request.
	 *
	 * @return array|null
	 */
	public function get_last_applied_rule() {
		return $this->last_applied_rule;
	}
}
