<?php

namespace Neuroon\Connector\Orders;

use Neuroon\Connector\State\FactStateStore;
use Neuroon\Connector\Tracker\FactDefinition;
use Neuroon\Connector\Tracker\Tracker;
use Neuroon\Connector\Transport\Route;
use Neuroon\Connector\Transport\Routes;

defined( 'ABSPATH' ) || exit;

final class OrderRefundedFact implements FactDefinition {
	public const TYPE = 'commerce.order.refunded';

	private $refunds;
	private $states;
	private $payloads;
	private $orders;
	private $tracker;

	public function __construct( OrderGateway $refunds, OrderStateStore $states, RefundPayloads $payloads, OrderGateway $orders ) {
		$this->refunds  = $refunds;
		$this->states   = $states;
		$this->payloads = $payloads;
		$this->orders   = $orders;
	}

	public function type(): string {
		return self::TYPE;
	}

	public function kind(): string {
		return 'base';
	}

	public function route( string $ref ): Route {
		$refund = $this->refunds->find( $ref );
		return Routes::fact( self::TYPE )->with_order( null === $refund ? '' : $this->payloads->order_id( $refund ) );
	}

	public function states(): FactStateStore {
		return $this->states;
	}

	public function payload( string $ref ): ?array {
		$refund = $this->refunds->find( $ref );
		return null === $refund ? null : $this->payloads->refund( $refund );
	}

	public function register_hooks( Tracker $tracker ): void {
		$this->tracker = $tracker;
		add_action( 'woocommerce_order_refunded', array( $this, 'on_refunded' ), 10, 2 );
	}

	public function on_refunded( $order_id, $refund_id ): void {
		$ref    = (string) $refund_id;
		$refund = $this->refunds->find( $ref );
		if ( null === $refund || null !== $this->states->state( $ref ) || ! $this->tracker->decide( $this )->allowed() ) {
			return;
		}
		if ( $this->payloads->amount( $refund ) <= 0.0 ) {
			return;
		}
		if ( ! $this->payloads->freeze( $refund, $this->orders->find( (string) $order_id ) ) ) {
			$this->states->mark_failed( $ref, 'refund: amount, currency or date not valid' );
			return;
		}
		$this->tracker->enqueue( $this, $ref );
	}
}
