<?php

namespace Neuroon\Connector\Privacy;

use Neuroon\Connector\Contracts\SchemaGuard;
use Neuroon\Connector\Identity\Identity;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Transport\Route;
use Neuroon\Connector\Transport\Sender;

defined( 'ABSPATH' ) || exit;

final class Relay {
	private const TIMEOUT = 25;
	private const SCOPES  = array( 'contact', 'billing_identity' );

	private $sender;
	private $guard;
	private $identity;
	private $clock;

	public function __construct( Sender $sender, SchemaGuard $guard, Identity $identity, Clock $clock ) {
		$this->sender   = $sender;
		$this->guard    = $guard;
		$this->identity = $identity;
		$this->clock    = $clock;
	}

	public function customer_id_of( string $email ): ?string {
		$user = get_user_by( 'email', $email );
		return $user ? $this->identity->customer_id_of_user( $user ) : null;
	}

	public function request( Route $route, string $email, string $answer_key ) {
		$clean = sanitize_email( $email );
		if ( '' === $clean ) {
			return new \WP_Error( 'neuroon_privacy_invalid', __( 'The email address of the request is not valid.', 'neuroon-connector' ) );
		}
		$body = array(
			'contract' => 'plugin-privacy-request/1',
			'email'    => $clean,
		);
		$id   = $this->customer_id_of( $clean );
		if ( null !== $id ) {
			$body['externalCustomerId'] = $id;
		}
		$body['requestedAt'] = $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' );
		if ( null !== $this->guard->validate( 'plugin-privacy-request.v1.json', $body ) ) {
			return new \WP_Error( 'neuroon_privacy_invalid', __( 'The request could not be built.', 'neuroon-connector' ) );
		}
		$key      = 'privacy:' . $answer_key . ':' . $body['requestedAt'];
		$response = $this->sender->send_raw( $route, $body, '', $key, self::TIMEOUT );
		$answer   = $response->body();
		if ( 200 !== $response->status() || ! is_array( $answer ) || ! $this->documented( $answer, $answer_key ) ) {
			return new \WP_Error( 'neuroon_privacy_unavailable', __( 'Neuroon could not complete the request right now. Nothing was changed. Try again later.', 'neuroon-connector' ) );
		}
		return $answer;
	}

	private function documented( array $answer, string $answer_key ): bool {
		foreach ( array( 'matched', 'scope', 'receiptId', 'export', 'erasure' ) as $key ) {
			if ( ! array_key_exists( $key, $answer ) ) {
				return false;
			}
		}
		if ( ! is_bool( $answer['matched'] ) ) {
			return false;
		}
		if ( ! $answer['matched'] ) {
			return true;
		}
		return is_string( $answer['receiptId'] ) && '' !== $answer['receiptId']
			&& in_array( $answer['scope'], self::SCOPES, true )
			&& is_array( $answer[ $answer_key ] );
	}
}
