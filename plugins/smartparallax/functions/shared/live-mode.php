<?php
defined('ABSPATH') || exit;

$plugin_slug = basename(dirname(dirname(__DIR__)));

/*
|--------------------------------------------------------------------------
| Für ALLE Besucher: gespeicherte Live-Klassen injizieren
|--------------------------------------------------------------------------
*/
add_action('wp_enqueue_scripts', function () use ($plugin_slug) {

    if (is_admin()) return;
    if (!is_singular()) return;

    $stored = get_option($plugin_slug . '_live_classes_' . get_the_ID(), []);
    if (empty($stored) || !is_array($stored)) return;

    wp_localize_script($plugin_slug . '-shared', 'SPF_LIVE_CLASSES', $stored);

}, 15);


/*
|--------------------------------------------------------------------------
| Nur für Editoren: Live-Mode-UI laden
|--------------------------------------------------------------------------
*/
add_action('wp_enqueue_scripts', function () use ($plugin_slug) {

    if (is_admin()) return;
    if (!is_singular()) return;
    if (!is_user_logged_in()) return;
    if (!current_user_can('edit_post', get_the_ID())) return;
    if (!get_option($plugin_slug . '_live_mode', false)) return;

    wp_localize_script(
        $plugin_slug . '-frontend',
        'spf_live',
        [
            'enabled'  => true,
            'ajax_url' => admin_url('admin-ajax.php'),
            'post_id'  => get_the_ID(),
            'nonce'    => wp_create_nonce($plugin_slug . '_live_nonce'),
        ]
    );

}, 15);


/*
|--------------------------------------------------------------------------
| AJAX – Speichern
|--------------------------------------------------------------------------
*/
add_action('wp_ajax_spf_live_save', function () use ($plugin_slug) {

    if (!isset($_POST['nonce']) ||
        !wp_verify_nonce($_POST['nonce'], $plugin_slug . '_live_nonce')) {
        wp_send_json_error('Invalid nonce');
    }

    $post_id = intval($_POST['post_id']);

    if (!current_user_can('edit_post', $post_id)) {
        wp_send_json_error('No permission');
    }

    $selector = sanitize_text_field($_POST['selector']);
    $classes  = sanitize_text_field($_POST['classes']);

    if (empty($selector)) {
        wp_send_json_error('No selector');
    }

    $option_key = $plugin_slug . '_live_classes_' . $post_id;
    $stored = get_option($option_key, []);

    if (!is_array($stored)) $stored = [];

    if ($classes === '') {
        unset($stored[$selector]);
    } else {
        $stored[$selector] = $classes;
    }

    update_option($option_key, $stored, false);

    wp_send_json_success();
});
