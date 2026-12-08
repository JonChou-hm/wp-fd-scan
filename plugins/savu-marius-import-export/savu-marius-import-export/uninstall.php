<?php
/**
 * Dezinstalare: șterge tabelele și opțiunile DOAR dacă e bifată setarea
 * „Șterge toate datele plugin-ului la dezinstalare” (implicit NU). Produsele importate nu se ating niciodată.
 *
 * @package SavuMarius\ImportExport
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$smie_settings = get_option( 'smie_settings', array() );
if ( empty( $smie_settings['delete_data_on_uninstall'] ) ) {
	return;
}

if ( is_file( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
	\SavuMarius\ImportExport\Install\Schema::drop();
	// Marcajul migrării din versiunea veche (datele versiunii vechi nu se ating).
	delete_option( \SavuMarius\ImportExport\Install\Migration::FLAG );
	delete_option( \SavuMarius\ImportExport\Install\Migration::LOCK );
}
delete_option( 'smie_settings' );
