<?php

namespace Heureka\HeurekaApi\Out;

use Heureka\Abstracts\AbstractRequest;

/**
 * POST ssl.heureka.cz/api/cart/{API_ID}/1/order/invoice
 *
 * @deprecated 2024-03-05 Heureka API changelog — endpoint is no longer used.
 * @see https://sluzby.heureka.cz/napoveda/api-changelog/
 */
class PostOrderInvoice extends AbstractRequest {

	const ENDPOINT = 'order/invoice';

	const MAX_INVOICE_SIZE_BYTES = 3 * 1024 * 1024;

	public function do_request( $order_id, $path ) {
		if ( ! is_string( $path ) || '' === $path || ! file_exists( $path ) || ! is_readable( $path ) ) {
			return new \WP_Error(
				'heureka_invoice_not_found',
				sprintf( 'Invoice file not found or not readable: %s', (string) $path )
			);
		}

		$size = (int) filesize( $path );
		if ( $size > self::MAX_INVOICE_SIZE_BYTES ) {
			return new \WP_Error(
				'heureka_invoice_too_large',
				sprintf(
					'Invoice file exceeds Heureka limit of %d bytes (actual: %d bytes).',
					self::MAX_INVOICE_SIZE_BYTES,
					$size
				)
			);
		}

		return $this->call(
			self::ENDPOINT,
			self::METHOD_POST_MULTIPART,
			array(
				'order_id' => $order_id,
				'invoice'  => $path,
			)
		);
	}
}
