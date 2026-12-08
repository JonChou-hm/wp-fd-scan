<?php
/**
 * Uninstall handler: removes all plugin tables, options, transients and cron
 * events from every site. Runs only when WordPress deletes the plugin.
 *
 * @package Linkastra
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';

\Linkastra\BrokenLinkScanner\Autoloader::register( 'Linkastra\\BrokenLinkScanner\\', __DIR__ . '/src' );

( new \Linkastra\BrokenLinkScanner\Lifecycle\Uninstaller() )->uninstall();
