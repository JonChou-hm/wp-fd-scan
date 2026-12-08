<?php
/**
 * Der Scanlauf.
 *
 * Geprueft wird die FERTIG GERENDERTE Seite, nicht der Beitragsinhalt.
 * Grund: die meisten Verstoesse stecken im Theme - Navigation, Schaltflaechen,
 * Formulare, Fusszeile. Wer nur post_content prueft, findet den kleineren Teil
 * und meldet dem Kunden faelschlich "alles in Ordnung".
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Scanner {

	/** Zeitgrenze je Seite in Sekunden. */
	const ZEITGRENZE = 15;

	/** Groesste Antwort, die noch geparst wird (2 MB). */
	const MAX_HTML = 2097152;

	/**
	 * Welche Adressen geprueft werden.
	 *
	 * @param int $max Hoechstzahl.
	 * @return array<int,array{id:int,adresse:string}>
	 */
	public static function adressen( int $max = 50 ): array {
		/**
		 * Wie viele Seiten ein Lauf höchstens prüft.
		 *
		 * Die Gratis-Version bleibt bewusst bei 50 — das hält den Lauf kurz
		 * genug für einen Seitenaufruf. Pro hebt das an und arbeitet in
		 * Teilmengen.
		 *
		 * @param int $max Höchstzahl.
		 */
		$max = (int) apply_filters( 'zacheck_scan_max', $max );

		$liste = [ [ 'id' => 0, 'adresse' => home_url( '/' ) ] ];

		$typen = get_post_types( [ 'public' => true ], 'names' );
		unset( $typen['attachment'] );

		/**
		 * Umfang des Scans veraendern.
		 *
		 * @param string[] $typen Zu pruefende Inhaltstypen.
		 */
		$typen = apply_filters( 'zacheck_scan_umfang', array_values( $typen ) );

		$posts = get_posts( [
			'post_type'        => $typen,
			'post_status'      => 'publish',
			'numberposts'      => $max,
			'orderby'          => 'modified',
			'order'            => 'DESC',
			'suppress_filters' => false,
		] );

		foreach ( $posts as $post ) {
			$liste[] = [ 'id' => (int) $post->ID, 'adresse' => (string) get_permalink( $post ) ];
		}

		return $liste;
	}

	/**
	 * Eine einzelne Seite pruefen.
	 *
	 * @return array<int,array>|WP_Error Befunde oder Fehler.
	 */
	public static function seite_pruefen( string $adresse, int $post_id = 0 ) {
		$antwort = wp_remote_get( $adresse, [
			'timeout'    => self::ZEITGRENZE,
			'sslverify'  => true,
			'user-agent' => 'Barrierefreiheit-Check/' . ZACHECK_VERSION . '; ' . home_url( '/' ),
		] );

		if ( is_wp_error( $antwort ) ) {
			return $antwort;
		}

		$code = (int) wp_remote_retrieve_response_code( $antwort );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'zacheck_status',
				sprintf(
					/* translators: %d: HTTP-Statuscode */
					__( 'The page responded with status %d.', 'zackii-accessibility-check' ),
					$code
				)
			);
		}

		$html = (string) wp_remote_retrieve_body( $antwort );

		if ( '' === trim( $html ) ) {
			return new WP_Error( 'zacheck_leer', __( 'The page returned no content.', 'zackii-accessibility-check' ) );
		}

		if ( strlen( $html ) > self::MAX_HTML ) {
			return new WP_Error( 'zacheck_gross', __( 'The page is too large to check.', 'zackii-accessibility-check' ) );
		}

		return self::html_pruefen( $html, $adresse, $post_id );
	}

	/**
	 * HTML parsen und alle Regeln darauf laufen lassen.
	 *
	 * Oeffentlich, damit sich die Regeln ohne WordPress testen lassen -
	 * einfach HTML hineingeben und Befunde herausbekommen.
	 */
	public static function html_pruefen( string $html, string $adresse = '', int $post_id = 0 ): array {
		$vorher = libxml_use_internal_errors( true );

		$dom = new DOMDocument();
		// Der XML-Hinweis erzwingt UTF-8. Ohne ihn zerlegt libxml Umlaute,
		// und die Schnipsel im Ergebnis sind unlesbar.
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );

		libxml_clear_errors();
		libxml_use_internal_errors( $vorher );

		$xpath   = new DOMXPath( $dom );
		$befunde = [];
		$jetzt   = current_time( 'mysql' );

		foreach ( ZACHECK_Regeln::alle() as $regel ) {
			foreach ( $regel->pruefe( $xpath, $dom ) as $treffer ) {
				$befunde[] = [
					'post_id'   => $post_id,
					'adresse'   => $adresse,
					'regel'     => $regel->schluessel(),
					'wcag'      => $regel->wcag(),
					'schnipsel' => (string) ( $treffer['schnipsel'] ?? '' ),
					'hinweis'   => (string) ( $treffer['hinweis'] ?? '' ),
					'geprueft'  => $jetzt,
				];
			}
		}

		/**
		 * Befunde einer Seite veraendern oder anreichern.
		 *
		 * @param array  $befunde Gefundene Verstoesse.
		 * @param string $adresse Gepruefte Adresse.
		 */
		return apply_filters( 'zacheck_befunde', $befunde, $adresse );
	}

	/**
	 * Kompletter Lauf ueber alle Adressen.
	 *
	 * @return array{seiten:int,befunde:int,fehler:string[]}
	 */
	public static function lauf( int $max = 50 ): array {
		ZACHECK_Ergebnisse::leeren();

		// leeren() räumt auch die Kontrastbefunde ab. Dann muss deren
		// Zeitstempel mit weg, sonst meldet die Oberfläche "zuletzt geprüft
		// um 12:35", obwohl kein einziger Kontrastbefund mehr da ist.
		delete_option( 'zacheck_kontrast_lauf' );

		$seiten  = 0;
		$gesamt  = 0;
		$fehler  = [];

		foreach ( self::adressen( $max ) as $ziel ) {
			$ergebnis = self::seite_pruefen( $ziel['adresse'], $ziel['id'] );

			if ( is_wp_error( $ergebnis ) ) {
				$fehler[] = $ziel['adresse'] . ' - ' . $ergebnis->get_error_message();
				continue;
			}

			ZACHECK_Ergebnisse::speichern( $ergebnis );
			$gesamt += count( $ergebnis );
			$seiten++;
		}

		// Website-Prüfungen: einmal je Lauf, nicht je Seite.
		$website = ZACHECK_Erklaerung::pruefe();
		if ( $website ) {
			ZACHECK_Ergebnisse::speichern( $website );
			$gesamt += count( $website );
		}

		update_option( 'zacheck_letzter_lauf', current_time( 'mysql' ) );

		$ergebnis = [ 'seiten' => $seiten, 'befunde' => $gesamt, 'fehler' => $fehler ];

		/**
		 * Ein Lauf ist abgeschlossen.
		 *
		 * Einhängepunkt für die laufende Überwachung: Hier entscheidet Pro,
		 * ob sich etwas verschlechtert hat und eine Mail fällig ist.
		 *
		 * @param array $ergebnis seiten, befunde, fehler.
		 */
		do_action( 'zacheck_scan_fertig', $ergebnis );

		return $ergebnis;
	}
}
