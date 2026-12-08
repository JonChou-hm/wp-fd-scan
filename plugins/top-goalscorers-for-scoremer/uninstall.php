<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package TopGoalscorersForScoremer
 */

// If uninstall is not called from WordPress, exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
  exit;
}

// This plugin does not store any options or database data,
// so there is nothing to clean up on uninstall.
