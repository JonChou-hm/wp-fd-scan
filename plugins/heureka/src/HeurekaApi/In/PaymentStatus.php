<?php

namespace Heureka\HeurekaApi\In;

use Heureka\Enums\PaymentStatuses;
use Heureka\Repositories\OrderRepository;
use HeurekaDeps\Hcapi\Services\PaymentStatus as PaymentStatusService;

/**
 * Handler for inbound PUT /payment/status calls from Heureka.
 *
 * Heureka sends:
 *   - order_id (int)
 *   - status   (signed int, PaymentStatuses::PAID or PaymentStatuses::UNPAID)
 *   - date     (string, YYYY-MM-DD — when payment occurred)
 *
 * Shop must respond with `{ status: bool }`.
 *
 * @see https://sluzby.heureka.cz/napoveda/marketplace-api/
 */
class PaymentStatus {

	private OrderRepository $order_repository;

	public function __construct(
		OrderRepository $order_repository
	) {
		$this->order_repository = $order_repository;
	}

	/**
	 * @param array $data
	 *
	 * @return array
	 */
	public function handle_request( array $data ): array {
		$order_id = (int) ( $data[ PaymentStatusService::KEY_ORDER ] ?? 0 );
		$status   = (int) ( $data[ PaymentStatusService::KEY_STATUS ] ?? 0 );
		$raw_date = (string) ( $data[ PaymentStatusService::KEY_DATE ] ?? '' );

		if ( $order_id <= 0 ) {
			return array( 'status' => false );
		}

		$order = $this->order_repository->get( $order_id );
		if ( is_null( $order ) ) {
			return array( 'status' => false );
		}

		$wc_order = $order->get_wc_order();
		if ( ! $wc_order ) {
			return array( 'status' => false );
		}

		// Persist raw payment date (as sent by Heureka) if format is valid.
		if ( '' !== $raw_date && $this->is_valid_date( $raw_date ) ) {
			$wc_order->update_meta_data( '_heureka_payment_date', $raw_date );
			$wc_order->save();
		}

		if ( PaymentStatuses::PAID === $status ) {
			$wc_order->payment_complete();
		}

		return array( 'status' => true );
	}

	/**
	 * Validate YYYY-MM-DD format per Heureka spec.
	 */
	private function is_valid_date( string $date ): bool {
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}

		$parts = explode( '-', $date );

		return checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] );
	}
}
