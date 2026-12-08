<?php

/**
 * Multilingual — Theme Builder resolution state, conditions shadowing, and document snapshots
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Mark a Theme Builder resolution event for the current request.
 *
 * @param string $key State key.
 * @param mixed  $value State value.
 * @return void
 */
function fluentor_mark_theme_builder_resolution_state($key, $value = true)
{
    if (!isset($GLOBALS['fluentor_theme_builder_resolution_state']) || !is_array($GLOBALS['fluentor_theme_builder_resolution_state'])) {
        $GLOBALS['fluentor_theme_builder_resolution_state'] = [];
    }

    $GLOBALS['fluentor_theme_builder_resolution_state'][(string) $key] = $value;
}


/**
 * Return Theme Builder resolution state for the current request.
 *
 * @return array
 */
function fluentor_get_theme_builder_resolution_state()
{
    $state = isset($GLOBALS['fluentor_theme_builder_resolution_state']) && is_array($GLOBALS['fluentor_theme_builder_resolution_state'])
        ? $GLOBALS['fluentor_theme_builder_resolution_state']
        : [];

    return wp_parse_args($state, [
        'template_swap_hook_fired' => false,
        'template_resolution_summary' => [],
        'selected_template_id' => 0,
    ]);
}


/**
 * Store the active Theme Builder template ID for companion condition filters.
 *
 * @param int $template_id Active template ID.
 * @return void
 */
function fluentor_set_active_theme_builder_template_id($template_id)
{
    fluentor_mark_theme_builder_resolution_state('selected_template_id', (int) $template_id);
}


/**
 * Return the active Theme Builder template ID tracked for the current request.
 *
 * @return int
 */
function fluentor_get_active_theme_builder_template_id()
{
    $state = fluentor_get_theme_builder_resolution_state();
    return !empty($state['selected_template_id']) ? (int) $state['selected_template_id'] : 0;
}


/**
 * Return the default-language sibling for one translated post when available.
 *
 * @param int $post_id Post ID.
 * @return int
 */
function fluentor_get_default_language_translation_sibling_id($post_id)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return 0;
    }

    $default_language = fluentor_get_default_language();
    $post_language = fluentor_get_post_language($post_id);
    if ($default_language === '' || $post_language === $default_language) {
        return 0;
    }

    $default_language_post_id = fluentor_get_translated_post_id($post_id, $default_language);
    if ($default_language_post_id > 0 && $default_language_post_id !== $post_id) {
        return (int) $default_language_post_id;
    }

    return 0;
}


/**
 * Return whether a post is a secondary-language translation with a default-language sibling.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function fluentor_is_secondary_translation($post_id)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return false;
    }

    $default_language = fluentor_get_default_language();
    $post_language = fluentor_get_post_language($post_id);
    if ($default_language === '' || $post_language === '' || $post_language === $default_language) {
        return false;
    }

    return fluentor_get_default_language_translation_sibling_id($post_id) > 0;
}


/**
 * Shadow `_elementor_conditions` reads on translated Elementor templates in admin.
 *
 * @param mixed  $value Existing metadata short-circuit value.
 * @param int    $post_id Post ID.
 * @param string $meta_key Metadata key.
 * @param bool   $single Whether a single value is requested.
 * @return mixed
 */
function fluentor_shadow_elementor_conditions_on_translations($value, $post_id, $meta_key, $single = false)
{
    $post_id = (int) $post_id;
    $meta_key = is_scalar($meta_key) ? (string) $meta_key : '';
    if (
        !is_admin()
        || $post_id <= 0
        || $meta_key !== '_elementor_conditions'
        || get_post_type($post_id) !== 'elementor_library'
        || !fluentor_is_secondary_translation($post_id)
    ) {
        return $value;
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Shadowed Elementor conditions metadata on translated template.', 'DEBUG', [
            'post_id' => $post_id,
            'post_language' => fluentor_get_post_language($post_id),
            'default_language_post_id' => fluentor_get_default_language_translation_sibling_id($post_id),
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Debug-log context field only; not a query argument.
            'meta_key' => $meta_key,
            'is_admin' => is_admin(),
            'single' => (bool) $single,
        ]);
    }

    return [[]];
}


/**
 * Remove empty translated entries before Elementor saves Theme Builder conditions.
 *
 * @param mixed $value Option value.
 * @return mixed
 */
function fluentor_remove_empty_theme_builder_conditions_option_entries($value)
{
    if (!is_array($value)) {
        return $value;
    }

    $before_locations = count($value);
    $before_items = 0;
    foreach ($value as $items) {
        $before_items += is_array($items) ? count($items) : 0;
    }

    foreach ($value as $location => $items) {
        $value[$location] = is_array($items) ? array_filter($items) : $items;
    }

    $value = array_filter($value);

    if (function_exists('fluentor_add_debug_log')) {
        $after_locations = count($value);
        $after_items = 0;
        foreach ($value as $items) {
            $after_items += is_array($items) ? count($items) : 0;
        }

        if ($after_locations !== $before_locations || $after_items !== $before_items) {
            fluentor_add_debug_log('Removed empty translated Theme Builder conditions before Elementor saved the global conditions option.', 'DEBUG', [
                'before_locations' => $before_locations,
                'after_locations' => $after_locations,
                'before_items' => $before_items,
                'after_items' => $after_items,
            ]);
        }
    }

    return $value;
}
if (is_admin()) {
    add_filter('get_post_metadata', 'fluentor_shadow_elementor_conditions_on_translations', 10, 4);
    add_filter('pre_update_option_elementor_pro_theme_builder_conditions', 'fluentor_remove_empty_theme_builder_conditions_option_entries');
}



/**
 * Return the active Elementor Pro Theme Builder module when available.
 *
 * @return object|null
 */
function fluentor_get_elementor_theme_builder_module()
{
    if (!class_exists('\ElementorPro\Plugin') || !method_exists('\ElementorPro\Plugin', 'instance')) {
        return null;
    }

    try {
        $plugin = \ElementorPro\Plugin::instance();
    } catch (Throwable $e) {
        return null;
    }

    if (!is_object($plugin) || !isset($plugin->modules_manager) || !is_object($plugin->modules_manager) || !method_exists($plugin->modules_manager, 'get_modules')) {
        return null;
    }

    $module = $plugin->modules_manager->get_modules('theme-builder');

    return is_object($module) ? $module : null;
}


/**
 * Return a structured snapshot of one Elementor/Theme Builder document state.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function fluentor_get_elementor_theme_document_snapshot($post_id)
{
    $post_id = (int) $post_id;
    $post = $post_id > 0 ? get_post($post_id) : null;
    $snapshot = [
        'post_id' => $post_id,
        'post_type' => $post instanceof WP_Post ? (string) $post->post_type : '',
        'post_status' => $post_id > 0 ? (string) get_post_status($post_id) : '',
        'language' => $post_id > 0 ? fluentor_get_post_language($post_id) : '',
        'template_type_meta' => $post_id > 0 ? (string) get_post_meta($post_id, '_elementor_template_type', true) : '',
        'location_meta' => $post_id > 0 ? (string) get_post_meta($post_id, '_elementor_location', true) : '',
        'edit_mode_meta' => $post_id > 0 ? (string) get_post_meta($post_id, '_elementor_edit_mode', true) : '',
        'library_type_terms' => [],
        'document_class' => '',
        'is_elementor_document' => false,
        'is_theme_document' => false,
        'resolved_location' => '',
        'resolved_document_type' => '',
    ];

    if (!$post instanceof WP_Post) {
        return $snapshot;
    }

    if ($post->post_type === 'elementor_library') {
        $terms = wp_get_object_terms($post_id, 'elementor_library_type', ['fields' => 'slugs']);
        if (!is_wp_error($terms) && is_array($terms)) {
            $snapshot['library_type_terms'] = array_values(array_map('strval', $terms));
        }
    }

    if (!class_exists('\Elementor\Plugin') || !method_exists('\Elementor\Plugin', 'instance')) {
        return $snapshot;
    }

    try {
        $document = \Elementor\Plugin::instance()->documents->get($post_id);
    } catch (Throwable $e) {
        $document = null;
    }

    if (!is_object($document)) {
        return $snapshot;
    }

    $snapshot['document_class'] = get_class($document);
    $snapshot['is_elementor_document'] = $document instanceof \Elementor\Core\Base\Document;
    $snapshot['is_theme_document'] = class_exists('\ElementorPro\Modules\ThemeBuilder\Documents\Theme_Document')
        && $document instanceof \ElementorPro\Modules\ThemeBuilder\Documents\Theme_Document;

    if (method_exists($document, 'get_location')) {
        $snapshot['resolved_location'] = (string) $document->get_location();
    }

    if (method_exists($document, 'get_name')) {
        $snapshot['resolved_document_type'] = (string) $document->get_name();
    }

    return $snapshot;
}


/**
 * Return hydrated Theme Builder documents per location from Elementor Pro.
 *
 * @param array $locations Location slugs.
 * @return array
 */
function fluentor_get_elementor_theme_builder_hydrated_documents_summary(array $locations = [])
{
    $module = fluentor_get_elementor_theme_builder_module();
    if (!$module || !method_exists($module, 'get_conditions_manager')) {
        return [];
    }

    $manager = $module->get_conditions_manager();
    if (!is_object($manager) || !method_exists($manager, 'get_documents_for_location')) {
        return [];
    }

    if (empty($locations)) {
        $locations = ['header', 'footer', 'single', 'archive'];
    }

    $summary = [];
    foreach ($locations as $location) {
        $location = (string) $location;
        $documents = $manager->get_documents_for_location($location);
        $summary[$location] = [
            'hydrated_document_ids' => [],
            'documents' => [],
        ];

        foreach ((array) $documents as $document_id => $document) {
            $document_id = (int) $document_id;
            if ($document_id <= 0) {
                continue;
            }

            $summary[$location]['hydrated_document_ids'][] = $document_id;
            $summary[$location]['documents'][$document_id] = fluentor_get_elementor_theme_document_snapshot($document_id);
        }

        $summary[$location]['hydrated_document_ids'] = array_values(array_unique(array_map('intval', $summary[$location]['hydrated_document_ids'])));
    }

    return $summary;
}


/**
 * Return a source template ID for one translated sibling when available.
 *
 * @param int $post_id Translated post ID.
 * @return int
 */
function fluentor_get_translation_source_post_id($post_id)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return 0;
    }

    $source_post_id = (int) get_post_meta($post_id, FLUENTOR_TRANSLATION_SOURCE_POST_META, true);
    if ($source_post_id > 0) {
        return $source_post_id;
    }

    $translations = fluentor_get_post_translations($post_id);
    $post_language = fluentor_get_post_language($post_id);
    $default_language = fluentor_get_default_language();
    if ($default_language !== '' && $default_language !== $post_language && !empty($translations[$default_language])) {
        return (int) $translations[$default_language];
    }

    foreach ($translations as $language_code => $translation_post_id) {
        $translation_post_id = (int) $translation_post_id;
        if ($translation_post_id > 0 && $translation_post_id !== $post_id) {
            return $translation_post_id;
        }
    }

    return 0;
}
