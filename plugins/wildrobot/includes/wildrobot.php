<?php

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://wildrobot.no
 * @since      1.0.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 * @author     Robertosnap <robin@wildrobot.no>
 */
class Wildrobot
{
    /**
     * The loader that's responsible for maintaining and registering all hooks that power
     * the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      Wildrobot_Loader    $loader    Maintains and registers all hooks for the plugin.
     */
    protected $loader;

    /**
     * The unique identifier of this plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $plugin_name    The string used to uniquely identify this plugin.
     */
    protected $plugin_name;

    /**
     * The current version of the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $version    The current version of the plugin.
     */
    protected $version;

    /**
     * Define the core functionality of the plugin.
     *
     * Set the plugin name and the plugin version that can be used throughout the plugin.
     * Load the dependencies, define the locale, and set the hooks for the admin area and
     * the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function __construct()
    {
        if (defined("WILDROBOT_VERSION")) {
            $this->version = WILDROBOT_VERSION;
        } else {
            $this->version = "1.0.0";
        }
        $this->plugin_name = "wildrobot";

        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_public_hooks();
    }

    /**
     * Load the required dependencies for this plugin.
     *
     * Include the following files that make up the plugin:
     *
     * - Wildrobot_Loader. Orchestrates the hooks of the plugin.
     * - Wildrobot_Admin. Defines all hooks for the admin area.
     * - Wildrobot_Public. Defines all hooks for the public side of the site.
     *
     * Create an instance of the loader which will be used to register the hooks
     * with WordPress.
     *
     * @since    1.0.0
     * @access   private
     */
    private function load_dependencies()
    {
        /**
         * The class responsible for orchestrating the actions and filters of the
         * core plugin.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . "includes/loader.php";

        /**
         * The class responsible for defining all actions that occur in the admin area.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . "includes/admin.php";

        /**
         * The class responsible for defining all actions that occur in the public-facing
         * side of the site.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . "includes/public.php";

        /**
         * Block checkout (WooCommerce Blocks / Store API) integration.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/block-checkout.php";

        /**
         * Chosen pickup point on the order-received page and in emails.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/order-pickup-point-display.php";

        /**
         * Last backend failure + the admin notice that surfaces it.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/backend-status.php";

        /**
         * Svelte asset loader utility.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/svelte-assets.php";

        /**
         * WooCommerce price display settings for the Svelte apps.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/price-format.php";

        /**
         * Profrakt senders: display-only sender list, no credentials or contact details.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/profrakt-senders.php";

        /**
         * Admin page (WooCommerce submenu).
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/admin-page.php";

        /**
         * WooCommerce settings tab.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/wc-settings-tab.php";

        /**
         * Order list column.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/order-list.php";

        /**
         * Order details page.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/order-details.php";

        /**
         * Shipping method template definitions.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/shipping-templates.php";

        /**
         * Cached, batched carrier price estimates for checkout rates.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/price-estimates.php";

        /**
         * The class responsible for the freight shipping method.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/shipping-method.php";

        /**
         * Utility classes for the plugin.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . "includes/utils.php";

        /**
         * Report of shippable products without a weight (settings page).
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/weightless-products.php";

        /**
         * REST API endpoints.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/rest-api.php";

        /**
         * The class responsible for handling pickup points from different carriers.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/pickup-points.php";

        /**
         * Product cost price fields and external plugin integration.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/product-cost-price.php";

        /**
         * Consignment payload builder for Profrakt.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/consignment.php";

        /**
         * Cost estimates for the order override drawer.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/cost-estimates.php";

        /**
         * Order automation rules (auto-send consignment on status change).
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/order-automation.php";

        /**
         * Bulk label printing for the order list.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/bulk-labels.php";

        /**
         * Bulk shipment (consignment) creation for the order list.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/bulk-consignments.php";

        /**
         * Stripe billing — proxies to backend /api/v1/billing/*.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/billing.php";

        /**
         * Migration from legacy wildrobot-logistra plugin.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/migration.php";

        /**
         * Return address normalisation and validation.
         */
        require_once plugin_dir_path(dirname(__FILE__)) .
            "includes/return-address.php";

        $this->loader = new Wildrobot_Loader();
    }

    /**
     * Register all of the hooks related to the admin area functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_admin_hooks()
    {
        // Core admin (WooCommerce check, global styles/scripts)
        $plugin_admin = new Wildrobot_Admin(
            $this->get_plugin_name(),
            $this->get_version(),
        );

        // Sender list stored by older versions still carries the Profrakt key: scrub it once
        $profrakt_senders = new Wildrobot_Profrakt_Senders();
        $this->loader->add_action("admin_init", $profrakt_senders, "scrub_stored");

        // Admin page (WooCommerce → Wildrobot submenu)
        $admin_page = new Wildrobot_Admin_Page();
        $this->loader->add_action("admin_menu", $admin_page, "add_menu");
        $this->loader->add_action(
            "admin_enqueue_scripts",
            $admin_page,
            "enqueue_assets",
        );

        // Settings tab (WooCommerce → Settings → Wildrobot)
        $wc_settings_tab = new Wildrobot_WC_Settings_Tab();
        $this->loader->add_filter(
            "woocommerce_settings_tabs_array",
            $wc_settings_tab,
            "add_settings_tab",
            50,
        );
        $this->loader->add_action(
            "woocommerce_settings_" . Wildrobot_WC_Settings_Tab::TAB_ID,
            $wc_settings_tab,
            "render_settings_tab",
        );

        // Order list column
        $order_list = new Wildrobot_Order_List();
        $this->loader->add_filter(
            "woocommerce_shop_order_list_table_columns",
            $order_list,
            "add_column",
        );
        $this->loader->add_action(
            "woocommerce_shop_order_list_table_custom_column",
            $order_list,
            "render_column",
            10,
            2,
        );
        $this->loader->add_action(
            "admin_enqueue_scripts",
            $order_list,
            "enqueue_assets",
        );

        // Order list column (legacy post-type orders, non-HPOS)
        $this->loader->add_filter(
            "manage_edit-shop_order_columns",
            $order_list,
            "add_column",
        );
        $this->loader->add_action(
            "manage_shop_order_posts_custom_column",
            $order_list,
            "render_column",
            10,
            2,
        );

        // Order details page
        $order_details = new Wildrobot_Order_Details();
        $this->loader->add_action(
            "woocommerce_admin_order_data_after_shipping_address",
            $order_details,
            "display_pickup_point",
        );
        $this->loader->add_action(
            "add_meta_boxes",
            $order_details,
            "register_meta_box",
        );
        $this->loader->add_action(
            "admin_enqueue_scripts",
            $order_details,
            "enqueue_assets",
        );

        // Product cost price
        $product_cost_price = new Wildrobot_Product_Cost_Price();
        $this->loader->add_action(
            "woocommerce_product_options_pricing",
            $product_cost_price,
            "add_cost_price_field",
        );
        $this->loader->add_action(
            "woocommerce_product_options_advanced",
            $product_cost_price,
            "add_cost_price_field_grouped",
        );
        $this->loader->add_action(
            "woocommerce_product_after_variable_attributes",
            $product_cost_price,
            "add_variation_cost_price",
            10,
            3,
        );
        $this->loader->add_action(
            "woocommerce_process_product_meta",
            $product_cost_price,
            "save_cost_price",
        );
        $this->loader->add_action(
            "woocommerce_save_product_variation",
            $product_cost_price,
            "save_variation_cost_price",
            10,
            2,
        );

        // Bulk label download
        $bulk_labels = new Wildrobot_Bulk_Labels();
        // HPOS order list bulk action
        $this->loader->add_filter(
            "bulk_actions-woocommerce_page_wc-orders",
            $bulk_labels,
            "add_bulk_action",
        );
        $this->loader->add_filter(
            "handle_bulk_actions-woocommerce_page_wc-orders",
            $bulk_labels,
            "handle_bulk_action",
            10,
            3,
        );
        // Legacy post-based order list bulk action
        $this->loader->add_filter(
            "bulk_actions-edit-shop_order",
            $bulk_labels,
            "add_bulk_action",
        );
        $this->loader->add_filter(
            "handle_bulk_actions-edit-shop_order",
            $bulk_labels,
            "handle_bulk_action",
            10,
            3,
        );
        $this->loader->add_action("admin_init", $bulk_labels, "maybe_download_labels");
        $this->loader->add_action("admin_notices", $bulk_labels, "show_admin_notice");

        // Bulk shipment creation
        $bulk_consignments = new Wildrobot_Bulk_Consignments();
        // HPOS order list bulk action
        $this->loader->add_filter(
            "bulk_actions-woocommerce_page_wc-orders",
            $bulk_consignments,
            "add_bulk_action",
        );
        $this->loader->add_filter(
            "handle_bulk_actions-woocommerce_page_wc-orders",
            $bulk_consignments,
            "handle_bulk_action",
            10,
            3,
        );
        // Legacy post-based order list bulk action
        $this->loader->add_filter(
            "bulk_actions-edit-shop_order",
            $bulk_consignments,
            "add_bulk_action",
        );
        $this->loader->add_filter(
            "handle_bulk_actions-edit-shop_order",
            $bulk_consignments,
            "handle_bulk_action",
            10,
            3,
        );
        $this->loader->add_action("admin_notices", $bulk_consignments, "show_admin_notice");

        // REST API
        $rest_api = new Wildrobot_REST_API();
        $this->loader->add_action(
            "rest_api_init",
            $rest_api,
            "register_routes",
        );

        // Order automation: a matching status change queues a background
        // send (Action Scheduler); failures are noted on the order and
        // listed in an admin notice.
        $order_automation = new Wildrobot_Order_Automation();
        $this->loader->add_action(
            "woocommerce_order_status_changed",
            $order_automation,
            "maybe_auto_send",
            10,
            4,
        );
        $this->loader->add_action(
            Wildrobot_Order_Automation::SEND_ACTION,
            $order_automation,
            "send_for_order",
            10,
            2,
        );
        $this->loader->add_action("admin_init", $order_automation, "maybe_dismiss_failures");
        $this->loader->add_action("admin_notices", $order_automation, "render_admin_notice");

        // Persistent notice for the last backend failure (pickup lookups
        // blocked by quota/subscription, key rejected, backend down).
        // Registers its own admin_notices hook.
        new Wildrobot_Backend_Status();

        // Billing REST endpoints
        $billing = new Wildrobot_Billing();
        $this->loader->add_action(
            "rest_api_init",
            $billing,
            "register_routes",
        );

        // Legacy plugin migration: REST endpoints + admin notice.
        // Conditional render is inside Wildrobot_Migration::render_notice
        // so the hook stays cheap when there's nothing to do.
        $migration = new Wildrobot_Migration();
        $this->loader->add_action(
            "rest_api_init",
            $migration,
            "register_routes",
        );
        $this->loader->add_action(
            "admin_notices",
            $migration,
            "render_notice",
        );
    }

    /**
     * Register all of the hooks related to the public-facing functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_public_hooks()
    {
        // Wildrobot_Public registers its own hooks in the constructor
        $plugin_public = new Wildrobot_Public(
            $this->get_plugin_name(),
            $this->get_version(),
        );

        // Block checkout (Store API) validation + order meta saving
        new Wildrobot_Block_Checkout($plugin_public);

        // Chosen pickup point on the order-received page, in My Account and
        // in order emails (the emails also fire from wp-admin, e.g. resend).
        $pickup_point_display = new Wildrobot_Order_Pickup_Point_Display();
        $this->loader->add_action(
            "woocommerce_order_details_after_order_table",
            $pickup_point_display,
            "render_order_details",
        );
        $this->loader->add_action(
            "woocommerce_email_after_order_table",
            $pickup_point_display,
            "render_email",
            10,
            3,
        );

        // Register WooCommerce shipping method if WooCommerce is active
        if (class_exists("WooCommerce")) {
            // This adds our shipping method to the list of available shipping methods
            $this->loader->add_filter(
                "woocommerce_shipping_methods",
                $this,
                "add_wildrobot_shipping_method",
            );
        }
    }

    /**
     * Add Wildrobot Freight shipping method to WooCommerce
     *
     * @param array $methods Array of registered shipping methods
     * @return array Modified array of shipping methods
     */
    public function add_wildrobot_shipping_method($methods)
    {
        $methods["wildrobot_freight"] = "Wildrobot_Shipping_Method";
        return $methods;
    }

    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @since    1.0.0
     */
    public function run()
    {
        $this->loader->run();
    }

    /**
     * The name of the plugin used to uniquely identify it within the context of
     * WordPress and to define internationalization functionality.
     *
     * @since     1.0.0
     * @return    string    The name of the plugin.
     */
    public function get_plugin_name()
    {
        return $this->plugin_name;
    }

    /**
     * The reference to the class that orchestrates the hooks with the plugin.
     *
     * @since     1.0.0
     * @return    Wildrobot_Loader    Orchestrates the hooks of the plugin.
     */
    public function get_loader()
    {
        return $this->loader;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @since     1.0.0
     * @return    string    The version number of the plugin.
     */
    public function get_version()
    {
        return $this->version;
    }
}
