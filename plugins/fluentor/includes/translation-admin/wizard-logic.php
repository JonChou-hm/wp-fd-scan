<?php

/**
 * Setup wizard data model, defaults, and language assignment
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return wizard steps.
 *
 * @return array
 */
function fluentor_get_setup_wizard_steps()
{
    return [
        1 => __('Languages', 'fluentor'),
        2 => __('Web address settings', 'fluentor'),
        3 => __('Media', 'fluentor'),
        4 => __('Content types', 'fluentor'),
        5 => __('Existing Content', 'fluentor'),
        6 => __('AI Translation', 'fluentor'),
    ];
}


/**
 * Return a catalog of selectable languages for the setup wizard and the
 * Multilingual Settings "Add new language" form.
 *
 * Derived from the comprehensive translation-locale catalog so every supported
 * WordPress locale is selectable — including regional variants such as
 * English (UK), Portuguese (Brazil), Spanish (Mexico), and German (Switzerland).
 *
 * @return array
 */
function fluentor_get_setup_wizard_language_catalog()
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }

    $catalog = [];
    if (function_exists('fluentor_get_available_translation_locales')) {
        $groups = [];
        foreach (fluentor_get_available_translation_locales() as $entry) {
            if (!is_array($entry) || empty($entry['code'])) {
                continue;
            }

            $locale = (string) $entry['code'];
            $base = strtolower((string) preg_replace('/[_-].*$/', '', $locale));
            if ($base === '') {
                continue;
            }

            $region = '';
            if (preg_match('/[_-]([A-Za-z]{2,4})$/', $locale, $region_matches)) {
                $region = strtolower($region_matches[1]);
            }

            $groups[$base][] = [
                'locale' => $locale,
                'name' => isset($entry['name']) && $entry['name'] !== '' ? (string) $entry['name'] : $base,
                'flag' => isset($entry['country']) && $entry['country'] !== '' ? strtolower((string) $entry['country']) : fluentor_guess_language_flag($base, $locale),
                'region' => $region,
            ];
        }

        foreach ($groups as $base => $entries) {
            if (count($entries) === 1) {
                $entries[0]['code'] = $base;
                $catalog[] = $entries[0];
                continue;
            }

            // Multiple regional variants (e.g. en_US + en_GB + en_CA): the "plain"
            // locale keeps the base code (en) and every other variant gets a unique
            // code (en-gb, en-ca, ...) so they can all be added side by side
            // instead of overwriting each other.
            $primary = 0;
            foreach ($entries as $index => $row) {
                $expected = strtoupper($base) . '_' . strtoupper($row['flag']);
                if (strtoupper($row['locale']) === $expected || strtolower($row['locale']) === $base) {
                    $primary = $index;
                    break;
                }
            }

            foreach ($entries as $index => $row) {
                $row['code'] = ($index === $primary) ? $base : $base . '-' . strtoupper($row['region'] !== '' ? $row['region'] : 'x');
                $catalog[] = $row;
            }
        }
    }

    if (empty($catalog)) {
        // Fallback essentials when the locale catalog is not loaded.
        $catalog = [
            ['code' => 'bg', 'name' => 'Bulgarian', 'locale' => 'bg_BG', 'flag' => 'bg'],
            ['code' => 'en', 'name' => 'English', 'locale' => 'en_US', 'flag' => 'us'],
            ['code' => 'de', 'name' => 'German', 'locale' => 'de_DE', 'flag' => 'de'],
            ['code' => 'fr', 'name' => 'French', 'locale' => 'fr_FR', 'flag' => 'fr'],
            ['code' => 'es', 'name' => 'Spanish', 'locale' => 'es_ES', 'flag' => 'es'],
            ['code' => 'it', 'name' => 'Italian', 'locale' => 'it_IT', 'flag' => 'it'],
            ['code' => 'pt', 'name' => 'Portuguese', 'locale' => 'pt_PT', 'flag' => 'pt'],
            ['code' => 'pl', 'name' => 'Polish', 'locale' => 'pl_PL', 'flag' => 'pl'],
            ['code' => 'nl', 'name' => 'Dutch', 'locale' => 'nl_NL', 'flag' => 'nl'],
            ['code' => 'el', 'name' => 'Greek', 'locale' => 'el', 'flag' => 'gr'],
            ['code' => 'cs', 'name' => 'Czech', 'locale' => 'cs_CZ', 'flag' => 'cz'],
            ['code' => 'ro', 'name' => 'Romanian', 'locale' => 'ro_RO', 'flag' => 'ro'],
            ['code' => 'ru', 'name' => 'Russian', 'locale' => 'ru_RU', 'flag' => 'ru'],
            ['code' => 'tr', 'name' => 'Turkish', 'locale' => 'tr_TR', 'flag' => 'tr'],
            ['code' => 'uk', 'name' => 'Ukrainian', 'locale' => 'uk', 'flag' => 'ua'],
            ['code' => 'ar', 'name' => 'Arabic', 'locale' => 'ar', 'flag' => 'sa'],
            ['code' => 'zh', 'name' => 'Chinese', 'locale' => 'zh_CN', 'flag' => 'cn'],
        ];
    }

    usort($catalog, static function ($left, $right) {
        return strcasecmp((string) $left['name'], (string) $right['name']);
    });

    return $catalog;
}


/**
 * Build wizard-friendly language rows from selected language items.
 *
 * @param array $posted_settings Posted settings.
 * @return array
 */
function fluentor_build_wizard_languages(array $posted_settings)
{
    $languages = [];
    $default_code = isset($posted_settings['wizard_default_language_code']) ? fluentor_sanitize_language_code($posted_settings['wizard_default_language_code']) : '';

    if (!empty($posted_settings['wizard_languages']) && is_array($posted_settings['wizard_languages'])) {
        foreach ($posted_settings['wizard_languages'] as $index => $language) {
            if (!is_array($language)) {
                continue;
            }

            $code = isset($language['code']) ? fluentor_sanitize_language_code($language['code']) : '';
            if ($code === '') {
                continue;
            }

            $languages[] = [
                'code' => $code,
                'name' => isset($language['name']) && $language['name'] !== '' ? sanitize_text_field($language['name']) : strtoupper($code),
                'locale' => isset($language['locale']) && $language['locale'] !== '' ? sanitize_text_field($language['locale']) : $code,
                'domain' => isset($language['domain']) ? sanitize_text_field($language['domain']) : '',
                'flag' => isset($language['flag']) ? sanitize_key($language['flag']) : fluentor_guess_language_flag($code, isset($language['locale']) ? (string) $language['locale'] : ''),
                'flag_image' => isset($language['flag_image']) ? esc_url_raw((string) $language['flag_image']) : '',
                'order' => $index,
            ];
        }
    }

    if ($default_code !== '' && !empty($languages)) {
        usort($languages, static function ($left, $right) use ($default_code) {
            if ($left['code'] === $default_code) {
                return -1;
            }
            if ($right['code'] === $default_code) {
                return 1;
            }
            return ((int) $left['order']) <=> ((int) $right['order']);
        });
    }

    return fluentor_normalize_languages($languages);
}


/**
 * Merge wizard post data into settings.
 *
 * @param array $base_settings Base settings.
 * @param array $posted_settings Posted settings.
 * @return array
 */
function fluentor_merge_wizard_settings(array $base_settings, array $posted_settings)
{
    $settings = $base_settings;
    $posted_settings = is_array($posted_settings) ? $posted_settings : [];

    $languages = fluentor_build_wizard_languages($posted_settings);
    if (!empty($languages)) {
        $settings['languages'] = $languages;
        $requested_default = isset($posted_settings['wizard_default_language_code']) ? fluentor_sanitize_language_code($posted_settings['wizard_default_language_code']) : '';
        $language_codes = array_values(array_map(static function ($language) {
            return $language['code'];
        }, $languages));
        $settings['default_language'] = in_array($requested_default, $language_codes, true) ? $requested_default : $languages[0]['code'];
    }

    if (isset($posted_settings['url_mode'])) {
        $settings['url_mode'] = sanitize_key($posted_settings['url_mode']);
    }

    foreach (
        [
            'hide_default_language',
            'remove_language_base',
            'front_page_uses_language_code',
            'detect_browser_language',
            'language_switcher_browser_debug',
            'enable_media_translations',
            'duplicate_media_on_upload',
            'share_slugs',
            'translate_slugs',
        ] as $checkbox_key
    ) {
        $settings[$checkbox_key] = !empty($posted_settings[$checkbox_key]) ? 1 : 0;
    }

    if (isset($posted_settings['hreflang_x_default_url'])) {
        $settings['hreflang_x_default_url'] = trim(esc_url_raw((string) $posted_settings['hreflang_x_default_url']));
    }

    if (!empty($settings['share_slugs'])) {
        $settings['translate_slugs'] = 0;
    }

    if (isset($posted_settings['enabled_post_types'])) {
        $settings['enabled_post_types'] = array_values(array_map('sanitize_key', (array) $posted_settings['enabled_post_types']));
    }

    if (isset($posted_settings['enabled_taxonomies'])) {
        $settings['enabled_taxonomies'] = array_values(array_map('sanitize_key', (array) $posted_settings['enabled_taxonomies']));
    }

    // Merge the AI provider configuration posted by wizard step 6. The final
    // sanitize call below mirrors fluentor_sanitize_multilingual_settings(): it
    // validates the provider, ENCRYPTS a newly submitted key, and keeps the
    // existing stored (encrypted) key when the field is submitted blank.
    if (isset($posted_settings['provider'])) {
        $settings['provider'] = sanitize_key($posted_settings['provider']);
    }

    foreach (fluentor_get_translation_provider_ids() as $provider) {
        if (isset($posted_settings['provider_keys'][$provider])) {
            $settings['provider_keys'][$provider] = sanitize_text_field($posted_settings['provider_keys'][$provider]);
        }
        if (isset($posted_settings['provider_model'][$provider])) {
            $settings['provider_model'][$provider] = sanitize_text_field($posted_settings['provider_model'][$provider]);
        }
    }

    // Carry an explicit "remove saved key" request through to the sanitizer so
    // the wizard can clear a stored provider key in-place on the AI Translation
    // step. The sanitizer reads this and blanks the key; it is never persisted.
    if (isset($posted_settings['remove_provider_key']) && is_array($posted_settings['remove_provider_key'])) {
        $settings['remove_provider_key'] = array_map('sanitize_text_field', (array) $posted_settings['remove_provider_key']);
    }

    return fluentor_sanitize_multilingual_settings($settings);
}


/**
 * Return the current wizard default language row.
 *
 * @param array $settings Settings.
 * @return array|null
 */
function fluentor_get_wizard_default_language(array $settings)
{
    foreach ($settings['languages'] as $language) {
        if ($language['code'] === $settings['default_language']) {
            return $language;
        }
    }

    return isset($settings['languages'][0]) ? $settings['languages'][0] : null;
}


/**
 * Check whether the wizard should assign unlabeled posts to the default language.
 *
 * @return bool
 */
function fluentor_should_assign_existing_posts_from_wizard()
{
    // Read-only boolean helper: called from the wizard render to pre-check the
    // checkbox, and from the nonce-verified setup-wizard finish handler
    // (fluentor_handle_setup_wizard_submissions in handlers.php). Performs no
    // state mutation, so no inline nonce is required.
    // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
    $posted_settings = isset($_POST[FLUENTOR_MULTILINGUAL_OPTION]) && is_array($_POST[FLUENTOR_MULTILINGUAL_OPTION])
        ? wp_unslash($_POST[FLUENTOR_MULTILINGUAL_OPTION])
        : [];
    // phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput

    return !empty($posted_settings['assign_existing_posts_to_default']);
}


/**
 * Count posts that do not yet have explicit language metadata.
 *
 * @param array $post_types Post types.
 * @return int
 */
function fluentor_count_posts_missing_language(array $post_types)
{
    global $wpdb;

    $post_types = array_values(array_filter(array_map('sanitize_key', $post_types)));
    if (empty($post_types)) {
        return 0;
    }

    $placeholders = implode(', ', array_fill(0, count($post_types), '%s'));
    $sql = "
        SELECT COUNT(1)
        FROM {$wpdb->posts} posts
        LEFT JOIN {$wpdb->postmeta} meta
            ON meta.post_id = posts.ID
            AND meta.meta_key = %s
        WHERE posts.post_type IN ($placeholders)
            AND posts.post_status NOT IN ('auto-draft', 'trash', 'inherit')
            AND (meta.post_id IS NULL OR meta.meta_value = '')
    ";

    $params = array_merge([FLUENTOR_POST_LANGUAGE_META], $post_types);

    // Prepared aggregate (posts + postmeta) for the missing-language count; not
    // expressible as a single WP_Query and recomputed only while the wizard runs.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
    return (int) $wpdb->get_var($wpdb->prepare($sql, $params));
}


/**
 * Assign the selected default language to existing posts missing explicit language metadata.
 *
 * @param string $language_code Language code.
 * @param array  $post_types    Post types.
 * @return int
 */
function fluentor_assign_missing_post_languages($language_code, array $post_types)
{
    $language_code = sanitize_key((string) $language_code);
    $post_types = array_values(array_filter(array_map('sanitize_key', $post_types)));

    if ($language_code === '' || empty($post_types)) {
        return 0;
    }

    // Deliberately finds posts that lack language metadata (NOT EXISTS) or have it empty;
    // there is no index-friendly WP_Query equivalent.
    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
    $query = new WP_Query([
        'post_type' => $post_types,
        'post_status' => ['publish', 'future', 'draft', 'pending', 'private'],
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'meta_query' => [
            'relation' => 'OR',
            [
                'key' => FLUENTOR_POST_LANGUAGE_META,
                'compare' => 'NOT EXISTS',
            ],
            [
                'key' => FLUENTOR_POST_LANGUAGE_META,
                'value' => '',
                'compare' => '=',
            ],
        ],
    ]);
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

    $updated = 0;
    foreach ($query->posts as $post_id) {
        if (fluentor_set_post_language($post_id, $language_code)) {
            $updated++;
        }
    }

    wp_reset_postdata();

    return $updated;
}


/**
 * Assign existing posts to a language.
 *
 * @param string $language_code Language code.
 * @param array  $post_types Post types.
 * @param string $mode Assignment mode: missing|default|all.
 * @param string $reference_language Reference language for default mode.
 * @return int
 */
function fluentor_assign_existing_post_languages($language_code, array $post_types, $mode = 'missing', $reference_language = '')
{
    $language_code = sanitize_key((string) $language_code);
    $post_types = array_values(array_filter(array_map('sanitize_key', $post_types)));
    $mode = sanitize_key((string) $mode);
    $reference_language = sanitize_key((string) $reference_language);

    if ($language_code === '' || empty($post_types)) {
        return 0;
    }

    $meta_query = [];
    if ($mode === 'missing') {
        $meta_query = [
            'relation' => 'OR',
            [
                'key' => FLUENTOR_POST_LANGUAGE_META,
                'compare' => 'NOT EXISTS',
            ],
            [
                'key' => FLUENTOR_POST_LANGUAGE_META,
                'value' => '',
                'compare' => '=',
            ],
        ];
    } elseif ($mode === 'default' && $reference_language !== '') {
        $meta_query = [
            'relation' => 'OR',
            [
                'key' => FLUENTOR_POST_LANGUAGE_META,
                'compare' => 'NOT EXISTS',
            ],
            [
                'key' => FLUENTOR_POST_LANGUAGE_META,
                'value' => '',
                'compare' => '=',
            ],
            [
                'key' => FLUENTOR_POST_LANGUAGE_META,
                'value' => $reference_language,
                'compare' => '=',
            ],
        ];
    }

    $query_args = [
        'post_type' => $post_types,
        'post_status' => ['publish', 'future', 'draft', 'pending', 'private'],
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
    ];
    // Deliberately targets posts lacking/empty language metadata (NOT EXISTS);
    // no index-friendly WP_Query equivalent exists.
    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
    if (!empty($meta_query)) {
        $query_args['meta_query'] = $meta_query;
    }
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

    $query = new WP_Query($query_args);
    $updated = 0;

    foreach ($query->posts as $post_id) {
        if (fluentor_set_post_language($post_id, $language_code)) {
            $updated++;
        }
    }

    wp_reset_postdata();

    return $updated;
}


/**
 * Return wizard defaults merged with incoming request state.
 *
 * @return array
 */
function fluentor_get_setup_wizard_state()
{
    $settings = fluentor_get_multilingual_settings();

    // Called from the wizard render and from the nonce-verified setup-wizard
    // finish handler. The submitted values are unslashed here and then sanitized
    // field-by-field inside fluentor_merge_wizard_settings().
    // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
    $posted = isset($_POST[FLUENTOR_MULTILINGUAL_OPTION]) && is_array($_POST[FLUENTOR_MULTILINGUAL_OPTION])
        ? wp_unslash($_POST[FLUENTOR_MULTILINGUAL_OPTION])
        : [];
    // phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput

    if (!empty($posted)) {
        $settings = fluentor_merge_wizard_settings($settings, $posted);
    }

    return $settings;
}
