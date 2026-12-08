<?php
/**
 * The customer import/export columns.
 *
 * One list, in the requirements' FR2 order, that the template, the preview, the row processor and
 * the export all read, so a column an add-on registers appears everywhere at once (FR2.6, FR7.1,
 * FR10.3). Each default column also knows how to read its value from a customer and, for profile
 * fields, how to write it back.
 *
 * Scaffold for epic #1104. Consumed by: preview and template (#1106), row processor (#1107) and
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

if ( ! class_exists( 'WWP_Customer_Import_Columns' ) ) {

    /**
     * Column definitions and per-column value access.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Columns {

        /**
         * Default columns that map to a `WC_Customer` profile field of the same name.
         *
         * `email`, `username` and `wholesale_role` are not profile fields: the row processor (#1107)
         * handles them, so {@see self::set_value()} never writes them.
         *
         * @since 2.4.0
         */
        const PROFILE_COLUMNS = array(
            'first_name',
            'last_name',
            'billing_company',
            'billing_phone',
            'billing_address_1',
            'billing_address_2',
            'billing_city',
            'billing_state',
            'billing_postcode',
            'billing_country',
            'shipping_first_name',
            'shipping_last_name',
            'shipping_company',
            'shipping_address_1',
            'shipping_address_2',
            'shipping_city',
            'shipping_state',
            'shipping_postcode',
            'shipping_country',
        );

        /**
         * The default columns in FR2 order, before add-ons change them.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array<string,array{label:string,description:string,example:string}>
         */
        public static function get_default_columns() {
            $columns = array(
                'email'               => self::get_email_column(),
                'first_name'          => array(
                    'label'       => __( 'First name', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The customer\'s first name.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'Jane',
                ),
                'last_name'           => array(
                    'label'       => __( 'Last name', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The customer\'s last name.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'Doe',
                ),
                'username'            => array(
                    'label'       => __( 'Username', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'Optional. Leave empty to create one from the email address.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'janedoe',
                ),
                'wholesale_role'      => array(
                    'label'       => __( 'Wholesale role', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The wholesale role\'s key or name. Leave empty to use the default role chosen on the import screen.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'wholesale_customer',
                ),
                'billing_company'     => array(
                    'label'       => __( 'Billing company', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The billing company name.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'Acme Trading',
                ),
                'billing_phone'       => array(
                    'label'       => __( 'Billing phone', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The billing phone number.', 'woocommerce-wholesale-prices' ),
                    'example'     => '+61 2 9000 0000',
                ),
                'billing_address_1'   => array(
                    'label'       => __( 'Billing address line 1', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The first line of the billing address.', 'woocommerce-wholesale-prices' ),
                    'example'     => '1 George Street',
                ),
                'billing_address_2'   => array(
                    'label'       => __( 'Billing address line 2', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The second line of the billing address.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'Level 2',
                ),
                'billing_city'        => array(
                    'label'       => __( 'Billing city', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The billing city.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'Sydney',
                ),
                'billing_state'       => array(
                    'label'       => __( 'Billing state', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The billing state code, for example NSW.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'NSW',
                ),
                'billing_postcode'    => array(
                    'label'       => __( 'Billing postcode', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The billing postcode.', 'woocommerce-wholesale-prices' ),
                    'example'     => '2000',
                ),
                'billing_country'     => array(
                    'label'       => __( 'Billing country', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'The two-letter billing country code, for example AU.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'AU',
                ),
                'shipping_first_name' => array(
                    'label'       => __( 'Shipping first name', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'Optional. The first name on the shipping address.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'Jane',
                ),
                'shipping_last_name'  => array(
                    'label'       => __( 'Shipping last name', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'Optional. The last name on the shipping address.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'Doe',
                ),
                'shipping_company'    => array(
                    'label'       => __( 'Shipping company', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'Optional. The company on the shipping address.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'Acme Trading',
                ),
                'shipping_address_1'  => array(
                    'label'       => __( 'Shipping address line 1', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'Optional. The first line of the shipping address.', 'woocommerce-wholesale-prices' ),
                    'example'     => '1 George Street',
                ),
                'shipping_address_2'  => array(
                    'label'       => __( 'Shipping address line 2', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'Optional. The second line of the shipping address.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'Level 2',
                ),
                'shipping_city'       => array(
                    'label'       => __( 'Shipping city', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'Optional. The shipping city.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'Sydney',
                ),
                'shipping_state'      => array(
                    'label'       => __( 'Shipping state', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'Optional. The shipping state code, for example NSW.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'NSW',
                ),
                'shipping_postcode'   => array(
                    'label'       => __( 'Shipping postcode', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'Optional. The shipping postcode.', 'woocommerce-wholesale-prices' ),
                    'example'     => '2000',
                ),
                'shipping_country'    => array(
                    'label'       => __( 'Shipping country', 'woocommerce-wholesale-prices' ),
                    'description' => __( 'Optional. The two-letter shipping country code, for example AU.', 'woocommerce-wholesale-prices' ),
                    'example'     => 'AU',
                ),
            );

            return array_map( array( __CLASS__, 'normalize_column' ), $columns );
        }

        /**
         * The import columns: the defaults plus any an add-on registers (FR7.1).
         *
         * Used for the template, the preview's header matching and the row processor.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array<string,array{label:string,description:string,example:string}>
         */
        public static function get_import_columns() {
            /**
             * Filters the customer import columns.
             *
             * Add a column by adding a `key => array( 'label', 'description', 'example' )` entry. Added
             * columns appear in the template, are recognised in the preview and are included in the
             * export. Save their values with the `wwp_customer_import_save_row` action. `email` is
             * always kept as the first column, and its definition can't be changed.
             *
             * @since 2.4.0
             *
             * @param array $columns Column key => definition, in template order.
             */
            $columns = apply_filters( WWP_Customer_Import_Hooks::IMPORT_COLUMNS, self::get_default_columns() );

            return self::sanitize_columns( $columns );
        }

        /**
         * The export columns: the import columns plus any export-only changes (FR7.8, FR10.3).
         *
         * @since 2.4.0
         * @access public
         *
         * @return array<string,array{label:string,description:string,example:string}>
         */
        public static function get_export_columns() {
            /**
             * Filters the customer export columns.
             *
             * Starts from the import columns so an exported file imports back unchanged.
             *
             * @since 2.4.0
             *
             * @param array $columns Column key => definition, in export order.
             */
            $columns = apply_filters( WWP_Customer_Import_Hooks::EXPORT_COLUMNS, self::get_import_columns() );

            return self::sanitize_columns( $columns );
        }

        /**
         * A default column's current value for a customer, as a string.
         *
         * Returns '' for columns an add-on registered; the export fills those through the
         * `wwp_customer_export_row` filter.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WC_Customer $customer The customer.
         * @param string      $key      Column key.
         * @return string
         */
        public static function get_value( WC_Customer $customer, $key ) {
            switch ( $key ) {
                case 'email':
                    return (string) $customer->get_email();

                case 'username':
                    return (string) $customer->get_username();

                case 'wholesale_role':
                    $user = get_userdata( $customer->get_id() );

                    if ( ! $user instanceof WP_User ) {
                        return '';
                    }

                    $roles = WWP_Wholesale_Roles::getInstance()->getUserWholesaleRole( $user );

                    return isset( $roles[0] ) ? (string) $roles[0] : '';
            }

            if ( in_array( $key, self::PROFILE_COLUMNS, true ) ) {
                return (string) call_user_func( array( $customer, 'get_' . $key ) );
            }

            return '';
        }

        /**
         * Set a profile column's value on a customer. Doesn't save.
         *
         * Only profile columns ({@see self::PROFILE_COLUMNS}) can be set here. An empty value is
         * ignored, so an empty cell never clears an existing value (FR5.3).
         *
         * @since 2.4.0
         * @access public
         *
         * @param WC_Customer $customer The customer.
         * @param string      $key      Column key.
         * @param string      $value    New value.
         * @return bool True when the value was set.
         */
        public static function set_value( WC_Customer $customer, $key, $value ) {
            $value = wc_clean( (string) $value );

            if ( '' === $value || ! in_array( $key, self::PROFILE_COLUMNS, true ) ) {
                return false;
            }

            call_user_func( array( $customer, 'set_' . $key ), $value );

            return true;
        }

        /**
         * Keep only well-formed columns and always keep `email` first.
         *
         * @since 2.4.0
         * @access private
         *
         * @param mixed $columns Filtered columns.
         * @return array
         */
        private static function sanitize_columns( $columns ) {
            $clean = array( 'email' => self::get_email_column() );

            foreach ( (array) $columns as $key => $column ) {
                $key = sanitize_key( $key );

                if ( '' === $key || 'email' === $key || ! is_array( $column ) || empty( $column['label'] ) ) {
                    continue;
                }

                $clean[ $key ] = self::normalize_column( $column );
            }

            return $clean;
        }

        /**
         * The `email` column's definition. Add-ons can't change it.
         *
         * @since 2.4.0
         * @access private
         *
         * @return array{label:string,description:string,example:string}
         */
        private static function get_email_column() {
            return array(
                'label'       => __( 'Email', 'woocommerce-wholesale-prices' ),
                'description' => __( 'The customer\'s email address. Required. Existing customers are matched by email.', 'woocommerce-wholesale-prices' ),
                'example'     => 'jane@example.com',
            );
        }

        /**
         * Fill a column definition's optional keys.
         *
         * @since 2.4.0
         * @access private
         *
         * @param array $column Column definition.
         * @return array{label:string,description:string,example:string}
         */
        private static function normalize_column( $column ) {
            return array(
                'label'       => (string) $column['label'],
                'description' => isset( $column['description'] ) ? (string) $column['description'] : '',
                'example'     => isset( $column['example'] ) ? (string) $column['example'] : '',
            );
        }
    }
}
