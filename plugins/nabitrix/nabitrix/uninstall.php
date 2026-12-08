<?php
/**
 * Runs when the plugin is deleted from the WordPress admin.
 *
 * @package Nabitrix
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The plugin is not loaded during uninstall, so load what the cleanup needs by hand.
require_once __DIR__ . '/includes/class-plugin.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-schema.php';
require_once __DIR__ . '/includes/class-data-eraser.php';
require_once __DIR__ . '/includes/class-uninstaller.php';

\Nabitrix\Uninstaller::run();
