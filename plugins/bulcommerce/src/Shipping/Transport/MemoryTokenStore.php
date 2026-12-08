<?php
/**
 * Access tokens kept for one PHP request only (tests, CLI).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Transport;

final class MemoryTokenStore implements TokenStore {

	/** @var array<string,array{token:string,expires_at:int}> */
	private array $tokens = array();

	public function __construct( private ?\Closure $clock = null ) {}

	public function get( string $key ): ?string {
		$entry = $this->tokens[ $key ] ?? null;
		return $entry && $entry['expires_at'] > $this->now() ? $entry['token'] : null;
	}

	public function set( string $key, string $token, int $expires_at ): void {
		$this->tokens[ $key ] = array(
			'token'      => $token,
			'expires_at' => $expires_at,
		);
	}

	public function forget( string $key ): void {
		unset( $this->tokens[ $key ] );
	}

	private function now(): int {
		return $this->clock ? (int) ( $this->clock )() : time();
	}
}
