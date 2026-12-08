<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_TaxID {

    private $plugin;

    public function __construct( $plugin ) {
        $this->plugin = $plugin;

        // Checkout page field registration and saving
        add_filter( 'woocommerce_checkout_fields', [ $this, 'add_taxid_checkout_field' ] );
        add_action( 'woocommerce_checkout_create_order', [ $this, 'save_taxid_to_order_object' ], 10, 2 );
        add_action( 'woocommerce_after_checkout_validation', [ $this, 'validate_taxid_field' ], 10, 2 );

        // Admin order details display
        add_action( 'woocommerce_admin_order_data_after_billing_address', [ $this, 'show_taxid_in_admin_order' ], 10, 1 );
        
        // My Account address edit fields
        add_filter( 'woocommerce_billing_fields', [ $this, 'add_taxid_billing_field' ] );

        add_filter( 'woocommerce_admin_billing_fields', [ $this, 'add_taxid_to_admin_billing_fields' ] );
        add_action( 'woocommerce_admin_order_data_after_save', [ $this, 'save_taxid_from_admin_order' ], 10, 1 );
        add_filter( 'woocommerce_customer_meta_fields', [ $this, 'add_taxid_to_user_profile' ] );

    }

    /**
     * Check if the Tax ID feature is enabled in plugin settings
     */
    private function is_enabled() {
        $options = $this->plugin->get_all_options();
        return ! empty( $options['librax_invoice_enable_taxid'] );
    }

    /**
     * Get the appropriate label for Tax ID based on the country
     */
    public static function get_label_static( $country ) {
        $vat_countries = [
            'DE','FR','IT','ES','NL','BE','AT','DK','SE','FI','PT','IE','PL','CZ','SK','HU','RO','BG','HR','SI','EE','LV','LT','LU','GR','CY','MT',
            'GB', 'NO', 'CH', 
        ];

        if ( in_array( $country, $vat_countries ) ) {
            return __( 'VAT', 'librax-invoice' );
        }

        $labels = [
            'US' => __( 'SSN / EIN', 'librax-invoice' ),
            'BR' => __( 'CPF / CNPJ', 'librax-invoice' ),
            'IN' => __( 'GSTIN', 'librax-invoice' ),
            'AU' => __( 'ABN', 'librax-invoice' ),
        ];

        return isset( $labels[ $country ] ) ? $labels[ $country ] : __( 'Tax ID', 'librax-invoice' );
    }

    /**
     * Add Tax ID field to the WooCommerce Checkout page
     */
    public function add_taxid_checkout_field( $fields ) {
        if ( ! $this->is_enabled() ) return $fields;

        // Get the current customer's billing country
        $country = ( WC()->customer ) ? WC()->customer->get_billing_country() : '';
        $label   = self::get_label_static( $country );

        $fields['billing']['billing_tax_id'] = [
            'type'        => 'text',
            'label'       => $label,
            // translators: %s is the field label, e.g., Primary Color or Invoice Title.
            'placeholder' => sprintf( __( 'Enter %s', 'librax-invoice' ), $label ),
            'required'    => false,
            'class'       => [ 'form-row-wide' ],
            'priority'    => 35,
        ];

        return $fields;
    }

    /**
     * Add Tax ID field to the My Account -> Edit Address page
     */
    public function add_taxid_billing_field( $fields ) {
        if ( ! $this->is_enabled() ) return $fields;

        $country = ( WC()->customer ) ? WC()->customer->get_billing_country() : '';
        $label   = self::get_label_static( $country );

        $fields['billing_tax_id'] = [
            'type'     => 'text',
            'label'    => $label,
            'required' => false,
            'class'    => [ 'form-row-wide' ],
            'priority' => 35,
        ];

        return $fields;
    }

    /**
     * Save Tax ID to order metadata during checkout
     */
    public function save_taxid_to_order_object( $order, $data ) {
        if ( ! $this->is_enabled() ) return;
        
        $nonce_value = isset( $_POST['woocommerce-process-checkout-nonce'] ) ? sanitize_key( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ) : '';
        if ( isset( $_POST['billing_tax_id'] ) && wp_verify_nonce( $nonce_value, 'woocommerce-process_checkout' ) ) {
            $taxid = sanitize_text_field( wp_unslash( $_POST['billing_tax_id'] ) );
            $order->update_meta_data( '_billing_tax_id', $taxid );
        }
    }

    /**
     * Basic format validation for the Tax ID field
     */
    public function validate_taxid_field( $data, $errors ) {
        $nonce_value = isset( $_POST['woocommerce-process-checkout-nonce'] ) ? sanitize_key( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce_value, 'woocommerce-process_checkout' ) ) return;
        if ( ! $this->is_enabled() || empty( $_POST['billing_tax_id'] ) ) return;
        
        $tax_id  = sanitize_text_field( wp_unslash( $_POST['billing_tax_id'] ) );
        $country = isset( $data['billing_country'] ) ? $data['billing_country'] : '';

        if ( empty( $country ) ) return;

        // Basic Regex validation for EU VAT (5-20 characters)
        $vat_countries = ['DE','FR','IT','ES','NL','BE','AT','DK','SE','FI','PT','IE','PL','CZ','SK','HU','RO','BG','HR','SI','EE','LV','LT','LU','GR','CY','MT'];
        if ( in_array( $country, $vat_countries ) ) {
            if ( ! preg_match( '/^[A-Z0-9]{5,20}$/i', $tax_id ) ) {
                $errors->add( 'validation', __( 'Please enter a valid VAT number.', 'librax-invoice' ) );
            }
        }
    }

    /**
     * Display Tax ID in the WordPress Admin order edit screen
     */
    public function show_taxid_in_admin_order( $order ) {
        if ( ! $this->is_enabled() ) return;
        
        $taxid = $order->get_meta( '_billing_tax_id' );
        if ( ! $taxid ) return;
        
        $label = self::get_label_static( $order->get_billing_country() );
        echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $taxid ) . '</p>';
    }

    /**
     * Edit Tax ID in Billing
     */
    public function add_taxid_to_admin_billing_fields( $fields ) {
        if ( ! $this->is_enabled() ) return $fields;

        $fields['tax_id'] = [
            'label' => __( 'Tax ID / VAT', 'librax-invoice' ),
            'show'  => false,
        ];

        return $fields;
    }

    /**
     * Display Mod Tax ID
     */
    public function save_taxid_from_admin_order( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) return;
        $is_valid_meta_save = isset( $_POST['meta-box-order-nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['meta-box-order-nonce'] ) ), 'meta-box-order' );
        if ( isset( $_POST['_billing_tax_id'] ) && $is_valid_meta_save ) {
            $taxid = sanitize_text_field( wp_unslash( $_POST['_billing_tax_id'] ) );
            $order->update_meta_data( '_billing_tax_id', $taxid );
            $order->save();
        }
    }

    /**
     * Add Tax ID to WordPress User Edit -> Customer Billing Address
     */
    public function add_taxid_to_user_profile( $fields ) {
        if ( ! $this->is_enabled() ) return $fields;

        $fields['billing']['fields']['billing_tax_id'] = [
            'label'       => __( 'Tax ID', 'librax-invoice' ),
            'description' => __( 'Customer Tax ID / VAT Number', 'librax-invoice' ),
            'type'        => 'text',
        ];

        return $fields;
    }


}