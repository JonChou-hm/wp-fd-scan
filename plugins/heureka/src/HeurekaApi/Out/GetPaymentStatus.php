<?php

namespace Heureka\HeurekaApi\Out;

use Heureka\Abstracts\AbstractRequest;

/**
 * @deprecated 2024-03-05 Heureka API changelog — `GET payment/status` is no longer used.
 * @see https://sluzby.heureka.cz/napoveda/api-changelog/
 */
class GetPaymentStatus extends AbstractRequest {

	const ENDPOINT = 'payment/status';

	public function do_request( $order_id ) {
		return $this->call(
			self::ENDPOINT,
			self::METHOD_GET,
			array( 'order_id' => $order_id )
		);
	}
}
