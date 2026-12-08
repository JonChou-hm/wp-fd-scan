<?php
/**
 * Uninstall SMSTunnel Notifications for Elementor Forms
 *
 * Removes all plugin data when uninstalled.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Elementor stores form settings in widget data
// Settings are removed when forms are deleted
// No additional cleanup needed
