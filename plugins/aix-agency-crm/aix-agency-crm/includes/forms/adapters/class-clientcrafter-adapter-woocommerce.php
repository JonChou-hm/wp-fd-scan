<?php
/**
 * WooCommerce new customer / order adapter (optional, settings toggle).
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * WooCommerce → company/person (+ optional deal).
 */
class ClientCrafter_Adapter_Woocommerce extends ClientCrafter_Form_Adapter {

    public function slug() {
        return 'woocommerce';
    }

    public function label() {
        return 'WooCommerce';
    }

    public function is_plugin_active() {
        return class_exists( 'WooCommerce' ) || class_exists( 'WC_Order' );
    }

    public function register_hooks() {
        if ( ! $this->is_plugin_active() ) {
            return;
        }
        add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_order' ), 20, 3 );
        add_action( 'user_register', array( $this, 'on_customer_register' ), 20, 1 );
    }

    /**
     * Whether the WooCommerce capture toggle is on.
     *
     * @return bool
     */
    public static function is_enabled() {
        return class_exists( 'ClientCrafter_Settings' )
            && ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::WOO_CAPTURE, '0' );
    }

    /**
     * @param int   $order_id Order ID.
     * @param array $posted   Posted data.
     * @param mixed $order    Order object.
     */
    public function on_order( $order_id, $posted = array(), $order = null ) {
        unset( $posted );
        if ( ! $this->is_plugin_active() || ! self::is_enabled() ) {
            return;
        }
        if ( ! $order && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( $order_id );
        }
        if ( ! is_object( $order ) ) {
            return;
        }
        $email = method_exists( $order, 'get_billing_email' ) ? (string) $order->get_billing_email() : '';
        $flat  = array(
            'email'      => $email,
            'first_name' => method_exists( $order, 'get_billing_first_name' ) ? (string) $order->get_billing_first_name() : '',
            'last_name'  => method_exists( $order, 'get_billing_last_name' ) ? (string) $order->get_billing_last_name() : '',
            'phone'      => method_exists( $order, 'get_billing_phone' ) ? (string) $order->get_billing_phone() : '',
            'company'    => method_exists( $order, 'get_billing_company' ) ? (string) $order->get_billing_company() : '',
            'deal_title' => sprintf(
                /* translators: %d: order ID */
                __( 'WooCommerce order #%d', 'aix-agency-crm' ),
                (int) $order_id
            ),
            'deal_amount'=> method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0,
        );
        // Synthetic form id "orders" — mapping configures create_deal etc.
        ClientCrafter_Form_Leads::process_submission( $this->slug(), 'orders', $flat, array( 'order_id' => (int) $order_id ) );
    }

    /**
     * @param int $user_id User ID.
     */
    public function on_customer_register( $user_id ) {
        if ( ! $this->is_plugin_active() || ! self::is_enabled() ) {
            return;
        }
        $user = get_userdata( (int) $user_id );
        if ( ! $user ) {
            return;
        }
        $flat = array(
            'email'      => (string) $user->user_email,
            'first_name' => (string) $user->first_name,
            'last_name'  => (string) $user->last_name,
            'company'    => '',
        );
        ClientCrafter_Form_Leads::process_submission( $this->slug(), 'customers', $flat, array( 'user_id' => (int) $user_id ) );
    }

    public function list_forms() {
        if ( ! $this->is_plugin_active() ) {
            return array();
        }
        return array(
            array(
                'id'     => 'orders',
                'label'  => __( 'New orders', 'aix-agency-crm' ),
                'fields' => array(
                    array( 'id' => 'email', 'label' => 'email' ),
                    array( 'id' => 'first_name', 'label' => 'first_name' ),
                    array( 'id' => 'last_name', 'label' => 'last_name' ),
                    array( 'id' => 'phone', 'label' => 'phone' ),
                    array( 'id' => 'company', 'label' => 'company' ),
                    array( 'id' => 'deal_title', 'label' => 'deal_title' ),
                    array( 'id' => 'deal_amount', 'label' => 'deal_amount' ),
                ),
            ),
            array(
                'id'     => 'customers',
                'label'  => __( 'New customers', 'aix-agency-crm' ),
                'fields' => array(
                    array( 'id' => 'email', 'label' => 'email' ),
                    array( 'id' => 'first_name', 'label' => 'first_name' ),
                    array( 'id' => 'last_name', 'label' => 'last_name' ),
                    array( 'id' => 'company', 'label' => 'company' ),
                ),
            ),
        );
    }
}

ClientCrafter_Form_Registry::register( new ClientCrafter_Adapter_Woocommerce() );
