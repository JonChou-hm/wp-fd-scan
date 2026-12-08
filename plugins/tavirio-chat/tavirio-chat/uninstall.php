<?php
/**
 * Removes the plugin's settings when the plugin is deleted.
 *
 * @package TavirioChat
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'tavirio_chat_settings' );
delete_option( 'tavirio_chat_site_check' );
