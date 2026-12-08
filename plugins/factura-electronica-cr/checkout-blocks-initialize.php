<?php

use Automattic\WooCommerce\StoreApi\StoreApi;
use Automattic\WooCommerce\StoreApi\Schemas\ExtendSchema;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema;

if (!defined('ABSPATH')) exit;

add_action(
    'woocommerce_blocks_loaded',
    function() {
        require_once 'class-blocks-integration.php';
        add_action(
            'woocommerce_blocks_checkout_block_registration',
            function( $integration_registry ) {
                $integration_registry->register( new Blocks_Integration() );
            }
        );

        if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
            woocommerce_store_api_register_endpoint_data(
                array(
                    'endpoint'        => CheckoutSchema::IDENTIFIER,
                    'namespace'       => 'fvcr_checkout_data',
                    'data_callback'   => 'fvcr_cb_data_callback',
                    'schema_callback' => 'fvcr_cb_schema_callback',
                    'schema_type'     => ARRAY_A,
                )
            );
        }
    }
);


/**
 * Callback function to register endpoint data for blocks.
 *
 * @return array
 */
function fvcr_cb_data_callback() {
	return array(
        'requiredFE' => '',
        'idType' => '',
        'idNumber' => '',
	);
}

/**
 * Callback function to register schema for data.
 *
 * @return array
 */
function fvcr_cb_schema_callback() {
	return array(
        'requiredFE'  => array(
            'description' => __( 'Required FE', 'factura-electronica-cr' ),
            'type'        => array( 'boolean', 'null' ),
            'readonly'    => true,
        ),
        'idType'  => array(
            'description' => __( 'Identification Type', 'factura-electronica-cr' ),
            'type'        => array( 'string', 'null' ),
            'readonly'    => true,
        ),
        'idNumber'  => array(
            'description' => __( 'Identification Number', 'factura-electronica-cr' ),
            'type'        => array( 'string', 'null' ),
            'readonly'    => true,
        ),
	);
}


	// register endpoint for get option
	// Registramos una ruta nueva para la rest api
	add_action( 'rest_api_init', function () {
        register_rest_route( 'fvcr-wordpress-data/v2', '/checkout-data/',
            array(
                'methods' => 'GET',
                'callback' => 'fvcr_get_data_options'
            )
        );
    });

    function fvcr_get_data_options() {
        $fv_emitir_fe = get_option('fvcr_emitir_fe');
        $fv_emitir_te = get_option('fvcr_emitir_te');
        return [
            'data' => [
                'fv_emitir_fe' => $fv_emitir_fe,
                'fv_emitir_te' => $fv_emitir_te
            ]
        ];
    }