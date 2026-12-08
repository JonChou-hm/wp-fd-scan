<?php
/**
 * Erzeugt den Entwurf der Barrierefreiheitserklärung.
 *
 * DAS IST DER EIGENTLICHE HEBEL DES PLUGINS.
 *
 * Die Erklärung muss die bekannten Mängel benennen — das schreibt die
 * Rechtslage vor. Bei jedem anderen Werkzeug tippt der Betreiber sie von Hand
 * ab, und weil er sie nicht kennt, bleibt die Liste leer oder falsch.
 * Hier kommt sie aus dem Scan.
 *
 * Ausgegeben wird ein ENTWURF, keine fertige Rechtserklärung. Das Plugin
 * beurteilt keine Rechtsfragen und verspricht keine Rechtssicherheit.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Erklaerung_Generator {

	/**
	 * Verfügbare Vorlagen. Je Land eine Datei in vorlagen/.
	 *
	 * @return array<string,string> Kennung => Anzeigename.
	 */
	public static function vorlagen(): array {
		/**
		 * Weitere Länder-Vorlagen anmelden.
		 *
		 * @param array<string,string> $vorlagen Kennung => Anzeigename.
		 */
		return apply_filters( 'zacheck_erklaerung_vorlagen', [
			'de' => __( 'Germany (BFSG)', 'zackii-accessibility-check' ),
		] );
	}

	/**
	 * Mängelliste im Klartext, aus den Ergebnissen des letzten Laufs.
	 *
	 * @return string[]
	 */
	public static function maengel(): array {
		$liste = [];

		foreach ( ZACHECK_Ergebnisse::nach_regel() as $zeile ) {
			// Die fehlende Erklärung selbst gehört nicht in die Mängelliste
			// der Erklärung — das wäre albern.
			if ( 'erklaerung-fehlt' === $zeile->regel ) {
				continue;
			}

			$name = ZACHECK_Regeln::name( (string) $zeile->regel );

			$anzahl = (int) $zeile->anzahl;

			if ( $zeile->wcag ) {
				$liste[] = sprintf(
					/* translators: 1: Name der Prüfung, 2: Zahl der Stellen, 3: WCAG-Kriterium */
					_n( '%1$s - %2$d affected location (WCAG %3$s)', '%1$s - %2$d affected locations (WCAG %3$s)', $anzahl, 'zackii-accessibility-check' ),
					$name,
					$anzahl,
					$zeile->wcag
				);
				continue;
			}

			$liste[] = sprintf(
				/* translators: 1: Name der Prüfung, 2: Zahl der Stellen */
				_n( '%1$s - %2$d affected location', '%1$s - %2$d affected locations', $anzahl, 'zackii-accessibility-check' ),
				$name,
				$anzahl
			);
		}

		return $liste;
	}

	/** Text der Erklärung erzeugen. */
	public static function text( string $vorlage = 'de', array $ueberschreiben = [] ): string {
		$datei = ZACHECK_DIR . 'vorlagen/erklaerung-' . sanitize_key( $vorlage ) . '.php';

		if ( ! is_readable( $datei ) ) {
			$datei = ZACHECK_DIR . 'vorlagen/erklaerung-de.php';
		}

		$bauen = require $datei;

		if ( ! is_callable( $bauen ) ) {
			return '';
		}

		self::$luecken = [];

		$letzter = (string) get_option( 'zacheck_letzter_lauf' );

		// Fehlende Pflichtangaben werden als sichtbarer Platzhalter eingesetzt,
		// nicht als Leerstelle. Ein Entwurf, in dem eine Lücke unsichtbar ist,
		// wird genau so veröffentlicht — und dann fehlt in der Erklärung der
		// Name des Anbieters oder der Meldeweg.
		$daten = array_merge( [
			'anbieter' => self::pflicht(
				(string) get_bloginfo( 'name' ),
				__( '[Please enter the provider name]', 'zackii-accessibility-check' )
			),
			'website'  => home_url( '/' ),
			'email'    => self::pflicht(
				(string) get_option( 'admin_email' ),
				__( '[Please enter a contact address]', 'zackii-accessibility-check' )
			),
			'datum'    => $letzter
				? date_i18n( (string) get_option( 'date_format' ), (int) strtotime( $letzter ) )
				: date_i18n( (string) get_option( 'date_format' ) ),
			'maengel'  => self::maengel(),
		], $ueberschreiben );

		/**
		 * Angaben für die Erklärung verändern.
		 *
		 * Einhängepunkt für Pro: dort hält sich die Erklärung selbst aktuell,
		 * statt beim Stand der letzten Prüfung stehen zu bleiben.
		 *
		 * @param array  $daten   anbieter, website, email, datum, maengel.
		 * @param string $vorlage Kennung des Rechtsraums.
		 */
		$daten = (array) apply_filters( 'zacheck_erklaerung_daten', $daten, $vorlage );

		return (string) $bauen( $daten );
	}

	/**
	 * Entwurfsseite in WordPress anlegen.
	 *
	 * Bewusst als ENTWURF: Der Betreiber muss den Text lesen und die Angaben
	 * prüfen, bevor er öffentlich steht. Eine automatisch veröffentlichte
	 * Rechtserklärung wäre grob fahrlässig.
	 *
	 * @return int|WP_Error Seiten-ID oder Fehler.
	 */
	public static function seite_anlegen( string $vorlage = 'de' ) {
		$text = self::text( $vorlage );

		if ( '' === $text ) {
			return new WP_Error( 'zacheck_vorlage', __( 'The template could not be loaded.', 'zackii-accessibility-check' ) );
		}

		$id = wp_insert_post( [
			'post_type'    => 'page',
			'post_status'  => 'draft',
			'post_title'   => __( 'Accessibility statement', 'zackii-accessibility-check' ),
			'post_content' => $text,
		], true );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		update_option( 'zacheck_erklaerung_seite', (int) $id );

		return (int) $id;
	}

	/** Beim letzten Aufruf von text() offen gebliebene Pflichtangaben. */
	private static $luecken = [];

	/**
	 * Pflichtangabe einsetzen — oder einen sichtbaren Platzhalter.
	 *
	 * Nie eine Leerstelle zurückgeben: Was nicht auffällt, wird mitveröffentlicht.
	 */
	private static function pflicht( string $wert, string $platzhalter ): string {
		$wert = trim( $wert );

		if ( '' !== $wert ) {
			return $wert;
		}

		self::$luecken[] = $platzhalter;

		return $platzhalter;
	}

	/**
	 * Welche Pflichtangaben beim letzten text()-Aufruf gefehlt haben.
	 *
	 * @return string[]
	 */
	public static function luecken(): array {
		return self::$luecken;
	}

}
