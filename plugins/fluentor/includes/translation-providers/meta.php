<?php

/**
 * Generic custom-meta translation helpers
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return plugin-managed meta keys that must not be copied from source to target.
 *
 * @return array
 */
function fluentor_get_protected_translation_meta_keys()
{
    return [
        FLUENTOR_POST_LANGUAGE_META,
        FLUENTOR_POST_TRANSLATION_GROUP_META,
        FLUENTOR_SOURCE_SIGNATURE_META,
        FLUENTOR_TRANSLATION_SOURCE_POST_META,
        FLUENTOR_TRANSLATION_SOURCE_LANG_META,
        FLUENTOR_TRANSLATION_OUTDATED_META,
    ];
}


/**
 * Return whether a generic post meta key should be skipped for translation.
 *
 * @param string $meta_key Meta key.
 * @param array  $acf_field_names ACF field names already handled separately.
 * @return bool
 */
function fluentor_should_skip_generic_meta_translation_key($meta_key, array $acf_field_names = [])
{
    $meta_key = (string) $meta_key;
    if ($meta_key === '') {
        return true;
    }

    if (in_array($meta_key, fluentor_get_protected_translation_meta_keys(), true)) {
        return true;
    }

    if (strpos($meta_key, '_') === 0) {
        return true;
    }

    if (in_array($meta_key, $acf_field_names, true)) {
        return true;
    }

    if (function_exists('fluentor_get_seo_meta_field_map') && array_key_exists($meta_key, fluentor_get_seo_meta_field_map())) {
        return true;
    }

    $skip_patterns = [
        '/(^|_)id(s)?$/i',
        '/(^|_)(image|images|gallery|file|files|attachment|attachments)$/i',
        '/(^|_)(url|href|link|slug|template|layout|style|css|class|selector)$/i',
        '/(^|_)(date|time|datetime|timestamp)$/i',
        '/(^|_)(lat|lng|latitude|longitude)$/i',
        '/(^|_)(email|phone)$/i',
        '/(^|_)(status|state|order|menu_order|count|total|price)$/i',
        '/(^|_)(nonce|token|api|key|secret|hash)$/i',
    ];

    foreach ($skip_patterns as $pattern) {
        if (preg_match($pattern, $meta_key)) {
            return true;
        }
    }

    return false;
}


/**
 * Return whether a string-like meta value is safe to translate.
 *
 * @param string $meta_key Meta key.
 * @param mixed  $value Value.
 * @return bool
 */
function fluentor_is_generic_meta_value_translatable($meta_key, $value)
{
    if (!is_string($value) || trim($value) === '') {
        return false;
    }

    return fluentor_is_probably_translatable_key((string) $meta_key, $value);
}


/**
 * Collect translatable leaf strings from generic structured meta values.
 *
 * @param mixed  $value Value.
 * @param string $meta_key Meta key.
 * @param array  $items Items.
 * @param array  $path Path.
 * @return void
 */
function fluentor_collect_generic_meta_items($value, $meta_key, array &$items, array $path = [])
{
    if (is_array($value)) {
        foreach ($value as $child_key => $child_value) {
            fluentor_collect_generic_meta_items($child_value, $meta_key, $items, array_merge($path, [(string) $child_key]));
        }
        return;
    }

    if (is_object($value)) {
        fluentor_collect_generic_meta_items((array) $value, $meta_key, $items, $path);
        return;
    }

    if (fluentor_is_generic_meta_value_translatable($meta_key, $value)) {
        $items[] = [
            'path' => $path,
            'value' => (string) $value,
        ];
    }
}


/**
 * Translate generic custom meta values for one post.
 *
 * @param int    $post_id Post ID.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $acf_field_names ACF field names already handled separately.
 * @param array  $context Context.
 * @return array
 */
function fluentor_translate_generic_custom_meta($post_id, $source_language, $target_language, array $acf_field_names = [], array $context = [])
{
    $all_meta = get_post_meta($post_id, '', false);
    if (!is_array($all_meta) || empty($all_meta)) {
        return [
            'translated_meta' => [],
            'diffs' => [],
            'signature_payload' => [],
        ];
    }

    $translated_meta = [];
    $diffs = [];
    $signature_payload = [];

    foreach ($all_meta as $meta_key => $values) {
        if (fluentor_should_skip_generic_meta_translation_key($meta_key, $acf_field_names)) {
            continue;
        }

        $values = is_array($values) ? array_values($values) : [$values];
        $signature_values = [];
        $translated_values = [];
        $has_changes = false;
        $has_translatable_content = false;

        foreach ($values as $value_index => $raw_value) {
            $decoded_value = maybe_unserialize($raw_value);
            $items = [];
            fluentor_collect_generic_meta_items($decoded_value, $meta_key, $items);

            if (empty($items)) {
                $translated_values[] = $decoded_value;
                continue;
            }

            $has_translatable_content = true;
            $signature_values[] = $decoded_value;

            $translated_value = $decoded_value;
            if ($source_language === '' || $target_language === '') {
                $translated_values[] = $translated_value;
                continue;
            }

            $translated_items = fluentor_translate_text_items(array_map(static function ($item, $index) use ($meta_key, $value_index) {
                return [
                    'id' => 'meta_' . sanitize_key($meta_key) . '_' . $value_index . '_' . $index,
                    'value' => $item['value'],
                ];
            }, $items, array_keys($items)), $source_language, $target_language, array_merge($context, [
                'scope' => 'post_meta',
                'field' => $meta_key,
            ]));

            foreach ($items as $index => $item) {
                $item_id = 'meta_' . sanitize_key($meta_key) . '_' . $value_index . '_' . $index;
                $translated_leaf = isset($translated_items[$item_id]) ? $translated_items[$item_id] : $item['value'];
                if ($translated_leaf === $item['value']) {
                    continue;
                }

                $translated_value = fluentor_set_nested_value_by_path($translated_value, $item['path'], $translated_leaf);
                $has_changes = true;
                $diffs[] = [
                    'path' => 'meta > ' . $meta_key . ' > ' . $value_index . (!empty($item['path']) ? ' > ' . implode(' > ', $item['path']) : ''),
                    'before' => $item['value'],
                    'after' => $translated_leaf,
                ];
            }

            $translated_values[] = $translated_value;
        }

        if ($has_translatable_content && !empty($signature_values)) {
            $signature_payload[$meta_key] = count($signature_values) === 1 ? $signature_values[0] : $signature_values;
        }

        if ($has_changes) {
            $translated_meta[$meta_key] = $translated_values;
        }
    }

    return [
        'translated_meta' => $translated_meta,
        'diffs' => $diffs,
        'signature_payload' => $signature_payload,
    ];
}


/**
 * Return custom-field translation data for one post.
 *
 * @param int    $post_id Post ID.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $context Context.
 * @return array
 */
function fluentor_translate_custom_fields($post_id, $source_language, $target_language, array $context = [])
{
    $acf = fluentor_translate_acf_fields($post_id, $source_language, $target_language, $context);
    $generic = fluentor_translate_generic_custom_meta($post_id, $source_language, $target_language, $acf['field_names'], $context);
    $pods = function_exists('fluentor_remap_pods_relationship_meta') ? fluentor_remap_pods_relationship_meta($post_id, $target_language) : [
        'translated_meta' => [],
        'diffs' => [],
        'signature_payload' => [],
    ];
    $seo = function_exists('fluentor_translate_seo_meta_fields') ? fluentor_translate_seo_meta_fields($post_id, $source_language, $target_language) : [
        'translated_meta' => [],
        'diffs' => [],
        'signature_payload' => [],
    ];

    return [
        'acf_fields' => $acf['fields'],
        'translated_meta' => array_merge($generic['translated_meta'], $pods['translated_meta'], $seo['translated_meta']),
        'diffs' => array_merge($acf['diffs'], $generic['diffs'], $pods['diffs'], $seo['diffs']),
        'signature_payload' => [
            'acf' => $acf['signature_payload'],
            'meta' => $generic['signature_payload'],
            'pods' => $pods['signature_payload'],
            'seo' => $seo['signature_payload'],
        ],
    ];
}


/**
 * Return the custom-field payload used in source signatures.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function fluentor_get_custom_field_signature_payload($post_id)
{
    $acf = fluentor_translate_acf_fields($post_id, '', '', []);
    $generic = fluentor_translate_generic_custom_meta($post_id, '', '', $acf['field_names'], []);
    $pods = function_exists('fluentor_remap_pods_relationship_meta') ? fluentor_remap_pods_relationship_meta($post_id, '') : [
        'translated_meta' => [],
        'diffs' => [],
        'signature_payload' => [],
    ];
    $seo = function_exists('fluentor_translate_seo_meta_fields') ? fluentor_translate_seo_meta_fields($post_id, '', '') : [
        'translated_meta' => [],
        'diffs' => [],
        'signature_payload' => [],
    ];
    $woocommerce = function_exists('fluentor_get_woocommerce_signature_payload') ? fluentor_get_woocommerce_signature_payload($post_id) : [];

    return [
        'acf' => $acf['signature_payload'],
        'meta' => $generic['signature_payload'],
        'pods' => $pods['signature_payload'],
        'seo' => $seo['signature_payload'],
        'woocommerce' => $woocommerce,
    ];
}


/**
 * Copy source meta to a translated sibling, excluding plugin translation internals.
 *
 * @param int $source_post_id Source post ID.
 * @param int $target_post_id Target post ID.
 * @return void
 */
function fluentor_copy_post_meta_to_translation($source_post_id, $target_post_id)
{
    $protected_keys = fluentor_get_protected_translation_meta_keys();
    $existing_target_meta = get_post_meta($target_post_id, '', false);
    foreach ($existing_target_meta as $meta_key => $values) {
        if (in_array($meta_key, $protected_keys, true)) {
            continue;
        }

        delete_post_meta($target_post_id, $meta_key);
    }

    $source_meta = get_post_meta($source_post_id, '', false);
    foreach ($source_meta as $meta_key => $values) {
        if (in_array($meta_key, $protected_keys, true)) {
            continue;
        }

        foreach ((array) $values as $value) {
            add_post_meta($target_post_id, $meta_key, maybe_unserialize($value));
        }
    }
}


/**
 * Apply translated generic meta values to a translated sibling.
 *
 * @param int   $target_post_id Target post ID.
 * @param array $translated_meta Translated meta map.
 * @return void
 */
function fluentor_apply_translated_generic_meta($target_post_id, array $translated_meta)
{
    foreach ($translated_meta as $meta_key => $values) {
        delete_post_meta($target_post_id, $meta_key);
        foreach ((array) $values as $value) {
            add_post_meta($target_post_id, $meta_key, $value);
        }
    }
}
