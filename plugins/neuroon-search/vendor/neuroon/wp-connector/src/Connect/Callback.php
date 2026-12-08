<?php

namespace Neuroon\Connector\Connect;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Connection\Verifier;
use Neuroon\Connector\Transport\HttpGateway;

defined( 'ABSPATH' ) || exit;

final class Callback {
	private $pending;
	private $metadata;
	private $verifier;
	private $connection;
	private $browser;
	private $gateway;

	public function __construct( PendingRequest $pending, Metadata $metadata, Verifier $verifier, Connection $connection, Browser $browser, HttpGateway $gateway ) {
		$this->pending    = $pending;
		$this->metadata   = $metadata;
		$this->verifier   = $verifier;
		$this->connection = $connection;
		$this->browser    = $browser;
		$this->gateway    = $gateway;
	}

	public function login(): void {
		auth_redirect();
	}

	public function handle(): void {
		Module::require_capability();
		$this->browser->no_referrer();
		$pending = $this->pending->load();
		if ( '' !== $this->query( 'error' ) ) {
			$this->refuse_error( $pending );
		}
		$this->check_return( $pending );
		$this->redeem( $pending );
	}

	private function refuse_error( ?array $pending ): void {
		if ( null === $pending || ! $this->state_and_link_match( $pending ) ) {
			Outcome::finish( Messages::unknown_return() );
		}
		if ( $this->query( 'iss' ) !== $pending['issuer'] ) {
			Outcome::finish( Messages::other_environment() );
		}
		if ( ! $this->pending->claim() ) {
			Outcome::finish( Messages::unknown_return() );
		}
		$this->leave( Messages::from_error( $this->query( 'error' ), $this->query( 'neuroon_error' ) ) );
	}

	private function check_return( ?array $pending ): void {
		if ( null === $pending ) {
			$this->leave( Messages::already_used( $this->connection->is_connected() ) );
		}
		if ( ! $this->state_and_link_match( $pending ) ) {
			Outcome::finish( Messages::expired() );
		}
		if ( $this->query( 'iss' ) !== $pending['issuer'] ) {
			Outcome::finish( Messages::other_environment() );
		}
		if ( ! $this->pending->claim() ) {
			$this->leave( Messages::expired() );
		}
	}

	private function redeem( array $pending ): void {
		$code = $this->query( 'code' );
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{43}$/', $code ) ) {
			$this->leave( Messages::expired() );
		}
		$metadata = $this->metadata->for_issuer( $pending['issuer'] );
		if ( null === $metadata ) {
			$this->leave( Messages::unavailable() );
		}
		$token = FormBody::post(
			$this->gateway,
			$metadata['token_endpoint'],
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'redirect_uri'  => $pending['redirect_uri'],
				'client_id'     => Module::CLIENT_ID,
				'code_verifier' => $pending['code_verifier'],
			)
		);
		$body = $token->body();
		if ( 200 !== $token->status() || null === $body || ! ConnectContract::valid( 'token_response', $body ) ) {
			$this->leave( Messages::from_body( $body ) );
		}
		$key      = (string) $body['access_token'];
		$shop_id  = (string) $body['shop_id'];
		$verified = $this->verifier->verify( $key );
		if ( is_wp_error( $verified ) || (string) $verified['shopId'] !== $shop_id ) {
			$this->leave( Messages::verification_failed() );
		}
		$this->connection->store( $shop_id, $key, (string) $verified['verificationCode'] );
		do_action( 'neuroon_connector_connected', $shop_id, 'connect_button' );
		$this->leave( Messages::connected() );
	}

	private function state_and_link_match( array $pending ): bool {
		return hash_equals( (string) $pending['state'], $this->query( 'state' ) ) && $this->cookie_matches( $pending );
	}

	private function cookie_matches( array $pending ): bool {
		$cookie = $this->cookie();
		return '' !== $cookie
			&& hash_equals( (string) $pending['cookie_digest'], hash( 'sha256', $cookie ) )
			&& (int) $pending['user_id'] === get_current_user_id();
	}

	private function leave( array $notice ): void {
		$this->browser->clear_link();
		$this->browser->no_referrer();
		Outcome::finish( $notice );
	}

	private function cookie(): string {
		return $this->browser->link_cookie();
	}

	private function query( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}
}
