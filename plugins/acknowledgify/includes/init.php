<?php
/**
 * Loads every plugin module.
 *
 * This is the only place files are required. Previously constants.php was
 * require_once'd from three separate files, which made the load order hard to
 * follow for no benefit.
 *
 * @package Acknowledgify
 */

namespace Acknowledgify\Includes;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'includes/constants.php';
require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'includes/helpers.php';
require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'includes/tokens.php';
require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'includes/humans-txt.php';
require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'includes/meta-tags.php';
require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'includes/footer-link.php';
require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'includes/php-snippet.php';
require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'includes/hooks.php';

// The settings screen is admin-only, but the sanitiser it owns is not: it is
// reachable from the Settings API on save and from the import handler.
if ( is_admin() ) {
	require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'admin/admin-settings.php';
	require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'admin/admin-menu.php';
}

Hooks::init();
