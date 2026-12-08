<?php

/**
 * ACF choice-label translation — per-language label snapshots and render swap
 *
 * Choice-field labels (select/radio/button_group/checkbox/true_false) live in
 * the global field-group configuration rather than per post, so translated
 * labels are stored once per language and swapped at acf/load_field on the
 * front end.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return the option key storing translated ACF choice labels for one language.
 *
 * @param string $language Language code.
 * @return string
 */
function fluentor_get_acf_choices_translation_key($language)
{
    return 'fluentor_acf_choices_' . sanitize_key((string) $language);
}


/**
 * Return translatable choice-label items for an ACF choice-type field.
 *
 * Handles select/radio/button_group/checkbox (including optgroup-nested
 * choices) and true_false (ui_on_label/ui_off_label/message).
 *
 * @param array $field Field object.
 * @return array
 */
function fluentor_collect_acf_choice_label_items(array $field)
{
    $type = isset($field['type']) ? (string) $field['type'] : '';
    $field_key = isset($field['key']) ? (string) $field['key'] : '';
    $items = [];

    if ($field_key === '') {
        return $items;
    }

    if (in_array($type, ['select', 'radio', 'button_group', 'checkbox'], true)) {
        $choices = isset($field['choices']) && is_array($field['choices']) ? $field['choices'] : [];
        foreach ($choices as $choice_key => $choice_label) {
            if (is_array($choice_label)) {
                // Optgroup-nested choices.
                foreach ($choice_label as $nested_key => $nested_label) {
                    if (is_string($nested_label) && trim($nested_label) !== '') {
                        $items[] = ['id' => $field_key . ':' . (string) $nested_key, 'value' => $nested_label];
                    }
                }
            } elseif (is_string($choice_label) && trim($choice_label) !== '') {
                $items[] = ['id' => $field_key . ':' . (string) $choice_key, 'value' => $choice_label];
            }
        }
    } elseif ($type === 'true_false') {
        if (!empty($field['ui_on_label'])) {
            $items[] = ['id' => $field_key . ':on', 'value' => (string) $field['ui_on_label']];
        }
        if (!empty($field['ui_off_label'])) {
            $items[] = ['id' => $field_key . ':off', 'value' => (string) $field['ui_off_label']];
        }
        if (!empty($field['message'])) {
            $items[] = ['id' => $field_key . ':message', 'value' => (string) $field['message']];
        }
    }

    return $items;
}


/**
 * Translate missing ACF choice labels into a target language and store them.
 *
 * Choice labels live in the field-group configuration, which is global (not
 * per post), so translated labels are stored once per language and reused by
 * every post using the field. Only labels missing from the snapshot are sent
 * to the provider.
 *
 * @param array  $field_objects ACF field objects.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @return void
 */
function fluentor_translate_acf_choice_labels(array $field_objects, $source_language, $target_language)
{
    $target_language = sanitize_key((string) $target_language);
    $source_language = sanitize_key((string) $source_language);
    if ($target_language === '' || $source_language === '' || !function_exists('fluentor_language_exists') || !fluentor_language_exists($target_language)) {
        return;
    }

    $option_key = fluentor_get_acf_choices_translation_key($target_language);
    $snapshot = get_option($option_key, []);
    if (!is_array($snapshot)) {
        $snapshot = [];
    }

    $pending = [];
    foreach ($field_objects as $field) {
        if (!is_array($field) || empty($field['key'])) {
            continue;
        }

        $field_key = (string) $field['key'];
        $known = isset($snapshot[$field_key]) && is_array($snapshot[$field_key]) ? $snapshot[$field_key] : [];

        foreach (fluentor_collect_acf_choice_label_items($field) as $item) {
            $choice_key = substr($item['id'], strpos($item['id'], ':') + 1);
            if (array_key_exists($choice_key, $known)) {
                continue;
            }
            $pending[$item['id']] = $item['value'];
        }
    }

    if (empty($pending) || !function_exists('fluentor_translate_text_items')) {
        return;
    }

    $items = [];
    foreach ($pending as $id => $label) {
        $items[] = ['id' => $id, 'value' => $label];
    }

    $translated = fluentor_translate_text_items($items, $source_language, $target_language, [
        'scope' => 'acf_choice_labels',
    ]);

    foreach ($pending as $id => $label) {
        $translated_label = isset($translated[$id]) ? $translated[$id] : $label;
        $separator = strpos($id, ':');
        if ($separator === false) {
            continue;
        }

        $field_key = substr($id, 0, $separator);
        $choice_key = substr($id, $separator + 1);
        if (!isset($snapshot[$field_key]) || !is_array($snapshot[$field_key])) {
            $snapshot[$field_key] = [];
        }
        $snapshot[$field_key][$choice_key] = $translated_label;
    }

    update_option($option_key, $snapshot, false);
}


/**
 * Replace ACF choice labels with translated values, preserving optgroups.
 *
 * @param array $choices Choices map.
 * @param array $labels Translated labels keyed by choice key.
 * @return array
 */
function fluentor_translate_acf_choices_array(array $choices, array $labels)
{
    foreach ($choices as $choice_key => $choice_label) {
        if (is_array($choice_label)) {
            $choices[$choice_key] = fluentor_translate_acf_choices_array($choice_label, $labels);
        } elseif (is_string($choice_label) && isset($labels[$choice_key])) {
            $choices[$choice_key] = $labels[$choice_key];
        }
    }

    return $choices;
}


/**
 * Swap ACF choice-field labels to the current language at render time.
 *
 * Hooked into acf/load_field. Only affects choice-type fields and only when
 * the current site language differs from the default and a translated-label
 * snapshot exists for that language.
 *
 * @param array $field Field object.
 * @return array
 */
function fluentor_swap_acf_choice_labels_by_language($field)
{
    if (!is_array($field) || empty($field['key'])) {
        return $field;
    }

    $type = isset($field['type']) ? (string) $field['type'] : '';
    if (!in_array($type, ['select', 'radio', 'button_group', 'checkbox', 'true_false'], true)) {
        return $field;
    }

    $current_language = function_exists('fluentor_get_current_language') ? fluentor_get_current_language() : '';
    $default_language = function_exists('fluentor_get_default_language') ? fluentor_get_default_language() : '';
    if ($current_language === '' || $current_language === $default_language) {
        return $field;
    }

    $snapshot = get_option(fluentor_get_acf_choices_translation_key($current_language), []);
    $field_key = (string) $field['key'];
    if (!is_array($snapshot) || empty($snapshot[$field_key]) || !is_array($snapshot[$field_key])) {
        return $field;
    }
    $labels = $snapshot[$field_key];

    if (in_array($type, ['select', 'radio', 'button_group', 'checkbox'], true) && !empty($field['choices']) && is_array($field['choices'])) {
        $field['choices'] = fluentor_translate_acf_choices_array($field['choices'], $labels);
    } elseif ($type === 'true_false') {
        if (!empty($labels['on'])) {
            $field['ui_on_label'] = $labels['on'];
        }
        if (!empty($labels['off'])) {
            $field['ui_off_label'] = $labels['off'];
        }
        if (!empty($labels['message'])) {
            $field['message'] = $labels['message'];
        }
    }

    return $field;
}
if (function_exists('get_field_objects')) {
    add_filter('acf/load_field', 'fluentor_swap_acf_choice_labels_by_language', 20, 1);
}
