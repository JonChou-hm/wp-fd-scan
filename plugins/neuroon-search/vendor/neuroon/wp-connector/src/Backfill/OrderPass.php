<?php

namespace Neuroon\Connector\Backfill;

use Neuroon\Connector\Orders\OrderGateway;

defined( 'ABSPATH' ) || exit;

final class OrderPass {
	private $orders;
	private $facts;

	public function __construct( OrderGateway $orders, OrderFacts $facts ) {
		$this->orders = $orders;
		$this->facts  = $facts;
	}

	public function sweep( array $state, int $budget ): array {
		$utc  = new \DateTimeZone( 'UTC' );
		$from = new \DateTimeImmutable( $state['cursor_from'], $utc );
		$to   = new \DateTimeImmutable( $state['window_to'], $utc );
		$page = $budget * Pace::SCAN_PER_RATE;
		$ids  = $this->orders->created_between( $from, $to, array(), $page );
		$run  = $this->scan(
			$ids,
			$budget,
			array(
				'cursor'  => $from->getTimestamp(),
				'after'   => (int) $state['cursor_after'],
				'scanned' => 0,
				'emitted' => 0,
				'sent'    => 0,
				'halted'  => false,
			)
		);
		$exhausted = ! $run['halted'] && count( $ids ) < $page;
		if ( ! $run['halted'] && ! $exhausted && 0 === $run['scanned'] ) {
			$run['cursor'] = $from->getTimestamp() + 1;
			$run['after']  = 0;
		}
		$run['exhausted'] = $exhausted;
		return $run;
	}

	private function scan( array $ids, int $budget, array $run ): array {
		foreach ( $ids as $id ) {
			$entry = $this->entry( $id, $run );
			if ( null === $entry ) {
				continue;
			}
			if ( $run['sent'] >= $budget ) {
				$run['halted'] = true;
				break;
			}
			$made = $this->facts->emit( $entry['order'], (string) $id );
			$run  = $this->record( $run, (int) $id, $entry['stamp'], $made );
		}
		return $run;
	}

	private function entry( $id, array $run ): ?array {
		$order   = $this->orders->find( $id );
		$created = null === $order ? null : $order->get_date_created();
		if ( null === $created ) {
			return null;
		}
		$stamp = $created->getTimestamp();
		if ( $stamp === $run['cursor'] && (int) $id <= $run['after'] ) {
			return null;
		}
		return array(
			'order' => $order,
			'stamp' => $stamp,
		);
	}

	private function record( array $run, int $id, int $stamp, int $made ): array {
		++$run['scanned'];
		$run['emitted'] += $made;
		$run['sent']    += $made > 0 ? 1 : 0;
		$run['cursor']   = $stamp;
		$run['after']    = $id;
		return $run;
	}
}
