<?php
/**
 * Uninstall routine.
 *
 * Always removes the scheduled event and the temporary state. The settings,
 * the certificate file (with its private folder) and the password are removed
 * only when "Delete the settings and the certificate when the plugin is
 * deleted" is on (Settings tab). The fiscal fields of the products
 * (_dotes_nfe_* meta) are never removed: they belong to the catalog and the
 * NF-e issuer of the store may use them.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/class-dotes-fiscal-vault.php';

/**
 * Removes the data of the current site.
 */
function dotes_fiscal_uninstall_site() {
	wp_clear_scheduled_hook( 'dotes_fiscal_daily' );
	delete_option( 'dotes_fiscal_do_activation_redirect' );

	$settings = get_option( 'dotes_fiscal_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_data'] ) ) {
		return;
	}

	Dotes_Fiscal_Vault::delete_all();
	foreach ( array( 'dotes_fiscal_settings', 'dotes_fiscal_certificate', 'dotes_fiscal_certificate_password', 'dotes_fiscal_vault_check', 'dotes_fiscal_expiry_sent' ) as $option ) {
		delete_option( $option );
	}
	delete_metadata( 'user', 0, 'dotes_fiscal_dismissed', '', true );
	delete_metadata( 'user', 0, 'dotes_fiscal_onboarding_dismissed', '', true );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $dotes_fiscal_site_id ) {
		switch_to_blog( $dotes_fiscal_site_id );
		dotes_fiscal_uninstall_site();
		restore_current_blog();
	}
} else {
	dotes_fiscal_uninstall_site();
}
