<?php
/**
 * Rotina de desinstalação (executada ao EXCLUIR o plugin no wp-admin).
 *
 * As configurações são sempre removidas. Os registros de consentimento são
 * MANTIDOS por padrão, pois servem como prova de consentimento perante a
 * ANPD (art. 8º, §2º da LGPD). Para apagá-los também, adicione ao
 * wp-config.php ANTES de excluir o plugin:
 *
 *     define( 'WLCM_DELETE_LOGS_ON_UNINSTALL', true );
 *
 * @package UseSite_LGPD_Consent_Mode
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove os dados do plugin do site atual.
 */
function wlcm_uninstall_site(): void {
	global $wpdb;

	wp_clear_scheduled_hook( 'wlcm_purge_logs' );
	delete_option( 'wlcm_options' );
	delete_option( 'wlcm_db_version' );

	if ( defined( 'WLCM_DELETE_LOGS_ON_UNINSTALL' ) && WLCM_DELETE_LOGS_ON_UNINSTALL ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'lgpd_consent_logs' ) );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wlcm_site_id ) {
		switch_to_blog( (int) $wlcm_site_id );
		wlcm_uninstall_site();
		restore_current_blog();
	}
} else {
	wlcm_uninstall_site();
}
