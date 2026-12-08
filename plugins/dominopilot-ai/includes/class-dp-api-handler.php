<?php
if (!defined('ABSPATH')) {
    exit;
}

class DominoPilot_AI_API_Handler
{
    public static function init()
    {
        add_action('wp_ajax_dominopilot_chat', array(__CLASS__, 'handle_chat_ajax'));
        add_action('wp_ajax_nopriv_dominopilot_chat', array(__CLASS__, 'handle_chat_ajax'));
    }

    public static function handle_chat_ajax()
    {
        if (!check_ajax_referer('dp_chat_nonce', 'security', false)) {
            wp_send_json_error(array('message' => 'Security check failed'));
        }

        $message = isset($_POST['message']) ? sanitize_text_field(wp_unslash($_POST['message'])) : '';
        $history = array();

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $raw_post_history = isset($_POST['history']) && is_array($_POST['history']) ? wp_unslash($_POST['history']) : array();
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        foreach ($raw_post_history as $item) {
            if (is_array($item)) {
                $history[] = array(
                    'role' => isset($item['role']) ? sanitize_text_field($item['role']) : '',
                    'content' => isset($item['content']) ? sanitize_textarea_field($item['content']) : ''
                );
            }
        }

        if (empty($message)) {
            wp_send_json_error(array('message' => 'Empty message'));
        }

        $config = get_option(DOMINOPILOT_AI_OPTION_NAME);

        // Isolate the current user message and the last user message
        $current_message = $message;
        $last_message = '';

        if (!empty($history)) {
            $user_messages = array();
            foreach ($history as $h) {
                if ($h['role'] === 'user') {
                    $user_messages[] = $h['content'];
                }
            }
            if (count($user_messages) > 0) {
                $last_message = end($user_messages);
            }
        }

        $context_source = isset($config['chat_context_source']) ? $config['chat_context_source'] : 'both';

        // Build dynamic site context for the AI
        $context = self::build_site_context($current_message, $last_message, $context_source);

        $default_prompt = "You are an AI assistant for this specific website. You MUST ONLY answer questions related to the website's content, products, or general relevant topics (e.g., e-commerce queries, product details, services offered). If a user asks about anything completely unrelated (e.g., politics, coding, history, how to tie a tie), politely decline and steer them back to our offerings.";
        $system_prompt = isset($config['chat_prompt']) && !empty($config['chat_prompt']) ? $config['chat_prompt'] : $default_prompt;

        $formatting_rule = "\n\nCRITICAL RULE: When sharing a link to a product or article, you MUST format it as a markdown link using the exact Title as the clickable text. Example: [Product/Article Title](http://example.com/url). NEVER output a bare URL.";
        if (($context_source === 'both' || $context_source === 'knowledgebase_only') && !empty($config['chat_knowledgebase'])) {
            $context .= "--- Company Knowledgebase & FAQ ---\n" . $config['chat_knowledgebase'] . "\n\n";
        }

        $full_system_prompt = $system_prompt . $formatting_rule . "\n\n=== SITE CONTEXT (For your reference) ===\n" . $context;

        $messages = array(
            array('role' => 'system', 'content' => $full_system_prompt)
        );

        if (is_array($history)) {
            $history = array_slice($history, -6); // Keep last 6 messages for context limits
            foreach ($history as $h) {
                if (isset($h['role']) && isset($h['content'])) {
                    $role = $h['role'] === 'user' ? 'user' : 'assistant';
                    $messages[] = array(
                        'role' => $role,
                        'content' => sanitize_textarea_field($h['content'])
                    );
                }
            }
        }

        $messages[] = array('role' => 'user', 'content' => $message);

        $result = self::call_ai_api_raw($config, $messages);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        // Allow some basic HTML tags in response including links
        $allowed_html = array(
            'a' => array(
                'href' => array(),
                'title' => array(),
                'target' => array()
            ),
            'br' => array(),
            'em' => array(),
            'strong' => array(),
            'b' => array(),
            'i' => array(),
            'p' => array(),
            'ul' => array(),
            'li' => array(),
        );

        wp_send_json_success(array('message' => wp_kses($result, $allowed_html)));
    }

    private static function build_site_context($current_message, $last_message = '', $context_source = 'both')
    {
        $context = "Site Name: " . get_bloginfo('name') . "\n";
        $context .= "Tagline: " . get_bloginfo('description') . "\n\n";

        if ($context_source === 'knowledgebase_only') {
            return $context;
        }

        // More comprehensive stop words for conversational AI
        $stop_words = array('the', 'is', 'at', 'which', 'and', 'what', 'how', 'when', 'are', 'tell', 'me', 'about', 'can', 'you', 'want', 'any', 'have', 'do', 'does', 'has', 'get', 'got', 'give', 'show', 'like', 'some', 'there', 'their', 'we', 'our', 'all', 'of', 'your', 'site', 'website', 'blog', 'post', 'blogpost', 'article');

        $sanitize_query = function ($q) use ($stop_words) {
            $words = explode(' ', strtolower(preg_replace('/[^a-zA-Z0-9 ]/', '', $q)));
            $keywords = array();
            foreach ($words as $w) {
                $w = trim($w);
                if (strlen($w) > 2 && !in_array($w, $stop_words)) {
                    $keywords[] = $w;
                }
            }
            return $keywords;
        };

        $current_keywords = $sanitize_query($current_message);
        $fallback_keywords = $sanitize_query($last_message);

        $all_keywords = array_unique(array_merge($current_keywords, $fallback_keywords));
        $all_keywords = array_slice($all_keywords, 0, 5); // Max 5 keywords

        $product_context_found = false;
        $post_context_found = false;

        // Search WooCommerce Products
        if (class_exists('WooCommerce')) {
            $product_ids = array();

            // Try the exact phrase first
            if (!empty(trim($current_message))) {
                $exact_query = new WP_Query(array('post_type' => 'product', 'post_status' => 'publish', 's' => $current_message, 'posts_per_page' => 5, 'fields' => 'ids'));
                $product_ids = array_merge($product_ids, $exact_query->posts);
            }

            // Provide search by mapped keywords if exact phrase yields nothing
            if (empty($product_ids)) {
                foreach ($all_keywords as $kw) {
                    $kw_query = new WP_Query(array('post_type' => 'product', 'post_status' => 'publish', 's' => $kw, 'posts_per_page' => 5, 'fields' => 'ids'));
                    $product_ids = array_merge($product_ids, $kw_query->posts);
                }
            }

            $product_ids = array_unique($product_ids);

            if (!empty($product_ids)) {
                $product_query_args = array(
                    'post_type' => 'product',
                    'post_status' => 'publish',
                    'post__in' => $product_ids,
                    'posts_per_page' => 10
                );

                $product_query = new WP_Query($product_query_args);

                if ($product_query->have_posts()) {
                    $product_context_found = true;
                    $context .= "--- Relevant Products in Store ---\n";
                    while ($product_query->have_posts()) {
                        $product_query->the_post();
                        $product = wc_get_product(get_the_ID());
                        $context .= "Product Name: " . get_the_title() . "\n";
                        $context .= "Price: " . strip_tags(wc_price($product->get_price())) . "\n";
                        $context .= "Status: " . ($product->is_in_stock() ? 'In Stock' : 'Out of Stock') . "\n";
                        $context .= "URL: " . get_permalink() . "\n";
                        $context .= "Details: " . wp_trim_words($product->get_short_description(), 15) . "\n\n";
                    }
                    wp_reset_postdata();
                }
            }
        }

        // Search standard Posts/Pages
        $post_ids = array();
        
        // Try exact phrase search for posts/pages first
        if (!empty(trim($current_message))) {
            $exact_post_query = new WP_Query(array(
                'post_type' => array('post', 'page'),
                'post_status' => 'publish',
                's' => $current_message,
                'posts_per_page' => 5,
                'fields' => 'ids',
                'no_found_rows' => true
            ));
            $post_ids = array_merge($post_ids, $exact_post_query->posts);
        }

        // Broaden search via keywords if nothing found or search is specific
        if (count($post_ids) < 3 && !empty($all_keywords)) {
            foreach ($all_keywords as $kw) {
                $kw_post_query = new WP_Query(array(
                    'post_type' => array('post', 'page'),
                    'post_status' => 'publish',
                    's' => $kw,
                    'posts_per_page' => 3,
                    'fields' => 'ids',
                    'no_found_rows' => true
                ));
                $post_ids = array_merge($post_ids, $kw_post_query->posts);
            }
        }

        $post_ids = array_unique($post_ids);

        // Fallback: If search yielded very few results, add the 5 most recent posts
        // This helps the AI answer "what articles do you have" or "what's new"
        if (count($post_ids) < 5) {
            $latest_posts = get_posts(array(
                'post_type' => array('post', 'page'),
                'numberposts' => 8,
                'fields' => 'ids',
                'orderby' => 'date',
                'order' => 'DESC'
            ));
            $post_ids = array_unique(array_merge($post_ids, $latest_posts));
        }

        if (!empty($post_ids)) {
            $post_query_args = array(
                'post_type' => array('post', 'page'),
                'post_status' => 'publish',
                'post__in' => $post_ids,
                'posts_per_page' => 10,
                'orderby' => 'post__in'
            );

            $post_query = new WP_Query($post_query_args);

            if ($post_query->have_posts()) {
                $post_context_found = true;
                $context .= "--- Relevant Articles and Pages ---\n";
                while ($post_query->have_posts()) {
                    $post_query->the_post();
                    $context .= "Title: " . get_the_title() . "\n";
                    $context .= "Link: " . get_permalink() . "\n";
                    $context .= "Summary: " . wp_trim_words(get_the_content(), 30) . "\n\n";
                }
                wp_reset_postdata();
            }
        }

        if (!$product_context_found && !$post_context_found) {
            $context .= "No specific content found. Remind the user about the core purpose of the website.\n";
        }

        return $context;
    }

    private static function call_ai_api_raw($config, $messages)
    {
        $provider = isset($config['chat_api_provider']) ? $config['chat_api_provider'] : 'gemini';

        if ($provider === 'gemini') {
            $key = isset($config['chat_gemini_key']) ? $config['chat_gemini_key'] : '';
            if (empty($key)) return new WP_Error('api_error', 'Gemini API key is missing.');
            $model = isset($config['chat_gemini_model']) ? $config['chat_gemini_model'] : 'gemini-3-flash-preview';
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . $key;
            
            // Format for Gemini
            $system_instruction = '';
            $gemini_contents = array();
            
            foreach ($messages as $msg) {
                if ($msg['role'] === 'system') {
                    $system_instruction = $msg['content'];
                } else {
                    $gemini_contents[] = array(
                        'role' => $msg['role'] === 'assistant' ? 'model' : 'user',
                        'parts' => array(array('text' => $msg['content']))
                    );
                }
            }

            $body = array(
                'contents' => $gemini_contents,
                'generationConfig' => array('responseMimeType' => 'application/json')
            );
            
            if (!empty($system_instruction)) {
                $body['systemInstruction'] = array(
                    'parts' => array(array('text' => $system_instruction))
                );
            }

            $headers = array('Content-Type' => 'application/json');
            
        } else {
            // OpenRouter and Custom share OpenAI payload structure
            if ($provider === 'openrouter') {
                $url = 'https://openrouter.ai/api/v1/chat/completions';
                $key = isset($config['chat_openrouter_key']) ? $config['chat_openrouter_key'] : '';
                $model = isset($config['chat_openrouter_model']) ? $config['chat_openrouter_model'] : 'nvidia/nemotron-3-ultra-550b-a55b:free';
                if (empty($key)) return new WP_Error('api_error', 'OpenRouter API key is missing.');
                $headers = array(
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $key,
                    'HTTP-Referer' => site_url(),
                    'X-Title' => get_bloginfo('name')
                );
            } else {
                // Custom
                $url = isset($config['chat_custom_url']) ? $config['chat_custom_url'] : '';
                $key = isset($config['chat_custom_key']) ? $config['chat_custom_key'] : '';
                $model = isset($config['chat_custom_model']) ? $config['chat_custom_model'] : '';
                if (empty($url)) return new WP_Error('api_error', 'Custom Endpoint URL is missing.');
                $headers = array(
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $key,
                );
            }

            $body = array(
                'model' => $model,
                'messages' => $messages,
                'temperature' => 0.7,
            );
        }

        $args = array(
            'body' => wp_json_encode($body),
            'headers' => $headers,
            'timeout' => 120,
        );

        $response = wp_remote_post($url, $args);

        if (is_wp_error($response)) {
            return $response;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body_response = wp_remote_retrieve_body($response);
        
        if (200 !== $response_code) {
            return new WP_Error('api_error', 'API Error: ' . wp_strip_all_tags($body_response) . ' (' . $response_code . ')');
        }

        $body_data = json_decode($body_response, true);

        if ($provider === 'gemini') {
            if (isset($body_data['candidates'][0]['content']['parts'][0]['text'])) {
                return $body_data['candidates'][0]['content']['parts'][0]['text'];
            }
        } else {
            if (isset($body_data['choices'][0]['message']['content'])) {
                return $body_data['choices'][0]['message']['content'];
            }
        }

        return new WP_Error('api_parse_error', 'Could not parse API response.');
    }
}
