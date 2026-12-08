<?php
namespace SentientAi;

use SentientAi\Logger;

defined('ABSPATH') || exit;

class API_Handler {

    public static function init() {
        add_action('wp_ajax_sentient_ai_handle_query', [__CLASS__, 'handle_query']);
        add_action('wp_ajax_nopriv_sentient_ai_handle_query', [__CLASS__, 'handle_query']);
    }

    public static function handle_query() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'sentient_ai_query_nonce')) {
            wp_send_json_error(esc_html__('Security check failed.', 'sentient-ai'));
        }

        // Rate limiting for non-authenticated users (5 requests per minute per IP)
        global $wpdb;
        if (!is_user_logged_in()) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''));
            $transient_key = 'sentient_ai_rl_' . md5($ip);
            $option_key = '_transient_' . $transient_key;

            // Atomic increment — avoids read-then-write race condition
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s AND option_value < %d",
                $option_key, 5
            ));
            $request_count = (int) get_transient($transient_key);

            if ($request_count === 0) {
                // First request — create the transient
                set_transient($transient_key, 1, 60);
            } elseif ($request_count >= 5) {
                wp_send_json_error(esc_html__('Too many requests. Please try again later.', 'sentient-ai'));
            }
        } else {
            // Rate limit authenticated users too (50 requests per minute)
            $user_id = get_current_user_id();
            $transient_key = 'sentient_ai_rl_user_' . $user_id;
            $option_key = '_transient_' . $transient_key;

            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s AND option_value < %d",
                $option_key, 50
            ));
            $request_count = (int) get_transient($transient_key);

            if ($request_count === 0) {
                set_transient($transient_key, 1, 60);
            } elseif ($request_count >= 50) {
                wp_send_json_error(esc_html__('Daily query limit reached. Please try again later.', 'sentient-ai'));
            }
        }

        $query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';

        // Determine the visitor language for multilingual responses.
        $visitor_language = '';
        if (\SentientAi\Language_Handler::is_multilingual_enabled()) {
            $posted_lang = isset($_POST['language']) ? sanitize_text_field(wp_unslash($_POST['language'])) : '';
            if (!empty($posted_lang)) {
                $visitor_language = \SentientAi\Language_Handler::normalize_language($posted_lang);
            } else {
                // Fall back to browser detection, then content detection.
                $visitor_language = \SentientAi\Language_Handler::detect_from_browser();
                if (('en' === $visitor_language || '' === $visitor_language) && '' !== $query) {
                    $visitor_language = \SentientAi\Language_Handler::detect_from_text($query);
                }
            }
        }

        // Enforce max query length to prevent token exhaustion
        if (strlen($query) > 2000) {
            $query = substr($query, 0, 2000);
        }

        // Store pre-chat user info if provided
        if (isset($_POST['user_info']) && !empty($_POST['user_info'])) {
            $user_info = json_decode(wp_unslash($_POST['user_info']), true);
            if (is_array($user_info)) {
                $sanitized_info = [];
                if (isset($user_info['name'])) {
                    $sanitized_info['name'] = sanitize_text_field($user_info['name']);
                }
                if (isset($user_info['email'])) {
                    $sanitized_info['email'] = sanitize_email($user_info['email']);
                }
                if (!empty($sanitized_info)) {
                    set_transient('sentient_ai_user_' . $session_id, $sanitized_info, DAY_IN_SECONDS);
                    if (class_exists('\SentientAi\Contact_Manager')) {
                        \SentientAi\Contact_Manager::save_contact($session_id, $sanitized_info);
                    }
                }
            }
        }

        // Page context for content-aware responses
        $page_context = '';
        if (get_option('sentient_ai_content_aware_enabled', false)) {
            $page_url = isset($_POST['page_url']) ? esc_url_raw(wp_unslash($_POST['page_url'])) : '';
            $page_title = isset($_POST['page_title']) ? sanitize_text_field(wp_unslash($_POST['page_title'])) : '';
            if (!empty($page_url)) {
                $post_id = url_to_postid($page_url);
                if ($post_id) {
                    $post = get_post($post_id);
                    if ($post && $post->post_status === 'publish') {
                        $content = wp_strip_all_tags($post->post_content);
                        $excerpt = !empty($post->post_excerpt) ? $post->post_excerpt : wp_trim_words($content, 100);
                        $page_context = sprintf(
                            "\n\n[Current Page Context]\nTitle: %s\nURL: %s\nContent: %s\n[/Current Page Context]",
                            $post->post_title,
                            $page_url,
                            $excerpt
                        );
                    }
                }
            }
        }

        // Role-based query limits
        if (get_option('sentient_ai_role_limit_enabled', false)) {
            $user_id = get_current_user_id();
            if ($user_id) {
                $limit_key = 'sentient_ai_query_count_' . $user_id . '_' . gmdate('Ymd');
                $daily_count = intval(get_transient($limit_key));
                $max_queries = intval(get_option('sentient_ai_role_limit_queries', 50));
                if ($daily_count >= $max_queries) {
                    Logger::debug_log('[sentientai] Query limit reached for user #' . $user_id);
                    wp_send_json_success([
                        'reply'      => esc_html__('You have reached your daily query limit. Please try again tomorrow.', 'sentient-ai'),
                        'session_id' => $session_id,
                        'confidence' => 0,
                        'sources'    => [],
                        'should_escalate' => false,
                        'sentiment'  => 'neutral',
                        'interaction_id' => false,
                        'limited'    => true,
                        'suggested_questions' => [],
                    ]);
                }
                set_transient($limit_key, $daily_count + 1, DAY_IN_SECONDS);
            }
        }

        // IP Ban check
        $banned_ips_raw = get_option('sentient_ai_banned_ips', '');
        if (!empty($banned_ips_raw)) {
            $banned_ips = array_filter(array_map('trim', explode("\n", $banned_ips_raw)));
            $visitor_ip = filter_input(INPUT_SERVER, 'REMOTE_ADDR', FILTER_VALIDATE_IP) ?: '';
            if ($visitor_ip && in_array($visitor_ip, $banned_ips, true)) {
                wp_send_json_error(esc_html__('Access denied.', 'sentient-ai'));
            }
        }

        // Banned words filter
        $banned_words_raw = get_option('sentient_ai_banned_words', '');
        if (!empty($banned_words_raw) && !empty($query)) {
            $banned_words = array_filter(array_map('trim', explode("\n", $banned_words_raw)));
            foreach ($banned_words as $word) {
                if ($word && stripos($query, $word) !== false) {
                    Logger::debug_log('[sentientai] Banned word detected in query');
                    wp_send_json_success([
                        'reply'      => esc_html__('Your message contains restricted content. Please rephrase.', 'sentient-ai'),
                        'session_id' => $session_id,
                        'confidence' => 0,
                        'sources'    => [],
                        'should_escalate' => false,
                        'sentiment'  => 'neutral',
                        'interaction_id' => false,
                        'suggested_questions' => [],
                    ]);
                }
            }
        }

        Logger::debug_log('[sentientai] Incoming query: ' . esc_html($query));

        if (empty($query)) {
            wp_send_json_error(esc_html__('Empty query.', 'sentient-ai'));
        }

        // Sanitize query for prompt injection
        $sanitized = Prompt_Sanitizer::sanitize($query);
        if ($sanitized['blocked']) {
            Logger::debug_log('[sentientai] Prompt injection blocked');
            wp_send_json_success([
                'reply'      => esc_html__('I cannot process that request. Please ask a different question.', 'sentient-ai'),
                'session_id' => $session_id,
                'confidence' => 0,
                'sources'    => [],
                'should_escalate' => false,
                'sentiment'  => 'neutral',
                'interaction_id' => false,
                'suggested_questions' => [],
            ]);
        }
        $query = $sanitized['clean'];

        // Generate session ID if not provided
        if (empty($session_id)) {
            $session_id = 'guest_' . md5(wp_generate_password(16));
        }

        // Analyze sentiment
        $sentiment = ['emotion' => 'neutral', 'confidence' => 0, 'scores' => []];
        if (get_option('sentient_ai_empathy_enabled', true)) {
            $sentiment = Sentiment_Analyzer::analyze($query);
            Logger::debug_log('[sentientai] Sentiment: ' . $sentiment['emotion'] . ' (' . $sentiment['confidence'] . ')');
        }

        // Extract topic for learning
        $topic = Topic_Clusterer::extract_topic($query);

        // Check for persistent frustration escalation
        $force_escalation = false;
        if (get_option('sentient_ai_empathy_enabled', true)) {
            $force_escalation = Empathy_Prompter::should_force_escalation($session_id);
        }

        // Get conversation history for context (sanitize to prevent prompt injection via history)
        $context_size = intval(get_option('sentient_ai_context_size', 5));
        $history = Conversation_Handler::get_history_for_ai($session_id, $context_size);
        foreach ($history as &$msg) {
            $sanitized = Prompt_Sanitizer::sanitize($msg['content']);
            $msg['content'] = $sanitized['clean'];
        }
        unset($msg);

        // Save user message to DB
        $user_id = get_current_user_id();
        Conversation_Handler::save_message($session_id, 'user', $query, $user_id, $visitor_language);

        // Check for autopilot intent (admin only)
        if (is_user_logged_in() && current_user_can('manage_options')) {
            $intent = Autopilot_Agent::classify_intent($query);
            if ($intent) {
                Logger::debug_log('[sentientai] Autopilot intent detected: ' . $intent['action']);

                try {
                    $action_result = Autopilot_Agent::execute_action($intent['action'], $query);
                } catch (\Throwable $e) {
                    Logger::debug_log('[sentientai] Autopilot action error: ' . $e->getMessage());
                    $action_result = [
                        'success' => false,
                        'message' => __('An error occurred while processing the autopilot action.', 'sentient-ai'),
                    ];
                }

                $content = isset($action_result['message']) ? $action_result['message'] : __('No response.', 'sentient-ai');
                Conversation_Handler::save_message($session_id, 'assistant', $content, $user_id, $visitor_language);

                $response = [
                    'reply'           => $content,
                    'session_id'      => $session_id,
                    'confidence'      => 100,
                    'sources'         => [],
                    'should_escalate' => false,
                    'sentiment'       => 'neutral',
                    'interaction_id'  => false,
                    'is_autopilot'    => true,
                    'language'        => $visitor_language,
                    'needs_approval'  => $action_result['needs_approval'] ?? false,
                    'suggested_questions' => [],
                ];

                if (!empty($action_result['success'])) {
                    wp_send_json_success($response);
                } else {
                    wp_send_json_error($response);
                }
            }
        }

        // Check for WooCommerce product queries
        // 1. Check for comparison queries first (e.g., "compare X and Y", "X vs Y")
        $comparison_products = WooCommerce_Integration::detect_comparison_query($query);
        if ($comparison_products) {
            Logger::debug_log('[sentientai] WooCommerce comparison detected: ' . implode(' vs ', $comparison_products));
            $comparison = WooCommerce_Integration::compare_products($comparison_products);

            if (!empty($comparison['products']) && count($comparison['products']) >= 2) {
                $content = WooCommerce_Integration::format_comparison_response($comparison);
                $content_html = WooCommerce_Integration::format_comparison_response_html($comparison);
                $schema_json = WooCommerce_Integration::generate_comparison_schema($comparison);
                Conversation_Handler::save_message($session_id, 'assistant', $content, $user_id, $visitor_language);

                $sources = array_map(function ($p) {
                    return ['type' => 'product', 'title' => $p['name'], 'url' => $p['url']];
                }, $comparison['products']);

                wp_send_json_success([
                    'reply'           => wp_kses_post($content),
                    'reply_html'      => wp_kses_post($content_html),
                    'schema_json'     => $schema_json,
                    'session_id'      => $session_id,
                    'confidence'      => 95,
                    'sources'         => $sources,
                    'should_escalate' => false,
                    'sentiment'       => 'neutral',
                    'interaction_id'  => false,
                    'is_woo'          => true,
                    'language'        => $visitor_language,
                    'is_comparison'   => true,
                    'is_seo'          => true,
                    'suggested_questions' => self::generate_suggested_questions($query, $content, $sentiment['emotion'], $topic),
                ]);
            }
            // If comparison failed, fall through to regular search
        }

        // 2. Check for filtered search queries (e.g., "red shoes under $50", "cheapest electronics")
        if (WooCommerce_Integration::is_filtered_search($query)) {
            Logger::debug_log('[sentientai] WooCommerce filtered search detected');
            $filtered_results = WooCommerce_Integration::search_products($query);

            if (!empty($filtered_results)) {
                $content = WooCommerce_Integration::format_multi_product_response($filtered_results, $query);
                $content_html = WooCommerce_Integration::format_multi_product_response_html($filtered_results, $query);
                $schema_json = WooCommerce_Integration::generate_product_list_schema($filtered_results, $query);
                Conversation_Handler::save_message($session_id, 'assistant', $content, $user_id, $visitor_language);

                $sources = array_map(function ($p) {
                    return ['type' => 'product', 'title' => $p['name'], 'url' => $p['url']];
                }, $filtered_results);

                wp_send_json_success([
                    'reply'           => wp_kses_post($content),
                    'reply_html'      => wp_kses_post($content_html),
                    'schema_json'     => $schema_json,
                    'session_id'      => $session_id,
                    'confidence'      => 90,
                    'sources'         => $sources,
                    'should_escalate' => false,
                    'sentiment'       => 'neutral',
                    'interaction_id'  => false,
                    'is_woo'          => true,
                    'language'        => $visitor_language,
                    'is_filtered'     => true,
                    'is_seo'          => true,
                    'suggested_questions' => self::generate_suggested_questions($query, $content, $sentiment['emotion'], $topic),
                ]);
            }
        }

        // 3. Standard single product lookup
        $woo_product = WooCommerce_Integration::get_product_info($query);
        if ($woo_product) {
            Logger::debug_log('[sentientai] WooCommerce product found: ' . $woo_product['name']);
            $content = WooCommerce_Integration::format_product_response($woo_product);
            $content_html = WooCommerce_Integration::format_product_response_html($woo_product);
            Conversation_Handler::save_message($session_id, 'assistant', $content, $user_id, $visitor_language);

            wp_send_json_success([
                'reply'           => wp_kses_post($content),
                'reply_html'      => wp_kses_post($content_html),
                'session_id'      => $session_id,
                'confidence'      => 95,
                'sources'         => [['type' => 'product', 'title' => $woo_product['name'], 'url' => $woo_product['url']]],
                'should_escalate' => false,
                'sentiment'       => 'neutral',
                'interaction_id'  => false,
                'is_woo'          => true,
                'language'        => $visitor_language,
                'is_seo'          => true,
                'suggested_questions' => self::generate_suggested_questions($query, $content, $sentiment['emotion'], $topic),
            ]);
        }

        // Check for order status queries
        $woo_order = WooCommerce_Integration::get_order_info($query);
        if ($woo_order) {
            Logger::debug_log('[sentientai] WooCommerce order found: #' . $woo_order['id']);
            $content = WooCommerce_Integration::format_order_response($woo_order);
            Conversation_Handler::save_message($session_id, 'assistant', $content, $user_id, $visitor_language);

            wp_send_json_success([
                'reply'           => wp_kses_post($content),
                'session_id'      => $session_id,
                'confidence'      => 100,
                'sources'         => [],
                'should_escalate' => false,
                'sentiment'       => 'neutral',
                'interaction_id'  => false,
                'is_woo'          => true,
                'language'        => $visitor_language,
                'suggested_questions' => self::generate_suggested_questions($query, $content, $sentiment['emotion'], $topic),
            ]);
        }

        // Privacy Mode: nothing the visitor typed may reach an outside service. Enforced here, on the server.
        $privacy_mode = (bool) get_option('sentient_ai_privacy_mode', false);

        // Try semantic vector search (if enabled). It sends the question to an embedding provider, so not in Privacy Mode.
        $vector_results = $privacy_mode ? [] : Vector_DB::query($query);
        $semantic_match = null;
        if (!empty($vector_results)) {
            $best = $vector_results[0];
            if ($best['score'] >= 65) {
                $matched_post = get_post($best['post_id']);
                if ($matched_post) {
                    $semantic_match = [
                        'content' => wp_strip_all_tags($matched_post->post_content),
                        'id'      => $matched_post->ID,
                        'title'   => $matched_post->post_title,
                        'score'   => $best['score'],
                    ];
                }
            }
        }

        if ($semantic_match) {
            Logger::debug_log('[sentientai] Matched via semantic vector search (score: ' . $semantic_match['score'] . '%)');
            $content = wp_kses_post($semantic_match['content']);

            // Localize the vector content when the visitor uses a non-English language.
            if (!empty($visitor_language) && 'en' !== $visitor_language) {
                $content = \SentientAi\Language_Handler::get_translated_text($content, $visitor_language);
                $content = wp_kses_post($content);
            }

            $confidence = $semantic_match['score'];
            $sources = [Source_Tracker::track_faq_source($semantic_match['id'])];

            $log_id = Logger::log_query($query, 'semantic', $content, $semantic_match['id'], ['language' => $visitor_language]);
            if ($log_id) {
                Confidence_Scorer::save_confidence_data($log_id, $confidence, $sources);
                Sentiment_Analyzer::save_sentiment($log_id, $sentiment);
            }

            Conversation_Handler::save_message($session_id, 'assistant', $content, $user_id, $visitor_language);
            $interaction_id = Memory_Handler::track_interaction($session_id, $query, $content, 'semantic', $topic);

            wp_send_json_success([
                'reply'       => $content,
                'session_id'  => $session_id,
                'confidence'  => $confidence,
                'sources'     => Source_Tracker::format_for_display($sources),
                'should_escalate' => $force_escalation || Confidence_Scorer::should_escalate($confidence),
                'sentiment'   => $sentiment['emotion'],
                'interaction_id' => $interaction_id,
                'language'    => $visitor_language,
                'suggested_questions' => self::generate_suggested_questions($query, $content, $sentiment['emotion'], $topic),
            ]);
        }

        // Try knowledge base chunk search (if indexed documents exist)
        $kb_context_for_ai = '';
        $kb_source_data    = [];
        if (!$privacy_mode && class_exists('\SentientAi\KB_Handler')) {
            $kb_results = KB_Handler::search($query, 5);
            if (!empty($kb_results)) {
                // Collect top matching chunks as context for the AI so it can
                // synthesize a detailed answer rather than returning a raw preview.
                $kb_context_parts  = [];
                $kb_best_score     = 0;
                foreach ($kb_results as $kb_result) {
                    if ($kb_result['score'] >= 50) {
                        $chunk_text = $kb_result['full_text'];
                        // Prefer a pre-translated chunk (auto-translation) when available.
                        if (!empty($visitor_language) && 'en' !== $visitor_language) {
                            $pre_translated = \SentientAi\Language_Handler::get_kb_chunk_translation($kb_result['chunk_id'], $visitor_language);
                            if ('' !== $pre_translated) {
                                $chunk_text = $pre_translated;
                            }
                        }
                        $kb_context_parts[] = $chunk_text;
                        if ($kb_result['score'] > $kb_best_score) {
                            $kb_best_score     = $kb_result['score'];
                            $kb_source_data    = [[
                                'type'  => 'kb',
                                'id'    => $kb_result['chunk_id'],
                                'title' => 'Knowledge Base: ' . $kb_result['filename'],
                                'url'   => '',
                            ]];
                        }
                    }
                }

                if (!empty($kb_context_parts)) {
                    $kb_context_for_ai = implode("\n---\n", array_slice($kb_context_parts, 0, 3));
                    Logger::debug_log('[sentientai] Collected KB context for AI (best score: ' . $kb_best_score . '%)');
                }
            }
        }

        // Try to match FAQs by keyword.
        // If knowledge base context was already found, prefer the AI fallback
        // path below: it answers from the KB content and already localizes the
        // response via the language instruction, avoiding a redundant
        // translation API call (which can exhaust low credit balances).
        $faq_response = empty($kb_context_for_ai) ? self::match_faq($query) : false;
        if ($faq_response) {
            Logger::debug_log('[sentientai] Matched FAQ response');
            $content = wp_kses_post($faq_response['content']);

            // Localize the FAQ answer when the visitor uses a non-English language.
            if (!empty($visitor_language) && 'en' !== $visitor_language) {
                // Prefer a pre-translated answer (auto-translation) — instant, no API call.
                $pre_translated = \SentientAi\Language_Handler::get_faq_translation($faq_response['id'], $visitor_language);
                if ('' !== $pre_translated) {
                    $content = wp_kses_post($pre_translated);
                } elseif (!$privacy_mode) {
                    $content = \SentientAi\Language_Handler::get_translated_text($content, $visitor_language);
                    $content = wp_kses_post($content);
                }
            }

            // Calculate confidence and sources
            $confidence = Confidence_Scorer::faq_response_confidence($query, $faq_response['title'], $content);
            $sources = [Source_Tracker::track_faq_source($faq_response['id'])];

            // Log with confidence and sentiment data
            $log_id = Logger::log_query($query, 'faq', $content, $faq_response['id'], ['language' => $visitor_language]);
            if ($log_id) {
                Confidence_Scorer::save_confidence_data($log_id, $confidence, $sources);
                Sentiment_Analyzer::save_sentiment($log_id, $sentiment);
            }

            Conversation_Handler::save_message($session_id, 'assistant', $content, $user_id, $visitor_language);

            // Track for learning
            $interaction_id = Memory_Handler::track_interaction($session_id, $query, $content, 'faq', $topic);

            wp_send_json_success([
                'reply'       => $content,
                'session_id'  => $session_id,
                'confidence'  => $confidence,
                'sources'     => Source_Tracker::format_for_display($sources),
                'should_escalate' => $force_escalation || Confidence_Scorer::should_escalate($confidence),
                'sentiment'   => $sentiment['emotion'],
                'interaction_id' => $interaction_id,
                'language'    => $visitor_language,
                'suggested_questions' => self::generate_suggested_questions($query, $content, $sentiment['emotion'], $topic),
            ]);
        }

        // No AI key saved, or Privacy Mode on: answer from the site's own content, never call a provider.
        if ($privacy_mode || !Site_Brain::has_any_ai_key()) {
            $site_match = Site_Brain::match($query);
            $reply = $site_match ? $site_match['content'] : Site_Brain::no_answer_message();
            $confidence = $site_match ? $site_match['confidence'] : 0;
            $sources = $site_match ? [Source_Tracker::track_faq_source($site_match['id'])] : [];

            Logger::log_query($query, 'faq', $reply, $site_match ? $site_match['id'] : null, ['language' => $visitor_language]);
            Conversation_Handler::save_message($session_id, 'assistant', $reply, $user_id, $visitor_language);

            wp_send_json_success([
                'reply'           => $reply,
                'session_id'      => $session_id,
                'confidence'      => $confidence,
                'sources'         => Source_Tracker::format_for_display($sources),
                'should_escalate' => !$site_match || $confidence < 50 || $force_escalation,
                'sentiment'       => $sentiment['emotion'],
                'interaction_id'  => false,
                'language'        => $visitor_language,
                'suggested_questions' => [],
            ]);
        }

        // Fallback to AI
        Logger::debug_log('[sentientai] Using AI fallback');
        $contextual_query = $page_context ? $query . "\n\nContext: The user is on a page with the following content:\n" . $page_context : $query;

        // If a knowledge base match was found, include it as context so the AI
        // can synthesize a detailed answer grounded in the document content.
        if (!empty($kb_context_for_ai)) {
            $contextual_query .= "\n\n[Knowledge Base Content]\n"
                . "Answer the user's question using the following knowledge base content as the primary source. "
                . "Synthesize a detailed, well-structured answer based on this information.\n\n"
                . $kb_context_for_ai
                . "\n[/Knowledge Base Content]";
        }

        // Reinforce the language instruction directly in the query. Some
        // providers (e.g. Hugging Face open models) under-follow the system
        // role, so embedding it in the user turn is more reliable.
        $language_instruction = \SentientAi\Language_Handler::get_language_instruction($visitor_language);
        if (!empty($language_instruction)) {
            $contextual_query .= "\n\n" . $language_instruction;
        }

        $ai_result = self::get_ai_response($contextual_query, $history, $sentiment, $visitor_language);
        $sanitized_ai_response = is_string($ai_result['response']) ? wp_kses_post($ai_result['response']) : '';
        $sources = $ai_result['sources'] ?? [];
        // If KB content was used as context, attribute it in the response sources.
        if (!empty($kb_source_data) && $sanitized_ai_response) {
            $sources = array_merge($kb_source_data, is_array($sources) ? $sources : []);
        }
        $usage_meta = $ai_result['usage_meta'] ?? [];
        $debug_detail = $ai_result['debug_detail'] ?? '';

        if (!$sanitized_ai_response) {
            Logger::debug_log('[sentientai] AI response failed or empty');
        }

        // Calculate confidence
        $confidence = Confidence_Scorer::ai_confidence($query, $sanitized_ai_response, $sources);

        // Log with debug detail appended (only in DB, not sent to frontend)
        $log_response = $sanitized_ai_response;
        if (!empty($debug_detail)) {
            $log_response .= "\n\n[Debug: {$debug_detail}]";
        }
        $usage_meta['language'] = $visitor_language;
        $log_id = Logger::log_query($query, 'ai', $log_response, null, $usage_meta);
        if ($log_id) {
            Confidence_Scorer::save_confidence_data($log_id, $confidence, $sources);
            Sentiment_Analyzer::save_sentiment($log_id, $sentiment);
        }

        // Save AI response to DB
        if ($sanitized_ai_response) {
            Conversation_Handler::save_message($session_id, 'assistant', $sanitized_ai_response, $user_id, $visitor_language);
        }

        // Track for learning
        $interaction_id = Memory_Handler::track_interaction($session_id, $query, $sanitized_ai_response, 'ai', $topic);

        wp_send_json_success([
            'reply'      => $sanitized_ai_response ?: esc_html__('No response available.', 'sentient-ai'),
            'session_id' => $session_id,
            'confidence' => $confidence,
            'sources'    => Source_Tracker::format_for_display($sources),
            'should_escalate' => $force_escalation || Confidence_Scorer::should_escalate($confidence),
            'sentiment'  => $sentiment['emotion'],
            'interaction_id' => $interaction_id,
            'language'   => $visitor_language,
            'suggested_questions' => self::generate_suggested_questions($query, $sanitized_ai_response, $sentiment['emotion'], $topic),
        ]);
    }

    private static function match_faq($query) {
        // Use cached FAQ data if available
        $cache_key = 'sentient_ai_faqs_cache';
        $faqs = wp_cache_get($cache_key, 'sentientai');

        if (false === $faqs) {
            $args = [
                'post_type'      => 'sentient_ai_faq',
                'posts_per_page' => 50,
                'post_status'    => 'publish',
                'no_found_rows'  => true,
            ];
            $faqs = get_posts($args);

            // Cache for 5 minutes
            wp_cache_set($cache_key, $faqs, 'sentientai', 5 * MINUTE_IN_SECONDS);
        }

        foreach ($faqs as $faq) {
            $keywords = get_post_meta($faq->ID, '_sentient_ai_faq_keywords', true);
            if (!$keywords) continue;

            $keyword_array = array_map('trim', explode(',', $keywords));
            foreach ($keyword_array as $keyword) {
                if (empty($keyword)) continue;
                // Use word boundary matching to prevent false positives (e.g., "car" matching "scarcity")
                $pattern = '/\b' . preg_quote($keyword, '/') . '\b/i';
                if (preg_match($pattern, $query)) {
                    return [
                        'content' => wp_strip_all_tags($faq->post_content),
                        'id'      => $faq->ID,
                        'title'   => $faq->post_title,
                    ];
                }
            }
        }

        return false;
    }

    private static function get_ai_response($query, $history = [], $sentiment = [], $language_code = '') {
        $provider = get_option('sentient_ai_ai_provider', 'openai');
        Logger::debug_log('[sentientai] Selected AI provider: ' . esc_html($provider));

        // Get emotion-aware system prompt
        $custom_prompt = get_option('sentient_ai_custom_system_prompt', '');
        $base_prompt = !empty($custom_prompt) ? $custom_prompt : Empathy_Prompter::get_default_base_prompt();
        $system_prompt = Empathy_Prompter::get_system_prompt(
            $sentiment['emotion'] ?? 'neutral',
            $base_prompt,
            $sentiment['confidence'] ?? 0,
            $language_code
        );

        $start_time = microtime(true);

        // Use failover handler for provider routing
        $result = Failover_Handler::execute($query, $history, $system_prompt, $provider);

        $elapsed_ms = round((microtime(true) - $start_time) * 1000);

        // Track usage metadata for logging
        $usage_meta = [
            'provider'      => $result['provider'] ?: $provider,
            'model'         => get_option('sentient_ai_' . ($result['provider'] ?: $provider) . '_model', ''),
            'tokens_used'   => ($result['usage']['prompt_tokens'] ?? 0) + ($result['usage']['completion_tokens'] ?? 0),
            'latency_ms'    => $elapsed_ms,
            'estimated_cost'=> $result['cost'] ?? 0.0,
        ];

        // Store usage meta for the caller to pass to Logger
        $result['usage_meta'] = $usage_meta;

        // Track sources based on provider
        if (!empty($result['provider'])) {
            switch ($result['provider']) {
                case 'openrouter':
                    $faqs = get_posts([
                        'post_type'      => 'sentient_ai_faq',
                        'posts_per_page' => 10,
                        'post_status'    => 'publish',
                        'no_found_rows'  => true,
                    ]);
                    $result['sources'] = Source_Tracker::track_openrouter_sources($faqs);
                    break;
                case 'openai':
                    $assistant_id = get_option('sentient_ai_openai_assistant_id');
                    if ($assistant_id) {
                        $result['sources'] = [Source_Tracker::track_assistant_source($assistant_id)];
                    }
                    break;
            }
        }

        // If failover returned an error message (all providers failed)
        if (!empty($result['failover_log'])) {
            $all_failed = true;
            foreach ($result['failover_log'] as $log_entry) {
                if ($log_entry['status'] === 'success') {
                    $all_failed = false;
                    break;
                }
            }

            if ($all_failed) {
                $error_data = [
                    'provider'  => $provider,
                    'model'     => $usage_meta['model'],
                    'error'     => 'All providers failed',
                    'status'    => 0,
                    'timestamp' => current_time('mysql'),
                    'failover'  => $result['failover_log'],
                ];
                set_transient('sentient_ai_last_api_error', $error_data, 7 * DAY_IN_SECONDS);

                if (!get_transient('sentient_ai_error_email_sent')) {
                    set_transient('sentient_ai_error_email_sent', true, 7 * DAY_IN_SECONDS);

                    $admin_email = get_option('admin_email');
                    $site_name   = get_bloginfo('name');
                    $subject     = "[Sentient AI] API Error — All Providers Failed";

                    $body  = "AI Provider Error Report\n";
                    $body .= "========================\n\n";
                    $body .= "Site:       {$site_name}\n";
                    $body .= "Primary:    {$provider}\n";
                    $body .= "Error:      All providers in failover chain failed\n";
                    $body .= "Time:       " . current_time('mysql') . "\n\n";
                    $body .= "Failover Log:\n";
                    foreach ($result['failover_log'] as $log_entry) {
                        $body .= "  - {$log_entry['provider']}: {$log_entry['status']} ({$log_entry['reason']})\n";
                    }
                    $body .= "\nSettings: " . admin_url('admin.php?page=sentientai-settings&tab=providers');

                    wp_mail($admin_email, $subject, $body);
                }
            } else {
                // At least one provider succeeded — clear error transients
                delete_transient('sentient_ai_last_api_error');
                delete_transient('sentient_ai_error_email_sent');
            }
        } else {
            delete_transient('sentient_ai_last_api_error');
            delete_transient('sentient_ai_error_email_sent');
        }

        return [
            'response'     => $result['response'],
            'sources'      => $result['sources'],
            'usage_meta'   => $usage_meta,
            'debug_detail' => $result['debug_detail'] ?? '',
        ];
    }

    private static function generate_suggested_questions($query, $reply, $sentiment, $topic) {
        $suggestions = [];
        $query_lower = strtolower($query);

        if ($sentiment === 'frustrated') {
            $suggestions[] = __('Can you explain that differently?', 'sentient-ai');
            $suggestions[] = __('Is there a simpler solution?', 'sentient-ai');
        } elseif ($sentiment === 'confused') {
            $suggestions[] = __('Can you give me an example?', 'sentient-ai');
            $suggestions[] = __('What are the next steps?', 'sentient-ai');
        }

        if (!empty($topic)) {
            $suggestions[] = sprintf(__('Tell me more about %s', 'sentient-ai'), $topic);
            $suggestions[] = sprintf(__('What else should I know about %s?', 'sentient-ai'), $topic);
        }

        if (stripos($reply, 'WooCommerce') !== false || stripos($reply, 'product') !== false || stripos($reply, 'price') !== false) {
            $suggestions[] = __('Show me similar products', 'sentient-ai');
            $suggestions[] = __('Compare this with other options', 'sentient-ai');
        }

        $words = preg_split('/\s+/', strtolower(preg_replace('/[^\w\s]/', '', $query)));
        $stop_words = ['a','an','the','is','are','was','were','be','been','being','have','has','had','do','does','did','will','would','could','should','may','might','can','shall','to','of','in','for','on','with','at','by','from','as','into','through','during','before','after','above','below','between','out','off','over','under','again','further','then','once','here','there','when','where','why','how','all','each','every','both','few','more','most','other','some','such','no','nor','not','only','own','same','so','than','too','very','just','because','but','and','or','if','while','about','against','it','its','i','me','my','we','our','you','your','he','him','his','she','her','they','them','their','what','which','who','whom','this','that','these','those','am', 'get', 'know', 'want', 'need', 'tell', 'show', 'make', 'go', 'see', 'use', 'find', 'like', 'say', 'think', 'look'];
        $words = array_filter($words, function($w) use ($stop_words) {
            return strlen($w) > 2 && !in_array($w, $stop_words);
        });
        $keywords = array_values($words);

        if (!empty($keywords)) {
            $suggestions[] = sprintf(__('How does %s work?', 'sentient-ai'), $keywords[0]);
            if (isset($keywords[1])) {
                $suggestions[] = sprintf(__('Tell me about %s and %s', 'sentient-ai'), $keywords[0], $keywords[1]);
            }
        }

        $suggestions = array_values(array_unique($suggestions));
        return array_slice($suggestions, 0, 3);
    }
}
