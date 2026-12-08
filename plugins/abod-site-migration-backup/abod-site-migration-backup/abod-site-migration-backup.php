<?php
/**
 * Plugin Name: Abod Site Migration & Backup
 * Description: Create and restore standalone site backups with resumable, batched migration processing.
 * Version: 0.10.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Abod
 * License: GPL-2.0-or-later
 * Text Domain: abod-site-migration-backup
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
define( 'ABOD_WPM_VERSION', '0.10.1' );
define( 'ABOD_WPM_DIR', plugin_dir_path( __FILE__ ) );
define( 'ABOD_WPM_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
require_once ABOD_WPM_DIR . 'includes/class-abod-wpm-engine.php';
add_action( 'plugins_loaded', array( 'Abod_WPM_Engine', 'instance' ) );
