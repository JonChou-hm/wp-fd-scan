<?php
/**
 * Uninstall: removes every option, transient, post meta and WP-Cron event of the plugin, on every site of a
 * network. WordPress runs this file only when the plugin is deleted, and defines WP_UNINSTALL_PLUGIN first.
 *
 * @package UPGeoSEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Lifecycle.php';
require_once __DIR__ . '/src/Google/Connection.php';
require_once __DIR__ . '/src/Google/Api.php';
require_once __DIR__ . '/src/Uninstaller.php';

UPGeoSEO\Uninstaller::run();
