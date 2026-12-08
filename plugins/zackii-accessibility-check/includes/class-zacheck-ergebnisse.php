<?php
/**
 * Befunde speichern und lesen.
 *
 * ZU DEN DIREKTEN DATENBANKABFRAGEN IN DIESER DATEI
 *
 * Das Plugin hat eine eigene Tabelle. Für eigene Tabellen gibt es in WordPress
 * keine API — direkte Abfragen über $wpdb sind hier der vorgesehene Weg.
 *
 * Der Tabellenname wird in jeden Abfragetext eingesetzt statt über prepare()
 * gebunden. Das ist kein Versehen und kein Sicherheitsproblem:
 *
 *   1. $wpdb->prepare() kann grundsätzlich nur WERTE ersetzen, keine Bezeichner.
 *      Für Tabellennamen gibt es schlicht keinen Platzhalter.
 *   2. Der Name entsteht ausschließlich aus $wpdb->prefix (steht in der
 *      wp-config.php) plus einer festen Zeichenkette im Code. An dieser Stelle
 *      kommt zu keinem Zeitpunkt eine Eingabe von außen an.
 *
 * Alle echten WERTE laufen dagegen über prepare() bzw. $wpdb->insert() mit
 * Formatangaben. Die Ausnahmen unten sind deshalb einzeln begründet und nicht
 * pauschal gesetzt.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZACHECK_Ergebnisse {

	/** Alle Befunde löschen (vor einem neuen Lauf). */
	public static function leeren(): void {
		global $wpdb;

		$tabelle = zacheck_tabelle();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Eigene Tabelle, Name aus $wpdb->prefix, keine Eingabe beteiligt.
		$wpdb->query( "TRUNCATE TABLE {$tabelle}" );
	}

	/**
	 * Befunde einer Seite ablegen.
	 *
	 * @param array<int,array> $befunde Gefundene Verstöße.
	 */
	public static function speichern( array $befunde ): void {
		global $wpdb;

		foreach ( $befunde as $b ) {
			// $wpdb->insert() bindet alle Werte selbst — hier ist nichts offen.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Eigene Tabelle, Werte werden von insert() gebunden.
			$wpdb->insert(
				zacheck_tabelle(),
				[
					'post_id'   => (int) ( $b['post_id'] ?? 0 ),
					'adresse'   => (string) ( $b['adresse'] ?? '' ),
					'regel'     => (string) ( $b['regel'] ?? '' ),
					'wcag'      => (string) ( $b['wcag'] ?? '' ),
					'schnipsel' => (string) ( $b['schnipsel'] ?? '' ),
					'hinweis'   => (string) ( $b['hinweis'] ?? '' ),
					'geprueft'  => (string) ( $b['geprueft'] ?? current_time( 'mysql' ) ),
				],
				[ '%d', '%s', '%s', '%s', '%s', '%s', '%s' ]
			);
		}
	}

	/** Gesamtzahl der Befunde. */
	public static function anzahl(): int {
		global $wpdb;

		$tabelle = zacheck_tabelle();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Eigene Tabelle, Name aus $wpdb->prefix, keine Eingabe beteiligt.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tabelle}" );
	}

	/** Zahl der betroffenen Adressen. */
	public static function seiten(): int {
		global $wpdb;

		$tabelle = zacheck_tabelle();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Eigene Tabelle, Name aus $wpdb->prefix, keine Eingabe beteiligt.
		return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT adresse) FROM {$tabelle}" );
	}

	/**
	 * Befunde je Regel zählen — Grundlage für die Mängelliste in der
	 * Barrierefreiheitserklärung.
	 *
	 * @return array<int,object> Zeilen mit regel, wcag, anzahl, seiten.
	 */
	public static function nach_regel(): array {
		global $wpdb;

		$tabelle = zacheck_tabelle();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Eigene Tabelle, Name aus $wpdb->prefix, keine Eingabe beteiligt.
		return (array) $wpdb->get_results( "SELECT regel, wcag, COUNT(*) AS anzahl, COUNT(DISTINCT adresse) AS seiten FROM {$tabelle} GROUP BY regel, wcag ORDER BY anzahl DESC" );
	}

	/**
	 * Befunde nach Adresse gruppiert.
	 *
	 * @param int $max Höchstzahl der Zeilen.
	 * @return array<string,array<int,object>>
	 */
	public static function nach_seite( int $max = 500 ): array {
		global $wpdb;

		$tabelle = zacheck_tabelle();

		// Der Tabellenname wird eingesetzt (siehe oben), die Höchstzahl als
		// Platzhalter gebunden — also der übliche, richtige Weg.
		//
		// Der Aufruf steht bewusst auf EINER Zeile: phpcs:ignore deckt immer
		// nur die unmittelbar folgende Zeile ab. Bei einem mehrzeiligen Aufruf
		// rutscht die Beanstandung darunter und die Ausnahme greift nicht.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Eigene Tabelle, Name aus $wpdb->prefix; der Wert läuft über prepare().
		$zeilen = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tabelle} ORDER BY adresse ASC, id ASC LIMIT %d", $max ) );

		$gruppen = [];
		foreach ( (array) $zeilen as $zeile ) {
			$gruppen[ $zeile->adresse ][] = $zeile;
		}

		return $gruppen;
	}
}
