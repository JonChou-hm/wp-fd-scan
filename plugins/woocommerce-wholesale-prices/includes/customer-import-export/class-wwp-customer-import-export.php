<?php
/**
 * Import/Export Wholesale Customers module.
 *
 * Shared infrastructure for the customer import and export: it loads the module's services and owns
 * every name the sub-issues share (post type, scheduled-task hooks, download actions, upload folder,
 * entry-point surfaces, count keys). Behaviour lives in the sub-issues, not here.
 *
 * Scaffold for epic #1104. Consumed by: preview (#1106), row processor (#1107), import job (#1108),
 * invitation email (#1109), export (#1110), Import & Export screen (#1111), entry points (#1112),
 * inbox note (#1113), uninstall cleanup (#1114) and release verification (#1115).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1105
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-hooks.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-permissions.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-job.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-storage.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-columns.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-csv.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-roles.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-row-processor.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-usage.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-screen.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-runner.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-invitation.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-export.php';
require_once WWP_INCLUDES_PATH . 'customer-import-export/class-wwp-customer-import-entry-points.php';

if ( ! class_exists( 'WWP_Customer_Import_Export' ) ) {

    /**
     * Wires the customer import/export module into WordPress.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Export {

        /**
         * Private post type that holds each import job; it doubles as the import log (FR9).
         *
         * @since 2.4.0
         */
        const POST_TYPE = 'wwp_customer_import';

        /**
         * Action Scheduler hook that processes one batch of rows (#1108).
         *
         * @since 2.4.0
         */
        const BATCH_HOOK = 'wwp_customer_import_batch';

        /**
         * Action Scheduler hook for the daily cleanup of old jobs and files (#1108).
         *
         * Scheduled as a recurring Action Scheduler action in {@see self::ACTION_GROUP}, not a
         * WP-Cron event, so uninstall (#1114) clears every import action with one call per group.
         *
         * @since 2.4.0
         */
        const CLEANUP_HOOK = 'wwp_customer_import_cleanup';

        /**
         * Action Scheduler group shared by every import action.
         *
         * @since 2.4.0
         */
        const ACTION_GROUP = 'wwp-customer-import';

        /**
         * WP-Cron hook for the one-shot "import your customers" inbox note check (#1113).
         *
         * @since 2.4.0
         */
        const NOTE_CRON_HOOK = 'wwp_wc_admin_note_import_customers';

        /**
         * `admin-post.php` action that streams the customer export (#1110).
         *
         * @since 2.4.0
         */
        const EXPORT_ACTION = 'wwp_customer_export';

        /**
         * `admin-post.php` action that downloads the import template (#1106).
         *
         * @since 2.4.0
         */
        const TEMPLATE_ACTION = 'wwp_customer_import_template';

        /**
         * `admin-post.php` action that downloads a job's failed-rows file (#1108).
         *
         * @since 2.4.0
         */
        const FAILED_ROWS_ACTION = 'wwp_customer_import_failed_rows';

        /**
         * Admin page slug of the Wholesale > Import & Export screen.
         *
         * @since 2.4.0
         */
        const PAGE_SLUG = 'wholesale-import-export';

        /**
         * WooCommerce email ID of the wholesale account invitation email (#1109).
         *
         * @since 2.4.0
         */
        const INVITATION_EMAIL_ID = 'wwp_wholesale_account_invitation';

        /**
         * Import source of a job started through the `import-wholesale-customers` ability.
         *
         * @since 2.4.0
         */
        const SURFACE_ABILITY = 'ability';

        /**
         * The entry points that can start an import, recorded as `source=<surface>` (FR1.6).
         *
         * @since 2.4.0
         */
        const SURFACES = array( 'onboarding', 'users', 'dashboard', 'roles', 'inbox', self::SURFACE_ABILITY );

        /**
         * The five per-job result counts (FR8.4, D8).
         *
         * @since 2.4.0
         */
        const COUNT_KEYS = array( 'created', 'updated', 'unchanged', 'skipped', 'failed' );

        /**
         * Single main instance of WWP_Customer_Import_Export.
         *
         * @since 2.4.0
         * @access private
         * @var WWP_Customer_Import_Export|null
         */
        private static $_instance = null;

        /**
         * The Import & Export admin screen.
         *
         * @since 2.4.0
         * @access public
         * @var WWP_Customer_Import_Screen
         */
        public $screen;

        /**
         * The usage counter.
         *
         * @since 2.4.0
         * @access public
         * @var WWP_Customer_Import_Usage
         */
        public $usage;

        /**
         * The template, parsing and preview.
         *
         * @since 2.4.0
         * @access public
         * @var WWP_Customer_Import
         */
        public $import;

        /**
         * The background import runner.
         *
         * @since 2.4.0
         * @access public
         * @var WWP_Customer_Import_Runner
         */
        public $runner;

        /**
         * The invitation email sender.
         *
         * @since 2.4.0
         * @access public
         * @var WWP_Customer_Import_Invitation
         */
        public $invitation;

        /**
         * The customer export.
         *
         * @since 2.4.0
         * @access public
         * @var WWP_Customer_Export
         */
        public $export;

        /**
         * The Users and Wholesale Roles entry points.
         *
         * @since 2.4.0
         * @access public
         * @var WWP_Customer_Import_Entry_Points
         */
        public $entry_points;

        /**
         * The customer import REST controller (available after rest_api_init).
         *
         * @since 2.4.0
         * @access public
         * @var WWP_REST_Customer_Import_V1_Controller|null
         */
        public $rest_controller = null;

        /**
         * Constructor.
         *
         * @since 2.4.0
         * @access public
         *
         * @param array $dependencies Injected dependencies. Unused; kept for wiring consistency.
         */
        public function __construct( $dependencies = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
            $this->screen       = WWP_Customer_Import_Screen::instance();
            $this->usage        = WWP_Customer_Import_Usage::instance();
            $this->import       = WWP_Customer_Import::instance();
            $this->runner       = WWP_Customer_Import_Runner::instance();
            $this->invitation   = WWP_Customer_Import_Invitation::instance();
            $this->export       = WWP_Customer_Export::instance();
            $this->entry_points = WWP_Customer_Import_Entry_Points::instance();
        }

        /**
         * Ensure only one instance is loaded (Singleton Pattern).
         *
         * @since 2.4.0
         * @access public
         *
         * @param array $dependencies Injected dependencies.
         * @return WWP_Customer_Import_Export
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
         * @since 2.4.0
         * @access public
         */
        public function run() {
            add_action( 'init', array( 'WWP_Customer_Import_Job', 'register_post_type' ) );

            $this->screen->run();
            $this->usage->run();
            $this->import->run();
            $this->runner->run();
            $this->invitation->run();
            $this->export->run();
            $this->entry_points->run();

            // Load the controller during rest_api_init (priority 5) so WC_REST_Controller is
            // available; the controller then hooks register_routes at the default priority.
            add_action( 'rest_api_init', array( $this, 'register_rest_controller' ), 5 );
        }

        /**
         * Keep a `source` value only when it names one of the entry points.
         *
         * @since 2.4.0
         * @access public
         *
         * @param mixed $source Value to check.
         * @return string One of {@see self::SURFACES}, or ''.
         */
        public static function sanitize_source( $source ) {
            return in_array( $source, self::SURFACES, true ) ? $source : '';
        }

        /**
         * Load and instantiate the customer import REST controller.
         *
         * @since 2.4.0
         * @access public
         */
        public function register_rest_controller() {
            require_once WWP_INCLUDES_PATH . 'api/v1/class-wwp-rest-api-customer-import-v1-controller.php';

            $this->rest_controller = new WWP_REST_Customer_Import_V1_Controller();
        }
    }
}
