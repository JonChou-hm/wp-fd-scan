<?php
/**
 * Import entry points on the WordPress Users screen and the Wholesale Roles screen.
 *
 * Neither screen has a PHP hook for its title buttons or the roles table's row actions, so a small
 * script adds them: an "Import wholesale customers" button beside Add New User, and an "Import
 * customers into this role" row action on each wholesale role. Both are loaded only for users who can
 * create users. The onboarding step and the dashboard prompt live with the onboarding section and the
 * dashboard.
 *
 * Part of epic #1104: entry points (#1112).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1112
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Entry_Points' ) ) {

    /**
     * Adds the Users button and the Wholesale Roles row action.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Entry_Points {

        /**
         * Script handle of the entry points script.
         *
         * @since 2.4.0
         */
        const SCRIPT_HANDLE = 'wwp-customer-import-entry-points';

        /**
         * Name of the script's data object on `window`.
         *
         * @since 2.4.0
         */
        const SCRIPT_OBJECT = 'wwpCustomerImportEntryPoints';

        /**
         * Hook suffix of the Users screen.
         *
         * @since 2.4.0
         */
        const USERS_HOOK_SUFFIX = 'users.php';

        /**
         * Single main instance of WWP_Customer_Import_Entry_Points.
         *
         * @since 2.4.0
         * @access private
         * @var WWP_Customer_Import_Entry_Points|null
         */
        private static $_instance = null;

        /**
         * Ensure only one instance is loaded (Singleton Pattern).
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_Customer_Import_Entry_Points
         */
        public static function instance() {
            if ( ! self::$_instance instanceof self ) {
                self::$_instance = new self();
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
            add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        }

        /**
         * Load the entry points script on the Users and Wholesale Roles screens, for users who can
         * import ({@see WWP_Customer_Import_Permissions::can_import()}).
         *
         * The Wholesale Roles screen's hook suffix starts with the translated Wholesale menu title, so
         * only its end is compared.
         *
         * The network Users screen shares the `users.php` suffix but lists network users, so it's
         * skipped.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $hook_suffix Current admin page's hook suffix.
         */
        public function enqueue_scripts( $hook_suffix ) {
            if ( ! WWP_Customer_Import_Permissions::can_import() || is_network_admin() ) {
                return;
            }

            $hook_suffix = (string) $hook_suffix;

            if ( self::USERS_HOOK_SUFFIX === $hook_suffix ) {
                $data = array(
                    'usersButton' => array(
                        'label' => __( 'Import wholesale customers', 'woocommerce-wholesale-prices' ),
                        'url'   => WWP_Customer_Import_Screen::get_url( 'users' ),
                    ),
                );
            } elseif ( str_ends_with( $hook_suffix, 'page_' . WWP_Wholesale_Roles_Admin_Page::PAGE_SLUG ) ) {
                $data = array(
                    'roleLinks' => array(
                        'label' => __( 'Import customers into this role', 'woocommerce-wholesale-prices' ),
                        'urls'  => $this->get_role_urls(),
                    ),
                );
            } else {
                return;
            }

            wp_enqueue_script(
                self::SCRIPT_HANDLE,
                WWP_JS_URL . 'app/customer-import-entry-points.js',
                array(),
                WooCommerceWholeSalePrices::VERSION,
                true
            );
            wp_localize_script( self::SCRIPT_HANDLE, self::SCRIPT_OBJECT, $data );
        }

        /**
         * Import link for each registered wholesale role, keyed by role key.
         *
         * Keyed like the roles table's row IDs, so a row WWPP adds without a reload gets no link until
         * the page is reloaded.
         *
         * @since 2.4.0
         * @access private
         *
         * @return array<string,string>
         */
        private function get_role_urls() {
            $urls = array();

            foreach ( array_keys( (array) WWP_Wholesale_Roles::getInstance()->getAllRegisteredWholesaleRoles() ) as $role_key ) {
                $urls[ $role_key ] = WWP_Customer_Import_Screen::get_url( 'roles', $role_key );
            }

            return $urls;
        }
    }
}
