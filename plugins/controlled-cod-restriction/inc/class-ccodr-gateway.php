<?php

add_filter('woocommerce_payment_gateways', 'add_controlled_cod_gateway');

function add_controlled_cod_gateway($gateways) {
    $gateways[] = 'WC_Gateway_Controlled_COD';
    return $gateways;
}

add_action('plugins_loaded', 'init_controlled_cod_gateway', 11);
function init_controlled_cod_gateway() {
    if (!class_exists('WC_Payment_Gateway')) return;

    class WC_Gateway_Controlled_COD extends WC_Payment_Gateway {

        public function __construct() {
            $this->id                 = 'controlled_cod';
            $this->method_title       = 'Controlled Cash on Delivery';
            $this->method_description = 'COD with category restriction, order limit based restriction';
            $this->has_fields         = true;
            $this->init_form_fields();
            $this->init_settings();

            $this->enabled         = $this->get_option('enabled');
            $this->title           = $this->get_option('title');
            $this->description     = $this->get_option('description');

            $settings               = get_option( 'ccodr_settings', [] );
            $this->max_cod_total    = isset( $settings['max_cod_total'] ) ? (float) $settings['max_cod_total'] : 0;
            $this->allowed_cats     = isset( $settings['allowed_categories'] ) ? (array) $settings['allowed_categories'] : [];

            // placeholders
            $this->cod_tax_enabled  = false; //removed from free plugin
            $this->tax_type         = 'percentage';
            $this->tax_amount       = 0;
            $this->auto_block       = false;

            $this->supports         = [ 'products', 'blocks' ];

            add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        }

        public function init_form_fields() {
            $this->form_fields = [
            'enabled' => [
                'title'   => 'Enable/Disable',
                'type'    => 'checkbox',
                'label'   => 'Enable Controlled COD',
                'default' => 'yes'
            ],
            'title' => [
                'title'   => 'Title',
                'type'    => 'text',
                'default' => 'Cash on Delivery'
            ],
            'description' => [
                'title'       => 'Description',
                'type'        => 'textarea',
                'default'     => 'Pay with cash upon delivery.',
            ]
        ];
        }
        


        public function validate_fields() {
            
            
            $errors = CCODR_Restrictions::get_restriction_messages( $this->max_cod_total, $this->allowed_cats );

    
            if ( ! empty( $errors ) ) {
                foreach ( $errors as $error ) {
                wc_add_notice( $error, 'error' );
                }
                return false;
                }

                return true;
            }

        public function payment_fields() {
        CCODR_Render::render_payment_fields(
        $this->id,
        $this->description,
        $this->max_cod_total,
        $this->allowed_cats
        );
        }
        public function process_payment($order_id) {
        $order = wc_get_order($order_id);
        
        $order->update_status('processing', 'Order placed with Controlled COD.');
        wc_reduce_stock_levels($order_id);
        WC()->cart->empty_cart();

        return [
            'result'   => 'success',
            'redirect' => $this->get_return_url($order),
        ];
        }
        

    } 
    
}



