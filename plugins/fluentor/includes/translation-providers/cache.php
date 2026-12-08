<?php

/**
 * Translation cache, weight estimation, and chunking
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Build a cache key for one translated fragment.
 *
 * @param array  $config Provider config.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param string $text Text.
 * @param bool   $html_mode HTML mode.
 * @return string
 */
function fluentor_get_translation_cache_key(array $config, $source_language, $target_language, $text, $html_mode = false)
{
    return 'fluentor_tr_' . md5(wp_json_encode([
        'provider' => $config['provider'],
        'model' => $config['model'],
        'source_language' => (string) $source_language,
        'target_language' => (string) $target_language,
        'html_mode' => !empty($html_mode) ? 1 : 0,
        'text' => (string) $text,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}


/**
 * Read a cached translation.
 *
 * @param string $cache_key Cache key.
 * @return string|null
 */
function fluentor_get_cached_translation($cache_key)
{
    $cached = get_transient($cache_key);
    return is_string($cached) ? $cached : null;
}


/**
 * Store a cached translation.
 *
 * @param string $cache_key Cache key.
 * @param string $translation Translation.
 * @return void
 */
function fluentor_set_cached_translation($cache_key, $translation)
{
    set_transient($cache_key, (string) $translation, 30 * DAY_IN_SECONDS);
}


/**
 * Delete one cached translation.
 *
 * @param string $cache_key Cache key.
 * @return void
 */
function fluentor_delete_cached_translation($cache_key)
{
    delete_transient((string) $cache_key);
}


/**
 * Estimate translation batch weight.
 *
 * @param string $text Text.
 * @return int
 */
function fluentor_estimate_translation_weight($text)
{
    return max(1, strlen((string) $text));
}


/**
 * Chunk translation items to keep requests predictable.
 *
 * @param array $items Items.
 * @param int   $max_items Max item count.
 * @param int   $max_weight Max total weight.
 * @return array
 */
function fluentor_chunk_translation_items(array $items, $max_items = 25, $max_weight = 5000)
{
    $chunks = [];
    $current_chunk = [];
    $current_weight = 0;

    foreach ($items as $item) {
        $item_weight = fluentor_estimate_translation_weight(isset($item['text']) ? $item['text'] : '');
        $would_overflow = !empty($current_chunk) && (
            count($current_chunk) >= $max_items ||
            ($current_weight + $item_weight) > $max_weight
        );

        if ($would_overflow) {
            $chunks[] = $current_chunk;
            $current_chunk = [];
            $current_weight = 0;
        }

        $current_chunk[] = $item;
        $current_weight += $item_weight;
    }

    if (!empty($current_chunk)) {
        $chunks[] = $current_chunk;
    }

    return $chunks;
}


/**
 * Return provider-aware translation chunk limits.
 *
 * Both values are filterable so sites can tune how much text is sent to a
 * provider per API call. Raising the item cap dramatically cuts the number of
 * round-trips (and wall time) for catalogs of short strings (e.g. PO files),
 * while the character weight guard keeps each call's payload bounded for
 * longer-form content.
 *
 * @param string $provider Provider.
 * @param array  $context Translation context.
 * @return array{max_items:int,max_weight:int}
 */
function fluentor_get_translation_chunk_limits($provider, array $context = [])
{
    $provider = sanitize_key((string) $provider);
    $html_mode = !empty($context['html_mode']);

    $entry = fluentor_get_translation_provider($provider);
    if ($entry && !empty($entry['chunk_limits']) && is_array($entry['chunk_limits'])) {
        $limits = $entry['chunk_limits'];
        $max_items = (int) ($html_mode ? ($limits['html']['max_items'] ?? 25) : ($limits['plain']['max_items'] ?? 25));
        $max_weight = (int) ($html_mode ? ($limits['html']['max_weight'] ?? 5000) : ($limits['plain']['max_weight'] ?? 5000));
    } else {
        $max_items = $html_mode ? 18 : 30;
        $max_weight = $html_mode ? 3500 : 5500;
    }

    /**
     * Filter the maximum number of translation items sent to a provider per API call.
     *
     * @since 1.0.0
     *
     * @param int    $max_items  Maximum translation items per API call.
     * @param string $provider   Provider id (deepl, gemini, ...).
     * @param bool   $html_mode  Whether the items contain HTML markup.
     */
    $max_items = (int) apply_filters('fluentor_translation_chunk_max_items', $max_items, $provider, $html_mode);

    /**
     * Filter the maximum combined character weight sent to a provider per API call.
     *
     * @since 1.0.0
     *
     * @param int    $max_weight Maximum combined characters per API call.
     * @param string $provider   Provider id (deepl, gemini, ...).
     * @param bool   $html_mode  Whether the items contain HTML markup.
     */
    $max_weight = (int) apply_filters('fluentor_translation_chunk_max_weight', $max_weight, $provider, $html_mode);

    return [
        'max_items' => max(1, $max_items),
        'max_weight' => max(1, $max_weight),
    ];
}
