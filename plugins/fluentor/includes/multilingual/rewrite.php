<?php

/**
 * Multilingual — Language rewrite rules and query-var request resolution
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- All superglobal reads in this file are read-only request-parameter access (display/routing) with no state change; nonce verification does not apply.

/**
 * Synchronize raw request globals to the resolved Elementor template.
 *
 * @param WP_Post $post Resolved Elementor template post.
 * @return void
 */
function fluentor_sync_elementor_template_request_globals($post)
{
    if (!$post instanceof WP_Post || $post->post_type !== 'elementor_library') {
        return;
    }

    $resolved_id = (int) $post->ID;
    $resolved_slug = (string) $post->post_name;

    $_GET['elementor_library'] = $resolved_slug;
    $_REQUEST['elementor_library'] = $resolved_slug;

    foreach (['elementor-preview', 'preview_id', 'p', 'post'] as $key) {
        if (!isset($_GET[$key]) && !isset($_REQUEST[$key])) {
            continue;
        }

        $_GET[$key] = (string) $resolved_id;
        $_REQUEST[$key] = (string) $resolved_id;
    }
}


/**
 * Resolve non-localized Elementor template preview/editor requests by explicit post ID.
 *
 * This pins shared-slug requests like `?elementor_library=header-day-1&elementor-preview=4158`
 * to the exact target template before WordPress resolves the slug to a sibling in another language.
 *
 * @param array $query_vars Parsed request vars.
 * @param string $request_path Request path.
 * @return array
 */
function fluentor_resolve_explicit_elementor_template_request(array $query_vars, $request_path)
{
    $context = fluentor_get_elementor_template_request_context($query_vars);
    if (!$context['post'] instanceof WP_Post) {
        return $query_vars;
    }

    $resolved_post = $context['post'];
    $query_vars['post_type'] = 'elementor_library';
    $query_vars['p'] = (int) $resolved_post->ID;
    $query_vars['elementor_library'] = (string) $resolved_post->post_name;
    unset($query_vars['name'], $query_vars['pagename'], $query_vars['page_id']);

    fluentor_sync_elementor_template_request_globals($resolved_post);

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Resolved explicit Elementor template request by post ID.', 'DEBUG', [
            'request_url' => fluentor_get_current_request_url(),
            'request_path' => (string) $request_path,
            'matched_by' => (string) $context['matched_by'],
            'raw_value' => (string) $context['raw_value'],
            'resolved_post_id' => (int) $resolved_post->ID,
            'resolved_slug' => (string) $resolved_post->post_name,
            'request_language' => fluentor_get_language_from_path($request_path),
            'is_localized_request' => fluentor_get_language_from_path($request_path) !== '',
        ]);
    }

    return $query_vars;
}


/**
 * Resolve localized Elementor template preview/editor requests to the requested-language sibling.
 *
 * @param array  $query_vars Parsed query vars.
 * @param string $request_language Requested language.
 * @param string $request_path Request path.
 * @return array
 */
function fluentor_resolve_localized_elementor_template_request(array $query_vars, $request_language, $request_path)
{
    if (!in_array('elementor_library', fluentor_get_multilingual_post_types(), true)) {
        return $query_vars;
    }

    $context = fluentor_get_elementor_template_request_context($query_vars);
    if (!$context['post'] instanceof WP_Post) {
        return $query_vars;
    }

    $source_post = $context['post'];
    $source_language = fluentor_get_post_language($source_post->ID);
    $translated_post_id = 0;
    $resolved_post = $source_post;

    if ($source_language !== $request_language) {
        $translated_post_id = fluentor_get_translated_post_id($source_post->ID, $request_language);
        if ($translated_post_id) {
            $translated_post = get_post($translated_post_id);
            if ($translated_post instanceof WP_Post && $translated_post->post_type === 'elementor_library') {
                $resolved_post = $translated_post;
            }
        }
    }

    $resolved_post_id = (int) $resolved_post->ID;
    $query_vars['fluentor_lang'] = $request_language;
    $query_vars['post_type'] = 'elementor_library';
    $query_vars['p'] = $resolved_post_id;
    $query_vars['elementor_library'] = (string) $resolved_post->post_name;
    unset($query_vars['name'], $query_vars['pagename'], $query_vars['page_id']);

    fluentor_sync_elementor_template_request_globals($resolved_post);

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Resolved localized Elementor template request.', 'DEBUG', [
            'request_path' => (string) $request_path,
            'incoming_language' => $request_language,
            'matched_by' => (string) $context['matched_by'],
            'raw_value' => (string) $context['raw_value'],
            'source_post_id' => (int) $source_post->ID,
            'source_post_language' => $source_language,
            'translated_post_id' => (int) $translated_post_id,
            'resolved_post_id' => $resolved_post_id,
            'resolved_post_language' => fluentor_get_post_language($resolved_post_id),
            'resolved_slug' => (string) $resolved_post->post_name,
            'final_query_vars' => $query_vars,
        ]);
    }

    return $query_vars;
}


/**
 * Replace a URL base while preserving query string and fragment from a reference URL.
 *
 * @param string $base_url Localized base URL.
 * @param string $reference_url Source URL carrying query/fragment.
 * @return string
 */
function fluentor_replace_url_base_preserving_query($base_url, $reference_url)
{
    $base_url = (string) $base_url;
    if ($base_url === '') {
        return (string) $reference_url;
    }

    $base = wp_parse_url($base_url);
    if (!$base || empty($base['host'])) {
        return (string) $reference_url;
    }

    $reference = wp_parse_url((string) $reference_url);
    $query = !empty($reference['query']) ? '?' . $reference['query'] : '';
    $fragment = !empty($reference['fragment']) ? '#' . $reference['fragment'] : '';
    $scheme = isset($base['scheme']) ? $base['scheme'] : 'https';
    $host = isset($base['host']) ? $base['host'] : '';
    $port = isset($base['port']) ? ':' . $base['port'] : '';
    $path = isset($base['path']) ? $base['path'] : '/';

    return $scheme . '://' . $host . $port . $path . $query . $fragment;
}


/**
 * Return the base host used when language subdomains are enabled.
 *
 * @param string $host Current host.
 * @return string
 */
function fluentor_get_subdomain_base_host($host)
{
    $host = fluentor_normalize_host($host);
    if ($host === '') {
        $host = fluentor_normalize_host((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    }

    $parts = array_values(array_filter(explode('.', $host)));
    $lower_codes = array_map('strtolower', fluentor_get_language_codes());
    if (count($parts) > 2 && in_array(strtolower($parts[0]), $lower_codes, true)) {
        array_shift($parts);
    }

    return implode('.', $parts);
}


/**
 * Shift backreferences in a rewrite query target.
 *
 * @param string $query Rewrite target query.
 * @param int    $offset Match offset.
 * @return string
 */
function fluentor_shift_rewrite_backrefs($query, $offset)
{
    return preg_replace_callback('/\\$matches\\[(\\d+)\\]/', static function ($matches) use ($offset) {
        return '$matches[' . ((int) $matches[1] + $offset) . ']';
    }, $query);
}


/**
 * Duplicate rewrite rules with a language prefix when directory mode is active.
 *
 * @param array $rules Existing rules.
 * @return array
 */
function fluentor_inject_language_rewrite_rules($rules)
{
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $rules;
    }

    $settings = fluentor_get_multilingual_settings();
    if ($settings['url_mode'] !== 'directory') {
        return $rules;
    }

    $language_regex = fluentor_get_language_regex();
    $prefix_base = !empty($settings['remove_language_base']) ? '' : 'language/';

    $localized_rules = [];
    foreach ($rules as $regex => $query) {
        if (strpos($regex, '^wp-json/?') === 0) {
            $localized_rules[$regex] = $query;
            continue;
        }

        $localized_regex = '^' . $prefix_base . '(' . $language_regex . ')/' . ltrim($regex, '^');
        $localized_query = fluentor_shift_rewrite_backrefs($query, 1);
        $localized_query .= (strpos($localized_query, '?') !== false ? '&' : '?') . 'fluentor_lang=$matches[1]';
        $localized_rules[$localized_regex] = $localized_query;
    }

    $front_page_id = (int) get_option('page_on_front');
    if (!empty($settings['front_page_uses_language_code']) && $front_page_id > 0) {
        $localized_rules['^' . $prefix_base . '(' . $language_regex . ')/?$'] = 'index.php?page_id=' . $front_page_id . '&fluentor_lang=$matches[1]';
    } elseif (get_option('show_on_front') !== 'page') {
        // "Your latest posts" front page (the default for block themes such as
        // Twenty Twenty-Five): /bg/ is the language's blog home. Without this
        // rule the bare language prefix matched nothing and returned 404.
        $localized_rules['^' . $prefix_base . '(' . $language_regex . ')/?$'] = 'index.php?fluentor_lang=$matches[1]';
    }

    return $localized_rules + $rules;
}
add_filter('rewrite_rules_array', 'fluentor_inject_language_rewrite_rules');



/**
 * Register the custom language query var.
 *
 * @param array $vars Existing vars.
 * @return array
 */
function fluentor_register_language_query_var($vars)
{
    $vars[] = 'fluentor_lang';
    return $vars;
}
add_filter('query_vars', 'fluentor_register_language_query_var');



/**
 * Return the effective query-var name for a post type, if any.
 *
 * @param WP_Post_Type $post_type_object Post type object.
 * @return string
 */
function fluentor_get_post_type_query_var_name($post_type_object)
{
    if (!$post_type_object instanceof WP_Post_Type) {
        return '';
    }

    if ($post_type_object->query_var === true) {
        return (string) $post_type_object->name;
    }

    if (is_string($post_type_object->query_var) && $post_type_object->query_var !== '') {
        return sanitize_key($post_type_object->query_var);
    }

    return '';
}


/**
 * Return enabled post types that can be addressed through a query var.
 *
 * @return array<string,array{post_type:string,query_var:string,object:WP_Post_Type}>
 */
function fluentor_get_multilingual_query_var_post_types()
{
    $post_types = [];

    foreach (fluentor_get_multilingual_post_types() as $post_type) {
        $post_type_object = get_post_type_object($post_type);
        if (!$post_type_object instanceof WP_Post_Type) {
            continue;
        }

        if ($post_type_object->name === 'page' || $post_type_object->name === 'attachment') {
            continue;
        }

        $query_var = fluentor_get_post_type_query_var_name($post_type_object);
        if ($query_var === '' || in_array($query_var, ['name', 'pagename'], true)) {
            continue;
        }

        $post_types[$post_type_object->name] = [
            'post_type' => (string) $post_type_object->name,
            'query_var' => $query_var,
            'object' => $post_type_object,
        ];
    }

    return $post_types;
}


/**
 * Resolve one enabled query-var based post request to the requested language sibling.
 *
 * @param array  $query_vars Parsed query vars.
 * @param string $request_language Requested language.
 * @param string $request_path Request path.
 * @return array
 */
function fluentor_resolve_localized_query_var_post_request(array $query_vars, $request_language, $request_path)
{
    foreach (fluentor_get_multilingual_query_var_post_types() as $query_var_post_type) {
        $query_key = $query_var_post_type['query_var'];
        $requested_slug = '';

        if (!empty($query_vars[$query_key]) && is_scalar($query_vars[$query_key])) {
            $requested_slug = sanitize_title((string) $query_vars[$query_key]);
        } elseif (!empty($_GET[$query_key])) {
            $requested_slug = sanitize_title((string) wp_unslash($_GET[$query_key]));
        }

        if ($requested_slug === '') {
            continue;
        }

        $post_type = $query_var_post_type['post_type'];
        $post_type_object = $query_var_post_type['object'];
        $matched_post = null;

        if (!empty($post_type_object->hierarchical)) {
            $matched_post = get_page_by_path($requested_slug, OBJECT, $post_type);
        } else {
            $matched_posts = get_posts([
                'post_type' => $post_type,
                'name' => $requested_slug,
                'post_status' => ['publish', 'draft', 'private', 'pending', 'future'],
                'posts_per_page' => 1,
                'orderby' => 'ID',
                'order' => 'ASC',
                'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Required to bypass language filters for cross-language slug resolution.
                'no_found_rows' => true,
            ]);
            $matched_post = !empty($matched_posts[0]) ? $matched_posts[0] : null;
        }

        if (!$matched_post instanceof WP_Post) {
            continue;
        }

        $resolved_post_id = (int) $matched_post->ID;
        if (fluentor_get_post_language($matched_post->ID) !== $request_language) {
            $translated_post_id = fluentor_get_translated_post_id($matched_post->ID, $request_language);
            if ($translated_post_id) {
                $resolved_post_id = (int) $translated_post_id;
            }
        }

        $query_vars['fluentor_lang'] = $request_language;
        $query_vars['post_type'] = $post_type;
        $query_vars['p'] = $resolved_post_id;
        unset($query_vars[$query_key], $query_vars['name'], $query_vars['pagename'], $query_vars['page_id']);

        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Resolved localized directory request to post type query vars.', 'DEBUG', [
                'request_path' => (string) $request_path,
                'language' => $request_language,
                'post_type' => $post_type,
                'query_var' => $query_key,
                'requested_slug' => $requested_slug,
                'matched_post_id' => (int) $matched_post->ID,
                'matched_post_language' => fluentor_get_post_language($matched_post->ID),
                'resolved_post_id' => $resolved_post_id,
            ]);
        }

        return $query_vars;
    }

    return $query_vars;
}


/**
 * Return whether the current localized request vars resemble a frontend route.
 *
 * Skip internal helper queries that carry lookup clauses but no route keys.
 *
 * @param array $query_vars Parsed request vars.
 * @return bool
 */
function fluentor_should_resolve_localized_request_query(array $query_vars)
{
    if (empty($query_vars)) {
        return true;
    }

    $route_keys = [
        'attachment_id',
        'elementor-preview',
        'elementor_library',
        'name',
        'p',
        'page_id',
        'pagename',
        'post',
        'post_type',
        'preview',
        'preview_id',
    ];

    foreach (fluentor_get_multilingual_query_var_post_types() as $query_var_post_type) {
        $route_keys[] = $query_var_post_type['query_var'];
    }

    foreach (array_unique($route_keys) as $route_key) {
        if (!empty($query_vars[$route_key])) {
            return true;
        }
    }

    $programmatic_keys = [
        'cache_results',
        'fields',
        'lazy_load_term_meta',
        'meta_compare',
        'meta_key',
        'meta_query',
        'meta_value',
        'meta_value_num',
        'no_found_rows',
        'offset',
        'order',
        'orderby',
        'paged',
        'perm',
        'post__in',
        'post__not_in',
        'post_name__in',
        'post_parent',
        'post_parent__in',
        'post_parent__not_in',
        'posts_per_page',
        'suppress_filters',
        'tax_query',
        'update_post_meta_cache',
        'update_post_term_cache',
    ];

    foreach ($programmatic_keys as $programmatic_key) {
        if (!empty($query_vars[$programmatic_key])) {
            return false;
        }
    }

    return true;
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended
