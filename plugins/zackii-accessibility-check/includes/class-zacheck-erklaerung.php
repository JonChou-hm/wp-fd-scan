<?php
/**
 * Prüfung 8: Fehlt die Barrierefreiheitserklärung?
 *
 * Das ist bewusst KEINE DOM-Regel. Ob eine Website eine solche Seite hat,
 * steht nicht im HTML einer einzelnen Seite — die Frage geht an die Website
 * als Ganzes. Deshalb eine eigene Klasse, die einmal je Lauf aufgerufen wird.
 *
 * Warum das wichtig ist: Die Erklärung ist eine Pflichtseite wie das
 * Impressum, und sie ist der am leichtesten prüfbare Punkt überhaupt — eine
 * Kanzlei sieht von außen, ob sie da ist, ohne eine einzige Zeile Code
 * anzuschauen. Für viele Betreiber ist das der erste Treffer.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Erklaerung {

	/**
	 * Wortteile, an denen eine Erklärungsseite erkannt wird.
	 * Englisch mit dabei, damit das Plugin außerhalb Deutschlands taugt.
	 */
	const MUSTER = [ 'barrierefreiheit', 'accessibility statement', 'erklärung zur barrierefreiheit' ];

	/** Gibt es eine Erklärungsseite? */
	public static function vorhanden(): bool {
		$seiten = get_posts( [
			'post_type'        => [ 'page', 'post' ],
			'post_status'      => 'publish',
			'numberposts'      => 200,
			'fields'           => 'ids',
			'suppress_filters' => false,
		] );

		foreach ( $seiten as $id ) {
			$titel = strtolower( (string) get_the_title( $id ) );

			foreach ( self::MUSTER as $muster ) {
				if ( false !== strpos( $titel, $muster ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Befund erzeugen, falls die Erklärung fehlt.
	 *
	 * @return array<int,array> Leer, wenn alles in Ordnung ist.
	 */
	public static function pruefe(): array {
		if ( self::vorhanden() ) {
			return [];
		}

		return [ [
			'post_id'   => 0,
			'adresse'   => home_url( '/' ),
			'regel'     => 'erklaerung-fehlt',
			'wcag'      => '',
			'schnipsel' => __( '(entire website)', 'zackii-accessibility-check' ),
			'hinweis'   => __( 'No accessibility statement was found. It is a mandatory page, like a legal notice, and has to state how accessible the site is, which shortcomings are known and where problems can be reported. Of all the checks, this is the easiest one to verify from the outside.', 'zackii-accessibility-check' ),
			'geprueft'  => current_time( 'mysql' ),
		] ];
	}

	/** Anzeigename für die Ergebnisliste. */
	public static function titel(): string {
		return __( 'Accessibility statement missing', 'zackii-accessibility-check' );
	}
}
