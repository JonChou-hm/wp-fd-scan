<?php

/**
 * Provider usage reporting and local usage tracking.
 *
 * Providers expose usage in different ways, or not at all, so the report is
 * registry driven: a provider entry may declare a "usage" callable that returns
 * a normalized payload (used amount, limit, remaining, metric). Providers that
 * expose nothing still appear once this site has translated with them, because
 * Fluentor keeps its own monthly tally of calls, characters sent and tokens
 * returned.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Option name holding the rolling monthly usage ledger.
 */
define('FLUENTOR_PROVIDER_USAGE_LEDGER_OPTION', 'fluentor_provider_usage_ledger');

/**
 * Return the transient key holding the cached usage report.
 *
 * @return string
 */
function fluentor_get_provider_usage_cache_key()
{
    return 'fluentor_provider_usage_report';
}

/**
 * Clear the cached usage report.
 *
 * @return void
 */
function fluentor_clear_provider_usage_cache()
{
    delete_transient(fluentor_get_provider_usage_cache_key());
}

/**
 * Normalize one provider's usage payload.
 *
 * @param array|null $usage Raw payload returned by a provider usage callable.
 * @return array
 */
function fluentor_normalize_provider_usage($usage)
{
    if (!is_array($usage)) {
        return [
            'available' => false,
            'metric' => '',
            'metric_label' => '',
            'used' => null,
            'limit' => null,
            'remaining' => null,
            'period' => '',
            'message' => '',
            'usage_url' => '',
            'details' => [],
        ];
    }

    $normalized = wp_parse_args($usage, [
        'available' => false,
        'metric' => '',
        'metric_label' => '',
        'used' => null,
        'limit' => null,
        'remaining' => null,
        'period' => '',
        'message' => '',
        'usage_url' => '',
        'details' => [],
    ]);

    $normalized['available'] = !empty($normalized['available']);
    $normalized['metric'] = sanitize_key((string) $normalized['metric']);
    $normalized['metric_label'] = (string) $normalized['metric_label'];
    $normalized['used'] = is_numeric($normalized['used']) ? (float) $normalized['used'] : null;
    $normalized['limit'] = is_numeric($normalized['limit']) ? (float) $normalized['limit'] : null;
    $normalized['remaining'] = is_numeric($normalized['remaining']) ? (float) $normalized['remaining'] : null;
    $normalized['details'] = is_array($normalized['details'])
        ? array_values(array_filter(array_map('strval', $normalized['details'])))
        : [];

    if ($normalized['remaining'] === null && $normalized['limit'] !== null && $normalized['used'] !== null) {
        $normalized['remaining'] = max(0, $normalized['limit'] - $normalized['used']);
    }

    return $normalized;
}

/**
 * Read DeepL's reported character usage.
 *
 * DeepL exposes the current period's character count and limit through its
 * usage endpoint, on both the free and the paid API host.
 *
 * @param array $config Provider config (api_key required).
 * @return array
 */
function fluentor_get_deepl_usage(array $config)
{
    $api_key = isset($config['api_key']) ? trim((string) $config['api_key']) : '';
    if ($api_key === '') {
        return ['available' => false];
    }

    $base_url = function_exists('fluentor_get_deepl_api_base_url')
        ? fluentor_get_deepl_api_base_url($config)
        : 'https://api-free.deepl.com/v2';

    $response = wp_remote_get($base_url . '/usage', [
        'headers' => [
            'Authorization' => 'DeepL-Auth-Key ' . $api_key,
            'Content-Type' => 'application/json',
        ],
        'timeout' => 20,
    ]);

    if (is_wp_error($response)) {
        fluentor_add_debug_log('DeepL usage request failed before a response was received.', 'WARN', [
            'wp_error' => $response->get_error_message(),
        ]);

        return [
            'available' => false,
            'message' => __('DeepL usage could not be read right now.', 'fluentor'),
        ];
    }

    $status_code = (int) wp_remote_retrieve_response_code($response);
    $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
    if ($status_code < 200 || $status_code >= 300 || !is_array($decoded) || !isset($decoded['character_count'])) {
        fluentor_add_debug_log('DeepL usage request returned an unexpected response.', 'WARN', [
            'status_code' => $status_code,
        ]);

        return [
            'available' => false,
            'message' => __('DeepL usage could not be read right now.', 'fluentor'),
        ];
    }

    $used = (int) $decoded['character_count'];
    $limit = isset($decoded['character_limit']) ? (int) $decoded['character_limit'] : null;

    return [
        'available' => true,
        'metric' => 'characters',
        'metric_label' => __('characters', 'fluentor'),
        'used' => $used,
        'limit' => $limit,
        'remaining' => $limit !== null ? max(0, $limit - $used) : null,
        'period' => $limit !== null ? __('current DeepL period', 'fluentor') : '',
        'usage_url' => 'https://www.deepl.com/your-account/usage',
        'details' => $limit !== null
            ? [
                sprintf(
                    /* translators: 1: used characters, 2: character limit */
                    __('%1$s of %2$s characters used in the current DeepL period.', 'fluentor'),
                    number_format_i18n($used),
                    number_format_i18n($limit)
                ),
            ]
            : [],
    ];
}

/**
 * Return the rolling usage ledger.
 *
 * @return array
 */
function fluentor_get_provider_usage_ledger()
{
    $ledger = get_option(FLUENTOR_PROVIDER_USAGE_LEDGER_OPTION, []);

    return is_array($ledger) ? $ledger : [];
}

/**
 * Normalize provider token usage payloads into input, output and total counts.
 *
 * Provider responses name the same numbers differently (prompt_tokens,
 * promptTokenCount, input_tokens, and so on), so every shape is folded into one
 * consistent total.
 *
 * @param array $usage Usage payloads collected during a translation request.
 * @return array
 */
function fluentor_normalize_usage_tokens(array $usage)
{
    $input = 0;
    $output = 0;
    $total = 0;

    $collect = static function ($row) use (&$input, &$output, &$total) {
        if (!is_array($row)) {
            return;
        }

        if (isset($row['prompt_tokens'])) {
            $input += (int) $row['prompt_tokens'];
        } elseif (isset($row['promptTokenCount'])) {
            $input += (int) $row['promptTokenCount'];
        } elseif (isset($row['input_tokens'])) {
            $input += (int) $row['input_tokens'];
        }

        if (isset($row['completion_tokens'])) {
            $output += (int) $row['completion_tokens'];
        } elseif (isset($row['candidatesTokenCount'])) {
            $output += (int) $row['candidatesTokenCount'];
        } elseif (isset($row['output_tokens'])) {
            $output += (int) $row['output_tokens'];
        }

        if (isset($row['total_tokens'])) {
            $total += (int) $row['total_tokens'];
        } elseif (isset($row['totalTokenCount'])) {
            $total += (int) $row['totalTokenCount'];
        }
    };

    foreach ($usage as $row) {
        if (!is_array($row)) {
            continue;
        }

        // Usage arrives either as one payload per chunk or as a list of them.
        if (isset($row[0]) && is_array($row[0])) {
            foreach ($row as $nested_row) {
                $collect($nested_row);
            }
            continue;
        }

        $collect($row);
    }

    if ($total <= 0) {
        $total = $input + $output;
    }

    return [
        'input' => $input,
        'output' => $output,
        'total' => $total,
    ];
}

/**
 * Add one translation request to the rolling monthly ledger.
 *
 * @param string $provider   Provider ID.
 * @param int    $characters Characters sent to the provider.
 * @param array  $usage      Usage payloads collected from the provider.
 * @return void
 */
function fluentor_record_provider_usage($provider, $characters, array $usage = [])
{
    $provider = sanitize_key((string) $provider);
    if ($provider === '') {
        return;
    }

    $characters = max(0, (int) $characters);
    $tokens = fluentor_normalize_usage_tokens($usage);

    $ledger = fluentor_get_provider_usage_ledger();
    $period = gmdate('Y-m');

    if (!isset($ledger[$period]) || !is_array($ledger[$period])) {
        $ledger[$period] = [];
    }

    $current = isset($ledger[$period][$provider]) && is_array($ledger[$period][$provider])
        ? $ledger[$period][$provider]
        : [];

    $current = wp_parse_args($current, [
        'requests' => 0,
        'characters' => 0,
        'input_tokens' => 0,
        'output_tokens' => 0,
        'total_tokens' => 0,
    ]);

    $current['requests'] = (int) $current['requests'] + 1;
    $current['characters'] = (int) $current['characters'] + $characters;
    $current['input_tokens'] = (int) $current['input_tokens'] + $tokens['input'];
    $current['output_tokens'] = (int) $current['output_tokens'] + $tokens['output'];
    $current['total_tokens'] = (int) $current['total_tokens'] + $tokens['total'];

    $ledger[$period][$provider] = $current;

    // Keep the current and the previous month only.
    krsort($ledger);
    $ledger = array_slice($ledger, 0, 2, true);

    update_option(FLUENTOR_PROVIDER_USAGE_LEDGER_OPTION, $ledger, false);
}

/**
 * Return this month's tracked usage for one provider.
 *
 * @param string $provider Provider ID.
 * @return array
 */
function fluentor_get_tracked_provider_usage($provider)
{
    $provider = sanitize_key((string) $provider);
    $ledger = fluentor_get_provider_usage_ledger();
    $period = gmdate('Y-m');
    $row = isset($ledger[$period][$provider]) && is_array($ledger[$period][$provider]) ? $ledger[$period][$provider] : [];

    return [
        'period' => $period,
        'requests' => isset($row['requests']) ? (int) $row['requests'] : 0,
        'characters' => isset($row['characters']) ? (int) $row['characters'] : 0,
        'input_tokens' => isset($row['input_tokens']) ? (int) $row['input_tokens'] : 0,
        'output_tokens' => isset($row['output_tokens']) ? (int) $row['output_tokens'] : 0,
        'total_tokens' => isset($row['total_tokens']) ? (int) $row['total_tokens'] : 0,
    ];
}

/**
 * Estimate a cost for one provider's tracked usage.
 *
 * No price tables ship with the plugin, because provider pricing changes, so a
 * cost is only shown when the site supplies rates through the
 * fluentor_provider_usage_rates filter:
 *
 *     add_filter('fluentor_provider_usage_rates', function ($rates) {
 *         $rates['deepl'] = ['currency' => 'EUR', 'per_character' => 0.00002];
 *         return $rates;
 *     });
 *
 * @param string $provider Provider ID.
 * @param array  $tracked  Tracked usage for the period.
 * @return array|null
 */
function fluentor_get_tracked_provider_cost($provider, array $tracked)
{
    $provider = sanitize_key((string) $provider);

    $rates = apply_filters('fluentor_provider_usage_rates', [], $provider, $tracked);
    if (!is_array($rates) || empty($rates[$provider]) || !is_array($rates[$provider])) {
        return null;
    }

    $provider_rates = $rates[$provider];
    $currency = isset($provider_rates['currency']) ? (string) $provider_rates['currency'] : '';
    if ($currency === '') {
        return null;
    }

    $cost = 0.0;
    if (!empty($provider_rates['per_character'])) {
        $cost += (float) $provider_rates['per_character'] * (int) $tracked['characters'];
    }
    if (!empty($provider_rates['input_per_million'])) {
        $cost += ((float) $provider_rates['input_per_million'] / 1000000) * (int) $tracked['input_tokens'];
    }
    if (!empty($provider_rates['output_per_million'])) {
        $cost += ((float) $provider_rates['output_per_million'] / 1000000) * (int) $tracked['output_tokens'];
    }

    if ($cost <= 0) {
        return null;
    }

    return [
        'amount' => $cost,
        'currency' => $currency,
        'formatted' => number_format_i18n($cost, 4) . ' ' . $currency,
    ];
}

/**
 * Build the usage report for every configured provider that has something to
 * report (a provider-reported quota, tracked usage, or both).
 *
 * @param bool $force Skip the cache and query the providers again.
 * @return array
 */
function fluentor_get_provider_usage_report($force = false)
{
    $cache_key = fluentor_get_provider_usage_cache_key();

    if (!$force) {
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }
    }

    $settings = fluentor_get_multilingual_settings();
    $provider_keys = isset($settings['provider_keys']) && is_array($settings['provider_keys']) ? $settings['provider_keys'] : [];
    $active_provider = isset($settings['provider']) ? sanitize_key((string) $settings['provider']) : '';

    $providers = function_exists('fluentor_get_registered_translation_providers') ? fluentor_get_registered_translation_providers() : [];

    $report = [];
    foreach ($providers as $provider_id => $provider_entry) {
        $provider_id = sanitize_key((string) $provider_id);
        if ($provider_id === '' || !is_array($provider_entry)) {
            continue;
        }

        $stored_key = isset($provider_keys[$provider_id]) ? trim((string) $provider_keys[$provider_id]) : '';
        if ($stored_key === '') {
            // Without a key there is nothing to report.
            continue;
        }

        $api_key = function_exists('fluentor_decrypt_secret') ? fluentor_decrypt_secret($stored_key) : $stored_key;
        if ($api_key === '') {
            continue;
        }

        $tracked = fluentor_get_tracked_provider_usage($provider_id);

        $reported = fluentor_normalize_provider_usage(null);
        if (!empty($provider_entry['usage']) && is_callable($provider_entry['usage'])) {
            $reported = fluentor_normalize_provider_usage(call_user_func($provider_entry['usage'], [
                'provider' => $provider_id,
                'api_key' => $api_key,
                'base_url' => isset($provider_entry['base_url']) ? (string) $provider_entry['base_url'] : '',
            ]));
        }

        if (empty($reported['available']) && empty($tracked['requests'])) {
            // The provider reports nothing usable and this site has not
            // translated with it yet, so there is no row to show.
            continue;
        }

        $report[$provider_id] = array_merge($reported, [
            'provider' => $provider_id,
            'label' => isset($provider_entry['label']) ? (string) $provider_entry['label'] : ucfirst($provider_id),
            'is_active' => ($provider_id === $active_provider),
            'tracked' => $tracked,
            'cost' => fluentor_get_tracked_provider_cost($provider_id, $tracked),
        ]);
    }

    $report = apply_filters('fluentor_provider_usage_report', $report);
    $report = is_array($report) ? $report : [];

    $ttl = (int) apply_filters('fluentor_provider_usage_cache_ttl', 15 * MINUTE_IN_SECONDS);
    set_transient($cache_key, $report, max(60, $ttl));

    return $report;
}

/**
 * Handle the "Refresh usage" link on the dashboard.
 *
 * @return void
 */
function fluentor_maybe_clear_provider_usage_cache()
{
    if (!is_admin()) {
        return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_admin_referer() below verifies the nonce before anything happens.
    if (!isset($_GET['fluentor_refresh_usage'])) {
        return;
    }

    if (!current_user_can('manage_options')) {
        return;
    }

    check_admin_referer('fluentor_refresh_provider_usage');

    fluentor_clear_provider_usage_cache();

    $redirect = wp_get_referer();
    if (!$redirect) {
        $redirect = admin_url('admin.php?page=' . (function_exists('fluentor_get_dashboard_page_slug') ? fluentor_get_dashboard_page_slug() : 'fluentor'));
    }

    wp_safe_redirect(remove_query_arg(['fluentor_refresh_usage', '_wpnonce'], $redirect));
    exit;
}
add_action('admin_init', 'fluentor_maybe_clear_provider_usage_cache');
