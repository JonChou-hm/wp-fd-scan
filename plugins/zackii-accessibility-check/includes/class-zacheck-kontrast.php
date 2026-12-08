<?php
/**
 * Prüfung 9: Kontraste (WCAG 1.4.3).
 *
 * WARUM DAS HIER ANDERS LÄUFT ALS DIE ÜBRIGEN PRÜFUNGEN
 *
 * Farbwerte stehen so gut wie nie im HTML. Sie ergeben sich aus der
 * CSS-Kaskade, aus Vererbung, aus Medienabfragen und aus Werten, die erst der
 * Browser ausrechnet. In PHP lässt sich das nicht seriös nachbauen — jeder
 * Versuch wäre Raten, und Raten heißt bei einem Prüfwerkzeug: Falschmeldungen.
 *
 * Deshalb misst der Browser. Die Verwaltungsseite lädt die eigenen Seiten
 * nacheinander in einen unsichtbaren Rahmen, liest dort die tatsächlich
 * berechneten Farben aus und schickt die Befunde an diese Route zurück.
 * Genauso arbeiten Sa11y und Editoria11y.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Kontrast {

	const REGEL = 'kontrast';
	const WCAG  = '1.4.3';

	/** Anzeigename für die Ergebnisliste. */
	public static function titel(): string {
		return __( 'Insufficient contrast', 'zackii-accessibility-check' );
	}

	/** Route anmelden. */
	public static function route(): void {
		register_rest_route( 'zacheck/v1', '/kontrast', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'empfangen' ],
			// Die Route schreibt in die Datenbank — nur für Berechtigte.
			'permission_callback' => static function () {
				return current_user_can( 'manage_options' );
			},
			'args'                => [
				'adresse' => [ 'type' => 'string', 'required' => true ],
				'befunde' => [ 'type' => 'array', 'required' => true ],
			],
		] );
	}

	/**
	 * Messwerte des Browsers entgegennehmen.
	 *
	 * Alles, was hier ankommt, kommt aus einem Browser — also von außen.
	 * Jedes Feld wird deshalb geprüft und gekürzt, bevor es gespeichert wird.
	 */
	public static function empfangen( WP_REST_Request $anfrage ) {
		$adresse = esc_url_raw( (string) $anfrage->get_param( 'adresse' ) );

		// Nur eigene Adressen. Sonst ließen sich über diese Route fremde
		// Einträge in die Ergebnisliste schreiben.
		if ( 0 !== strpos( $adresse, home_url() ) ) {
			return new WP_Error( 'zacheck_fremd', __( 'That address does not belong to this website.', 'zackii-accessibility-check' ), [ 'status' => 400 ] );
		}

		$roh     = (array) $anfrage->get_param( 'befunde' );
		$befunde = [];
		$jetzt   = current_time( 'mysql' );

		foreach ( array_slice( $roh, 0, 200 ) as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}

			$befunde[] = [
				'post_id'   => 0,
				'adresse'   => $adresse,
				'regel'     => self::REGEL,
				'wcag'      => self::WCAG,
				'schnipsel' => sanitize_text_field( mb_substr( (string) ( $b['schnipsel'] ?? '' ), 0, 200 ) ),
				'hinweis'   => sanitize_text_field( mb_substr( (string) ( $b['hinweis'] ?? '' ), 0, 400 ) ),
				'geprueft'  => $jetzt,
			];
		}

		ZACHECK_Ergebnisse::speichern( $befunde );

		update_option( 'zacheck_kontrast_lauf', $jetzt );

		return rest_ensure_response( [ 'gespeichert' => count( $befunde ) ] );
	}

	/** Frühere Kontrast-Befunde entfernen, ohne die übrigen anzutasten. */
	public static function leeren(): void {
		global $wpdb;

		$tabelle = zacheck_tabelle();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Eigene Tabelle, Name aus $wpdb->prefix; der Wert läuft über prepare().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$tabelle} WHERE regel = %s", self::REGEL ) );
	}

	/** Route zum Leeren, bevor ein neuer Durchgang beginnt. */
	public static function route_leeren(): void {
		register_rest_route( 'zacheck/v1', '/kontrast/leeren', [
			'methods'             => 'POST',
			'callback'            => static function () {
				self::leeren();
				return rest_ensure_response( [ 'geleert' => true ] );
			},
			'permission_callback' => static function () {
				return current_user_can( 'manage_options' );
			},
		] );

		/*
		 * Abschluss des Durchgangs.
		 *
		 * Ohne diese Route bliebe der Zeitstempel leer, sobald ein Durchgang
		 * NICHTS findet — die Oberfläche meldete dann weiter "noch nicht
		 * geprüft", obwohl gerade sauber durchgelaufen wurde. Genau das
		 * passierte am 09.09.2026 beim ersten Versuch.
		 */
		register_rest_route( 'zacheck/v1', '/kontrast/fertig', [
			'methods'             => 'POST',
			'callback'            => static function () {
				update_option( 'zacheck_kontrast_lauf', current_time( 'mysql' ) );
				return rest_ensure_response( [ 'fertig' => true ] );
			},
			'permission_callback' => static function () {
				return current_user_can( 'manage_options' );
			},
		] );
	}

	/**
	 * Welche Adressen der Browser abklappern soll.
	 *
	 * @return string[]
	 */
	public static function adressen(): array {
		$liste = [];

		foreach ( ZACHECK_Scanner::adressen( 50 ) as $ziel ) {
			$liste[] = $ziel['adresse'];
		}

		return $liste;
	}
}
