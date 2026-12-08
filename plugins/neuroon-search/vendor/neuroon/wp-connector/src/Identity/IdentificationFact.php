<?php

namespace Neuroon\Connector\Identity;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Consent\Consent;
use Neuroon\Connector\State\FactStateStore;
use Neuroon\Connector\State\PendingRowStateStore;
use Neuroon\Connector\Store\PendingFacts;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Support\Uuid;
use Neuroon\Connector\Tracker\FactDefinition;
use Neuroon\Connector\Tracker\Tracker;
use Neuroon\Connector\Transport\Route;
use Neuroon\Connector\Transport\Routes;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class IdentificationFact implements FactDefinition {
	public const TYPE = 'commerce.shopper.identified';

	private const SESSION_PREFIX = 'nrn_connector_ident_';
	private const SESSION_TTL    = 14 * 24 * 3600;

	private $pending;
	private $states;
	private $connection;
	private $identity;
	private $consent;
	private $clock;
	private $tracker;
	private $login_token = '';

	public function __construct( PendingFacts $pending, PendingRowStateStore $states, Connection $connection, Identity $identity, Consent $consent, Clock $clock ) {
		$this->pending    = $pending;
		$this->states     = $states;
		$this->connection = $connection;
		$this->identity   = $identity;
		$this->consent    = $consent;
		$this->clock      = $clock;
	}

	public function type(): string {
		return self::TYPE;
	}

	public function kind(): string {
		return 'base';
	}

	public function route( string $ref ): Route {
		return Routes::fact( self::TYPE );
	}

	public function states(): FactStateStore {
		return $this->states;
	}

	public function payload( string $ref ): ?array {
		$row = $this->pending->find( self::TYPE, $ref, $this->connection->shop_id() );
		return null === $row ? null : $row['payload'];
	}

	public function register_hooks( Tracker $tracker ): void {
		$this->tracker = $tracker;
		add_action( 'set_logged_in_cookie', array( $this, 'remember_login_token' ), 10, 6 );
		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );
		add_action( 'template_redirect', array( $this, 'on_request' ), 20, 0 );
	}

	public function remember_login_token( $cookie, $expire, $expiration, $user_id, $scheme = '', $token = '' ): void {
		$this->login_token = (string) $token;
	}

	public function on_login( $user_login, $user ): void {
		$token             = $this->login_token;
		$this->login_token = '';
		if ( $this->identify( $user ) && '' !== $token ) {
			$this->mark_session( $token );
		}
	}

	public function on_request(): void {
		$user_id = (int) get_current_user_id();
		$user    = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( ! $user || null === $this->identity->customer_id_of_user( $user ) ) {
			return;
		}
		$token = (string) wp_get_session_token();
		if ( '' === $token || false !== get_transient( $this->session_key( $token ) ) ) {
			return;
		}
		if ( $this->identify( $user ) ) {
			$this->mark_session( $token );
		}
	}

	private function identify( $user ): bool {
		$customer_id = $this->identity->customer_id_of_user( $user );
		if ( null === $customer_id || ! $this->tracker->decide( $this )->allowed() ) {
			return false;
		}
		$fact_id = Uuid::v4();
		$payload = $this->build( $fact_id, $customer_id, $user );
		$this->pending->save( $this->connection->shop_id(), self::TYPE, $fact_id, $payload, $payload['consent'], $this->clock->now() );
		$this->tracker->enqueue( $this, $fact_id );
		return true;
	}

	private function build( string $fact_id, string $customer_id, $user ): array {
		$customer = array( 'externalCustomerId' => $customer_id );
		$email    = $this->identity->customer_email_of_user( $user );
		if ( null !== $email ) {
			$customer['email'] = $email;
		}
		return array(
			'contract'   => 'plugin-shopper-identification/1',
			'factId'     => $fact_id,
			'occurredAt' => $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' ),
			'visitorId'  => $this->identity->visitor_id(),
			'customer'   => $customer,
			'consent'    => $this->consent->snapshot(),
			'producer'   => array(
				'connector' => Version::CURRENT,
				'plugin'    => 'neuroon-connector',
			),
		);
	}

	private function mark_session( string $token ): void {
		set_transient( $this->session_key( $token ), 1, self::SESSION_TTL );
	}

	private function session_key( string $token ): string {
		return self::SESSION_PREFIX . substr( hash( 'sha256', $token ), 0, 40 );
	}
}
