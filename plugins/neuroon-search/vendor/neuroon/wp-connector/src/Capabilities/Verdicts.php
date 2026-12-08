<?php

namespace Neuroon\Connector\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Verdicts {
	private const DENIED_TTL = 600;
	private const MAX_TTL    = 43200;
	private const MIN_TTL    = 60;

	private $capabilities;
	private $facts;
	private $min_version;

	private function __construct( array $capabilities, array $facts, string $min_version ) {
		$this->capabilities = $capabilities;
		$this->facts        = $facts;
		$this->min_version  = $min_version;
	}

	public static function from_body( array $body, \DateTimeImmutable $now ): self {
		$min_version = isset( $body['connector']['minVersion'] ) && is_string( $body['connector']['minVersion'] ) ? $body['connector']['minVersion'] : '';
		if ( '' === $min_version ) {
			throw new \InvalidArgumentException( 'connector.minVersion is missing' );
		}
		return new self( self::index( $body, 'capabilities', 'name' ), self::index( $body, 'facts', 'type' ), $min_version );
	}

	public static function from_array( array $data ): self {
		if ( ! isset( $data['capabilities'], $data['facts'], $data['minVersion'] ) || ! is_array( $data['capabilities'] ) || ! is_array( $data['facts'] ) ) {
			throw new \InvalidArgumentException( 'the cached verdicts are malformed' );
		}
		return new self( $data['capabilities'], $data['facts'], (string) $data['minVersion'] );
	}

	public function capability( string $name ): ?array {
		return $this->capabilities[ $name ] ?? null;
	}

	public function fact( string $type ): ?array {
		return $this->facts[ $type ] ?? null;
	}

	public function any_allowed(): bool {
		foreach ( $this->capabilities as $row ) {
			if ( $row['allowed'] ) {
				return true;
			}
		}
		return false;
	}

	public function ttl_seconds( \DateTimeImmutable $now ): int {
		if ( ! $this->any_allowed() ) {
			return self::DENIED_TTL;
		}
		$earliest = null;
		foreach ( $this->capabilities as $row ) {
			if ( $row['allowed'] && null !== $row['allowedUntil'] ) {
				$remaining = ( new \DateTimeImmutable( $row['allowedUntil'] ) )->getTimestamp() - $now->getTimestamp();
				$earliest  = null === $earliest ? $remaining : min( $earliest, $remaining );
			}
		}
		$ttl = null === $earliest ? self::MAX_TTL : min( self::MAX_TTL, $earliest );
		return max( self::MIN_TTL, $ttl );
	}

	public function min_version(): string {
		return $this->min_version;
	}

	public function to_array(): array {
		return array(
			'capabilities' => $this->capabilities,
			'facts'        => $this->facts,
			'minVersion'   => $this->min_version,
		);
	}

	private static function index( array $body, string $list, string $key ): array {
		if ( ! isset( $body[ $list ] ) || ! is_array( $body[ $list ] ) ) {
			throw new \InvalidArgumentException( esc_html( $list ) . ' is missing' );
		}
		$indexed = array();
		foreach ( $body[ $list ] as $row ) {
			if ( ! is_array( $row ) || empty( $row[ $key ] ) || ! isset( $row['allowed'] ) || ! is_bool( $row['allowed'] ) ) {
				throw new \InvalidArgumentException( 'malformed row in ' . esc_html( $list ) );
			}
			$until = isset( $row['allowedUntil'] ) && is_string( $row['allowedUntil'] ) ? $row['allowedUntil'] : null;
			if ( null !== $until ) {
				try {
					new \DateTimeImmutable( $until );
				} catch ( \Exception $e ) {
					throw new \InvalidArgumentException( 'invalid allowedUntil in ' . esc_html( $list ) );
				}
			}
			$indexed[ (string) $row[ $key ] ] = array(
				'allowed'      => $row['allowed'],
				'allowedUntil' => $until,
			);
		}
		return $indexed;
	}
}
