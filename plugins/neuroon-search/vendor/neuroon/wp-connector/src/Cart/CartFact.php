<?php

namespace Neuroon\Connector\Cart;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Consent\Consent;
use Neuroon\Connector\Identity\Identity;
use Neuroon\Connector\Orders\OrderPayloads;
use Neuroon\Connector\Registry\Registry;
use Neuroon\Connector\State\FactStateStore;
use Neuroon\Connector\State\PendingRowStateStore;
use Neuroon\Connector\Store\PendingFacts;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Tracker\FactDefinition;
use Neuroon\Connector\Tracker\Tracker;
use Neuroon\Connector\Transport\Route;
use Neuroon\Connector\Transport\Routes;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class CartFact implements FactDefinition {
	public const TYPE = 'commerce.cart.updated';

	private const DELAY       = 30;
	private const FINGERPRINT = 'nrn_cart_fingerprint';
	private const CART_ID     = 'nrn_cart_id';
	private const HOOKS       = array(
		'woocommerce_add_to_cart',
		'woocommerce_cart_item_removed',
		'woocommerce_cart_item_restored',
		'woocommerce_after_cart_item_quantity_update',
		'woocommerce_cart_emptied',
	);

	private $pending;
	private $states;
	private $connection;
	private $identity;
	private $consent;
	private $registry;
	private $clock;
	private $tracker;
	private $dirty = false;

	public function __construct( PendingFacts $pending, PendingRowStateStore $states, Connection $connection, Identity $identity, Consent $consent, Registry $registry, Clock $clock ) {
		$this->pending    = $pending;
		$this->states     = $states;
		$this->connection = $connection;
		$this->identity   = $identity;
		$this->consent    = $consent;
		$this->registry   = $registry;
		$this->clock      = $clock;
	}

	public function type(): string {
		return self::TYPE;
	}

	public function kind(): string {
		return 'gem';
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
		foreach ( self::HOOKS as $hook ) {
			add_action( $hook, array( $this, 'mark_dirty' ), 10, 0 );
		}
		add_action( 'shutdown', array( $this, 'capture' ), 10, 0 );
	}

	public function mark_dirty(): void {
		$this->dirty = true;
	}

	public function capture(): void {
		if ( ! $this->dirty ) {
			return;
		}
		$this->dirty = false;
		$woo         = function_exists( 'WC' ) ? WC() : null;
		if ( ! is_object( $woo ) || ! isset( $woo->cart, $woo->session ) || ! $this->tracker->decide( $this )->allowed() ) {
			return;
		}
		$count       = (int) $woo->cart->get_cart_contents_count();
		$total       = max( 0.0, round( (float) $woo->cart->get_total( 'edit' ), 2 ) );
		$fingerprint = $count . ':' . $total;
		$previous    = $woo->session->get( self::FINGERPRINT );
		if ( $previous === $fingerprint || ( 0 === $count && null === $previous ) ) {
			return;
		}
		if ( 0 === $count ) {
			unset( $woo->session->{self::FINGERPRINT} );
		} else {
			$woo->session->set( self::FINGERPRINT, $fingerprint );
		}
		$cart_id  = $this->cart_id( $woo->session );
		$currency = OrderPayloads::normalize_currency( (string) get_woocommerce_currency() );
		if ( null === $currency ) {
			$this->fail( $cart_id );
		} else {
			$this->store( $cart_id, $this->build( $cart_id, $count, $total, $currency ) );
		}
		if ( 0 === $count ) {
			$woo->session->set( self::CART_ID, null );
		}
	}

	private function cart_id( $session ): string {
		$id = $session->get( self::CART_ID );
		if ( ! is_string( $id ) || '' === $id ) {
			$id = 'cart_' . bin2hex( random_bytes( 12 ) );
			$session->set( self::CART_ID, $id );
		}
		return $id;
	}

	private function build( string $cart_id, int $count, float $total, string $currency ): array {
		$head      = array(
			'contract'   => 'plugin-cart/1',
			'cartId'     => $cart_id,
			'itemCount'  => $count,
			'total'      => $total,
			'currency'   => $currency,
			'occurredAt' => $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' ),
			'visitorId'  => $this->identity->visitor_id(),
		);
		$declaring = $this->registry->declares( self::TYPE );
		$tail      = array(
			'consent'  => $this->consent->snapshot(),
			'producer' => array(
				'connector' => Version::CURRENT,
				'plugin'    => $declaring[0],
			),
		);
		$id        = $this->identity->customer_id();
		$email     = $this->identity->customer_email();
		if ( null === $id && null === $email ) {
			return array_merge( $head, $tail );
		}
		return array_merge(
			$head,
			array(
				'customer' => array(
					'externalCustomerId' => $id,
					'email'              => $email,
				),
			),
			$tail
		);
	}

	private function store( string $cart_id, array $payload ): void {
		$this->pending->save( $this->connection->shop_id(), self::TYPE, $cart_id, $payload, $payload['consent'], $this->clock->now() );
		$this->tracker->enqueue( $this, $cart_id, self::DELAY );
	}

	private function fail( string $cart_id ): void {
		$shop = $this->connection->shop_id();
		$this->pending->save( $shop, self::TYPE, $cart_id, array(), array(), $this->clock->now() );
		$this->pending->mark_failed( self::TYPE, $cart_id, $shop, 'currency: must match ^[A-Z]{3}$' );
	}
}
