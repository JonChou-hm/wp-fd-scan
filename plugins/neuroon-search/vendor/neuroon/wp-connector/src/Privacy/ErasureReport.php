<?php

namespace Neuroon\Connector\Privacy;

defined( 'ABSPATH' ) || exit;

final class ErasureReport {
	private const COUNTERS = array( 'eventsRemoved', 'ordersIdentifiersCleared', 'strongIdentitiesRemoved' );

	private $removed;
	private $kept;

	private function __construct( bool $removed, array $kept ) {
		$this->removed = $removed;
		$this->kept    = $kept;
	}

	public static function from( $erasure ): self {
		$erasure = is_array( $erasure ) ? $erasure : array();
		$removed = ! empty( $erasure['piiRemoved'] );
		foreach ( self::COUNTERS as $counter ) {
			$removed = $removed || ( isset( $erasure[ $counter ] ) && is_numeric( $erasure[ $counter ] ) && (int) $erasure[ $counter ] > 0 );
		}
		$kept = array();
		if ( isset( $erasure['kept'] ) && is_array( $erasure['kept'] ) ) {
			foreach ( $erasure['kept'] as $entry ) {
				$code = is_array( $entry ) && isset( $entry['code'] ) ? $entry['code'] : $entry;
				if ( is_string( $code ) && 1 === preg_match( '/^[a-z0-9_]{1,64}$/', $code ) && ! in_array( $code, $kept, true ) ) {
					$kept[] = $code;
				}
			}
		}
		return new self( $removed, $kept );
	}

	public function removed(): bool {
		return $this->removed;
	}

	public function retained(): bool {
		return array() !== $this->kept;
	}

	public function kept_codes(): array {
		return $this->kept;
	}

	public function messages( string $receipt, string $scope, bool $removed ): array {
		$messages = array( $this->headline( $receipt, $scope, $removed ) );
		if ( $this->retained() ) {
			$messages[] = sprintf(
				/* translators: %s: plain-words list of what Neuroon kept */
				__( 'Neuroon kept: %s.', 'neuroon-connector' ),
				implode( '; ', array_map( array( $this, 'describe' ), $this->kept ) )
			);
		}
		return $messages;
	}

	private function headline( string $receipt, string $scope, bool $removed ): string {
		if ( ! $removed ) {
			return sprintf(
				/* translators: %s: receipt id */
				__( 'Neuroon held nothing to erase for this person. Receipt: %s', 'neuroon-connector' ),
				$receipt
			);
		}
		if ( 'billing_identity' === $scope ) {
			return sprintf(
				/* translators: %s: receipt id */
				__( 'Neuroon removed the billing email address of this person and will not write to it again. The contact itself was not erased. Receipt: %s', 'neuroon-connector' ),
				$receipt
			);
		}
		return sprintf(
			/* translators: %s: receipt id */
			__( 'Neuroon erased the data it held for this person. Receipt: %s', 'neuroon-connector' ),
			$receipt
		);
	}

	private function describe( string $code ): string {
		switch ( $code ) {
			case 'orders_unlinked':
				return __( 'the orders, without the customer identifier, kept for the store reports', 'neuroon-connector' );
			case 'suppression_hash':
				return __( 'a one-way fingerprint of the address, so that nothing is ever written to it again', 'neuroon-connector' );
			case 'merge_tombstone':
				return __( 'a note that two contacts were merged, with no personal data', 'neuroon-connector' );
			case 'consent_events_without_ip':
				return __( 'the record of consent changes, without the IP address', 'neuroon-connector' );
			case 'identity_tombstone':
				return __( 'the closed identities of the person, kept so the same source cannot be written again', 'neuroon-connector' );
			case 'event_shared_with_another_person':
				return __( 'the events that also name another person, kept as the history of that other person', 'neuroon-connector' );
			default:
				/* translators: %s: code of the data Neuroon kept */
				return sprintf( __( 'other data described by the code %s', 'neuroon-connector' ), $code );
		}
	}
}
