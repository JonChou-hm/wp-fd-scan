<?php
/**
 * Cachen. Epoke-noegler, og ALDRIG uden udloeb.
 *
 * MINE 3, ORDRET FRA PLANEN. Lederen har traaden "WPML Transients with
 * autoload and no expiration", og den er sand: en transient uden udloeb lander
 * i `wp_options` med `autoload = yes`, saa hver eneste sidevisning paa hele
 * kundens site - ogsaa dem uden kalender - indlaeser hele bunken.
 *
 * TRE REGLER, OG DE ER ABSOLUTTE:
 *
 *  1 · Ingen transient uden udloeb. Nogensinde. Loftet er 12 timer, og det
 *      haandhaeves HER i `set()` frem for at blive husket paa hvert kaldested.
 *  2 · Flag er options, ikke transienter, og de saettes med autoload slaaet fra.
 *  3 · Cachen ugyldiggoeres med en EPOKE, ikke med sletning. Én option taelles
 *      op ved hver gemt begivenhed og indgaar i alle noegler. Saa er
 *      ugyldiggoerelsen ét skriv, der efterlades aldrig foraeldreloese
 *      transienter, og der findes ikke en oprydningsrutine, der kan gaa i staa.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cache med epoke-noegler.
 */
final class Belltime_Cache {

	/** Optionen med epoken. Autoloadet - se PLAN.md §3 regel 4. */
	const EPOCH_OPTION = 'belltime_cache_epoch';

	/**
	 * Epoken. Én af to autoloadede options i hele produktet, og den er ét heltal.
	 *
	 * @return int
	 */
	public static function epoch(): int {
		$epoch = get_option( self::EPOCH_OPTION, 1 );
		return max( 1, (int) $epoch );
	}

	/**
	 * Taell epoken op. Det er hele ugyldiggoerelsen - ét skriv.
	 *
	 * @return void
	 */
	public static function bump(): void {
		update_option( self::EPOCH_OPTION, self::epoch() + 1, true );
	}

	/**
	 * Byg en noegle. Epoken er ALTID med - det er det, der goer sletning
	 * unoedvendig.
	 *
	 * @param string $namespace Kort navn paa hvad der caches.
	 * @param array  $parts     Alt, der goer svaret forskelligt.
	 * @return string
	 */
	public static function key( string $namespace, array $parts ): string {
		// `wp_json_encode` frem for `serialize`: en noegle, der afhaenger af en
		// klasses interne form, aendrer sig ved hver udgivelse.
		$blob = (string) wp_json_encode( $parts );
		return 'belltime_' . $namespace . '_' . self::epoch() . '_' . md5( $blob );
	}

	/**
	 * Hent.
	 *
	 * @param string $key Noeglen fra `key()`.
	 * @return mixed `false`, hvis der ikke er noget.
	 */
	public static function get( string $key ) {
		return get_transient( $key );
	}

	/**
	 * Gem. Udloebet klippes til loftet HER, saa reglen ikke kan brydes
	 * andre steder fra.
	 *
	 * @param string $key   Noeglen.
	 * @param mixed  $value Vaerdien.
	 * @param int    $ttl   Oensket levetid i sekunder.
	 * @return void
	 */
	public static function set( string $key, $value, int $ttl = BELLTIME_CACHE_TTL ): void {
		$ttl = min( max( 60, $ttl ), BELLTIME_CACHE_MAX_TTL );
		set_transient( $key, $value, $ttl );
	}
}
