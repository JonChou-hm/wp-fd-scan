<?php
/**
 * Onboarding checklist module.
 *
 * The backbone the WWS gamified onboarding checklist is built on. This module is pure shared
 * infrastructure: it loads the state store and the data contract (both plain services other parts
 * of the suite consume directly) and registers the `wwp/v1/onboarding` REST controller. The card UI
 * (#1033) lives in its own sub-issue; the behavior-triggered activation and completion emails (#1035)
 * are wired here through {@see WWP_Onboarding_Emails}, and the weekly telemetry snapshot (#1036)
 * through {@see WWP_Onboarding_Telemetry}.
 *
 * Scaffold for epic #1031.
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.3.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1032
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once WWP_INCLUDES_PATH . 'onboarding/class-wwp-onboarding-state.php';
require_once WWP_INCLUDES_PATH . 'onboarding/class-wwp-onboarding-data-contract.php';
require_once WWP_INCLUDES_PATH . 'onboarding/class-wwp-onboarding-wwp-section.php';
require_once WWP_INCLUDES_PATH . 'onboarding/class-wwp-onboarding-telemetry.php';
require_once WWP_INCLUDES_PATH . 'onboarding/emails/class-wwp-onboarding-emails.php';

if ( ! class_exists( 'WWP_Onboarding' ) ) {

    /**
     * Wires the onboarding backbone into WordPress.
     *
     * @since 2.3.0
     */
    class WWP_Onboarding {

        /**
         * Single main instance of WWP_Onboarding.
         *
         * @since 2.3.0
         * @access private
         * @var WWP_Onboarding|null
         */
        private static $_instance = null;

        /**
         * The onboarding state store.
         *
         * @since 2.3.0
         * @access public
         * @var WWP_Onboarding_State
         */
        public $state;

        /**
         * The onboarding data contract.
         *
         * @since 2.3.0
         * @access public
         * @var WWP_Onboarding_Data_Contract
         */
        public $data_contract;

        /**
         * WWP's own onboarding section provider.
         *
         * @since 2.3.0
         * @access public
         * @var WWP_Onboarding_WWP_Section
         */
        public $wwp_section;

        /**
         * The behavior-triggered onboarding emails coordinator.
         *
         * @since 2.3.0
         * @access public
         * @var WWP_Onboarding_Emails
         */
        public $emails;

        /**
         * The onboarding telemetry contributor.
         *
         * @since 2.3.0
         * @access public
         * @var WWP_Onboarding_Telemetry
         */
        public $telemetry;

        /**
         * The onboarding REST controller (available after rest_api_init).
         *
         * @since 2.3.0
         * @access public
         * @var WWP_REST_Onboarding_V1_Controller|null
         */
        public $rest_controller = null;

        /**
         * Constructor.
         *
         * @since 2.3.0
         * @access public
         *
         * @param array $dependencies Injected dependencies. Unused; kept for wiring consistency.
         */
        public function __construct( $dependencies = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
            $this->state         = WWP_Onboarding_State::instance();
            $this->data_contract = WWP_Onboarding_Data_Contract::instance();
            $this->wwp_section   = WWP_Onboarding_WWP_Section::instance();
            $this->telemetry     = WWP_Onboarding_Telemetry::instance();
            $this->emails        = WWP_Onboarding_Emails::instance();
        }

        /**
         * Ensure only one instance is loaded (Singleton Pattern).
         *
         * @since 2.3.0
         * @access public
         *
         * @param array $dependencies Injected dependencies.
         * @return WWP_Onboarding
         */
        public static function instance( $dependencies = array() ) {
            if ( ! self::$_instance instanceof self ) {
                self::$_instance = new self( $dependencies );
            }

            return self::$_instance;
        }

        /**
         * Register hooks.
         *
         * @since 2.3.0
         * @access public
         */
        public function run() {
            // Register WWP's own section against the shared data contract.
            $this->wwp_section->run();

            // Record onboarding transition timestamps for the weekly telemetry snapshot.
            $this->telemetry->run();

            // Register and drive the behavior-triggered activation/completion emails.
            $this->emails->run();

            // Load the controller during rest_api_init (priority 5) so WC_REST_Controller is
            // available; the controller then hooks register_routes at the default priority.
            add_action( 'rest_api_init', array( $this, 'register_rest_controller' ), 5 );

            // Register the "Things to do next" task on init (priority 20) so WooCommerce has already
            // built its default extended task list by the time we add to it.
            add_action( 'init', array( $this, 'register_wc_task' ), 20 );

            // Record which sections were already finished before the store first saw them, and check
            // again after any plugin activation or update, which can register a new section.
            add_action( 'init', array( $this, 'maybe_seed_celebration_baseline' ) );
            add_action( 'activated_plugin', array( $this, 'rearm_celebration_baseline' ) );
            add_action( 'upgrader_process_complete', array( $this, 'rearm_celebration_baseline' ), 10, 2 );
        }

        /**
         * Whether this request may record the onboarding baselines (the card's celebration baseline and
         * the emails' no-retroactive baseline): admin, WP-Cron and WP-CLI requests. Cron is included so
         * a background auto-update is baselined on the next cron run rather than at the next admin
         * login. Frontend requests skip it, so a store's page loads pay nothing.
         *
         * @since 2.3.1
         * @access public
         *
         * @return bool
         */
        public static function is_baseline_request() {
            return is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
        }

        /**
         * Mark every section that is already at 100% as celebrated the first time the baseline sees
         * it, so a store whose setup was done before it first saw the card (an upgrade, a fresh install
         * on a store with wholesale history, or a sibling plugin that adds its section later) gets no
         * congratulations for old work and the finished card stays hidden (#1084).
         *
         * Runs on the first admin, cron or WP-CLI request after an update or activation, rather than
         * on the first dashboard view, so a section that finishes later (typically the first wholesale
         * order arriving between visits) still plays its congratulations. A section that finishes in
         * the window before that request is baselined as old work. Once every registered section has
         * been checked this costs a single option read, until a plugin activation or update re-arms it.
         *
         * @since 2.3.1
         * @access public
         */
        public function maybe_seed_celebration_baseline() {
            if ( ! self::is_baseline_request() || ! $this->state->is_baseline_pending() ) {
                return;
            }

            $payload  = $this->data_contract->assemble();
            $sections = array();

            foreach ( $payload['sections'] as $section ) {
                $sections[ $section['plugin'] ] = $this->data_contract->section_is_complete( $section );
            }

            $this->state->seed_celebration_baseline( $sections );
        }

        /**
         * Re-arm the celebration baseline after a plugin is activated or updated, since that plugin may
         * now register a section. Any plugin counts, not only Wholesale Suite ones, because any plugin
         * can register against the contract. Theme, core and translation updates are ignored.
         *
         * @since 2.3.1
         * @access public
         *
         * @param string|WP_Upgrader $plugin_or_upgrader Activated plugin basename, or the upgrader instance.
         * @param array              $hook_extra         `upgrader_process_complete` details; empty on activation.
         */
        public function rearm_celebration_baseline( $plugin_or_upgrader = null, $hook_extra = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
            if ( isset( $hook_extra['type'] ) && 'plugin' !== $hook_extra['type'] ) {
                return;
            }

            $this->state->rearm_baseline();
        }

        /**
         * Register the Wholesale Prices entry in WooCommerce's "Things to do next" task list.
         *
         * No-op on WooCommerce versions that predate the OnboardingTasks feature (WWP supports
         * WooCommerce down to 4.0), and a quiet bail if the extended list is not registered, so an
         * unexpected WooCommerce build can never fatal the store.
         *
         * @since 2.3.0
         * @access public
         */
        public function register_wc_task() {
            if ( ! class_exists( 'Automattic\WooCommerce\Admin\Features\OnboardingTasks\TaskLists' ) ) {
                return;
            }

            // Load the Task subclass here rather than at plugin bootstrap: it extends WooCommerce's
            // OnboardingTasks Task base, which is only registered once the feature loads on `init`
            // (priority 4) — earlier than this callback (priority 20) but later than plugin load, so
            // requiring it at load time would skip the guarded class declaration for good.
            require_once WWP_INCLUDES_PATH . 'onboarding/class-wwp-onboarding-task.php';

            if ( ! class_exists( 'WWP_Onboarding_Task' ) ) {
                return;
            }

            $list = \Automattic\WooCommerce\Admin\Features\OnboardingTasks\TaskLists::get_list( 'extended' );

            if ( null === $list ) {
                return;
            }

            \Automattic\WooCommerce\Admin\Features\OnboardingTasks\TaskLists::add_task( 'extended', new WWP_Onboarding_Task( $list ) );
        }

        /**
         * Load and instantiate the onboarding REST controller.
         *
         * @since 2.3.0
         * @access public
         */
        public function register_rest_controller() {
            require_once WWP_INCLUDES_PATH . 'api/v1/class-wwp-rest-api-onboarding-v1-controller.php';

            $this->rest_controller = new WWP_REST_Onboarding_V1_Controller();
        }
    }
}
