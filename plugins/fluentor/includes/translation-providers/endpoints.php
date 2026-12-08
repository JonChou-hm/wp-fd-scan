<?php

/**
 * DeepL translation endpoint
 *
 * The OpenAI, Anthropic, and Gemini endpoint adapters are part of Fluentor
 * Pro and are excluded from the free (WordPress.org) build, so no third-party
 * provider URLs ship in the free version.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resolve the DeepL API base URL for an API key.
 *
 * DeepL issues free keys with an ":fx" suffix that must talk to
 * api-free.deepl.com, while paid keys use api.deepl.com. Sending a key to the
 * wrong host is rejected by DeepL, so the host is derived from the key.
 *
 * @param array $config Provider config.
 * @return string Base URL without a trailing slash.
 */
function fluentor_get_deepl_api_base_url(array $config = [])
{
    $api_key = isset($config['api_key']) ? trim((string) $config['api_key']) : '';
    $base_url = (substr($api_key, -3) === ':fx') ? 'https://api-free.deepl.com/v2' : 'https://api.deepl.com/v2';

    return (string) apply_filters('fluentor_deepl_api_base_url', $base_url, $api_key);
}

/**
 * Translate using DeepL.
 *
 * @param array  $texts Texts.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $config Provider config.
 * @param array  $context Context.
 * @return array
 * @throws Exception When the request fails.
 */
function fluentor_translate_with_deepl(array $texts, $source_language, $target_language, array $config, array $context = [])
{
    $body = [
        'text' => array_values($texts),
        'source_lang' => strtoupper(str_replace('-', '_', $source_language)),
        'target_lang' => strtoupper(str_replace('-', '_', $target_language)),
        'tag_handling' => !empty($context['html_mode']) ? 'html' : null,
    ];
    $body = array_filter($body, static function ($value) {
        return $value !== null && $value !== '';
    });

    $response = fluentor_dispatch_translation_with_retry(
        static function () use ($body, $config) {
            return wp_remote_post(fluentor_get_deepl_api_base_url($config) . '/translate', [
                'headers' => [
                    'Authorization' => 'DeepL-Auth-Key ' . $config['api_key'],
                    'Content-Type' => 'application/json',
                ],
                'timeout' => 60,
                'body' => wp_json_encode($body),
            ]);
        },
        'deepl',
        $source_language,
        $target_language,
        $config,
        $context
    );

    if (is_wp_error($response)) {
        $user_message = __('DeepL could not be reached. Check the Debug Log for connection details.', 'fluentor');
        fluentor_add_debug_log(
            'AI translation request to DeepL failed before a response was received.',
            'ERROR',
            fluentor_get_translation_log_context('deepl', $source_language, $target_language, $config, $context, [
                'text_count' => count($texts),
                'wp_error' => $response->get_error_message(),
            ])
        );
        fluentor_set_last_translation_provider_error('deepl', $user_message, ['wp_error' => $response->get_error_message()]);
        throw new Exception($user_message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Message is rendered safely via jQuery .text() in the JSON response.
    }

    $status_code = (int) wp_remote_retrieve_response_code($response);
    $raw_body = wp_remote_retrieve_body($response);
    $decoded = json_decode($raw_body, true);
    if ($status_code < 200 || $status_code >= 300) {
        $user_message = fluentor_get_provider_error_message('deepl', $status_code, is_array($decoded) ? $decoded : []);
        fluentor_add_debug_log(
            'DeepL translation request returned a non-success HTTP status.',
            'ERROR',
            fluentor_get_translation_log_context('deepl', $source_language, $target_language, $config, $context, [
                'text_count' => count($texts),
                'status_code' => $status_code,
                'response_excerpt' => fluentor_get_translation_response_excerpt($raw_body),
            ])
        );
        fluentor_set_last_translation_provider_error('deepl', $user_message, ['status_code' => $status_code]);
        throw new Exception($user_message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Message is rendered safely via jQuery .text() in the JSON response.
    }

    if (!isset($decoded['translations']) || !is_array($decoded['translations'])) {
        $user_message = __('DeepL returned an unexpected translation response. Check the Debug Log for details.', 'fluentor');
        fluentor_add_debug_log(
            'DeepL returned a translation response that could not be parsed into the expected payload.',
            'ERROR',
            fluentor_get_translation_log_context('deepl', $source_language, $target_language, $config, $context, [
                'text_count' => count($texts),
                'status_code' => $status_code,
                'response_excerpt' => fluentor_get_translation_response_excerpt($raw_body),
            ])
        );
        fluentor_set_last_translation_provider_error('deepl', $user_message, ['status_code' => $status_code]);
        throw new Exception($user_message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Message is rendered safely via jQuery .text() in the JSON response.
    }

    fluentor_clear_last_translation_provider_error();
    return array_values(array_map(static function ($item) {
        return isset($item['text']) ? (string) $item['text'] : '';
    }, $decoded['translations']));
}
