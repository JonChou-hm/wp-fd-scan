<?php
namespace PISOL\AAOT\ADMIN;

// Load condition classes
use PISOL\AAOT\ADMIN\conditions\Order_Subtotal;
use PISOL\AAOT\ADMIN\conditions\Order_Total;
use PISOL\AAOT\ADMIN\conditions\Billing_Country;
use PISOL\AAOT\ADMIN\conditions\Shipping_Country;
use PISOL\AAOT\ADMIN\conditions\Product_Category;
use PISOL\AAOT\ADMIN\conditions\Product_Quantity;
use PISOL\AAOT\ADMIN\conditions\Product;
use PISOL\AAOT\ADMIN\conditions\Product_Tag; // Added new Product_Tag class
use PISOL\AAOT\ADMIN\conditions\Quantity;
use PISOL\AAOT\ADMIN\conditions\Weight;
use PISOL\AAOT\ADMIN\conditions\Shipping_Zone;
use PISOL\AAOT\ADMIN\conditions\User_Role; // Added new User_Role class
use PISOL\AAOT\ADMIN\conditions\User; // Added the new User condition class
use PISOL\AAOT\ADMIN\conditions\Backorder_Product; // Added new Backorder_Product condition class
use PISOL\AAOT\ADMIN\conditions\Product_Inventory; // Added new Product_Inventory condition class
use PISOL\AAOT\ADMIN\conditions\Payment_Method; // Added new Payment_Method condition class
use PISOL\AAOT\ADMIN\conditions\Order_Day;
use PISOL\AAOT\ADMIN\conditions\Order_Status;
use PISOL\AAOT\ADMIN\conditions\Shipping_Method; // Added new Shipping_Method condition class
use PISOL\AAOT\ADMIN\conditions\Product_Attribute; 
use PISOL\AAOT\ADMIN\conditions\Woo_Membership_Plan; 
use PISOL\AAOT\ADMIN\conditions\Woo_Subscription_Product; 
use PISOL\AAOT\ADMIN\conditions\Pro_Conditions; // PRO-locked condition stubs

use PISOL\AAOT\ADMIN\conditions\pidatetime\{
    Delivery_Type,
    Selected_Date,
    Selected_Time,
    Pickup_Location,
    Delivery_Days_Distance,
    Day
};

/**
 * Bootstrap for admin side functionality
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for bootstrapping admin functionality
 */
class Admin_Bootstrap {

    /**
     * The single instance of this class
     *
     * @var Admin_Bootstrap
     */
    private static $instance = null;

    /**
     * Main instance
     * 
     * Ensures only one instance is loaded or can be loaded.
     *
     * @return Admin_Bootstrap
     */
    public static function get_instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    public function __construct() {
        // Load dependent classes
        $this->load_dependencies();
    }

    /**
     * Load dependencies
     */
    private function load_dependencies() {

        Menu::get_instance(); // Load menu class

        new Tracker(
            'WooCommerce Order Tag',
            'auto-assign-order-tags-for-woocommerce/auto-assign-order-tags-for-woocommerce.php',
            PISOL_AAOT_VERSION
        );

        // Load admin classes
        Order_Tags::get_instance();
        Order_Tags_Meta_Box::get_instance();
        Promotion::get_instance();
        Warning::get_instance();
        Order_Tag_Actions::get_instance(); // Load order tag actions meta box
        Order_Table::get_instance();
        Order_Tags_Color::get_instance();
        Order_Filter::get_instance();
        Order_Tags_Columns::get_instance(); // Load custom columns for Order Tags post type
        Admin_Customer_Email::get_instance(); // Load email display functionality
        new Review('Order Tags for WooCommerce', 'auto-assign-order-tags-for-woocommerce');

        Email_Notification_Action::get_instance();
        Telegram_Notification_Action::get_instance(); // Load telegram notification action class
        Webhook_Action::get_instance(); // Load webhook notification action class

        Order_Tag_Bulk_Edit::get_instance(); // Load bulk edit class
        
        // Load condition classes
        new Order_Subtotal();
        new Order_Total();
        new Billing_Country();
        new Shipping_Country();
        new Product_Category();
        new Product_Quantity();
        new Product();
        new Product_Tag();
        new Quantity();
        new Weight();
        new Shipping_Zone();
        new User_Role();
        new User();
        new Backorder_Product();
        new Product_Inventory();
        new Payment_Method();
        new Order_Day();
        new Order_Status();
        /** PRO */
        new Shipping_Method();
        new Product_Attribute();
        new Pro_Conditions(); // total_spend, new_user, order_note, virtual_product_quantity (PRO locked)

        if(self::is_plugin_active('date-time-picker-pro') || self::is_plugin_active('date-time-picker-free')){
            new Delivery_Type();
            new Selected_Date();
            new Selected_Time();
            new Delivery_Days_Distance(); // Initialize the new Delivery_Days_Distance condition
            new Day(); // Initialize the new Day of Week condition
        }

        if(self::is_plugin_active('date-time-picker-pro')){
            new Pickup_Location();
        }

        if(self::is_plugin_active('woocommerce-memberships/woocommerce-memberships.php')){
            new Woo_Membership_Plan();
        }

        if(self::is_plugin_active('woocommerce-subscriptions/woocommerce-subscriptions.php')){
            new Woo_Subscription_Product();
        }
    }

    static function is_plugin_active($plugin) {
        include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
        switch($plugin){
                case 'date-time-picker-pro':
                    return is_plugin_active( 'pi-woocommerce-order-date-time-and-type-pro/pi-woocommerce-order-date-time-and-type-pro.php');
                break;
    
                case 'date-time-picker-free':
                    return is_plugin_active( 'pi-woocommerce-order-date-time-and-type/pi-woocommerce-order-date-time-and-type.php');
                break;

                case 'woocommerce-memberships/woocommerce-memberships.php':
                    return is_plugin_active( 'woocommerce-memberships/woocommerce-memberships.php');
                break;

                case 'woocommerce-subscriptions/woocommerce-subscriptions.php':
                    return is_plugin_active( 'woocommerce-subscriptions/woocommerce-subscriptions.php');
                break;
        }
        
        return false;

    }
}