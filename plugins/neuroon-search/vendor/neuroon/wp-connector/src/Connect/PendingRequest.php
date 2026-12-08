<?php

namespace Neuroon\Connector\Connect;

use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Support\Crypto;

defined( 'ABSPATH' ) || exit;

final class PendingRequest {
	private const OPTION   = 'nrn_connector_oauth_pending';
	private const LIFETIME = 1800;

	private $clock;

	public function __construct( Clock $clock ) {
		$this->clock = $clock;
	}

	public function save( array $fields ): void {
		$fields['expires_at'] = $this->clock->now()->getTimestamp() + self::LIFETIME;
		update_option( self::OPTION, Crypto::encrypt( (string) wp_json_encode( $fields ) ), false );
	}

	public function load(): ?array {
		$stored = (string) get_option( self::OPTION, '' );
		if ( '' === $stored ) {
			return null;
		}
		$fields = json_decode( Crypto::decrypt( $stored ), true );
		if ( ! is_array( $fields ) || ! isset( $fields['expires_at'] ) || $this->clock->now()->getTimestamp() >= (int) $fields['expires_at'] ) {
			$this->forget();
			return null;
		}
		return $fields;
	}

	public function forget(): void {
		delete_option( self::OPTION );
	}

	public function claim(): bool {
		return delete_option( self::OPTION );
	}
}
