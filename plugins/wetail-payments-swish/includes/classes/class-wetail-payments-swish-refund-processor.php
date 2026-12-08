<?php

namespace Wetail\Payments\Swish;

defined( __NAMESPACE__ . '\PATH' ) || die();

/**
 * Handles processing of Swish refund status updates
 */
final class Wetail_Payments_Swish_Refund_Processor {
	/**
	 * Process a refund status update from Swish
	 *
	 * @param array $data Refund data from Swish
	 * @param \WC_Order|null $refund The refund object if available, or null
	 *
	 * @return bool Success status
	 */
	public static function process_refund_status( $data, $refund = null ) {
		$status              = $data[ 'status' ] ?? null;
		$refund_request_uuid = $data[ 'id' ] ?? null;

		if ( is_null( $status ) || is_null( $refund_request_uuid ) ) {
			Wetail_Payments_Swish::log( 'Missing status or id for refund', \WC_Log_Levels::ERROR );

			return false;
		}

		// Get the refund if not provided
		if ( ! $refund && $refund_request_uuid ) {
			$refund = Wetail_Payments_Swish_Utils::get_refund_by_swish_refund_id( $refund_request_uuid );
		}

		if ( ! $refund ) {
			Wetail_Payments_Swish::log( 'Could not find refund for UUID: ' . $refund_request_uuid, \WC_Log_Levels::ERROR );

			return false;
		}

		$order_id = $refund->get_parent_id();
		$order    = wc_get_order( $order_id );

		if ( ! $order ) {
			Wetail_Payments_Swish::log( 'Could not find parent order for refund: ' . $refund->get_id(), \WC_Log_Levels::ERROR );

			return false;
		}

		// Already confirmed?
		if ( $refund->get_meta( Wetail_Payments_Swish_Utils::prefix( 'refund_confirmed_at' ) ) ) {
			Wetail_Payments_Swish::log( 'Refund ' . $refund->get_id() . ' already confirmed, skipping', \WC_Log_Levels::INFO );

			return true;
		}

		switch ( $status ) {
			case 'CREATED':
			case 'DEBITED':
				Wetail_Payments_Swish::log( 'Refund status is ' . $status . ' for UUID ' . $refund_request_uuid, \WC_Log_Levels::INFO );

				// Schedule a status check if we're in the admin context
				if ( did_action( 'plugins_loaded' ) && ! did_action( 'shutdown' ) ) {
					as_schedule_single_action(
						time() + Wetail_Payments_Swish_Admin::refund_check_interval,
						Wetail_Payments_Swish_Utils::prefix( 'check_swish_refund_status' ),
						array( $order_id, $refund->get_id() )
					);
				}

				return true;

			case 'PAID':
				Wetail_Payments_Swish::log( 'Refund completed successfully with UUID ' . $refund_request_uuid . ', refund id ' . $refund->get_id() );
				$order->add_order_note( 'Refund completed successfully with UUID ' . Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $refund_request_uuid ) . ', refund id ' . $refund->get_id() );
				$refund->update_meta_data( Wetail_Payments_Swish_Utils::prefix( 'refund_confirmed_at' ), time() );
				$refund->save_meta_data();

				return true;

			case 'ERROR':
				$error_code    = $data[ 'errorCode' ] ?? '';
				if ( $error_code ) {
					$error_code = Wetail_Payments_Swish_Utils::sanitize_error_code_for_note( $error_code );
				}
				$error_message = $data[ 'errorMessage' ] ?? '';
				$sanitized_message = Wetail_Payments_Swish_Utils::sanitize_string_for_order_note( $error_message );
				Wetail_Payments_Swish::log( 'Refund failed with error code: ' . $error_code . ' and message: ' . $sanitized_message );
				$order->add_order_note( 'Refund failed with error code: ' . $error_code . ' and message: ' . $sanitized_message );

				return false;

			default:
				Wetail_Payments_Swish::log( 'Unexpected refund status: ' . $status . ' for UUID ' . $refund_request_uuid, \WC_Log_Levels::WARNING );

				return false;
		}
	}
}
