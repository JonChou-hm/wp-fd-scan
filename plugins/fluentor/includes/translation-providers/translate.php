<?php

/**
 * Elementor data traversal and post-field translation
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Walk Elementor data and collect translatable string paths.
 *
 * @param mixed $data Elementor data.
 * @param array $items Items.
 * @param array $path Current path.
 * @return void
 */
function fluentor_collect_elementor_translatable_items($data, array &$items, array $path = [])
{
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            $child_path = array_merge($path, [$key]);
            if (is_string($value) && fluentor_is_probably_translatable_key((string) $key, $value)) {
                $items[] = [
                    'path' => $child_path,
                    'value' => $value,
                    'key' => (string) $key,
                ];
                continue;
            }

            if (is_array($value)) {
                fluentor_collect_elementor_translatable_items($value, $items, $child_path);
            }
        }
    }
}


/**
 * Return a nested array value.
 *
 * @param array $data Data.
 * @param array $path Path.
 * @return mixed
 */
function fluentor_get_array_value_by_path(array $data, array $path)
{
    $current = $data;
    foreach ($path as $segment) {
        if (!is_array($current) || !array_key_exists($segment, $current)) {
            return null;
        }
        $current = $current[$segment];
    }
    return $current;
}


/**
 * Update a nested array value.
 *
 * @param array $data Data.
 * @param array $path Path.
 * @param mixed $value New value.
 * @return array
 */
function fluentor_set_array_value_by_path(array $data, array $path, $value)
{
    $reference = &$data;
    $last_segment = array_pop($path);

    foreach ($path as $segment) {
        if (!isset($reference[$segment]) || !is_array($reference[$segment])) {
            $reference[$segment] = [];
        }
        $reference = &$reference[$segment];
    }

    if ($last_segment !== null) {
        $reference[$last_segment] = $value;
    }

    return $data;
}


/**
 * Set a nested value on a scalar/array structure.
 *
 * @param mixed $data Data.
 * @param array $path Path.
 * @param mixed $value Value.
 * @return mixed
 */
function fluentor_set_nested_value_by_path($data, array $path, $value)
{
    if (empty($path)) {
        return $value;
    }

    if (!is_array($data)) {
        return $data;
    }

    return fluentor_set_array_value_by_path($data, $path, $value);
}


/**
 * Translate Elementor data and return the translated payload plus diffs.
 *
 * @param array  $data Elementor data.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $context Context.
 * @return array
 */
function fluentor_translate_elementor_data(array $data, $source_language, $target_language, array $context = [])
{
    $items = [];
    fluentor_collect_elementor_translatable_items($data, $items);

    $translated = $data;
    $diffs = [];
    if (empty($items)) {
        return [
            'data' => $translated,
            'diffs' => $diffs,
            'translated_count' => 0,
        ];
    }

    $translated_values = fluentor_translate_text_items(array_map(static function ($item, $index) {
        return [
            'id' => 'elementor_' . $index,
            'value' => $item['value'],
        ];
    }, $items, array_keys($items)), $source_language, $target_language, array_merge($context, [
        'scope' => 'elementor',
        'field_count' => count($items),
    ]));

    foreach ($items as $index => $item) {
        $translated_value = isset($translated_values['elementor_' . $index]) ? $translated_values['elementor_' . $index] : $item['value'];
        if ($translated_value !== $item['value']) {
            $translated = fluentor_set_array_value_by_path($translated, $item['path'], $translated_value);
            $diffs[] = [
                'path' => fluentor_describe_elementor_item_path($data, $item['path']),
                'before' => $item['value'],
                'after' => $translated_value,
            ];
        }
    }

    return [
        'data' => $translated,
        'diffs' => $diffs,
        'translated_count' => count($diffs),
    ];
}


/**
 * Remap Elementor Loop Grid / Loop Carousel template references to the target
 * language's translated loop item template.
 *
 * A loop grid widget stores its loop item template id in settings.template_id.
 * That id is copied to translated pages verbatim, so a translated page would
 * keep rendering the source-language loop item. When the loop item has a
 * published translation in the target language, point the widget at it.
 *
 * @param array  $data Elementor data.
 * @param string $target_language Target language code.
 * @return array
 */
function fluentor_remap_elementor_loop_template_references(array $data, $target_language)
{
    if ($target_language === '' || !function_exists('fluentor_get_translated_post_id') || !fluentor_language_exists($target_language)) {
        return $data;
    }

    foreach ($data as $index => $element) {
        if (!is_array($element)) {
            continue;
        }

        if (
            isset($element['elType'], $element['widgetType'], $element['settings'])
            && $element['elType'] === 'widget'
            && in_array((string) $element['widgetType'], ['loop-grid', 'loop-carousel'], true)
            && is_array($element['settings'])
            && isset($element['settings']['template_id'])
        ) {
            $template_id = absint($element['settings']['template_id']);
            if ($template_id > 0) {
                $translated_template_id = (int) fluentor_get_translated_post_id($template_id, $target_language);
                if ($translated_template_id > 0 && get_post_status($translated_template_id) === 'publish') {
                    $data[$index]['settings']['template_id'] = (string) $translated_template_id;
                }
            }
        }

        if (!empty($element['elements']) && is_array($element['elements'])) {
            $data[$index]['elements'] = fluentor_remap_elementor_loop_template_references($element['elements'], $target_language);
        }
    }

    return $data;
}


/**
 * Translate the basic WordPress post fields for preview.
 *
 * @param WP_Post $post Post.
 * @param string  $source_language Source language.
 * @param string  $target_language Target language.
 * @return array
 */
function fluentor_translate_basic_post_fields($post, $source_language, $target_language)
{
    $fields = [
        'post_title' => (string) $post->post_title,
        'post_excerpt' => (string) $post->post_excerpt,
        'post_content' => (string) $post->post_content,
    ];

    $translated_fields = $fields;
    $diffs = [];
    $items = [];
    foreach ($fields as $field => $value) {
        if (trim($value) !== '') {
            $items[] = [
                'id' => $field,
                'value' => $value,
            ];
        }
    }

    // Readable text kept in block attributes (button labels, search
    // placeholders, navigation labels) rides along in the same batch.
    $content_attribute_items = fluentor_collect_block_attribute_items($fields['post_content']);
    $field_ids = array_values(array_map(static function ($item) {
        return $item['id'];
    }, $items));
    $items = array_merge($items, fluentor_build_block_attribute_translation_items('post_content', $content_attribute_items));
    // So does text in HTML attributes: image alt text, link titles.
    $content_html_attribute_items = fluentor_collect_html_attribute_items($fields['post_content']);
    $items = array_merge($items, fluentor_build_html_attribute_translation_items('post_content', $content_html_attribute_items));

    $translated_items = !empty($items)
        ? fluentor_translate_text_items($items, $source_language, $target_language, [
            'scope' => 'post_field_batch',
            'fields' => $field_ids,
        ])
        : [];

    if (!empty($content_html_attribute_items)) {
        $translated_items['post_content'] = fluentor_apply_html_attribute_translations(
            isset($translated_items['post_content']) ? $translated_items['post_content'] : $fields['post_content'],
            $content_html_attribute_items,
            fluentor_extract_html_attribute_translations('post_content', $content_html_attribute_items, $translated_items)
        );
    }

    if (!empty($content_attribute_items)) {
        $translated_items['post_content'] = fluentor_apply_block_attribute_translations(
            isset($translated_items['post_content']) ? $translated_items['post_content'] : $fields['post_content'],
            $content_attribute_items,
            fluentor_extract_block_attribute_translations('post_content', $content_attribute_items, $translated_items)
        );
    }

    foreach ($fields as $field => $value) {
        $translated_value = isset($translated_items[$field]) ? $translated_items[$field] : $value;
        $translated_fields[$field] = $translated_value;

        if ($translated_value !== $value) {
            $diffs[] = [
                'path' => $field,
                'before' => $value,
                'after' => $translated_value,
            ];
        }
    }

    return [
        'fields' => $translated_fields,
        'diffs' => $diffs,
    ];
}


/**
 * Build a translated slug candidate.
 *
 * @param WP_Post $post Post.
 * @param string  $translated_title Title.
 * @return string
 */
function fluentor_build_translated_slug($post, $translated_title)
{
    $settings = fluentor_get_multilingual_settings();
    if (!empty($settings['share_slugs'])) {
        return (string) $post->post_name;
    }

    if (empty($settings['translate_slugs'])) {
        return (string) $post->post_name;
    }

    return sanitize_title($translated_title !== '' ? $translated_title : $post->post_name);
}
