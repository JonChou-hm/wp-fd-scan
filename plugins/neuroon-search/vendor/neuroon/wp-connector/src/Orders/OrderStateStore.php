<?php

namespace Neuroon\Connector\Orders;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\State\Fact;
use Neuroon\Connector\State\FactStateStore;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Support\Text;

defined( 'ABSPATH' ) || exit;

final class OrderStateStore implements FactStateStore {
	public const LINES_CUT = '_nrn_lines_cut';

	private const SCAN_LIMIT    = 500;
	private const SCAN_PAGES    = 40;
	private const HELD_LIMIT    = 200;
	private const HOLD_DAYS     = 30;
	private const REASON_LENGTH = 120;

	private $orders;
	private $connection;
	private $clock;
	private $prefix;

	public function __construct( OrderGateway $orders, Connection $connection, Clock $clock, string $prefix ) {
		$this->orders     = $orders;
		$this->connection = $connection;
		$this->clock      = $clock;
		$this->prefix     = $prefix;
	}

	public function state( string $ref ): ?string {
		$order = $this->orders->find( $ref );
		if ( null === $order || (string) $order->get_meta( $this->key( 'shop' ) ) !== $this->connection->shop_id() ) {
			return null;
		}
		$state = (string) $order->get_meta( $this->key( 'state' ) );
		return '' === $state ? null : $state;
	}

	public function note_lines_cut( string $ref, int $omitted ): void {
		$order = $this->orders->find( $ref );
		if ( null === $order || $omitted < 1 ) {
			return;
		}
		$order->update_meta_data( self::LINES_CUT, (string) $omitted );
		$order->save_meta_data();
	}

	public function mark_queued( string $ref ): void {
		$this->write(
			$ref,
			array(
				'state'    => Fact::QUEUED,
				'reason'   => '',
				'attempts' => 0,
			)
		);
	}

	public function mark_sent( string $ref, ?string $digest = null ): void {
		$this->write(
			$ref,
			array(
				'state'  => Fact::SENT,
				'reason' => '',
			)
		);
	}

	public function mark_failed( string $ref, string $reason, ?string $digest = null ): void {
		$this->write(
			$ref,
			array(
				'state'  => Fact::FAILED,
				'reason' => Text::clip( $reason, self::REASON_LENGTH ),
			)
		);
	}

	public function mark_held( string $ref, string $kind, string $reason, ?string $digest = null ): void {
		$this->write(
			$ref,
			array(
				'state'  => Fact::HELD,
				'reason' => Text::clip( $kind . '|' . $reason, self::REASON_LENGTH ),
			)
		);
	}

	public function requeue( string $ref, bool $keep_attempts = false ): void {
		$values = array(
			'state'  => Fact::QUEUED,
			'reason' => '',
		);
		if ( ! $keep_attempts ) {
			$values['attempts'] = 0;
		}
		$this->write( $ref, $values );
	}

	public function attempts( string $ref ): int {
		$order = $this->orders->find( $ref );
		return null === $order ? 0 : (int) $order->get_meta( $this->key( 'attempts' ) );
	}

	public function bump_attempts( string $ref, ?string $digest = null ): int {
		$attempts = $this->attempts( $ref ) + 1;
		$this->write( $ref, array( 'attempts' => $attempts ) );
		return $attempts;
	}

	public function held_refs( string $kind ): array {
		$refs = array();
		for ( $page = 0; $page < self::SCAN_PAGES; $page++ ) {
			$ids = $this->orders->ids_where( $this->filter( Fact::HELD ), self::SCAN_LIMIT, $page * self::SCAN_LIMIT );
			foreach ( $ids as $id ) {
				$order = $this->orders->find( $id );
				if ( null !== $order && 0 === strpos( (string) $order->get_meta( $this->key( 'reason' ) ), $kind . '|' ) ) {
					$refs[] = $id;
				}
				if ( count( $refs ) >= self::HELD_LIMIT ) {
					return $refs;
				}
			}
			if ( count( $ids ) < self::SCAN_LIMIT ) {
				break;
			}
		}
		return $refs;
	}

	public function queued_refs( int $limit, int $offset = 0 ): array {
		return $this->orders->ids_where( $this->filter( Fact::QUEUED ), $limit, $offset );
	}

	public function hold_all_queued( string $kind, string $reason ): int {
		$held = 0;
		for ( $page = 0; $page < self::SCAN_PAGES; $page++ ) {
			$ids = $this->orders->ids_where( $this->filter( Fact::QUEUED ), self::SCAN_LIMIT );
			foreach ( $ids as $id ) {
				$this->mark_held( $id, $kind, $reason );
			}
			$held += count( $ids );
			if ( count( $ids ) < self::SCAN_LIMIT ) {
				break;
			}
		}
		return $held;
	}

	public function expire_held( \DateTimeImmutable $now ): int {
		$expired = 0;
		$offset  = 0;
		for ( $page = 0; $page < self::SCAN_PAGES; $page++ ) {
			$ids = $this->orders->ids_where( $this->filter( Fact::HELD ), self::SCAN_LIMIT, $offset );
			foreach ( $ids as $id ) {
				if ( $this->expire_one( $id, $now ) ) {
					++$expired;
				} else {
					++$offset;
				}
			}
			if ( count( $ids ) < self::SCAN_LIMIT ) {
				break;
			}
		}
		return $expired;
	}

	public function counts(): array {
		$counts = array();
		foreach ( array( Fact::QUEUED, Fact::SENT, Fact::FAILED, Fact::HELD ) as $state ) {
			$counts[ $state ] = $this->orders->count_where( $this->filter( $state ) );
		}
		return $counts;
	}

	public function recent( array $states, int $limit ): array {
		$rows = array();
		foreach ( $states as $state ) {
			foreach ( $this->orders->ids_where( $this->filter( $state ), $limit ) as $id ) {
				$order  = $this->orders->find( $id );
				$rows[] = array(
					'ref'    => $id,
					'state'  => $state,
					'reason' => null === $order ? '' : (string) $order->get_meta( $this->key( 'reason' ) ),
					'at'     => null === $order ? '' : (string) $order->get_meta( $this->key( 'at' ) ),
				);
			}
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return strcmp( $b['at'], $a['at'] );
			}
		);
		return array_slice( $rows, 0, $limit );
	}

	public function forget_all(): void {
	}

	private function expire_one( string $id, \DateTimeImmutable $now ): bool {
		$order = $this->orders->find( $id );
		$since = null === $order ? '' : (string) $order->get_meta( $this->key( 'since' ) );
		if ( '' === $since ) {
			return false;
		}
		$limit = ( new \DateTimeImmutable( $since, new \DateTimeZone( 'UTC' ) ) )->modify( '+' . self::HOLD_DAYS . ' days' );
		if ( $limit > $now ) {
			return false;
		}
		$this->mark_failed( $id, 'held_expired:' . (string) $order->get_meta( $this->key( 'reason' ) ) );
		return true;
	}

	private function write( string $ref, array $values ): void {
		$order = $this->orders->find( $ref );
		if ( null === $order ) {
			return;
		}
		$now      = $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' );
		$same     = (string) $order->get_meta( $this->key( 'shop' ) ) === $this->connection->shop_id();
		$previous = $same ? (string) $order->get_meta( $this->key( 'state' ) ) : '';
		$state    = isset( $values['state'] ) ? $values['state'] : null;
		$order->update_meta_data( $this->key( 'shop' ), $this->connection->shop_id() );
		foreach ( $values as $name => $value ) {
			$order->update_meta_data( $this->key( $name ), $value );
		}
		$order->update_meta_data( $this->key( 'at' ), $now );
		if ( null !== $state && Fact::HELD !== $state ) {
			$order->update_meta_data( $this->key( 'since' ), '' );
		}
		if ( Fact::HELD === $state && Fact::HELD !== $previous ) {
			$order->update_meta_data( $this->key( 'since' ), $now );
		}
		$order->save_meta_data();
	}

	private function filter( string $state ): array {
		return array(
			$this->key( 'state' ) => $state,
			$this->key( 'shop' )  => $this->connection->shop_id(),
		);
	}

	private function key( string $name ): string {
		return $this->prefix . $name;
	}
}
