<?php
/**
 * Uninstall: remove the plugin's own options and scheduled event.
 *
 * Deliberately leaves imported posts, their meta, and sideloaded media in place —
 * uninstalling the importer must never delete the content it brought in.
 *
 * @package toposeo-importer-for-substack
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$toposub_options = array(
	'toposub_settings',
	'toposub_filing',
	'toposub_import_queue',
	'toposub_import_total',
	'toposub_import_stats',
);
foreach ( $toposub_options as $toposub_option ) {
	delete_option( $toposub_option );
}
