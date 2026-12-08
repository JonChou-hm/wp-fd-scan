<?php

/**
 * Translation metrics, preflight, and log context
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Build a labeled Elementor diff path.
 *
 * @param array $data Elementor data.
 * @param array $path Raw path.
 * @return string
 */
function fluentor_describe_elementor_item_path(array $data, array $path) {
    $current = $data;
    $widget_type = '';
    $last_key = '';

    foreach ($path as $segment) {
        if (is_array($current)) {
            if (isset($current['widgetType']) && is_string($current['widgetType'])) {
                $widget_type = (string) $current['widgetType'];
            } elseif (isset($current['elType']) && is_string($current['elType']) && $widget_type === '') {
                $widget_type = (string) $current['elType'];
            }

            if (is_string($segment)) {
                $last_key = $segment;
            }

            if (array_key_exists($segment, $current)) {
                $current = $current[$segment];
                continue;
            }
        }

        break;
    }

    $labels = [];
    if ($widget_type !== '') {
        $labels[] = str_replace(['_', '-'], ' ', ucwords($widget_type, '_-')) . ' widget';
    }

    $normalized_key = strtolower($last_key);
    if ($normalized_key !== '') {
        if (strpos($normalized_key, 'accordion') !== false || strpos($normalized_key, 'toggle') !== false || strpos($normalized_key, 'tab') !== false) {
            $labels[] = __('FAQ / accordion content', 'fluentor');
        } elseif (strpos($normalized_key, 'title') !== false) {
            $labels[] = __('Title', 'fluentor');
        } elseif (strpos($normalized_key, 'content') !== false || strpos($normalized_key, 'text') !== false || strpos($normalized_key, 'editor') !== false) {
            $labels[] = __('Content', 'fluentor');
        }
    }

    $labels[] = implode(' > ', $path);
    return implode(' | ', array_filter($labels));
}


/**
 * Collect preflight metrics for Elementor content.
 *
 * @param array $elementor_data Elementor data.
 * @return array
 */
function fluentor_get_elementor_translation_metrics(array $elementor_data) {
    $items = [];
    fluentor_collect_elementor_translatable_items($elementor_data, $items);

    $metrics = [
        'item_count' => count($items),
        'char_count' => 0,
        'largest_item_chars' => 0,
        'oversized_item_count' => 0,
        'accordion_item_count' => 0,
    ];
    $thresholds = fluentor_get_translation_size_thresholds();

    foreach ($items as $item) {
        $value = isset($item['value']) ? (string) $item['value'] : '';
        $length = strlen($value);
        $metrics['char_count'] += $length;
        $metrics['largest_item_chars'] = max($metrics['largest_item_chars'], $length);
        if ($length > $thresholds['oversized_item_chars']) {
            $metrics['oversized_item_count']++;
        }

        $item_key = strtolower((string) ($item['key'] ?? ''));
        if (strpos($item_key, 'accordion') !== false || strpos($item_key, 'tab') !== false || strpos($item_key, 'toggle') !== false) {
            $metrics['accordion_item_count']++;
        }
    }

    return $metrics;
}


/**
 * Collect preflight metrics for a source post.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function fluentor_get_post_translation_preflight_metrics($post_id) {
    $post = get_post($post_id);
    if (!$post instanceof WP_Post) {
        return [
            'item_count' => 0,
            'char_count' => 0,
            'largest_item_chars' => 0,
            'oversized_item_count' => 0,
            'accordion_item_count' => 0,
            'requires_segmentation' => false,
            'supports_accordion' => false,
        ];
    }

    $thresholds = fluentor_get_translation_size_thresholds();
    $metrics = [
        'item_count' => 0,
        'char_count' => 0,
        'largest_item_chars' => 0,
        'oversized_item_count' => 0,
        'accordion_item_count' => 0,
    ];

    foreach (['post_title', 'post_excerpt', 'post_content'] as $field) {
        $value = (string) $post->{$field};
        if (trim($value) === '') {
            continue;
        }

        $length = strlen($value);
        $metrics['item_count']++;
        $metrics['char_count'] += $length;
        $metrics['largest_item_chars'] = max($metrics['largest_item_chars'], $length);
        if ($length > $thresholds['oversized_item_chars']) {
            $metrics['oversized_item_count']++;
        }
    }

    $elementor_data = fluentor_decode_elementor_data(get_post_meta($post_id, '_elementor_data', true));
    if (is_array($elementor_data)) {
        $elementor_metrics = fluentor_get_elementor_translation_metrics($elementor_data);
        foreach (['item_count', 'char_count', 'oversized_item_count', 'accordion_item_count'] as $metric_key) {
            $metrics[$metric_key] += $elementor_metrics[$metric_key];
        }
        $metrics['largest_item_chars'] = max($metrics['largest_item_chars'], $elementor_metrics['largest_item_chars']);
    }

    $metrics['requires_segmentation'] = $metrics['oversized_item_count'] > 0;
    $metrics['supports_accordion'] = $metrics['accordion_item_count'] > 0;

    return $metrics;
}


/**
 * Collect preflight metrics for a translation batch selection.
 *
 * @param array $post_ids Selected post IDs.
 * @param array $target_languages Selected target languages.
 * @return array
 */
function fluentor_get_translation_batch_preflight(array $post_ids, array $target_languages) {
    $thresholds = fluentor_get_translation_size_thresholds();
    $summary = [
        'pair_count' => 0,
        'item_count' => 0,
        'char_count' => 0,
        'largest_item_chars' => 0,
        'oversized_item_count' => 0,
        'accordion_item_count' => 0,
        'requires_segmentation' => false,
        'requires_background' => false,
        'supports_accordion' => false,
    ];

    $target_multiplier = max(1, count(array_filter(array_map('sanitize_key', $target_languages))));
    foreach (array_values(array_unique(array_map('intval', $post_ids))) as $post_id) {
        $metrics = fluentor_get_post_translation_preflight_metrics($post_id);
        $summary['pair_count'] += $target_multiplier;
        $summary['item_count'] += $metrics['item_count'] * $target_multiplier;
        $summary['char_count'] += $metrics['char_count'] * $target_multiplier;
        $summary['largest_item_chars'] = max($summary['largest_item_chars'], $metrics['largest_item_chars']);
        $summary['oversized_item_count'] += $metrics['oversized_item_count'] * $target_multiplier;
        $summary['accordion_item_count'] += $metrics['accordion_item_count'] * $target_multiplier;
        $summary['supports_accordion'] = $summary['supports_accordion'] || !empty($metrics['supports_accordion']);
    }

    $summary['requires_segmentation'] = $summary['largest_item_chars'] > $thresholds['oversized_item_chars'];
    $summary['requires_background'] = (
        $summary['pair_count'] >= $thresholds['large_job_pairs'] ||
        $summary['char_count'] >= $thresholds['large_job_chars'] ||
        $summary['item_count'] >= $thresholds['large_job_items'] ||
        $summary['requires_segmentation']
    );

    return $summary;
}


/**
 * Return a compact debug context for translation provider logging.
 *
 * @param string $provider Provider name.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $config Provider config.
 * @param array  $context Request context.
 * @param array  $extra Extra fields.
 * @return array
 */
function fluentor_get_translation_log_context($provider, $source_language, $target_language, array $config, array $context = [], array $extra = []) {
    $safe_context = $context;
    if (isset($safe_context['texts'])) {
        unset($safe_context['texts']);
    }

    return array_merge([
        'provider' => (string) $provider,
        'model' => isset($config['model']) ? (string) $config['model'] : '',
        'source_language' => (string) $source_language,
        'target_language' => (string) $target_language,
        'text_count' => isset($extra['text_count']) ? (int) $extra['text_count'] : 0,
        'context' => $safe_context,
    ], $extra);
}


/**
 * Return a safe response excerpt for debug logging.
 *
 * @param string $body Raw response body.
 * @param int    $limit Max length.
 * @return string
 */
function fluentor_get_translation_response_excerpt($body, $limit = 1200) {
    $body = trim((string) $body);
    if ($body === '') {
        return '';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($body, 0, $limit);
    }

    return substr($body, 0, $limit);
}
