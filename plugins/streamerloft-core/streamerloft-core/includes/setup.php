<?php
namespace StreamerLoft\Core;
if (!defined('ABSPATH')) { exit; }

function page_definitions(): array {
    // The keys are load-bearing. They are the block attribute enum, the page
    // slug and the _streamerloft_managed meta value, so only the titles are
    // translated. Wrapping a key would orphan every page already created.
    return ['home' => __('Home', 'streamerloft-core'), 'clips' => __('Clips', 'streamerloft-core'), 'about' => __('About', 'streamerloft-core'), 'schedule' => __('Schedule', 'streamerloft-core')];
}
function managed_pages(): array { return (array) get_option('streamerloft_pages', []); }
function prepare_pages(): array|\WP_Error {
    if (!current_user_can('manage_options')) { return new \WP_Error('forbidden', __('Administrator access required.', 'streamerloft-core')); }
    if (!add_option('streamerloft_setup_lock', time(), '', false)) {
        $old = (int) get_option('streamerloft_setup_lock');
        if ($old >= time() - 60) { return new \WP_Error('busy', __('Another setup request is running. Please try again shortly.', 'streamerloft-core')); }
        global $wpdb;
        // Atomic compare-and-delete: delete_option could remove another request's replacement lock.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Match the observed expired value; invalidate the option cache immediately below.
        $wpdb->delete($wpdb->options, ['option_name' => 'streamerloft_setup_lock', 'option_value' => (string) $old]);
        wp_cache_delete('streamerloft_setup_lock', 'options');
        if (!add_option('streamerloft_setup_lock', time(), '', false)) { return new \WP_Error('busy', __('Another setup request is running.', 'streamerloft-core')); }
    }
    try { return prepare_pages_locked(); } finally { delete_option('streamerloft_setup_lock'); }
}
function prepare_pages_locked(): array|\WP_Error {
    $pages = managed_pages();
    foreach (page_definitions() as $view => $title) {
        if (isset($pages[$view])) {
            $post = get_post($pages[$view]);
            if (!$post || $post->post_status === 'trash' || get_post_meta($post->ID, '_streamerloft_managed', true) !== $view) {
                return new \WP_Error('missing_page', __('A managed page was removed or changed. Restore it from Trash before continuing.', 'streamerloft-core'));
            }
            continue;
        }
        // Recover a page if a previous request stopped between creation and mapping.
        $existing = get_posts(['post_type' => 'page', 'post_status' => ['draft', 'publish', 'private', 'pending'], 'meta_key' => '_streamerloft_managed', 'meta_value' => $view, 'numberposts' => 1]);
        $id = $existing ? $existing[0]->ID : wp_insert_post(['post_type' => 'page', 'post_status' => 'draft', 'post_title' => $title, 'post_name' => 'streamer-' . $view, 'post_content' => '<!-- wp:streamerloft/view {"view":"' . $view . '"} /-->', 'meta_input' => ['_streamerloft_managed' => $view]], true);
        if (is_wp_error($id)) { return $id; }
        $pages[$view] = $id;
        update_option('streamerloft_pages', $pages, false);
    }
    return $pages;
}
function apply_setup(array $config, bool $homepage): true|\WP_Error {
    if (!current_user_can('manage_options')) { return new \WP_Error('forbidden', __('Administrator access required.', 'streamerloft-core')); }
    $config = clean_settings($config);
    if (is_wp_error($config)) { return $config; }
    $pages = prepare_pages();
    if (is_wp_error($pages)) { return $pages; }
    if (!get_option('streamerloft_before_setup')) {
        add_option('streamerloft_before_setup', ['show_on_front' => get_option('show_on_front'), 'page_on_front' => get_option('page_on_front')], '', false);
    }
    update_option('streamerloft_settings', $config, false);
    foreach ($pages as $id) {
        if (get_post_status($id) === 'draft') {
            $result = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
            if (is_wp_error($result)) { return $result; }
        }
    }
    if ($homepage) { update_option('show_on_front', 'page'); update_option('page_on_front', $pages['home']); }
    update_option('streamerloft_setup_complete', true, false);
    return true;
}
function page_url(string $view): string {
    $id = managed_pages()[$view] ?? 0;
    if (!$id) { return ''; }
    if (previewing()) {
        return add_query_arg(['streamerloft_preview' => 1, '_streamerloft_nonce' => wp_create_nonce('streamerloft_preview')], get_preview_post_link($id));
    }
    return get_post_status($id) === 'publish' ? get_permalink($id) : '';
}
function previewing(): bool {
    return isset($_GET['streamerloft_preview']) && current_user_can('manage_options') && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_streamerloft_nonce'] ?? '')), 'streamerloft_preview');
}
