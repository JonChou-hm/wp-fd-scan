<?php

/**
 * Provider request dispatch, retry, and batch translation
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Dispatch a provider request without chunking or cache logic.
 *
 * @param array  $texts Texts.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $context Context.
 * @return array
 */
function fluentor_dispatch_translation_provider_request(array $texts, $source_language, $target_language, array $context = [])
{
    $config = fluentor_get_translation_provider_config();
    $entry = fluentor_get_translation_provider($config['provider']);

    if (!$entry || empty($entry['translate']) || !is_callable($entry['translate'])) {
        /* translators: %s: translation provider name */
        $message = sprintf(__('The %s provider does not expose a translation endpoint.', 'fluentor'), ucfirst($config['provider']));
        throw new Exception($message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Message is rendered safely via jQuery .text() in the JSON response.
    }

    return call_user_func($entry['translate'], $texts, $source_language, $target_language, $config, $context);
}


/**
 * Dispatch one provider HTTP request with a single retry on transient failures.
 *
 * @param callable $dispatch_fn Zero-argument callable executing wp_remote_post().
 * @param string   $provider Provider name.
 * @param string   $source_language Source language.
 * @param string   $target_language Target language.
 * @param array    $config Provider config.
 * @param array    $context Request context.
 * @return array|WP_Error
 */
function fluentor_dispatch_translation_with_retry(callable $dispatch_fn, $provider, $source_language, $target_language, array $config, array $context = [])
{
    $response = $dispatch_fn();

    $provider_entry = function_exists('fluentor_get_translation_provider') ? fluentor_get_translation_provider($provider) : null;
    $retryable = $provider_entry ? !empty($provider_entry['retryable']) : false;
    if (!$retryable || is_wp_error($response)) {
        return $response;
    }

    $status_code = (int) wp_remote_retrieve_response_code($response);
    if ($status_code !== 429 && $status_code < 500) {
        return $response;
    }

    $retry_limit = (int) apply_filters('fluentor_translation_retry_limit', 1);
    if ($retry_limit < 1) {
        return $response;
    }

    // Backoff delay is configurable so hosts can shorten it (or drop retries) to
    // keep admin/AJAX requests snappy; capped at 10s to bound worst-case latency.
    // DeepL's free tier rate-limits aggressively, so it benefits from the same
    // single-retry-on-429/5xx treatment as the LLM providers during batch runs.
    $default_delay = ($status_code === 429) ? 3 : 2;
    $sleep_seconds = min(10, max(1, (int) apply_filters('fluentor_translation_retry_backoff_seconds', $default_delay, $provider, $status_code)));

    fluentor_add_debug_log(
        'AI translation request returned a transient error — retrying after backoff.',
        'WARN',
        fluentor_get_translation_log_context($provider, $source_language, $target_language, $config, $context, [
            'status_code' => $status_code,
            'sleep_seconds' => $sleep_seconds,
            'retry_limit' => $retry_limit,
        ])
    );

    sleep($sleep_seconds);

    return $dispatch_fn();
}


/**
 * Translate rich text while preserving markup.
 *
 * @param string $text Text.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $context Request context.
 * @return string
 * @throws Exception When provider call fails.
 */
function fluentor_translate_single_text($text, $source_language, $target_language, array $context = [])
{
    $translated = fluentor_translate_text_items([
        [
            'id' => 'single',
            'value' => (string) $text,
            'context' => $context,
        ],
    ], $source_language, $target_language, $context);

    return isset($translated['single']) ? $translated['single'] : (string) $text;
}


/**
 * Route translation to the active provider.
 *
 * @param array  $texts Texts.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $context Request context.
 * @return array
 * @throws Exception When the provider fails.
 */
function fluentor_translate_texts_with_provider(array $texts, $source_language, $target_language, array $context = [])
{
    $texts = array_values(array_map('strval', $texts));
    if (empty($texts)) {
        return [];
    }

    $config = fluentor_get_translation_provider_config();
    if ($config['api_key'] === '') {
        $message = __('The selected translation provider does not have an API key configured.', 'fluentor');
        fluentor_set_last_translation_provider_error($config['provider'], $message);
        throw new Exception($message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Message is rendered safely via jQuery .text() in the JSON response.
    }
    $start = microtime(true);
    $results = [];
    $uncached_items = [];
    $uncached_lookup = [];
    $cache_hits = 0;
    $total_chars = 0;
    $cache_disabled = !empty($context['disable_cache']);

    foreach ($texts as $index => $text) {
        $total_chars += strlen($text);
        $cache_key = fluentor_get_translation_cache_key($config, $source_language, $target_language, $text, !empty($context['html_mode']));
        if (!$cache_disabled) {
            $cached = fluentor_get_cached_translation($cache_key);
            if ($cached !== null) {
                $results[$index] = $cached;
                $cache_hits++;
                continue;
            }
        }

        if (!isset($uncached_lookup[$cache_key])) {
            $uncached_lookup[$cache_key] = [
                'indexes' => [],
                'text' => $text,
                'cache_key' => $cache_key,
                'request_id' => 'text_' . $index,
            ];
        }

        $uncached_lookup[$cache_key]['indexes'][] = $index;
    }

    $uncached_items = array_values($uncached_lookup);
    $chunk_limits = fluentor_get_translation_chunk_limits($config['provider'], $context);
    $chunks = fluentor_chunk_translation_items($uncached_items, $chunk_limits['max_items'], $chunk_limits['max_weight']);
    $usage = [];
    $source_fallback_ids = [];

    foreach ($chunks as $chunk_index => $chunk) {
        $chunk_texts = array_values(array_map(static function ($item) {
            return $item['text'];
        }, $chunk));
        $chunk_start = microtime(true);
        $response = [];
        $provider_entry = function_exists('fluentor_get_translation_provider') ? fluentor_get_translation_provider($config['provider']) : null;
        if ($provider_entry && !empty($provider_entry['chunked_recovery']) && function_exists('fluentor_translate_gemini_chunk_with_recovery')) {
            $chunk_result = fluentor_translate_gemini_chunk_with_recovery($chunk, $source_language, $target_language, $context, $config, $chunk_index);
            $response = $chunk_result['translations'];
            if (!empty($chunk_result['usage'])) {
                $usage = array_merge($usage, $chunk_result['usage']);
            }
            if (!empty($chunk_result['fallback_ids'])) {
                $source_fallback_ids = array_merge($source_fallback_ids, $chunk_result['fallback_ids']);
            }
        } else {
            $response = fluentor_dispatch_translation_provider_request($chunk_texts, $source_language, $target_language, $context);

            $expected_count = count($chunk_texts);
            $received_count = count($response);
            $count_difference = abs($expected_count - $received_count);

            if ($received_count !== $expected_count) {
                if ($count_difference !== 1) {
                    /* translators: %s: translation provider name */
                    $message = sprintf(__('%s returned an incomplete translation batch. Check the Debug Log for details.', 'fluentor'), ucfirst($config['provider']));
                    fluentor_add_debug_log(
                        'AI translation batch returned a mismatched translation count — mismatch is severe, aborting chunk.',
                        'ERROR',
                        fluentor_get_translation_log_context($config['provider'], $source_language, $target_language, $config, $context, [
                            'text_count' => $expected_count,
                            'translated_count' => $received_count,
                            'expected_count' => $expected_count,
                            'received_count' => $received_count,
                            'count_difference' => $count_difference,
                            'chunk_index' => $chunk_index,
                        ])
                    );
                    fluentor_set_last_translation_provider_error($config['provider'], $message, ['chunk_index' => $chunk_index]);
                    throw new Exception($message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Message is rendered safely via jQuery .text() in the JSON response.
                }

                fluentor_add_debug_log(
                    'AI translation batch returned a mismatched translation count — attempting off-by-one alignment.',
                    'WARN',
                    fluentor_get_translation_log_context($config['provider'], $source_language, $target_language, $config, $context, [
                        'text_count' => $expected_count,
                        'translated_count' => $received_count,
                        'expected_count' => $expected_count,
                        'received_count' => $received_count,
                        'count_difference' => $count_difference,
                        'chunk_index' => $chunk_index,
                    ])
                );

                $response = array_values($response);
                if ($received_count < $expected_count) {
                    $response = array_pad($response, $expected_count, null);
                } else {
                    $response = array_slice($response, 0, $expected_count);
                }
            }
        }

        foreach ($chunk as $offset => $item) {
            $has_response_value = array_key_exists($offset, $response) && $response[$offset] !== null;
            $translation = $has_response_value ? (string) $response[$offset] : $item['text'];
            foreach ($item['indexes'] as $index) {
                $results[$index] = $translation;
            }
            if ($has_response_value && !$cache_disabled) {
                fluentor_set_cached_translation($item['cache_key'], $translation);
            }
        }

        $provider_entry_usage = function_exists('fluentor_get_translation_provider') ? fluentor_get_translation_provider($config['provider']) : null;
        if ((!$provider_entry_usage || empty($provider_entry_usage['chunked_recovery'])) && isset($response['_usage']) && is_array($response['_usage'])) {
            $usage[] = $response['_usage'];
        }

        fluentor_add_debug_log(
            'AI translation batch completed.',
            'DEBUG',
            fluentor_get_translation_log_context($config['provider'], $source_language, $target_language, $config, $context, [
                'text_count' => count($chunk_texts),
                'chunk_index' => $chunk_index,
                'duration_ms' => (int) round((microtime(true) - $chunk_start) * 1000),
                'char_count' => array_sum(array_map('strlen', $chunk_texts)),
            ])
        );
    }

    ksort($results);
    if (!empty($source_fallback_ids)) {
        $fallback_ids = array_values(array_unique(array_map('strval', $source_fallback_ids)));
        fluentor_add_debug_log(
            'AI translation completed with preserved source segments after Gemini recovery fallbacks.',
            'WARN',
            fluentor_get_translation_log_context($config['provider'], $source_language, $target_language, $config, $context, [
                'text_count' => count($texts),
                'preserved_source_segment_count' => count($fallback_ids),
                'preserved_source_segment_ids' => $fallback_ids,
            ])
        );
    }

    fluentor_add_debug_log(
        'AI translation request finished.',
        'INFO',
        fluentor_get_translation_log_context($config['provider'], $source_language, $target_language, $config, $context, [
            'text_count' => count($texts),
            'cache_hits' => $cache_hits,
            'cache_misses' => count($uncached_items),
            'chunk_count' => count($chunks),
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
            'char_count' => $total_chars,
            'usage' => $usage,
            'preserved_source_segment_count' => count(array_unique(array_map('strval', $source_fallback_ids))),
        ])
    );

    // Tally what this request actually sent and what the provider reported, so
    // the dashboard can show usage even for providers without a usage API.
    $sent_characters = 0;
    foreach ($uncached_items as $uncached_item) {
        $sent_characters += strlen(isset($uncached_item['text']) ? (string) $uncached_item['text'] : '');
    }
    if (function_exists('fluentor_record_provider_usage')) {
        fluentor_record_provider_usage($config['provider'], $sent_characters, $usage);
    }

    fluentor_clear_last_translation_provider_error();
    return array_values($results);
}


/**
 * Translate multiple text items while preserving markup and placeholders.
 *
 * @param array  $items Text items.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $context Base context.
 * @return array
 */
function fluentor_translate_text_items(array $items, $source_language, $target_language, array $context = [])
{
    $config = fluentor_get_translation_provider_config();
    $prepared_items = [];
    $requests = [];
    $thresholds = fluentor_get_translation_size_thresholds();
    $segment_limit = $thresholds['segment_weight'];

    $provider_entry = function_exists('fluentor_get_translation_provider') ? fluentor_get_translation_provider($config['provider']) : null;
    if ($provider_entry && !empty($provider_entry['is_llm'])) {
        $segment_limit = min($segment_limit, (int) $thresholds['max_llm_item_chars']);
    }

    foreach ($items as $item) {
        $item_id = isset($item['id']) ? (string) $item['id'] : (string) count($prepared_items);
        $value = isset($item['value']) ? (string) $item['value'] : '';
        $prepared_items[$item_id] = [
            'segments' => [],
            'original' => $value,
        ];

        foreach (fluentor_split_html_segments($value) as $segment_index => $segment) {
            if (fluentor_is_raw_translation_segment($segment)) {
                $prepared_items[$item_id]['segments'][$segment_index] = [
                    'type' => 'raw',
                    'value' => $segment,
                ];
                continue;
            }

            $subsegments = fluentor_segment_text_for_translation($segment, $segment_limit);
            $prepared_items[$item_id]['segments'][$segment_index] = [
                'type' => 'text',
                'parts' => $subsegments,
            ];

            foreach ($subsegments as $part_index => $part) {
                $prepared = fluentor_prepare_text_for_translation($part, $config);
                if (trim($prepared['text']) === '') {
                    continue;
                }

                $requests[] = [
                    'item_id' => $item_id,
                    'segment_index' => $segment_index,
                    'part_index' => $part_index,
                    'original_text' => $part,
                    'text' => $prepared['text'],
                    'placeholders' => $prepared['placeholders'],
                    'cache_key' => fluentor_get_translation_cache_key($config, $source_language, $target_language, $prepared['text'], true),
                ];
            }
        }
    }

    if (!empty($requests)) {
        $responses = fluentor_translate_texts_with_provider(
            array_values(array_map(static function ($request) {
                return $request['text'];
            }, $requests)),
            $source_language,
            $target_language,
            array_merge($context, [
                'html_mode' => true,
                'item_count' => count($items),
            ])
        );

        foreach ($requests as $index => $request) {
            $fallback = $prepared_items[$request['item_id']]['segments'][$request['segment_index']]['parts'][$request['part_index']];
            $translated = isset($responses[$index]) ? $responses[$index] : $fallback;
            $restored = fluentor_restore_translated_text($translated, $request['placeholders']);

            if (!empty($request['placeholders'])) {
                $validation = fluentor_validate_translated_placeholders($translated, $restored, $request['placeholders']);

                if (!$validation['is_valid']) {
                    $initial_translated_excerpt = fluentor_get_translation_response_excerpt($translated, 300);
                    $initial_restored_excerpt = fluentor_get_translation_response_excerpt($restored, 300);
                    fluentor_delete_cached_translation($request['cache_key']);

                    $retry_translated = (string) $request['original_text'];
                    $retry_restored = (string) $request['original_text'];
                    $retry_validation = [
                        'is_valid' => false,
                        'missing_placeholders' => $validation['missing_placeholders'],
                    ];

                    try {
                        $retry_responses = fluentor_translate_texts_with_provider(
                            [$request['text']],
                            $source_language,
                            $target_language,
                            array_merge($context, [
                                'html_mode' => true,
                                'disable_cache' => true,
                                'item_count' => 1,
                                'placeholder_retry' => true,
                            ])
                        );
                        $retry_translated = isset($retry_responses[0]) ? (string) $retry_responses[0] : (string) $request['original_text'];
                        $retry_restored = fluentor_restore_translated_text($retry_translated, $request['placeholders']);
                        $retry_validation = fluentor_validate_translated_placeholders($retry_translated, $retry_restored, $request['placeholders']);
                    } catch (Throwable $throwable) {
                        $retry_validation['retry_error'] = $throwable->getMessage();
                    }

                    if ($retry_validation['is_valid']) {
                        fluentor_set_cached_translation($request['cache_key'], $retry_translated);
                        $translated = $retry_translated;
                        $restored = $retry_restored;
                    } else {
                        $translated = (string) $request['original_text'];
                        $restored = (string) $request['original_text'];
                    }

                    fluentor_add_debug_log(
                        'Placeholder round-trip verification failed — some protected tokens were dropped or mutated by the provider.',
                        'WARN',
                        [
                            'provider' => $config['provider'],
                            'item_id' => $request['item_id'],
                            'segment_index' => $request['segment_index'],
                            'part_index' => $request['part_index'],
                            'missing_placeholders' => $validation['missing_placeholders'],
                            'translated_excerpt' => $initial_translated_excerpt,
                            'restored_excerpt' => $initial_restored_excerpt,
                            'retry_missing_placeholders' => $retry_validation['missing_placeholders'],
                            'retry_error' => isset($retry_validation['retry_error']) ? (string) $retry_validation['retry_error'] : '',
                            'used_source_fallback' => !$retry_validation['is_valid'],
                        ]
                    );
                }
            }

            $prepared_items[$request['item_id']]['segments'][$request['segment_index']]['parts'][$request['part_index']] = $restored;
        }
    }

    $translated_items = [];
    foreach ($prepared_items as $item_id => $prepared_item) {
        $segment_output = [];
        foreach ($prepared_item['segments'] as $segment) {
            if (!is_array($segment)) {
                $segment_output[] = (string) $segment;
                continue;
            }

            if (($segment['type'] ?? '') === 'raw') {
                $segment_output[] = isset($segment['value']) ? (string) $segment['value'] : '';
                continue;
            }

            $segment_output[] = implode('', isset($segment['parts']) && is_array($segment['parts']) ? $segment['parts'] : []);
        }

        $translated_items[$item_id] = implode('', $segment_output);
    }

    return $translated_items;
}
