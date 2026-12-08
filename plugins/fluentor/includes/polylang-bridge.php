<?php

/**
 * Polylang detection, bridge mode, and migration helpers.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

define('FLUENTOR_RUNTIME_MODE_OPTION', 'fluentor_runtime_mode');
define('FLUENTOR_RUNTIME_MODE_FLUENTOR', 'fluentor');
define('FLUENTOR_RUNTIME_MODE_POLYLANG_BRIDGE', 'polylang_bridge');
define('FLUENTOR_POLYLANG_MIGRATION_BACKUP_OPTION', 'fluentor_polylang_migration_backup');
define('FLUENTOR_POLYLANG_MIGRATION_STATUS_OPTION', 'fluentor_polylang_migration_status');

/**
 * Return whether Polylang is available through its public function API.
 *
 * @return bool
 */
function fluentor_is_polylang_available()
{
    static $available = null;

    if ($available !== null) {
        return $available;
    }

    $required_functions = [
        'pll_languages_list',
        'pll_default_language',
        'pll_current_language',
        'pll_get_post_language',
        'pll_get_term_language',
        'pll_get_post_translations',
        'pll_get_term_translations',
        'pll_get_post',
        'pll_get_term',
        'pll_set_post_language',
        'pll_set_term_language',
        'pll_save_post_translations',
        'pll_save_term_translations',
    ];

    foreach ($required_functions as $required_function) {
        if (!function_exists($required_function)) {
            $available = false;
            return $available;
        }
    }

    $available = true;
    return $available;
}

/**
 * Return the configured Fluentor runtime mode.
 *
 * When Polylang is installed, Fluentor defaults into bridge mode until Polylang
 * is removed or the user explicitly switches back.
 *
 * @return string
 */
function fluentor_get_runtime_mode()
{
    $mode = sanitize_key((string) get_option(FLUENTOR_RUNTIME_MODE_OPTION, ''));

    if ($mode === FLUENTOR_RUNTIME_MODE_FLUENTOR) {
        return FLUENTOR_RUNTIME_MODE_FLUENTOR;
    }

    if (fluentor_is_polylang_available()) {
        return FLUENTOR_RUNTIME_MODE_POLYLANG_BRIDGE;
    }

    return FLUENTOR_RUNTIME_MODE_FLUENTOR;
}

/**
 * Persist the runtime mode.
 *
 * @param string $mode Runtime mode.
 * @return void
 */
function fluentor_set_runtime_mode($mode)
{
    $mode = sanitize_key((string) $mode);
    if (!in_array($mode, [FLUENTOR_RUNTIME_MODE_FLUENTOR, FLUENTOR_RUNTIME_MODE_POLYLANG_BRIDGE], true)) {
        $mode = FLUENTOR_RUNTIME_MODE_FLUENTOR;
    }

    update_option(FLUENTOR_RUNTIME_MODE_OPTION, $mode, false);
}

/**
 * Return whether Polylang bridge mode is active.
 *
 * @return bool
 */
function fluentor_is_polylang_bridge_mode()
{
    return fluentor_get_runtime_mode() === FLUENTOR_RUNTIME_MODE_POLYLANG_BRIDGE && fluentor_is_polylang_available();
}

/**
 * Return the configured language routing mode.
 *
 * 'auto'       Route only when more than one language is enabled (default).
 * 'routing'    Always route languages in URLs, even with a single language.
 * 'tools_only' Never route. Translation tools keep working.
 *
 * A single-language site has nothing to route, and running the redirect/URL
 * machinery with one language can only misroute requests, so 'auto' disables it.
 *
 * @return string 'auto'|'routing'|'tools_only'
 */
function fluentor_get_translation_tools_only_mode()
{
    $raw = get_option(FLUENTOR_MULTILINGUAL_OPTION, []);
    $mode = is_array($raw) && isset($raw['translation_tools_only']) ? sanitize_key((string) $raw['translation_tools_only']) : 'auto';

    return in_array($mode, ['auto', 'routing', 'tools_only'], true) ? $mode : 'auto';
}


/**
 * Return whether Fluentor should route languages in URLs.
 *
 * False when Polylang owns the URLs (bridge mode) and when routing is disabled by
 * the language routing mode.
 *
 * @return bool
 */
function fluentor_should_route_languages()
{
    if (fluentor_is_polylang_bridge_mode()) {
        return false;
    }

    $mode = fluentor_get_translation_tools_only_mode();
    if ($mode === 'tools_only') {
        return false;
    }
    if ($mode === 'routing') {
        return true;
    }

    // 'auto': route as soon as a second language exists.
    $language_count = function_exists('fluentor_get_languages') ? count(fluentor_get_languages()) : 1;

    return $language_count >= 2;
}


/**
 * Return whether Fluentor should run its native frontend multilingual runtime.
 *
 * Translation Files, the override textdomain loader and AI translation are NOT
 * gated by this: they keep working in every mode.
 *
 * @return bool
 */
function fluentor_is_native_multilingual_runtime_enabled()
{
    return fluentor_should_route_languages();
}

/**
 * Return Polylang languages normalized to Fluentor's internal shape.
 *
 * @return array<string,array>
 */
function fluentor_get_polylang_languages_indexed()
{
    if (!fluentor_is_polylang_available()) {
        return [];
    }

    $slugs = array_values((array) pll_languages_list([
        'hide_empty' => 0,
        'fields' => 'slug',
    ]));
    $names = array_values((array) pll_languages_list([
        'hide_empty' => 0,
        'fields' => 'name',
    ]));
    $locales = array_values((array) pll_languages_list([
        'hide_empty' => 0,
        'fields' => 'locale',
    ]));
    $default_language = sanitize_key((string) pll_default_language('slug'));

    $languages = [];
    foreach ($slugs as $index => $slug) {
        $slug = strtolower(sanitize_key((string) $slug));
        if ($slug === '') {
            continue;
        }

        $locale = isset($locales[$index]) ? sanitize_text_field((string) $locales[$index]) : $slug;
        $languages[$slug] = [
            'code' => $slug,
            'name' => isset($names[$index]) && $names[$index] !== '' ? sanitize_text_field((string) $names[$index]) : strtoupper($slug),
            'locale' => $locale,
            'domain' => '',
            'flag' => function_exists('fluentor_guess_language_flag') ? fluentor_guess_language_flag($slug, $locale) : $slug,
            'order' => $slug === $default_language ? -1 : $index,
            'is_rtl' => 0,
            'locale_fallback' => '',
        ];
    }

    return $languages;
}

/**
 * Return Polylang-managed post types.
 *
 * @return array
 */
function fluentor_get_polylang_post_types()
{
    if (!fluentor_is_polylang_available() || !function_exists('pll_is_translated_post_type')) {
        return [];
    }

    $post_types = [];
    foreach (get_post_types(['show_ui' => true], 'names') as $post_type) {
        if ($post_type === 'attachment') {
            continue;
        }

        if (pll_is_translated_post_type($post_type)) {
            $post_types[] = sanitize_key((string) $post_type);
        }
    }

    if (post_type_exists('elementor_library') && pll_is_translated_post_type('elementor_library')) {
        $post_types[] = 'elementor_library';
    }

    return array_values(array_unique($post_types));
}

/**
 * Return Polylang-managed taxonomies.
 *
 * @return array
 */
function fluentor_get_polylang_taxonomies()
{
    if (!fluentor_is_polylang_available() || !function_exists('pll_is_translated_taxonomy')) {
        return [];
    }

    $taxonomies = [];
    foreach (get_taxonomies(['public' => true], 'names') as $taxonomy) {
        if (pll_is_translated_taxonomy($taxonomy)) {
            $taxonomies[] = sanitize_key((string) $taxonomy);
        }
    }

    return array_values(array_unique($taxonomies));
}

/**
 * Return a Fluentor settings override sourced from Polylang.
 *
 * @return array
 */
function fluentor_get_polylang_settings_override()
{
    if (!fluentor_is_polylang_bridge_mode()) {
        return [];
    }

    $languages = array_values(fluentor_get_polylang_languages_indexed());
    $default_language = fluentor_is_polylang_available() ? sanitize_key((string) pll_default_language('slug')) : '';

    return [
        'languages' => $languages,
        'default_language' => $default_language !== '' ? $default_language : (isset($languages[0]['code']) ? $languages[0]['code'] : 'en'),
        'enabled_post_types' => fluentor_get_polylang_post_types(),
        'enabled_taxonomies' => fluentor_get_polylang_taxonomies(),
    ];
}

/**
 * Return one post's language from Polylang.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function fluentor_get_polylang_post_language($post_id)
{
    if (!fluentor_is_polylang_available()) {
        return '';
    }

    return sanitize_key((string) pll_get_post_language((int) $post_id, 'slug'));
}

/**
 * Return one term's language from Polylang.
 *
 * @param int $term_id Term ID.
 * @return string
 */
function fluentor_get_polylang_term_language($term_id)
{
    if (!fluentor_is_polylang_available()) {
        return '';
    }

    return sanitize_key((string) pll_get_term_language((int) $term_id, 'slug'));
}

/**
 * Return Polylang translations for a post.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function fluentor_get_polylang_post_translations($post_id)
{
    if (!fluentor_is_polylang_available()) {
        return [];
    }

    $translations = pll_get_post_translations((int) $post_id);
    if (!is_array($translations)) {
        return [];
    }

    $normalized = [];
    foreach ($translations as $language_code => $translation_post_id) {
        $language_code = sanitize_key((string) $language_code);
        $translation_post_id = (int) $translation_post_id;
        if ($language_code === '' || $translation_post_id <= 0) {
            continue;
        }

        $normalized[$language_code] = $translation_post_id;
    }

    return $normalized;
}

/**
 * Return Polylang translations for a term.
 *
 * @param int $term_id Term ID.
 * @return array
 */
function fluentor_get_polylang_term_translations($term_id)
{
    if (!fluentor_is_polylang_available()) {
        return [];
    }

    $translations = pll_get_term_translations((int) $term_id);
    if (!is_array($translations)) {
        return [];
    }

    $normalized = [];
    foreach ($translations as $language_code => $translation_term_id) {
        $language_code = sanitize_key((string) $language_code);
        $translation_term_id = (int) $translation_term_id;
        if ($language_code === '' || $translation_term_id <= 0) {
            continue;
        }

        $normalized[$language_code] = $translation_term_id;
    }

    return $normalized;
}

/**
 * Return whether Fluentor already has a recorded Polylang migration.
 *
 * @return bool
 */
function fluentor_has_completed_polylang_migration()
{
    $status = get_option(FLUENTOR_POLYLANG_MIGRATION_STATUS_OPTION, []);
    return is_array($status) && !empty($status['completed_at']);
}

/**
 * Return the last stored Polylang migration status payload.
 *
 * @return array
 */
function fluentor_get_polylang_migration_status()
{
    $status = get_option(FLUENTOR_POLYLANG_MIGRATION_STATUS_OPTION, []);
    return is_array($status) ? $status : [];
}

/**
 * Return a plugin basename for the active Polylang install when discoverable.
 *
 * @return string
 */
function fluentor_get_polylang_plugin_basename()
{
    foreach ((array) get_option('active_plugins', []) as $plugin_basename) {
        $plugin_basename = (string) $plugin_basename;
        if (strpos($plugin_basename, 'polylang/') === 0 || strpos($plugin_basename, 'polylang-pro/') === 0) {
            return $plugin_basename;
        }
    }

    return '';
}

/**
 * Return a Polylang migration audit summary.
 *
 * @return array
 */
function fluentor_get_polylang_translation_audit()
{
    $audit = [
        'detected' => fluentor_is_polylang_available(),
        'languages' => array_values(fluentor_get_polylang_languages_indexed()),
        'default_language' => fluentor_is_polylang_available() ? sanitize_key((string) pll_default_language('slug')) : '',
        'post_types' => [],
        'taxonomies' => [],
        'totals' => [
            'posts' => 0,
            'posts_with_language' => 0,
            'post_translation_groups' => 0,
            'terms' => 0,
            'terms_with_language' => 0,
            'term_translation_groups' => 0,
        ],
    ];

    if (!$audit['detected']) {
        return $audit;
    }

    $post_group_keys = [];
    foreach (fluentor_get_polylang_post_types() as $post_type) {
        $post_ids = get_posts([
            'post_type' => $post_type,
            'post_status' => ['publish', 'draft', 'private', 'pending', 'future'],
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Required to bypass language filters when enumerating cross-language posts.
        ]);

        $with_language = 0;
        foreach ($post_ids as $post_id) {
            $language = fluentor_get_polylang_post_language((int) $post_id);
            if ($language !== '') {
                $with_language++;
            }

            $translations = fluentor_get_polylang_post_translations((int) $post_id);
            if (count($translations) > 1) {
                asort($translations);
                $post_group_keys[md5(wp_json_encode($translations))] = true;
            }
        }

        $audit['post_types'][$post_type] = [
            'count' => count($post_ids),
            'with_language' => $with_language,
        ];
        $audit['totals']['posts'] += count($post_ids);
        $audit['totals']['posts_with_language'] += $with_language;
    }

    $term_group_keys = [];
    foreach (fluentor_get_polylang_taxonomies() as $taxonomy) {
        $term_ids = get_terms([
            'taxonomy' => $taxonomy,
            'hide_empty' => false,
            'fields' => 'ids',
        ]);
        $term_ids = !is_wp_error($term_ids) ? array_map('intval', (array) $term_ids) : [];

        $with_language = 0;
        foreach ($term_ids as $term_id) {
            $language = fluentor_get_polylang_term_language($term_id);
            if ($language !== '') {
                $with_language++;
            }

            $translations = fluentor_get_polylang_term_translations($term_id);
            if (count($translations) > 1) {
                asort($translations);
                $term_group_keys[md5(wp_json_encode($translations))] = true;
            }
        }

        $audit['taxonomies'][$taxonomy] = [
            'count' => count($term_ids),
            'with_language' => $with_language,
        ];
        $audit['totals']['terms'] += count($term_ids);
        $audit['totals']['terms_with_language'] += $with_language;
    }

    $audit['totals']['post_translation_groups'] = count($post_group_keys);
    $audit['totals']['term_translation_groups'] = count($term_group_keys);

    return $audit;
}

/**
 * Build Fluentor settings from the current Polylang configuration.
 *
 * @return array
 */
function fluentor_prepare_polylang_settings_for_migration()
{
    $settings = function_exists('fluentor_get_multilingual_settings') ? fluentor_get_multilingual_settings() : [];
    $override = fluentor_get_polylang_settings_override();

    if (!empty($override['languages'])) {
        $settings['languages'] = $override['languages'];
    }

    if (!empty($override['default_language'])) {
        $settings['default_language'] = $override['default_language'];
    }

    if (!empty($override['enabled_post_types'])) {
        $settings['enabled_post_types'] = $override['enabled_post_types'];
    }

    if (!empty($override['enabled_taxonomies'])) {
        $settings['enabled_taxonomies'] = $override['enabled_taxonomies'];
    }

    return $settings;
}

/**
 * Copy Polylang post language/translation relationships into Fluentor metadata.
 *
 * @return array
 */
function fluentor_copy_polylang_post_data()
{
    $stats = [
        'posts_migrated' => 0,
        'post_translation_groups_migrated' => 0,
    ];

    $group_ids = [];
    foreach (fluentor_get_polylang_post_types() as $post_type) {
        $post_ids = get_posts([
            'post_type' => $post_type,
            'post_status' => ['publish', 'draft', 'private', 'pending', 'future'],
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Required to bypass language filters when enumerating cross-language posts.
        ]);

        foreach ($post_ids as $post_id) {
            $post_id = (int) $post_id;
            $language = fluentor_get_polylang_post_language($post_id);
            if ($language !== '') {
                update_post_meta($post_id, FLUENTOR_POST_LANGUAGE_META, $language);
                $stats['posts_migrated']++;
            }

            $translations = fluentor_get_polylang_post_translations($post_id);
            if (count($translations) <= 1) {
                continue;
            }

            asort($translations);
            $group_key = md5(wp_json_encode($translations));
            if (!isset($group_ids[$group_key])) {
                $group_ids[$group_key] = wp_generate_uuid4();
            }

            foreach ($translations as $translation_post_id) {
                update_post_meta((int) $translation_post_id, FLUENTOR_POST_TRANSLATION_GROUP_META, $group_ids[$group_key]);
            }
        }
    }

    $stats['post_translation_groups_migrated'] = count($group_ids);
    return $stats;
}

/**
 * Copy Polylang term language/translation relationships into Fluentor metadata.
 *
 * @return array
 */
function fluentor_copy_polylang_term_data()
{
    $stats = [
        'terms_migrated' => 0,
        'term_translation_groups_migrated' => 0,
    ];

    $group_ids = [];
    foreach (fluentor_get_polylang_taxonomies() as $taxonomy) {
        $term_ids = get_terms([
            'taxonomy' => $taxonomy,
            'hide_empty' => false,
            'fields' => 'ids',
        ]);
        $term_ids = !is_wp_error($term_ids) ? array_map('intval', (array) $term_ids) : [];

        foreach ($term_ids as $term_id) {
            $language = fluentor_get_polylang_term_language($term_id);
            if ($language !== '') {
                update_term_meta($term_id, FLUENTOR_TERM_LANGUAGE_META, $language);
                $stats['terms_migrated']++;
            }

            $translations = fluentor_get_polylang_term_translations($term_id);
            if (count($translations) <= 1) {
                continue;
            }

            asort($translations);
            $group_key = md5(wp_json_encode($translations));
            if (!isset($group_ids[$group_key])) {
                $group_ids[$group_key] = wp_generate_uuid4();
            }

            foreach ($translations as $translation_term_id) {
                update_term_meta((int) $translation_term_id, FLUENTOR_TERM_TRANSLATION_GROUP_META, $group_ids[$group_key]);
            }
        }
    }

    $stats['term_translation_groups_migrated'] = count($group_ids);
    return $stats;
}

/**
 * Run the one-way Polylang to Fluentor metadata migration.
 *
 * @return array|WP_Error
 */
function fluentor_run_polylang_migration()
{
    if (!fluentor_is_polylang_available()) {
        return new WP_Error('fluentor_polylang_missing', __('Polylang was not detected, so there is nothing to migrate.', 'fluentor'));
    }

    $audit = fluentor_get_polylang_translation_audit();
    $settings = fluentor_prepare_polylang_settings_for_migration();
    $previous_settings = get_option(FLUENTOR_MULTILINGUAL_OPTION, []);

    update_option(FLUENTOR_POLYLANG_MIGRATION_BACKUP_OPTION, [
        'created_at' => current_time('mysql'),
        'runtime_mode' => fluentor_get_runtime_mode(),
        'previous_settings' => is_array($previous_settings) ? $previous_settings : [],
        'audit' => $audit,
    ], false);

    if (function_exists('fluentor_save_multilingual_settings')) {
        fluentor_save_multilingual_settings($settings);
    } else {
        update_option(FLUENTOR_MULTILINGUAL_OPTION, $settings, false);
        if (function_exists('fluentor_reset_multilingual_settings_cache')) {
            fluentor_reset_multilingual_settings_cache();
        }
    }

    $post_stats = fluentor_copy_polylang_post_data();
    $term_stats = fluentor_copy_polylang_term_data();
    delete_option('fluentor_show_setup_wizard');

    $result = [
        'completed_at' => current_time('mysql'),
        'runtime_mode' => fluentor_get_runtime_mode(),
        'audit' => $audit,
        'post_stats' => $post_stats,
        'term_stats' => $term_stats,
        'suggest_deactivate_polylang' => true,
        'polylang_plugin_basename' => fluentor_get_polylang_plugin_basename(),
    ];

    update_option(FLUENTOR_POLYLANG_MIGRATION_STATUS_OPTION, $result, false);

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Completed Polylang bridge migration into Fluentor metadata.', 'INFO', $result);
    }

    flush_rewrite_rules();

    return $result;
}
