<?php

namespace Neuroon\Connector\Connect;

use Opis\JsonSchema\Validator;

defined( 'ABSPATH' ) || exit;

final class ConnectContract {
	private const FILE = 'plugin-connect.v1.json';

	private static $contract;

	public static function valid( string $message, $payload ): bool {
		$data   = json_decode( (string) wp_json_encode( $payload ) );
		$result = ( new Validator() )->validate( $data, self::schema_of( $message ) );
		return $result->isValid();
	}

	private static function schema_of( string $message ) {
		if ( null === self::$contract ) {
			self::$contract = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/contracts/' . self::FILE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		return self::$contract->messages->{ $message }->schema;
	}
}
