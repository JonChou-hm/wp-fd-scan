<?php

namespace Heureka\HeurekaApi\Out;

use Heureka\Abstracts\AbstractRequest;

/**
 * PUT ssl.heureka.cz/api/cart/{API_ID}/v1/order/status
 *
 * Optional `transport` payload per Heureka spec:
 *   transport: {
 *     tracking_url:   string,  // URL to carrier's tracking page
 *     note:           string,  // Optional shipping note shown to customer
 *     expectDelivery: string,  // YYYY-MM-DD — expected delivery date
 *   }
 *
 * @see https://sluzby.heureka.cz/napoveda/marketplace-api/
 */
class PutOrderStatus extends AbstractRequest {

	const ENDPOINT = 'order/status';

	const KEY_TRANSPORT       = 'transport';
	const TRANSPORT_TRACKING  = 'tracking_url';
	const TRANSPORT_NOTE      = 'note';
	const TRANSPORT_EXPECT    = 'expectDelivery';

	/**
	 * Send order status update.
	 *
	 * @param int|string $order_id
	 * @param int        $status
	 * @param array      $transport Optional carrier tracking details:
	 *                              ['tracking_url' => '', 'note' => '', 'expectDelivery' => 'YYYY-MM-DD'].
	 *                              Unknown keys are ignored.
	 */
	public function do_request( $order_id, $status, array $transport = array() ) {
		$payload = array(
			'order_id' => $order_id,
			'status'   => $status,
		);

		$transport_payload = $this->build_transport_payload( $transport );
		if ( ! empty( $transport_payload ) ) {
			$payload[ self::KEY_TRANSPORT ] = $transport_payload;
		}

		return $this->call( self::ENDPOINT, self::METHOD_PUT, $payload );
	}

	/**
	 * Filter + sanitize the transport array so only spec-documented keys reach Heureka.
	 */
	private function build_transport_payload( array $transport ): array {
		$allowed = array(
			self::TRANSPORT_TRACKING,
			self::TRANSPORT_NOTE,
			self::TRANSPORT_EXPECT,
		);

		$filtered = array();
		foreach ( $allowed as $key ) {
			if ( isset( $transport[ $key ] ) && '' !== $transport[ $key ] ) {
				$filtered[ $key ] = (string) $transport[ $key ];
			}
		}

		return $filtered;
	}
}
