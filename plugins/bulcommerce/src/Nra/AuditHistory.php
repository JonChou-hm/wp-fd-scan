<?php
/**
 * Remembers each downloaded month of the NRA audit file: when, by whom, with
 * which e-shop and payment-method settings, and a fingerprint of the file.
 *
 * A month is rebuilt with the settings it was downloaded with, so changing a
 * payment method's code later does not silently change a file that was
 * already submitted; the merchant can still choose to rebuild it with the
 * current settings (e.g. for a corrective submission).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Nra;

final class AuditHistory {

	public const OPTION = 'bulcom_nra_history';

	/** @return array{at:string,user:int,settings:array,fingerprint:string,orders:int,refunds:int}|null */
	public static function get( int $year, int $month ): ?array {
		$all   = get_option( self::OPTION, array() );
		$entry = is_array( $all ) ? ( $all[ self::key( $year, $month ) ] ?? null ) : null;
		return is_array( $entry ) && is_array( $entry['settings'] ?? null ) ? $entry : null;
	}

	/**
	 * Every downloaded month, newest first.
	 *
	 * @return array<string,array{at:string,user:int,settings:array,fingerprint:string,orders:int,refunds:int}>
	 */
	public static function all(): array {
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? array_filter( $all, static fn( $e ) => is_array( $e ) && is_array( $e['settings'] ?? null ) ) : array();
		krsort( $all );
		return $all;
	}

	public static function record( int $year, int $month, array $settings, AuditResult $result, int $user_id ): void {
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();

		$all[ self::key( $year, $month ) ] = array(
			'at'          => current_datetime()->format( 'Y-m-d H:i:s' ),
			'user'        => $user_id,
			'settings'    => $settings,
			'fingerprint' => self::fingerprint( $result->xml ),
			'orders'      => (int) $result->summary['orders'],
			'refunds'     => (int) $result->summary['refunds'],
		);
		ksort( $all );
		update_option( self::OPTION, $all, false );
	}

	/** Hash of the file without its creation date, so a rebuild of unchanged data matches. */
	public static function fingerprint( string $xml ): string {
		return sha1( (string) preg_replace( '#<creation_date>[^<]*</creation_date>#', '', $xml ) );
	}

	/** Whether two settings arrays report orders differently. */
	/**
	 * Whether two settings report payments the same way.
	 *
	 * The shop's own particulars - its NRA number, its web address, the kind of shop - are not
	 * asked about here, and on purpose. They are what stands in the declaration of Appendix 33
	 * and they are taken from the current settings whichever month is being built, so there is
	 * never anything to tell apart. What this answers is the question the screen actually puts:
	 * does the file below still report its payments the way the one already filed did.
	 */
	public static function same_settings( array $a, array $b ): bool {
		$ids       = array_unique( array_map( 'strval', array_merge( array_keys( (array) ( $a['gateways'] ?? array() ) ), array_keys( (array) ( $b['gateways'] ?? array() ) ) ) ) );
		$normalise = static function ( array $s ) use ( $ids ): array {
			$gateways = array();
			foreach ( $ids as $id ) {
				$gateways[ $id ] = AuditSettings::gateway( $id, $s );
			}
			$cod = (array) ( $s['cod_couriers'] ?? array() );
			ksort( $cod );
			return array( $gateways, $cod );
		};
		return $normalise( $a ) === $normalise( $b );
	}

	private static function key( int $year, int $month ): string {
		return sprintf( '%04d-%02d', $year, $month );
	}
}
