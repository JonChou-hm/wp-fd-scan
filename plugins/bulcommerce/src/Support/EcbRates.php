<?php
/**
 * Euro foreign exchange reference rates of the European Central Bank.
 *
 * Bulgarian VAT law converts amounts in another currency at the last rate the
 * ECB published by the moment the tax becomes chargeable. The ECB publishes its
 * reference rates once per working day as XML; the last 90 days are read, older
 * dates from the full history file. Downloaded files are cached for six hours.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Support;

final class EcbRates {

	public const RECENT  = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml';
	public const HISTORY = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist.xml';

	/**
	 * Parses an ECB rates file.
	 *
	 * @return array<string,array<string,string>> date (Y-m-d) => currency => rate, newest first
	 */
	public static function parse( string $xml ): array {
		$out = array();
		if ( ! preg_match_all( '#<Cube\s+time=["\'](\d{4}-\d{2}-\d{2})["\']\s*>(.*?)</Cube>#s', $xml, $days, PREG_SET_ORDER ) ) {
			return array();
		}
		foreach ( $days as [ , $date, $body ] ) {
			preg_match_all( '#<Cube\s+currency=["\']([A-Z]{3})["\']\s+rate=["\']([0-9]+(?:\.[0-9]+)?)["\']\s*/>#', $body, $rates, PREG_SET_ORDER );
			foreach ( $rates as [ , $currency, $rate ] ) {
				$out[ $date ][ $currency ] = $rate;
			}
		}
		krsort( $out );
		return $out;
	}

	/**
	 * The last rate published on or before a date.
	 *
	 * @param array<string,array<string,string>> $table
	 * @return array{rate:string,date:string}|null
	 */
	public static function pick( array $table, string $currency, string $date ): ?array {
		foreach ( $table as $day => $rates ) {
			if ( $day <= $date && isset( $rates[ $currency ] ) ) {
				return array(
					'rate' => $rates[ $currency ],
					'date' => $day,
				);
			}
		}
		return null;
	}

	/** Fixed conversion rates of currencies replaced by the euro (Bulgarian Euro Introduction Act). */
	public const FIXED = array( 'BGN' => '1.95583' );

	/**
	 * @return array{rate:string,date:string}
	 * @throws \RuntimeException When the ECB cannot be reached or has no rate for the currency.
	 */
	public function rate( string $currency, string $date ): array {
		if ( isset( self::FIXED[ $currency ] ) ) {
			return array(
				'rate' => self::FIXED[ $currency ],
				'date' => $date,
			);
		}
		$memo_key = 'bulcom_ecb_rate_' . $currency . '_' . $date;
		$memo     = get_transient( $memo_key );
		if ( is_array( $memo ) && isset( $memo['rate'], $memo['date'] ) ) {
			return $memo;
		}
		$found = null;
		if ( $date >= gmdate( 'Y-m-d', (int) strtotime( '-80 days' ) ) ) {
			$found = self::pick( $this->recent( $date ), $currency, $date );
		}
		if ( null === $found ) {
			$found = self::pick( $this->history( $currency ), $currency, $date );
		}
		if ( null === $found ) {
			throw new \RuntimeException( sprintf( 'The ECB publishes no euro reference rate for %1$s on or before %2$s.', $currency, $date ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// A published rate never changes; a rate for today may still be followed by today's publication.
		if ( $found['date'] === $date || $date < gmdate( 'Y-m-d' ) ) {
			set_transient( $memo_key, $found, 30 * DAY_IN_SECONDS );
		}
		return $found;
	}

	/** The last 90 days, cached; downloaded again once the day's rates are out (after 16:30 in Frankfurt). */
	private function recent( string $date ): array {
		$key    = 'bulcom_ecb_' . md5( self::RECENT );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['table'], $cached['fetched'] ) && $cached['table'] ) {
			$newest      = (string) array_key_first( $cached['table'] );
			$frankfurt   = new \DateTimeImmutable( 'now', new \DateTimeZone( 'Europe/Berlin' ) );
			$published   = $frankfurt->setTime( 16, 30 );
			$stale_today = $newest < $date && $frankfurt >= $published && (int) $cached['fetched'] < $published->getTimestamp() && '6' > $frankfurt->format( 'N' );
			if ( ! $stale_today ) {
				return $cached['table'];
			}
		}
		$table = $this->download( self::RECENT, 10 );
		set_transient(
			$key,
			array(
				'table'   => $table,
				'fetched' => time(),
			),
			6 * HOUR_IN_SECONDS
		);
		return $table;
	}

	/** The full history, kept only for the requested currency (the file itself is large). */
	private function history( string $currency ): array {
		$key    = 'bulcom_ecb_hist_' . $currency;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$rows = array();
		foreach ( $this->download( self::HISTORY, 30 ) as $day => $rates ) {
			if ( isset( $rates[ $currency ] ) ) {
				$rows[ $day ] = array( $currency => $rates[ $currency ] );
			}
		}
		set_transient( $key, $rows, DAY_IN_SECONDS ); // also remembers "no such currency" as an empty list
		return $rows;
	}

	/** @return array<string,array<string,string>> */
	private function download( string $url, int $timeout ): array {
		$response = wp_remote_get( $url, array( 'timeout' => $timeout, 'httpversion' => '1.1', 'headers' => array( 'Connection' => 'keep-alive' ) ) );
		if ( is_wp_error( $response ) ) {
			throw new \RuntimeException( 'The ECB exchange rates could not be downloaded: ' . $response->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$code  = (int) wp_remote_retrieve_response_code( $response );
		$table = 200 === $code ? self::parse( (string) wp_remote_retrieve_body( $response ) ) : array();
		if ( ! $table ) {
			throw new \RuntimeException( sprintf( 'The ECB exchange rates could not be read (HTTP %d).', $code ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $table;
	}
}
