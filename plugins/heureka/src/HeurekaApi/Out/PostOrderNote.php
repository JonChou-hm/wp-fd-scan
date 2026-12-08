<?php

namespace Heureka\HeurekaApi\Out;

use Heureka\Abstracts\AbstractRequest;

/**
 * POST ssl.heureka.cz/api/cart/{API_ID}/1/order/note
 *
 * @deprecated 2024-03-05 Heureka API changelog — endpoint is no longer used.
 * @see https://sluzby.heureka.cz/napoveda/api-changelog/
 */
class PostOrderNote extends AbstractRequest {

	const ENDPOINT = 'order/note';

	const MAX_NOTE_LENGTH = 1000;

	public function do_request( $order_id, $note ) {
		return $this->call(
			self::ENDPOINT,
			self::METHOD_POST,
			array(
				'order_id' => $order_id,
				'note'     => mb_substr( (string) $note, 0, self::MAX_NOTE_LENGTH, 'UTF-8' ),
			)
		);
	}
}
