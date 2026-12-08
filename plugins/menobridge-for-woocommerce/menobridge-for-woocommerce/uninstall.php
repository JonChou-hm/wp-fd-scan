<?php
/**
 * Deleting the plugin (spec E12): best effort. Tells MenoBridge to
 * disconnect, deletes MenoBridge's API key and webhooks from this shop, then
 * the plugin's own options.
 *
 * @package MenoBridge_For_WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/constants.php';
require_once __DIR__ . '/includes/class-connection.php';

MenoBridge_WC_Connection::uninstall();
