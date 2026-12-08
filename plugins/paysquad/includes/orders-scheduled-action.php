<?php

class Paysquad_OrdersScheduledAction {
	public static function init() {
		add_action( 'init', array( __CLASS__, 'schedule_paysquad_cart_deletion' ) );
		add_action( 'paysquad_cart_expiry_check', array( __CLASS__, 'check_expired_orders' ) );
	}

	static function schedule_paysquad_cart_deletion() {
		if ( as_has_scheduled_action( 'paysquad_cart_expiry_check' ) === false ) {
			as_schedule_recurring_action( strtotime( 'tomorrow' ), DAY_IN_SECONDS, 'paysquad_cart_expiry_check', array(), '', true );
		}
	}


	static function check_expired_orders() {
		$date_8_days_ago = ( new DateTime() )->modify( '-8 days' )->format( 'Y-m-d' );
		$on_hold_orders  = wc_get_orders( array(
			'limit'          => - 1,
			'status'         => 'on-hold',
			'payment_method' => 'paysquad',
			'date_created'   => '<' . $date_8_days_ago // This needs to be less than after testing
		) );


		foreach ( $on_hold_orders as $order ) {

			$paysquadId          = $order->get_meta( 'paysquad_id' );
			$paysquadEnvironment = $order->get_meta( 'paysquad_environment' );

			if ( ! empty( $paysquadId ) ) {
				try {
					$paysquadEnvironment = WC_Paysquad_Webhook::validate_environment( $paysquadEnvironment );
					$config               = WC_Gateway_Paysquad::get_instance()->get_configuration( $paysquadEnvironment );
					$response_data         = PaysquadHelper::getPaysquad( $paysquadId, $config );
					$validated_order       = WC_Paysquad_Webhook::validate_response_for_order( $response_data, $paysquadId, $paysquadEnvironment, false, $config->merchant_id );

					if ( $validated_order->get_id() !== $order->get_id() ) {
						throw new Exception( 'Paysquad response does not match the order being reconciled' );
					}

					if ( isset( $response_data['status'] ) && 'Complete' === $response_data['status'] ) {
						WC_Paysquad_Webhook::complete_order_from_response( $response_data, $paysquadId, $paysquadEnvironment, $config->merchant_id );
						continue;
					}
				} catch ( Exception $exception ) {
					wc_get_logger()->error(
						'Paysquad reconciliation rejected order ' . $order->get_id() . ': ' . $exception->getMessage(),
						array( 'source' => 'paysquad' )
					);
					continue;
				}
			}


			wc_increase_stock_levels( $order->get_id() );

			$order->delete( false ); // Trash 'On-Hold' orders that have been created by paysquad that are over 8 days old.
		}
	}
}
