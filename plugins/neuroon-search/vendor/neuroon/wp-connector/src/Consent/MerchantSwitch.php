<?php

namespace Neuroon\Connector\Consent;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Connection\Credentials;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Support\Crypto;
use Neuroon\Connector\Transport\Policy;
use Neuroon\Connector\Transport\Response;
use Neuroon\Connector\Transport\Scheduler;

defined( 'ABSPATH' ) || exit;

final class MerchantSwitch {
	private const SHARE              = 'nrn_connector_share_store_facts';
	private const AT                 = 'nrn_connector_share_store_facts_at';
	private const BY                 = 'nrn_connector_share_store_facts_by';
	private const NOTICE             = 'nrn_connector_notice_version';
	private const SHOP               = 'nrn_connector_accepted_shop_id';
	private const PENDING_REVOCATION = 'nrn_connector_pending_revocation';
	private const PENDING_ACCEPTANCE = 'nrn_connector_pending_acceptance';
	private const REVOCATION_REFUSED = 'nrn_connector_revocation_refused';
	private const ATTEMPTS           = 'nrn_connector_consent_attempts';
	private const SYNC_HOOK          = 'nrn_connector_sync_consent';
	private const DELIVERY_HOOK      = 'nrn_connector_deliver_fact';
	private const FOREVER            = 43200;
	private const REAFFIRM_THROTTLE  = 'nrn_connector_reaffirm_throttle';
	private const BAD_REQUEST_LIMIT  = 5;

	private $connection;
	private $relay;
	private $scheduler;
	private $clock;

	public function __construct( Connection $connection, MerchantRelay $relay, Scheduler $scheduler, Clock $clock ) {
		$this->connection = $connection;
		$this->relay      = $relay;
		$this->scheduler  = $scheduler;
		$this->clock      = $clock;
	}

	public function boot(): void {
		add_action( 'neuroon_connector_disconnecting', array( $this, 'on_disconnecting' ) );
		add_action( self::SYNC_HOOK, array( $this, 'sync_pending' ) );
	}

	public function is_on(): bool {
		return (bool) get_option( self::SHARE, false )
			&& $this->connection->is_connected()
			&& get_option( self::SHOP, '' ) === $this->connection->shop_id();
	}

	public function standing(): string {
		if ( ! (bool) get_option( self::SHARE, false ) ) {
			return 'off';
		}
		return get_option( self::SHOP, '' ) === $this->connection->shop_id() ? 'on' : 'shop_changed';
	}

	public function accepted_at(): ?string {
		$value = get_option( self::AT, '' );
		return '' === $value || false === $value ? null : (string) $value;
	}

	public function accepted_by(): ?string {
		$value = get_option( self::BY, '' );
		return '' === $value || false === $value ? null : (string) $value;
	}

	public function notice_version(): ?string {
		$value = get_option( self::NOTICE, '' );
		return '' === $value || false === $value ? null : (string) $value;
	}

	public function has_pending_acceptance(): bool {
		return is_array( get_option( self::PENDING_ACCEPTANCE, null ) );
	}

	public function has_pending_revocation(): bool {
		return array() !== $this->pending_revocations();
	}

	public function has_pending_revocation_for( string $shop_id ): bool {
		return isset( $this->pending_revocations()[ $shop_id ] );
	}

	public function revocation_refusal(): ?array {
		$refusal = get_option( self::REVOCATION_REFUSED, null );
		return is_array( $refusal ) ? $refusal : null;
	}

	public function revocation_refusal_for( string $shop_id ): ?array {
		$refusal = $this->revocation_refusal();
		return null !== $refusal && isset( $refusal['shop_id'] ) && $refusal['shop_id'] === $shop_id ? $refusal : null;
	}

	public function accept( int $user_id ): AcceptResult {
		if ( ! $this->connection->is_connected() ) {
			return AcceptResult::not_connected();
		}
		$notice = Notice::current( get_locale() );
		$body   = $notice->to_body( $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' ), (string) $user_id );
		return $this->put( $body );
	}

	public function reaffirm(): void {
		if ( ! $this->is_on() || false !== get_transient( self::REAFFIRM_THROTTLE ) ) {
			return;
		}
		set_transient( self::REAFFIRM_THROTTLE, 1, 10 * MINUTE_IN_SECONDS );
		$notice = Notice::current( get_locale() );
		if ( $notice->version() !== $this->notice_version() ) {
			$this->turn_off();
			return;
		}
		$this->put( $notice->to_body( (string) $this->accepted_at(), (string) $this->accepted_by() ) );
	}

	public function revoke(): void {
		$this->revoke_with( $this->connection->credentials() );
	}

	public function on_disconnecting( $shop_id ): void {
		if ( (bool) get_option( self::SHARE, false ) || $this->has_pending_acceptance() ) {
			$this->revoke_with( $this->connection->credentials() );
		}
	}

	public function retry_pending_revocations(): void {
		foreach ( $this->pending_revocations() as $pending ) {
			$this->retry_revocation( $pending );
		}
	}

	public function sync_pending(): void {
		$this->retry_pending_revocations();
		$acceptance = get_option( self::PENDING_ACCEPTANCE, null );
		if ( is_array( $acceptance ) ) {
			$this->retry_acceptance( $acceptance );
		}
		if ( $this->has_pending_revocation() || $this->has_pending_acceptance() ) {
			$this->schedule_sync();
			return;
		}
		delete_option( self::ATTEMPTS );
	}

	private function put( array $body ): AcceptResult {
		$response = $this->relay->put( $body );
		if ( 200 === $response->status() ) {
			$settled = $this->settle( $response, $body );
			if ( null !== $settled ) {
				return $settled;
			}
		} elseif ( $this->is_definitive( $response ) ) {
			delete_option( self::PENDING_ACCEPTANCE );
			return AcceptResult::refused( $this->refusal_reason( $response ) );
		}
		update_option(
			self::PENDING_ACCEPTANCE,
			array(
				'shop_id' => $this->connection->shop_id(),
				'body'    => $body,
			),
			false
		);
		$this->schedule_sync();
		return AcceptResult::pending( 'http_' . $response->status() );
	}

	private function settle( Response $response, array $body ): ?AcceptResult {
		$state = isset( $response->body()['state'] ) ? $response->body()['state'] : '';
		if ( 'accepted' === $state ) {
			return $this->apply_accepted( $response->body(), $body );
		}
		if ( 'revoked' === $state ) {
			delete_option( self::PENDING_ACCEPTANCE );
			return AcceptResult::revoked_meanwhile();
		}
		return null;
	}

	private function apply_accepted( array $answer, array $body ): AcceptResult {
		$this->forget_pending_revocation( $this->connection->shop_id() );
		$this->forget_refusal_of( $this->connection->shop_id() );
		update_option( self::SHARE, true );
		update_option( self::AT, $this->text_of( $answer, 'acceptedAt', $body['acceptedAt'] ) );
		update_option( self::BY, $this->text_of( $answer, 'acceptedBy', $body['acceptedBy'] ) );
		update_option( self::NOTICE, $this->text_of( $answer, 'noticeVersion', $body['noticeVersion'] ) );
		update_option( self::SHOP, $this->connection->shop_id() );
		delete_option( self::PENDING_ACCEPTANCE );
		delete_option( self::ATTEMPTS );
		do_action( 'neuroon_connector_merchant_switch_changed', true );
		return AcceptResult::accepted();
	}

	private function text_of( array $answer, string $key, string $fallback ): string {
		return isset( $answer[ $key ] ) && is_string( $answer[ $key ] ) && '' !== $answer[ $key ] ? $answer[ $key ] : $fallback;
	}

	private function refusal_reason( Response $response ): string {
		if ( '' !== $response->message() ) {
			return $response->message();
		}
		return null !== $response->code() ? $response->code() : 'HTTP ' . $response->status();
	}

	private function revoke_with( Credentials $credentials ): void {
		$this->turn_off();
		$this->forget_refusal_of( $credentials->shop_id() );
		if ( '' === $credentials->api_key() ) {
			$this->record_refusal( $credentials->shop_id(), 0 );
			return;
		}
		$response = $this->relay->delete( $credentials );
		if ( 200 === $response->status() ) {
			return;
		}
		if ( $this->delete_refused( $response ) ) {
			$this->record_refusal( $credentials->shop_id(), $response->status() );
			return;
		}
		$this->store_pending_revocation( $credentials, 400 === $response->status() ? 1 : 0 );
		$this->schedule_sync();
	}

	private function turn_off(): void {
		update_option( self::SHARE, false );
		delete_option( self::AT );
		delete_option( self::BY );
		delete_option( self::NOTICE );
		delete_option( self::SHOP );
		delete_option( self::PENDING_ACCEPTANCE );
		$this->scheduler->unschedule_all( self::DELIVERY_HOOK );
		do_action( 'neuroon_connector_merchant_switch_changed', false );
	}

	private function store_pending_revocation( Credentials $credentials, int $bad_requests ): void {
		$pending                            = $this->pending_revocations();
		$requested_at                       = $pending[ $credentials->shop_id() ]['requested_at'] ?? $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' );
		$pending[ $credentials->shop_id() ] = array(
			'shop_id'      => $credentials->shop_id(),
			'api_key'      => Crypto::encrypt( $credentials->api_key() ),
			'api_url'      => $credentials->api_url(),
			'requested_at' => $requested_at,
			'bad_requests' => $bad_requests,
		);
		update_option( self::PENDING_REVOCATION, $pending, false );
	}

	private function forget_refusal_of( string $shop_id ): void {
		if ( null !== $this->revocation_refusal_for( $shop_id ) ) {
			delete_option( self::REVOCATION_REFUSED );
		}
	}

	private function pending_revocations(): array {
		$pending = get_option( self::PENDING_REVOCATION, array() );
		return is_array( $pending ) ? array_filter( $pending, 'is_array' ) : array();
	}

	private function forget_pending_revocation( string $shop_id ): void {
		$pending = $this->pending_revocations();
		unset( $pending[ $shop_id ] );
		if ( array() === $pending ) {
			delete_option( self::PENDING_REVOCATION );
			return;
		}
		update_option( self::PENDING_REVOCATION, $pending, false );
	}

	private function record_refusal( string $shop_id, int $status ): void {
		update_option(
			self::REVOCATION_REFUSED,
			array(
				'shop_id' => $shop_id,
				'status'  => $status,
				'at'      => $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' ),
			),
			false
		);
	}

	private function retry_revocation( array $pending ): void {
		$credentials = new Credentials( (string) $pending['shop_id'], Crypto::decrypt( (string) $pending['api_key'] ), (string) $pending['api_url'] );
		$response    = $this->relay->delete( $credentials );
		if ( 200 === $response->status() ) {
			$this->forget_pending_revocation( $credentials->shop_id() );
			return;
		}
		if ( $this->delete_refused( $response ) ) {
			$this->record_refusal( $credentials->shop_id(), $response->status() );
			$this->forget_pending_revocation( $credentials->shop_id() );
			return;
		}
		if ( 400 === $response->status() ) {
			$this->count_bad_request( $pending, $credentials );
		}
	}

	private function count_bad_request( array $pending, Credentials $credentials ): void {
		$bad_requests = (int) ( $pending['bad_requests'] ?? 0 ) + 1;
		if ( $bad_requests >= self::BAD_REQUEST_LIMIT ) {
			$this->record_refusal( $credentials->shop_id(), 400 );
			$this->forget_pending_revocation( $credentials->shop_id() );
			return;
		}
		$this->store_pending_revocation( $credentials, $bad_requests );
	}

	private function retry_acceptance( array $acceptance ): void {
		if ( $acceptance['shop_id'] !== $this->connection->shop_id() || ! $this->connection->is_connected() ) {
			delete_option( self::PENDING_ACCEPTANCE );
			return;
		}
		$response = $this->relay->put( $acceptance['body'] );
		if ( 200 === $response->status() ) {
			$this->settle( $response, $acceptance['body'] );
			return;
		}
		if ( $this->is_definitive( $response ) ) {
			delete_option( self::PENDING_ACCEPTANCE );
		}
	}

	private function is_definitive( Response $response ): bool {
		return in_array( $response->status(), array( 400, 401, 403, 404 ), true );
	}

	private function delete_refused( Response $response ): bool {
		return in_array( $response->status(), array( 401, 403, 404 ), true );
	}

	private function schedule_sync(): void {
		$attempts = (int) get_option( self::ATTEMPTS, 0 ) + 1;
		update_option( self::ATTEMPTS, $attempts, false );
		$delay = Policy::retry_delay( $attempts );
		$this->scheduler->unschedule_all( self::SYNC_HOOK );
		$this->scheduler->schedule( $this->clock->now()->getTimestamp() + ( null === $delay ? self::FOREVER : $delay ), self::SYNC_HOOK, array() );
	}
}
