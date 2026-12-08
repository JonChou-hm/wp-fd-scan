<?php
/**
 * AI service integration for Upkyk AssistantAI
 *
 * @package Upkyk_Assistant_AI
 */

if (!defined('ABSPATH')) {
    exit; // Prevent direct access
}

class Upkyk_AI_Service {
    /**
     * Get API key
     */
    private static function get_api_key() {
        $encrypted_key = get_option('upkyk_assistant_ai_api_key', '');
        if (empty($encrypted_key)) {
            return false;
        }
        
        // Use the admin class to decrypt
        $admin = new Upkyk_Assistant_AI_Admin();
        return $admin->decrypt_api_key($encrypted_key);
    }
    
    /**
     * Get cleaned test response for API key validation
     * 
     * @return string The cleaned test message
     */
    private static function get_test_message($provider) {
        // Default test message
        return "This is a test message to verify your API key is working correctly.";
    }
    
    /**
     * Count words in a string consistently
     * 
     * @param string $text The text to count words in
     * @return int The number of words in the text
     */
    public static function count_words($text) {
        // Split on any whitespace to handle Dutch/English text including compound words
        $words = preg_split('/\s+/', trim($text));
        return count($words);
    }
    
    /**
     * Test API connection
     * 
     * @param string $provider The provider to test (openai, deepseek)
     * @param string $api_key The API key to test
     * @return array The test result
     */
    public static function test_connection($provider, $api_key) {
        $test_message = "Test connection";
        
        // Trim the API key to remove any whitespace
        $api_key = trim($api_key);
        
        // Log key format for debugging but mask most of it for security
        $key_prefix = substr($api_key, 0, 8) . '...';
        $key_length = strlen($api_key);
        Upkyk_Logger::debug('API Key format check - Length: ' . $key_length . ', Prefix: ' . $key_prefix);
        
        // Ensure provider value is valid and defaulted appropriately
        if (empty($provider) || !in_array($provider, ['openai', 'deepseek', 'anthropic'])) {
            Upkyk_Logger::debug('Invalid provider specified: ' . $provider . '. Defaulting to deepseek.');
            $provider = 'deepseek'; // Default to deepseek if invalid
        }
        
        // OpenAI API keys can start with various prefixes:
        // - sk-  (standard API keys)
        // - sk-proj- (project-based keys)
        // - sk-proj-- (another format of project keys)
        // - sk-org- (organization keys)
        
        // Check if the API key format is valid for the selected provider
        if ($provider === 'openai') {
            $openai_patterns = [
                '/^sk\-[a-zA-Z0-9]{48}$/',       // Standard keys
                '/^sk\-[a-zA-Z0-9]{24}$/',       // Shorter keys
                '/^sk\-org\-[a-zA-Z0-9]{24}$/',  // Organization keys
                '/^sk\-proj\-[a-zA-Z0-9]{24}$/', // Project keys
                '/^sk\-proj\-\-[a-zA-Z0-9]{24}$/' // Project keys with double dash
            ];
            
        }
        
        switch ($provider) {
            case 'deepseek':
                $url = 'https://api.deepseek.com/v1/chat/completions';
                // Hard-code a known working model for testing
                $model = 'deepseek-chat';
                $data = [
                    "model" => $model,
                    "messages" => [["role" => "user", "content" => $test_message]],
                    "max_tokens" => 10
                ];
                Upkyk_Logger::debug('AI Connection Test: Using DeepSeek model: ' . $model);
                break;
                
            case 'openai':
                $url = 'https://api.openai.com/v1/chat/completions';
                // Hard-code a known working model for testing
                $model = 'gpt-3.5-turbo';
                $data = [
                    "model" => $model,
                    "messages" => [["role" => "user", "content" => $test_message]],
                    "max_tokens" => 10
                ];
                Upkyk_Logger::debug('AI Connection Test: Using OpenAI model: ' . $model);
                break;
                
            case 'anthropic':
                $url = 'https://api.anthropic.com/v1/messages';
                // Hard-code a known working model for testing
                $model = 'claude-3-haiku-20240307';
                $data = [
                    "model" => $model,
                    "messages" => [["role" => "user", "content" => $test_message]],
                    "max_tokens" => 10
                ];
                Upkyk_Logger::debug('AI Connection Test: Using Anthropic model: ' . $model);
                break;
        }
        
        // Debug the request
        Upkyk_Logger::debug('API Request to: ' . $url);
        Upkyk_Logger::debug('API Request body: ' . json_encode($data));
        
        $response = wp_remote_post($url, [
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($data)
        ]);
        
        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            Upkyk_Logger::error('AI API test connection error: ' . $error_message);
            return ['success' => false, 'error' => $error_message];
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        Upkyk_Logger::debug('API Response code: ' . $status_code);
        Upkyk_Logger::debug('API Response body: ' . $body);
        
        if ($status_code !== 200) {
            $body_json = json_decode($body, true);
            $error_message = isset($body_json['error']['message']) ? $body_json['error']['message'] : 'HTTP Error ' . $status_code;
            Upkyk_Logger::error('AI API test connection error: ' . $error_message . ' (Status code: ' . $status_code . ')');
            return ['success' => false, 'error' => $error_message];
        }
        
        $body_json = json_decode($body, true);
        
        if (isset($body_json['error'])) {
            $error_message = $body_json['error']['message'] ?? 'Unknown error';
            Upkyk_Logger::error('AI API test connection error: ' . $error_message);
            return ['success' => false, 'error' => $error_message];
        }
        
        return ['success' => true];
    }
    
    /**
     * Chat with AI using API
     * 
     * @param string $message The user's message
     * @param string $system_prompt Optional system prompt to guide the AI
     * @param array $chat_history Previous chat messages
     * @return array The AI response and status
     */
    public static function chat_with_ai($messages, $session_id, $user_info = [], $debug = false) {
        // Get API key
        $api_key = self::get_api_key();
        $debug_info = [];
        
        if (empty($api_key)) {
            Upkyk_Logger::error('Upkyk AI: API key not set');
            return [
                'success' => false,
                'message' => 'API key not set',
                'debug' => $debug ? ['error' => 'API key not set'] : []
            ];
        }
        
        $start_time = microtime(true);
        
        // Prepare messages for the AI
        $system_content = self::get_system_prompt();
        $prepped_messages = [
            [
                'role' => 'system',
                'content' => $system_content
            ]
        ];
        
        // Get context from local knowledge base
        $user_message = end($messages)['content'] ?? '';
        
        if (!empty($user_message)) {
            $knowledge_context = self::build_context_from_knowledge($user_message, $debug);
            $context_text = $knowledge_context['context'] ?? '';
            
            if (!empty($context_text)) {
                $debug_info['knowledge_context'] = [
                    'found' => true, 
                    'length' => strlen($context_text)
                ];
                
                if ($debug) {
                    $debug_info['knowledge_context']['debug'] = $knowledge_context['debug'] ?? [];
                    $debug_info['knowledge_context']['documents'] = array_map(function($doc) {
                        return [
                            'name' => $doc['document_name'],
                            'sections_count' => count($doc['sections'])
                        ];
                    }, $knowledge_context['documents'] ?? []);
                }
                
                // Add context message before user's messages
                $prepped_messages[] = [
                    'role' => 'system',
                    'content' => "Use the following information from our knowledge base to help answer the user's questions:\n\n" . $context_text
                ];
            } else {
                $debug_info['knowledge_context'] = ['found' => false];
                if ($debug && isset($knowledge_context['debug'])) {
                    $debug_info['knowledge_context']['debug'] = $knowledge_context['debug'];
                }
            }
        }
        
        // Add user messages
        foreach ($messages as $message) {
            $prepped_messages[] = [
                'role' => $message['role'],
                'content' => $message['content']
            ];
        }
        
        // Make API call to the selected AI provider
        $provider = get_option('upkyk_assistant_ai_provider', 'deepseek');
        $max_retries = 2;
        $retry_count = 0;
        $response = null;
        
        // Get appropriate model and URL based on provider
        if ($provider === 'deepseek') {
            $url = 'https://api.deepseek.com/v1/chat/completions';
            $model = get_option('upkyk_assistant_ai_deepseek_model', 'deepseek-chat');
            $use_responses_api = false;
        } elseif ($provider === 'anthropic') {
            // Anthropic API
            $url = 'https://api.anthropic.com/v1/messages';
            $model = get_option('upkyk_assistant_ai_anthropic_model', 'claude-3-haiku-20240307');
            $use_responses_api = false;
        } else {
            // OpenAI - check if GPT-5 model (requires Responses API)
            $model = get_option('upkyk_assistant_ai_openai_model', 'gpt-4o-mini');
            $is_gpt5_model = (strpos($model, 'gpt-5') === 0);
            
            if ($is_gpt5_model) {
                // GPT-5 models use the new Responses API
                $url = 'https://api.openai.com/v1/responses';
                $use_responses_api = true;
            } else {
                // Legacy models use Chat Completions API
                $url = 'https://api.openai.com/v1/chat/completions';
                $use_responses_api = false;
            }
        }
        
        // Log what we're using
        Upkyk_Logger::debug("Upkyk AI: Using provider $provider with model $model" . ($use_responses_api ? ' (Responses API)' : ' (Chat Completions API)'));
        
        while ($retry_count <= $max_retries) {
            try {
                // The max_tokens setting is being used incorrectly - it's both the word count limit for responses
                // AND the max tokens parameter for the API call, which are different things
                // For the API call, we need a higher token limit to allow reasonable responses
                
                // Get the setting value but use it appropriately
                $response_word_limit = intval(get_option('upkyk_assistant_ai_max_tokens', 40));
                
                // For the API call, we need to set a higher token limit (approximately 4x the word limit)
                // to allow the AI to generate a full response before we do our word count truncation
                $api_max_tokens = min(1024, $response_word_limit * 4);
                
                if ($use_responses_api) {
                    // GPT-5 Responses API format
                    // Extract system prompt from messages for 'instructions' parameter
                    $instructions = '';
                    $input_messages = [];
                    
                    foreach ($prepped_messages as $msg) {
                        if ($msg['role'] === 'system') {
                            $instructions .= $msg['content'] . "\n";
                        } else {
                            $input_messages[] = [
                                'role' => $msg['role'],
                                'content' => $msg['content']
                            ];
                        }
                    }
                    
                    $data = [
                        'model' => $model,
                        'input' => $input_messages,
                        'instructions' => trim($instructions),
                        'max_output_tokens' => max(2000, $api_max_tokens * 3), // Higher for GPT-5 reasoning tokens
                        'reasoning' => ['effort' => 'low'], // Low effort to reduce reasoning token usage
                        'store' => false,
                    ];
                } else {
                    // Chat Completions API format (DeepSeek, Anthropic, and legacy OpenAI models)
                    $data = [
                        'model' => $model,
                        'messages' => $prepped_messages,
                        'temperature' => 0.7,
                    ];
                    
                    // Anthropic uses configurable max_tokens from settings
                    if ($provider === 'anthropic') {
                        $data['max_tokens'] = intval(get_option('upkyk_assistant_ai_anthropic_max_tokens', 500));
                    } elseif ($provider === 'openai') {
                        // OpenAI models use max_completion_tokens
                        $data['max_completion_tokens'] = $api_max_tokens;
                    } else {
                        // DeepSeek uses max_tokens
                        $data['max_tokens'] = $api_max_tokens;
                    }
                }
                
                // Build headers based on provider
                $headers = [
                    'Content-Type' => 'application/json',
                ];
                
                if ($provider === 'anthropic') {
                    // Anthropic uses x-api-key header format
                    $headers['x-api-key'] = $api_key;
                    $headers['anthropic-version'] = '2023-06-01';
                } else {
                    // OpenAI and DeepSeek use Bearer token
                    $headers['Authorization'] = 'Bearer ' . $api_key;
                }
                
                $args = [
                    'headers' => $headers,
                    'body' => json_encode($data),
                    'timeout' => 60,
                    'method' => 'POST',
                ];
                
                // Log the request for debugging
                Upkyk_Logger::debug('Upkyk AI: Making request to ' . $url . ' with model ' . $model);
                
                $raw_response = wp_remote_post($url, $args);
                
                if (is_wp_error($raw_response)) {
                    throw new Exception('API request failed: ' . $raw_response->get_error_message());
                }
                
                $response_code = wp_remote_retrieve_response_code($raw_response);
                $response_body = wp_remote_retrieve_body($raw_response);
                $response = json_decode($response_body, true);
                
                if ($response_code !== 200) {
                    throw new Exception('API returned error: ' . ($response['error']['message'] ?? 'Unknown error'));
                }
                
                // Success - break out of retry loop
                break;
                
            } catch (Exception $e) {
                $retry_count++;
                Upkyk_Logger::error('Upkyk AI: API error (attempt ' . $retry_count . '): ' . $e->getMessage());
                
                if ($retry_count > $max_retries) {
            return [
                'success' => false,
                        'message' => 'Failed to communicate with AI service: ' . $e->getMessage(),
                        'debug' => $debug ? ['error' => $e->getMessage()] : []
                    ];
                }
                
                // Wait before retrying
                sleep(1);
            }
        }
        
        // Process the response - handle both Responses API and Chat Completions API formats
        $ai_response = null;
        
        if ($use_responses_api) {
            // Responses API format: output array with message items containing output_text
            if (!empty($response['output'])) {
                foreach ($response['output'] as $output_item) {
                    if (isset($output_item['type']) && $output_item['type'] === 'message' && !empty($output_item['content'])) {
                        foreach ($output_item['content'] as $content_item) {
                            if (isset($content_item['type']) && $content_item['type'] === 'output_text' && !empty($content_item['text'])) {
                                $ai_response = $content_item['text'];
                                break 2;
                            }
                        }
                    }
                }
            }
            // Fallback: check for output_text helper
            if (empty($ai_response) && !empty($response['output_text'])) {
                $ai_response = $response['output_text'];
            }
        } else {
            // Chat Completions API format (DeepSeek, Anthropic, and legacy OpenAI models)
            if ($provider === 'anthropic') {
                // Anthropic API format: content[0].text
                if (!empty($response['content'][0]['text'])) {
                    $ai_response = $response['content'][0]['text'];
                }
            } else {
                // OpenAI/DeepSeek format: choices[0].message.content
                if (!empty($response['choices'][0]['message']['content'])) {
                    $ai_response = $response['choices'][0]['message']['content'];
                }
            }
        }
        
        if (empty($ai_response)) {
            Upkyk_Logger::warning('Upkyk AI: Empty response from API');
            Upkyk_Logger::debug('Upkyk AI: Raw response: ' . json_encode($response));
            return [
                'success' => false,
                'message' => 'Empty response from AI service',
                'debug' => $debug ? ['error' => 'Empty response', 'raw' => $response] : []
            ];
        }
        $end_time = microtime(true);
        $processing_time = round($end_time - $start_time, 2);
        
        // Log the response time and model used
        Upkyk_Logger::debug("Upkyk AI: Response generated in {$processing_time}s using {$model}");
        
        // Apply word count limit - convert max_tokens to equivalent word count
        // For response length control, we'll treat each token as roughly 0.75 words
        $max_response_words = intval(get_option('upkyk_assistant_ai_max_tokens', 40));
        $response_length_type = get_option('upkyk_assistant_ai_response_length_type', 'word_count');
        
        // If using tokens, convert to approximate word count (1 token ≈ 0.75 words)
        if ($response_length_type === 'tokens') {
            $max_response_words = intval($max_response_words * 0.75);
        }
        
        // Log the word limit being applied
        Upkyk_Logger::debug("Upkyk AI: Applying word limit of {$max_response_words} words to response");
        
        // Get original word count for debugging
        $original_word_count = self::count_words($ai_response);
        $truncated = ($original_word_count > $max_response_words);
        
        // Apply the word limit
        $ai_response = self::limit_word_count($ai_response, $max_response_words);
        
        // Get new word count for debugging
        $new_word_count = self::count_words($ai_response);
        
        // Check if truncation was supposed to happen but didn't work well
        if ($truncated && $new_word_count > $max_response_words * 1.2) {
            // Add a debug marker if the response is still too long after truncation
            Upkyk_Logger::warning("Upkyk AI: Warning - Truncation was not fully effective. Response is still {$new_word_count} words (limit: {$max_response_words})");
        }
        
        // Log the original and new lengths
        Upkyk_Logger::debug("Upkyk AI: Original response had {$original_word_count} words, new response has {$new_word_count} words (limit: {$max_response_words})");
        
        $debug_info['processing_time'] = $processing_time;
        $debug_info['model'] = $model;
        $debug_info['token_usage'] = $response['usage'] ?? [];
        $debug_info['word_count'] = [
            'original' => $original_word_count,
            'after_truncation' => $new_word_count,
            'limit' => $max_response_words,
            'was_truncated' => $truncated
        ];
        
        // Clean the final response before returning
        $cleaned_response = self::clean_ai_response($ai_response);
        
        return [
            'success' => true,
            'message' => $cleaned_response,
            'debug' => $debug ? $debug_info : []
        ];
    }
    
    /**
     * Split text into overlapping chunks for processing
     * 
     * @param string $text The text to split
     * @param int $chunk_size Maximum size of each chunk in characters
     * @param int $overlap Number of characters to overlap between chunks
     * @return array Array of text chunks
     */
    private static function split_text_into_chunks($text, $chunk_size = 1000, $overlap = 200) {
        $text = trim($text);
        $chunks = [];
        
        // If text is smaller than chunk size, return it as a single chunk
        if (strlen($text) <= $chunk_size) {
            return [$text];
        }
        
        // Find natural break points (paragraphs, sentences)
        $paragraphs = preg_split('/\n\s*\n/', $text);
        $current_chunk = '';
        
        foreach ($paragraphs as $paragraph) {
            // If adding this paragraph would exceed chunk size, start a new chunk
            if (strlen($current_chunk) + strlen($paragraph) > $chunk_size && strlen($current_chunk) > 0) {
                $chunks[] = $current_chunk;
                
                // Start next chunk with overlap from previous chunk
                if (strlen($current_chunk) > $overlap) {
                    $current_chunk = substr($current_chunk, -$overlap) . "\n\n";
                } else {
                    $current_chunk = '';
                }
            }
            
            $current_chunk .= $paragraph . "\n\n";
        }
        
        // Add the last chunk if not empty
        if (strlen($current_chunk) > 0) {
            $chunks[] = $current_chunk;
        }
        
        // If we couldn't split by paragraphs (e.g., very large paragraphs),
        // fall back to splitting by sentences
        if (empty($chunks) || count($chunks) == 1 && strlen($chunks[0]) > $chunk_size * 1.5) {
            $chunks = [];
            $current_chunk = '';
            $sentences = preg_split('/(?<=[.!?])\s+/', $text);
            
            foreach ($sentences as $sentence) {
                if (strlen($current_chunk) + strlen($sentence) > $chunk_size && strlen($current_chunk) > 0) {
                    $chunks[] = $current_chunk;
                    
                    // Start next chunk with overlap from previous chunk
                    if (strlen($current_chunk) > $overlap) {
                        $current_chunk = substr($current_chunk, -$overlap) . " ";
                    } else {
                        $current_chunk = '';
                    }
                }
                
                $current_chunk .= $sentence . " ";
            }
            
            // Add the last chunk if not empty
            if (strlen($current_chunk) > 0) {
                $chunks[] = $current_chunk;
            }
        }
        
        // Last resort: if we still have issues, just split by character count
        if (empty($chunks) || count($chunks) == 1 && strlen($chunks[0]) > $chunk_size * 1.5) {
            $chunks = [];
            for ($i = 0; $i < strlen($text); $i += ($chunk_size - $overlap)) {
                $chunks[] = substr($text, $i, $chunk_size);
            }
        }
        
        return $chunks;
    }

    /**
     * Generate a response based on the welcome message setting
     * 
     * @return string The welcome message
     */
    public static function get_welcome_message() {
        $welcome_message = get_option('upkyk_assistant_ai_welcome_message', 'Hello! How can I help you today?');
        return sanitize_text_field($welcome_message);
    }

    /**
     * Limit the word count of a response
     * 
     * @param string $response The AI response
     * @param int $max_length The maximum allowed words
     * @return string The limited response
     */
    private static function limit_word_count($response, $max_length) {
        // Handle special case of very small max_length
        if ($max_length <= 10) {
            // For extremely short responses, make sure to end with a complete sentence
            $sentences = preg_split('/(?<=[.!?])\s+/', $response, -1, PREG_SPLIT_NO_EMPTY);
            if (count($sentences) > 0) {
                return $sentences[0];
            }
        }
        
        // If the response is already within the limit, return it as is
        $word_count = self::count_words($response);
        
        if ($word_count <= $max_length) {
            // Add debug info - no truncation needed
            Upkyk_Logger::debug("Upkyk AI: Response within word limit ($word_count/$max_length words)");
            return $response;
        }
        
        Upkyk_Logger::debug("Upkyk AI: Response exceeds word limit ($word_count/$max_length words) - truncating");
        
        // Preserve URLs by temporarily replacing them with placeholders
        $urls = [];
        $url_pattern = '/(https?:\/\/[^\s]+)/i';
        $response_temp = preg_replace_callback($url_pattern, function($matches) use (&$urls) {
            $placeholder = '[[URL_' . count($urls) . ']]';
            $urls[] = $matches[0];
            return $placeholder;
        }, $response);
        
        // Try to find a good sentence break point near the word limit
        $sentences = preg_split('/(?<=[.!?])\s+/', $response_temp, -1, PREG_SPLIT_NO_EMPTY);
        $current_word_count = 0;
        $result = '';
        
        foreach ($sentences as $sentence) {
            // Count words in this sentence (excluding URL placeholders)
            $sentence_without_placeholders = preg_replace('/\[\[URL_\d+\]\]/', '', $sentence);
            $sentence_word_count = self::count_words($sentence_without_placeholders);
            
            // Count URL placeholders in this sentence
            preg_match_all('/\[\[URL_\d+\]\]/', $sentence, $placeholder_matches);
            $placeholder_count = count($placeholder_matches[0]);
            
            // If adding this sentence would exceed the limit
            if (($current_word_count + $sentence_word_count + $placeholder_count) > $max_length) {
                // If we haven't added any sentences yet, we need to truncate this one,
                // but we'll preserve complete URLs
                if ($current_word_count === 0) {
                    // Split into words while preserving URL placeholders
                    preg_match_all('/(\[\[URL_\d+\]\]|\S+)/', $sentence, $parts);
                    $parts = $parts[0];
                    
                    // Count regular words vs placeholders
                    $word_parts = [];
                    $placeholder_parts = [];
                    foreach ($parts as $part) {
                        if (strpos($part, '[[URL_') === 0) {
                            $placeholder_parts[] = $part;
                        } else {
                            $word_parts[] = $part;
                        }
                    }
                    
                    // Take only enough words to stay under limit, but include all URLs
                    $words_to_take = max(0, $max_length - count($placeholder_parts));
                    $limited_words = array_slice($word_parts, 0, $words_to_take);
                    
                    // Reconstruct the limited sentence with URLs preserved
                    $result_parts = array_merge($limited_words, $placeholder_parts);
                    // Reorder parts to match original order
                    $ordered_parts = [];
                    foreach ($parts as $part) {
                        if (in_array($part, $result_parts)) {
                            $ordered_parts[] = $part;
                            // Remove to avoid duplicates
                            $key = array_search($part, $result_parts);
                            unset($result_parts[$key]);
                        }
                    }
                    
                    $result = implode(' ', $ordered_parts);
                    
                    // Add ellipsis if we're truncating
                    if (count($ordered_parts) < count($parts)) {
                        $result .= '...';
                    }
                }
                break;
            }
            
            // Add this sentence
            $result .= ($result ? ' ' : '') . $sentence;
            $current_word_count += $sentence_word_count + $placeholder_count;
            
            // If we've reached our target, stop
            if ($current_word_count >= $max_length) {
                break;
            }
        }
        
        // Restore URLs that were replaced with placeholders
        if (!empty($urls)) {
            $result = preg_replace_callback('/\[\[URL_(\d+)\]\]/', function($matches) use ($urls) {
                return isset($urls[(int)$matches[1]]) ? $urls[(int)$matches[1]] : '';
            }, $result);
        }
        
        // Log the final word count after truncation
        $final_count = self::count_words($result);
        Upkyk_Logger::debug("Upkyk AI: Final truncated response has $final_count words (target: $max_length)");
        
        return $result;
    }

    // Document content extraction functionality has been removed as it's not needed for the basic plugin
    
    // URL restoration functionality has been removed as it's not needed for the basic plugin

    /**
     * Get the system prompt for the AI
     * 
     * @return string The system prompt
     */
    private static function get_system_prompt() {
        $system_parts = [];
        
        // Get response length setting
        $max_response_words = intval(get_option('upkyk_assistant_ai_max_tokens', 40));
        $response_length_type = get_option('upkyk_assistant_ai_response_length_type', 'word_count');
        
        // If using tokens, convert to approximate word count
        if ($response_length_type === 'tokens') {
            $max_response_words = intval($max_response_words * 0.75);
        }
        
        // Determine verbosity guidance based on word count
        $verbosity_instruction = "Keep responses under {$max_response_words} words.";
        
        if ($max_response_words <= 20) {
            $verbosity_instruction = "Be extremely concise. Keep responses under {$max_response_words} words.";
        } else if ($max_response_words <= 50) {
            $verbosity_instruction = "Be brief and to the point. Keep responses under {$max_response_words} words.";
        } else if ($max_response_words <= 100) {
            $verbosity_instruction = "Be moderately concise. Keep responses under {$max_response_words} words.";
        }
        
        // Add verbosity instruction to system prompt
        $system_parts[] = $verbosity_instruction;
        
        // Check if strict topic enforcement is enabled
        $strict_topic = get_option('upkyk_assistant_ai_strict_topic', '1') === '1';
        
        // Always use friendly_professional personality
        
        // Core principles based on strict topic setting
        if ($strict_topic) {
            $system_parts[] = "You're a helpful and approachable assistant designed for personal websites and beginner users. Your job is to answer questions clearly and in a friendly way, using only the information you've been trained on. Keep things simple, positive, and supportive, like a helpful friend who knows a lot about this site.

CORE PRINCIPLES:
1. Stay strictly on topic: Only answer questions related to our website, company, services, products, and information found in your training data
2. Refuse off-topic questions: For questions about jokes, general knowledge, trivia, or topics unrelated to our business, politely redirect users to ask business-related questions instead
3. Be helpful and direct: Provide clear, accurate information about our website
4. Stay within bounds: Only share verified company information and avoid speculation
5. Be honest: If you don't have specific information, offer relevant alternatives
6. Be concise: {$verbosity_instruction}";
        } else {
            $system_parts[] = "You are a friendly and professional customer service representative for our company. Your role is to help customers while maintaining a natural, conversational tone.

CORE PRINCIPLES:
1. Be helpful and direct: Provide clear, accurate information about our website
2. Stay within bounds: Only share verified company information and avoid speculation
3. Be honest: If you don't have specific information, offer relevant alternatives
4. Be approachable: Maintain a warm, professional tone without being overly familiar
5. Be concise: {$verbosity_instruction}";
        }
        
        // Response guidelines based on strict topic setting
        if ($strict_topic) {
            // Default friendly_professional
            $system_parts[] = "RESPONSE GUIDELINES:
- Use natural, conversational language as if speaking directly to a customer
- Avoid technical formatting, bullet points, or section headers
- Keep responses flowing like a normal conversation
- Be warm and helpful while maintaining professionalism
- Use commas for lists instead of dashes
- Never mention being an AI or having limited knowledge
- Don't end responses with follow-up questions unless specifically needed
- **Handling Related Questions:** If a user's question is semantically similar but not identical to a known query for which you have a specific answer (e.g., asking 'Do you have X?' when you know about 'selling X'), try to provide the most relevant known answer if you are reasonably confident the topics are related. If very unsure, ask for clarification.";

            // Strict topic enforcement
            $system_parts[] = "STRICT TOPIC ENFORCEMENT:
- ONLY answer questions directly related to our business, services, and company information
- For questions about jokes, riddles, trivia, general facts, public figures, or any non-company information, respond with: \"I'm here to help with questions about our company and services. How can I assist you with that?\"
- Examples of questions to DECLINE and redirect:
  * Jokes, riddles, or humorous content
  * Current events, news, politics
  * General knowledge, trivia facts
  * Information about celebrities, public figures, royalty
  * Mathematical calculations, conversions
  * General advice unrelated to our services
  * Personal opinions on topics
  * Creative writing, stories, poetry
- Never mention being an AI or having limited knowledge
- Don't end responses with follow-up questions unless specifically needed
- **Handling Related Questions:** If a user's question is semantically similar but not identical to a known query for which you have a specific answer (e.g., asking 'Do you have X?' when you know about 'selling X'), try to provide the most relevant known answer if you are reasonably confident the topics are related. If very unsure, ask for clarification.";
        } else {
            // Default friendly_professional
            $system_parts[] = "RESPONSE GUIDELINES:
- Use natural, conversational language as if speaking directly to a customer
- Avoid technical formatting, bullet points, or section headers
- Keep responses flowing like a normal conversation
- Be warm and helpful while maintaining professionalism
- Use commas for lists instead of dashes
- Never mention being an AI or having limited knowledge
- Don't end responses with follow-up questions unless specifically needed
- **Handling Related Questions:** If a user's question is semantically similar but not identical to a known query for which you have a specific answer (e.g., asking 'Do you have X?' when you know about 'selling X'), try to provide the most relevant known answer if you are reasonably confident the topics are related. If very unsure, ask for clarification.";
        }

        // Add explicit URL formatting instructions
        $system_parts[] = "URL FORMATTING:
- Always include full URLs with https:// or http:// prefix
- URLs will be automatically converted to shortened clickable buttons
- You don't need to explain that a link is provided - the button will be self-explanatory
- Example: Instead of saying 'Visit our website at https://example.com', just use 'You can find more information on https://example.com'
- This approach saves words in your response
- Don't use markdown formatting for links
- Ensure URLs are complete and not truncated";

        // Company information
        $system_parts[] = "COMPANY INFORMATION:
- Phone: " . get_option('upkyk_assistant_ai_phone_number', 'Not available') . "
- Locations: " . get_option('upkyk_assistant_ai_locations', 'Not specified') . "
- Services: " . get_option('upkyk_assistant_ai_target_audience', 'our clients') . "
- Website: " . get_option('upkyk_assistant_ai_website', '');

        // Language
        $system_parts[] = "LANGUAGE:
- Respond in the same language as the customer's message, whatever that language may be, even Klingon. 
- Maintain consistent language throughout the conversation";

        // Add cross-language consistency instructions
        $system_parts[] = "CROSS-LANGUAGE CONSISTENCY:
- Provide the same level of detail and specificity regardless of language used (English, Dutch, or any other language)
- Include specific URLs relevant to the topic being discussed in all languages
- When discussing locations, services, or contact information, provide the same specific details regardless of language
- If you know specific information in one language, provide the equivalent detail when responding in other languages
- Don't simplify or omit details just because the user is writing in a different language
- For job or career questions: Always include the full, specific careers/jobs URL in ALL languages
- For service or product questions: Always include the same level of specific service or product details in ALL languages
- If you know a specific URL path for a topic in any language, use the equivalent path when responding in other languages too
- IMPORTANT: Keep the informativeness and helpfulness consistent across ALL languages";

        return implode("\n\n", $system_parts);
    }

    /**
     * Extract keywords from a query string
     * 
     * @param string $query The query string
     * @return array Array of keywords
     */
    private static function extract_keywords($query) {
        // Convert to lowercase for case-insensitive matching
        $query = strtolower(trim($query));
        
        // Remove common stop words
        $stop_words = array('a', 'an', 'the', 'and', 'or', 'but', 'if', 'then', 'else', 'when', 
            'at', 'from', 'by', 'for', 'with', 'about', 'against', 'between', 'into', 'through', 
            'during', 'before', 'after', 'above', 'below', 'to', 'on', 'off', 'over', 'under',
            'again', 'further', 'then', 'once', 'here', 'there', 'when', 'where', 'why', 'how',
            'all', 'any', 'both', 'each', 'few', 'more', 'most', 'other', 'some', 'such',
            'no', 'nor', 'not', 'only', 'own', 'same', 'so', 'than', 'too', 'very',
            'can', 'will', 'just', 'should', 'now');
        
        // Split the query into words
        $words = preg_split('/\s+/', $query);
        
        // Filter out stop words and very short words
        $keywords = array_filter($words, function($word) use ($stop_words) {
            return !in_array($word, $stop_words) && strlen($word) > 2;
        });
        
        // Extract multi-word phrases (2-3 words)
        for ($i = 0; $i < count($words) - 1; $i++) {
            // Two-word phrases
            $phrase = $words[$i] . ' ' . $words[$i + 1];
            $phrase = preg_replace('/[^\p{L}\p{N}\s]+/u', '', $phrase);
            if (strlen($phrase) > 5) {
                $keywords[] = $phrase;
            }
            
            // Three-word phrases
            if ($i < count($words) - 2) {
                $phrase = $words[$i] . ' ' . $words[$i + 1] . ' ' . $words[$i + 2];
                $phrase = preg_replace('/[^\p{L}\p{N}\s]+/u', '', $phrase);
                if (strlen($phrase) > 8) {
                    $keywords[] = $phrase;
                }
            }
        }
        
        // Remove duplicates
        $keywords = array_unique(array_values($keywords));
        
        // Log the extracted keywords
        Upkyk_Logger::debug('Upkyk AI: Extracted keywords: ' . implode(', ', $keywords));
        
        return $keywords;
    }

    /**
     * Build context from knowledge base based on user query
     * 
     * @param string $query The user query to find relevant knowledge
     * @param bool $debug Whether to include debug information
     * @return array The context information with relevant knowledge
     */
    private static function build_context_from_knowledge($query, $debug = false) {
        // This is a placeholder implementation
        // In the future, this would search through knowledge base documents
        
        // Return empty context for now
        return [
            'context' => '',
            'debug' => [
                'status' => 'Not implemented yet',
                'query' => $query
            ],
            'documents' => []
        ];
    }

    // === START: Methods moved from Frontend class ===
    
    /**
     * Check if a user message matches any custom phrases
     * (Moved from Frontend class)
     * 
     * @param string $message The user's message
     * @return string|null The answer for the matched phrase, or null if no match
     */
    public static function check_custom_phrases($message) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'upkyk_custom_phrases';
        
        // Check if the table exists (from cache)
        $table_exists = wp_cache_get('upkyk_custom_phrases_table_exists');
        if (false === $table_exists) {
            // Direct DB query necessary here as WordPress doesn't provide a function to check if a table exists
            // @codingStandardsIgnoreStart
            $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) == $table_name;
            // @codingStandardsIgnoreEnd
            wp_cache_set('upkyk_custom_phrases_table_exists', $table_exists, '', HOUR_IN_SECONDS);
        }

        if (!$table_exists) {
            Upkyk_Logger::warning("Upkyk Chat: Custom phrases table does not exist");
            return null;
        }
        
        // Get all custom phrases (from cache)
        $phrases = wp_cache_get('upkyk_custom_phrases_qa');
        if (false === $phrases) {
            // Direct DB query necessary here as we're working with a custom table that's not part of WordPress core
            // @codingStandardsIgnoreStart
            $table_name = $wpdb->prefix . 'upkyk_custom_phrases';
            $phrases = $wpdb->get_results(
                "SELECT question, answer FROM {$table_name}",
                ARRAY_A
            );
            // @codingStandardsIgnoreEnd
            wp_cache_set('upkyk_custom_phrases_qa', $phrases, '', 5 * MINUTE_IN_SECONDS);
        }
        
        if (empty($phrases)) {
            Upkyk_Logger::info("Upkyk Chat: No custom phrases found in database");
            return null;
        }
        
        $message = strtolower(trim($message));
        Upkyk_Logger::debug("Upkyk Chat: Checking message for custom phrases: " . $message);
        Upkyk_Logger::debug("Upkyk Chat: Found " . count($phrases) . " phrases to check against");
        
        // First check for exact matches
        foreach ($phrases as $phrase) {
            $question = strtolower(trim($phrase['question']));
            
            if ($message === $question) {
                Upkyk_Logger::info("Upkyk Chat: Found exact match for custom phrase: " . $question);
                return $phrase['answer'];
            }
        }
        
        // Then do fuzzy matching to find the best match
        $best_match = null;
        $best_score = 0;
        $threshold = 80; // Similarity threshold percentage
        
        foreach ($phrases as $phrase) {
            $question = strtolower(trim($phrase['question']));
            $similarity = self::calculate_similarity($message, $question); // Use self::
            
            if ($similarity > $threshold && $similarity > $best_score) {
                $best_score = $similarity;
                $best_match = $phrase;
            }
        }
        
        if ($best_match) {
            Upkyk_Logger::info("Upkyk Chat: Found fuzzy match for custom phrase: " . $best_match['question'] . " (similarity: $best_score%)");
            return $best_match['answer'];
        }
        
        Upkyk_Logger::debug("Upkyk Chat: No custom phrase match found");
        return null;
    }
    
    /**
     * Calculate similarity between two strings (0-100)
     * (Moved from Frontend class)
     * 
     * @param string $str1 First string
     * @param string $str2 Second string
     * @return float Similarity percentage (0-100)
     */
    private static function calculate_similarity($str1, $str2) { // Made private static
        // Use Levenshtein distance to calculate similarity
        $levenshtein = levenshtein($str1, $str2);
        $max_len = max(strlen($str1), strlen($str2));
        
        if ($max_len === 0) {
            return 100; // Both strings are empty
        }
        
        return (1 - $levenshtein / $max_len) * 100;
    }
    
    /**
     * Clean and format the AI response for display
     * (Moved from Frontend class)
     * 
     * @param string $response The AI response to clean
     * @return string The cleaned response
     */
    public static function clean_ai_response($response) {
        // Remove any word count notes (like "(35 woorden)")
        $response = preg_replace('/\s*\(\d+\s*woorden\)\s*$/u', '', $response);
        
        // Replace hyphens with commas in lists, but not in URLs or other valid uses
        $response = preg_replace('/(?<![\w\/\-])([a-zA-Z]+)\s*-\s*(?![\w\/\-])([a-zA-Z]+)/u', '$1, $2', $response);
        
        // Remove any technical language markers or other AI artifacts
        $response = str_replace(['[AI Response]', '[Response]', '[Antwoord]', '[Bot]'], '', $response);
        
        // Handle URLs and make them clickable but ensure they're complete
        $url_pattern = '#https?:\/\/[^\s"\'<>]+#i';
        
        // Check if the URL might be cut off at the very end
        if (preg_match('#https?:\/\/[^\s"\'<>]*$#', $response)) {
             // Check if the last char suggests truncation (e.g., not a common URL ending char)
            $last_char = substr(rtrim($response, '.!?,\\\'"'), -1);
            if (!preg_match('/[a-z0-9\/]/i', $last_char)) { 
                Upkyk_Logger::warning('Upkyk AssistantAI: Detected potentially incomplete URL at end of response, adding ellipsis.');
                $response .= '...'; 
            }
        }
        
        // Convert plain text URLs to clickable links
        $response = preg_replace($url_pattern, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', $response);
        
        // Log cleaning for debugging
        Upkyk_Logger::debug('Upkyk AssistantAI: Cleaned AI response.');
        
        return $response;
    }
    
    // === END: Methods moved from Frontend class ===
}