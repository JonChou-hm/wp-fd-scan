<?php

/**
 * Pods relationship (pick field) remapping for translation
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return Pods "pick" fields for the pod matching a post's content type.
 *
 * Only pick fields that reference post types or taxonomies are returned;
 * these store referenced IDs that should follow the translation to the
 * target-language sibling instead of pointing back at the source post.
 *
 * @param int $post_id Post ID.
 * @return array Map of field name => array{type:string,pick_val:string,multi:bool}.
 */
function fluentor_get_pods_pick_fields($post_id)
{
    static $cache = [];

    $post_type = (string) get_post_type($post_id);
    if ($post_type === '') {
        return [];
    }
    if (array_key_exists($post_type, $cache)) {
        return $cache[$post_type];
    }

    $cache[$post_type] = [];

    if (!function_exists('pods') || !class_exists('Pods')) {
        return $cache[$post_type];
    }

    try {
        $pod = pods($post_type);
        if (!is_object($pod) || !method_exists($pod, 'fields')) {
            return $cache[$post_type];
        }

        $fields = $pod->fields();
        if (!is_array($fields)) {
            return $cache[$post_type];
        }

        foreach ($fields as $field_name => $field) {
            if (!is_array($field) || empty($field['type']) || (string) $field['type'] !== 'pick') {
                continue;
            }

            $pick_object = isset($field['pick_object']) ? (string) $field['pick_object'] : '';
            $pick_val = isset($field['pick_val']) ? (string) $field['pick_val'] : '';

            if ($pick_object === 'post_type' || strpos($pick_object, 'post_type:') === 0) {
                if ($pick_val === '' && strpos($pick_object, ':') !== false) {
                    $pick_val = substr($pick_object, strpos($pick_object, ':') + 1);
                }
                if ($pick_val === '') {
                    $pick_val = $post_type;
                }

                $cache[$post_type][(string) $field_name] = [
                    'type' => 'post_type',
                    'pick_val' => $pick_val,
                    'multi' => !empty($field['pick_format_type']) && (string) $field['pick_format_type'] === 'multi',
                ];
            } elseif ($pick_object === 'taxonomy' || strpos($pick_object, 'taxonomy:') === 0) {
                if ($pick_val === '' && strpos($pick_object, ':') !== false) {
                    $pick_val = substr($pick_object, strpos($pick_object, ':') + 1);
                }

                $cache[$post_type][(string) $field_name] = [
                    'type' => 'taxonomy',
                    'pick_val' => $pick_val,
                    'multi' => !empty($field['pick_format_type']) && (string) $field['pick_format_type'] === 'multi',
                ];
            } elseif ($pick_object === 'media' && function_exists('fluentor_media_translations_enabled') && fluentor_media_translations_enabled()) {
                // Attachment pick: remap to the translated media sibling when
                // multilingual media is enabled; otherwise keep the shared asset.
                $cache[$post_type][(string) $field_name] = [
                    'type' => 'post_type',
                    'pick_val' => 'attachment',
                    'multi' => !empty($field['pick_format_type']) && (string) $field['pick_format_type'] === 'multi',
                ];
            }
        }
    } catch (Exception $exception) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
        // Pods is not available for this content type; no pick fields to remap.
    }

    return $cache[$post_type];
}


/**
 * Remap Pods relationship (pick) field values to target-language siblings.
 *
 * Each referenced post/term ID is resolved to its translated counterpart in
 * the target language when one exists; otherwise the source ID is preserved.
 * Call with an empty target language to collect the signature payload only.
 *
 * @param int    $post_id Post ID.
 * @param string $target_language Target language code.
 * @return array
 */
function fluentor_remap_pods_relationship_meta($post_id, $target_language)
{
    $fields = fluentor_get_pods_pick_fields($post_id);
    if (empty($fields)) {
        return [
            'translated_meta' => [],
            'diffs' => [],
            'signature_payload' => [],
        ];
    }

    $translated_meta = [];
    $diffs = [];
    $signature_payload = [];

    foreach ($fields as $field_name => $field) {
        $raw = get_post_meta($post_id, $field_name, true);
        if ($raw === '' || $raw === null || $raw === false) {
            continue;
        }

        $was_multi = is_array($raw);
        // Pods can store a multi-value pick as a serialized array OR, in some
        // configurations, as a comma-separated string — handle both.
        $comma_separated = !$was_multi && !empty($field['multi']) && is_string($raw) && strpos($raw, ',') !== false;
        $signature_payload[$field_name] = $raw;

        if ($target_language === '') {
            continue;
        }

        if ($comma_separated) {
            $values = array_map('trim', explode(',', $raw));
        } elseif ($was_multi) {
            $values = array_values($raw);
        } else {
            $values = [$raw];
        }
        $remapped = [];

        foreach ($values as $value) {
            if (!is_numeric($value) || (int) $value <= 0) {
                $remapped[] = $value;
                continue;
            }

            $reference_id = (int) $value;
            $resolved = 0;

            if ($field['type'] === 'taxonomy') {
                if (function_exists('fluentor_get_translated_term_id')) {
                    $resolved = fluentor_get_translated_term_id($reference_id, $target_language, $field['pick_val']);
                }
            } elseif (function_exists('fluentor_get_translated_post_id')) {
                $resolved = fluentor_get_translated_post_id($reference_id, $target_language);
            }

            $remapped[] = $resolved > 0 ? $resolved : $reference_id;
        }

        if ($comma_separated) {
            $output = implode(',', $remapped);
            $unchanged = ($output === $raw);
        } elseif ($was_multi) {
            $output = $remapped;
            $unchanged = ($output === $raw);
        } else {
            $output = $remapped[0];
            $unchanged = ((string) $output === (string) $raw);
        }

        if ($unchanged) {
            continue;
        }

        $translated_meta[$field_name] = [$output];
        $diffs[] = [
            'path' => 'pods > ' . $field_name,
            'before' => (string) (is_array($raw) ? implode(', ', array_map('strval', $raw)) : $raw),
            'after' => (string) (is_array($output) ? implode(', ', array_map('strval', $output)) : $output),
        ];
    }

    return [
        'translated_meta' => $translated_meta,
        'diffs' => $diffs,
        'signature_payload' => $signature_payload,
    ];
}
