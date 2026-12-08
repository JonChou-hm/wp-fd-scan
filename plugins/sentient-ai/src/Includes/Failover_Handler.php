<?php
namespace SentientAi;

defined('ABSPATH') || exit;

/**
 * AI Provider Failover Handler
 *
 * Wraps provider calls with automatic failover chain.
 * When the primary provider fails, tries fallback providers in order.
 * Tracks token usage and costs across all providers.
 */
class Failover_Handler {

    /**
     * Provider priority order for failover.
     * Primary provider is first; fallbacks follow.
     */
    private static $provider_classes = [
        'openai'      => 'SentientAi\OpenAI_Client',
        'claude'      => 'SentientAi\Claude_Client',
        'gemini'      => 'SentientAi\Gemini_Client',
        'openrouter'  => 'SentientAi\OpenRouter_Client',
        'huggingface' => 'SentientAi\HuggingFace_Client',
    ];

    /**
     * Cost per 1K tokens by provider/model (approximate, for tracking).
     */
    private static $cost_per_1k = [
        'openai' => [
            'gpt-4o'       => ['prompt' => 0.0025, 'completion' => 0.01],
            'gpt-4o-mini'  => ['prompt' => 0.00015, 'completion' => 0.0006],
            'gpt-3.5-turbo'=> ['prompt' => 0.0005, 'completion' => 0.0015],
        ],
        'claude' => [
            'claude-sonnet-4-5'  => ['prompt' => 0.003, 'completion' => 0.015],
            'claude-haiku-3-5'   => ['prompt' => 0.00025, 'completion' => 0.00125],
            'claude-3-5-sonnet'  => ['prompt' => 0.003, 'completion' => 0.015],
        ],
        'gemini' => [
            'gemini-2.0-flash'   => ['prompt' => 0.000075, 'completion' => 0.0003],
            'gemini-1.5-pro'     => ['prompt' => 0.00125, 'completion' => 0.005],
        ],
        'openrouter' => [
            'openai/gpt-4o-mini' => ['prompt' => 0.00015, 'completion' => 0.0006],
        ],
        'huggingface' => [
            'deepseek-ai/DeepSeek-R1' => ['prompt' => 0.00014, 'completion' => 0.00028],
        ],
    ];

    /**
     * Execute an AI request with automatic failover.
     *
     * @param string $query         The user query.
     * @param array  $history       Conversation history.
     * @param string $system_prompt The system prompt.
     * @param string $primary_provider Override primary provider (optional).
     *
     * @return array {
     *     @type string $response   The AI response text.
     *     @type array  $sources    Source tracking data.
     *     @type string $provider   Which provider succeeded.
     *     @type array  $usage      Token usage data.
     *     @type float  $cost       Estimated cost in dollars.
     *     @type array  $failover_log  Log of failed providers.
     * }
     */
    public static function execute($query, $history = [], $system_prompt = '', $primary_provider = '') {
        $primary = $primary_provider ?: get_option('sentient_ai_ai_provider', 'openai');
        $failover_chain = self::get_failover_chain($primary);

        $failover_log = [];
        $last_error = '';

        Logger::debug_log("[sentientai] Failover execute: primary={$primary}, chain=" . wp_json_encode($failover_chain));

        foreach ($failover_chain as $provider) {
            $has_key = self::has_api_key($provider);
            Logger::debug_log("[sentientai] Failover: provider={$provider}, has_api_key=" . ($has_key ? 'YES' : 'NO'));

            // Skip if API key is not configured
            if (!$has_key) {
                $failover_log[] = [
                    'provider' => $provider,
                    'status'   => 'skipped',
                    'reason'   => 'no_api_key',
                ];
                Logger::debug_log("[sentientai] Failover: skipping {$provider} — no API key");
                continue;
            }

            Logger::debug_log("[sentientai] Failover: trying {$provider}");

            $result = self::call_provider($provider, $query, $history, $system_prompt);

            if (is_wp_error($result)) {
                $error_msg = $result->get_error_message();
                $failover_log[] = [
                    'provider' => $provider,
                    'status'   => 'error',
                    'reason'   => $error_msg,
                ];
                Logger::debug_log("[sentientai] Failover: {$provider} failed — {$error_msg}");
                $last_error = $error_msg;
                continue;
            }

            // Check if result is an error array
            if (is_array($result) && !empty($result['error'])) {
                $error_msg = $result['message'] ?? 'Unknown error';
                $failover_log[] = [
                    'provider' => $provider,
                    'status'   => 'error',
                    'reason'   => $error_msg,
                ];
                Logger::debug_log("[sentientai] Failover: {$provider} returned error — {$error_msg}");
                $last_error = $error_msg;
                continue;
            }

            // Check if result is an empty string
            if (is_string($result) && empty(trim($result))) {
                $failover_log[] = [
                    'provider' => $provider,
                    'status'   => 'error',
                    'reason'   => 'empty_response',
                ];
                Logger::debug_log("[sentientai] Failover: {$provider} returned empty response");
                $last_error = 'Empty response';
                continue;
            }

            // Success!
            $response_text = is_string($result) ? $result : ($result['response'] ?? '');
            $usage = is_array($result) ? ($result['usage'] ?? []) : [];
            $cost = self::calculate_cost($provider, $usage);

            $failover_log[] = [
                'provider' => $provider,
                'status'   => 'success',
            ];

            Logger::debug_log("[sentientai] Failover: {$provider} succeeded (cost: \${$cost})");

            \set_transient('sentient_ai_last_working_provider', $provider, 12 * HOUR_IN_SECONDS);

            // Clear previous errors for this provider since it's now working
            self::clear_provider_errors($provider);

            return [
                'response'    => $response_text,
                'sources'     => [],
                'provider'    => $provider,
                'usage'       => $usage,
                'cost'        => $cost,
                'failover_log'=> $failover_log,
            ];
        }

        // All providers failed — build detailed error for logging
        Logger::debug_log('[sentientai] Failover: all providers failed');
        Logger::debug_log('[sentientai] Failover log: ' . wp_json_encode($failover_log));

        $error_details = [];
        foreach ($failover_log as $entry) {
            $error_details[] = ucfirst($entry['provider']) . ': ' . ($entry['reason'] ?? $entry['status']);
        }
        $detail_str = implode(' | ', $error_details);

        // Persist provider errors to options table for debug tab
        self::log_provider_error($primary, $detail_str);

        $contact_link = get_option('sentient_ai_whatsapp_number')
            ? 'https://wa.me/' . preg_replace('/[^0-9]/', '', get_option('sentient_ai_whatsapp_number'))
            : '';
        $msg = __("I'm currently unable to process this request. All AI providers are unavailable. Please try again later.", 'sentient-ai');
        if ($contact_link) {
            $msg .= ' <a href="' . esc_url($contact_link) . '" target="_blank" rel="noopener noreferrer" style="color:#6366f1;font-weight:600;text-decoration:underline;">' . esc_html__('Contact us on WhatsApp', 'sentient-ai') . '</a>';
        }

        return [
            'response'     => $msg,
            'debug_detail' => $detail_str,
            'sources'      => [],
            'provider'     => '',
            'usage'        => [],
            'cost'         => 0.0,
            'failover_log' => $failover_log,
        ];
    }

    /**
     * Append a provider error to the debug log stored in wp_options.
     * Auto-prunes to keep only the last 50 entries.
     *
     * @param string $provider The provider that failed.
     * @param string $error    The error message.
     */
    private static function log_provider_error($provider, $error) {
        $errors = get_option('sentient_ai_provider_errors', []);
        if (!is_array($errors)) {
            $errors = [];
        }

        $errors[] = [
            'timestamp' => current_time('mysql'),
            'provider'  => $provider,
            'error'     => $error,
        ];

        // Keep only the last 50 entries
        if (count($errors) > 50) {
            $errors = array_slice($errors, -50);
        }

        update_option('sentient_ai_provider_errors', $errors, false);
    }

    /**
     * Remove all errors for a specific provider from the debug log.
     *
     * @param string $provider The provider whose errors should be cleared.
     */
    private static function clear_provider_errors($provider) {
        $errors = get_option('sentient_ai_provider_errors', []);
        if (!is_array($errors)) {
            return;
        }
        $errors = array_values(array_filter($errors, function($e) use ($provider) {
            return ($e['provider'] ?? '') !== $provider;
        }));
        update_option('sentient_ai_provider_errors', $errors, false);
    }

    /**
     * Get the failover chain for a given primary provider.
     *
     * @param string $primary The primary provider key.
     * @return array Ordered list of providers to try.
     */
    private static function get_failover_chain($primary) {
        $enabled = get_option('sentient_ai_failover_enabled', false);
        if (!$enabled) {
            return [$primary];
        }

        $custom_chain = get_option('sentient_ai_failover_chain', '');
        if (!empty($custom_chain)) {
            $chain = array_filter(array_map('trim', explode(',', $custom_chain)));
            // Ensure primary is first
            if (in_array($primary, $chain, true)) {
                $chain = array_merge([$primary], array_diff($chain, [$primary]));
            } else {
                $chain = array_merge([$primary], $chain);
            }
            return $chain;
        }

        // Default chain: primary + all others
        $all = array_keys(self::$provider_classes);
        $chain = array_merge([$primary], array_diff($all, [$primary]));
        return $chain;
    }

    /**
     * Check if a provider has an API key configured.
     *
     * @param string $provider Provider key.
     * @return bool
     */
    private static function has_api_key($provider) {
        $key_map = [
            'openai'      => 'sentient_ai_assistant_api_key',
            'claude'      => 'sentient_ai_claude_api_key',
            'gemini'      => 'sentient_ai_gemini_api_key',
            'openrouter'  => 'sentient_ai_openrouter_api_key',
            'huggingface' => 'sentient_ai_huggingface_api_key',
        ];
        $key = $key_map[$provider] ?? '';
        return !empty(get_option($key));
    }

    /**
     * Call a specific provider and normalize the response.
     *
     * @param string $provider      Provider key.
     * @param string $query         User query.
     * @param array  $history       Conversation history.
     * @param string $system_prompt System prompt.
     *
     * @return string|array|WP_Error Response text, error array, or WP_Error.
     */
    private static function call_provider($provider, $query, $history, $system_prompt) {
        switch ($provider) {
            case 'openai':
                $assistant_id = get_option('sentient_ai_openai_assistant_id');
                $result = OpenAI_Client::get_response($query, $assistant_id, $history, $system_prompt);
                return self::normalize_response($result, 'openai');

            case 'claude':
                $result = Claude_Client::get_response($query, $history, $system_prompt);
                return self::normalize_response($result, 'claude');

            case 'gemini':
                $result = Gemini_Client::get_response($query, $history, $system_prompt);
                return self::normalize_response($result, 'gemini');

            case 'openrouter':
                $result = OpenRouter_Client::get_response($query, $history, $system_prompt);
                return self::normalize_response($result, 'openrouter');

            case 'huggingface':
                $result = HuggingFace_Client::get_response($query, $history, $system_prompt);
                return self::normalize_response($result, 'huggingface');

            default:
                return new \WP_Error('invalid_provider', "Unknown provider: {$provider}");
        }
    }

    /**
     * Normalize provider responses to a consistent format.
     *
     * Providers return different formats:
     * - OpenAI, Claude, HuggingFace: string (success or error message)
     * - Gemini, OpenRouter: string on success, array on error
     *
     * This normalizes everything to either:
     * - string (success)
     * - array ['error' => true, 'message' => '...', 'status' => int]
     *
     * @param mixed  $result   Raw provider result.
     * @param string $provider Provider name.
     * @return string|array Normalized response.
     */
    private static function normalize_response($result, $provider) {
        // Already an error array
        if (is_array($result) && !empty($result['error'])) {
            return $result;
        }

        // Success array with response + usage data
        if (is_array($result) && isset($result['response'])) {
            return $result;
        }

        // WP_Error
        if (is_wp_error($result)) {
            return $result;
        }

        // String response — check if it looks like an error
        if (is_string($result)) {
            $lower = strtolower($result);

            // Known error patterns from providers
            $error_patterns = [
                'not configured',
                'api key',
                'connection error',
                'connection failed',
                'api error',
                'http ',
                'error (http',
                'timed out',
                'no response',
                'empty response',
                'unable to process',
                'temporarily unavailable',
            ];

            foreach ($error_patterns as $pattern) {
                if (strpos($lower, $pattern) !== false) {
                    return [
                        'error'   => true,
                        'message' => $result,
                        'status'  => 0,
                    ];
                }
            }

            // Looks like a valid response
            return $result;
        }

        // Unknown format — wrap as error
        return [
            'error'   => true,
            'message' => 'Unexpected response format from ' . $provider,
            'status'  => 0,
        ];
    }

    /**
     * Calculate estimated cost from token usage.
     *
     * @param string $provider Provider name.
     * @param array  $usage    Token usage data ['prompt_tokens' => int, 'completion_tokens' => int].
     * @return float Cost in dollars.
     */
    public static function calculate_cost($provider, $usage) {
        if (empty($usage)) {
            return 0.0;
        }

        $model = get_option("sentient_ai_{$provider}_model", '');
        $rates = self::$cost_per_1k[$provider][$model] ?? null;

        if (!$rates) {
            // Use default rates if model not found
            $defaults = [
                'openai'      => ['prompt' => 0.00015, 'completion' => 0.0006],
                'claude'      => ['prompt' => 0.003, 'completion' => 0.015],
                'gemini'      => ['prompt' => 0.000075, 'completion' => 0.0003],
                'openrouter'  => ['prompt' => 0.00015, 'completion' => 0.0006],
                'huggingface' => ['prompt' => 0.00014, 'completion' => 0.00028],
            ];
            $rates = $defaults[$provider] ?? ['prompt' => 0.001, 'completion' => 0.003];
        }

        $prompt_tokens = intval($usage['prompt_tokens'] ?? 0);
        $completion_tokens = intval($usage['completion_tokens'] ?? 0);

        $prompt_cost = ($prompt_tokens / 1000) * $rates['prompt'];
        $completion_cost = ($completion_tokens / 1000) * $rates['completion'];

        return round($prompt_cost + $completion_cost, 6);
    }

    /**
     * Get failover status for admin display.
     *
     * States:
     *   'active'     = current provider + has key + no errors
     *   'error'      = current provider + has key + has errors
     *   'configured' = not current + has key
     *   'inactive'   = no API key
     *
     * @return array Status of each provider.
     */
    public static function get_provider_status() {
        $statuses = [];
        $providers = ['openai', 'claude', 'gemini', 'openrouter', 'huggingface'];
        $current = get_option('sentient_ai_ai_provider', 'openai');

        $key_map = [
            'openai'      => 'sentient_ai_assistant_api_key',
            'claude'      => 'sentient_ai_claude_api_key',
            'gemini'      => 'sentient_ai_gemini_api_key',
            'openrouter'  => 'sentient_ai_openrouter_api_key',
            'huggingface' => 'sentient_ai_huggingface_api_key',
        ];

        // Get all errors, group by provider
        $all_errors = get_option('sentient_ai_provider_errors', []);
        $errors_by_provider = [];
        if (is_array($all_errors)) {
            foreach ($all_errors as $err) {
                $p = $err['provider'] ?? '';
                $errors_by_provider[$p][] = $err;
            }
        }

        foreach ($providers as $provider) {
            $has_key = !empty(get_option($key_map[$provider]));
            $is_current = ($provider === $current);
            $has_errors = !empty($errors_by_provider[$provider]);
            $latest_error = $has_errors ? end($errors_by_provider[$provider]) : null;

            if ($is_current && $has_key && !$has_errors) {
                $state = 'active';
            } elseif ($is_current && $has_key && $has_errors) {
                $state = 'error';
            } elseif ($has_key) {
                $state = 'configured';
            } else {
                $state = 'inactive';
            }

            $statuses[$provider] = [
                'has_key'        => $has_key,
                'is_current'     => $is_current,
                'has_errors'     => $has_errors,
                'latest_error'   => $latest_error ? ($latest_error['error'] ?? '') : null,
                'state'          => $state,
            ];
        }

        return $statuses;
    }
}
