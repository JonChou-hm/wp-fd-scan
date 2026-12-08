<?php
/**
 * Uninstall handler for Grafo for WooCommerce.
 *
 * Runs only when the plugin is deleted from the Plugins screen (not on
 * deactivation). The plugin does not create any custom database tables or
 * options of its own — every order it creates is a standard WooCommerce
 * order, owned and cleaned up by WooCommerce itself — so there is nothing
 * for this file to remove. It is kept as a placeholder for any future
 * plugin-owned data.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
