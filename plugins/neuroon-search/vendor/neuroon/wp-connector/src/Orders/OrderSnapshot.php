<?php

namespace Neuroon\Connector\Orders;

use Neuroon\Connector\Consent\Consent;
use Neuroon\Connector\Identity\Identity;
use Neuroon\Connector\Support\Clock;

defined( 'ABSPATH' ) || exit;

final class OrderSnapshot {
	public const META = '_nrn_snapshot';

	private $identity;
	private $consent;
	private $clock;

	public function __construct( Identity $identity, Consent $consent, Clock $clock ) {
		$this->identity = $identity;
		$this->consent  = $consent;
		$this->clock    = $clock;
	}

	public function capture( $order ): void {
		if ( $this->has( $order ) ) {
			return;
		}
		$snapshot = array_merge(
			$this->consent->snapshot(),
			array(
				'visitorId'  => $this->identity->visitor_id(),
				'customerId' => $this->identity->customer_id_of_order( $order ),
				'capturedAt' => $this->clock->now()->format( 'Y-m-d\TH:i:s\Z' ),
			)
		);
		$order->update_meta_data( self::META, (string) wp_json_encode( $snapshot ) );
		$order->save_meta_data();
	}

	public function has( $order ): bool {
		return null !== $this->read( $order );
	}

	public function consent_block( $order ): array {
		$snapshot = $this->read( $order );
		if ( null === $snapshot ) {
			return Consent::unavailable();
		}
		return array(
			'statistics' => $snapshot['statistics'],
			'marketing'  => $snapshot['marketing'],
			'source'     => $snapshot['source'],
		);
	}

	public function visitor_id( $order ): ?string {
		$snapshot = $this->read( $order );
		if ( null === $snapshot || ! isset( $snapshot['visitorId'] ) || ! is_string( $snapshot['visitorId'] ) ) {
			return null;
		}
		return 1 === preg_match( Identity::SHAPE, $snapshot['visitorId'] ) ? $snapshot['visitorId'] : null;
	}

	private function read( $order ): ?array {
		$raw = (string) $order->get_meta( self::META );
		if ( '' === $raw ) {
			return null;
		}
		$snapshot = json_decode( $raw, true );
		if ( ! is_array( $snapshot ) || ! isset( $snapshot['source'] ) || ! in_array( $snapshot['source'], array( 'wp-consent-api', 'none' ), true ) ) {
			return null;
		}
		if ( ! array_key_exists( 'statistics', $snapshot ) || ! array_key_exists( 'marketing', $snapshot ) || ! is_bool( $snapshot['statistics'] ) || ! is_bool( $snapshot['marketing'] ) ) {
			return null;
		}
		return $snapshot;
	}
}
