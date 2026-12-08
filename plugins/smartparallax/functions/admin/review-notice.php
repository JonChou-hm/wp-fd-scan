<?php
defined('ABSPATH') || exit;

$plugin_slug = basename(dirname(dirname(__DIR__)));

$review_dismissed_key  = $plugin_slug . '_review_dismissed';
$review_activation_key = $plugin_slug . '_activation_time';
$review_remind_key     = $plugin_slug . '_review_remind';

/*
|--------------------------------------------------------------------------
| Aktivierungszeit speichern
|--------------------------------------------------------------------------
*/
add_action('admin_init', function () use ($review_activation_key) {

    if (!get_option($review_activation_key)) {
        update_option($review_activation_key, time());
    }

});

/*
|--------------------------------------------------------------------------
| Aktionen verarbeiten
|--------------------------------------------------------------------------
*/
add_action('admin_init', function () use (
    $plugin_slug,
    $review_dismissed_key,
    $review_remind_key
) {

    if (!current_user_can('manage_options')) {
        return;
    }

    /* Nie wieder anzeigen */
    if (
        isset($_GET[$plugin_slug . '_review_dismiss']) &&
        check_admin_referer($plugin_slug . '_review_action')
    ) {

        update_option($review_dismissed_key, true);

        wp_safe_redirect(remove_query_arg([
            $plugin_slug . '_review_dismiss',
            '_wpnonce'
        ]));
        exit;
    }

    /* Später erinnern */
    if (
        isset($_GET[$plugin_slug . '_review_remind']) &&
        check_admin_referer($plugin_slug . '_review_action')
    ) {

        update_option($review_remind_key, time());

        wp_safe_redirect(remove_query_arg([
            $plugin_slug . '_review_remind',
            '_wpnonce'
        ]));
        exit;
    }

});

/*
|--------------------------------------------------------------------------
| Bewertungs-Hinweis anzeigen
|--------------------------------------------------------------------------
*/
add_action('admin_notices', function () use (
    $plugin_slug,
    $review_dismissed_key,
    $review_activation_key,
    $review_remind_key
) {

    if (!current_user_can('manage_options')) {
        return;
    }

    if (get_option($review_dismissed_key)) {
        return;
    }

    $activation_time = get_option($review_activation_key);

    /* Erste Anzeige nach 7 Tagen */
    if (!$activation_time || (time() - $activation_time) < 7 * DAY_IN_SECONDS) {
        return;
    }

    /* Erinnerung nach 14 Tagen */
    $remind_time = get_option($review_remind_key);

    if ($remind_time && (time() - $remind_time) < 14 * DAY_IN_SECONDS) {
        return;
    }

    $review_url = "https://wordpress.org/support/plugin/{$plugin_slug}/reviews/#new-post";

    $dismiss_url = wp_nonce_url(
        add_query_arg($plugin_slug . '_review_dismiss', '1'),
        $plugin_slug . '_review_action'
    );

    $remind_url = wp_nonce_url(
        add_query_arg($plugin_slug . '_review_remind', '1'),
        $plugin_slug . '_review_action'
    );

    echo '<div class="notice notice-info">';

    echo '<p><strong>' . esc_html__( 'Do you like SmartParallax?', 'smartparallax' ) . '</strong></p>';

    echo '<p>' .
        esc_html__( 'If the plugin is helpful and you are happy with it, I would really appreciate a short', 'smartparallax' ) .
        ' <strong>⭐⭐⭐⭐⭐ ' . esc_html__( 'review', 'smartparallax' ) . '</strong> ' .
        esc_html__( 'in the WordPress plugin directory.', 'smartparallax' ) . '<br>' .
        esc_html__( 'Your feedback helps other WordPress users discover the plugin and supports further development.', 'smartparallax' ) .
        '</p>';

    echo '<p>';

    echo '<a href="' . esc_url($review_url) . '" target="_blank" class="button button-primary">' . esc_html__( 'Rate now', 'smartparallax' ) . '</a> ';

    echo '<a href="' . esc_url($remind_url) . '" class="button">' . esc_html__( 'Remind me later', 'smartparallax' ) . '</a> ';

    echo '<a href="' . esc_url($dismiss_url) . '" class="button-link">' . esc_html__( 'Never show again', 'smartparallax' ) . '</a>';

    echo '</p>';

    echo '</div>';

});