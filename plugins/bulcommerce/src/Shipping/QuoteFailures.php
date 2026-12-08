<?php
/**
 * Why a delivery had no price, kept in the courier's own words.
 *
 * When a courier cannot price a parcel the checkout does not go blank: the delivery is still offered
 * and its price is shown as "not calculated yet", because losing the order is worse than losing the
 * price. That is right for the buyer and silent for the merchant, who then sees a checkout where one
 * option has no price and nothing anywhere saying why - and the reason is usually one sentence from
 * the courier ("cash on delivery is not allowed for this client", "no such service in the contract").
 *
 * So the last refusal of each delivery method is kept here, with what the courier said and when, and
 * shown on the courier's own screen and in Help and diagnostics. A method that prices again forgets
 * its failure, so a problem that has passed does not go on being reported.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class QuoteFailures {

	private const OPTION = 'bulcom_quote_failures';

	/** How many methods are remembered; a shop has a few, and an old one is dropped before the list grows. */
	private const KEPT = 30;

	/** A failure that has not happened again for this long is stale and is not shown. */
	private const FORGET = 7 * DAY_IN_SECONDS;

	/**
	 * Remember that this method could not be priced, and what the courier said.
	 *
	 * The same refusal repeats on every checkout refresh, so the record is only rewritten when the
	 * words change or a minute has passed: what matters is the last reason and how long it has stood,
	 * not a counter kept to the second.
	 */
	public static function remember( string $method_id, string $title, string $courier, string $kind, string $message ): void {
		$message = trim( wp_strip_all_tags( $message ) );
		if ( '' === $method_id || '' === $message ) {
			return;
		}
		$all  = self::all();
		$past = $all[ $method_id ] ?? null;
		$now  = time();
		if ( null !== $past && $past['message'] === $message && $now - (int) $past['time'] < MINUTE_IN_SECONDS ) {
			return;
		}
		$all[ $method_id ] = array(
			'title'   => $title,
			'courier' => $courier,
			'kind'    => $kind,
			'message' => mb_substr( $message, 0, 300 ),
			'time'    => $now,
			'since'   => null !== $past && $past['message'] === $message ? (int) $past['since'] : $now,
			'count'   => null !== $past && $past['message'] === $message ? (int) $past['count'] + 1 : 1,
		);
		uasort( $all, static fn( array $a, array $b ): int => $a['time'] <=> $b['time'] );
		update_option( self::OPTION, array_slice( $all, -self::KEPT, null, true ), false );
	}

	/** This method priced again: whatever was wrong is over, so it stops being reported. */
	public static function forget( string $method_id ): void {
		$all = self::all();
		if ( ! isset( $all[ $method_id ] ) ) {
			return;
		}
		unset( $all[ $method_id ] );
		update_option( self::OPTION, $all, false );
	}

	/**
	 * The failures worth showing, newest first.
	 *
	 * @return array<string,array{title:string,courier:string,kind:string,message:string,time:int,since:int,count:int}>
	 */
	public static function recent(): array {
		$cut = time() - self::FORGET;
		$out = array();
		foreach ( array_reverse( self::all(), true ) as $id => $row ) {
			if ( (int) $row['time'] >= $cut ) {
				$out[ $id ] = $row;
			}
		}
		return $out;
	}

	/** The failures of one courier's methods, newest first. */
	public static function for_courier( string $courier ): array {
		return array_filter( self::recent(), static fn( array $row ): bool => $row['courier'] === $courier );
	}

	/** One line per failing method, for the diagnostic report. */
	public static function summary(): string {
		$lines = array();
		foreach ( self::recent() as $row ) {
			$lines[] = sprintf( '%s: %s (%s, %s)', $row['title'], $row['message'], $row['kind'], gmdate( 'Y-m-d H:i', (int) $row['time'] ) );
		}
		return $lines ? implode( ' | ', $lines ) : '-';
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	private static function all(): array {
		$all = get_option( self::OPTION, array() );
		if ( ! is_array( $all ) ) {
			return array();
		}
		$out = array();
		foreach ( $all as $id => $row ) {
			if ( is_array( $row ) && isset( $row['message'], $row['time'] ) ) {
				$out[ (string) $id ] = array(
					'title'   => (string) ( $row['title'] ?? $id ),
					'courier' => (string) ( $row['courier'] ?? '' ),
					'kind'    => (string) ( $row['kind'] ?? '' ),
					'message' => (string) $row['message'],
					'time'    => (int) $row['time'],
					'since'   => (int) ( $row['since'] ?? $row['time'] ),
					'count'   => max( 1, (int) ( $row['count'] ?? 1 ) ),
				);
			}
		}
		return $out;
	}
}
