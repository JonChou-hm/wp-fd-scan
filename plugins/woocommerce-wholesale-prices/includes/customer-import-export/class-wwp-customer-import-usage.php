<?php
/**
 * Usage counts for the customer import and export.
 *
 * Counts imports, their results, exports and the entry point that started each import, and reports
 * them through WWP's existing opt-in usage check-in (`wwp_activation_signals`), so the usage worker
 * needs no change (NFR Measurement). The counters live in one option that is kept out of the
 * settings sweep by name, because a serialized array would break the usage channel's 100-character
 * value limit. Reports nothing until something is counted.
 *
 * Scaffold for epic #1104. Consumed by: import job (#1108) and export (#1110).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1105
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Usage' ) ) {

    /**
     * Counts import/export activity for the usage check-in.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Usage {

        /**
         * Imports started.
         *
         * @since 2.4.0
         */
        const IMPORT_RUNS = 'customer_import_runs';

        /**
         * Customers created by imports.
         *
         * @since 2.4.0
         */
        const IMPORT_CREATED = 'customer_import_created';

        /**
         * Customers updated by imports.
         *
         * @since 2.4.0
         */
        const IMPORT_UPDATED = 'customer_import_updated';

        /**
         * Rows that failed in imports.
         *
         * @since 2.4.0
         */
        const IMPORT_FAILED = 'customer_import_failed';

        /**
         * Exports run.
         *
         * @since 2.4.0
         */
        const EXPORT_RUNS = 'customer_export_runs';

        /**
         * Prefix of the per-entry-point import counts, followed by a surface name.
         *
         * @since 2.4.0
         */
        const SOURCE_PREFIX = 'customer_import_source_';

        /**
         * Single main instance of WWP_Customer_Import_Usage.
         *
         * @since 2.4.0
         * @access private
         * @var WWP_Customer_Import_Usage|null
         */
        private static $_instance = null;

        /**
         * Ensure only one instance is loaded (Singleton Pattern).
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_Customer_Import_Usage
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
            add_filter( 'wwp_activation_signals', array( $this, 'add_activation_signals' ) );
        }

        /**
         * Every counter key that may be incremented.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string[]
         */
        public static function get_keys() {
            $keys = array(
                self::IMPORT_RUNS,
                self::IMPORT_CREATED,
                self::IMPORT_UPDATED,
                self::IMPORT_FAILED,
                self::EXPORT_RUNS,
            );

            foreach ( WWP_Customer_Import_Export::SURFACES as $surface ) {
                $keys[] = self::SOURCE_PREFIX . $surface;
            }

            return $keys;
        }

        /**
         * Add to a counter.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $key One of {@see self::get_keys()}.
         * @param int    $by  Amount to add.
         * @return bool False when the key is unknown or the amount is not positive.
         */
        public static function increment( $key, $by = 1 ) {
            $by = absint( $by );

            if ( 0 === $by || ! in_array( $key, self::get_keys(), true ) ) {
                return false;
            }

            $counts         = self::get_counts();
            $counts[ $key ] = ( isset( $counts[ $key ] ) ? $counts[ $key ] : 0 ) + $by;

            return update_option( WWP_CUSTOMER_IMPORT_USAGE_COUNTS, $counts, false );
        }

        /**
         * The stored counters that are above zero.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array<string,int>
         */
        public static function get_counts() {
            $stored = get_option( WWP_CUSTOMER_IMPORT_USAGE_COUNTS, array() );
            $counts = array();

            if ( ! is_array( $stored ) ) {
                return $counts;
            }

            foreach ( self::get_keys() as $key ) {
                if ( ! empty( $stored[ $key ] ) ) {
                    $counts[ $key ] = absint( $stored[ $key ] );
                }
            }

            return $counts;
        }

        /**
         * Add the counters to the usage check-in's activation signals as scalar counts.
         *
         * @since 2.4.0
         * @access public
         *
         * @param array $signals Activation-signal key => scalar value pairs.
         * @return array
         */
        public function add_activation_signals( $signals ) {
            return array_merge( (array) $signals, self::get_counts() );
        }
    }
}
