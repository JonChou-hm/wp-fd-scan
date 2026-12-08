<?php

/**
 * Form plugin bridge — translated form labels for WPForms, Contact Form 7,
 * and MetForm
 *
 * Architecture note: the SEO plugins and the form plugins are handled very
 * differently. Form content lives outside the post's translatable fields:
 *
 *   - WPForms stores each form as JSON inside the `wpforms` post type's
 *     post_content; the generic tokenizer protects the JSON so it is never
 *     translated as free text.
 *   - Contact Form 7 stores each form as shortcode markup in the
 *     `wpcf7_contact_form` post type; the tokenizer protects the [...] tags.
 *   - MetForm builds forms with Elementor, so its labels live in the
 *     elementor_data of the `metform-form` post type and ARE translated by the
 *     standard Elementor pipeline once that post type is enabled.
 *
 * For WPForms and CF7 this bridge extracts the human-facing labels, translates
 * each unique label once per language (stored in a per-language snapshot), and
 * swaps them at render time through the plugin's own filters. MetForm relies on
 * the Elementor pipeline and only needs its post type enabled; its shortcode
 * references are remapped to the translated form.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Detect form shortcodes in content and return their IDs per plugin.
 *
 * @param string $content Content.
 * @return array Map of plugin => list of form IDs.
 */
function fluentor_detect_form_shortcodes_in_content($content)
{
    $found = [];

    if (is_string($content)) {
        if (preg_match_all('/\[wpforms\s+id=["\']?(\d+)/i', $content, $matches)) {
            $found['wpforms'] = array_values(array_unique(array_map('intval', $matches[1])));
        }
        if (preg_match_all('/\[contact-form-7\s+id=["\']?(\d+)/i', $content, $matches)) {
            $found['cf7'] = array_values(array_unique(array_map('intval', $matches[1])));
        }
        if (preg_match_all('/\[metform[^\]]*form_id=["\']?(\d+)/i', $content, $matches)) {
            $found['metform'] = array_values(array_unique(array_map('intval', $matches[1])));
        }
    }

    return $found;
}


/**
 * Extract the human-facing labels of a WPForms form.
 *
 * @param int $form_id Form ID.
 * @return array
 */
function fluentor_extract_wpforms_labels($form_id)
{
    $form_id = (int) $form_id;
    if ($form_id <= 0) {
        return [];
    }

    $post = get_post($form_id);
    if (!$post instanceof WP_Post || $post->post_type !== 'wpforms') {
        return [];
    }

    $form = json_decode((string) $post->post_content, true);
    if (!is_array($form) && function_exists('wpforms_decode')) {
        $form = wpforms_decode((string) $post->post_content);
    }
    if (!is_array($form)) {
        $form = maybe_unserialize((string) $post->post_content);
    }
    if (!is_array($form)) {
        return [];
    }

    $labels = [];
    if (!empty($form['settings']['form_title']) && is_string($form['settings']['form_title'])) {
        $labels[] = $form['settings']['form_title'];
    }

    if (!empty($form['fields']) && is_array($form['fields'])) {
        foreach ($form['fields'] as $field) {
            if (!is_array($field)) {
                continue;
            }

            foreach (['label', 'description', 'placeholder'] as $key) {
                if (!empty($field[$key]) && is_string($field[$key])) {
                    $labels[] = $field[$key];
                }
            }

            if (!empty($field['choices']) && is_array($field['choices'])) {
                foreach ($field['choices'] as $choice) {
                    if (is_array($choice) && !empty($choice['label']) && is_string($choice['label'])) {
                        $labels[] = $choice['label'];
                    }
                }
            }
        }
    }

    return array_values(array_unique(array_filter(array_map('trim', $labels))));
}


/**
 * Extract the human-facing labels of a Contact Form 7 form.
 *
 * @param int $form_id Form ID.
 * @return array
 */
function fluentor_extract_cf7_labels($form_id)
{
    $form_id = (int) $form_id;
    if ($form_id <= 0 || !function_exists('wpcf7_contact_form')) {
        return [];
    }

    $form = wpcf7_contact_form($form_id);
    if (!$form || !method_exists($form, 'prop')) {
        return [];
    }

    $template = (string) $form->prop('form');
    if ($template === '') {
        return [];
    }

    $labels = [];

    // placeholder="..." / default="..." attributes carry the visible field labels.
    if (preg_match_all('/\b(?:placeholder|default)="([^"]*)"/i', $template, $matches)) {
        foreach ($matches[1] as $label) {
            $label = trim($label);
            if ($label !== '') {
                $labels[] = $label;
            }
        }
    }

    // Quoted option values ([select ... "Option A" "Option B"], [checkbox ...]).
    if (preg_match_all('/"([^"]{1,160})"/', $template, $matches)) {
        foreach ($matches[1] as $label) {
            $label = trim($label);
            if ($label !== '') {
                $labels[] = $label;
            }
        }
    }

    return array_values(array_unique(array_filter(array_map('trim', $labels))));
}


/**
 * Translate missing labels of one form into a language snapshot.
 *
 * @param string $plugin wpforms|cf7.
 * @param int    $form_id Form ID.
 * @param array  $labels Extracted source labels.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @return void
 */
function fluentor_translate_form_labels($plugin, $form_id, array $labels, $source_language, $target_language)
{
    $plugin = sanitize_key((string) $plugin);
    $form_id = (int) $form_id;
    $target_language = sanitize_key((string) $target_language);
    $source_language = sanitize_key((string) $source_language);

    if (!in_array($plugin, ['wpforms', 'cf7'], true) || $form_id <= 0 || empty($labels) || $source_language === '' || $target_language === '' || $source_language === $target_language || !function_exists('fluentor_translate_text_items')) {
        return;
    }

    $option_key = 'fluentor_form_labels_' . $plugin . '_' . $target_language;
    $snapshot = get_option($option_key, []);
    if (!is_array($snapshot)) {
        $snapshot = [];
    }
    $form_map = isset($snapshot[$form_id]) && is_array($snapshot[$form_id]) ? $snapshot[$form_id] : [];

    $pending = [];
    foreach ($labels as $label) {
        if (!array_key_exists($label, $form_map)) {
            $pending[$label] = $label;
        }
    }
    if (empty($pending)) {
        return;
    }

    $items = [];
    foreach ($pending as $original) {
        $items[] = ['id' => (string) $original, 'value' => (string) $original];
    }

    $translated = fluentor_translate_text_items($items, $source_language, $target_language, [
        'scope' => 'form_label',
        'plugin' => $plugin,
        'form_id' => $form_id,
    ]);

    foreach ($pending as $original => $original_value) {
        $form_map[$original] = isset($translated[$original]) && is_string($translated[$original]) ? $translated[$original] : $original_value;
    }

    $snapshot[$form_id] = $form_map;
    update_option($option_key, $snapshot, false);
}


/**
 * Translate the labels of every form referenced by a translated post.
 *
 * Called from fluentor_apply_post_translation_preview() so the snapshots exist
 * before the translated page is visited. Also remaps MetForm shortcodes to the
 * translated form post when one exists.
 *
 * @param int    $source_post_id Source post ID.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @return void
 */
function fluentor_translate_forms_in_post($source_post_id, $source_language, $target_language)
{
    $source_post_id = (int) $source_post_id;
    $source_language = sanitize_key((string) $source_language);
    $target_language = sanitize_key((string) $target_language);
    if ($source_post_id <= 0 || $source_language === '' || $target_language === '' || $source_language === $target_language) {
        return;
    }

    $content = (string) get_post_field('post_content', $source_post_id);
    $excerpt = (string) get_post_field('post_excerpt', $source_post_id);
    $found = fluentor_detect_form_shortcodes_in_content($content . "\n" . $excerpt);

    if (!empty($found['wpforms'])) {
        foreach ($found['wpforms'] as $form_id) {
            fluentor_translate_form_labels('wpforms', $form_id, fluentor_extract_wpforms_labels($form_id), $source_language, $target_language);
        }
    }

    if (!empty($found['cf7'])) {
        foreach ($found['cf7'] as $form_id) {
            fluentor_translate_form_labels('cf7', $form_id, fluentor_extract_cf7_labels($form_id), $source_language, $target_language);
        }
    }

    if (!empty($found['metform'])) {
        $handled = [];
        foreach ($found['metform'] as $form_id) {
            $handled[] = $form_id;
        }
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Detected MetForm forms referenced by translated post.', 'DEBUG', [
                'source_post_id' => $source_post_id,
                'target_language' => $target_language,
                'metform_form_ids' => $handled,
            ]);
        }
    }
}


/**
 * Remap MetForm shortcodes in content to the translated form post.
 *
 * MetForm forms are Elementor-based custom posts; when the metform-form post
 * type is translated, the shortcode must point at the translated sibling so the
 * translated page renders the translated labels.
 *
 * @param string $content Content.
 * @param string $target_language Target language.
 * @return string
 */
function fluentor_remap_metform_shortcode_references($content, $target_language)
{
    if (!is_string($content) || $content === '' || $target_language === '' || !function_exists('fluentor_get_translated_post_id')) {
        return $content;
    }

    return preg_replace_callback('/\[metform([^\]]*?)form_id=["\']?(\d+)([^\]]*?)\]/i', static function ($matches) use ($target_language) {
        $source_form_id = (int) $matches[2];
        $translated_form_id = fluentor_get_translated_post_id($source_form_id, $target_language);
        if ($translated_form_id <= 0 || $translated_form_id === $source_form_id) {
            return $matches[0];
        }

        return '[metform' . $matches[1] . 'form_id="' . $translated_form_id . '"' . $matches[3] . ']';
    }, $content);
}


/**
 * Swap WPForms field labels to the current language at render time.
 *
 * @param array $form_data Form data.
 * @return array
 */
function fluentor_swap_wpforms_labels_by_language($form_data)
{
    if (!is_array($form_data)) {
        return $form_data;
    }

    $form_id = isset($form_data['id']) ? (int) $form_data['id'] : 0;
    if ($form_id <= 0) {
        return $form_data;
    }

    $current_language = function_exists('fluentor_get_current_language') ? fluentor_get_current_language() : '';
    $default_language = function_exists('fluentor_get_default_language') ? fluentor_get_default_language() : '';
    if ($current_language === '' || $current_language === $default_language) {
        return $form_data;
    }

    $snapshot = get_option('fluentor_form_labels_wpforms_' . $current_language, []);
    $map = isset($snapshot[$form_id]) && is_array($snapshot[$form_id]) ? $snapshot[$form_id] : [];
    if (empty($map)) {
        return $form_data;
    }

    if (!empty($form_data['settings']['form_title']) && isset($map[$form_data['settings']['form_title']])) {
        $form_data['settings']['form_title'] = $map[$form_data['settings']['form_title']];
    }

    if (!empty($form_data['fields']) && is_array($form_data['fields'])) {
        foreach ($form_data['fields'] as &$field) {
            if (!is_array($field)) {
                continue;
            }

            foreach (['label', 'description', 'placeholder'] as $key) {
                if (!empty($field[$key]) && isset($map[$field[$key]])) {
                    $field[$key] = $map[$field[$key]];
                }
            }

            if (!empty($field['choices']) && is_array($field['choices'])) {
                foreach ($field['choices'] as &$choice) {
                    if (is_array($choice) && !empty($choice['label']) && isset($map[$choice['label']])) {
                        $choice['label'] = $map[$choice['label']];
                    }
                }
                unset($choice);
            }
        }
        unset($field);
    }

    return $form_data;
}
if (function_exists('get_post_type')) {
    add_filter('wpforms_frontend_form_data', 'fluentor_swap_wpforms_labels_by_language', 20, 1);
}


/**
 * Swap Contact Form 7 labels to the current language at render time.
 *
 * The rendered form HTML is passed through the stored per-language label map
 * (exact-string replacement), so placeholder/option/submit labels appear in the
 * current language.
 *
 * @param string $output Form HTML.
 * @return string
 */
function fluentor_swap_cf7_labels_by_language($output)
{
    $current_language = function_exists('fluentor_get_current_language') ? fluentor_get_current_language() : '';
    $default_language = function_exists('fluentor_get_default_language') ? fluentor_get_default_language() : '';
    if ($current_language === '' || $current_language === $default_language) {
        return $output;
    }

    $form = function_exists('wpcf7_get_current_contact_form') ? wpcf7_get_current_contact_form() : null;
    if (!$form || !method_exists($form, 'id')) {
        return $output;
    }

    $form_id = (int) $form->id();
    if ($form_id <= 0) {
        return $output;
    }

    $snapshot = get_option('fluentor_form_labels_cf7_' . $current_language, []);
    $map = isset($snapshot[$form_id]) && is_array($snapshot[$form_id]) ? $snapshot[$form_id] : [];
    if (empty($map)) {
        return $output;
    }

    return strtr((string) $output, $map);
}
if (function_exists('get_post_type')) {
    add_filter('wpcf7_form_elements', 'fluentor_swap_cf7_labels_by_language', 20, 1);
}
