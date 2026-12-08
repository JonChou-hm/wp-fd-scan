<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Removes the plugin's options, API keys, webhooks and shipping zone. The
 * platform was already notified on deactivation, so nothing is sent to it.
 *
 * @link       https://pro.skydropx.com/es-MX/merchant_stores
 * @since      1.0.0
 *
 * @package    Skydropx
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/skydropx-autoloader.php';

use Skydropx\Admin\Skydropx_Admin_Notices;
use Skydropx\Includes\Skydropx_Quotation_Settings;
use Skydropx\Includes\Skydropx_Repository;
use Skydropx\Includes\Skydropx_Shipping_Zone;

// The main plugin file is not loaded on uninstall; the zone lookup needs this constant.
defined( 'SKYDROPX_SHIPPING_ZONE_NAME' ) || define( 'SKYDROPX_SHIPPING_ZONE_NAME', 'Skydropx' );

$skydropx_options = array(
	Skydropx_Quotation_Settings::OPTION_ENABLE_QUOTATION,
	Skydropx_Quotation_Settings::OPTION_QUOTATION_BASE_URL,
	Skydropx_Admin_Notices::NOTICES_OPTION_KEY,
	'skydropx_visited_permalink_view',
	'skydropx_previous_permalink_structure',
	'skydropx_permalinks_auto_updated',
);

foreach ( $skydropx_options as $skydropx_option ) {
	delete_option( $skydropx_option );
}

$skydropx_repository = new Skydropx_Repository();
$skydropx_repository->delete_api_keys();

if ( class_exists( 'WC_Shipping_Zones' ) ) {
	$skydropx_repository->clean_webhooks();
	Skydropx_Shipping_Zone::remove();
}
