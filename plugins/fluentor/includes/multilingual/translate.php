<?php

/**
 * Multilingual — Translation lookup helpers and singular query swap
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return translated sibling posts keyed by language.
 *
 * Results are cached for the current request and in the object cache (keyed by
 * translation group) so repeated calls — e.g. hreflang output plus the language
 * switcher resolving each target language — reuse a single lookup instead of
 * firing a new meta-query per call. Cache is invalidated on link/unlink, trash,
 * and post saves via fluentor_invalidate_translation_group_cache().
 *
 * @param int  $post_id          Post ID.
 * @param bool $include_non_live Include non-live statuses (future/pending/private)
 *                               in the result. The public frontend keeps them out
 *                               so scheduled translations never leak; the admin
 *                               passes true so linked posts still show up in the
 *                               status map / meta box even before they publish.
 * @return array
 */
function fluentor_get_post_translations($post_id, $include_non_live = false)
{
    global $fluentor_post_translations_request_cache;

    if (!is_array($fluentor_post_translations_request_cache)) {
        $fluentor_post_translations_request_cache = [];
    }

    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return [];
    }

    // Live-only and include-all lookups for the same post/group must not share
    // a cache entry — the public frontend and the admin can disagree.
    $view = $include_non_live ? 'all' : 'live';
    $request_key = $post_id . ':' . $view;
    if (array_key_exists($request_key, $fluentor_post_translations_request_cache)) {
        return $fluentor_post_translations_request_cache[$request_key];
    }

    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        $translations = function_exists('fluentor_get_polylang_post_translations') ? fluentor_get_polylang_post_translations($post_id) : [];
        if (empty($translations)) {
            $translations = [fluentor_get_post_language($post_id) => (int) $post_id];
        }

        $fluentor_post_translations_request_cache[$request_key] = $translations;
        return $translations;
    }

    $group = get_post_meta($post_id, FLUENTOR_POST_TRANSLATION_GROUP_META, true);
    if (!$group) {
        $translations = [fluentor_get_post_language($post_id) => (int) $post_id];
        $fluentor_post_translations_request_cache[$request_key] = $translations;
        return $translations;
    }

    $cache_key = 'fluentor_post_translations_' . md5((string) $group) . ':' . $view;
    $cached = wp_cache_get($cache_key, 'fluentor');
    if (is_array($cached)) {
        $fluentor_post_translations_request_cache[$request_key] = $cached;
        return $cached;
    }

    $post_type = get_post_type($post_id);
    // Attachments live in the 'inherit' status (never published as normal
    // posts). They must take part in the group lookup or translated media
    // siblings would never resolve — breaking the media Library chips, the
    // front-end media remap, and gallery remapping alike.
    $is_attachment = $post_type === 'attachment';
    $query_statuses = $is_attachment
        ? ['inherit', 'publish', 'draft', 'private', 'pending', 'future']
        : ['publish', 'draft', 'private', 'pending', 'future'];
    $query = new WP_Query([
        'post_type'        => is_string($post_type) && $post_type !== '' ? $post_type : 'any',
        'post_status'      => $query_statuses,
        'posts_per_page'   => -1,
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Looks up every post in a translation group via shared meta; requires a meta lookup.
        'meta_key'         => FLUENTOR_POST_TRANSLATION_GROUP_META,
        'meta_value'       => $group,
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        'fields'           => 'ids',
        'no_found_rows'    => true,
        'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Required to bypass language filters when fetching all posts in a translation group.
    ]);

    // Non-live statuses are only surfaced when the caller opts in (admin UI);
    // the public frontend stays restricted to publish/draft. Attachments are
    // always eligible in their 'inherit' status.
    if ($is_attachment) {
        $allowed_statuses = ['inherit', 'publish', 'draft', 'private', 'pending', 'future'];
    } else {
        $allowed_statuses = $include_non_live
            ? ['publish', 'draft', 'private', 'pending', 'future']
            : ['publish', 'draft'];
    }

    $translations = [];
    $excluded_posts = [];
    foreach ((array) $query->posts as $translation_post_id) {
        $post_status = get_post_status($translation_post_id);
        if (!in_array($post_status, $allowed_statuses, true)) {
            $excluded_posts[(int) $translation_post_id] = $post_status ? (string) $post_status : 'missing';
            continue;
        }

        $language = fluentor_get_post_language($translation_post_id);
        if (isset($translations[$language])) {
            $existing_status = get_post_status($translations[$language]);
            if ($existing_status === 'publish' || $post_status !== 'publish') {
                continue;
            }
        }

        $translations[$language] = (int) $translation_post_id;
    }

    if (!empty($excluded_posts) && function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Excluded non-live posts from translation group lookup.', 'DEBUG', [
            'post_id' => (int) $post_id,
            'translation_group' => (string) $group,
            'excluded_posts' => $excluded_posts,
            'final_translations' => $translations,
        ]);
    }

    wp_cache_set($cache_key, $translations, 'fluentor', HOUR_IN_SECONDS);
    $fluentor_post_translations_request_cache[$request_key] = $translations;

    return $translations;
}


/**
 * Invalidate cached translation-group lookups.
 *
 * Call whenever a translation group's membership, language, or status set
 * changes (link, unlink, trash, save) so stale object-cache entries are not
 * served to subsequent requests.
 *
 * @param string|int $group Translation group value, or a post ID to look up.
 * @return void
 */
function fluentor_invalidate_translation_group_cache($group)
{
    global $fluentor_post_translations_request_cache;

    // Drop the per-request memoised lookups so subsequent calls in the same
    // request (e.g. building an AJAX response right after linking/unlinking)
    // see fresh data instead of the pre-change state.
    $fluentor_post_translations_request_cache = [];

    if (is_numeric($group) && (int) $group > 0) {
        $group = get_post_meta((int) $group, FLUENTOR_POST_TRANSLATION_GROUP_META, true);
    }
    if (!is_string($group) || $group === '') {
        return;
    }

    $key = md5($group);
    wp_cache_delete('fluentor_post_translations_' . $key . ':live', 'fluentor');
    wp_cache_delete('fluentor_post_translations_' . $key . ':all', 'fluentor');
}


/**
 * Return the translated post sibling, if any.
 *
 * @param int    $post_id Post ID.
 * @param string $target_language Target language.
 * @return int
 */
function fluentor_get_translated_post_id($post_id, $target_language)
{
    $translations = fluentor_get_post_translations($post_id);
    return isset($translations[$target_language]) ? (int) $translations[$target_language] : 0;
}


/**
 * Resolve the translated permalink for a post.
 *
 * @param int    $post_id Post ID.
 * @param string $target_language Target language.
 * @return string
 */
function fluentor_get_translated_post_permalink($post_id, $target_language)
{
    $translated_post_id = fluentor_get_translated_post_id($post_id, $target_language);
    if (!$translated_post_id) {
        return '';
    }

    return fluentor_get_public_post_url($translated_post_id, $target_language);
}


/**
 * Swap the singular main query to the requested language sibling when shared slugs resolve the wrong post.
 *
 * @return void
 */
function fluentor_maybe_swap_singular_query_to_requested_translation()
{
    global $wp_query, $post;
    static $did_swap = false;

    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }

    if ($did_swap || is_admin() || wp_doing_ajax()) {
        return;
    }

    $runtime_context = fluentor_get_elementor_template_runtime_context();
    if (!empty($runtime_context['is_runtime'])) {
        fluentor_log_elementor_template_runtime_event('bypass_singular_query_translation_swap', $runtime_context);
        return;
    }

    if (!isset($wp_query) || !($wp_query instanceof WP_Query)) {
        return;
    }

    $preview_post_id = fluentor_get_preview_target_post_id();
    if (!is_singular() && !$preview_post_id) {
        return;
    }

    // A preview must render exactly the post being previewed. Its URL is
    // unlocalized on purpose (?p=NNN&preview=true), so without this guard the
    // requested language falls back to the site default, the previewed draft's
    // language differs from it, and the swap below replaces the draft with its
    // published source sibling: correct post ID in the URL, original content on
    // screen.
    if ($preview_post_id > 0) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Kept preview request on the previewed post (no translation swap).', 'DEBUG', [
                'preview_post_id' => (int) $preview_post_id,
                'preview_language' => function_exists('fluentor_get_preview_post_language') ? fluentor_get_preview_post_language() : '',
                'request_url' => fluentor_get_current_request_url(),
            ]);
        }

        return;
    }

    $requested_language = fluentor_get_current_language();
    if (!fluentor_language_exists($requested_language)) {
        return;
    }

    $queried_post_id = get_queried_object_id();
    if (!$queried_post_id && $preview_post_id) {
        $queried_post_id = $preview_post_id;
    }
    if (!$queried_post_id) {
        return;
    }

    $queried_post = get_post($queried_post_id);
    if (!$queried_post instanceof WP_Post) {
        return;
    }

    $queried_language = fluentor_get_post_language($queried_post_id);
    $translated_post_id = 0;
    if ($queried_language !== $requested_language) {
        $translated_post_id = fluentor_get_translated_post_id($queried_post_id, $requested_language);
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Evaluating singular query translation swap.', 'DEBUG', [
            'requested_language' => $requested_language,
            'queried_post_id' => (int) $queried_post_id,
            'preview_post_id' => (int) $preview_post_id,
            'queried_post_type' => $queried_post->post_type,
            'queried_post_language' => $queried_language,
            'translated_post_id' => (int) $translated_post_id,
            'request_url' => fluentor_get_current_request_url(),
        ]);
    }

    if (!$translated_post_id) {
        return;
    }

    $translated_post = get_post($translated_post_id);
    if (!$translated_post instanceof WP_Post) {
        return;
    }

    $wp_query->post = $translated_post;
    $wp_query->posts = [$translated_post];
    $wp_query->queried_object = $translated_post;
    $wp_query->queried_object_id = (int) $translated_post_id;
    $wp_query->found_posts = 1;
    $wp_query->post_count = 1;
    $wp_query->max_num_pages = 1;

    $post = $translated_post;
    setup_postdata($translated_post);
    $did_swap = true;

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Singular query swapped to requested translation.', 'INFO', [
            'requested_language' => $requested_language,
            'initial_post_id' => (int) $queried_post_id,
            'initial_post_language' => $queried_language,
            'final_post_id' => (int) $translated_post_id,
            'final_post_language' => fluentor_get_post_language($translated_post_id),
        ]);
    }
}
add_action('wp', 'fluentor_maybe_swap_singular_query_to_requested_translation', 1);

add_action('template_redirect', 'fluentor_maybe_swap_singular_query_to_requested_translation', 0);



/**
 * Warn when an Elementor template preview/editor request resolves a different queried post.
 *
 * @return void
 */
function fluentor_log_elementor_template_query_mismatch()
{
    if (is_admin() || wp_doing_ajax()) {
        return;
    }

    $runtime_context = fluentor_get_elementor_template_runtime_context();
    if (empty($runtime_context['is_runtime'])) {
        return;
    }

    $detected_post_id = !empty($runtime_context['detected_post_id']) ? (int) $runtime_context['detected_post_id'] : 0;
    $queried_post_id = get_queried_object_id();
    if ($detected_post_id <= 0 || $queried_post_id <= 0 || $detected_post_id === (int) $queried_post_id) {
        return;
    }

    if (!function_exists('fluentor_add_debug_log')) {
        return;
    }

    fluentor_add_debug_log('Elementor template preview query mismatch detected.', 'WARN', [
        'request_url' => fluentor_get_current_request_url(),
        'detected_post_id' => $detected_post_id,
        'detected_post_language' => fluentor_get_post_language($detected_post_id),
        'queried_post_id' => (int) $queried_post_id,
        'queried_post_language' => fluentor_get_post_language((int) $queried_post_id),
        'matched_by' => isset($runtime_context['matched_by']) ? (string) $runtime_context['matched_by'] : '',
    ]);
}
add_action('wp', 'fluentor_log_elementor_template_query_mismatch', 20);



/**
 * Resolve a public language-aware permalink for a post.
 *
 * @param int|WP_Post $post Post object or ID.
 * @param string      $language_code Optional explicit language.
 * @return string
 */
function fluentor_get_public_post_url($post, $language_code = '')
{
    $post = get_post($post);
    if (!$post instanceof WP_Post) {
        return '';
    }

    $language_code = $language_code !== '' ? sanitize_key((string) $language_code) : fluentor_get_post_language($post->ID);
    $permalink = get_permalink($post);
    if (!$permalink) {
        return '';
    }

    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        return $permalink;
    }

    $is_home = (int) get_option('page_on_front') === (int) $post->ID;
    return fluentor_localize_url($permalink, $language_code, $is_home);
}
