<?php

/**
 * ACF field collection and translation
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return whether an ACF field type is a text-bearing field.
 *
 * @param string $field_type Field type.
 * @return bool
 */
function fluentor_is_acf_translatable_field_type($field_type)
{
    return in_array((string) $field_type, ['text', 'textarea', 'wysiwyg'], true);
}


/**
 * Return whether an ACF field type stores references to other posts/terms.
 *
 * @param string $field_type Field type.
 * @return bool
 */
function fluentor_is_acf_reference_field_type($field_type)
{
    return in_array((string) $field_type, ['relationship', 'post_object', 'page_link', 'taxonomy'], true);
}


/**
 * Return whether an ACF field type stores a media attachment reference.
 *
 * Image/file store a single attachment ID and gallery stores a list of IDs.
 * These are treated as references (remapped to translated attachment siblings)
 * only while multilingual media is enabled — otherwise the shared asset is kept.
 *
 * @param string $field_type Field type.
 * @return bool
 */
function fluentor_is_acf_media_field_type($field_type)
{
    return in_array((string) $field_type, ['image', 'gallery', 'file'], true);
}


/**
 * Return whether multilingual media (translated attachments) is enabled.
 *
 * @return bool
 */
function fluentor_media_translations_enabled()
{
    if (!function_exists('fluentor_get_multilingual_settings')) {
        return false;
    }

    $settings = fluentor_get_multilingual_settings();
    return !empty($settings['enable_media_translations']);
}


/**
 * Collect translatable leaf strings from an ACF field value.
 *
 * @param array $field Field definition.
 * @param mixed $value Field value.
 * @param array $items Items.
 * @param array $path Current path.
 * @return void
 */
function fluentor_collect_acf_field_items(array $field, $value, array &$items, array $path = [])
{
    $field_type = isset($field['type']) ? (string) $field['type'] : '';

    if ($value === null || $value === '') {
        return;
    }

    if (fluentor_is_acf_translatable_field_type($field_type) && is_string($value)) {
        $items[] = [
            'path' => $path,
            'value' => $value,
        ];
        return;
    }

    if ($field_type === 'link') {
        // A link stores {title, url, target}; only the human-facing title is
        // translated — the URL and target must stay byte-identical.
        if (is_array($value) && isset($value['title']) && is_string($value['title']) && trim($value['title']) !== '') {
            $items[] = [
                'path' => array_merge($path, ['title']),
                'value' => $value['title'],
            ];
        }
        return;
    }

    if ($field_type === 'group' || $field_type === 'clone') {
        $sub_fields = !empty($field['sub_fields']) && is_array($field['sub_fields']) ? $field['sub_fields'] : [];
        if (!is_array($value)) {
            return;
        }

        foreach ($sub_fields as $sub_field) {
            $sub_name = isset($sub_field['name']) ? (string) $sub_field['name'] : '';
            if ($sub_name === '' || !array_key_exists($sub_name, $value)) {
                continue;
            }

            fluentor_collect_acf_field_items($sub_field, $value[$sub_name], $items, array_merge($path, [$sub_name]));
        }
        return;
    }

    if ($field_type === 'repeater') {
        $sub_fields = !empty($field['sub_fields']) && is_array($field['sub_fields']) ? $field['sub_fields'] : [];
        if (!is_array($value)) {
            return;
        }

        foreach ($value as $row_index => $row) {
            if (!is_array($row)) {
                continue;
            }

            foreach ($sub_fields as $sub_field) {
                $sub_name = isset($sub_field['name']) ? (string) $sub_field['name'] : '';
                if ($sub_name === '' || !array_key_exists($sub_name, $row)) {
                    continue;
                }

                fluentor_collect_acf_field_items($sub_field, $row[$sub_name], $items, array_merge($path, [(string) $row_index, $sub_name]));
            }
        }
        return;
    }

    if ($field_type === 'flexible_content') {
        $layouts = !empty($field['layouts']) && is_array($field['layouts']) ? $field['layouts'] : [];
        if (!is_array($value)) {
            return;
        }

        foreach ($value as $row_index => $row) {
            if (!is_array($row) || empty($row['acf_fc_layout'])) {
                continue;
            }

            $layout_name = (string) $row['acf_fc_layout'];
            foreach ($layouts as $layout) {
                if (($layout['name'] ?? '') !== $layout_name || empty($layout['sub_fields']) || !is_array($layout['sub_fields'])) {
                    continue;
                }

                foreach ($layout['sub_fields'] as $sub_field) {
                    $sub_name = isset($sub_field['name']) ? (string) $sub_field['name'] : '';
                    if ($sub_name === '' || !array_key_exists($sub_name, $row)) {
                        continue;
                    }

                    fluentor_collect_acf_field_items($sub_field, $row[$sub_name], $items, array_merge($path, [(string) $row_index, $sub_name]));
                }
            }
        }
        return;
    }

    // Non-text field types (select, checkbox, radio, button_group, true_false,
    // code, dates, numbers, booleans, ...) are deliberately left untouched:
    // their stored values must never be re-translated as free text. Because
    // fluentor_translate_acf_fields() reports every ACF field name to the
    // generic meta translator, these values are also excluded there. Link
    // titles are the one exception (collected above); image/gallery/file are
    // handled as references in fluentor_collect_acf_reference_items().
}


/**
 * Collect referenced post/term IDs from an ACF field value.
 *
 * Mirrors fluentor_collect_acf_field_items() but emits reference leaves
 * (post/term IDs) instead of text leaves, so relationship-style fields can
 * be remapped to their translated siblings.
 *
 * @param array $field Field definition.
 * @param mixed $value Field value.
 * @param array $items Items.
 * @param array $path Current path.
 * @return void
 */
function fluentor_collect_acf_reference_items(array $field, $value, array &$items, array $path = [])
{
    $field_type = isset($field['type']) ? (string) $field['type'] : '';

    if ($value === null || $value === '') {
        return;
    }

    if (fluentor_is_acf_reference_field_type($field_type) || (fluentor_is_acf_media_field_type($field_type) && fluentor_media_translations_enabled())) {
        $kind = $field_type === 'taxonomy' ? 'term' : 'post';
        $taxonomy = '';

        if ($kind === 'term') {
            $tax = isset($field['taxonomy']) ? $field['taxonomy'] : '';
            if (is_array($tax)) {
                $tax = reset($tax);
            }
            $taxonomy = (string) $tax;
        }

        $indexed = is_array($value);
        foreach ((array) $value as $index => $reference_id) {
            if (!is_numeric($reference_id) || (int) $reference_id <= 0) {
                continue;
            }

            $items[] = [
                'path' => $indexed ? array_merge($path, [(string) $index]) : $path,
                'value' => (int) $reference_id,
                'kind' => $kind,
                'taxonomy' => $taxonomy,
            ];
        }
        return;
    }

    if ($field_type === 'group' || $field_type === 'clone') {
        $sub_fields = !empty($field['sub_fields']) && is_array($field['sub_fields']) ? $field['sub_fields'] : [];
        if (!is_array($value)) {
            return;
        }

        foreach ($sub_fields as $sub_field) {
            $sub_name = isset($sub_field['name']) ? (string) $sub_field['name'] : '';
            if ($sub_name === '' || !array_key_exists($sub_name, $value)) {
                continue;
            }

            fluentor_collect_acf_reference_items($sub_field, $value[$sub_name], $items, array_merge($path, [$sub_name]));
        }
        return;
    }

    if ($field_type === 'repeater') {
        $sub_fields = !empty($field['sub_fields']) && is_array($field['sub_fields']) ? $field['sub_fields'] : [];
        if (!is_array($value)) {
            return;
        }

        foreach ($value as $row_index => $row) {
            if (!is_array($row)) {
                continue;
            }

            foreach ($sub_fields as $sub_field) {
                $sub_name = isset($sub_field['name']) ? (string) $sub_field['name'] : '';
                if ($sub_name === '' || !array_key_exists($sub_name, $row)) {
                    continue;
                }

                fluentor_collect_acf_reference_items($sub_field, $row[$sub_name], $items, array_merge($path, [(string) $row_index, $sub_name]));
            }
        }
        return;
    }

    if ($field_type === 'flexible_content') {
        $layouts = !empty($field['layouts']) && is_array($field['layouts']) ? $field['layouts'] : [];
        if (!is_array($value)) {
            return;
        }

        foreach ($value as $row_index => $row) {
            if (!is_array($row) || empty($row['acf_fc_layout'])) {
                continue;
            }

            $layout_name = (string) $row['acf_fc_layout'];
            foreach ($layouts as $layout) {
                if (($layout['name'] ?? '') !== $layout_name || empty($layout['sub_fields']) || !is_array($layout['sub_fields'])) {
                    continue;
                }

                foreach ($layout['sub_fields'] as $sub_field) {
                    $sub_name = isset($sub_field['name']) ? (string) $sub_field['name'] : '';
                    if ($sub_name === '' || !array_key_exists($sub_name, $row)) {
                        continue;
                    }

                    fluentor_collect_acf_reference_items($sub_field, $row[$sub_name], $items, array_merge($path, [(string) $row_index, $sub_name]));
                }
            }
        }
        return;
    }
}


/**
 * Translate ACF field values for one post.
 *
 * @param int    $post_id Post ID.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $context Context.
 * @return array
 */
function fluentor_translate_acf_fields($post_id, $source_language, $target_language, array $context = [])
{
    if (!function_exists('get_field_objects')) {
        return [
            'fields' => [],
            'diffs' => [],
            'field_names' => [],
            'signature_payload' => [],
        ];
    }

    $field_objects = get_field_objects($post_id, false, true);
    if (!is_array($field_objects)) {
        return [
            'fields' => [],
            'diffs' => [],
            'field_names' => [],
            'signature_payload' => [],
        ];
    }

    $translated_fields = [];
    $diffs = [];
    $field_names = [];
    $signature_payload = [];

    foreach ($field_objects as $field_name => $field) {
        if (!is_array($field) || !isset($field['key'])) {
            continue;
        }

        $field_name = isset($field['name']) ? (string) $field['name'] : (string) $field_name;
        $original_value = array_key_exists('value', $field) ? $field['value'] : null;
        $items = [];
        fluentor_collect_acf_field_items($field, $original_value, $items);

        $reference_items = [];
        fluentor_collect_acf_reference_items($field, $original_value, $reference_items);

        // Record every ACF-managed field so it is excluded from the generic
        // meta translator: choice/enum/asset values must never be translated
        // as free text, and every ACF value belongs in the source signature.
        $field_names[] = $field_name;
        $signature_payload[$field_name] = $original_value;

        if (empty($items) && empty($reference_items)) {
            continue;
        }

        $translated_value = $original_value;
        if ($source_language === '' || $target_language === '') {
            continue;
        }

        $translated_items = fluentor_translate_text_items(array_map(static function ($item, $index) use ($field_name) {
            return [
                'id' => 'acf_' . sanitize_key($field_name) . '_' . $index,
                'value' => $item['value'],
            ];
        }, $items, array_keys($items)), $source_language, $target_language, array_merge($context, [
            'scope' => 'acf',
            'field' => $field_name,
            'field_type' => isset($field['type']) ? (string) $field['type'] : '',
        ]));

        foreach ($items as $index => $item) {
            $translated_leaf = isset($translated_items['acf_' . sanitize_key($field_name) . '_' . $index]) ? $translated_items['acf_' . sanitize_key($field_name) . '_' . $index] : $item['value'];
            if ($translated_leaf === $item['value']) {
                continue;
            }

            $translated_value = fluentor_set_nested_value_by_path($translated_value, $item['path'], $translated_leaf);
            $diffs[] = [
                'path' => 'acf > ' . $field_name . (!empty($item['path']) ? ' > ' . implode(' > ', $item['path']) : ''),
                'before' => $item['value'],
                'after' => $translated_leaf,
            ];
        }

        foreach ($reference_items as $reference_item) {
            $resolved = 0;

            if ($reference_item['kind'] === 'term') {
                if (function_exists('fluentor_get_translated_term_id')) {
                    // Resolve each referenced term's actual taxonomy instead of
                    // trusting the field's (possibly multi-value) taxonomy list,
                    // so terms from any enabled taxonomy remap correctly.
                    $reference_term = get_term((int) $reference_item['value']);
                    $reference_taxonomy = ($reference_term instanceof WP_Term) ? $reference_term->taxonomy : (string) $reference_item['taxonomy'];
                    $resolved = fluentor_get_translated_term_id($reference_item['value'], $target_language, $reference_taxonomy);
                }
            } elseif (function_exists('fluentor_get_translated_post_id')) {
                $resolved = fluentor_get_translated_post_id($reference_item['value'], $target_language);
            }

            if ($resolved <= 0 || $resolved === $reference_item['value']) {
                continue;
            }

            $translated_value = fluentor_set_nested_value_by_path($translated_value, $reference_item['path'], $resolved);
            $diffs[] = [
                'path' => 'acf > ' . $field_name . (!empty($reference_item['path']) ? ' > ' . implode(' > ', $reference_item['path']) : ''),
                'before' => (string) $reference_item['value'],
                'after' => (string) $resolved,
            ];
        }

        if ($translated_value !== $original_value) {
            $translated_fields[] = [
                'field_key' => (string) $field['key'],
                'field_name' => $field_name,
                'value' => $translated_value,
            ];
        }
    }

    // Translate choice-field labels (select/radio/button_group/checkbox/true_false)
    // into the target language so the front end can display translated labels.
    if ($source_language !== '' && $target_language !== '') {
        fluentor_translate_acf_choice_labels($field_objects, $source_language, $target_language);
    }

    return [
        'fields' => $translated_fields,
        'diffs' => $diffs,
        'field_names' => array_values(array_unique(array_filter($field_names))),
        'signature_payload' => $signature_payload,
    ];
}


/**
 * Apply translated ACF field values to a translated sibling.
 *
 * @param int   $target_post_id Target post ID.
 * @param array $acf_fields Translated ACF fields.
 * @return void
 */
function fluentor_apply_translated_acf_fields($target_post_id, array $acf_fields)
{
    if (!function_exists('update_field')) {
        return;
    }

    foreach ($acf_fields as $field) {
        if (empty($field['field_key'])) {
            continue;
        }

        update_field($field['field_key'], $field['value'], $target_post_id);
    }
}
