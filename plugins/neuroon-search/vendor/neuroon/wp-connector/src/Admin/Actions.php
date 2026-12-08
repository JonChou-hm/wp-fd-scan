<?php

namespace Neuroon\Connector\Admin;

use Neuroon\Connector\Capabilities\Capabilities;
use Neuroon\Connector\Connect\Revoker;
use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Consent\AcceptResult;
use Neuroon\Connector\Consent\MerchantSwitch;
use Neuroon\Connector\Connection\Verifier;
use Neuroon\Connector\Consent\Notice;
use Neuroon\Connector\Registry\Registry;

defined( 'ABSPATH' ) || exit;

final class Actions {
	private $merchant;
	private $capabilities;
	private $connection;
	private $verifier;
	private $registry;
	private $revoker;

	public function __construct( MerchantSwitch $merchant, Capabilities $capabilities, ?Connection $connection = null, ?Verifier $verifier = null, ?Registry $registry = null, ?Revoker $revoker = null ) {
		$this->merchant     = $merchant;
		$this->capabilities = $capabilities;
		$this->connection   = $connection;
		$this->verifier     = $verifier;
		$this->registry     = $registry;
		$this->revoker      = $revoker;
	}

	public function connect( array $post ): array {
		$this->require_connection();
		$key     = isset( $post['nrn_connector_api_key'] ) ? (string) $post['nrn_connector_api_key'] : '';
		$refusal = $this->key_refusal( $key );
		if ( '' !== $refusal ) {
			return $this->notice( 'error', $refusal );
		}
		$verified = $this->verifier->verify( $key );
		if ( is_wp_error( $verified ) ) {
			return $this->notice( 'error', $this->verification_refusal( $verified ) );
		}
		$this->connection->store( $verified['shopId'], $key, $verified['verificationCode'] );
		do_action( 'neuroon_connector_connected', $verified['shopId'], 'api_key' );
		/* translators: %s: Neuroon shop identifier */
		return $this->notice( 'success', sprintf( __( 'Connected to shop %s.', 'neuroon-connector' ), $verified['shopId'] ) );
	}

	private function key_refusal( string $key ): string {
		if ( '' === $key ) {
			return __( 'Enter your API key.', 'neuroon-connector' );
		}
		if ( 1 !== preg_match( '/^sk_\w{7,}$/', $key ) ) {
			return __( 'The API key must start with "sk_" and have no spaces.', 'neuroon-connector' );
		}
		return '';
	}

	private function verification_refusal( $error ): string {
		/* translators: %s: reason the verification failed */
		$message = sprintf( __( 'Verification failed: %s', 'neuroon-connector' ), $error->get_error_message() );
		if ( $this->connection->is_connected() ) {
			$message .= ' ' . __( 'Your store is still connected with the previous API Key.', 'neuroon-connector' );
		}
		return $message;
	}

	public function disconnect(): array {
		$this->require_connection();
		$refusal = $this->disconnect_refusal();
		if ( null !== $refusal ) {
			return $refusal;
		}
		$shop_id = $this->connection->shop_id();
		$api_key = $this->connection->api_key();
		if ( null !== $this->revoker ) {
			$this->revoker->revoke( $api_key );
		}
		if ( $this->merchant->is_on() || $this->merchant->has_pending_acceptance() ) {
			$this->merchant->revoke();
		}
		return $this->disconnect_outcome( $shop_id, $api_key );
	}

	private function disconnect_refusal(): ?array {
		if ( $this->search_manages() ) {
			return $this->notice( 'error', __( 'Neuroon Search manages this connection. Disconnect the store from its screen.', 'neuroon-connector' ) );
		}
		if ( ! $this->connection->is_connected() ) {
			return $this->notice( 'error', __( 'This store is not connected to Neuroon.', 'neuroon-connector' ) );
		}
		return $this->connection->site_url_changed() ? $this->notice( 'error', __( 'This site is not the address Neuroon has for this store. Nothing has been sent: choose "I moved to this address" or "It is a copy (testing or staging)" first.', 'neuroon-connector' ) ) : null;
	}

	private function disconnect_outcome( string $shop_id, string $api_key ): array {
		if ( $this->merchant->has_pending_revocation_for( $shop_id ) ) {
			$this->connection->clear();
			return $this->notice( 'warning', __( 'Disconnected on this site. Neuroon has not confirmed yet that the sharing is off; it will be retried in the background.', 'neuroon-connector' ) );
		}
		$remote = $this->verifier->unverify( $shop_id, $api_key );
		$this->connection->clear();
		if ( is_wp_error( $remote ) ) {
			/* translators: %s: reason Neuroon could not be notified */
			return $this->notice( 'warning', sprintf( __( 'Disconnected on this site. Neuroon could not be notified (%s).', 'neuroon-connector' ), $remote->get_error_message() ) );
		}
		return $this->notice( 'success', __( 'Disconnected.', 'neuroon-connector' ) );
	}

	public function site_copy(): array {
		$this->require_connection();
		if ( ! $this->connection->is_connected() ) {
			return $this->notice( 'error', __( 'This store is not connected to Neuroon.', 'neuroon-connector' ) );
		}
		$this->connection->clear();
		return $this->notice( 'success', __( 'Disconnected on this site only. Neuroon was not notified, so the store it was copied from stays connected.', 'neuroon-connector' ) );
	}

	private function search_manages(): bool {
		return null !== $this->registry && $this->registry->search_manages_connection();
	}

	private function require_connection(): void {
		if ( null === $this->connection || null === $this->verifier ) {
			throw new \LogicException( 'the connection actions are not wired' );
		}
	}

	public function accept( array $post, int $user_id ): array {
		if ( empty( $post['nrn_connector_accept_notice'] ) ) {
			return $this->notice( 'error', __( 'Tick the box to accept the text.', 'neuroon-connector' ) );
		}
		if ( ! isset( $post['nrn_connector_notice_version'] ) || Notice::CURRENT_VERSION !== $post['nrn_connector_notice_version'] ) {
			return $this->notice( 'error', __( 'The text changed. Reload the page and read it again.', 'neuroon-connector' ) );
		}
		$result = $this->merchant->accept( $user_id );
		switch ( $result->status() ) {
			case AcceptResult::ACCEPTED:
				do_action( 'neuroon_connector_consent_accepted', $this->connection->shop_id() );
				return $this->notice( 'success', __( 'Turned on.', 'neuroon-connector' ) );
			case AcceptResult::PENDING:
				return $this->notice( 'warning', __( 'Neuroon could not confirm the acceptance. It stays off and will be retried in the background.', 'neuroon-connector' ) );
			case AcceptResult::REVOKED_MEANWHILE:
				return $this->notice( 'warning', __( 'The switch was turned off meanwhile. It stays off.', 'neuroon-connector' ) );
			case AcceptResult::NOT_CONNECTED:
				return $this->notice( 'error', __( 'This store is not connected to Neuroon.', 'neuroon-connector' ) );
			default:
				/* translators: %s: reason Neuroon gave for refusing the acceptance */
				return $this->notice( 'error', sprintf( __( 'Neuroon refused the acceptance (%s). Check the connection.', 'neuroon-connector' ), $result->reason() ) );
		}
	}

	public function revoke(): array {
		$this->merchant->revoke();
		$shop_id = $this->connection->shop_id();
		$refusal = $this->merchant->revocation_refusal_for( $shop_id );
		if ( null !== $refusal ) {
			return $this->notice( 'warning', $this->refusal_message( $refusal['status'] ) );
		}
		if ( $this->merchant->has_pending_revocation_for( $shop_id ) ) {
			return $this->notice( 'warning', __( 'Turned off. Neuroon will be notified as soon as it answers.', 'neuroon-connector' ) );
		}
		return $this->notice( 'success', __( 'Turned off. Neuroon was notified.', 'neuroon-connector' ) );
	}

	public function open_screen(): void {
		$this->capabilities->refresh_if_stale();
	}

	public function refresh_capabilities(): array {
		if ( null === $this->capabilities->refresh() ) {
			/* translators: %s: reason the capabilities check failed */
			return $this->notice( 'error', sprintf( __( 'Capabilities could not be checked (%s).', 'neuroon-connector' ), $this->capabilities->last_error() ) );
		}
		return $this->notice( 'success', __( 'Capabilities checked.', 'neuroon-connector' ) );
	}

	private function refusal_message( int $status ): string {
		if ( 0 === $status ) {
			return __( 'Turned off in this store. Neuroon could not be notified because the key of this store cannot be read. Connect the store again.', 'neuroon-connector' );
		}
		/* translators: %d: HTTP status Neuroon answered to the revocation */
		return sprintf( __( 'Turned off in this store. Neuroon refused the notice (HTTP %d), so it may still hold the acceptance. Check the connection.', 'neuroon-connector' ), $status );
	}

	private function notice( string $type, string $message ): array {
		return array(
			'type'    => $type,
			'message' => $message,
		);
	}
}
