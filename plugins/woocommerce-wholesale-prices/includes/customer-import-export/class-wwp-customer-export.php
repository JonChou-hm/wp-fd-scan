<?php
/**
 * Wholesale customer export (FR10).
 *
 * Streams every wholesale customer, or those in the chosen wholesale roles, to the browser as a CSV
 * in the import template's format, so the file can be re-imported unchanged (FR10.3, FR10.4). The
 * file is written straight to the response, so nothing is left on the server, and every cell is
 * formula-escaped so it is safe to open in Excel.
 *
 * Download link: `admin-post.php?action=wwp_customer_export&_wpnonce=…`, plus `roles[]=<role key>`
 * for each chosen role. Without `roles`, every wholesale role is exported. Build it with
 * {@see WWP_Customer_Export::get_download_url()}.
 *
 * Implements #1110 for epic #1104.
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1110
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Export' ) ) {

    /**
     * Streams the wholesale customer export.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Export {

        /**
         * Users read per query. Each page is dropped from the request cache once written, so memory stays flat.
         *
         * @since 2.4.0
         */
        const PAGE_SIZE = 500;

        /**
         * Start of the downloaded file's name; the site's current date follows it.
         *
         * @since 2.4.0
         */
        const FILE_NAME_PREFIX = 'wholesale-customers-';

        /**
         * Query argument that holds the chosen role keys.
         *
         * @since 2.4.0
         */
        const ROLES_ARG = 'roles';

        /**
         * Single main instance of WWP_Customer_Export.
         *
         * @since 2.4.0
         * @access private
         * @var WWP_Customer_Export|null
         */
        private static $_instance = null;

        /**
         * Ensure only one instance is loaded (Singleton Pattern).
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_Customer_Export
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
            add_action( 'admin_post_' . WWP_Customer_Import_Export::EXPORT_ACTION, array( $this, 'download' ) );
        }

        /**
         * Signed link that downloads the export.
         *
         * Not HTML-escaped (unlike `wp_nonce_url()`), so it works as-is in JavaScript; escape it
         * with `esc_url()` before printing it in HTML.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string[] $roles Wholesale role keys to export. Empty exports every wholesale role.
         * @return string
         */
        public static function get_download_url( $roles = array() ) {
            $args = array( 'action' => WWP_Customer_Import_Export::EXPORT_ACTION );

            if ( ! empty( $roles ) ) {
                $args[ self::ROLES_ARG ] = array_values( (array) $roles );
            }

            $args['_wpnonce'] = wp_create_nonce( WWP_Customer_Import_Export::EXPORT_ACTION );

            return add_query_arg( $args, admin_url( 'admin-post.php' ) );
        }

        /**
         * Send the export as a download. Needs the link's nonce and the export capability.
         *
         * @since 2.4.0
         * @access public
         */
        public function download() {
            $this->check_download_permission();

            // The nonce was verified by check_download_permission().
            $requested = isset( $_GET[ self::ROLES_ARG ] ) ? wc_clean( wp_unslash( (array) $_GET[ self::ROLES_ARG ] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

            wc_set_time_limit( 0 );
            nocache_headers();
            header( 'Content-Type: text/csv; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename=' . self::FILE_NAME_PREFIX . wp_date( 'Y-m-d' ) . '.csv' );

            $handle = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

            $this->write( $handle, self::get_roles( $requested ) );

            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            exit;
        }

        /**
         * Stop the request unless it carries the export nonce and the user can export (D1).
         *
         * @since 2.4.0
         * @access public
         */
        public function check_download_permission() {
            check_admin_referer( WWP_Customer_Import_Export::EXPORT_ACTION );

            if ( ! WWP_Customer_Import_Permissions::can_export() ) {
                wp_die(
                    esc_html__( 'You are not allowed to export wholesale customers.', 'woocommerce-wholesale-prices' ),
                    '',
                    array( 'response' => 403 )
                );
            }
        }

        /**
         * The wholesale roles to export: the requested ones that are wholesale roles, or every
         * wholesale role when none were requested.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string[] $requested Requested role keys.
         * @return string[]
         */
        public static function get_roles( $requested = array() ) {
            $wholesale_roles = array_keys( (array) WWP_Wholesale_Roles::getInstance()->getAllRegisteredWholesaleRoles() );
            $requested       = array_filter( array_map( 'sanitize_key', (array) $requested ) );

            if ( empty( $requested ) ) {
                return $wholesale_roles;
            }

            return array_values( array_intersect( $wholesale_roles, $requested ) );
        }

        /**
         * Write the export to an open stream: a UTF-8 BOM, the export columns' keys, then one row per
         * customer. Counts the export run (S10).
         *
         * With no roles only the header row is written: an empty `role__in` would match every user.
         *
         * @since 2.4.0
         * @access public
         *
         * @param resource $handle Writable stream, such as `php://output`.
         * @param string[] $roles  Wholesale role keys to export, from {@see self::get_roles()}.
         */
        public function write( $handle, $roles ) {
            $keys = array_keys( WWP_Customer_Import_Columns::get_export_columns() );

            fwrite( $handle, WWP_Customer_Import_CSV::BOM ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            WWP_Customer_Import_CSV::put_row( $handle, $keys );

            if ( ! empty( $roles ) ) {
                $this->write_rows( $handle, $keys, $roles );
            }

            WWP_Customer_Import_Usage::increment( WWP_Customer_Import_Usage::EXPORT_RUNS );
        }

        /**
         * Write one row per customer in the given roles, a page of users at a time.
         *
         * @since 2.4.0
         * @access private
         *
         * @param resource $handle Writable stream.
         * @param string[] $keys   Export column keys, in order.
         * @param string[] $roles  Wholesale role keys to export.
         */
        private function write_rows( $handle, $keys, $roles ) {
            $args = self::get_query_args( $roles );

            $args['fields'] = 'ID';
            $per_page       = isset( $args['number'] ) ? (int) $args['number'] : 0;
            $page           = 1;

            do {
                $args['paged'] = $page++;
                $user_ids      = array_map( 'intval', ( new WP_User_Query( $args ) )->get_results() );

                // One users query and one usermeta query for the whole page.
                cache_users( $user_ids );

                foreach ( $user_ids as $user_id ) {
                    WWP_Customer_Import_CSV::put_row( $handle, $this->get_row( $user_id, $keys ) );

                    // The row is written, so drop the user from the request cache to keep memory flat across pages.
                    clean_user_cache( $user_id );
                }

                $page_count = count( $user_ids );
            } while ( $per_page > 0 && $page_count === $per_page );
        }

        /**
         * The `WP_User_Query` arguments of the customers to export, after `wwp_customer_export_query_args`.
         *
         * Shared by the CSV export and the `export-wholesale-customers` ability, so both export the
         * same customers.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string[] $roles Wholesale role keys to export. Must not be empty: an empty `role__in`
         *                        matches every user.
         * @return array
         */
        public static function get_query_args( $roles ) {
            /**
             * Filters which users the customer export includes (FR7.8).
             *
             * `fields` and `paged` are set after this filter, because the export reads user IDs a
             * page at a time. Set `number` to change the page size. The `export-wholesale-customers`
             * ability overrides `number`, `paged`, `fields` and `count_total` with its own paging.
             *
             * @since 2.4.0
             *
             * @param array $args `WP_User_Query` arguments.
             */
            return apply_filters(
                WWP_Customer_Import_Hooks::EXPORT_QUERY_ARGS,
                array(
                    'role__in'    => $roles,
                    'number'      => self::PAGE_SIZE,
                    'orderby'     => 'ID',
                    'order'       => 'ASC',
                    'count_total' => false,
                )
            );
        }

        /**
         * One customer's cells, in column order.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int      $user_id User ID.
         * @param string[] $keys    Export column keys, in order.
         * @return string[]
         */
        public function get_row( $user_id, $keys ) {
            $customer = new WC_Customer( $user_id );
            $row      = array();

            foreach ( $keys as $key ) {
                $row[ $key ] = WWP_Customer_Import_Columns::get_value( $customer, $key );
            }

            /**
             * Filters one customer's exported values (FR7.8).
             *
             * Fill the values of columns added with `wwp_customer_import_columns` or
             * `wwp_customer_export_columns` here; WWP leaves them empty.
             *
             * @since 2.4.0
             *
             * @param array   $row  Column key => value, in export column order.
             * @param WP_User $user The exported user.
             */
            $row = (array) apply_filters( WWP_Customer_Import_Hooks::EXPORT_ROW, $row, get_userdata( $user_id ) );

            // Realign to the columns, so a filter that adds, drops or reorders keys can't shift cells.
            $cells = array();

            foreach ( $keys as $key ) {
                $cells[] = isset( $row[ $key ] ) ? $row[ $key ] : '';
            }

            return $cells;
        }
    }
}
