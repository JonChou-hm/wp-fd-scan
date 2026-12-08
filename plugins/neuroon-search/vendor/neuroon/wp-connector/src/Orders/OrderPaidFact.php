<?php

namespace Neuroon\Connector\Orders;

use Neuroon\Connector\State\FactStateStore;
use Neuroon\Connector\Tracker\FactDefinition;
use Neuroon\Connector\Tracker\Tracker;
use Neuroon\Connector\Transport\Route;
use Neuroon\Connector\Transport\Routes;

defined( 'ABSPATH' ) || exit;

final class OrderPaidFact implements FactDefinition {
	public const TYPE = 'commerce.order.paid';

	private const CONFIRMING = array(
		'woocommerce_payment_complete',
		'woocommerce_order_status_processing',
		'woocommerce_order_status_on-hold',
		'woocommerce_order_status_completed',
	);
	private const DELAY      = 5;

	private $orders;
	private $states;
	private $payloads;
	private $payment;
	private $tracker;

	public function __construct( OrderGateway $orders, OrderStateStore $states, OrderPayloads $payloads, PaymentState $payment ) {
		$this->orders   = $orders;
		$this->states   = $states;
		$this->payloads = $payloads;
		$this->payment  = $payment;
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
		return null === $order ? null : $this->payloads->paid( $order );
	}

	public function register_hooks( Tracker $tracker ): void {
		$this->tracker = $tracker;
		foreach ( self::CONFIRMING as $hook ) {
			add_action( $hook, array( $this, 'on_confirmation' ), 20, 1 );
		}
	}

	public function on_confirmation( $order_id ): void {
		$ref   = (string) $order_id;
		$order = $this->orders->find( $ref );
		if ( null === $order || null !== $this->states->state( $ref ) || ! $this->payment->confirmed( $order ) ) {
			return;
		}
		if ( ! $this->tracker->decide( $this )->allowed() ) {
			return;
		}
		$this->payment->paid_at( $order );
		$this->tracker->enqueue( $this, $ref, self::DELAY );
	}
}
