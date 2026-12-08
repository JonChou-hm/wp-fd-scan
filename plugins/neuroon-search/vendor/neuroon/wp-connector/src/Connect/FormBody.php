<?php

namespace Neuroon\Connector\Connect;

use Neuroon\Connector\Transport\HttpGateway;
use Neuroon\Connector\Transport\Response;

defined( 'ABSPATH' ) || exit;

final class FormBody {
	private const TIMEOUT = 15;

	public static function post( HttpGateway $gateway, string $url, array $fields ): Response {
		return $gateway->request(
			'POST',
			$url,
			array(
				'Content-Type' => 'application/x-www-form-urlencoded',
				'Accept'       => 'application/json',
			),
			self::encode( $fields ),
			self::TIMEOUT
		);
	}

	public static function encode( array $fields ): string {
		$pairs = array();
		foreach ( $fields as $name => $value ) {
			$is_list = is_array( $value );
			foreach ( (array) $value as $item ) {
				$pairs[] = rawurlencode( $name . ( $is_list ? '[]' : '' ) ) . '=' . rawurlencode( (string) $item );
			}
		}
		return implode( '&', $pairs );
	}
}
