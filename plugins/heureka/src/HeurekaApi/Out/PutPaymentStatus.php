<?php

namespace Heureka\HeurekaApi\Out;

use Heureka\Abstracts\AbstractRequest;

/**
 * PUT ssl.heureka.cz/api/cart/{API_ID}/1/payment/status
 *
 * @deprecated 2024-03-05 Heureka API changelog — endpoint no longer accepts PUT
 * (returns HTTP 405). Payment confirmation now flows through `PUT order/status`
 * with status code 9 (delivered/completed). The merchant maps their WC paid
 * status to Heureka status 9 in marketplace settings.
 *
 * @see https://sluzby.heureka.cz/napoveda/api-changelog/
 */
class PutPaymentStatus extends AbstractRequest {

	const ENDPOINT = 'payment/status';

	public function do_request( $order_id, $status, $date = null ) {
		if ( ! is_string( $date ) || ! $this->is_valid_date( $date ) ) {
			$date = date( 'Y-m-d' );
		}

		return $this->call(
			self::ENDPOINT,
			self::METHOD_PUT,
			array(
				'order_id' => $order_id,
				'status'   => $status,
				'date'     => $date,
			)
		);
	}

	/**
	 * Validate YYYY-MM-DD format + real calendar date.
	 */
	private function is_valid_date( string $date ): bool {
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}

		$parts = explode( '-', $date );

		return checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] );
	}
}
