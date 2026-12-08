<?php
/**
 * Uninstall: remove the connection options.
 *
 * We KEEP the backups in wp-content/uploads/adacomply-originals-<random>/, the
 * adacomply_backup_folder option that names that folder, and the
 * _adacomply_* post meta on purpose. After uninstall the fixed PDFs stay in
 * place at their URLs, and the backups are the only copy of the original files.
 * Deleting them would make the change impossible to undo. A site owner who
 * wants them gone can delete that folder by hand.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-adacomply-settings.php';

ADAComply_Settings::delete_all();
// Restore reports still waiting to be sent: nobody can receive them now.
delete_option( 'adacomply_pending_restore_reports' );
wp_clear_scheduled_hook( 'adacomply_send_restore_reports' );
// Replay-guard keys (ADAComply_Replay_Guard): short-lived, no use without the plugin.
global $wpdb;
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'adacomply_seen_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
