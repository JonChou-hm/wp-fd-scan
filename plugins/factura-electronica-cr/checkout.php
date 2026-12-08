<?php

/**
 * Plugin Name:       Facturación Electrónica Costa Rica
 * Plugin URI:        https://facturadorvirtual.com
 * Description:       Generá tus facturas electrónicas automáticamente con WooCommerce en Costa Rica. Creá y enviá comprobantes electrónicos de forma automática cada vez que se realice una venta en tu tienda online.
 * Version:           2.0.8
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            Ensensis
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       factura-electronica-cr
 *
 */

if (!defined('ABSPATH')) exit;

require_once 'checkout-blocks-initialize.php';
require_once 'checkout-classic-initialize.php';

class FVCR_Checkout_Block {

    public function __construct() {
        add_action('woocommerce_store_api_checkout_update_order_from_request', array( &$this, 'fvcr_save_post_metadata_order' ), 10, 2);
    }


    public static function fvcr_save_post_metadata_order($order, $request) {
        $data = isset($request['extensions']['fvcr_checkout_data']) ? $request['extensions']['fvcr_checkout_data'] : array();

        $order_id = $order->get_id();

        // save to wp_postmeta
        $fvcr_billing_fv_required_fe = sanitize_text_field($data['requiredFE']);
        $fvcr_billing_fv_identification_type = sanitize_text_field($data['idType']);
        $fvcr_billing_fv_identification_number = sanitize_text_field($data['idNumber']);

        // only get numbers from the identification number
        $fvcr_billing_fv_identification_number = preg_replace('/\D/', '', $fvcr_billing_fv_identification_number);

        if($fvcr_billing_fv_required_fe) {

            if (!$fvcr_billing_fv_identification_type) {
                throw new WC_REST_Exception(
                    'fvcr_invalid_id_number',
                    "El campo tipo de identificación es requerido.",
                    400
                );
            }

            $identifactionNumberValid = false;
            switch($fvcr_billing_fv_identification_type) {
                case '01': // Cédula Física
                    if (strlen($fvcr_billing_fv_identification_number ) === 9) {
                        $identifactionNumberValid = true;
                    }
                    break;
                case '02': // Cédula Jurídica
                    if (strlen($fvcr_billing_fv_identification_number ) === 10) {
                        $identifactionNumberValid = true;
                    }
                    break;
                case '03': // DIMEX
                    if (strlen($fvcr_billing_fv_identification_number ) === 12) {
                        $identifactionNumberValid = true;
                    }
                    break;
                case '04': // NITE
                    if (strlen($fvcr_billing_fv_identification_number ) === 10) {
                        $identifactionNumberValid = true;
                    }
                    break;
                default:
                    $identifactionNumberValid = false;
            }

            if (!$identifactionNumberValid) {
                throw new WC_REST_Exception(
                    'fvcr_invalid_id_number',
                    esc_html("El número de identificación {$fvcr_billing_fv_identification_number} no es válido."),
                    400 // HTTP 400 (Bad Request)
                );
            }

        }

        if ($fvcr_billing_fv_required_fe) {
            update_post_meta(
                $order_id,
                'fvcr_billing_fv_required_fe',
                $fvcr_billing_fv_required_fe
            );
        }

        if (!empty($fvcr_billing_fv_identification_type)) {
            update_post_meta(
                $order_id,
                'fvcr_billing_fv_identification_type',
                $fvcr_billing_fv_identification_type
            );
        }

        if (!empty($fvcr_billing_fv_identification_number)) {
            update_post_meta(
                $order_id,
                'fvcr_billing_fv_identification_number',
                $fvcr_billing_fv_identification_number
            );
        }
        // end save to wp_postmeta
    }
}

$fvcr_checkout_block = new FVCR_Checkout_Block();
