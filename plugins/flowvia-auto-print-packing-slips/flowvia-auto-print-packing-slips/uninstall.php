<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/flowvia-auto-print-packing-slips.php';

if ( class_exists( \Flowvia\AutoPrintPackingSlips\Plugin::class ) ) {
	\Flowvia\AutoPrintPackingSlips\Plugin::uninstall();
}
