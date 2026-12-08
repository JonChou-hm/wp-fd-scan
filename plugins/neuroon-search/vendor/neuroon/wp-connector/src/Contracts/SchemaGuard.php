<?php

namespace Neuroon\Connector\Contracts;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

defined( 'ABSPATH' ) || exit;

final class SchemaGuard {
	private $contracts_dir;
	private $schemas = array();

	public function __construct( string $contracts_dir ) {
		$this->contracts_dir = rtrim( $contracts_dir, '/\\' );
	}

	public function validate( string $contract_file, array $payload ): ?string {
		$data   = json_decode( (string) wp_json_encode( $payload ) );
		$result = ( new Validator() )->validate( $data, $this->schema_of( $contract_file ) );
		if ( $result->isValid() ) {
			return null;
		}
		return 'schema:' . $this->path_of( $result->error() );
	}

	private function schema_of( string $contract_file ) {
		if ( ! isset( $this->schemas[ $contract_file ] ) ) {
			$path = $this->contracts_dir . '/' . $contract_file;
			if ( ! is_readable( $path ) ) {
				throw new \RuntimeException( 'contract file not found: ' . esc_html( $contract_file ) );
			}
			$contract = json_decode( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads a local contract file, not a URL
			if ( ! is_object( $contract ) || ! isset( $contract->schema ) ) {
				throw new \RuntimeException( 'contract file has no schema: ' . esc_html( $contract_file ) );
			}
			$this->schemas[ $contract_file ] = $this->for_pcre( $contract->schema );
		}
		return $this->schemas[ $contract_file ];
	}

	private function for_pcre( $node ) {
		if ( is_array( $node ) ) {
			return array_map( array( $this, 'for_pcre' ), $node );
		}
		if ( ! is_object( $node ) ) {
			return $node;
		}
		foreach ( get_object_vars( $node ) as $key => $value ) {
			$node->{$key} = 'pattern' === $key && is_string( $value ) ? $this->pcre_pattern( $value ) : $this->for_pcre( $value );
		}
		return $node;
	}

	private function pcre_pattern( string $pattern ): string {
		return (string) preg_replace_callback(
			'/\\\\\\\\|\\\\u([0-9A-Fa-f]{4})/',
			static function ( array $found ) {
				return isset( $found[1] ) ? '\\x{' . $found[1] . '}' : $found[0];
			},
			$pattern
		);
	}

	private function path_of( $error ): string {
		$keys = array_keys( ( new ErrorFormatter() )->formatKeyed( $error ) );
		$path = isset( $keys[0] ) ? trim( str_replace( '/', '.', (string) $keys[0] ), '.' ) : '';
		return '' === $path ? 'root' : $path;
	}
}
