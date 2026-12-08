<?php
/**
 * Start of the plugin, shared by its editions.
 *
 * The main plugin file defines the version, its own path and the name of the
 * edition, then includes this file.
 *
 * @package Lazybee\Admin
 * @since   1.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/*
 * The shared Lazybee library. Including it only registers this copy; the
 * library itself loads on plugins_loaded, so nothing below may call into it
 * while this file is being included.
 */
require_once __DIR__ . '/lib/lazybee-core/core.php';

/**
 * Capability required to open and save the plugin's settings.
 *
 * @since 0.5.0
 * @var string
 */
define( 'LAZYBEE_ADMIN_CAPABILITY', 'lazybee_admin_edit_settings' );

/*
 * Grants the capability to administrators on activation, and again on
 * admin_init for sites on which the plugin was active before the capability
 * existed.
 */
register_activation_hook( LAZYBEE_ADMIN_FILE, function () {

	/*
	 * WordPress includes this file after plugins_loaded has fired, so the
	 * shared library has to be loaded here before its classes can be used.
	 */
	if ( function_exists( 'lazybee_core_resolve' ) ) {
		lazybee_core_resolve();
	}

	// Without the class the grant is left to the admin_init hook below.
	if ( ! class_exists( 'Lazybee\\Core\\Menu' ) ) {
		return;
	}

	Lazybee\Core\Menu::ensure_capability( LAZYBEE_ADMIN_CAPABILITY );
} );
add_action( 'admin_init', function () {
	Lazybee\Core\Menu::ensure_capability( LAZYBEE_ADMIN_CAPABILITY );
} );

/*
 * WordPress looks a missing option up in the database on every request, while
 * a stored one is loaded with the autoloaded options. The option is therefore
 * stored empty until settings are saved; an empty option means the defaults.
 */
add_action( 'admin_init', function () {
	if ( false === get_option( LAZYBEE_ADMIN_OPTION, false ) ) {
		add_option( LAZYBEE_ADMIN_OPTION, array() );
	}
}, 1 );

/*
 * A module may have something to remove when the plugin is deactivated, such
 * as a file it wrote outside the plugin folder.
 */
register_deactivation_hook( LAZYBEE_ADMIN_FILE, array( 'Lazybee\\Admin\\Modules', 'deactivate' ) );

/**
 * Absolute path of the plugin directory, with trailing slash.
 *
 * @since 0.5.0
 * @var string
 */
define( 'LAZYBEE_ADMIN_PATH', plugin_dir_path( LAZYBEE_ADMIN_FILE ) );

/**
 * URL of the plugin directory, with trailing slash.
 *
 * @since 0.5.0
 * @var string
 */
define( 'LAZYBEE_ADMIN_URL', plugin_dir_url( LAZYBEE_ADMIN_FILE ) );

/**
 * Name of the option that holds every setting of the plugin.
 *
 * @since 0.5.0
 * @var string
 */
define( 'LAZYBEE_ADMIN_OPTION', 'lazybee_admin' );

require_once LAZYBEE_ADMIN_PATH . 'vendor/autoload.php';

add_action( 'plugins_loaded', array( 'Lazybee\\Admin\\Plugin', 'init' ) );

/*
 * Registers the plugin with the shared library, which lists it on the
 * Overview, Diagnostics and Import & Export screens and needs its capability,
 * defaults and sanitize callback for that.
 */
add_action( 'plugins_loaded', static function () {
	Lazybee\Core\Registry::register( array(
		'slug'       => 'lazybee-admin',
		// Not translated: translations must not be loaded before init.
		'name'       => Lazybee\Admin\Edition::product(),
		'version'    => LAZYBEE_ADMIN_VERSION,
		'option'     => LAZYBEE_ADMIN_OPTION,
		'capability' => LAZYBEE_ADMIN_CAPABILITY,
		// The position among the Lazybee plugins wherever they are listed.
		'priority'   => 5,
		// The oldest version of the shared library this plugin works with.
		'requires_core' => '0.1.0',
		'page'       => 'lazybee-admin',
		'dir'        => LAZYBEE_ADMIN_PATH,
		// The directory of the icons this plugin ships.
		'icons'      => LAZYBEE_ADMIN_PATH . 'assets/lazybee/icons',
		'defaults'   => array( 'Lazybee\\Admin\\Admin\\SettingsPage', 'default_options' ),
		'sanitize'   => array( 'Lazybee\\Admin\\Admin\\SettingsPage', 'sanitize' ),
		// The Diagnostics screen exists only while this plugin is active.
		'diagnostics' => true,
	) );

} );

/*
 * Supplies the labels of the screens the shared library renders, which has
 * no translations of its own. Hooked to init, because translations must not
 * be loaded earlier, and limited to the admin, the only place those screens
 * exist: a front-end request loads no translation file for them.
 */
add_action( 'init', static function () {

	if ( ! is_admin() || ! class_exists( 'Lazybee\\Core\\Admin\\Strings' ) ) {
		return;
	}

	Lazybee\Core\Admin\Strings::supply( array(
		'overview'       => __( 'Overview', 'lazybee-admin' ),
		'diagnostics'    => __( 'Diagnostics', 'lazybee-admin' ),
		'import_export'  => __( 'Import & Export', 'lazybee-admin' ),
		'sections'       => __( 'Sections', 'lazybee-admin' ),
		'theme_toggle'   => __( 'Toggle dark mode', 'lazybee-admin' ),
		'plugin'         => __( 'Plugin', 'lazybee-admin' ),
		'version'        => __( 'Version', 'lazybee-admin' ),
		'settings'       => __( 'Settings', 'lazybee-admin' ),
		'changed'        => __( 'Changed settings', 'lazybee-admin' ),
		'installed'      => __( 'Installed Lazybee plugins', 'lazybee-admin' ),
		'about'          => __( 'About Lazybee', 'lazybee-admin' ),
		'author'         => __( 'Author', 'lazybee-admin' ),
		'core'           => __( 'Lazybee Core', 'lazybee-admin' ),
		'core_intro'     => __( 'The shared library ships with the main Lazybee plugin and serves every Lazybee plugin on this site.', 'lazybee-admin' ),
		'loaded'         => __( 'Loaded', 'lazybee-admin' ),
		'plugins'        => __( 'Lazybee plugins', 'lazybee-admin' ),
		/* translators: %s: plugin folder the loaded copy came from */
		'loaded_from'    => __( 'Loaded from %s', 'lazybee-admin' ),
		'design_system'  => __( 'Design System', 'lazybee-admin' ),
		'design_system_hint' => __( 'The interface of every Lazybee screen.', 'lazybee-admin' ),
		/* translators: 1: number of changed settings, 2: number of settings in total */
		'changed_of'     => __( '%1$s of %2$s settings changed', 'lazybee-admin' ),
		/* translators: %s: number of changed settings */
		'changed_count'  => __( '%s settings changed', 'lazybee-admin' ),
		'no_settings_here' => __( 'No settings you may open.', 'lazybee-admin' ),
		'bundled_intro'  => __( 'Both libraries ship with the main Lazybee plugin and serve every Lazybee plugin on this site. An older plugin may still carry a copy of its own; where two are installed, the newer one wins.', 'lazybee-admin' ),
		'bundled_copies' => __( 'Where the library lives', 'lazybee-admin' ),
		'export'         => __( 'Export', 'lazybee-admin' ),
		'export_intro'   => __( 'Downloads the settings of the plugins you may access as one JSON file.', 'lazybee-admin' ),
		'export_button'  => __( 'Download settings (.json)', 'lazybee-admin' ),
		'import'         => __( 'Import', 'lazybee-admin' ),
		'import_intro'   => __( 'Replaces the settings of the plugins contained in a previously exported file. Plugins you may not access are skipped.', 'lazybee-admin' ),
		'import_button'  => __( 'Import settings', 'lazybee-admin' ),
		'import_file'    => __( 'Settings file', 'lazybee-admin' ),
		'import_hint'    => __( 'A JSON file from a previous export.', 'lazybee-admin' ),
		'scope' => __( 'Scope', 'lazybee-admin' ),
		'scope_all' => __( 'All plugins', 'lazybee-admin' ),
		'export_scope_hint' => __( 'Only the selected plugins are written to the file.', 'lazybee-admin' ),
		'import_scope_hint' => __( 'Only the selected plugins are overwritten; anything else in the file is ignored.', 'lazybee-admin' ),
		'scope_empty' => __( 'Select at least one plugin.', 'lazybee-admin' ),
		'imported_none' => __( 'Nothing was imported - the file contained none of the selected plugins.', 'lazybee-admin' ),
		/* translators: 1: number imported, 2: number selected */
		'imported_some' => __( '%1$s of %2$s selected plugins imported.', 'lazybee-admin' ),
		'no_permission'  => __( 'You are not allowed to do this.', 'lazybee-admin' ),
		'open_settings'  => __( 'Open settings', 'lazybee-admin' ),
		'family'         => __( 'Lazybee', 'lazybee-admin' ),
		'open_nav'       => __( 'Open settings navigation', 'lazybee-admin' ),
		'collapse_nav'   => __( 'Collapse settings navigation', 'lazybee-admin' ),
		'no_settings'    => __( 'None of the installed Lazybee plugins has settings you can edit right now.', 'lazybee-admin' ),
	), true );
} );
