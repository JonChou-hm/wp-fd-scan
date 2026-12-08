<?php

namespace Pinecast\Frontend;

if (!defined('ABSPATH')) exit; // Exit if accessed directly


/**
 * Does the current view render at least one synced Pinecast episode?
 *
 * Covers both single episode views and list views (home / blog index /
 * archives / search), so timecodes work on post lists too, not just
 * permalinks. Synced episodes are identified by the `_pinecast_id` post meta.
 *
 * We do NOT resolve the podcast to check its player type, because the [audio]
 * markup is baked into post_content at sync time — the authoritative signal for
 * "is there a WordPress player?" is the actual DOM, which the script self-checks
 * (and no-ops on iframe-player episodes).
 *
 * @return bool
 */
function view_has_pinecast_episode() {
    if (is_singular()) {
        $post = get_queried_object();
        return ($post instanceof \WP_Post) && (bool) get_post_meta($post->ID, '_pinecast_id', true);
    }

    // List views: scan the main query's posts. Post meta for these is primed by
    // the main query, so these lookups hit the object cache, not the database.
    global $wp_query;
    if (empty($wp_query) || empty($wp_query->posts)) {
        return false;
    }
    foreach ($wp_query->posts as $post) {
        if (!empty($post->ID) && get_post_meta($post->ID, '_pinecast_id', true)) {
            return true;
        }
    }

    return false;
}


/**
 * Enqueue the front-end timecode-linking assets.
 *
 * Loads a small script/stylesheet on any front-end view that renders a synced
 * Pinecast episode (single or list). The script itself self-gates per content
 * root on the presence of a WordPress built-in player, so iframe-player
 * episodes simply no-op.
 */
function enqueue_timecode_assets() {
    if (is_admin() || !view_has_pinecast_episode()) {
        return;
    }

    wp_enqueue_script(
        'pinecast-timecodes',
        plugins_url('dist/frontend/js/pinecast-timecodes.min.js', Pinecast()->file),
        array(),
        Pinecast()->version,
        true
    );
    wp_enqueue_style(
        'pinecast-timecodes',
        plugins_url('dist/frontend/css/pinecast-timecodes.css', Pinecast()->file),
        array(),
        Pinecast()->version
    );

    wp_localize_script('pinecast-timecodes', 'pinecastTimecodes', array(
        // Where themes put the post body: most themes use .entry-content, and
        // Elementor Pro's theme builder uses its Post Content widget.
        'contentSelector' => apply_filters('pinecast/timecodes/content_selector', '.entry-content, .elementor-widget-theme-post-content'),
        'labelPlayFrom'   => __('Play from %s', 'pinecast'),
    ));
}
add_action('wp_enqueue_scripts', 'Pinecast\Frontend\enqueue_timecode_assets');
