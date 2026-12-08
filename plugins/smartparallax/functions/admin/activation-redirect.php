<?php
defined('ABSPATH') || exit;

/**
 * Post-Activation Redirect
 * Wird genau einmal nach Plugin-Aktivierung ausgeführt
 */

add_action('admin_init', function () {

    // Plugin-Slug dynamisch bestimmen
    $plugin_slug = basename(dirname(dirname(__DIR__)));

    // Prüfen, ob Redirect-Flag gesetzt ist
    if (!get_option($plugin_slug . '_do_activation_redirect')) {
        return;
    }

    // Flag sofort entfernen (wichtig: nur einmal!)
    delete_option($plugin_slug . '_do_activation_redirect');

    // Sicherheit: keine Redirects bei AJAX, REST oder Bulk-Aktivierung
    if (
        wp_doing_ajax()
        || defined('REST_REQUEST')
        || isset($_GET['activate-multi'])
    ) {
        return;
    }

    // Ziel: Info-Seite des Plugins
    wp_safe_redirect(
        admin_url('admin.php?page=' . $plugin_slug . '_info')
    );
    exit;
});