<?php

/**
 * Settings sanitization, defaults, and language manager actions
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- All superglobal reads in this file are read-only request-parameter access (display/routing) with no state change; nonce verification does not apply.
/**
 * Sanitize multilingual settings.
 *
 * @param array $input Raw input.
 * @return array
 */
function fluentor_sanitize_multilingual_settings(  $input  ) {
    $defaults = fluentor_get_multilingual_settings();
    $output = $defaults;
    $input = ( is_array( $input ) ? $input : [] );
    $languages = [];
    if ( !empty( $input['languages_raw'] ) ) {
        $lines = preg_split( '/\\r\\n|\\r|\\n/', (string) $input['languages_raw'] );
        foreach ( $lines as $line ) {
            $line = trim( $line );
            if ( $line === '' ) {
                continue;
            }
            $parts = array_map( 'trim', explode( '|', $line ) );
            $code = ( isset( $parts[0] ) ? fluentor_sanitize_language_code( $parts[0] ) : '' );
            if ( $code === '' ) {
                continue;
            }
            $languages[] = [
                'code'   => $code,
                'name'   => ( isset( $parts[1] ) && $parts[1] !== '' ? sanitize_text_field( $parts[1] ) : strtoupper( $code ) ),
                'locale' => ( isset( $parts[2] ) && $parts[2] !== '' ? sanitize_text_field( $parts[2] ) : $code ),
                'domain' => ( isset( $parts[3] ) ? sanitize_text_field( $parts[3] ) : '' ),
            ];
        }
    } elseif ( !empty( $input['languages'] ) && is_array( $input['languages'] ) ) {
        $languages = fluentor_normalize_languages( $input['languages'] );
    }
    $output['languages'] = fluentor_normalize_languages( ( !empty( $languages ) ? $languages : $defaults['languages'] ) );
    $output['default_language'] = ( isset( $input['default_language'] ) ? fluentor_sanitize_language_code( $input['default_language'] ) : $defaults['default_language'] );
    $new_codes = array_map( static function ( $language ) {
        return $language['code'];
    }, $output['languages'] );
    $default_matched = false;
    foreach ( $new_codes as $new_code ) {
        if ( strcasecmp( $new_code, $output['default_language'] ) === 0 ) {
            $output['default_language'] = $new_code;
            $default_matched = true;
            break;
        }
    }
    if ( !$default_matched ) {
        $output['default_language'] = $output['languages'][0]['code'];
    }
    $output['url_mode'] = ( isset( $input['url_mode'] ) ? sanitize_key( $input['url_mode'] ) : $defaults['url_mode'] );
    $fluentor_allowed_url_modes = ['directory', 'subdomain'];
    if ( !in_array( $output['url_mode'], $fluentor_allowed_url_modes, true ) ) {
        $output['url_mode'] = 'directory';
    }
    // Language routing mode. 'auto' routes only when 2+ languages are enabled,
    // 'routing' always routes, 'tools_only' never routes (translation tools keep
    // working). Anything else falls back to 'auto'.
    $output['translation_tools_only'] = ( isset( $input['translation_tools_only'] ) ? sanitize_key( $input['translation_tools_only'] ) : 'auto' );
    if ( !in_array( $output['translation_tools_only'], ['auto', 'routing', 'tools_only'], true ) ) {
        $output['translation_tools_only'] = 'auto';
    }
    $output['hide_default_language'] = ( !empty( $input['hide_default_language'] ) ? 1 : 0 );
    $output['remove_language_base'] = ( !empty( $input['remove_language_base'] ) ? 1 : 0 );
    $output['front_page_uses_language_code'] = ( !empty( $input['front_page_uses_language_code'] ) ? 1 : 0 );
    $output['detect_browser_language'] = ( !empty( $input['detect_browser_language'] ) ? 1 : 0 );
    $output['hreflang_x_default_url'] = ( isset( $input['hreflang_x_default_url'] ) ? trim( esc_url_raw( (string) $input['hreflang_x_default_url'] ) ) : '' );
    $output['language_switcher_browser_debug'] = ( !empty( $input['language_switcher_browser_debug'] ) ? 1 : 0 );
    $output['enable_media_translations'] = ( !empty( $input['enable_media_translations'] ) ? 1 : 0 );
    $output['duplicate_media_on_upload'] = ( !empty( $input['duplicate_media_on_upload'] ) ? 1 : 0 );
    $output['share_slugs'] = ( !empty( $input['share_slugs'] ) ? 1 : 0 );
    $output['translate_slugs'] = ( !empty( $input['translate_slugs'] ) ? 1 : 0 );
    if ( $output['share_slugs'] && function_exists( 'fluentor_can_share_slugs_across_languages' ) && !fluentor_can_share_slugs_across_languages() ) {
        $output['share_slugs'] = 0;
    }
    if ( $output['share_slugs'] ) {
        $output['translate_slugs'] = 0;
    }
    $available_post_types = array_keys( fluentor_get_multilingual_post_type_objects() );
    $public_taxonomies = get_taxonomies( [
        'public' => true,
    ], 'names' );
    $output['enabled_post_types'] = array_values( array_unique( array_intersect( $available_post_types, array_map( 'sanitize_key', (array) ($input['enabled_post_types'] ?? []) ) ) ) );
    $output['enabled_taxonomies'] = array_values( array_unique( array_intersect( $public_taxonomies, array_map( 'sanitize_key', (array) ($input['enabled_taxonomies'] ?? []) ) ) ) );
    if ( empty( $output['enabled_post_types'] ) ) {
        $output['enabled_post_types'] = ['page', 'post'];
    }
    $output['provider'] = ( isset( $input['provider'] ) ? sanitize_key( $input['provider'] ) : $defaults['provider'] );
    if ( !in_array( $output['provider'], fluentor_get_translation_provider_ids(), true ) ) {
        $output['provider'] = 'openai';
    }
    foreach ( fluentor_get_translation_provider_ids() as $provider ) {
        $submitted_key = ( isset( $input['provider_keys'][$provider] ) ? sanitize_text_field( $input['provider_keys'][$provider] ) : '' );
        $remove_key = !empty( $input['remove_provider_key'][$provider] );
        $existing_key = ( isset( $defaults['provider_keys'][$provider] ) ? (string) $defaults['provider_keys'][$provider] : '' );
        if ( $remove_key ) {
            // Explicit "remove this key" checkbox.
            $output['provider_keys'][$provider] = '';
        } elseif ( $submitted_key === '' || $submitted_key === 'fluentor_masked_key' ) {
            // Blank or unchanged masked placeholder: keep the stored value as-is.
            $output['provider_keys'][$provider] = $existing_key;
        } elseif ( function_exists( 'fluentor_is_encrypted_secret' ) && fluentor_is_encrypted_secret( $submitted_key ) ) {
            // An already-encrypted marker was submitted (never through the normal
            // UI, which posts a blank field). Keep the stored key, or the marker
            // itself when nothing is stored yet. Never re-encrypt: doing so nests
            // the value and produces a key that decrypts to another marker and is
            // rejected by providers.
            $output['provider_keys'][$provider] = ( $existing_key !== '' ? $existing_key : $submitted_key );
        } else {
            // New key submitted: encrypt it at rest.
            $output['provider_keys'][$provider] = fluentor_encrypt_secret( $submitted_key );
        }
        $output['provider_model'][$provider] = ( isset( $input['provider_model'][$provider] ) ? sanitize_text_field( $input['provider_model'][$provider] ) : '' );
    }
    // Validate each provider's stored model against its registered model list.
    foreach ( fluentor_get_registered_translation_providers() as $provider_id => $provider_entry ) {
        if ( empty( $provider_entry['models'] ) ) {
            continue;
        }
        $current_model = ( isset( $output['provider_model'][$provider_id] ) ? $output['provider_model'][$provider_id] : '' );
        if ( !isset( $provider_entry['models'][$current_model] ) ) {
            $output['provider_model'][$provider_id] = ( isset( $provider_entry['default_model'] ) ? (string) $provider_entry['default_model'] : '' );
        }
    }
    $output['custom_system_prompt'] = ( isset( $input['custom_system_prompt'] ) ? sanitize_textarea_field( $input['custom_system_prompt'] ) : '' );
    $output['no_translate_terms'] = ( isset( $input['no_translate_terms'] ) ? sanitize_textarea_field( $input['no_translate_terms'] ) : '' );
    $output['glossary_entries'] = ( isset( $input['glossary_entries'] ) ? sanitize_textarea_field( $input['glossary_entries'] ) : '' );
    // Note: rewrite-rule flushing is intentionally NOT performed here. Sanitization
    // is a pure transformation; callers (fluentor_save_multilingual_settings) decide
    // whether a URL-affecting change actually needs a flush.
    return $output;
}

/**
 * Return settings languages as textarea rows.
 *
 * @param array $settings Settings.
 * @return string
 */
function fluentor_get_languages_textarea_value(  array $settings  ) {
    $lines = [];
    foreach ( $settings['languages'] as $language ) {
        $lines[] = implode( '|', [
            $language['code'],
            $language['name'],
            $language['locale'],
            $language['domain']
        ] );
    }
    return implode( "\n", $lines );
}

/**
 * Return translatable posts for admin listing.
 *
 * @param string $source_language Source language.
 * @param string $post_type_filter Optional post type filter.
 * @return array
 */
function fluentor_get_translation_candidates(  $source_language, $post_type_filter = ''  ) {
    $post_types = fluentor_get_multilingual_post_types();
    $post_type_filter = sanitize_key( (string) $post_type_filter );
    if ( $post_type_filter !== '' && in_array( $post_type_filter, $post_types, true ) ) {
        $post_types = [$post_type_filter];
    }
    $post_ids = get_posts( [
        'post_type'      => $post_types,
        'post_status'    => [
            'publish',
            'draft',
            'private',
            'pending',
            'future'
        ],
        'posts_per_page' => -1,
        'orderby'        => 'modified',
        'order'          => 'DESC',
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ] );
    $candidates = [];
    foreach ( $post_ids as $post_id ) {
        if ( fluentor_get_post_language( $post_id ) !== $source_language ) {
            continue;
        }
        $candidates[] = get_post( $post_id );
    }
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Built translation candidate list for admin translation page.', 'DEBUG', [
            'source_language'    => $source_language,
            'post_type_filter'   => $post_type_filter,
            'queried_post_types' => $post_types,
            'queried_count'      => count( $post_ids ),
            'candidate_count'    => count( $candidates ),
        ] );
    }
    return array_filter( $candidates );
}

/**
 * Save multilingual settings and refresh rewrite rules.
 *
 * @param array $settings Settings.
 * @return array
 */
function fluentor_save_multilingual_settings(  array $settings  ) {
    $old_settings = get_option( FLUENTOR_MULTILINGUAL_OPTION, [] );
    $settings = fluentor_sanitize_multilingual_settings( $settings );
    update_option( FLUENTOR_MULTILINGUAL_OPTION, $settings, false );
    if ( function_exists( 'fluentor_reset_multilingual_settings_cache' ) ) {
        fluentor_reset_multilingual_settings_cache();
    }
    if ( fluentor_settings_affect_rewrite_rules( $old_settings, $settings ) ) {
        flush_rewrite_rules();
    }
    return $settings;
}

/**
 * Determine whether a settings change requires flushing rewrite rules.
 *
 * Flushing is only needed when URL/language structure or language membership
 * changes; unrelated saves (e.g. provider model tweaks) skip the expensive
 * rewrite-rule regeneration.
 *
 * @param mixed $old_settings Previous stored settings (array or empty).
 * @param array $new_settings New settings.
 * @return bool
 */
function fluentor_settings_affect_rewrite_rules(  $old_settings, array $new_settings  ) {
    $old_settings = ( is_array( $old_settings ) ? $old_settings : [] );
    $url_affecting_keys = [
        'url_mode',
        'default_language',
        'hide_default_language',
        'remove_language_base',
        'front_page_uses_language_code',
        'share_slugs',
        'translate_slugs'
    ];
    foreach ( $url_affecting_keys as $key ) {
        $old_value = ( isset( $old_settings[$key] ) ? $old_settings[$key] : null );
        $new_value = ( isset( $new_settings[$key] ) ? $new_settings[$key] : null );
        if ( (string) $old_value !== (string) $new_value ) {
            return true;
        }
    }
    $old_languages = ( isset( $old_settings['languages'] ) && is_array( $old_settings['languages'] ) ? $old_settings['languages'] : [] );
    $new_languages = ( isset( $new_settings['languages'] ) && is_array( $new_settings['languages'] ) ? $new_settings['languages'] : [] );
    if ( count( $old_languages ) !== count( $new_languages ) ) {
        return true;
    }
    foreach ( $old_languages as $index => $old_language ) {
        $new_language = ( isset( $new_languages[$index] ) ? $new_languages[$index] : [] );
        $old_language = ( is_array( $old_language ) ? $old_language : [] );
        $new_language = ( is_array( $new_language ) ? $new_language : [] );
        foreach ( ['code', 'domain'] as $lang_key ) {
            if ( (string) (( isset( $old_language[$lang_key] ) ? $old_language[$lang_key] : '' )) !== (string) (( isset( $new_language[$lang_key] ) ? $new_language[$lang_key] : '' )) ) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Return the editable language form defaults.
 *
 * @param array|null $language Language row.
 * @return array
 */
function fluentor_get_language_form_defaults(  $language = null  ) {
    $language = ( is_array( $language ) ? $language : [] );
    return [
        'original_code' => ( isset( $language['code'] ) ? $language['code'] : '' ),
        'name'          => ( isset( $language['name'] ) ? $language['name'] : '' ),
        'locale'        => ( isset( $language['locale'] ) ? $language['locale'] : '' ),
        'code'          => ( isset( $language['code'] ) ? $language['code'] : '' ),
        'domain'        => ( isset( $language['domain'] ) ? $language['domain'] : '' ),
        'flag'          => ( isset( $language['flag'] ) ? $language['flag'] : '' ),
        'flag_image'    => ( isset( $language['flag_image'] ) ? $language['flag_image'] : '' ),
        'order'         => ( isset( $language['order'] ) ? (int) $language['order'] : 0 ),
    ];
}

/**
 * Upsert one language in the settings array.
 *
 * @param array $settings Settings.
 * @param array $language Language row.
 * @return array
 */
function fluentor_upsert_language_in_settings(  array $settings, array $language  ) {
    $languages = [];
    $original_code = ( isset( $language['original_code'] ) ? fluentor_sanitize_language_code( $language['original_code'] ) : '' );
    $new_code = ( isset( $language['code'] ) ? fluentor_sanitize_language_code( $language['code'] ) : '' );
    foreach ( $settings['languages'] as $existing_language ) {
        $existing_code = ( isset( $existing_language['code'] ) ? (string) $existing_language['code'] : '' );
        if ( $original_code !== '' && strcasecmp( $existing_code, $original_code ) === 0 ) {
            continue;
        }
        if ( $new_code !== '' && strcasecmp( $existing_code, $new_code ) === 0 ) {
            continue;
        }
        $languages[] = $existing_language;
    }
    $languages[] = [
        'code'            => $new_code,
        'name'            => sanitize_text_field( $language['name'] ),
        'locale'          => sanitize_text_field( $language['locale'] ),
        'domain'          => sanitize_text_field( $language['domain'] ),
        'flag'            => sanitize_key( $language['flag'] ),
        'flag_image'      => ( isset( $language['flag_image'] ) ? esc_url_raw( (string) $language['flag_image'] ) : '' ),
        'order'           => (int) $language['order'],
        'is_rtl'          => 0,
        'locale_fallback' => '',
    ];
    $settings['languages'] = $languages;
    if ( $original_code !== '' && strcasecmp( (string) $settings['default_language'], $original_code ) === 0 ) {
        $settings['default_language'] = $new_code;
    }
    return fluentor_save_multilingual_settings( $settings );
}

/**
 * Delete a language from settings.
 *
 * @param array  $settings Settings.
 * @param string $language_code Language code.
 * @return array
 */
function fluentor_delete_language_from_settings(  array $settings, $language_code  ) {
    $language_code = fluentor_sanitize_language_code( (string) $language_code );
    $settings['languages'] = array_values( array_filter( $settings['languages'], static function ( $language ) use($language_code) {
        return strcasecmp( (string) $language['code'], $language_code ) !== 0;
    } ) );
    if ( strcasecmp( (string) $settings['default_language'], $language_code ) === 0 && !empty( $settings['languages'][0]['code'] ) ) {
        $settings['default_language'] = $settings['languages'][0]['code'];
    }
    return fluentor_save_multilingual_settings( $settings );
}

/**
 * Handle language manager actions.
 *
 * @param array $settings Settings.
 * @return array
 */
function fluentor_handle_language_manager_actions(  array $settings  ) {
    $messages = [];
    $editing_language = null;
    if ( isset( $_GET['fluentor_edit_language'] ) ) {
        $editing_language = fluentor_get_language( sanitize_key( wp_unslash( $_GET['fluentor_edit_language'] ) ) );
    }
    return [
        'settings'         => $settings,
        'messages'         => $messages,
        'editing_language' => fluentor_get_language_form_defaults( $editing_language ),
    ];
}

// phpcs:enable WordPress.Security.NonceVerification.Recommended