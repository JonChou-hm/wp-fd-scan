<?php

namespace Pinecast;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Manual podcast sync.
 *
 * Initiate a manual podcast sync.
 */
function ajax_sync_podcast() {
    if (!isset($_POST['podcast'], $_POST['nonce'])) {
        die(-1);
    }

    check_ajax_referer('pinecast-security', 'nonce');

    if ($podcast = get_podcast(wp_unslash($_POST['podcast']))) {
        // Manual syncs re-fetch transcripts and chapters so edits show up immediately.
        if (!$podcast->sync_episodes(true)) {
            // Keep the error so that the settings page shows it after a reload.
            $podcast->update();
            wp_send_json(array(
                'success' => false,
                'error' => $podcast->get_last_error(),
            ));
            return;
        }
        $podcast->sync_artwork();
        $podcast
            ->set_last_updated()
            ->update();
    } else {
        wp_send_json(array(
            'success' => false,
            'error' => 'podcast not found',
        ));
        return;
    }

    wp_send_json(array(
        'success' => true,
        'last_updated' => $podcast->get_last_updated(),
        'last_updated_display' => format_last_updated($podcast->get_last_updated()),
    ));
}
add_action('wp_ajax_pinecast_sync_podcast', 'Pinecast\ajax_sync_podcast');
