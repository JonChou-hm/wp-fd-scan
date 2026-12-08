<?php
/**
 * Uninstall SMSTunnel Notifications for Bookly
 *
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

wp_clear_scheduled_hook('smstunnel_bookly_send_reminders');

delete_option('smstunnel_bookly_settings');
delete_option('smstunnel_bookly_reminded');
delete_option('smstunnel_bookly_reminder_tries');
