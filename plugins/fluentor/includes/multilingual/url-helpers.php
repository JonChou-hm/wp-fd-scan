<?php

/**
 * Multilingual — URL and request-path helpers for language routing
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- All superglobal reads in this file are read-only request-parameter access (display/routing) with no state change; nonce verification does not apply.

/**
 * Return the language regex used in rewrite rules.
 *
 * @return string
 */
function fluentor_get_language_regex()
{
    // Rewrite/URL matching is lowercase: canonical codes (en-CA) become en-ca here.
    $codes = array_map(static function ($code) {
        return preg_quote(strtolower((string) $code), '#');
    }, fluentor_get_language_codes());

    return !empty($codes) ? implode('|', $codes) : 'en';
}


/**
 * Normalize a configured domain or host value.
 *
 * @param string $host Raw configured host.
 * @return string
 */
function fluentor_normalize_host($host)
{
    $host = trim(strtolower((string) $host));
    if ($host === '') {
        return '';
    }

    if (strpos($host, '://') === false) {
        $host = 'https://' . ltrim($host, '/');
    }

    $parsed_host = wp_parse_url($host, PHP_URL_HOST);
    if (!is_string($parsed_host) || $parsed_host === '') {
        return '';
    }

    return rtrim(strtolower($parsed_host), '.');
}


/**
 * Return the normalized current request host.
 *
 * @return string
 */
function fluentor_get_request_host()
{
    $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
    $host = preg_replace('/:\d+$/', '', (string) $host);
    return fluentor_normalize_host($host);
}


/**
 * Sanitize a raw request URI component (path or query string).
 *
 * sanitize_text_field() must not be used here: it strips every "%XX" octet,
 * which destroys percent-encoded non-Latin slugs (Cyrillic, Greek, CJK…) and
 * query values, so the current URL never matches get_permalink() and the
 * language-mode redirect loops. This keeps only RFC 3986 URI characters and
 * leaves percent-encoding intact.
 *
 * @param mixed $value Raw (slashed) superglobal value.
 * @return string
 */
function fluentor_sanitize_request_uri_component($value)
{
    if (!is_string($value)) {
        return '';
    }
    return (string) preg_replace('/[^A-Za-z0-9\-._~:\/?#\[\]@!$&()*+,;=%]/', '', wp_unslash($value));
}


/**
 * Return the current request path without query string.
 *
 * @return string
 */
function fluentor_get_request_path()
{
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by fluentor_sanitize_request_uri_component(), which preserves percent-encoding.
    $request_uri = isset($_SERVER['REQUEST_URI']) ? fluentor_sanitize_request_uri_component(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
    return '/' . ltrim((string) wp_parse_url($request_uri, PHP_URL_PATH), '/');
}


/**
 * Return the full current request URL.
 *
 * @return string
 */
function fluentor_get_current_request_url()
{
    $scheme = is_ssl() ? 'https' : 'http';
    $host = fluentor_get_request_host();
    if ($host === '') {
        $host = fluentor_normalize_host((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    }

    // fluentor_get_request_host() strips the port for language-domain matching,
    // but the full URL must keep it: without it, a site served on a port (local
    // dev such as localhost:10003) never matches its own permalinks and every
    // language-mode redirect loops.
    $port = isset($_SERVER['HTTP_HOST']) && preg_match('/:(\d+)$/', sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])), $port_match) ? (int) $port_match[1] : 0;
    if ($port > 0 && !(($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443))) {
        $host .= ':' . $port;
    }

    $url = $scheme . '://' . $host . fluentor_get_request_path();
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by fluentor_sanitize_request_uri_component(), which preserves percent-encoding.
    $query = isset($_SERVER['QUERY_STRING']) ? fluentor_sanitize_request_uri_component(wp_unslash($_SERVER['QUERY_STRING'])) : '';
    if ($query !== '') {
        $url .= '?' . $query;
    }

    return $url;
}


/**
 * Return the extra path segments a request carries beyond a post's permalink.
 *
 * Plugins that register rewrite endpoints (WooCommerce: order-received,
 * order-pay, view-order, edit-account, downloads) append segments to a page
 * permalink. get_permalink() returns only the bare page path, so any code that
 * rebuilds a URL from it silently drops the endpoint and the request stops
 * resolving. This returns the dropped remainder so it can be re-appended.
 *
 * @param int $post_id Post the request resolved to.
 * @return string Remainder with a leading slash, or '' when there is none.
 */
function fluentor_get_endpoint_path_remainder($post_id)
{
    $post_id = (int) $post_id;
    if (!$post_id || !function_exists('get_permalink')) {
        return '';
    }

    // fluentor_strip_language_prefix_from_path() returns a path without a leading
    // slash (and '' for the site root), so both sides are normalized the same way.
    $request_path = trim(fluentor_strip_language_prefix_from_path(fluentor_get_request_path()), '/');
    if ($request_path === '') {
        return '';
    }

    $permalink = get_permalink($post_id);
    if (!is_string($permalink) || $permalink === '') {
        return '';
    }

    $permalink_path = trim(fluentor_strip_language_prefix_from_path((string) wp_parse_url($permalink, PHP_URL_PATH)), '/');
    if ($permalink_path === '' || strpos($request_path, $permalink_path) !== 0) {
        return '';
    }

    // Require a path boundary so /checkout never matches /checkout-2.
    $remainder = substr($request_path, strlen($permalink_path));
    if ($remainder !== '' && $remainder[0] !== '/') {
        return '';
    }

    $remainder = trim($remainder, '/');
    return $remainder === '' ? '' : '/' . $remainder;
}


/**
 * Whether the current request carries an order or payment return parameter.
 *
 * These requests must never be rewritten: WooCommerce resolves them from the
 * parameter itself (order key, pay-for-order id, gateway callback), so sending
 * the visitor to a rebuilt URL loses the lookup context.
 *
 * @return bool
 */
function fluentor_request_has_order_or_payment_params()
{
    // Read-only routing inspection (no state change), so nonce verification does
    // not apply. Values are never used, only tested for presence.
    foreach (['key', 'pay_for_order', 'order', 'order_id', 'wc-api'] as $fluentor_param) {
        if (!empty($_GET[$fluentor_param])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return true;
        }
    }

    return false;
}


/**
 * Whether the current request is resolved to a registered rewrite endpoint.
 *
 * Covers WooCommerce (order-received, order-pay, view-order, edit-account,
 * downloads, and any endpoint added through woocommerce_get_query_vars) plus any
 * other plugin that registers an endpoint on a singular page.
 *
 * @return bool
 */
function fluentor_request_has_rewrite_endpoint()
{
    if (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url()) {
        return true;
    }

    if (!function_exists('WC')) {
        return false;
    }

    $fluentor_wc = WC();
    if (!is_object($fluentor_wc) || !isset($fluentor_wc->query) || !is_object($fluentor_wc->query) || !method_exists($fluentor_wc->query, 'get_query_vars')) {
        return false;
    }

    $fluentor_query_vars = isset($GLOBALS['wp']) && isset($GLOBALS['wp']->query_vars) ? (array) $GLOBALS['wp']->query_vars : [];
    foreach (array_keys((array) $fluentor_wc->query->get_query_vars()) as $fluentor_endpoint_var) {
        if (!empty($fluentor_query_vars[$fluentor_endpoint_var])) {
            return true;
        }
    }

    return false;
}


/**
 * Resolve a language code from a request path in directory mode.
 *
 * @param string $path URL path.
 * @return string
 */
function fluentor_get_language_from_path($path)
{
    $path = '/' . ltrim((string) $path, '/');
    $segments = array_values(array_filter(explode('/', trim($path, '/'))));
    if (empty($segments)) {
        return '';
    }

    if ($segments[0] === 'language') {
        $candidate = isset($segments[1]) ? sanitize_key((string) $segments[1]) : '';
        return fluentor_language_exists($candidate) ? $candidate : '';
    }

    $candidate = sanitize_key((string) $segments[0]);
    return fluentor_language_exists($candidate) ? $candidate : '';
}


/**
 * Resolve a language code from a full URL in directory mode.
 *
 * @param string $url URL.
 * @return string
 */
function fluentor_get_language_from_url($url)
{
    $path = (string) wp_parse_url((string) $url, PHP_URL_PATH);
    return fluentor_get_language_from_path($path);
}


/**
 * Return whether a request URL already includes an explicit language directory.
 *
 * @param string $url Optional explicit URL.
 * @return bool
 */
function fluentor_is_localized_directory_request($url = '')
{
    $settings = fluentor_get_multilingual_settings();
    if ($settings['url_mode'] !== 'directory') {
        return false;
    }

    $language = $url !== '' ? fluentor_get_language_from_url($url) : fluentor_get_language_from_path(fluentor_get_request_path());
    return $language !== '';
}


/**
 * Strip the language directory prefix from a path in directory mode.
 *
 * @param string $path URL path.
 * @return string
 */
function fluentor_strip_language_prefix_from_path($path)
{
    $path = '/' . ltrim((string) $path, '/');
    $trimmed = trim($path, '/');
    if ($trimmed === '') {
        return '';
    }

    $segments = array_values(array_filter(explode('/', $trimmed)));
    if (empty($segments)) {
        return '';
    }

    if ($segments[0] === 'language') {
        array_shift($segments);
        if (!empty($segments)) {
            array_shift($segments);
        }
    } elseif (fluentor_language_exists($segments[0])) {
        array_shift($segments);
    }

    return implode('/', $segments);
}


/**
 * Return the preview target post ID from the current request, if any.
 *
 * Three request shapes are previews:
 *  - ?elementor-preview=NNN, the Elementor editor and template preview;
 *  - ?preview_id=NNN, the URL WordPress' "Preview Changes" button builds;
 *  - ?p=NNN&preview=true, the plain query permalink that get_preview_post_link()
 *    produces for an unpublished post.
 *
 * ?p=NNN on its own stays an ordinary post-ID request, so the localized request
 * resolution in request.php keeps working: the ?p= form only counts when the
 * request really is a preview.
 *
 * @return int
 */
function fluentor_get_preview_target_post_id()
{
    static $preview_post_id = null;

    if ($preview_post_id !== null) {
        return $preview_post_id;
    }

    $preview_post_id = 0;
    foreach (['elementor-preview', 'preview_id'] as $key) {
        if (!isset($_GET[$key])) {
            continue;
        }

        $candidate = absint(wp_unslash($_GET[$key]));
        if ($candidate > 0) {
            $preview_post_id = $candidate;
            break;
        }
    }

    if ($preview_post_id === 0 && fluentor_request_is_preview()) {
        foreach (['p', 'post'] as $key) {
            if (!isset($_GET[$key]) || !is_scalar($_GET[$key])) {
                continue;
            }

            $candidate = absint(wp_unslash($_GET[$key]));
            if ($candidate > 0) {
                $preview_post_id = $candidate;
                break;
            }
        }
    }

    return $preview_post_id;
}

/**
 * Whether the current request is a WordPress preview request.
 *
 * @return bool
 */
function fluentor_request_is_preview()
{
    static $is_preview = null;

    if ($is_preview !== null) {
        return $is_preview;
    }

    $is_preview = false;
    if (isset($_GET['preview']) && is_scalar($_GET['preview'])) {
        $is_preview = in_array(strtolower((string) wp_unslash($_GET['preview'])), ['true', '1'], true);
    }
    if (!$is_preview && isset($_GET['preview_nonce'])) {
        $is_preview = true;
    }

    if (!$is_preview && isset($GLOBALS['wp_query']) && $GLOBALS['wp_query'] instanceof WP_Query) {
        $is_preview = (bool) $GLOBALS['wp_query']->is_preview;
    }

    return $is_preview;
}

/**
 * Return the language of the post being previewed, if the request is a preview.
 *
 * A preview URL is deliberately unlocalized, so the request carries no language
 * prefix and the language layer would fall back to the site default. A preview
 * must instead render in the language of the post being previewed, which also
 * keeps the language switcher, generated URLs and canonical output consistent.
 *
 * @return string Language code, or an empty string when this is not a preview.
 */
function fluentor_get_preview_post_language()
{
    static $preview_language = null;

    if ($preview_language !== null) {
        return $preview_language;
    }

    $preview_language = '';

    $preview_post_id = fluentor_get_preview_target_post_id();
    if ($preview_post_id <= 0 || !function_exists('fluentor_get_post_language')) {
        return $preview_language;
    }

    $post_language = (string) fluentor_get_post_language($preview_post_id);
    if ($post_language !== '' && (!function_exists('fluentor_language_exists') || fluentor_language_exists($post_language))) {
        $preview_language = $post_language;
    }

    return $preview_language;
}


/**
 * Resolve an Elementor template post from the current request.
 *
 * @param array $query_vars Parsed query vars.
 * @return array{post:WP_Post|null,matched_by:string,raw_value:string}
 */
function fluentor_get_elementor_template_request_context(array $query_vars)
{
    $id_keys = ['elementor-preview', 'preview_id', 'p', 'post'];
    foreach ($id_keys as $key) {
        $raw_value = '';
        if (isset($_GET[$key]) && is_scalar($_GET[$key])) {
            $raw_value = sanitize_text_field(wp_unslash($_GET[$key]));
        } elseif (isset($query_vars[$key]) && is_scalar($query_vars[$key])) {
            $raw_value = (string) $query_vars[$key];
        }

        $candidate_id = (int) $raw_value;
        if ($candidate_id <= 0) {
            continue;
        }

        $candidate_post = get_post($candidate_id);
        if ($candidate_post instanceof WP_Post && $candidate_post->post_type === 'elementor_library') {
            return [
                'post' => $candidate_post,
                'matched_by' => $key,
                'raw_value' => $raw_value,
            ];
        }
    }

    $slug = '';
    if (!empty($query_vars['elementor_library']) && is_scalar($query_vars['elementor_library'])) {
        $slug = sanitize_title((string) $query_vars['elementor_library']);
    } elseif (!empty($_GET['elementor_library'])) {
        $slug = sanitize_title((string) wp_unslash($_GET['elementor_library']));
    }

    if ($slug !== '') {
        $matched_posts = get_posts([
            'post_type' => 'elementor_library',
            'name' => $slug,
            'post_status' => ['publish', 'draft', 'private', 'pending', 'future'],
            'posts_per_page' => 1,
            'orderby' => 'ID',
            'order' => 'ASC',
            'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Required to bypass language filters for cross-language slug resolution.
            'no_found_rows' => true,
        ]);
        $matched_post = !empty($matched_posts[0]) ? $matched_posts[0] : null;
        if ($matched_post instanceof WP_Post) {
            return [
                'post' => $matched_post,
                'matched_by' => 'elementor_library',
                'raw_value' => $slug,
            ];
        }
    }

    if (
        !empty($query_vars['post_type'])
        && $query_vars['post_type'] === 'elementor_library'
        && !empty($query_vars['name'])
        && is_scalar($query_vars['name'])
    ) {
        $name = sanitize_title((string) $query_vars['name']);
        if ($name !== '') {
            $matched_posts = get_posts([
                'post_type' => 'elementor_library',
                'name' => $name,
                'post_status' => ['publish', 'draft', 'private', 'pending', 'future'],
                'posts_per_page' => 1,
                'orderby' => 'ID',
                'order' => 'ASC',
                'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Required to bypass language filters for cross-language slug resolution.
                'no_found_rows' => true,
            ]);
            $matched_post = !empty($matched_posts[0]) ? $matched_posts[0] : null;
            if ($matched_post instanceof WP_Post) {
                return [
                    'post' => $matched_post,
                    'matched_by' => 'post_type',
                    'raw_value' => $name,
                ];
            }
        }
    }

    return [
        'post' => null,
        'matched_by' => '',
        'raw_value' => '',
    ];
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended
