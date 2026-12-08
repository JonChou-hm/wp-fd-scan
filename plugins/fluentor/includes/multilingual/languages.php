<?php

/**
 * Multilingual — Multilingual settings, language catalog, and flag helpers
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return the multilingual settings with safe defaults.
 *
 * Results are cached for the current request to avoid re-reading and
 * re-normalizing the option dozens of times per page load. Use
 * fluentor_reset_multilingual_settings_cache() after any direct write to
 * FLUENTOR_MULTILINGUAL_OPTION.
 *
 * @return array
 */
function fluentor_get_multilingual_settings()
{
    global $fluentor_multilingual_settings_cache;

    if (is_array($fluentor_multilingual_settings_cache)) {
        return $fluentor_multilingual_settings_cache;
    }

    // Fresh installs (no stored option) seed the wizard with the site's own
    // WordPress language (get_locale()), falling back to English when the site
    // locale cannot be mapped.
    $site_language = fluentor_get_site_locale_language();
    $site_language = $site_language ?: [
        'code' => 'en',
        'name' => 'English',
        'locale' => 'en_US',
        'domain' => '',
        'flag' => 'us',
    ];
    $defaults = [
        'languages' => [
            [
                'code' => $site_language['code'],
                'name' => $site_language['name'],
                'locale' => $site_language['locale'],
                'domain' => '',
                'flag' => isset($site_language['flag']) ? $site_language['flag'] : $site_language['code'],
                'order' => 0,
                'is_rtl' => 0,
                'locale_fallback' => '',
            ],
        ],
        'default_language' => $site_language['code'],
        'url_mode' => 'directory',
        'hide_default_language' => 1,
        'remove_language_base' => 1,
        'front_page_uses_language_code' => 1,
        'detect_browser_language' => 0,
        // Language routing mode: 'auto' (route only with 2+ languages),
        // 'routing' (always) or 'tools_only' (never). See
        // fluentor_get_translation_tools_only_mode().
        'translation_tools_only' => 'auto',
        'hreflang_x_default_url' => '',
        'language_switcher_browser_debug' => 0,
        'enable_media_translations' => 1,
        'duplicate_media_on_upload' => 0,
        'share_slugs' => 1,
        'translate_slugs' => 1,
        'enabled_post_types' => ['page', 'post'],
        'enabled_taxonomies' => ['category', 'post_tag'],
        'provider' => 'deepl',
        'provider_keys' => function_exists('fluentor_get_default_provider_keys') ? fluentor_get_default_provider_keys() : ['openai' => '', 'deepl' => '', 'gemini' => ''],
        'provider_model' => function_exists('fluentor_get_default_provider_models') ? fluentor_get_default_provider_models() : ['openai' => 'gpt-5-mini', 'deepl' => '', 'gemini' => 'gemini-2.5-flash'],
        'custom_system_prompt' => '',
        'no_translate_terms' => '',
        'glossary_entries' => '',
    ];

    $settings = get_option(FLUENTOR_MULTILINGUAL_OPTION, []);
    $settings = wp_parse_args(is_array($settings) ? $settings : [], $defaults);
    $settings['provider_keys'] = wp_parse_args(is_array($settings['provider_keys']) ? $settings['provider_keys'] : [], $defaults['provider_keys']);
    $settings['provider_model'] = wp_parse_args(is_array($settings['provider_model']) ? $settings['provider_model'] : [], $defaults['provider_model']);
    if (function_exists('fluentor_get_registered_translation_providers')) {
        foreach (fluentor_get_registered_translation_providers() as $provider_id => $provider_entry) {
            if (!empty($provider_entry['models']) && function_exists('fluentor_resolve_provider_model')) {
                $settings['provider_model'][$provider_id] = fluentor_resolve_provider_model($provider_id, $settings['provider_model'][$provider_id]);
            }
        }
    }
    $settings['languages'] = fluentor_normalize_languages(isset($settings['languages']) ? $settings['languages'] : []);
    $indexed_languages = [];
    foreach ($settings['languages'] as $language) {
        $indexed_languages[$language['code']] = true;
    }
    $settings['default_language'] = isset($indexed_languages[$settings['default_language']]) ? $settings['default_language'] : $settings['languages'][0]['code'];
    $settings['enabled_post_types'] = array_values(array_filter(array_map('sanitize_key', (array) $settings['enabled_post_types'])));
    $settings['enabled_taxonomies'] = array_values(array_filter(array_map('sanitize_key', (array) $settings['enabled_taxonomies'])));

    if (function_exists('fluentor_get_polylang_settings_override')) {
        $bridge_override = fluentor_get_polylang_settings_override();
        if (!empty($bridge_override['languages'])) {
            $settings['languages'] = fluentor_normalize_languages($bridge_override['languages']);
        }
        if (!empty($bridge_override['default_language'])) {
            $settings['default_language'] = sanitize_key((string) $bridge_override['default_language']);
        }
        if (!empty($bridge_override['enabled_post_types'])) {
            $settings['enabled_post_types'] = array_values(array_unique(array_map('sanitize_key', (array) $bridge_override['enabled_post_types'])));
        }
        if (!empty($bridge_override['enabled_taxonomies'])) {
            $settings['enabled_taxonomies'] = array_values(array_unique(array_map('sanitize_key', (array) $bridge_override['enabled_taxonomies'])));
        }
    }

    $fluentor_multilingual_settings_cache = $settings;
    return $settings;
}


/**
 * Invalidate the per-request multilingual settings cache.
 *
 * Call after any direct write to FLUENTOR_MULTILINGUAL_OPTION so subsequent
 * reads in the same request observe the new value.
 *
 * @return void
 */
function fluentor_reset_multilingual_settings_cache()
{
    global $fluentor_multilingual_settings_cache;
    $fluentor_multilingual_settings_cache = null;
}


/**
 * Resolve the WordPress site's own language as a Fluentor language row.
 *
 * Reads get_locale() (e.g. 'bg_BG' for a Bulgarian site) and maps it to a
 * language row used to seed a fresh install, so the setup wizard's first step
 * starts with the site's configured language instead of hard-coded English.
 *
 * The display name is resolved from the static translation locale catalog
 * (fluentor_get_available_translation_locales()) rather than
 * fluentor_get_locale_display_name(), which would recurse back into
 * fluentor_get_multilingual_settings() through fluentor_get_languages().
 *
 * @return array|null Language row (code/name/locale/domain/flag), or null when
 *                    no usable locale is available.
 */
function fluentor_get_site_locale_language()
{
    $locale = function_exists('get_locale') ? get_locale() : '';
    if (!is_string($locale) || $locale === '') {
        return null;
    }

    $locale = str_replace('-', '_', $locale);
    $parts = explode('_', $locale);
    $code = strtolower(sanitize_key($parts[0]));
    if ($code === '') {
        return null;
    }

    $name = '';
    if (function_exists('fluentor_resolve_locale_display_name')) {
        $name = fluentor_resolve_locale_display_name($locale, $code);
    }
    if ($name === '') {
        $name = $code;
    }

    return [
        'code' => $code,
        'name' => $name,
        'locale' => $locale,
        'domain' => '',
        'flag' => function_exists('fluentor_guess_language_flag') ? fluentor_guess_language_flag($code, $locale) : '',
    ];
}


/**
 * Resolve a human-readable display name for a language row.
 *
 * Returns the stored name when it is a real name; if the stored name is empty
 * or is just the bare language code (e.g. "bg"), resolves the proper name from
 * the static translation-locale catalog so list tables and selectors never show
 * a bare code. Uses the static catalog (no settings recursion).
 *
 * @param array $language Language row (code/name/locale).
 * @return string
 */
function fluentor_get_language_display_name(array $language)
{
    $code = isset($language['code']) ? (string) $language['code'] : '';
    $name = isset($language['name']) ? trim((string) $language['name']) : '';

    if ($name !== '' && strcasecmp($name, $code) !== 0) {
        return $name;
    }

    $locale = isset($language['locale']) && $language['locale'] !== '' ? (string) $language['locale'] : $code;
    $resolved = function_exists('fluentor_resolve_locale_display_name') ? fluentor_resolve_locale_display_name($locale, $code) : '';
    if ($resolved !== '') {
        return $resolved;
    }

    return $name !== '' ? $name : strtoupper($code);
}


/**
 * Sanitize a language code while preserving its case.
 *
 * Language codes follow BCP 47 / hreflang conventions (e.g. "en-CA", "en-GB"),
 * so regional variants keep an uppercase region subtag. Only safe characters
 * are kept; the value is NOT lowercased (unlike sanitize_key()).
 *
 * @param string $code Raw language code.
 * @return string
 */
function fluentor_sanitize_language_code($code)
{
    return preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $code);
}


/**
 * Resolve a language code to its canonical (stored) form.
 *
 * Accepts any casing (en-ca / en-CA) and returns the canonical stored code, or
 * the input unchanged when the language does not exist.
 *
 * @param string $language_code Code to resolve.
 * @return string
 */
function fluentor_resolve_language_code($language_code)
{
    $language_code = fluentor_sanitize_language_code((string) $language_code);
    if ($language_code === '' || !fluentor_language_exists($language_code)) {
        return $language_code;
    }

    $language = fluentor_get_language($language_code);
    return $language ? $language['code'] : $language_code;
}


/**
 * Resolve a human-readable language name from the translation-locale catalog.
 *
 * The catalog is an ordered list of rows (code/name/native/country). Tries an
 * exact locale match first, then the bare language code, then any catalog row
 * whose code starts with the language code (e.g. code "bg" matches "bg_BG"),
 * so both fully-qualified and bare stored locales resolve to a real name
 * instead of leaking a bare code like "bg" into the UI.
 *
 * @param string $locale Stored locale (may be a bare code).
 * @param string $code   Language code.
 * @return string
 */
function fluentor_resolve_locale_display_name($locale, $code)
{
    $locale = strtolower(sanitize_key((string) $locale));
    $code = strtolower(sanitize_key((string) $code));

    if (!function_exists('fluentor_get_available_translation_locales')) {
        return '';
    }

    $catalog = fluentor_get_available_translation_locales();
    $prefix_matches = [];
    foreach ($catalog as $entry) {
        if (!is_array($entry) || empty($entry['code'])) {
            continue;
        }
        $entry_code = strtolower((string) $entry['code']);
        $entry_name = isset($entry['name']) && is_string($entry['name']) && $entry['name'] !== '' ? $entry['name'] : '';
        if ($entry_name === '') {
            continue;
        }

        if ($entry_code === $locale || ($code !== '' && $entry_code === $code)) {
            return $entry_name;
        }
        if ($code !== '' && strpos($entry_code, $code . '_') === 0) {
            $prefix_matches[] = $entry_name;
        }
    }

    return $prefix_matches ? $prefix_matches[0] : '';
}


/**
 * Migrate existing saved settings to hide the default language once.
 *
 * @return void
 */
function fluentor_maybe_migrate_hide_default_language_setting()
{
    if (get_option(FLUENTOR_HIDE_DEFAULT_LANGUAGE_MIGRATION_OPTION, 0)) {
        return;
    }

    $settings = get_option(FLUENTOR_MULTILINGUAL_OPTION, null);
    if (!is_array($settings)) {
        return;
    }

    $previous_value = array_key_exists('hide_default_language', $settings)
        ? (int) !empty($settings['hide_default_language'])
        : null;
    $new_value = $previous_value;

    if ($previous_value !== 1) {
        $settings['hide_default_language'] = 1;
        $new_value = 1;
        update_option(FLUENTOR_MULTILINGUAL_OPTION, $settings, false);
        fluentor_reset_multilingual_settings_cache();
    }

    update_option(FLUENTOR_HIDE_DEFAULT_LANGUAGE_MIGRATION_OPTION, 1, false);

    if (function_exists('fluentor_add_debug_log')) {
        $effective_settings = wp_parse_args(is_array($settings) ? $settings : [], [
            'default_language' => 'en',
            'url_mode' => 'directory',
        ]);

        fluentor_add_debug_log('Hide default language migration completed.', 'INFO', [
            'previous_value' => $previous_value,
            'new_value' => $new_value,
            'default_language' => isset($effective_settings['default_language']) ? sanitize_key($effective_settings['default_language']) : 'en',
            'url_mode' => isset($effective_settings['url_mode']) ? sanitize_key($effective_settings['url_mode']) : 'directory',
        ]);
    }
}


/**
 * Normalize configured languages.
 *
 * @param array $languages Raw language rows.
 * @return array
 */
function fluentor_normalize_languages(array $languages)
{
    $normalized = [];

    foreach ($languages as $language) {
        if (!is_array($language)) {
            continue;
        }

        $code = isset($language['code']) ? fluentor_sanitize_language_code($language['code']) : '';
        if ($code === '') {
            continue;
        }

        // Keyed case-insensitively so mixed-case input (en-ca vs en-CA) dedupes
        // to a single language while preserving the canonical code.
        $normalized[strtolower($code)] = [
            'code' => $code,
            'name' => isset($language['name']) && $language['name'] !== '' ? sanitize_text_field($language['name']) : strtoupper($code),
            'locale' => isset($language['locale']) && $language['locale'] !== '' ? sanitize_text_field($language['locale']) : $code,
            'domain' => isset($language['domain']) ? sanitize_text_field($language['domain']) : '',
            'flag' => isset($language['flag']) && $language['flag'] !== '' ? strtolower(sanitize_key($language['flag'])) : fluentor_guess_language_flag($code, isset($language['locale']) ? (string) $language['locale'] : ''),
            'flag_image' => isset($language['flag_image']) && $language['flag_image'] !== '' ? esc_url_raw((string) $language['flag_image']) : '',
            'order' => isset($language['order']) ? (int) $language['order'] : count($normalized),
            'is_rtl' => !empty($language['is_rtl']) ? 1 : 0,
            'locale_fallback' => isset($language['locale_fallback']) ? sanitize_text_field($language['locale_fallback']) : '',
        ];
    }

    if (empty($normalized)) {
        // Safety net when no languages are passed in: seed with the site's own
        // WordPress language instead of hard-coded English.
        $fallback_language = fluentor_get_site_locale_language();
        $fallback_language = $fallback_language ?: [
            'code' => 'en',
            'name' => 'English',
            'locale' => 'en_US',
            'domain' => '',
            'flag' => 'us',
        ];
        $normalized[$fallback_language['code']] = [
            'code' => $fallback_language['code'],
            'name' => $fallback_language['name'],
            'locale' => $fallback_language['locale'],
            'domain' => '',
            'flag' => isset($fallback_language['flag']) ? $fallback_language['flag'] : $fallback_language['code'],
            'flag_image' => '',
            'order' => 0,
            'is_rtl' => 0,
            'locale_fallback' => '',
        ];
    }
    uasort($normalized, static function ($left, $right) {
        $order_compare = ((int) $left['order']) <=> ((int) $right['order']);
        if ($order_compare !== 0) {
            return $order_compare;
        }

        return strcasecmp((string) $left['name'], (string) $right['name']);
    });

    return array_values($normalized);
}


/**
 * Return configured languages keyed by code.
 *
 * @return array
 */
function fluentor_get_languages_indexed()
{
    $indexed = [];
    foreach (fluentor_get_multilingual_settings()['languages'] as $language) {
        // Keyed case-insensitively so lookups work for any case (en-CA or en-ca).
        $indexed[strtolower((string) $language['code'])] = $language;
    }

    return $indexed;
}


/**
 * Return all language rows.
 *
 * @return array
 */
function fluentor_get_languages()
{
    return array_values(fluentor_get_languages_indexed());
}


/**
 * Return language codes in their canonical (stored) form.
 *
 * @return array
 */
function fluentor_get_language_codes()
{
    $codes = [];
    foreach (fluentor_get_multilingual_settings()['languages'] as $language) {
        $codes[] = (string) $language['code'];
    }

    return $codes;
}


/**
 * Check if a language exists.
 *
 * @param string $language_code Code.
 * @return bool
 */
function fluentor_language_exists($language_code)
{
    $language_code = strtolower(sanitize_key((string) $language_code));
    return isset(fluentor_get_languages_indexed()[$language_code]);
}


/**
 * Return one language row.
 *
 * @param string $language_code Code.
 * @return array|null
 */
function fluentor_get_language($language_code)
{
    $language_code = strtolower(sanitize_key((string) $language_code));
    $languages = fluentor_get_languages_indexed();
    return isset($languages[$language_code]) ? $languages[$language_code] : null;
}


/**
 * Guess a flag code from the language code and locale.
 *
 * @param string $language_code Language code.
 * @param string $locale Locale.
 * @return string
 */
function fluentor_guess_language_flag($language_code, $locale = '')
{
    $language_code = strtolower(sanitize_key((string) $language_code));
    $locale = strtoupper((string) $locale);

    if (preg_match('/[_-]([A-Z]{2})$/', $locale, $matches)) {
        return strtolower($matches[1]);
    }

    $fallbacks = [
        'en' => 'us',
        'bg' => 'bg',
        'de' => 'de',
        'fr' => 'fr',
        'es' => 'es',
        'it' => 'it',
        'pt' => 'pt',
        'nl' => 'nl',
        'pl' => 'pl',
        'ro' => 'ro',
        'el' => 'gr',
        'cs' => 'cz',
        'da' => 'dk',
        'sv' => 'se',
        'fi' => 'fi',
        'no' => 'no',
        'uk' => 'ua',
        'ru' => 'ru',
        'tr' => 'tr',
        'ja' => 'jp',
        'zh' => 'cn',
        'ko' => 'kr',
        'ar' => 'sa',
    ];

    return isset($fallbacks[$language_code]) ? $fallbacks[$language_code] : $language_code;
}


/**
 * Return a curated list of selectable flags.
 *
 * @return array
 */
function fluentor_get_available_flags()
{
    return [
        '' => __('None', 'fluentor'),
        'us' => 'United States',
        'gb' => 'United Kingdom',
        'bg' => 'Bulgaria',
        'de' => 'Germany',
        'fr' => 'France',
        'es' => 'Spain',
        'it' => 'Italy',
        'pt' => 'Portugal',
        'br' => 'Brazil',
        'nl' => 'Netherlands',
        'be' => 'Belgium',
        'ro' => 'Romania',
        'pl' => 'Poland',
        'cz' => 'Czech Republic',
        'sk' => 'Slovakia',
        'hu' => 'Hungary',
        'hr' => 'Croatia',
        'rs' => 'Serbia',
        'si' => 'Slovenia',
        'gr' => 'Greece',
        'tr' => 'Turkey',
        'ua' => 'Ukraine',
        'ru' => 'Russia',
        'se' => 'Sweden',
        'no' => 'Norway',
        'dk' => 'Denmark',
        'fi' => 'Finland',
        'ch' => 'Switzerland',
        'at' => 'Austria',
        'ie' => 'Ireland',
        'ca' => 'Canada',
        'au' => 'Australia',
        'mx' => 'Mexico',
        'ar' => 'Argentina',
        'jp' => 'Japan',
        'cn' => 'China',
        'tw' => 'Taiwan',
        'kr' => 'South Korea',
        'in' => 'India',
        'sa' => 'Saudi Arabia',
    ];
}


/**
 * Allow SVG uploads for admin-managed language flag assets.
 *
 * @param array $mimes Upload mime types.
 * @return array
 */
function fluentor_allow_svg_flag_uploads($mimes)
{
    if (!is_admin() || !current_user_can('manage_options')) {
        return $mimes;
    }

    $mimes['svg'] = 'image/svg+xml';
    return $mimes;
}
add_filter('upload_mimes', 'fluentor_allow_svg_flag_uploads');



/**
 * Render a flag code as an emoji flag.
 *
 * @param string $flag_code Flag code.
 * @return string
 */
function fluentor_get_flag_emoji($flag_code)
{
    $flag_code = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $flag_code));
    if (strlen($flag_code) !== 2) {
        return '';
    }

    $emoji = '';
    foreach (str_split($flag_code) as $letter) {
        $emoji .= function_exists('mb_chr') ? mb_chr(127397 + ord($letter), 'UTF-8') : '';
    }

    return $emoji;
}


/**
 * Return a language post count.
 *
 * @param string $language_code Language code.
 * @return int
 */
function fluentor_get_language_post_count($language_code)
{
    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode() && function_exists('pll_count_posts')) {
        return (int) pll_count_posts(sanitize_key((string) $language_code), [
            'post_type' => fluentor_get_multilingual_post_types(),
        ]);
    }

    $query = new WP_Query([
        'post_type' => fluentor_get_multilingual_post_types(),
        'post_status' => ['publish', 'draft', 'private', 'pending', 'future'],
        'posts_per_page' => 1,
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Counting posts by language meta; an index-friendly equivalent is not available for this lookup.
        'meta_key' => FLUENTOR_POST_LANGUAGE_META,
        'meta_value' => sanitize_key($language_code),
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        'fields' => 'ids',
        'no_found_rows' => false,
    ]);

    return (int) $query->found_posts;
}


/**
 * Return the configured default language.
 *
 * @return string
 */
function fluentor_get_default_language()
{
    return fluentor_get_multilingual_settings()['default_language'];
}
