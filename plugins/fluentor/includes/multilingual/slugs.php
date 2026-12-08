<?php

/**
 * Multilingual — Slug sharing across languages and canonical redirects
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resolve persistent slug-sharing context for a translated post.
 *
 * @param int    $post_id Post ID.
 * @param string $post_type Post type being saved.
 * @return array
 */
function fluentor_get_persistent_slug_sharing_context($post_id, $post_type = '')
{
    $post_id = (int) $post_id;
    $post_type = sanitize_key((string) $post_type);
    if (!$post_id) {
        return [];
    }

    $post = get_post($post_id);
    if (!$post instanceof WP_Post) {
        return [];
    }

    if ($post_type !== '' && $post->post_type !== $post_type) {
        return [];
    }

    $target_language = get_post_meta($post_id, FLUENTOR_POST_LANGUAGE_META, true);
    $translation_group = get_post_meta($post_id, FLUENTOR_POST_TRANSLATION_GROUP_META, true);
    if (!fluentor_language_exists($target_language) || $translation_group === '') {
        return [];
    }

    $translations = fluentor_get_post_translations($post_id);
    if (count($translations) < 2) {
        return [];
    }

    return [
        'mode' => 'existing_post',
        'source_post_id' => $post_id,
        'target_post_id' => $post_id,
        'target_language' => $target_language,
        'translation_group' => $translation_group,
        'post_type' => $post->post_type,
    ];
}


/**
 * Resolve slug-sharing context from either the active insert transaction or a saved translated post.
 *
 * @param int    $post_id Post ID.
 * @param string $post_type Post type being saved.
 * @return array
 */
function fluentor_get_slug_sharing_runtime_context($post_id, $post_type = '')
{
    $post_id = (int) $post_id;
    $post_type = sanitize_key((string) $post_type);
    $context = function_exists('fluentor_get_translation_insert_context') ? fluentor_get_translation_insert_context() : [];

    if (!empty($context['target_language']) && !empty($context['source_post_id'])) {
        if ($post_type === '' || $post_type === get_post_type((int) $context['source_post_id'])) {
            $context['mode'] = 'insert_context';
            return $context;
        }
    }

    return fluentor_get_persistent_slug_sharing_context($post_id, $post_type);
}


/**
 * Re-append the current request's pagination to a canonical URL.
 *
 * The language-mode redirect rebuilds its target from get_permalink(),
 * get_term_link() or home_url(), none of which carry the page being viewed,
 * so /category/news/page/2/ was redirected to page 1. Adds the archive page
 * (/page/N/), a multi-page post's page (/N/) and the comment page
 * (/comment-page-N/) when the request has them and the URL does not already
 * end with them.
 *
 * @param string $url Canonical URL for the queried object.
 * @return string
 */
function fluentor_append_request_pagination($url)
{
    global $wp_rewrite;
    if ($url === '' || strpos($url, '?') !== false || !$wp_rewrite instanceof WP_Rewrite || !$wp_rewrite->using_permalinks()) {
        return $url;
    }

    $segments = [];
    if (is_singular()) {
        $page = (int) get_query_var('page');
        if ($page > 1) {
            $segments[] = ['path' => (string) $page, 'type' => 'single_paged'];
        }
        $comment_page = (int) get_query_var('cpage');
        if ($comment_page > 1) {
            $segments[] = ['path' => $wp_rewrite->comments_pagination_base . '-' . $comment_page, 'type' => 'commentpaged'];
        }
    }
    $paged = (int) get_query_var('paged');
    if ($paged > 1) {
        $segments[] = ['path' => $wp_rewrite->pagination_base . '/' . $paged, 'type' => 'paged'];
    }

    $type = '';
    foreach ($segments as $segment) {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        if (substr(untrailingslashit($path), -strlen('/' . $segment['path'])) === '/' . $segment['path']) {
            continue;
        }
        $url = trailingslashit($url) . $segment['path'];
        $type = $segment['type'];
    }

    return $type !== '' ? user_trailingslashit($url, $type) : $url;
}


/**
 * Redirect requests to the configured multilingual URL structure.
 *
 * @return void
 */
function fluentor_enforce_language_mode_request()
{
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }

    if (is_admin() || headers_sent() || wp_doing_ajax() || is_feed() || is_trackback() || is_preview()) {
        return;
    }

    // Never rewrite an endpoint or order/payment request. Rebuilding the target
    // from get_permalink() drops the endpoint path segment, which turns a
    // WooCommerce order-received request into a bare /checkout/ request and
    // sends the customer to an empty cart. See fluentor_get_endpoint_path_remainder().
    if (fluentor_request_has_order_or_payment_params() || fluentor_request_has_rewrite_endpoint()) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Bypassed language mode redirect for an endpoint or order request.', 'DEBUG', [
                'request_url' => fluentor_get_current_request_url(),
                'has_order_params' => fluentor_request_has_order_or_payment_params(),
                'has_rewrite_endpoint' => fluentor_request_has_rewrite_endpoint(),
            ]);
        }
        return;
    }

    /**
     * Filters whether to skip the language-mode redirect for the current request.
     *
     * Lets other plugins opt a request out of URL rewriting entirely.
     *
     * @param bool   $skip          Whether to skip the redirect. Default false.
     * @param string $request_url   Current request URL.
     * @param string $request_path  Current request path.
     */
    $fluentor_skip_redirect = apply_filters('fluentor_skip_language_redirect', false, fluentor_get_current_request_url(), fluentor_get_request_path());
    if ($fluentor_skip_redirect) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Language mode redirect skipped by the fluentor_skip_language_redirect filter.', 'DEBUG', [
                'request_url' => fluentor_get_current_request_url(),
            ]);
        }
        return;
    }

    $runtime_context = fluentor_get_elementor_template_runtime_context();
    if (!empty($runtime_context['is_runtime'])) {
        fluentor_log_elementor_template_runtime_event('bypass_language_mode_redirect', $runtime_context);
        return;
    }

    $target_url = '';

    if (is_singular()) {
        $post_id = get_queried_object_id();
        if ($post_id) {
            $target_url = get_permalink($post_id);
        }
    } elseif (is_category() || is_tag() || is_tax()) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            $target_url = get_term_link($term);
            if (is_wp_error($target_url)) {
                $target_url = '';
            }
        }
    } elseif (is_front_page()) {
        $target_url = fluentor_localize_url(home_url('/'), fluentor_get_current_language(), true);
    } elseif (is_search() || is_author() || is_date() || is_home() || is_post_type_archive()) {
        // Search, author/date archives, the blog index, and post-type archives
        // are routed through the shared URL localizer so they carry the current
        // language prefix (the localized rewrite rules already exist for them).
        $target_url = fluentor_localize_url(fluentor_get_current_request_url(), fluentor_get_current_language(), false);
    }

    if (!$target_url) {
        return;
    }

    // Stay on the page being viewed (/page/2/, /comment-page-2/, a post's /2/).
    $target_url = fluentor_append_request_pagination($target_url);

    // Preserve endpoint path segments for any plugin that appends them to a
    // singular request. Generic complement to the WooCommerce bypass above, so a
    // custom endpoint is never silently dropped either.
    $fluentor_endpoint_remainder = fluentor_get_endpoint_path_remainder((int) get_queried_object_id());
    if ($fluentor_endpoint_remainder !== '' && strpos($target_url, $fluentor_endpoint_remainder) === false) {
        $target_url = untrailingslashit($target_url) . $fluentor_endpoint_remainder;
    }

    $current_url = fluentor_get_current_request_url();
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by fluentor_sanitize_request_uri_component(), which preserves percent-encoding.
    $current_query = isset($_SERVER['QUERY_STRING']) ? fluentor_sanitize_request_uri_component(wp_unslash($_SERVER['QUERY_STRING'])) : '';
    if ($current_query !== '' && strpos($target_url, '?') === false) {
        $target_url .= '?' . $current_query;
    }

    // Compare percent-encoded octets case-insensitively: browsers send "%D0%B7"
    // while get_permalink() emits "%d0%b7" for the same non-Latin slug.
    $fluentor_lower_octets = function ($url) {
        return preg_replace_callback('/%[0-9A-Fa-f]{2}/', function ($m) {
            return strtolower($m[0]);
        }, untrailingslashit($url));
    };
    $normalized_current = $fluentor_lower_octets($current_url);
    $normalized_target = $fluentor_lower_octets($target_url);
    if ($normalized_current === $normalized_target) {
        return;
    }

    wp_safe_redirect($target_url, 301, 'Fluentor Language Mode');
    exit;
}
add_action('template_redirect', 'fluentor_enforce_language_mode_request', 9);



/**
 * Prevent canonical redirects from stripping the requested language directory on singular pages.
 *
 * @param string|false $redirect_url Canonical redirect target.
 * @param string       $requested_url Requested URL.
 * @return string|false
 */
function fluentor_filter_redirect_canonical($redirect_url, $requested_url)
{
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $redirect_url;
    }

    if (is_admin() || wp_doing_ajax() || !$redirect_url || !fluentor_is_localized_directory_request($requested_url)) {
        return $redirect_url;
    }

    // Same endpoint protection as the language-mode redirect: never touch a
    // request that resolves through an endpoint path or an order/payment param.
    if (fluentor_request_has_order_or_payment_params() || fluentor_request_has_rewrite_endpoint()) {
        return $redirect_url;
    }

    $runtime_context = fluentor_get_elementor_template_runtime_context();
    if (!empty($runtime_context['is_runtime'])) {
        fluentor_log_elementor_template_runtime_event('bypass_redirect_canonical_filter', $runtime_context, [
            'redirect_url' => (string) $redirect_url,
            'requested_url' => (string) $requested_url,
        ]);
        return $redirect_url;
    }

    $requested_language = fluentor_get_language_from_url($requested_url);
    if ($requested_language === '') {
        return $redirect_url;
    }

    $reference_post_id = fluentor_get_preview_target_post_id();
    if (!$reference_post_id && is_singular()) {
        $reference_post_id = get_queried_object_id();
    }

    if (!$reference_post_id) {
        return $redirect_url;
    }

    $expected_post_id = $reference_post_id;
    if (fluentor_get_post_language($reference_post_id) !== $requested_language) {
        $translated_post_id = fluentor_get_translated_post_id($reference_post_id, $requested_language);
        if ($translated_post_id) {
            $expected_post_id = $translated_post_id;
        }
    }

    $expected_url = fluentor_get_public_post_url($expected_post_id, $requested_language);
    if ($expected_url === '') {
        return $redirect_url;
    }

    $expected_with_query = fluentor_replace_url_base_preserving_query($expected_url, $requested_url);
    $normalized_requested = untrailingslashit((string) $requested_url);
    $normalized_expected = untrailingslashit((string) $expected_with_query);
    $normalized_redirect = untrailingslashit((string) $redirect_url);

    if ($normalized_requested === $normalized_expected && $normalized_redirect !== $normalized_expected) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Suppressed canonical redirect for localized singular request.', 'INFO', [
                'requested_url' => (string) $requested_url,
                'requested_language' => $requested_language,
                'reference_post_id' => (int) $reference_post_id,
                'expected_post_id' => (int) $expected_post_id,
                'expected_url' => (string) $expected_with_query,
                'redirect_target' => (string) $redirect_url,
            ]);
        }

        return false;
    }

    return $redirect_url;
}
add_filter('redirect_canonical', 'fluentor_filter_redirect_canonical', 10, 2);



/**
 * Allow translated siblings to share the same slug when URL structure keeps languages distinct.
 *
 * @param string $slug Unique slug candidate.
 * @param int    $post_id Post ID.
 * @param string $post_status Post status.
 * @param string $post_type Post type.
 * @param int    $post_parent Post parent.
 * @param string $original_slug Requested slug.
 * @return string
 */
function fluentor_filter_unique_post_slug($slug, $post_id, $post_status, $post_type, $post_parent, $original_slug)
{
    if (!fluentor_can_share_slugs_across_languages()) {
        return $slug;
    }

    $settings = fluentor_get_multilingual_settings();
    if (empty($settings['share_slugs'])) {
        return $slug;
    }

    $context = fluentor_get_slug_sharing_runtime_context($post_id, $post_type);
    if (empty($context) || empty($context['target_language']) || empty($context['source_post_id'])) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('wp_unique_post_slug fell back to default behavior.', 'DEBUG', [
                'mode' => 'default',
                'target_post_id' => (int) $post_id,
                'post_type' => (string) $post_type,
                'post_parent' => (int) $post_parent,
                'original_slug' => (string) $original_slug,
                'incoming_slug' => (string) $slug,
            ]);
        }
        return $slug;
    }

    $original_slug = (string) $original_slug;
    if ($original_slug === '' || $slug === $original_slug) {
        return $slug;
    }

    if ($post_type !== get_post_type((int) $context['source_post_id'])) {
        return $slug;
    }

    $share_slug_allowed = fluentor_can_use_shared_post_slug($original_slug, $post_id, $post_type, $post_parent, $context['target_language']);
    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('wp_unique_post_slug evaluated for translated sibling.', 'DEBUG', [
            'mode' => isset($context['mode']) ? (string) $context['mode'] : 'unknown',
            'source_post_id' => (int) $context['source_post_id'],
            'target_post_id' => (int) $post_id,
            'target_language' => (string) $context['target_language'],
            'post_type' => (string) $post_type,
            'post_parent' => (int) $post_parent,
            'original_slug' => (string) $original_slug,
            'incoming_slug' => (string) $slug,
            'share_slug_allowed' => $share_slug_allowed,
            'returned_slug' => $share_slug_allowed ? (string) $original_slug : (string) $slug,
        ]);
    }

    return $share_slug_allowed ? $original_slug : $slug;
}
add_filter('wp_unique_post_slug', 'fluentor_filter_unique_post_slug', 20, 6);



/**
 * Override WordPress slug uniquing for translated siblings before core appends suffixes.
 *
 * @param string|null $override Short-circuit value.
 * @param string      $slug Requested slug.
 * @param int         $post_id Post ID.
 * @param string      $post_status Post status.
 * @param string      $post_type Post type.
 * @param int         $post_parent Post parent.
 * @return string|null
 */
function fluentor_prevent_unique_slug_suffix_for_translations($override, $slug, $post_id, $post_status, $post_type, $post_parent)
{
    if ($override !== null || !fluentor_can_share_slugs_across_languages()) {
        return $override;
    }

    $settings = fluentor_get_multilingual_settings();
    if (empty($settings['share_slugs'])) {
        return $override;
    }

    $context = fluentor_get_slug_sharing_runtime_context($post_id, $post_type);
    $intended_slug = !empty($context['intended_slug']) ? sanitize_title((string) $context['intended_slug']) : sanitize_title((string) $slug);
    if (
        empty($context['target_language'])
        || empty($context['source_post_id'])
        || $intended_slug === ''
        || $post_type !== get_post_type((int) $context['source_post_id'])
    ) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('pre_wp_unique_post_slug fell back to default behavior.', 'DEBUG', [
                'mode' => 'default',
                'target_post_id' => (int) $post_id,
                'post_type' => (string) $post_type,
                'post_parent' => (int) $post_parent,
                'requested_slug' => (string) $slug,
            ]);
        }
        return $override;
    }

    $share_slug_allowed = fluentor_can_use_shared_post_slug($intended_slug, $post_id, $post_type, $post_parent, $context['target_language']);
    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('pre_wp_unique_post_slug evaluated for translated sibling.', 'DEBUG', [
            'mode' => isset($context['mode']) ? (string) $context['mode'] : 'unknown',
            'source_post_id' => (int) $context['source_post_id'],
            'target_post_id' => (int) $post_id,
            'target_language' => (string) $context['target_language'],
            'post_type' => (string) $post_type,
            'post_parent' => (int) $post_parent,
            'requested_slug' => (string) $slug,
            'intended_slug' => (string) $intended_slug,
            'share_slug_allowed' => $share_slug_allowed,
            'returned_slug' => $share_slug_allowed ? (string) $intended_slug : null,
        ]);
    }

    return $share_slug_allowed ? $intended_slug : $override;
}
add_filter('pre_wp_unique_post_slug', 'fluentor_prevent_unique_slug_suffix_for_translations', 20, 6);



/**
 * Localize term links.
 *
 * @param string $termlink Term URL.
 * @param WP_Term $term Term object.
 * @return string
 */
function fluentor_filter_term_permalink($termlink, $term)
{
    if (!$term instanceof WP_Term) {
        return $termlink;
    }

    return fluentor_localize_url($termlink, fluentor_get_term_language($term->term_id), false);
}
add_filter('term_link', 'fluentor_filter_term_permalink', 10, 2);



/**
 * Redirect the front page to the browser language when enabled.
 *
 * @return void
 */
function fluentor_maybe_redirect_browser_language()
{
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }

    if (is_admin() || !is_front_page() || headers_sent()) {
        return;
    }

    $settings = fluentor_get_multilingual_settings();
    if (empty($settings['detect_browser_language'])) {
        return;
    }

    $explicit_language = fluentor_get_safe_query_var('fluentor_lang');
    if ($explicit_language) {
        return;
    }

    if ($settings['url_mode'] === 'subdomain' || $settings['url_mode'] === 'different_domain') {
        $current = fluentor_get_current_language();
        if ($current !== $settings['default_language']) {
            return;
        }
    }

    $header = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? strtolower(sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT_LANGUAGE']))) : '';
    if ($header === '') {
        return;
    }

    foreach (explode(',', $header) as $entry) {
        $candidate = strtolower(trim(explode(';', $entry)[0]));
        $candidate = strtok($candidate, '-_');
        if ($candidate && fluentor_language_exists($candidate) && $candidate !== fluentor_get_current_language()) {
            wp_safe_redirect(fluentor_localize_url(home_url('/'), $candidate, true), 302, 'Fluentor Browser Language');
            exit;
        }
    }
}
add_action('template_redirect', 'fluentor_maybe_redirect_browser_language', 1);
