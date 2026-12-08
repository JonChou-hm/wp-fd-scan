<?php
/**
 * Removing the plugin removes its two options (the settings and the last connection check). Nothing else is stored.
 *
 * @package MirrorTry
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'mirrortry_settings' );
delete_option( 'mirrortry_status' );
