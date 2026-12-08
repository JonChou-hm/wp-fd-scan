<?php
/**
 * Citedon Connector uninstall. Removes everything the plugin stored so nothing is left behind:
 * the four settings, the per-fix "already reported" guard options, and the artifact caches.
 * Runs only on a real uninstall (delete), never on deactivate.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) exit;

$citedon_conn_options = ['citedon_enabled', 'citedon_core_url', 'citedon_site_key', 'citedon_project_id'];
foreach ($citedon_conn_options as $citedon_conn_opt) {
    delete_option($citedon_conn_opt);
}

global $wpdb;

// Per-(recommendation, method) report guards: option keys are citedon_reported_<md5>.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off bulk option cleanup on uninstall; literal LIKE pattern, no user input, caching not applicable.
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'citedon_reported_%'");

// Cached artifacts + the admin notice transient.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off bulk transient cleanup on uninstall; literal LIKE patterns, no user input, caching not applicable.
$wpdb->query(
    "DELETE FROM {$wpdb->options}
      WHERE option_name LIKE '_transient_citedon_art_%'
         OR option_name LIKE '_transient_timeout_citedon_art_%'
         OR option_name LIKE '_transient_citedon_conn_notice'
         OR option_name LIKE '_transient_timeout_citedon_conn_notice'"
);
