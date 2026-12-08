<?php
/**
 * Fired when the plugin is uninstalled (deleted via WP Admin).
 *
 * This file runs only when a user deletes the plugin from the WordPress
 * admin. It is NOT called on deactivation. Use this to remove all plugin
 * data (options, meta, custom tables) so the site is left clean.
 *
 * @package DevlinGeoPulse
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'devlin_geo_pulse_enable' );
delete_option( 'devlin_geo_pulse_heartbeat_interval' );
delete_option( 'devlin_geo_pulse_privacy_notice' );
delete_option( 'devlin_geo_pulse_version' );

delete_transient( 'devlin_geo_pulse_presence_state' );
wp_cache_delete( 'presence_state', 'devlin_geo_pulse' );
