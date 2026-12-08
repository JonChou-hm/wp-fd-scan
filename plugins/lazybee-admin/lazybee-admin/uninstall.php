<?php
/**
 * Removes the plugin's data when the plugin is deleted.
 *
 * @package Lazybee\Admin
 * @since   0.5.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	die();
}

/*
 * Lazybee Admin and Lazybee Admin Pro share the option and the capability.
 * Nothing is removed while the other edition is still installed.
 */
foreach ( array( 'lazybee-admin-pro/lazybee-admin-pro.php', 'lazybee-admin/lazybee-admin.php' ) as $lazybee_edition ) {
	if ( dirname( $lazybee_edition ) !== basename( __DIR__ ) && file_exists( dirname( __DIR__ ) . '/' . $lazybee_edition ) ) {
		return;
	}
}

unset( $lazybee_edition );

// The modules remove their own data. The plugin is not loaded during an
// uninstall, so its classes are made available here.
require_once __DIR__ . '/vendor/autoload.php';

// On a network every site has its own settings and roles.
$lazybee_sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );

foreach ( $lazybee_sites as $lazybee_site ) {

	if ( $lazybee_site ) {
		switch_to_blog( $lazybee_site );
	}

	delete_option( 'lazybee_admin' );

	Lazybee\Admin\Modules::call( 'uninstall_site' );

	/*
	 * The plugin's capability is stored on the roles it was granted to, and a
	 * separate option records that the default grant has happened. Both are
	 * removed, the capability from every role.
	 */
	delete_option( 'lazybee_cap_default_lazybee_admin_edit_settings' );

	foreach ( array_keys( wp_roles()->roles ) as $lazybee_role_name ) {

		$lazybee_role = get_role( $lazybee_role_name );

		if ( $lazybee_role && $lazybee_role->has_cap( 'lazybee_admin_edit_settings' ) ) {
			$lazybee_role->remove_cap( 'lazybee_admin_edit_settings' );
		}
	}

	if ( $lazybee_site ) {
		restore_current_blog();
	}
}

unset( $lazybee_sites, $lazybee_site, $lazybee_role_name, $lazybee_role );

// What a module stored outside the database, such as a file in wp-content.
Lazybee\Admin\Modules::call( 'uninstall' );
