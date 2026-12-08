<?php

namespace Neuroon\Connector\Orders;

use Neuroon\Connector\Consent\Consent;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class RefundPayloads {
	public const FROZEN = '_nrn_refund_frozen';

	public function amount( $refund ): float {
		return round( abs( (float) $refund->get_amount() ), 2 );
	}

	public function freeze( $refund, $order ): bool {
		if ( null !== $this->frozen( $refund ) ) {
			return true;
		}
		$currency = OrderPayloads::normalize_currency( (string) $refund->get_currency() );
		if ( null === $currency && null !== $order ) {
			$currency = OrderPayloads::normalize_currency( (string) $order->get_currency() );
		}
		$created  = $refund->get_date_created();
		$order_id = (string) $refund->get_parent_id();
		$amount   = $this->amount( $refund );
		if ( $amount <= 0.0 || null === $currency || null === $created || 1 !== preg_match( '/^[A-Za-z0-9._:-]{1,100}$/', $order_id ) ) {
			return false;
		}
		$refund->update_meta_data(
			self::FROZEN,
			(string) wp_json_encode(
				array(
					'orderId'    => $order_id,
					'amount'     => $amount,
					'currency'   => $currency,
					'refundedAt' => ( new \DateTimeImmutable( '@' . $created->getTimestamp() ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
				)
			)
		);
		$refund->save_meta_data();
		return true;
	}

	public function order_id( $refund ): string {
		$frozen = $this->frozen( $refund );
		return null === $frozen ? (string) $refund->get_parent_id() : $frozen['orderId'];
	}

	public function refund( $refund ): ?array {
		$frozen = $this->frozen( $refund );
		if ( null === $frozen ) {
			return null;
		}
		return array(
			'contract'   => 'plugin-order-refund/1',
			'refundId'   => (string) $refund->get_id(),
			'amount'     => $frozen['amount'],
			'currency'   => $frozen['currency'],
			'refundedAt' => $frozen['refundedAt'],
			'consent'    => Consent::unavailable(),
			'producer'   => array(
				'connector' => Version::CURRENT,
				'plugin'    => 'neuroon-connector',
			),
		);
	}

	private function frozen( $refund ): ?array {
		$raw = (string) $refund->get_meta( self::FROZEN );
		if ( '' === $raw ) {
			return null;
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || ! isset( $data['orderId'], $data['amount'], $data['currency'], $data['refundedAt'] ) ) {
			return null;
		}
		return array(
			'orderId'    => (string) $data['orderId'],
			'amount'     => (float) $data['amount'],
			'currency'   => (string) $data['currency'],
			'refundedAt' => (string) $data['refundedAt'],
		);
	}
}
