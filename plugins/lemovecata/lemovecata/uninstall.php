<?php
/**
 * Uninstall LeMoveCATA.
 *
 * Fired when the plugin is deleted via the WordPress admin.
 *
 * @package LeMoveCATA
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once dirname(__FILE__) . '/includes/install.php';

lemovecata_uninstall();
