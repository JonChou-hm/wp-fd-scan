<?php

/**
 * Internationalization Functions
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Load plugin textdomain.
 */
function fluentor_load_textdomain()
{
    // Kept intentionally: the plugin ships and writes its own .mo files under
    // /languages (Domain Path), which WordPress.org auto-loading does not cover
    // for manual installs.
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
    load_plugin_textdomain(
        FLUENTOR_TEXT_DOMAIN,
        false,
        dirname(plugin_basename(FLUENTOR_PLUGIN_FILE)) . '/languages/'
    );
}
// Hooked in main plugin file: add_action('init', 'fluentor_load_textdomain');