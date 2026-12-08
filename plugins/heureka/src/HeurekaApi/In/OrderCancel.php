<?php

namespace Heureka\HeurekaApi\In;

use Heureka\Enums\OrderStatuses;
use Heureka\Repositories\OrderRepository;
use HeurekaDeps\Hcapi\Codes\OrderStatus as OrderStatusCodes;
use HeurekaDeps\Hcapi\Services\OrderCancel as OrderCancelService;
use HeurekaDeps\Wpify\Log\RotatingFileLog;

/**
 * Handler for inbound PUT /order/cancel calls from Heureka.
 *
 * Heureka sends { order_id, reason }. `reason` must be one of the cancellation
 * order_status codes (CANCEL_SHOP=4, CANCEL_CUSTOMER=5, CANCEL_UNPAID=6).
 *
 * @see https://sluzby.heureka.cz/napoveda/marketplace-api/
 */
class OrderCancel {

	private OrderRepository $order_repository;
	private RotatingFileLog $log;

	public function __construct(
		OrderRepository $order_repository,
		RotatingFileLog $log
	) {
		$this->order_repository = $order_repository;
		$this->log              = $log;
	}

	/**
	 * @param array $data
	 *
	 * @return array
	 */
	public function handle_request( array $data ): array {
		$order_id = (int) ( $data[ OrderCancelService::KEY_ORDER ] ?? 0 );
		$reason   = isset( $data[ OrderCancelService::KEY_REASON ] ) ? (int) $data[ OrderCancelService::KEY_REASON ] : null;

		if ( $order_id <= 0 ) {
			$this->log->error( 'Order cancel: missing or invalid order_id', array( 'api_data' => $data ) );

			return array( 'status' => false );
		}

		if ( null === $reason || ! in_array( $reason, $this->allowed_reasons(), true ) ) {
			$this->log->error(
				'Order cancel: invalid reason code (allowed: CANCEL_SHOP=4, CANCEL_CUSTOMER=5, CANCEL_UNPAID=6)',
				array( 'order_id' => $order_id, 'reason' => $reason ?? 'null' )
			);

			return array( 'status' => false );
		}

		$order = $this->order_repository->get( $order_id );
		if ( is_null( $order ) ) {
			$this->log->error(
				'Order cancel: order not found',
				array( 'order_id' => $order_id, 'api_data' => $data )
			);

			return array( 'status' => false );
		}

		$order->get_wc_order()->add_order_note(
			sprintf(
				/* translators: %d: Heureka cancellation reason code */
				__( 'Cancelled (Heureka): reason code %d', 'heureka' ),
				$reason
			)
		);
		$order->get_wc_order()->update_status( 'cancelled' );

		return array( 'status' => true );
	}

	/**
	 * Heureka spec allows only cancel-type order_status codes as reason.
	 *
	 * @return array<int, int>
	 */
	private function allowed_reasons(): array {
		return array(
			OrderStatusCodes::STATUS_CANCEL_SHOP,
			OrderStatusCodes::STATUS_CANCEL_CUSTOMER,
			OrderStatusCodes::STATUS_CANCEL_UNPAID,
		);
	}
}
