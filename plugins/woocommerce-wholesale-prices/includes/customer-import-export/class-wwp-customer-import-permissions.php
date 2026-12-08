<?php
/**
 * Who can import and who can export wholesale customers.
 *
 * Import needs both `manage_woocommerce` and `create_users` (D1), so administrators can import and
 * shop managers cannot. Export needs `manage_woocommerce` plus the same check the "list wholesale
 * customers" ability uses, so shop managers can still export. The import routes, downloads and the
 * screen check these through here.
 *
 * Scaffold for epic #1104. Consumed by: preview (#1106), import job (#1108), export (#1110) and
 * Import & Export screen (#1111).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1105
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Permissions' ) ) {

    /**
     * Capability checks for the customer import and export.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Permissions {

        /**
         * Whether the current user can import wholesale customers (D1).
         *
         * @since 2.4.0
         * @access public
         *
         * @return bool
         */
        public static function can_import() {
            return current_user_can( 'manage_woocommerce' ) && current_user_can( 'create_users' );
        }

        /**
         * Whether the current user can export wholesale customers.
         *
         * Reuses WWP_Abilities::can_list_wholesale_customers(), which already handles the
         * Multisite case, because an export returns the same customer details that ability does.
         *
         * @since 2.4.0
         * @access public
         *
         * @return bool
         */
        public static function can_export() {
            return current_user_can( 'manage_woocommerce' ) && WWP_Abilities::instance()->can_list_wholesale_customers();
        }
    }
}
