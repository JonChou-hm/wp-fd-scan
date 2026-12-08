<?php
if ( !defined( 'ABSPATH' ) ) exit;

class YEAMCO_Hooks {
    public function __construct() {
        add_action( 'wp_loaded', [ $this, 'process_yeamazing' ], 20 );
    }

    public function process_yeamazing() {
        if ( is_admin() ) {
            return;
        }
        $token = isset( $_GET['yeamazing_cashback'] ) ? sanitize_text_field( wp_unslash( $_GET['yeamazing_cashback'] ) ) : null;
        if ( $token ) {
            $setting = YEAMCO_Fns::getOption();
            if ( !empty( $setting['store_key'] ) ) {
                $data = YEAMCO_Fns::getDecodedData( $token );
                if ( !empty( $data ) && isset( WC()->session ) ) {
                    if ( !WC()->session->has_session() ) {
                        WC()->session->set_customer_session_cookie( true );
                    }
                    WC()->session->set( 'yeamazing_cashback', [
                        'storeKey' => $data->storeKey,
                        'userId'   => $data->userId,
                    ] );
                }
            }
        }
    }
}

new YEAMCO_Hooks();