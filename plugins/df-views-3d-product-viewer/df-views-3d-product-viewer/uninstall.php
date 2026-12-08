<?php
/**
 * Uninstall: runs when the plugin is deleted from the Plugins screen (never on deactivation).
 *
 * Always removed: the version marker and the record of the one-time data copy. Settings and product fields are removed
 * only when the administrator ticked "Delete these settings and the DF Views fields of all products when the plugin is
 * deleted". The copies left by the earlier test build "DF Views for WooCommerce" (option df_views_woo_settings, meta
 * _df_views_*) are removed with them only when that build is no longer installed — while it is, they are its data.
 *
 * @package DFViewsWoo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$dfvi3dpr_settings = get_option( 'dfvi3dpr_settings', array() );
$dfvi3dpr_delete   = is_array( $dfvi3dpr_settings ) && ! empty( $dfvi3dpr_settings['delete_data'] );

delete_option( 'dfvi3dpr_version' );
delete_option( 'dfvi3dpr_migration' );

if ( $dfvi3dpr_delete ) {
	$dfvi3dpr_fields = array( 'enabled', 'product', 'placement', 'ratio', 'loading', 'options_cache', 'map', 'config' );
	delete_option( 'dfvi3dpr_settings' );
	foreach ( $dfvi3dpr_fields as $dfvi3dpr_field ) {
		delete_post_meta_by_key( '_dfvi3dpr_' . $dfvi3dpr_field );
	}
	if ( ! file_exists( WP_PLUGIN_DIR . '/df-views-for-woocommerce/df-views-for-woocommerce.php' ) ) {
		delete_option( 'df_views_woo_settings' );
		delete_option( 'df_views_woo_version' );
		foreach ( $dfvi3dpr_fields as $dfvi3dpr_field ) {
			delete_post_meta_by_key( '_df_views_' . $dfvi3dpr_field );
		}
	}
}
