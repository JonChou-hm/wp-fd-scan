<?php
/**
 * Plugin Name:       fepo — GDPR Cookie Scanner
 * Description:       Checks whether your cookie banner actually works — trackers before consent. Powered by fepo.
 * Version:           1.0.4
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            fepo
 * Author URI:        https://fepo.app
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fepo-gdpr-scanner
 * Domain Path:       /languages
 */

/*
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'FEPO_GDPR_VERSION',    '1.0.4' );
define( 'FEPO_GDPR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FEPO_GDPR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once FEPO_GDPR_PLUGIN_DIR . 'includes/class-fepo-hub.php';
require_once FEPO_GDPR_PLUGIN_DIR . 'includes/class-tracker-list.php';
require_once FEPO_GDPR_PLUGIN_DIR . 'includes/class-plugin-detector.php';
require_once FEPO_GDPR_PLUGIN_DIR . 'includes/class-cmp-guides.php';
require_once FEPO_GDPR_PLUGIN_DIR . 'includes/class-scanner.php';
require_once FEPO_GDPR_PLUGIN_DIR . 'admin/class-admin-page.php';

/**
 * Main plugin class — Bootstrap Singleton.
 */
final class Fepo_Gdpr_Scanner {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Note: load_plugin_textdomain() is intentionally NOT called — since
        // WordPress 4.6 translations for WordPress.org-hosted plugins load
        // automatically by slug. Manual loading is discouraged (Plugin Check).
        add_action( 'plugins_loaded', array( $this, 'boot_admin' ) );

        register_activation_hook( __FILE__, array( $this, 'activate' ) );
        register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );
    }

    public function boot_admin() {
        if ( ! is_admin() ) return;
        Fepo_Gdpr_Scanner_Admin::instance()->init();
    }

    /**
     * Plugin activation — placeholder for future setup (e.g. default options).
     */
    public function activate() {
        // Nothing yet — reserved for Bau-Stufe 2 (known-trackers cache setup).
    }

    /**
     * Plugin deactivation — placeholder for future cleanup.
     */
    public function deactivate() {
        // Nothing yet — reserved for Bau-Stufe 2 (Transient flush).
    }
}

Fepo_Gdpr_Scanner::instance();
