<?php
/**
 * Removes the plugin settings (API URL and token) on uninstall.
 *
 * @package Radio42ControlCenter
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'r42cc_settings' );
