<?php
/**
 * Remove the plugin's settings when it is deleted.
 *
 * Cached tracking results expire on their own within an hour.
 *
 * @package SoftSquare_Parcel_Tracking_For_TCS
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'ptft_settings' );
