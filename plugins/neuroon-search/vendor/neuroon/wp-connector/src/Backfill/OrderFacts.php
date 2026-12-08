<?php

namespace Neuroon\Connector\Backfill;

use Neuroon\Connector\Orders\OrderPaidFact;
use Neuroon\Connector\Orders\OrderPlacedFact;
use Neuroon\Connector\Orders\OrderRefundedFact;
use Neuroon\Connector\Orders\PaymentState;
use Neuroon\Connector\State\Fact;

defined( 'ABSPATH' ) || exit;

final class OrderFacts {
	private const ELIGIBLE = array( 'processing', 'on-hold', 'completed', 'refunded' );

	private $placed;
	private $paid;
	private $refunded;
	private $payment;

	public function __construct( OrderPlacedFact $placed, OrderPaidFact $paid, OrderRefundedFact $refunded, PaymentState $payment ) {
		$this->placed   = $placed;
		$this->paid     = $paid;
		$this->refunded = $refunded;
		$this->payment  = $payment;
	}

	public function placed(): OrderPlacedFact {
		return $this->placed;
	}

	public function emit( $order, string $id ): int {
		if ( ! in_array( $order->get_status(), self::ELIGIBLE, true ) ) {
			return 0;
		}
		$made = $this->attempt( $this->placed, $id, array( $this->placed, 'on_confirmation' ), array( $id ) );
		if ( $this->payment->fix_historical( $order ) ) {
			$made += $this->attempt( $this->paid, $id, array( $this->paid, 'on_confirmation' ), array( $id ) );
		}
		foreach ( $order->get_refunds() as $refund ) {
			$made += $this->attempt( $this->refunded, (string) $refund->get_id(), array( $this->refunded, 'on_refunded' ), array( $id, $refund->get_id() ) );
		}
		return $made;
	}

	public function backlog(): int {
		$total = 0;
		foreach ( array( $this->placed, $this->paid, $this->refunded ) as $fact ) {
			$counts = $fact->states()->counts();
			$total += isset( $counts[ Fact::QUEUED ] ) ? (int) $counts[ Fact::QUEUED ] : 0;
		}
		return $total;
	}

	private function attempt( $fact, string $ref, callable $emit, array $args ): int {
		if ( null !== $fact->states()->state( $ref ) ) {
			return 0;
		}
		call_user_func_array( $emit, $args );
		return null === $fact->states()->state( $ref ) ? 0 : 1;
	}
}
