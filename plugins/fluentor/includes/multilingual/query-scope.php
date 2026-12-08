<?php

/**
 * Multilingual — Language scoping for front-end post lists
 *
 * Blog index, archives, search results, the WooCommerce shop, and Query Loop
 * blocks list only the current language's posts. Posts without a language are
 * treated as the default language (the same rule fluentor_get_post_language()
 * uses), so sites that predate Fluentor keep listing their content.
 *
 * Only the main query and Query Loop blocks are scoped. Other WP_Query calls —
 * including Fluentor's own translation-group lookups — are left alone, and
 * post types that are not multilingual stay listed in every language (the SQL
 * condition only applies to multilingual post types, so mixed searches keep
 * attachments and other content).
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Whether a query is one Fluentor should scope to a language.
 *
 * @param WP_Query $query Query.
 * @return bool
 */
function fluentor_should_scope_query_language($query)
{
    if (!$query instanceof WP_Query || is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return false;
    }
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return false;
    }
    if ($query->get('fluentor_skip_language_scope')) {
        return false;
    }
    // Explicit selections (a specific post, a fixed ID list) are never filtered.
    foreach (['p', 'page_id', 'name', 'pagename', 'attachment_id'] as $var) {
        if ($query->get($var)) {
            return false;
        }
    }
    if (!empty($query->get('post__in'))) {
        return false;
    }

    /**
     * Filters whether a front-end list query is limited to the current language.
     *
     * @param bool     $scope Whether to scope.
     * @param WP_Query $query Query.
     */
    return (bool) apply_filters('fluentor_scope_query_to_language', true, $query);
}

/**
 * pre_get_posts: mark the main list query for language scoping.
 *
 * @param WP_Query $query Query.
 * @return void
 */
function fluentor_mark_main_query_for_language_scope($query)
{
    if (!$query instanceof WP_Query || !$query->is_main_query() || $query->is_singular() || $query->is_404()) {
        return;
    }
    if (!fluentor_should_scope_query_language($query)) {
        return;
    }
    $query->set('fluentor_scope_language', fluentor_get_current_language());
}
add_action('pre_get_posts', 'fluentor_mark_main_query_for_language_scope', 20);

/**
 * Query Loop blocks that do not inherit the main query run their own
 * WP_Query; mark it for scoping too.
 *
 * @param array $query_vars Query vars built from the block.
 * @return array
 */
function fluentor_mark_query_loop_block_for_language_scope($query_vars)
{
    if (!is_array($query_vars) || is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return $query_vars;
    }
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $query_vars;
    }
    if (!empty($query_vars['post__in'])) {
        return $query_vars;
    }
    $query_vars['fluentor_scope_language'] = fluentor_get_current_language();
    return $query_vars;
}
add_filter('query_loop_block_query_vars', 'fluentor_mark_query_loop_block_for_language_scope', 10, 1);

/**
 * posts_where: limit multilingual post types to the marked language.
 *
 * @param string   $where WHERE clause.
 * @param WP_Query $query Query.
 * @return string
 */
function fluentor_apply_query_language_scope($where, $query)
{
    if (!$query instanceof WP_Query) {
        return $where;
    }
    $language_code = (string) $query->get('fluentor_scope_language');
    if ($language_code === '' || !fluentor_language_exists($language_code)) {
        return $where;
    }
    $post_types = array_values(array_filter(array_map('sanitize_key', fluentor_get_multilingual_post_types())));
    if (empty($post_types)) {
        return $where;
    }

    global $wpdb;
    $default_language = fluentor_get_default_language();
    // Registered post type names (sanitize_key()'d), quoted for the IN list.
    $type_list = "'" . implode("', '", array_map('esc_sql', array_map('sanitize_key', $post_types))) . "'";

    if ($language_code === $default_language) {
        // Default language: posts tagged with it, or not tagged at all.
        $language_match = $wpdb->prepare(
            "NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} fluentor_lang_pm WHERE fluentor_lang_pm.post_id = {$wpdb->posts}.ID AND fluentor_lang_pm.meta_key = %s AND fluentor_lang_pm.meta_value <> %s )",
            FLUENTOR_POST_LANGUAGE_META,
            $default_language
        );
    } else {
        $language_match = $wpdb->prepare(
            "EXISTS ( SELECT 1 FROM {$wpdb->postmeta} fluentor_lang_pm WHERE fluentor_lang_pm.post_id = {$wpdb->posts}.ID AND fluentor_lang_pm.meta_key = %s AND fluentor_lang_pm.meta_value = %s )",
            FLUENTOR_POST_LANGUAGE_META,
            $language_code
        );
    }
    $condition = " AND ( {$wpdb->posts}.post_type NOT IN ({$type_list}) OR {$language_match} )";

    return $where . $condition;
}
add_filter('posts_where', 'fluentor_apply_query_language_scope', 10, 2);
