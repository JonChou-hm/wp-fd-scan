<?php

class YEAMCO_Fns {
//    private static $apiUrl = 'http://localhost:3000/api/v1';
    private static $apiUrl = 'https://yeamazing.com/api/v1';

    public static function getApiUrl() {
        return self::$apiUrl;
    }

    public static function getOption() {
        return get_option( 'yeamco_setting', [] );
        // This is fallBack for old settings
//        return is_array( $settings ) && !empty( $settings ) ? $settings : get_option( 'yeamazing_setting' );
    }

    public static function getDecodedData( $token ) {
        $setting = self::getOption();
        $storeKey = $setting['store_key'] ?? '';
        if ( empty( $setting['store_key'] ) ) {
            return false;
        }
        $response = wp_remote_get( self::getApiUrl() . '/decode/cashback-token/?token=' . $token, [
                'timeout'     => 45,
                'redirection' => 5,
                'httpversion' => '1.0',
                'blocking'    => true,
                'headers'     => [
                    'Cache-Control' => 'no-cache',
                    'content-type'  => 'application/json',
                    'x-store-key'   => $storeKey,
                ]
            ]
        );

        if ( is_wp_error( $response ) ) {
            $error_message = $response->get_error_message();
            self::addLog( $error_message );
            return false;
        } else {
            $apiBody = json_decode( wp_remote_retrieve_body( $response ) );
            if ( !empty( $apiBody->success ) ) {
                self::addLog( $apiBody->message );
                return $apiBody->data;
            } else {
                self::addLog( $apiBody->error );
            }
            return false;
        }
    }


    /**
     * @param array $data
     * @param WC_Order|null $order
     * @return false|mixed
     */
    public static function pingCompleteOrder( $data, $order = null ) {
        $setting = self::getOption();
        $storeKey = $setting['store_key'] ?? '';
        $response = wp_remote_post( self::getApiUrl() . '/webhook/order/completed', [
                'method'      => 'POST',
                'timeout'     => 45,
                'redirection' => 5,
                'httpversion' => '1.0',
                'blocking'    => true,
                'headers'     => [
                    'Cache-Control' => 'no-cache',
                    'content-type'  => 'application/json',
                    'x-store-key'   => $storeKey,
                ],
                'body'        => json_encode( $data )
            ]
        );

        if ( is_wp_error( $response ) ) {
            $error_message = $response->get_error_message();
            if ( $order ) {
                $order->add_order_note( 'Yeamazing completed order error: ' . $error_message );
            }
            return false;
        } else {
            $apiBody = json_decode( wp_remote_retrieve_body( $response ) );
            self::addLog( $apiBody );
            return $apiBody;
        }
    }

    /**
     * @param array $data
     * @param WC_Order|null $order
     * @return false|mixed
     */
    public static function pingCanceledOrder( $data, $order = null ) {
        $setting = self::getOption();
        $storeKey = $setting['store_key'] ?? '';
        $response = wp_remote_post( self::getApiUrl() . '/webhook/order/canceled', [
                'method'      => 'POST',
                'timeout'     => 45,
                'redirection' => 5,
                'httpversion' => '1.0',
                'blocking'    => true,
                'headers'     => [
                    'Cache-Control' => 'no-cache',
                    'content-type'  => 'application/json',
                    'x-store-key'   => $storeKey,
                ],
                'body'        => json_encode( $data )
            ]
        );

        if ( is_wp_error( $response ) ) {
            $error_message = $response->get_error_message();
            if ( $order ) {
                $order->add_order_note( 'Yeamazing cancel order error: ' . $error_message );
            }
            return false;
        } else {
            $apiBody = json_decode( wp_remote_retrieve_body( $response ) );
            self::addLog( $apiBody );
            return $apiBody;
        }
    }

    /**
     * @param array $data
     * @param WC_Order|null $order
     * @return false|mixed
     */
    public static function pingCreatedOrder( $data, $order = null ) {

        $setting = self::getOption();
        $storeKey = $setting['store_key'] ?? '';
        $response = wp_remote_post( self::getApiUrl() . '/webhook/order/created', [
                'method'      => 'POST',
                'timeout'     => 45,
                'redirection' => 5,
                'httpversion' => '1.0',
                'blocking'    => true,
                'headers'     => [
                    'Cache-Control' => 'no-cache',
                    'content-type'  => 'application/json',
                    'x-store-key'   => $storeKey,
                ],
                'body'        => json_encode( $data )
            ]
        );

        if ( is_wp_error( $response ) ) {
            $error_message = $response->get_error_message();
            if ( $order ) {
                $order->add_order_note( 'Yeamazing creating order error: ' . $error_message );
            }
            return false;
        } else {
            $apiBody = json_decode( wp_remote_retrieve_body( $response ) );
            self::addLog( $apiBody );
            return $apiBody;
        }
    }

    public static function addLog( $data, $extraInfo = null ) {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
        $data = is_array( $data ) || is_object( $data ) ? print_r( $data, true ) : $data;
        $data = ( new DateTime() )->format( "y:m:d h:i:s" ) . ' : ' . $data;
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
//        error_log( $data . "\n", 3, ABSPATH . "wp-content/uploads/yeamazing.log" );
    }
}