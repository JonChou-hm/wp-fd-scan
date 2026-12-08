<?php
/**
 * The Wholesale > Import & Export admin screen.
 *
 * Registers the submenu page (only where the Wholesale menu exists, so it follows the menu's
 * dashboard-access rules; {@see WWP_Admin_Menu::sort_submenu()} sets its place), renders the Vue
 * app's mount point, loads the app with the data it needs, and builds links to the screen for the entry points. The screen is the Vue app in
 * `src/apps/customer-import-export/` (#1111).
 *
 * Scaffold for epic #1104. Consumed by: Import & Export screen (#1111), entry points (#1112) and
 * inbox note (#1113).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1105
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Screen' ) ) {

    /**
     * Admin page, app loading and screen links.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Screen {

        /**
         * Script handle of the Vue app.
         *
         * @since 2.4.0
         */
        const SCRIPT_HANDLE = 'wwp-customer-import-export-app-scripts';

        /**
         * ID of the element the Vue app mounts on.
         *
         * @since 2.4.0
         */
        const MOUNT_ID = 'wwp-customer-import-export';

        /**
         * `admin_menu` priority: after WWP has added the Wholesale menu (98).
         *
         * @since 2.4.0
         */
        const MENU_PRIORITY = 101;

        /**
         * Single main instance of WWP_Customer_Import_Screen.
         *
         * @since 2.4.0
         * @access private
         * @var WWP_Customer_Import_Screen|null
         */
        private static $_instance = null;

        /**
         * Ensure only one instance is loaded (Singleton Pattern).
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_Customer_Import_Screen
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
            add_action( 'admin_menu', array( $this, 'register_submenu_page' ), self::MENU_PRIORITY );
            add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        }

        /**
         * Add the Import & Export submenu page under Wholesale.
         *
         * {@see WWP_Admin_Menu::sort_submenu()} puts it in its place. The top-level Wholesale menu exists
         * only when {@see WWP_Admin_Menu::register_page()} passed its dashboard-access check, so the page
         * exists only for roles that can see that menu. Checking for the Orders item isn't enough: WWPP's
         * license lock re-adds it with no role check.
         *
         * @since 2.4.0
         * @access public
         */
        public function register_submenu_page() {
            global $admin_page_hooks;

            if ( empty( $admin_page_hooks['wholesale-suite'] ) ) {
                return;
            }

            add_submenu_page(
                'wholesale-suite',
                __( 'Import & Export', 'woocommerce-wholesale-prices' ),
                __( 'Import & Export', 'woocommerce-wholesale-prices' ),
                'manage_woocommerce',
                WWP_Customer_Import_Export::PAGE_SLUG,
                array( $this, 'render_page' )
            );
        }

        /**
         * Render the page wrapper, its screen-reader page heading and the Vue app's mount point.
         *
         * @since 2.4.0
         * @access public
         */
        public function render_page() {
            echo '<div class="wrap">';
            // Hidden: the screen shows no page title, as on the Wholesale dashboard, but screen readers still get a page heading.
            echo '<h1 class="screen-reader-text">' . esc_html__( 'Import & Export', 'woocommerce-wholesale-prices' ) . '</h1>';
            echo '<hr class="wp-header-end">';
            echo '<div id="' . esc_attr( self::MOUNT_ID ) . '"></div>';
            echo '</div>';
        }

        /**
         * Load the Vue app on the Import & Export page only.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $hook_suffix Current admin page's hook suffix.
         */
        public function enqueue_scripts( $hook_suffix ) {
            if ( ! str_contains( (string) $hook_suffix, 'page_' . WWP_Customer_Import_Export::PAGE_SLUG ) ) {
                return;
            }

            $app = new Vite_App(
                self::SCRIPT_HANDLE,
                'src/apps/customer-import-export/index.ts',
                array(
                    'wp-i18n',
                    'wp-url',
                    'wp-hooks',
                    'wp-html-entities',
                    'wp-date',
                    'lodash',
                    'jquery',
                ),
                $this->get_app_data()
            );

            $app->enqueue();
        }

        /**
         * Data the Vue app reads from `window.wwpObj`.
         *
         * The signed links are only sent to users who may follow them: the template link to importers,
         * the export link to exporters. `preselectedRole` and `source` come from the screen's URL, as
         * the entry points build it ({@see self::get_url()}).
         *
         * The wholesale roles and, for importers, the running import come with the page, so the screen
         * opens on the right step with no request first.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array{canImport:bool,canExport:bool,currentUserId:int,restUrl:string,wpNonce:string,invitationEmailEnabled:bool,templateUrl:string,exportUrl:string,usersUrl:string,emailSettingsUrl:string,lostPasswordLabel:string,preselectedRole:string,source:string,columns:array<int,array{key:string,label:string,description:string}>,roles:array<int,array{key:string,name:string}>,activeJob:array|null}
         */
        public function get_app_data() {
            $can_import = WWP_Customer_Import_Permissions::can_import();
            $can_export = WWP_Customer_Import_Permissions::can_export();

            return array(
                'canImport'              => $can_import,
                'canExport'              => $can_export,
                'currentUserId'          => get_current_user_id(),
                'restUrl'                => rest_url( 'wwp/v1/customer-import' ),
                'wpNonce'                => wp_create_nonce( 'wp_rest' ),
                'invitationEmailEnabled' => self::is_invitation_email_enabled(),
                'templateUrl'            => $can_import ? WWP_Customer_Import::get_template_url() : '',
                'exportUrl'              => $can_export ? WWP_Customer_Export::get_download_url() : '',
                'usersUrl'               => admin_url( 'users.php' ),
                'emailSettingsUrl'       => self::get_invitation_email_settings_url(),
                // Core's own string, so the results screen names the login page's link exactly as it reads.
                'lostPasswordLabel'      => __( 'Lost your password?' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
                'preselectedRole'        => self::get_preselected_role(),
                'source'                 => self::get_requested_source(),
                'columns'                => self::get_column_help(),
                'roles'                  => self::get_roles(),
                'activeJob'              => $can_import ? self::get_active_job_data() : null,
            );
        }

        /**
         * The registered wholesale roles, in registration order, for the role pickers.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array<int,array{key:string,name:string}>
         */
        public static function get_roles() {
            $roles = array();

            foreach ( (array) WWP_Wholesale_Roles::getInstance()->getAllRegisteredWholesaleRoles() as $key => $role ) {
                $roles[] = array(
                    'key'  => (string) $key,
                    'name' => is_array( $role ) && ! empty( $role['roleName'] ) ? (string) $role['roleName'] : (string) $key,
                );
            }

            return $roles;
        }

        /**
         * The running import as the progress route returns it, or null when none is running.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array|null
         */
        public static function get_active_job_data() {
            $job = WWP_Customer_Import_Runner::get_active_job();

            if ( null === $job ) {
                return null;
            }

            $data                    = $job->to_array();
            $data['failed_rows_url'] = WWP_Customer_Import_Runner::get_failed_rows_url( $job );

            return $data;
        }

        /**
         * Link to the invitation email's settings in WooCommerce > Settings > Emails.
         *
         * WooCommerce names an email's settings section after its class, in lowercase.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public static function get_invitation_email_settings_url() {
            return add_query_arg(
                array(
                    'page'    => 'wc-settings',
                    'tab'     => 'email',
                    'section' => strtolower( WWP_Email_Wholesale_Account_Invitation::class ),
                ),
                admin_url( 'admin.php' )
            );
        }

        /**
         * The wholesale role a role link asked to preselect, or '' when there is none or it isn't a
         * registered wholesale role.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string Registered wholesale role key, or ''.
         */
        public static function get_preselected_role() {
            // Read-only: the value only preselects a field, and is checked against the registered roles.
            $role = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

            return '' === $role ? '' : WWP_Customer_Import_Roles::resolve_role( $role );
        }

        /**
         * The entry point a link to the screen named, one of {@see WWP_Customer_Import_Export::SURFACES},
         * or ''. The app sends it with the preview request.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public static function get_requested_source() {
            // Read-only: the value is only passed back with the preview request, which checks it again.
            $source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

            return WWP_Customer_Import_Export::sanitize_source( $source );
        }

        /**
         * The import columns for the screen's column help (FR2.4), add-on columns included, in template order.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array<int,array{key:string,label:string,description:string}>
         */
        public static function get_column_help() {
            $help = array();

            foreach ( WWP_Customer_Import_Columns::get_import_columns() as $key => $column ) {
                $help[] = array(
                    'key'         => (string) $key,
                    'label'       => $column['label'],
                    'description' => $column['description'],
                );
            }

            return $help;
        }

        /**
         * URL of the Import & Export screen.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $source Entry point opening the screen, one of
         *                       {@see WWP_Customer_Import_Export::SURFACES}; anything else is dropped.
         * @param string $role   Wholesale role to preselect as the default role. Optional.
         * @return string
         */
        public static function get_url( $source = '', $role = '' ) {
            $args = array( 'page' => WWP_Customer_Import_Export::PAGE_SLUG );

            $source = WWP_Customer_Import_Export::sanitize_source( $source );

            if ( '' !== $source ) {
                $args['source'] = $source;
            }

            $role = sanitize_key( $role );

            if ( '' !== $role ) {
                $args['role'] = $role;
            }

            return add_query_arg( $args, admin_url( 'admin.php' ) );
        }

        /**
         * Whether the wholesale account invitation email is turned on in WooCommerce > Settings > Emails.
         *
         * The email ships enabled (D3), so it counts as on until the store owner saves it as off.
         *
         * @since 2.4.0
         * @access public
         *
         * @return bool
         */
        public static function is_invitation_email_enabled() {
            $settings = get_option( 'woocommerce_' . WWP_Customer_Import_Export::INVITATION_EMAIL_ID . '_settings', array() );

            return ! is_array( $settings ) || ! isset( $settings['enabled'] ) || 'no' !== $settings['enabled'];
        }
    }
}
