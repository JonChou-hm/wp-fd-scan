<?php
/**
 * Uninstall routine of the free version. Comparisons and products are only removed when the site
 * enabled "Remove everything when the plugin is deleted".
 *
 * @package Showroom
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/cleanup.php';
devenzi_showroom_cleanup_all();
