<?php

/**
 * Multilingual — Post and term language assignment, admin columns, and translation linking
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Assign a default language to supported posts when missing.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 * @return void
 */
function fluentor_assign_default_language_to_post($post_id, $post)
{
    if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
        return;
    }

    if (!$post instanceof WP_Post) {
        $post = get_post($post_id);
    }

    if (!$post instanceof WP_Post) {
        return;
    }

    $settings = fluentor_get_multilingual_settings();
    if (!in_array($post->post_type, $settings['enabled_post_types'], true)) {
        return;
    }

    $translation_context = function_exists('fluentor_get_translation_insert_context')
        ? fluentor_get_translation_insert_context()
        : [];
    if (
        !empty($translation_context['target_language'])
        && fluentor_language_exists($translation_context['target_language'])
        && (
            (!empty($translation_context['target_post_id']) && (int) $translation_context['target_post_id'] === (int) $post_id)
            || (empty($translation_context['target_post_id']) && !empty($translation_context['source_post_id']) && $post->post_type === get_post_type((int) $translation_context['source_post_id']))
        )
    ) {
        fluentor_set_post_language($post_id, $translation_context['target_language']);
        return;
    }

    if (!get_post_meta($post_id, FLUENTOR_POST_LANGUAGE_META, true)) {
        fluentor_set_post_language($post_id, fluentor_get_default_language());
    }
}
add_action('save_post', 'fluentor_assign_default_language_to_post', 10, 2);



/**
 * Write post meta treating an already-correct value as a success.
 *
 * update_post_meta() returns false both for genuine failures AND for no-op
 * writes where the stored value is already identical to the new value. When
 * linking translations, a post that already has the group/language must not
 * be reported as a failure.
 *
 * @param int    $post_id    Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value Value to write.
 * @return bool
 */
function fluentor_write_post_meta($post_id, $meta_key, $meta_value)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return false;
    }

    $existing = get_post_meta($post_id, $meta_key, true);
    if ($existing === $meta_value) {
        return true;
    }

    return update_post_meta($post_id, $meta_key, $meta_value) !== false;
}


/**
 * Set a post language.
 *
 * @param int    $post_id Post ID.
 * @param string $language_code Language code.
 * @return bool
 */
function fluentor_set_post_language($post_id, $language_code)
{
    $post_id = (int) $post_id;
    $language_code = fluentor_sanitize_language_code((string) $language_code);
    if (!$post_id || !fluentor_language_exists($language_code)) {
        return false;
    }

    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        $updated = pll_set_post_language($post_id, $language_code) !== false;
    } else {
        $updated = fluentor_write_post_meta($post_id, FLUENTOR_POST_LANGUAGE_META, $language_code);
    }

    if ($updated && empty($GLOBALS['fluentor_linking_post_translations'])) {
        if (function_exists('fluentor_invalidate_translation_group_cache')) {
            fluentor_invalidate_translation_group_cache($post_id);
        }
        if (get_post_type($post_id) === 'elementor_library' && function_exists('fluentor_clear_elementor_theme_builder_conditions_cache')) {
            fluentor_clear_elementor_theme_builder_conditions_cache('elementor_template_language_updated', $post_id);
        }
    }

    return $updated;
}


/**
 * Get the post language.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function fluentor_get_post_language($post_id)
{
    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        $language = function_exists('fluentor_get_polylang_post_language') ? fluentor_get_polylang_post_language($post_id) : '';
        return fluentor_language_exists($language) ? $language : fluentor_get_default_language();
    }

    $language = get_post_meta($post_id, FLUENTOR_POST_LANGUAGE_META, true);
    return fluentor_language_exists($language) ? $language : fluentor_get_default_language();
}


/**
 * Set a term language.
 *
 * @param int    $term_id Term ID.
 * @param string $language_code Language code.
 * @return bool
 */
function fluentor_set_term_language($term_id, $language_code)
{
    $language_code = fluentor_sanitize_language_code((string) $language_code);
    if (!$term_id || !fluentor_language_exists($language_code)) {
        return false;
    }

    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        return pll_set_term_language((int) $term_id, $language_code) !== false;
    }

    $term_id = (int) $term_id;
    $existing = get_term_meta($term_id, FLUENTOR_TERM_LANGUAGE_META, true);
    if ($existing === $language_code) {
        return true;
    }

    return update_term_meta($term_id, FLUENTOR_TERM_LANGUAGE_META, $language_code) !== false;
}


/**
 * Add a language column to enabled post type list tables.
 *
 * @param array  $columns Existing columns.
 * @param string $post_type Post type.
 * @return array
 */
function fluentor_add_post_language_column($columns, $post_type = '')
{
    $enabled_post_types = fluentor_get_multilingual_post_types();
    if ($post_type !== '' && !in_array($post_type, $enabled_post_types, true)) {
        return $columns;
    }

    $updated = [];
    foreach ($columns as $key => $label) {
        $updated[$key] = $label;
        if ($key === 'title') {
            $updated['fluentor_language'] = __('Language', 'fluentor');
        }
    }

    if (!isset($updated['fluentor_language'])) {
        $updated['fluentor_language'] = __('Language', 'fluentor');
    }

    return $updated;
}


/**
 * Render the language column for enabled post types.
 *
 * @param string $column Column name.
 * @param int    $post_id Post ID.
 * @return void
 */
function fluentor_render_post_language_column($column, $post_id)
{
    if ($column !== 'fluentor_language') {
        return;
    }

    $raw_language_code = get_post_meta($post_id, FLUENTOR_POST_LANGUAGE_META, true);
    $language_code = fluentor_get_post_language($post_id);
    $language = fluentor_get_language($language_code);
    if (!$language) {
        echo esc_html(strtoupper($language_code));
        return;
    }

    $is_explicit = $raw_language_code !== '' && fluentor_language_exists($raw_language_code);
    $label = trim(fluentor_get_flag_emoji($language['flag']) . ' ' . (function_exists('fluentor_get_language_display_name') ? fluentor_get_language_display_name($language) : $language['name']) . ' (' . $language_code . ')');
    if (!$is_explicit) {
        $label .= ' (' . __('default', 'fluentor') . ')';
    }

    if (function_exists('fluentor_render_inline_language_control')) {
        // Inline change control (renders and escapes its own output).
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo fluentor_render_inline_language_control('post', $post_id, $language_code, $label, $is_explicit);
    } else {
        echo esc_html($label);
    }

    if (function_exists('fluentor_render_translation_summary_chips')) {
        fluentor_render_translation_summary_chips($post_id);
    } elseif (function_exists('fluentor_get_translation_summary_label')) {
        echo '<small>' . esc_html(fluentor_get_translation_summary_label($post_id)) . '</small>';
    }
}


/**
 * Register admin columns for enabled post types.
 *
 * @return void
 */
function fluentor_register_post_language_columns()
{
    foreach (fluentor_get_multilingual_post_types() as $post_type) {
        if ($post_type === 'page') {
            add_filter('manage_pages_columns', static function ($columns) use ($post_type) {
                return fluentor_add_post_language_column($columns, $post_type);
            });
            add_action('manage_pages_custom_column', 'fluentor_render_post_language_column', 10, 2);
            continue;
        }

        add_filter('manage_' . $post_type . '_posts_columns', static function ($columns) use ($post_type) {
            return fluentor_add_post_language_column($columns, $post_type);
        });
        add_action('manage_' . $post_type . '_posts_custom_column', 'fluentor_render_post_language_column', 10, 2);
    }
}
add_action('admin_init', 'fluentor_register_post_language_columns');


/**
 * Register a Language column and translation summary on the Media Library list.
 *
 * Attachments are excluded from the enabled-post-type columns, so media gets
 * its own registration gated by the dedicated media setting. The renderer and
 * inline control are shared with posts because attachments store their
 * language in the same post-meta keys.
 *
 * @return void
 */
function fluentor_register_media_language_column()
{
    $settings = fluentor_get_multilingual_settings();
    if (empty($settings['enable_media_translations'])) {
        return;
    }

    add_filter('manage_media_columns', 'fluentor_add_media_language_column');
    add_action('manage_media_custom_column', 'fluentor_render_post_language_column', 10, 2);
}
add_action('admin_init', 'fluentor_register_media_language_column');


/**
 * Add the Language column to the Media Library list table.
 *
 * @param array $columns Columns.
 * @return array
 */
function fluentor_add_media_language_column($columns)
{
    $updated = [];
    foreach ($columns as $key => $label) {
        $updated[$key] = $label;
        if ($key === 'title') {
            $updated['fluentor_language'] = __('Language', 'fluentor');
        }
    }

    if (!isset($updated['fluentor_language'])) {
        $updated['fluentor_language'] = __('Language', 'fluentor');
    }

    return $updated;
}



/**
 * Get the term language.
 *
 * @param int $term_id Term ID.
 * @return string
 */
function fluentor_get_term_language($term_id)
{
    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        $language = function_exists('fluentor_get_polylang_term_language') ? fluentor_get_polylang_term_language($term_id) : '';
        return fluentor_language_exists($language) ? $language : fluentor_get_default_language();
    }

    $language = get_term_meta($term_id, FLUENTOR_TERM_LANGUAGE_META, true);
    return fluentor_language_exists($language) ? $language : fluentor_get_default_language();
}


/**
 * Ensure an object belongs to a translation group.
 *
 * @param int    $object_id Object ID.
 * @param string $object_type post|term.
 * @return string
 */
function fluentor_ensure_translation_group($object_id, $object_type = 'post')
{
    $meta_key = $object_type === 'term' ? FLUENTOR_TERM_TRANSLATION_GROUP_META : FLUENTOR_POST_TRANSLATION_GROUP_META;
    $getter = $object_type === 'term' ? 'get_term_meta' : 'get_post_meta';
    $updater = $object_type === 'term' ? 'update_term_meta' : 'update_post_meta';

    $group = $getter($object_id, $meta_key, true);
    if (!$group) {
        $group = wp_generate_uuid4();
        $updater($object_id, $meta_key, $group);
        if ($object_type === 'post' && function_exists('fluentor_invalidate_translation_group_cache')) {
            fluentor_invalidate_translation_group_cache($group);
        }
    }

    return (string) $group;
}


/**
 * Link translated posts into the same group.
 *
 * @param array $translations Map of language => post ID.
 * @return string|false
 */
function fluentor_link_post_translations(array $translations)
{
    $translations = array_filter(array_map('intval', $translations));
    if (count($translations) < 2) {
        return false;
    }

    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        pll_save_post_translations($translations);
        return 'polylang:' . md5(wp_json_encode($translations));
    }

    $group = '';
    foreach ($translations as $post_id) {
        $existing_group = get_post_meta($post_id, FLUENTOR_POST_TRANSLATION_GROUP_META, true);
        if ($existing_group) {
            $group = $existing_group;
            break;
        }
    }

    if (!$group) {
        $group = wp_generate_uuid4();
    }

    $previous_linking_state = !empty($GLOBALS['fluentor_linking_post_translations']);
    $GLOBALS['fluentor_linking_post_translations'] = true;

    try {
        foreach ($translations as $language_code => $post_id) {
            $group_written = fluentor_write_post_meta($post_id, FLUENTOR_POST_TRANSLATION_GROUP_META, $group);
            $language_written = fluentor_set_post_language($post_id, (string) $language_code);
            if (!$group_written || !$language_written) {
                if (function_exists('fluentor_add_debug_log')) {
                    fluentor_add_debug_log('Translation group link write failed.', 'ERROR', [
                        'post_id' => (int) $post_id,
                        'language_code' => (string) $language_code,
                        'group' => (string) $group,
                        'group_written' => $group_written,
                        'language_written' => $language_written,
                    ]);
                }
                return false;
            }
        }
    } finally {
        $GLOBALS['fluentor_linking_post_translations'] = $previous_linking_state;
    }

    if (function_exists('fluentor_invalidate_translation_group_cache')) {
        fluentor_invalidate_translation_group_cache($group);
    }

    $elementor_template_ids = array_values(array_filter($translations, static function ($post_id) {
        return get_post_type((int) $post_id) === 'elementor_library';
    }));
    if (!empty($elementor_template_ids) && function_exists('fluentor_clear_elementor_theme_builder_conditions_cache')) {
        fluentor_clear_elementor_theme_builder_conditions_cache('elementor_template_translation_links_updated', (int) reset($elementor_template_ids));
    }

    return $group;
}
