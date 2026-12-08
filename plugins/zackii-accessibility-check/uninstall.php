<?php
/**
 * Aufräumen bei der Deinstallation.
 *
 * Zur direkten Abfrage: eigene Tabelle, Name aus $wpdb->prefix plus fester
 * Zeichenkette. prepare() kann Bezeichner grundsätzlich nicht binden, und an
 * dieser Stelle kommt keine Eingabe von außen an. Siehe auch die ausführliche
 * Begründung in includes/class-zacheck-ergebnisse.php.
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$zacheck_tabelle = $wpdb->prefix . 'zacheck_befunde';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Eigene Tabelle, Name aus $wpdb->prefix. Der Schema-Wechsel ist hier gewollt: uninstall.php ist genau der Ort, an dem ein Plugin seine eigene Tabelle entfernt.
$wpdb->query( "DROP TABLE IF EXISTS {$zacheck_tabelle}" );

delete_option( 'zacheck_db_version' );
delete_option( 'zacheck_letzter_lauf' );
delete_transient( 'zacheck_letztes_ergebnis' );
