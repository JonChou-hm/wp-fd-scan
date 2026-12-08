<?php
/**
 * Fired when the plugin is deleted: removes the plugin's data when Settings › Advanced Controls ›
 * Remove All Data on Deletion is on (Core\Uninstaller). Data Smart Swatches Pro shares stays while
 * Pro is installed.
 *
 * @link       https://shapedplugin.com
 * @since      1.0.0
 *
 * @package    Smart_Swatches
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Nothing to clean up with: an incomplete copy (no vendor/ folder) is deleted as it is.
if ( ! is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	return;
}
require_once __DIR__ . '/vendor/autoload.php';

ShapedPlugin\SmartSwatches\Core\Uninstaller::run();
