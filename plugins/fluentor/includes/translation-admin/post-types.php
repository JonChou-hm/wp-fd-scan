<?php

/**
 * Multilingual post-type and language helper checks
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return whether a post type supports on-the-go translation actions.
 *
 * @param string $post_type Post type.
 * @return bool
 */
function fluentor_post_type_supports_on_the_go_translation($post_type)
{
    $post_type = sanitize_key((string) $post_type);
    return $post_type !== '' && in_array($post_type, fluentor_get_multilingual_post_types(), true);
}


/**
 * Return post types that can be enabled for multilingual handling.
 *
 * Includes public post types plus non-public custom post types that expose an admin UI.
 * Attachments remain controlled by the dedicated media setting and are excluded here.
 *
 * @return array<string,WP_Post_Type>
 */
function fluentor_get_multilingual_post_type_objects()
{
    $post_types = get_post_types(['show_ui' => true], 'objects');
    $eligible = [];

    foreach ($post_types as $post_type) {
        if (!$post_type instanceof WP_Post_Type) {
            continue;
        }

        if ($post_type->name === 'attachment') {
            continue;
        }

        if (!$post_type->public && ($post_type->_builtin || !$post_type->show_ui)) {
            continue;
        }

        $eligible[$post_type->name] = $post_type;
    }

    uasort($eligible, static function ($left, $right) {
        $left_label = isset($left->label) ? (string) $left->label : (string) $left->name;
        $right_label = isset($right->label) ? (string) $right->label : (string) $right->name;
        return strcasecmp($left_label, $right_label);
    });

    return $eligible;
}


/**
 * Return a post language code only when it is explicitly assigned.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function fluentor_get_explicit_post_language_code($post_id)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return '';
    }

    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        $language_code = function_exists('fluentor_get_polylang_post_language') ? fluentor_get_polylang_post_language($post_id) : '';
        return fluentor_language_exists($language_code) ? $language_code : '';
    }

    $language_code = get_post_meta($post_id, FLUENTOR_POST_LANGUAGE_META, true);
    return fluentor_language_exists($language_code) ? $language_code : '';
}


/**
 * Return whether a post has an explicitly assigned language.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function fluentor_post_has_explicit_language($post_id)
{
    return fluentor_get_explicit_post_language_code($post_id) !== '';
}
