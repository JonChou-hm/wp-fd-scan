<?php
/**
 * Verzeichnis aller Pruefungen.
 *
 * Die Pro-Version haengt sich ausschliesslich hier ein. Der Filter steht
 * bewusst ab Version 0.1.0 - Richtlinie 5 von wordpress.org verbietet Code
 * im Gratis-Plugin, der auf eine Lizenz wartet, und ein spaeter nachgeruesteter
 * Erweiterungspunkt kostet ein abgelehntes Release.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Regeln {

	/**
	 * Anzeigename zu einem Regelschlüssel.
	 *
	 * EINE Stelle für alle. Vorher stand dieselbe Zuordnung zweimal im Code —
	 * einmal in der Verwaltungsseite, einmal im Erklärungs-Generator. Als die
	 * Kontrastprüfung dazukam, wurde nur die eine ergänzt, und in der
	 * veröffentlichten Erklärung stand daraufhin „kontrast" statt
	 * „Zu schwacher Kontrast".
	 *
	 * Wer eine neue Prüfung ausserhalb von alle() ergänzt, muss sie hier
	 * eintragen — und nur hier.
	 */
	public static function name( string $schluessel ): string {
		if ( 'erklaerung-fehlt' === $schluessel ) {
			return ZACHECK_Erklaerung::titel();
		}

		if ( ZACHECK_Kontrast::REGEL === $schluessel ) {
			return ZACHECK_Kontrast::titel();
		}

		foreach ( self::alle() as $regel ) {
			if ( $regel->schluessel() === $schluessel ) {
				return $regel->titel();
			}
		}

		return $schluessel;
	}

	/**
	 * Alle aktiven Pruefungen.
	 *
	 * @return ZACHECK_Regel[]
	 */
	public static function alle(): array {
		$regeln = [
			new ZACHECK_Regel_Alt(),
			new ZACHECK_Regel_Formular(),
			new ZACHECK_Regel_Ueberschriften(),
			new ZACHECK_Regel_Links(),
			new ZACHECK_Regel_Sprache(),
			new ZACHECK_Regel_Titel(),
			new ZACHECK_Regel_Schaltflaechen(),
			// Prüfung 8 (Barrierefreiheitserklärung) ist eine Website-Prüfung
			// und steht deshalb in ZACHECK_Erklaerung, nicht hier.
			// Prüfung 9 (Kontrast) braucht den Browser — kommt in Abschnitt 4.
		];

		/**
		 * Weitere Pruefungen registrieren.
		 *
		 * @param ZACHECK_Regel[] $regeln Bisherige Pruefungen.
		 */
		$regeln = apply_filters( 'zacheck_regeln', $regeln );

		// Nur echte Regeln durchlassen - ein fremdes Plugin darf hier nichts
		// hineinreichen, was spaeter beim Aufruf toedlich endet.
		return array_values( array_filter(
			$regeln,
			static function ( $r ) {
				return $r instanceof ZACHECK_Regel;
			}
		) );
	}
}
