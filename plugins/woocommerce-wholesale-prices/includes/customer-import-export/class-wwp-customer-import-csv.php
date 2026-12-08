<?php
/**
 * CSV cell helpers for the customer import and export.
 *
 * Spreadsheet formula protection works both ways: a cell written to a CSV that starts with a
 * formula trigger gets a leading apostrophe so Excel treats it as text (NFR Security), and the
 * import strips exactly that apostrophe again so an exported file re-imports unchanged (FR10.4),
 * for example `+61…` phone numbers. The triggers match WooCommerce's
 * `WC_CSV_Exporter::escape_data()`.
 *
 * Scaffold for epic #1104. Consumed by: template and parsing (#1106), failed-rows file (#1108) and
 * export (#1110).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1105
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_CSV' ) ) {

    /**
     * Formula-safe cell escaping and UTF-8 BOM handling.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_CSV {

        /**
         * UTF-8 byte-order mark, so Excel opens the file as UTF-8 (FR2.3, FR10.3).
         *
         * @since 2.4.0
         */
        const BOM = "\xEF\xBB\xBF";

        /**
         * First characters that make a spreadsheet treat a cell as a formula: = + - @, tab and
         * carriage return.
         *
         * @since 2.4.0
         */
        const FORMULA_TRIGGERS = array( '=', '+', '-', '@', "\t", "\r" );

        /**
         * Make a cell value safe to open in a spreadsheet.
         *
         * Numbers are left alone, as WooCommerce does, because they can't form a formula.
         *
         * @since 2.4.0
         * @access public
         *
         * @param mixed $value Cell value.
         * @return string
         */
        public static function escape_cell( $value ) {
            if ( is_int( $value ) || is_float( $value ) ) {
                return (string) $value;
            }

            $value = (string) $value;

            return self::needs_guard( $value ) ? "'" . $value : $value;
        }

        /**
         * Whether a cell needs a leading apostrophe: it starts with a formula trigger, or with an
         * apostrophe that is itself followed by a trigger or another apostrophe (so unescaping a
         * value that already looked guarded gives it back unchanged).
         *
         * @since 2.4.0
         * @access private
         *
         * @param string $value Cell value.
         * @return bool
         */
        private static function needs_guard( $value ) {
            if ( '' === $value ) {
                return false;
            }

            if ( in_array( $value[0], self::FORMULA_TRIGGERS, true ) ) {
                return true;
            }

            return "'" === $value[0] && strlen( $value ) > 1 && ( "'" === $value[1] || in_array( $value[1], self::FORMULA_TRIGGERS, true ) );
        }

        /**
         * Undo {@see self::escape_cell()} on an imported value.
         *
         * Strips one leading apostrophe only when what follows it would have needed one, so a value that
         * genuinely starts with an apostrophe (O'Brien's, 'Quoted') is kept as it is.
         *
         * @since 2.4.0
         * @access public
         *
         * @param mixed $value Cell value.
         * @return string
         */
        public static function unescape_cell( $value ) {
            $value = (string) $value;

            if ( strlen( $value ) > 1 && "'" === $value[0] && self::needs_guard( substr( $value, 1 ) ) ) {
                return substr( $value, 1 );
            }

            return $value;
        }

        /**
         * Remove a leading UTF-8 BOM, so it never becomes part of the first column name (FR3.2).
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $text Text read from the file.
         * @return string
         */
        public static function strip_bom( $text ) {
            $text = (string) $text;

            if ( 0 === strpos( $text, self::BOM ) ) {
                return substr( $text, strlen( self::BOM ) );
            }

            return $text;
        }

        /**
         * Write one row to an open CSV stream with every cell escaped.
         *
         * @since 2.4.0
         * @access public
         *
         * @param resource $handle Writable stream, such as `php://output` or a file handle.
         * @param array    $cells  Cell values, in column order.
         * @return bool True when the row was written.
         */
        public static function put_row( $handle, $cells ) {
            $cells = array_map( array( __CLASS__, 'escape_cell' ), array_values( (array) $cells ) );

            return false !== fputcsv( $handle, $cells, ',', '"', '' );
        }
    }
}
