<?php

/**
 * Multilingual — Request query-var filtering and current-language resolution
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resolve localized directory requests even when WordPress rewrite parsing misses the language prefix.
 *
 * @param array $query_vars Parsed request vars.
 * @return array
 */
function fluentor_filter_request_query_vars($query_vars)
{
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $query_vars;
    }

    if (is_admin() || wp_doing_ajax()) {
        return $query_vars;
    }

    if (!is_array($query_vars)) {
        $query_vars = [];
    }

    $settings = fluentor_get_multilingual_settings();
    if ($settings['url_mode'] !== 'directory') {
        return $query_vars;
    }

    $request_path = fluentor_get_request_path();
    $request_language = fluentor_get_language_from_path($request_path);

    $explicit_elementor_template_request = fluentor_resolve_explicit_elementor_template_request($query_vars, $request_path);
    if ($explicit_elementor_template_request !== $query_vars) {
        return $explicit_elementor_template_request;
    }

    if ($request_language === '') {
        return $query_vars;
    }

    if (!fluentor_should_resolve_localized_request_query($query_vars)) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Skipped localized request rewrite for non-route query.', 'DEBUG', [
                'request_path' => (string) $request_path,
                'language' => $request_language,
                'query_vars' => $query_vars,
            ]);
        }

        return $query_vars;
    }

    $query_vars['fluentor_lang'] = $request_language;

    $resolved_elementor_template_request = fluentor_resolve_localized_elementor_template_request($query_vars, $request_language, $request_path);
    if ($resolved_elementor_template_request !== $query_vars) {
        return $resolved_elementor_template_request;
    }

    // Post-ID requests (?p=NNN / ?preview_id=NNN) must be resolved BEFORE the
    // localized front-page rule. A bare /en/ (or /en/?p=NNN) matches the
    // front-page rewrite which sets page_id, and page_id otherwise wins over
    // the post ID — bouncing the request to the language home page instead of
    // the post. Route the post directly.
    $explicit_post_id = 0;
    if (!empty($query_vars['p'])) {
        $explicit_post_id = (int) $query_vars['p'];
    } elseif (!empty($query_vars['preview_id'])) {
        $explicit_post_id = (int) $query_vars['preview_id'];
    }

    if ($explicit_post_id > 0) {
        $requested_post_id = $explicit_post_id;
        $resolved_post_id = $requested_post_id;

        $requested_post = get_post($requested_post_id);
        if (
            $requested_post instanceof WP_Post
            && fluentor_get_post_language($requested_post->ID) !== $request_language
        ) {
            $translated_post_id = fluentor_get_translated_post_id($requested_post->ID, $request_language);
            if ($translated_post_id) {
                $resolved_post_id = (int) $translated_post_id;
            }
        }

        if (!empty($query_vars['p'])) {
            $query_vars['p'] = $resolved_post_id;
        }
        if (!empty($query_vars['preview_id'])) {
            $query_vars['preview_id'] = $resolved_post_id;
        }
        unset($query_vars['page_id'], $query_vars['name'], $query_vars['pagename']);

        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Resolved localized request post ID.', 'DEBUG', [
                'request_path' => (string) $request_path,
                'language' => $request_language,
                'requested_post_id' => $requested_post_id,
                'resolved_post_id' => $resolved_post_id,
            ]);
        }

        return $query_vars;
    }

    if (!empty($query_vars['page_id'])) {
        $page = get_post((int) $query_vars['page_id']);
        if ($page instanceof WP_Post && $page->post_type === 'page') {
            $resolved_page_id = (int) $page->ID;
            if (fluentor_get_post_language($page->ID) !== $request_language) {
                $translated_page_id = fluentor_get_translated_post_id($page->ID, $request_language);
                if ($translated_page_id) {
                    $resolved_page_id = (int) $translated_page_id;
                }
            }

            $query_vars['page_id'] = $resolved_page_id;
            unset($query_vars['name'], $query_vars['pagename']);

            if (function_exists('fluentor_add_debug_log')) {
                fluentor_add_debug_log('Adjusted localized request page_id to requested language page.', 'DEBUG', [
                    'request_path' => (string) $request_path,
                    'language' => $request_language,
                    'original_page_id' => (int) $page->ID,
                    'resolved_page_id' => $resolved_page_id,
                ]);
            }
        }

        return $query_vars;
    }

    $resolved_query_var_post_request = fluentor_resolve_localized_query_var_post_request($query_vars, $request_language, $request_path);
    if ($resolved_query_var_post_request !== $query_vars) {
        return $resolved_query_var_post_request;
    }

    if (!empty($query_vars['p']) || !empty($query_vars['attachment_id'])) {
        return $query_vars;
    }

    // A post type archive the rewrite rules already matched (for example the
    // WooCommerce shop at /bg/shop/, whose translated page shares the "shop"
    // slug) must stay an archive. Resolving the path to a page here would add
    // page_id on top of post_type and match nothing (404).
    if (!empty($query_vars['post_type']) && empty($query_vars['name']) && empty($query_vars['pagename'])) {
        return $query_vars;
    }

    $stripped_path = fluentor_strip_language_prefix_from_path($request_path);
    if ($stripped_path === '') {
        return $query_vars;
    }

    $page = get_page_by_path($stripped_path, OBJECT, 'page');
    if ($page instanceof WP_Post) {
        $resolved_page_id = (int) $page->ID;
        if (fluentor_get_post_language($page->ID) !== $request_language) {
            $translated_page_id = fluentor_get_translated_post_id($page->ID, $request_language);
            if ($translated_page_id) {
                $resolved_page_id = (int) $translated_page_id;
            }
        }

        $query_vars['page_id'] = $resolved_page_id;
        unset($query_vars['name'], $query_vars['pagename']);

        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Resolved localized directory request to page query vars.', 'DEBUG', [
                'request_path' => (string) $request_path,
                'stripped_path' => (string) $stripped_path,
                'language' => $request_language,
                'matched_page_id' => (int) $page->ID,
                'resolved_page_id' => $resolved_page_id,
            ]);
        }
        return $query_vars;
    }

    $query_vars['pagename'] = $stripped_path;
    $leaf = basename($stripped_path);
    if ($leaf !== '' && $leaf !== '.') {
        $query_vars['name'] = $leaf;
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Resolved localized directory request to stripped query vars.', 'DEBUG', [
            'request_path' => (string) $request_path,
            'stripped_path' => (string) $stripped_path,
            'language' => $request_language,
            'query_vars' => $query_vars,
        ]);
    }

    return $query_vars;
}
add_filter('request', 'fluentor_filter_request_query_vars', 1);



/**
 * Allow Elementor admin conditions/global-widget queries to see templates across languages.
 *
 * @param WP_Query $query Query instance being parsed.
 * @return void
 */
function fluentor_allow_elementor_admin_queries_across_languages($query)
{
    if (!$query instanceof WP_Query || !is_admin()) {
        return;
    }

    $post_type = $query->get('post_type');
    $post_types = is_array($post_type) ? array_map('strval', $post_type) : [(string) $post_type];
    $meta_key = $query->get('meta_key');
    $meta_query = $query->get('meta_query');
    $global_widget_meta_query = [
        'key' => '_elementor_template_type',
        'value' => 'widget',
    ];

    $is_elementor_conditions_query = $meta_key === '_elementor_conditions';
    $is_global_widget_query = in_array('elementor_library', $post_types, true)
        && is_array($meta_query)
        && in_array($global_widget_meta_query, $meta_query, true);

    if (!$is_elementor_conditions_query && !$is_global_widget_query) {
        return;
    }

    $before_etp_lang = $query->get('fluentor_lang');
    $before_lang = $query->get('lang');
    $query->set('fluentor_lang', '');
    if ($before_lang !== null) {
        $query->set('lang', '');
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Bypassed Fluentor language scoping for Elementor admin conditions/global-widget query.', 'DEBUG', [
            'post_type' => $post_type,
            // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Debug-log context fields only; these keys are not query arguments.
            'meta_key' => is_scalar($meta_key) ? (string) $meta_key : '',
            'meta_query' => is_array($meta_query) ? $meta_query : [],
            // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'is_elementor_conditions_query' => $is_elementor_conditions_query,
            'is_global_widget_query' => $is_global_widget_query,
            'request_url' => function_exists('fluentor_get_current_request_url') ? fluentor_get_current_request_url() : '',
            'is_admin' => is_admin(),
            'fluentor_lang_before' => is_scalar($before_etp_lang) ? (string) $before_etp_lang : '',
            'fluentor_lang_after' => (string) $query->get('fluentor_lang'),
            'lang_before' => is_scalar($before_lang) ? (string) $before_lang : '',
            'lang_after' => is_scalar($query->get('lang')) ? (string) $query->get('lang') : '',
        ]);
    }
}
if (is_admin()) {
    add_action('parse_query', 'fluentor_allow_elementor_admin_queries_across_languages', 1);
}



/**
 * Safely read a query var only after WordPress query globals exist.
 *
 * @param string $key Query var key.
 * @return string
 */
function fluentor_get_safe_query_var($key)
{
    global $wp_query;

    if (!isset($wp_query) || !($wp_query instanceof WP_Query)) {
        return '';
    }

    $value = $wp_query->get($key);
    return is_scalar($value) ? (string) $value : '';
}


/**
 * Resolve the current language from request state.
 *
 * @return string
 */
function fluentor_get_current_language()
{
    static $current_language = null;

    if ($current_language !== null) {
        return $current_language;
    }

    // A preview renders in the language of the post being previewed, even though
    // its unlocalized URL carries no language prefix. Resolved before the URL
    // branches below so the swap guard in translate.php, the language switcher,
    // generated URLs and canonical output all agree on one language.
    if (function_exists('fluentor_get_preview_post_language')) {
        $preview_language = fluentor_get_preview_post_language();
        if ($preview_language !== '' && fluentor_language_exists($preview_language)) {
            $current_language = $preview_language;

            return $current_language;
        }
    }

    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        $current_language = sanitize_key((string) pll_current_language('slug'));
        if ($current_language === '' || !fluentor_language_exists($current_language)) {
            $current_language = fluentor_get_default_language();
        }

        return $current_language;
    }

    $settings = fluentor_get_multilingual_settings();
    $default = $settings['default_language'];

    $query_language = fluentor_get_safe_query_var('fluentor_lang');
    if ($query_language && fluentor_language_exists($query_language)) {
        $resolved = fluentor_get_language($query_language);
        return $resolved ? $resolved['code'] : (string) $query_language;
    }

    $url_language = fluentor_get_language_from_request_url_state();
    if ($url_language !== '') {
        return $url_language;
    }

    // REST and wc-ajax calls carry the language of the page that made them.
    if (function_exists('fluentor_get_background_request_language')) {
        $background_language = fluentor_get_background_request_language();
        if ($background_language !== '') {
            return $background_language;
        }
    }

    $current_language = $default;
    return $current_language;
}


/**
 * Resolve the request language from the URL alone (host and path).
 *
 * Unlike fluentor_get_current_language() this never touches the query, the
 * previewed post or a static cache, so it is safe to call before the request
 * is parsed (for example from the determine_locale filter, which fires on the
 * first translated string). Returns '' when the URL carries no language, which
 * callers treat as the default language.
 *
 * @return string
 */
function fluentor_get_language_from_request_url_state()
{
    $settings = fluentor_get_multilingual_settings();
    $language_codes = fluentor_get_language_codes();

    $host = fluentor_get_request_host();
    $request_path = trim(fluentor_get_request_path(), '/');
    $lower_codes = array_map('strtolower', $language_codes);

    if ($settings['url_mode'] === 'subdomain' && $host !== '') {
        $parts = explode('.', $host);
        $subdomain = count($parts) > 2 ? strtolower($parts[0]) : '';
        if ($subdomain && in_array($subdomain, $lower_codes, true)) {
            $resolved = fluentor_get_language($subdomain);
            return $resolved ? $resolved['code'] : $subdomain;
        }
    }

    if ($settings['url_mode'] === 'different_domain' && $host !== '') {
        foreach (fluentor_get_languages() as $language) {
            if (!empty($language['domain']) && fluentor_normalize_host($language['domain']) === $host) {
                return $language['code'];
            }
        }
    }

    if ($settings['url_mode'] === 'directory' && $request_path !== '') {
        $segments = array_values(array_filter(explode('/', $request_path)));
        if (!empty($segments[0]) && $segments[0] === 'language') {
            $candidate = isset($segments[1]) ? strtolower($segments[1]) : '';
            if ($candidate && in_array($candidate, $lower_codes, true)) {
                $resolved = fluentor_get_language($candidate);
                return $resolved ? $resolved['code'] : $candidate;
            }
        } elseif (!empty($segments[0]) && in_array(strtolower($segments[0]), $lower_codes, true)) {
            $resolved = fluentor_get_language(strtolower($segments[0]));
            return $resolved ? $resolved['code'] : $segments[0];
        }
    }

    return '';
}
