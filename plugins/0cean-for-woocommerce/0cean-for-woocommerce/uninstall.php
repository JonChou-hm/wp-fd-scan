<?php
/**
 * Deleting the plugin removes what it kept. To leave the network first, untick "Let AI agents ask this store" and
 * tell the network; without the plugin the join file is gone and the network treats the store like any other.
 *
 * @package Open_Network_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'opnet_settings' );
delete_option( 'opnet_stats' );
delete_option( 'opnet_keys' );
delete_option( 'opnet_window' );
