<?php

namespace Neuroon\Connector\Orders;

use Neuroon\Connector\Support\Clock;

defined( 'ABSPATH' ) || exit;

final class PaymentState {
	public const SEEN         = '_nrn_payment_complete_seen';
	public const PAID_INSTANT = '_nrn_paid_instant';

	private const OFFLINE = array( 'cod', 'bacs', 'cheque' );

	private $orders;
	private $clock;

	public function __construct( OrderGateway $orders, Clock $clock ) {
		$this->orders = $orders;
		$this->clock  = $clock;
	}

	public function mark_seen( $order_id ): void {
		$order = $this->orders->find( (string) $order_id );
		if ( null === $order ) {
			return;
		}
		$order->update_meta_data( self::SEEN, '1' );
		$order->save_meta_data();
	}

	public function confirmed( $order ): bool {
		if ( '' !== (string) $order->get_meta( self::SEEN ) || $order->has_status( 'completed' ) ) {
			return true;
		}
		$method = $this->method( $order );
		return '' !== $method && ! in_array( $method, $this->offline_gateways(), true ) && $order->is_paid();
	}

	public function method( $order ): string {
		return substr( (string) $order->get_payment_method(), 0, 64 );
	}

	public function paid_at( $order ): string {
		$stored = (string) $order->get_meta( self::PAID_INSTANT );
		if ( '' !== $stored ) {
			return $stored;
		}
		$paid    = $order->get_date_paid();
		$instant = null === $paid ? $this->clock->now() : ( new \DateTimeImmutable( '@' . $paid->getTimestamp() ) );
		$value   = $instant->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
		$order->update_meta_data( self::PAID_INSTANT, $value );
		$order->save_meta_data();
		return $value;
	}

	public function fix_historical( $order ): bool {
		if ( $order->has_status( 'refunded' ) ) {
			$order->update_meta_data( self::SEEN, '1' );
			$order->save_meta_data();
		}
		if ( ! $this->confirmed( $order ) ) {
			return false;
		}
		if ( '' === (string) $order->get_meta( self::PAID_INSTANT ) ) {
			$moment = $order->get_date_paid();
			if ( null === $moment ) {
				$moment = $order->get_date_completed();
			}
			if ( null === $moment ) {
				$moment = $order->get_date_created();
			}
			if ( null === $moment ) {
				return false;
			}
			$order->update_meta_data( self::PAID_INSTANT, ( new \DateTimeImmutable( '@' . $moment->getTimestamp() ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ) );
			$order->save_meta_data();
		}
		return true;
	}

	private function offline_gateways(): array {
		$gateways = apply_filters( 'nrn_connector_offline_gateways', self::OFFLINE );
		return is_array( $gateways ) ? $gateways : self::OFFLINE;
	}
}
