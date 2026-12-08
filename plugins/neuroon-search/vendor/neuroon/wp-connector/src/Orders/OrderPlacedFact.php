<?php

namespace Neuroon\Connector\Orders;

use Neuroon\Connector\State\FactStateStore;
use Neuroon\Connector\Tracker\FactDefinition;
use Neuroon\Connector\Tracker\Tracker;
use Neuroon\Connector\Transport\Route;
use Neuroon\Connector\Transport\Routes;

defined( 'ABSPATH' ) || exit;

final class OrderPlacedFact implements FactDefinition {
	public const TYPE = 'order.placed';

	private const CONFIRMING = array(
		'woocommerce_payment_complete',
		'woocommerce_order_status_processing',
		'woocommerce_order_status_on-hold',
		'woocommerce_order_status_completed',
	);

	private $orders;
	private $states;
	private $payloads;
	private $payment;
	private $snapshots;
	private $tracker;

	public function __construct( OrderGateway $orders, OrderStateStore $states, OrderPayloads $payloads, PaymentState $payment, OrderSnapshot $snapshots ) {
		$this->orders    = $orders;
		$this->states    = $states;
		$this->payloads  = $payloads;
		$this->payment   = $payment;
		$this->snapshots = $snapshots;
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
		$order = $this->orders->find( $ref );
		return null === $order ? null : $this->payloads->placed( $order );
	}

	public function register_hooks( Tracker $tracker ): void {
		$this->tracker = $tracker;
		add_action( 'woocommerce_payment_complete', array( $this, 'on_payment_complete' ), 5, 1 );
		foreach ( self::CONFIRMING as $hook ) {
			add_action( $hook, array( $this, 'on_confirmation' ), 10, 1 );
		}
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'capture_from_checkout' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'capture_from_store_api' ), 10, 1 );
	}

	public function on_payment_complete( $order_id ): void {
		if ( $this->tracker->decide( $this )->allowed() ) {
			$this->payment->mark_seen( $order_id );
		}
	}

	public function on_confirmation( $order_id ): void {
		$ref   = (string) $order_id;
		$order = $this->orders->find( $ref );
		if ( null === $order || null !== $this->states->state( $ref ) || ! $this->tracker->decide( $this )->allowed() ) {
			return;
		}
		if ( null === OrderPayloads::normalize_currency( (string) $order->get_currency() ) ) {
			$this->states->mark_failed( $ref, 'currency: must match ^[A-Z]{3}$' );
			return;
		}
		$this->states->note_lines_cut( $ref, $this->payloads->lines_omitted( $order ) );
		$this->tracker->enqueue( $this, $ref );
	}

	public function capture_from_checkout( $order_id ): void {
		$this->capture( (string) $order_id );
	}

	public function capture_from_store_api( $order ): void {
		if ( is_object( $order ) && method_exists( $order, 'get_id' ) ) {
			$this->capture( (string) $order->get_id() );
		}
	}

	private function capture( string $ref ): void {
		$order = $this->orders->find( $ref );
		if ( null !== $order && $this->tracker->decide( $this )->allowed() ) {
			$this->snapshots->capture( $order );
		}
	}
}
