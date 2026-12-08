<?php

/**
 * Provider model, config, links, and error tracking
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Return the per-user daily AI translation budget.
 *
 * Translation is unlimited by default (BYOK). The filter is provided so a
 * site admin can optionally opt in to a per-user daily safeguard; it is not
 * used to gate the free tier.
 *
 * @return int
 */
function fluentor_get_translation_daily_limit() {
    return apply_filters( 'fluentor_translation_daily_limit', PHP_INT_MAX );
}

/**
 * Return the per-user daily usage key for the current user/day.
 *
 * @return string
 */
function fluentor_get_translation_usage_key() {
    return 'fluentor_tr_usage_' . get_current_user_id() . '_' . gmdate( 'Ymd' );
}

/**
 * Return the number of AI translation calls still available to the current user today.
 *
 * @return int
 */
function fluentor_get_translation_usage_remaining() {
    $limit = fluentor_get_translation_daily_limit();
    $used = (int) get_transient( fluentor_get_translation_usage_key() );
    return max( 0, $limit - $used );
}

/**
 * Record AI translation usage for the current user.
 *
 * @param int $count Number of provider calls to count (default 1).
 * @return void
 */
function fluentor_record_translation_usage(  $count = 1  ) {
    $key = fluentor_get_translation_usage_key();
    $used = (int) get_transient( $key );
    set_transient( $key, $used + max( 1, (int) $count ), DAY_IN_SECONDS );
}

/**
 * Return the built-in translation providers.
 *
 * Each entry: id, label, description, link, is_llm, models, default_model,
 * translate (callable invoked with the same signature as the provider
 * endpoint functions), chunked_recovery (gemini-style recovery path), an
 * optional chunk_limits override, and an optional usage callable that returns
 * this provider's usage (see includes/translation-providers/usage.php).
 *
 * @return array
 */
function fluentor_get_default_translation_providers() {
    // BYOK AI translation is the plugin's core purpose: users connect their own
    // API keys and the plugin calls each provider's HTTP API directly. The
    // WordPress AI Client (wp_ai_client_prompt(), WordPress 7.0) is not usable
    // because Fluentor supports WordPress 5.6+ and provider-agnostic BYOK.
    // phpcs:disable PluginCheck.CodeAnalysis.AIProvider.DirectIntegration
    $providers = [
        'deepl' => [
            'id'               => 'deepl',
            'label'            => __( 'DeepL', 'fluentor' ),
            'description'      => __( 'DeepL — neural machine translation with natural-sounding output.', 'fluentor' ),
            'link'             => 'https://developers.deepl.com/docs/getting-started/managing-api-keys',
            'base_url'         => 'https://api-free.deepl.com/v2',
            'is_llm'           => false,
            'models'           => [],
            'default_model'    => '',
            'translate'        => 'fluentor_translate_with_deepl',
            'chunked_recovery' => false,
            'retryable'        => true,
            'usage'            => 'fluentor_get_deepl_usage',
        ],
    ];
    // phpcs:enable PluginCheck.CodeAnalysis.AIProvider.DirectIntegration
    return $providers;
}

/**
 * Return all registered translation providers.
 *
 * Built-in providers plus anything added through the
 * 'fluentor_translation_providers' filter, which lets themes and plugins
 * register their own providers without modifying plugin code.
 *
 * @return array
 */
function fluentor_get_registered_translation_providers() {
    return apply_filters( 'fluentor_translation_providers', fluentor_get_default_translation_providers() );
}

/**
 * Return one registered provider definition, or null.
 *
 * @param string $provider_id Provider ID.
 * @return array|null
 */
function fluentor_get_translation_provider(  $provider_id  ) {
    $providers = fluentor_get_registered_translation_providers();
    return ( isset( $providers[$provider_id] ) && is_array( $providers[$provider_id] ) ? $providers[$provider_id] : null );
}

/**
 * Return the IDs of all registered providers.
 *
 * @return array
 */
function fluentor_get_translation_provider_ids() {
    return array_keys( fluentor_get_registered_translation_providers() );
}

/**
 * Return default provider_keys built from the registry.
 *
 * @return array
 */
function fluentor_get_default_provider_keys() {
    $keys = [];
    foreach ( fluentor_get_registered_translation_providers() as $provider_id => $provider_entry ) {
        $keys[$provider_id] = '';
    }
    return $keys;
}

/**
 * Return default provider_model values built from the registry.
 *
 * @return array
 */
function fluentor_get_default_provider_models() {
    $models = [];
    foreach ( fluentor_get_registered_translation_providers() as $provider_id => $provider_entry ) {
        $models[$provider_id] = ( isset( $provider_entry['default_model'] ) ? (string) $provider_entry['default_model'] : '' );
    }
    return $models;
}

/**
 * Resolve a provider model to a supported value.
 *
 * @param string $provider Provider.
 * @param string $model Saved model.
 * @return string
 */
function fluentor_resolve_provider_model(  $provider, $model = ''  ) {
    $provider = sanitize_key( (string) $provider );
    $model = trim( (string) $model );
    $entry = fluentor_get_translation_provider( $provider );
    if ( !$entry || empty( $entry['models'] ) ) {
        return '';
    }
    if ( $model !== '' && isset( $entry['models'][$model] ) ) {
        return $model;
    }
    return ( isset( $entry['default_model'] ) ? (string) $entry['default_model'] : '' );
}

/**
 * Return provider documentation links.
 *
 * @return array
 */
function fluentor_get_translation_provider_links() {
    $links = [];
    foreach ( fluentor_get_registered_translation_providers() as $provider_id => $provider_entry ) {
        if ( !empty( $provider_entry['link'] ) ) {
            $links[$provider_id] = (string) $provider_entry['link'];
        }
    }
    return $links;
}

/**
 * Persist the last provider error for admin display.
 *
 * @param string $provider Provider.
 * @param string $message Message.
 * @param array  $context Context.
 * @return void
 */
function fluentor_set_last_translation_provider_error(  $provider, $message, array $context = []  ) {
    update_option( FLUENTOR_LAST_PROVIDER_ERROR_OPTION, [
        'provider'  => sanitize_key( (string) $provider ),
        'message'   => sanitize_text_field( (string) $message ),
        'context'   => $context,
        'timestamp' => time(),
    ], false );
}

/**
 * Return the last provider error for admin display.
 *
 * @return array|null
 */
function fluentor_get_last_translation_provider_error() {
    $value = get_option( FLUENTOR_LAST_PROVIDER_ERROR_OPTION, [] );
    return ( is_array( $value ) && !empty( $value['message'] ) ? $value : null );
}

/**
 * Clear the last provider error state.
 *
 * @return void
 */
function fluentor_clear_last_translation_provider_error() {
    delete_option( FLUENTOR_LAST_PROVIDER_ERROR_OPTION );
}

/**
 * Return the active provider configuration.
 *
 * @return array
 */
function fluentor_get_translation_provider_config() {
    $settings = fluentor_get_multilingual_settings();
    $provider = $settings['provider'];
    $model = ( isset( $settings['provider_model'][$provider] ) ? trim( (string) $settings['provider_model'][$provider] ) : '' );
    $model = fluentor_resolve_provider_model( $provider, $model );
    $stored_key = ( isset( $settings['provider_keys'][$provider] ) ? trim( (string) $settings['provider_keys'][$provider] ) : '' );
    $api_key = ( function_exists( 'fluentor_decrypt_secret' ) ? fluentor_decrypt_secret( $stored_key ) : $stored_key );
    return [
        'provider'             => $provider,
        'api_key'              => $api_key,
        'model'                => $model,
        'custom_system_prompt' => trim( (string) $settings['custom_system_prompt'] ),
        'no_translate_terms'   => fluentor_parse_multiline_entries( $settings['no_translate_terms'] ),
        'glossary_entries'     => fluentor_parse_glossary_entries( $settings['glossary_entries'] ),
    ];
}

/**
 * Map provider errors to user-facing messages.
 *
 * @param string $provider Provider.
 * @param int    $status_code Status code.
 * @param array  $decoded Response body.
 * @return string
 */
function fluentor_get_provider_error_message(  $provider, $status_code, array $decoded = []  ) {
    $provider = sanitize_key( (string) $provider );
    $error = ( isset( $decoded['error'] ) && is_array( $decoded['error'] ) ? $decoded['error'] : [] );
    $error_code = ( isset( $error['code'] ) ? strtolower( (string) $error['code'] ) : '' );
    $error_type = ( isset( $error['type'] ) ? strtolower( (string) $error['type'] ) : '' );
    $message = ( isset( $error['message'] ) ? (string) $error['message'] : '' );
    if ( $provider === 'openai' ) {
        if ( $status_code === 429 && ($error_code === 'insufficient_quota' || strpos( strtolower( $message ), 'quota' ) !== false) ) {
            return __( 'OpenAI API quota has been exceeded or billing is not active for this API key. Check your OpenAI account billing or switch provider.', 'fluentor' );
        }
        if ( $status_code === 401 ) {
            return __( 'OpenAI rejected the API key. Check that the key is valid and belongs to an active project or account.', 'fluentor' );
        }
        if ( $status_code === 429 ) {
            return __( 'OpenAI is rate limiting requests right now. Try again shortly or use a smaller batch.', 'fluentor' );
        }
    }
    if ( $provider === 'gemini' ) {
        if ( in_array( $status_code, [401, 403], true ) ) {
            return __( 'Gemini rejected the API key. Check that the key is valid and enabled for the Gemini API.', 'fluentor' );
        }
        if ( $status_code === 429 ) {
            return __( 'Gemini is rate limiting requests right now. Try again shortly or use a smaller batch.', 'fluentor' );
        }
    }
    if ( $provider === 'deepl' ) {
        if ( in_array( $status_code, [401, 403], true ) ) {
            return __( 'DeepL rejected the API key. Check that the key is valid and has permission to use the translation API.', 'fluentor' );
        }
        if ( $status_code === 456 ) {
            return __( 'DeepL character quota has been exceeded for this API key. Check your DeepL usage or billing.', 'fluentor' );
        }
        if ( $status_code === 429 ) {
            return __( 'DeepL is rate limiting requests right now. Try again shortly or use a smaller batch.', 'fluentor' );
        }
    }
    if ( $provider === 'anthropic' ) {
        if ( in_array( $status_code, [401, 403], true ) ) {
            return __( 'Anthropic rejected the API key. Check that the key is valid and has access to the requested Claude model.', 'fluentor' );
        }
        if ( $status_code === 429 ) {
            return __( 'Anthropic is rate limiting requests right now. Try again shortly or use a smaller batch.', 'fluentor' );
        }
        if ( $status_code === 529 ) {
            return __( 'Anthropic is temporarily overloaded. Try again shortly.', 'fluentor' );
        }
    }
    if ( $status_code >= 500 ) {
        /* translators: %s: translation provider name */
        return sprintf( __( '%s is temporarily unavailable. Try again shortly.', 'fluentor' ), ucfirst( $provider ) );
    }
    if ( $message !== '' ) {
        return $message;
    }
    /* translators: %s: translation provider name */
    return sprintf( __( '%s rejected the translation request. Check the Debug Log for the provider response.', 'fluentor' ), ucfirst( $provider ) );
}

/**
 * Test a translation provider API key with a single short request.
 *
 * Builds a temporary provider config (mirroring fluentor_get_translation_provider_config)
 * with the candidate key and calls the provider-specific endpoint directly, so
 * nothing is persisted — no option writes, no job rows, no config changes.
 *
 * @param string $provider Provider: openai|gemini|deepl.
 * @param string $api_key  API key to validate.
 * @return array Result with 'success' (bool) and 'message' (string).
 */
function fluentor_test_translation_provider_key(  $provider, $api_key  ) {
    $provider = sanitize_key( (string) $provider );
    $api_key = ( is_scalar( $api_key ) ? trim( (string) $api_key ) : '' );
    $provider_entry = fluentor_get_translation_provider( $provider );
    if ( !$provider_entry ) {
        return [
            'success' => false,
            'message' => __( 'Unsupported translation provider.', 'fluentor' ),
        ];
    }
    if ( $api_key === '' ) {
        return [
            'success' => false,
            'message' => __( 'Enter an API key to test the connection.', 'fluentor' ),
        ];
    }
    if ( empty( $provider_entry['translate'] ) || !is_callable( $provider_entry['translate'] ) ) {
        return [
            'success' => false,
            'message' => __( 'This provider does not expose a testable translation endpoint.', 'fluentor' ),
        ];
    }
    // Temporary config in the same shape as fluentor_get_translation_provider_config().
    $config = [
        'provider'             => $provider,
        'api_key'              => $api_key,
        'model'                => fluentor_resolve_provider_model( $provider, '' ),
        'custom_system_prompt' => '',
        'no_translate_terms'   => [],
        'glossary_entries'     => [],
    ];
    try {
        call_user_func(
            $provider_entry['translate'],
            ['Hello'],
            'en',
            'fr',
            $config
        );
    } catch ( Exception $exception ) {
        return [
            'success' => false,
            'message' => $exception->getMessage(),
        ];
    }
    return [
        'success' => true,
        'message' => __( 'Connection successful.', 'fluentor' ),
    ];
}
