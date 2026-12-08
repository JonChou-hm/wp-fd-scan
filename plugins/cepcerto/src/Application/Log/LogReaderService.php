<?php
/** Read and sanitize technical logs. */

namespace CepCerto\Application\Log;

use CepCerto\Application\Contracts\LogFileProviderInterface;

final class LogReaderService {
	/** @var LogFileProviderInterface */
	private $files;

	public function __construct( LogFileProviderInterface $files ) {
		$this->files = $files;
	}

	/** @return array{file:string|false,rows:array,raw:string} */
	public function recent( $minutes = 10, $max_lines = 2000, $now = null ) {
		$file  = $this->files->latest();
		$lines = $this->read_lines( $file, $max_lines );
		$now   = null === $now ? time() : (int) $now;
		$cutoff = $now - ( max( 1, (int) $minutes ) * 60 );
		$rows   = array();
		$raw    = array();

		foreach ( $lines as $line ) {
			$parsed = $this->parse( $line );
			if ( $parsed && is_int( $parsed['ts'] ) && $parsed['ts'] < $cutoff ) {
				continue;
			}
			if ( ! $parsed ) {
				$parsed = array(
					'ts' => null, 'ts_str' => '', 'level' => 'RAW', 'endpoint' => '',
					'message' => $this->redact_text( (string) $line ), 'context' => '',
				);
			}
			$rows[] = $parsed;
			$raw[]  = $this->format_raw( $parsed );
		}

		return array( 'file' => $file, 'rows' => $rows, 'raw' => implode( "\n", $raw ) );
	}

	/** Return a sanitized copy of the complete latest log. */
	public function export() {
		$result = $this->recent( 5256000, PHP_INT_MAX, 0 );
		return array( 'file' => $result['file'], 'content' => $result['raw'] );
	}

	private function read_lines( $file, $max_lines ) {
		if ( ! is_string( $file ) || ! is_file( $file ) ) {
			return array();
		}
		$lines = @file( $file, FILE_IGNORE_NEW_LINES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file
		if ( ! is_array( $lines ) ) {
			return array();
		}
		return array_slice( $lines, max( 0, count( $lines ) - max( 1, (int) $max_lines ) ) );
	}

	private function parse( $line ) {
		$line = trim( (string) $line );
		if ( '' === $line ) {
			return null;
		}
		$pattern = '/^\[(?<date>\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] \[(?<level>[^\]]+)\] (?<message>.*?)(?:\s+(?<json>\{.*\}))?$/';
		if ( ! preg_match( $pattern, $line, $matches ) ) {
			return null;
		}
		$decoded = null;
		$context = '';
		$endpoint = '';
		if ( ! empty( $matches['json'] ) ) {
			$decoded = json_decode( (string) $matches['json'], true );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				$endpoint = $this->endpoint( $decoded );
				$context  = json_encode( $this->sanitize( $decoded ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			} else {
				$context = $this->redact_text( (string) $matches['json'] );
			}
		}
		$timestamp = strtotime( $matches['date'] . ' UTC' );
		return array(
			'ts' => false === $timestamp ? null : $timestamp,
			'ts_str' => $matches['date'] . ' UTC',
			'level' => strtoupper( (string) $matches['level'] ),
			'endpoint' => $endpoint,
			'message' => $this->redact_text( (string) $matches['message'] ),
			'context' => (string) $context,
		);
	}

	private function endpoint( $context ) {
		if ( ! is_array( $context ) ) {
			return '';
		}
		foreach ( array( 'url', 'endpoint' ) as $key ) {
			if ( isset( $context[ $key ] ) && is_string( $context[ $key ] ) ) {
				return trim( $context[ $key ] );
			}
		}
		return '';
	}

	private function sanitize( $value ) {
		if ( is_array( $value ) ) {
			$output = array();
			foreach ( $value as $key => $item ) {
				$output[ $key ] = in_array( strtolower( (string) $key ), $this->sensitive_keys(), true ) ? '***' : $this->sanitize( $item );
			}
			return $output;
		}
		if ( is_string( $value ) ) {
			$decoded = json_decode( trim( $value ), true );
			if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) {
				return $this->sanitize( $decoded );
			}
			return $this->redact_text( $value );
		}
		return $value;
	}

	private function redact_text( $text ) {
		$keys = implode( '|', array_map( 'preg_quote', $this->sensitive_keys() ) );
		return preg_replace( '/(["\']?(?:' . $keys . ')["\']?\s*[:=]\s*)["\']?[^,}\s"\']+["\']?/i', '$1***', (string) $text );
	}

	private function format_raw( array $row ) {
		if ( 'RAW' === $row['level'] ) {
			return (string) $row['message'];
		}
		$line = '[' . substr( (string) $row['ts_str'], 0, 19 ) . '] [' . $row['level'] . '] ' . $row['message'];
		return '' !== $row['context'] ? $line . ' ' . str_replace( "\n", '', $row['context'] ) : $line;
	}

	private function sensitive_keys() {
		return array(
			'api_key', 'token', 'authorization', 'token_cliente_postagem', 'cpf', 'cnpj',
			'cpf_cnpj_destinatario', 'cpf_cnpj_remetente', 'email', 'email_cliente',
			'email_destinatario', 'email_remetente', 'nome', 'nome_cliente', 'nome_destinatario',
			'nome_remetente', 'phone', 'telefone', 'whatsapp', 'whatsapp_destinatario',
			'whatsapp_remetente', 'logradouro', 'logradouro_destinatario', 'logradouro_remetente',
			'bairro', 'bairro_destinatario', 'bairro_remetente', 'numero_endereco_destinatario',
			'numero_endereco_remetente', 'complemento_destinatario', 'complemento_remetente',
			'pix', 'copia_cola', 'qr_code',
		);
	}
}
