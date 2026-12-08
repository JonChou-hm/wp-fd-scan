<?php

/**
 * Multilingual — URL localization and permalink filters
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Prefix a path with the selected language when needed.
 *
 * @param string $path Relative path.
 * @param string $language_code Language code.
 * @param bool   $is_home Whether this is a home/front-page URL.
 * @return string
 */
function fluentor_get_language_prefixed_path($path, $language_code, $is_home = false)
{
    $settings = fluentor_get_multilingual_settings();
    $path = '/' . ltrim((string) $path, '/');
    $path = preg_replace('#/+#', '/', $path);
    $language_regex = fluentor_get_language_regex();

    if ($settings['url_mode'] !== 'directory') {
        return $path;
    }

    if (preg_match('#^/(language/)?(' . $language_regex . ')(/|$)#', $path)) {
        return $path;
    }

    $is_default = $language_code === $settings['default_language'];
    if ($is_default && !empty($settings['hide_default_language'])) {
        return $is_home ? '/' : $path;
    }

    $prefix = !empty($settings['remove_language_base']) ? '/' . strtolower((string) $language_code) : '/language/' . strtolower((string) $language_code);
    if ($is_home && !empty($settings['front_page_uses_language_code'])) {
        return trailingslashit($prefix);
    }

    return trailingslashit($prefix) . ltrim($path, '/');
}


/**
 * Return whether a URL points to an internal non-public WordPress endpoint.
 *
 * @param string $url URL.
 * @return bool
 */
function fluentor_should_bypass_internal_url_localization($url)
{
    $parsed = wp_parse_url((string) $url);
    if (!$parsed) {
        return false;
    }

    $path = isset($parsed['path']) ? '/' . ltrim((string) $parsed['path'], '/') : '/';
    $path = preg_replace('#/+#', '/', $path);
    $language_regex = fluentor_get_language_regex();
    if ($language_regex !== '') {
        $path = preg_replace('#^/(language/)?(' . $language_regex . ')(?=/|$)#', '', $path, 1);
        $path = $path === '' ? '/' : $path;
    }

    foreach (
        [
            '/wp-admin/',
            '/wp-login.php',
            '/wp-json/',
            '/xmlrpc.php',
        ] as $prefix
    ) {
        if (strpos($path, $prefix) === 0) {
            return true;
        }
    }

    return $path === '/wp-admin/admin-ajax.php';
}


/**
 * Return whether a URL is a plain query-string permalink (e.g. ?p=NNN).
 *
 * WordPress core returns these ID-based URLs for non-published posts
 * (draft/pending/future) that have no pretty permalink yet. Prefixing one
 * with a language directory produces /en/?p=NNN, which cannot be routed:
 * the language-prefixed rewrite rules only match pretty permalinks, and the
 * localized front-page rule swallows the post ID. Such URLs must stay
 * unlocalized in directory mode.
 *
 * @param string $url URL.
 * @return bool
 */
function fluentor_is_plain_query_permalink($url)
{
    $parsed = wp_parse_url((string) $url);
    if (!$parsed) {
        return false;
    }

    $path = isset($parsed['path']) ? '/' . ltrim((string) $parsed['path'], '/') : '/';
    if ($path !== '/') {
        return false;
    }

    $query = isset($parsed['query']) ? (string) $parsed['query'] : '';
    if ($query === '') {
        return false;
    }

    $params = [];
    parse_str($query, $params);
    foreach (['p', 'page_id', 'attachment_id'] as $key) {
        if (!empty($params[$key])) {
            return true;
        }
    }

    return false;
}


/**
 * Localize a full URL for a given language.
 *
 * @param string $url URL.
 * @param string $language_code Language code.
 * @param bool   $is_home Whether the URL targets the front page.
 * @return string
 */
function fluentor_localize_url($url, $language_code, $is_home = false)
{
    if (!$url || !fluentor_language_exists($language_code)) {
        return $url;
    }

    // Language routing disabled (translation-tools-only mode, or 'auto' with a
    // single language): never rewrite a site URL. Checked separately from the
    // bridge branch below because Polylang owns URLs in bridge mode and still
    // needs the pll_home_url() mapping.
    if (
        function_exists('fluentor_is_native_multilingual_runtime_enabled')
        && !fluentor_is_native_multilingual_runtime_enabled()
        && !fluentor_is_polylang_bridge_mode()
    ) {
        return $url;
    }

    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        if ($is_home && function_exists('pll_home_url')) {
            $home_url = pll_home_url($language_code);
            if (is_string($home_url) && $home_url !== '') {
                return $home_url;
            }
        }

        return $url;
    }

    if (fluentor_should_bypass_internal_url_localization($url)) {
        return $url;
    }

    if (fluentor_should_bypass_elementor_template_url_decoration()) {
        return $url;
    }

    $settings = fluentor_get_multilingual_settings();

    // Non-published posts preview/view through a plain ?p=NNN URL. Prefixing it
    // with a language directory (/en/?p=NNN) breaks it — the localized route
    // only matches pretty permalinks, so the post is never resolved. Keep the
    // raw ID URL (the post's stored language still drives rendering).
    if ($settings['url_mode'] === 'directory' && fluentor_is_plain_query_permalink($url)) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Kept plain query permalink unlocalized.', 'DEBUG', [
                'url' => (string) $url,
                'language_code' => $language_code,
            ]);
        }

        return $url;
    }

    $parsed = wp_parse_url($url);
    if (!$parsed || empty($parsed['host'])) {
        return $url;
    }

    $scheme = isset($parsed['scheme']) ? $parsed['scheme'] : 'https';
    $host = fluentor_normalize_host($parsed['host']);
    $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
    $path = isset($parsed['path']) ? $parsed['path'] : '/';
    $query = isset($parsed['query']) ? '?' . $parsed['query'] : '';
    $fragment = isset($parsed['fragment']) ? '#' . $parsed['fragment'] : '';

    $default_hidden = $language_code === $settings['default_language'] && !empty($settings['hide_default_language']);

    if ($settings['url_mode'] === 'subdomain') {
        $base_host = fluentor_get_subdomain_base_host($host);
        $host = $default_hidden ? $base_host : strtolower((string) $language_code) . '.' . $base_host;
    } elseif ($settings['url_mode'] === 'different_domain') {
        $language = fluentor_get_language($language_code);
        if (!empty($language['domain'])) {
            $host = fluentor_normalize_host($language['domain']);
        }
    } else {
        $path = fluentor_get_language_prefixed_path($path, $language_code, $is_home);
    }

    $localized_url = $scheme . '://' . $host . $port . $path . $query . $fragment;
    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Localized URL generated.', 'DEBUG', [
            'language_code' => $language_code,
            'default_language' => $settings['default_language'],
            'url_mode' => $settings['url_mode'],
            'hide_default_language' => !empty($settings['hide_default_language']),
            'default_language_hidden' => $default_hidden,
            'is_home' => (bool) $is_home,
            'source_url' => (string) $url,
            'localized_url' => $localized_url,
        ]);
    }

    return $localized_url;
}


/**
 * Localize post permalinks.
 *
 * @param string       $permalink Permalink.
 * @param int|WP_Post  $post_or_post_id Post object or page ID depending on the filter.
 * @return string
 */
function fluentor_filter_post_permalink($permalink, $post_or_post_id)
{
    $received_type = $post_or_post_id instanceof WP_Post ? 'post_object' : gettype($post_or_post_id);
    $post = $post_or_post_id instanceof WP_Post ? $post_or_post_id : get_post((int) $post_or_post_id);
    if (!$post instanceof WP_Post) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Permalink localization skipped because the target post could not be resolved.', 'DEBUG', [
                'received_type' => $received_type,
                'raw_target' => is_scalar($post_or_post_id) ? (string) $post_or_post_id : $received_type,
                'permalink' => (string) $permalink,
            ]);
        }
        return $permalink;
    }

    $language = fluentor_get_post_language($post->ID);
    $is_home = (int) get_option('page_on_front') === (int) $post->ID;
    $localized_permalink = fluentor_localize_url($permalink, $language, $is_home);

    if (function_exists('fluentor_add_debug_log') && $post->post_type === 'page') {
        fluentor_add_debug_log('Localized published page permalink.', 'DEBUG', [
            'post_id' => (int) $post->ID,
            'received_type' => $received_type,
            'language' => $language,
            'source_permalink' => (string) $permalink,
            'localized_permalink' => (string) $localized_permalink,
        ]);
    }

    return $localized_permalink;
}
add_filter('post_link', 'fluentor_filter_post_permalink', 10, 2);

add_filter('post_type_link', 'fluentor_filter_post_permalink', 10, 2);

add_filter('page_link', 'fluentor_filter_post_permalink', 10, 2);

add_filter('attachment_link', 'fluentor_filter_post_permalink', 10, 2);



/**
 * Localize the sample permalink used on post edit screens.
 *
 * @param array|string $permalink Sample permalink payload.
 * @param int          $post_id Post ID.
 * @param string       $title Title.
 * @param string       $name Slug.
 * @param WP_Post      $post Post object.
 * @return array|string
 */
function fluentor_filter_sample_permalink($permalink, $post_id, $title = '', $name = '', $post = null)
{
    $post = $post instanceof WP_Post ? $post : get_post($post_id);
    if (!$post instanceof WP_Post) {
        return $permalink;
    }

    $language = fluentor_get_post_language($post->ID);
    $is_home = (int) get_option('page_on_front') === (int) $post->ID;

    if (is_array($permalink) && !empty($permalink[0])) {
        $permalink[0] = fluentor_localize_url((string) $permalink[0], $language, $is_home);
        return $permalink;
    }

    if (is_string($permalink) && $permalink !== '') {
        return fluentor_localize_url($permalink, $language, $is_home);
    }

    return $permalink;
}
add_filter('get_sample_permalink', 'fluentor_filter_sample_permalink', 10, 5);


/**
 * Localize a URL for the current request language.
 *
 * Shared by the search/archive link filters below.
 *
 * @param string $url URL.
 * @return string
 */
function fluentor_localize_url_for_current_language($url)
{
    if ($url === '' || is_admin()) {
        return $url;
    }
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $url;
    }

    $language = function_exists('fluentor_get_current_language') ? fluentor_get_current_language() : '';
    if ($language === '') {
        return $url;
    }

    return fluentor_localize_url($url, $language, false);
}


/**
 * Localize the search results URL for the current language.
 *
 * @param string $link Search URL.
 * @return string
 */
function fluentor_filter_search_link($link)
{
    return fluentor_localize_url_for_current_language($link);
}
add_filter('get_search_link', 'fluentor_filter_search_link', 10, 1);


/**
 * Localize post-type archive links (e.g. the WooCommerce shop) for the current language.
 *
 * @param string $link Archive URL.
 * @return string
 */
function fluentor_filter_post_type_archive_link($link)
{
    return fluentor_localize_url_for_current_language($link);
}
add_filter('post_type_archive_link', 'fluentor_filter_post_type_archive_link', 10, 1);


/**
 * Localize author archive links for the current language.
 *
 * @param string $link Author archive URL.
 * @return string
 */
function fluentor_filter_author_archive_link($link)
{
    return fluentor_localize_url_for_current_language($link);
}
add_filter('author_link', 'fluentor_filter_author_archive_link', 10, 1);


/**
 * Localize date archive links for the current language.
 *
 * @param string $link Date archive URL.
 * @return string
 */
function fluentor_filter_date_archive_link($link)
{
    return fluentor_localize_url_for_current_language($link);
}
add_filter('day_link', 'fluentor_filter_date_archive_link', 10, 1);
add_filter('month_link', 'fluentor_filter_date_archive_link', 10, 1);
add_filter('year_link', 'fluentor_filter_date_archive_link', 10, 1);



/**
 * Return whether a translated post can safely reuse a slug.
 *
 * @param string $desired_slug Desired slug.
 * @param int    $post_id Current post ID.
 * @param string $post_type Post type.
 * @param int    $post_parent Post parent.
 * @param string $target_language Target language.
 * @return bool
 */
function fluentor_can_use_shared_post_slug($desired_slug, $post_id, $post_type, $post_parent, $target_language)
{
    global $wpdb;

    $desired_slug = sanitize_title((string) $desired_slug);
    $target_language = sanitize_key((string) $target_language);
    $post_id = (int) $post_id;
    $post_parent = (int) $post_parent;

    if ($desired_slug === '' || $target_language === '' || !fluentor_language_exists($target_language)) {
        return false;
    }

    if (!fluentor_can_share_slugs_across_languages()) {
        return false;
    }

    $settings = fluentor_get_multilingual_settings();
    if (empty($settings['share_slugs'])) {
        return false;
    }

    // Prepared slug-conflict lookup. WP_Query cannot express post_name + post_parent +
    // an explicit status set in a single indexed query, and the result changes on every
    // post write (uncacheable safely), so a direct prepared query is intentional.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
            WHERE post_name = %s
              AND post_type = %s
              AND post_parent = %d
              AND post_status IN ('publish','draft','private','pending','future')
              AND ID != %d",
            $desired_slug,
            $post_type,
            $post_parent,
            $post_id
        )
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

    if (empty($rows)) {
        return true;
    }

    foreach ($rows as $row) {
        $conflict_post_id = isset($row->ID) ? (int) $row->ID : 0;
        if (!$conflict_post_id) {
            continue;
        }

        if (fluentor_get_post_language($conflict_post_id) === $target_language) {
            return false;
        }
    }

    return true;
}
