<?php
if ( !defined( 'ABSPATH' ) ) exit;

class YEAMCO_WcHooks {
    public function __construct() {
        add_action( 'woocommerce_new_order', [ $this, 'create_order' ], 10, 2 );
        //add_action( 'woocommerce_order_status_processing', [ $this, 'complete_for_status' ] );
        add_action( 'woocommerce_order_status_completed', [ $this, 'complete_for_status' ] );
        add_action( 'woocommerce_order_status_cancelled', [ $this, 'canceled_yeamazing_order' ] );
        add_action( 'woocommerce_thankyou', [ $this, 'flush_session_data' ] );
    }

    function complete_for_status( $order_id ) {
        $order = wc_get_order( $order_id );

        if ( !$order->meta_exists( 'yeamazing' ) ) {
            return;
        }

        $setting = YEAMCO_Fns::getOption();
        $order_status = isset( $setting['order_status'] ) && in_array( $setting['order_status'], [ 'completed', 'processing' ] ) ? $setting['order_status'] : 'completed';

        if ( $order_status !== $order->get_status() ) {
            return;
        }

        $this->process_commission( $order );
    }

    /**
     * @param WC_Order $order
     * @return void
     */
    private function process_commission( $order ) {

        $yeamazingData = $order->get_meta( 'yeamazing' );

        if ( empty( $yeamazingData ) || !is_array( $yeamazingData ) || empty( $yeamazingData['userId'] ) || empty( $yeamazingData['orderId'] ) ) {
            return;
        }
        if ( !empty( $yeamazingData['status'] ) && 'completed' === $yeamazingData['status'] ) {
            return;
        }

        $data = [
            'userId'       => $yeamazingData['userId'],
            'orderId'      => $yeamazingData['orderId'],
            'storeOrderId' => $order->get_id(),
            'subTotal'     => $order->get_subtotal(),
            'total'        => $order->get_total(),
            'orderData'    => $order->get_data()
        ];

        $res = YEAMCO_Fns::pingCompleteOrder( $data, $order );
        if ( empty( $res ) || empty( $res->success ) || empty( $res->data->orderId ) ) {
            if ( !empty( $res->error ) ) {
                $order->add_order_note( 'Yeamazing (Complete order) error: ' . $res->error );
            }
            return;
        }

        $yeamazingData['orderId'] = $res->data->orderId;
        $yeamazingData['status'] = $res->data->status;
        $order->update_meta_data( 'yeamazing', $yeamazingData );
        $order->add_order_note( sprintf( 'Yeamazing order (#%s) has been completed.', $res->data->orderId ) );
        $order->save_meta_data();
    }

    /**
     * @param integer $order_id
     * @return void
     */
    public function canceled_yeamazing_order( $order_id ) {

        $order = wc_get_order( $order_id );

        if ( !$order || !$order->meta_exists( 'yeamazing' ) ) {
            return;
        }

        $yeamazingData = $order->get_meta( 'yeamazing' );

        if ( empty( $yeamazingData ) || !is_array( $yeamazingData ) || empty( $yeamazingData['userId'] ) || empty( $yeamazingData['orderId'] ) ) {
            return;
        }

        if ( !empty( $yeamazingData['status'] ) && 'canceled' === $yeamazingData['status'] ) {
            return;
        }

        $data = [
            'userId'       => $yeamazingData['userId'],
            'orderId'      => $yeamazingData['orderId'],
            'storeOrderId' => $order->get_id(),
        ];

        $res = YEAMCO_Fns::pingCanceledOrder( $data );
        if ( empty( $res ) || empty( $res->success ) || empty( $res->data->orderId ) ) {
            if ( !empty( $res->error ) ) {
                $order->add_order_note( 'Yeamazing (Canceled order) error: ' . $res->error );
            }
            return;
        }

        $yeamazingData['orderId'] = $res->data->orderId;
        $yeamazingData['status'] = $res->data->status;
        $order->update_meta_data( 'yeamazing', $yeamazingData );
        $order->add_order_note( sprintf( 'Yeamazing order (#%s) has been canceled.', $res->data->orderId ) );
        $order->save_meta_data();
    }

    /**
     * @param integer $order_id
     * @param WC_Order $order
     * @return void
     */
    public function create_order( $order_id, $order ) {

        $sessionData = WC()->session->get( 'yeamazing_cashback' );
        if ( !empty( $sessionData['userId'] ) && !empty( $sessionData['storeKey'] ) ) {
            $yeamazingData = [ 'userId' => $sessionData['userId'] ];
            $data = [
                'userId'       => $yeamazingData['userId'],
                'storeOrderId' => $order->get_id(),
                'subTotal'     => $order->get_subtotal(),
                'total'        => $order->get_total(),
                'orderData'    => $order->get_data()
            ];
            $res = YEAMCO_Fns::pingCreatedOrder( $data );
            if ( empty( $res ) || empty( $res->success ) || empty( $res->data->orderId ) ) {
                if ( !empty( $res->error ) ) {
                    $order->add_order_note( 'Yeamazing (Create order) error: ' . $res->error );
                }
                return;
            }

            $yeamazingData['orderId'] = $res->data->orderId;
            $yeamazingData['status'] = $res->data->status;
            $order->add_meta_data( 'yeamazing', $yeamazingData );
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
            $order->add_order_note( 'Yeamazing data is created. Data: ' . print_r( $yeamazingData, true ) );
            $order->save_meta_data();
        }
    }

    public function flush_session_data() {
        WC()->session->set( 'yeamazing_cashback', null );
    }
}

new  YEAMCO_WcHooks();