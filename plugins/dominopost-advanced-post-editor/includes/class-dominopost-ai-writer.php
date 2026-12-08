<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class DominoPost_AI_Writer
{
    /**
     * Initialize the class
     */
    public function __construct()
    {
        add_action('admin_menu', array($this, 'add_ai_writer_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('wp_ajax_dominopost_generate_content', array($this, 'ajax_generate_content'));
        add_action('wp_ajax_dominopost_prepare_generation', array($this, 'ajax_prepare_generation'));
        add_action('wp_ajax_dominopost_save_generated_post', array($this, 'ajax_save_generated_post'));
        add_action('wp_ajax_dominopost_check_connection', array($this, 'ajax_check_connection'));
        add_filter('pre_http_request', array($this, 'mock_ai_requests'), 10, 3);
        
        // Define Debug Log Path
        if (!defined('DOMINOPOST_DEBUG_LOG')) {
            define('DOMINOPOST_DEBUG_LOG', plugin_dir_path(dirname(__FILE__)) . 'dominopost-debug.log');
        }
    }

    private function log_debug($msg) {
        $timestamp = date('[Y-m-d H:i:s] ');
        file_put_contents(DOMINOPOST_DEBUG_LOG, $timestamp . $msg . "\n", FILE_APPEND);
    }

    /**
     * Add AI Writer submenu
     */
    public function add_ai_writer_menu()
    {
        add_submenu_page(
            'dominopost-settings',              // Parent slug
            __('AI Writer', 'dominopost-advanced-post-editor'), // Page title
            __('AI Writer', 'dominopost-advanced-post-editor'), // Menu title
            'manage_options',                   // Capability
            'dominopost-ai-writer',             // Menu slug
            array($this, 'render_ai_writer_page') // Callback
        );
    }

    /**
     * Register settings and scripts
     */
    public function register_settings()
    {
        register_setting('dominopost_ai_settings', 'dominopost_ai_options', array($this, 'sanitize_settings'));

        // Enqueue JS for the AI Writer page only
        if (isset($_GET['page']) && $_GET['page'] === 'dominopost-ai-writer') {
            wp_enqueue_script('dominopost-ai-js', DOMINOPOST_PLUGIN_URL . 'assets/js/dominopost-ai.js', array('jquery'), DOMINOPOST_VERSION . '-1', true);
            wp_localize_script('dominopost-ai-js', 'dominopost_ai', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('dominopost_ai_nonce')
            ));
        }
    }

    /**
     * AJAX Handler for Content Generation
     */
    public function ajax_generate_content()
    {
        // Check and verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'dominopost_ai_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        // Increase PHP limits for long AI generation
        if (function_exists('set_time_limit')) {
            set_time_limit(300); // 5 minutes
        }
        if (function_exists('wp_raise_memory_limit')) {
            wp_raise_memory_limit('admin');
        }

        // Get params
        $keyword = isset($_POST['keyword']) ? sanitize_text_field($_POST['keyword']) : '';
        $mode = isset($_POST['mode']) ? sanitize_text_field($_POST['mode']) : 'bulk';
        $word_count = isset($_POST['word_count']) ? intval($_POST['word_count']) : 1000;
        $post_status = isset($_POST['post_status']) ? sanitize_text_field($_POST['post_status']) : 'draft';
        $keyword_position = isset($_POST['keyword_position']) ? sanitize_text_field($_POST['keyword_position']) : 'beginning';
        $content_type = isset($_POST['content_type']) ? sanitize_text_field($_POST['content_type']) : 'seo';
        $custom_prompt = isset($_POST['custom_prompt']) ? sanitize_textarea_field($_POST['custom_prompt']) : '';
        $enable_linking = isset($_POST['enable_linking']) ? intval($_POST['enable_linking']) : 0;
        $include_faq = isset($_POST['include_faq']) ? intval($_POST['include_faq']) : 1;
        $include_takeaways = isset($_POST['include_takeaways']) ? intval($_POST['include_takeaways']) : 1;
        $include_cta = isset($_POST['include_cta']) ? intval($_POST['include_cta']) : 1;
        $is_pro = $this->is_pro();
        $auto_internal_links = (isset($_POST['auto_internal_links']) && $is_pro) ? intval($_POST['auto_internal_links']) : 0;
        $auto_external_links = (isset($_POST['auto_external_links']) && $is_pro) ? intval($_POST['auto_external_links']) : 0;
        $generate_images = (isset($_POST['generate_images']) && $is_pro) ? intval($_POST['generate_images']) : 0;
        $set_featured_image = (isset($_POST['set_featured_image']) && $is_pro) ? intval($_POST['set_featured_image']) : 0;
        $external_link_source = isset($_POST['external_link_source']) ? sanitize_text_field($_POST['external_link_source']) : 'wikipedia';
        $image_search_keyword = isset($_POST['image_search_keyword']) ? sanitize_text_field($_POST['image_search_keyword']) : '';
        $category_id = isset($_POST['category_id']) && intval($_POST['category_id']) > 0 ? intval($_POST['category_id']) : (int) get_option('default_category', 1);
        $post_author = isset($_POST['post_author']) ? intval($_POST['post_author']) : 0;
        $post_tags = isset($_POST['post_tags']) ? sanitize_text_field($_POST['post_tags']) : '';
        $scheduled_date = isset($_POST['scheduled_date']) ? sanitize_text_field($_POST['scheduled_date']) : '';
        $secondary_keywords = isset($_POST['secondary_keywords']) ? sanitize_text_field($_POST['secondary_keywords']) : '';
        $secondary_keywords = isset($_POST['secondary_keywords']) ? sanitize_text_field($_POST['secondary_keywords']) : '';
        $search_intent = isset($_POST['search_intent']) ? sanitize_text_field($_POST['search_intent']) : 'auto';
        $pov = isset($_POST['pov']) ? sanitize_text_field($_POST['pov']) : 'auto';
        $tone = isset($_POST['tone']) ? sanitize_text_field($_POST['tone']) : 'conversational';
        $humanize_anti_ai = isset($_POST['humanize_anti_ai']) ? intval($_POST['humanize_anti_ai']) : 1;
        $custom_outline = isset($_POST['custom_outline']) ? sanitize_textarea_field($_POST['custom_outline']) : '';

        $options = get_option('dominopost_ai_options');
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';

        if (empty($api_key)) {
            wp_send_json_error('Missing API Key. Please save your settings first.');
        }

        if (empty($keyword)) {
            wp_send_json_error('Please enter at least one keyword.');
        }

        // Check Daily Limits for Free users
        if (!DominoPost_Settings::check_daily_limit('articles')) {
            wp_send_json_error('Daily limit reached. Free users can only generate 3 articles per day. Please upgrade to Pro or wait until tomorrow.');
        }

        $this->log_debug("--- Starting Generation for: $keyword ---");
        $this->log_debug("Linking: $enable_linking | FAQ: $include_faq | Takeaways: $include_takeaways | CTA: $include_cta | Position: $keyword_position");

        // Generate Content
        try {
            $result = $this->generate_ai_post(
                $keyword, $mode, $word_count, $options, $post_status, $content_type, $custom_prompt,
                $enable_linking, $include_faq, $include_takeaways, $include_cta, $keyword_position,
                $auto_internal_links, $auto_external_links, $generate_images, $external_link_source, $image_search_keyword,
                $secondary_keywords, $search_intent, $pov, $tone, $humanize_anti_ai, $custom_outline,
                $set_featured_image, $category_id, $post_author, $post_tags, $scheduled_date
            );
            $new_count = DominoPost_Settings::increment_daily_usage('articles');
            $result['daily_count'] = $new_count;
            $this->log_debug("Generation Success: Post ID " . $result['post_id'] . " | Daily Count: " . $new_count);
            wp_send_json_success($result);
        } catch (Exception $e) {
            $this->log_debug("Generation Error: " . $e->getMessage());
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX Handler to prepare AI prompt for Client-Side Generation (Bypasses server execution limits)
     */
    public function ajax_prepare_generation()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'dominopost_ai_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $keyword = isset($_POST['keyword']) ? sanitize_text_field($_POST['keyword']) : '';
        $mode = isset($_POST['mode']) ? sanitize_text_field($_POST['mode']) : 'bulk';
        $word_count = isset($_POST['word_count']) ? intval($_POST['word_count']) : 1000;
        $keyword_position = isset($_POST['keyword_position']) ? sanitize_text_field($_POST['keyword_position']) : 'beginning';
        $content_type = isset($_POST['content_type']) ? sanitize_text_field($_POST['content_type']) : 'seo';
        $custom_prompt = isset($_POST['custom_prompt']) ? sanitize_textarea_field($_POST['custom_prompt']) : '';
        $enable_linking = isset($_POST['enable_linking']) ? intval($_POST['enable_linking']) : 0;
        $include_faq = isset($_POST['include_faq']) ? intval($_POST['include_faq']) : 1;
        $include_takeaways = isset($_POST['include_takeaways']) ? intval($_POST['include_takeaways']) : 1;
        $include_cta = isset($_POST['include_cta']) ? intval($_POST['include_cta']) : 1;
        $is_pro = $this->is_pro();
        $auto_internal_links = (isset($_POST['auto_internal_links']) && $is_pro) ? intval($_POST['auto_internal_links']) : 0;
        $auto_external_links = (isset($_POST['auto_external_links']) && $is_pro) ? intval($_POST['auto_external_links']) : 0;
        $generate_images = (isset($_POST['generate_images']) && $is_pro) ? intval($_POST['generate_images']) : 0;
        $external_link_source = isset($_POST['external_link_source']) ? sanitize_text_field($_POST['external_link_source']) : 'wikipedia';
        $image_search_keyword = isset($_POST['image_search_keyword']) ? sanitize_text_field($_POST['image_search_keyword']) : '';
        $secondary_keywords = isset($_POST['secondary_keywords']) ? sanitize_text_field($_POST['secondary_keywords']) : '';
        $search_intent = isset($_POST['search_intent']) ? sanitize_text_field($_POST['search_intent']) : 'auto';
        $pov = isset($_POST['pov']) ? sanitize_text_field($_POST['pov']) : 'auto';
        $tone = isset($_POST['tone']) ? sanitize_text_field($_POST['tone']) : 'conversational';
        $humanize_anti_ai = isset($_POST['humanize_anti_ai']) ? intval($_POST['humanize_anti_ai']) : 1;
        $custom_outline = isset($_POST['custom_outline']) ? sanitize_textarea_field($_POST['custom_outline']) : '';
        $is_outline_request = isset($_POST['is_outline_request']) ? intval($_POST['is_outline_request']) : 0;

        $options = get_option('dominopost_ai_options');
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';

        if (empty($api_key)) {
            wp_send_json_error('Missing API Key. Please save your settings first.');
        }
        if (empty($keyword)) {
            wp_send_json_error('Please enter at least one keyword.');
        }
        if (!DominoPost_Settings::check_daily_limit('articles')) {
            wp_send_json_error('Daily limit reached. Free users can only generate 3 articles per day. Please upgrade to Pro or wait until tomorrow.');
        }

        $keyword = $this->to_title_case($keyword);

        if ($is_outline_request) {
            $prompt = $this->get_outline_prompt($keyword, $secondary_keywords, $search_intent, $content_type, $tone, $custom_prompt);
        } else {
            $prompt = $this->get_ai_prompt(
                $keyword, $word_count, $mode, $content_type, $custom_prompt,
                $enable_linking, $include_faq, $include_takeaways, $include_cta, $keyword_position,
                $auto_internal_links, $auto_external_links, $generate_images, $external_link_source, $image_search_keyword,
                $secondary_keywords, $search_intent, $pov, $tone, $humanize_anti_ai, $custom_outline
            );
        }
        
        $api_url = isset($options['api_url']) && !empty($options['api_url']) ? $options['api_url'] : 'https://api.openai.com/v1/chat/completions';
        $model = isset($options['model']) && !empty($options['model']) ? $options['model'] : 'gpt-3.5-turbo';
        $ai_core = isset($_POST['ai_core']) ? sanitize_text_field($_POST['ai_core']) : '';

        if ($ai_core === 'gemini') {
            $api_url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:streamGenerateContent?key={$api_key}";
            $body = array(
                'contents' => array(
                    array(
                        'parts' => array(
                            array('text' => "System: You are an expert SEO content writer and WordPress editor. Output your response in valid HTML format (using <h2>, <h3>, <p>, <ul>, etc.) but DO NOT include the <html>, <head>, or <body> tags. Start directly with the content.\n\nUser: " . $prompt)
                        )
                    )
                ),
                'generationConfig' => array(
                    'temperature' => 0.7,
                )
            );
            $headers = array('Content-Type' => 'application/json');
        } else {
            $body = array(
                'model' => $model,
                'messages' => array(
                    array(
                        'role' => 'system',
                        'content' => 'You are an expert SEO content writer and WordPress editor. Output your response in valid HTML format (using <h2>, <h3>, <p>, <ul>, etc.) but DO NOT include the <html>, <head>, or <body> tags. Start directly with the content.'
                    ),
                    array(
                        'role' => 'user',
                        'content' => $prompt
                    )
                ),
                'temperature' => 0.7,
                'stream' => true
            );

            $headers = array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            );
            if (strpos($api_url, 'openrouter.ai') !== false) {
                $headers['HTTP-Referer'] = home_url();
                $headers['X-Title']      = 'DominoPost';
            }
        }

        wp_send_json_success(array(
            'api_url' => $api_url,
            'headers' => $headers,
            'body'    => $body
        ));
    }

    /**
     * AJAX Handler to save post generated client-side
     */
    public function ajax_save_generated_post()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'dominopost_ai_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $keyword = isset($_POST['keyword']) ? sanitize_text_field($_POST['keyword']) : '';
        $content = isset($_POST['content']) ? wp_unslash($_POST['content']) : '';
        $post_status = isset($_POST['post_status']) ? sanitize_text_field($_POST['post_status']) : 'draft';

        if (empty($keyword) || empty($content)) {
            wp_send_json_error('Missing keyword or content.');
        }

        // Clean up common Llama/Groq markdown hallucinations BEFORE wp_kses_post
        // Fix unclosed closing tags that Llama forgets the '>' on (e.g., "Popularity</strong ")
        $content = preg_replace('/<\/(h[1-6]|p|strong|em|b|i|a|ul|ol|li|div|span)\b(?![>])/i', '</$1>', $content);
        
        // Strip out weird malformed markdown/HTML combos Llama sometimes does (like "### <h2>Title</")
        $content = preg_replace('/^#{1,6}\s*(<h[1-6]>.*?<\/h[1-6]>)$/im', '$1', $content); // If it has both markdown and full HTML heading, strip markdown
        $content = preg_replace('/<\/?(?:h[1-6])?$/im', '', $content); // Strip trailing malformed open tags like </ or <h2
        
        $content = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $content);
        $content = preg_replace('/(?<!\*)\*(?!\*)(.*?)(?<!\*)\*(?!\*)/', '<em>$1</em>', $content);
        $content = preg_replace('/^### (.*?)$/m', '<h3>$1</h3>', $content);
        $content = preg_replace('/^## (.*?)$/m', '<h2>$1</h2>', $content);
        $content = preg_replace('/^# (.*?)$/m', '<h1>$1</h1>', $content);
        $content = preg_replace('/^(.*?)(?:h[1-6]>)$/m', '<h3>$1</h3>', $content);
        
        // Remove embedded <style>/<script> blocks before wp_kses_post so CSS/JS text never leaks into post content
        $content = preg_replace('/<(style|script)\b[^>]*>.*?<\/\1>/is', '', $content);

        $content = wp_kses_post($content); // Now sanitize the cleaned HTML
        
        // Final cleanup for any stray encoded tags Llama left that survived wp_kses_post
        // e.g., "<h2>Title&lt;/</h2>" -> "<h2>Title</h2>"
        $content = preg_replace('/&lt;\/?(?:h[1-6])?(\s*<\/(?:h[1-6])>)/i', '$1', $content);
        $content = preg_replace('/<\/?(?:h[1-6])?(\s*<\/(?:h[1-6])>)/i', '$1', $content);
        // And if they are just floating at the end of lines
        $content = preg_replace('/&lt;\/?(?:h[1-6])?$/im', '', $content);
        
        try {
            $keyword = $this->to_title_case($keyword);
            
            // Post-process content (Image injection)

            $is_pro = $this->is_pro();
            $generate_images = (isset($_POST['generate_images']) && $is_pro) ? intval($_POST['generate_images']) : 0;
            $set_featured_image = (isset($_POST['set_featured_image']) && $is_pro) ? intval($_POST['set_featured_image']) : 0;
            $include_takeaways = isset($_POST['include_takeaways']) ? intval($_POST['include_takeaways']) : 0;
            $include_cta = isset($_POST['include_cta']) ? intval($_POST['include_cta']) : 0;
            $image_search_keyword = isset($_POST['image_search_keyword']) ? sanitize_text_field($_POST['image_search_keyword']) : '';
            $category_id = isset($_POST['category_id']) && intval($_POST['category_id']) > 0 ? intval($_POST['category_id']) : (int) get_option('default_category', 1);
            $post_author = isset($_POST['post_author']) ? intval($_POST['post_author']) : 0;
            $post_tags = isset($_POST['post_tags']) ? sanitize_text_field($_POST['post_tags']) : '';
            $scheduled_date = isset($_POST['scheduled_date']) ? sanitize_text_field($_POST['scheduled_date']) : '';
            
            if ($generate_images || strpos($content, '[IMAGE_PROMPT:') !== false) {
                $content = $this->inject_image_into_content($content, $keyword, $image_search_keyword, (bool) $generate_images);
            }

            $featured_image_id = $set_featured_image ? $this->sideload_featured_image_from_content($content, $keyword) : 0;

            $content = $this->apply_callout_and_cta_boxes($content, $keyword, (bool) $include_takeaways, (bool) $include_cta);

            $focus_keyword = $keyword;
            $result = $this->create_wp_post($keyword, $content, $post_status, $featured_image_id, $category_id, $post_author, $post_tags, $scheduled_date, $focus_keyword, $secondary_keywords);
            $new_count = DominoPost_Settings::increment_daily_usage('articles');
            $result['daily_count'] = $new_count;
            wp_send_json_success($result);
        } catch (Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * Call AI for a simple one-shot text task
     */
    private function call_ai_one_shot($prompt, $options)
    {
        $api_url = isset($options['api_url']) && !empty($options['api_url']) ? $options['api_url'] : 'https://api.openai.com/v1/chat/completions';
        $model = isset($options['model']) && !empty($options['model']) ? $options['model'] : 'gpt-3.5-turbo';
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';

        $body = array(
            'model' => $model,
            'messages' => array(
                array('role' => 'system', 'content' => 'You are an expert WordPress editor. Return ONLY pure HTML.'),
                array('role' => 'user', 'content' => $prompt)
            ),
            'temperature' => 0.3
        );

        $args = array(
            'body' => json_encode($body),
            'headers' => array('Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key),
            'timeout' => 300,
            'method' => 'POST'
        );

        $response = wp_remote_post($api_url, $args);
        if (is_wp_error($response)) throw new Exception($response->get_error_message());

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (isset($data['choices'][0]['message']['content'])) {
            return $data['choices'][0]['message']['content'];
        }
        throw new Exception('AI yielded no content.');
    }

    /**
     * AJAX Handler for Connection & Quota Check
     */
    public function ajax_check_connection()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'dominopost_ai_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $options = get_option('dominopost_ai_options');
        
        $api_key = isset($_POST['api_key']) && !empty($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : (isset($options['api_key']) ? $options['api_key'] : '');
        $api_url = isset($_POST['api_url']) && !empty($_POST['api_url']) ? esc_url_raw($_POST['api_url']) : (isset($options['api_url']) && !empty($options['api_url']) ? $options['api_url'] : 'https://api.openai.com/v1/chat/completions');
        $model = isset($_POST['model']) && !empty($_POST['model']) ? sanitize_text_field($_POST['model']) : (isset($options['model']) ? $options['model'] : 'gpt-3.5-turbo');

        $ai_core = isset($_POST['ai_core']) ? sanitize_text_field($_POST['ai_core']) : '';

        if (empty($api_key)) {
            wp_send_json_error('API Key is missing.');
        }

        if ($ai_core === 'gemini') {
            $api_url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";
            $body = array(
                'contents' => array(array('parts' => array(array('text' => 'Ping')))),
                'generationConfig' => array('maxOutputTokens' => 1)
            );
            $headers = array('Content-Type' => 'application/json');
        } else {
            $body = array(
                'model' => $model,
                'messages' => array(array('role' => 'user', 'content' => 'Ping')),
                'max_tokens' => 1
            );

            $headers = array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            );
            if (strpos($api_url, 'openrouter.ai') !== false) {
                $headers['HTTP-Referer'] = home_url();
                $headers['X-Title']      = 'DominoPost';
            }
        }

        $args = array(
            'body' => json_encode($body),
            'headers' => $headers,
            'timeout' => 15000,
            'method' => 'POST',
            'data_format' => 'body',
        );

        $response = wp_remote_post($api_url, $args);

        if (is_wp_error($response)) {
            wp_send_json_error('Connection Failed: ' . $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);
            $error_msg = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown Error';
            wp_send_json_error('API Error (' . $response_code . '): ' . $error_msg);
        }

        // Extract Quota Info from Headers (Common for OpenAI and LongCat)
        $headers = wp_remote_retrieve_headers($response);
        $quota_info = '';

        // Check for common rate limit headers
        if (isset($headers['x-ratelimit-remaining'])) {
            $quota_info .= 'Requests Remaining: ' . $headers['x-ratelimit-remaining'];
        }
        if (isset($headers['x-ratelimit-remaining-tokens'])) {
            $quota_info .= ' | Tokens Remaining: ' . $headers['x-ratelimit-remaining-tokens'];
        }

        // If no specific header found, just return generic success
        if (empty($quota_info)) {
            $quota_info = 'Connection Successful!';
        } else {
            $quota_info = 'Connection Successful! ' . $quota_info;
        }

        wp_send_json_success($quota_info);
    }

    /**
     * Generate content via AI API and create post
     */
    private function generate_ai_post(
        $keyword, $mode, $word_count, $options, $post_status, $content_type, $custom_prompt = '',
        $enable_linking = 0, $include_faq = 1, $include_takeaways = 1, $include_cta = 1, $keyword_position = 'beginning',
        $auto_internal_links = 0, $auto_external_links = 0, $generate_images = 0, $external_link_source = 'wikipedia', $image_search_keyword = '',
        $secondary_keywords = '', $search_intent = 'auto', $pov = 'auto', $tone = 'conversational', $humanize_anti_ai = 1, $custom_outline = '',
        $set_featured_image = 0, $category_id = 1, $post_author = 0, $post_tags = '', $scheduled_date = ''
    )
    {
        // Enforce Title Case on the input focus keyword for consistent casing in prompts and tags
        $keyword = $this->to_title_case($keyword);

        $api_url = isset($options['api_url']) && !empty($options['api_url']) ? $options['api_url'] : 'https://api.openai.com/v1/chat/completions';
        $model = isset($options['model']) && !empty($options['model']) ? $options['model'] : 'gpt-3.5-turbo';
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';

        // 1. Generate Text Content
        $prompt = $this->get_ai_prompt(
            $keyword, $word_count, $mode, $content_type, $custom_prompt,
            $enable_linking, $include_faq, $include_takeaways, $include_cta, $keyword_position,
            $auto_internal_links, $auto_external_links, $generate_images, $external_link_source, $image_search_keyword,
            $secondary_keywords, $search_intent, $pov, $tone, $humanize_anti_ai, $custom_outline
        );

        $is_gemini = (isset($options['provider']) && $options['provider'] === 'gemini');
        
        if ($is_gemini) {
            $api_url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";
            $body = array(
                'contents' => array(
                    array(
                        'parts' => array(
                            array('text' => "System: You are an expert SEO content writer and WordPress editor. Output your response in valid HTML format (using <h2>, <h3>, <p>, <ul>, etc.) but DO NOT include the <html>, <head>, or <body> tags. Start directly with the content.\n\nUser: " . $prompt)
                        )
                    )
                ),
                'generationConfig' => array('temperature' => 0.7)
            );
        } else {
            $body = array(
                'model' => $model,
                'messages' => array(
                    array(
                        'role' => 'system',
                        'content' => 'You are an expert SEO content writer and WordPress editor. Output your response in valid HTML format (using <h2>, <h3>, <p>, <ul>, etc.) but DO NOT include the <html>, <head>, or <body> tags. Start directly with the content.'
                    ),
                    array(
                        'role' => 'user',
                        'content' => $prompt
                    )
                ),
                'temperature' => 0.7,
                'stream' => false
            );
        }

        // Increase PHP limits & prevent abort
        if (function_exists('set_time_limit'))
            set_time_limit(600);
        if (function_exists('ini_set'))
            ini_set('max_execution_time', 600);
        if (function_exists('ignore_user_abort'))
            ignore_user_abort(true);

        $use_curl_stream = false;
        if (!$is_gemini && strpos($api_url, 'openrouter.ai') !== false && function_exists('curl_init')) {
            $use_curl_stream = true;
            $body['stream'] = true;
        }

        $json_body = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);

        // Check for JSON encoding errors
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('JSON Encoding Error: ' . json_last_error_msg());
        }

        $headers_array = array(
            'Content-Type: application/json',
        );
        if (!$is_gemini) {
            $headers_array[] = 'Authorization: Bearer ' . $api_key;
        }
        if (!$is_gemini && strpos($api_url, 'openrouter.ai') !== false) {
            $headers_array[] = 'HTTP-Referer: ' . home_url();
            $headers_array[] = 'X-Title: DominoPost';
        }

        if ($use_curl_stream) {
            // Send headers early to avoid "Headers already sent" and to allow flushing spaces
            if ( ! headers_sent() ) {
                header('Content-Type: application/json; charset=' . get_option( 'blog_charset', 'UTF-8' ));
                header('X-Accel-Buffering: no'); // Disable Nginx buffering
                header('Cache-Control: no-cache, must-revalidate'); // Disable Cloudflare/Proxy buffering
                flush();
            }

            $max_retries = 5;
            $retry_count = 0;
            $last_error_msg = '';
            $full_content = '';
            $response_code = 0;

            while ($retry_count < $max_retries) {
                $retry_count++;
                $full_content = '';
                global $domino_ai_stream_error;
                $domino_ai_stream_error = '';
                
                $ch = curl_init($api_url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $json_body);
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers_array);
                curl_setopt($ch, CURLOPT_TIMEOUT, 600);
                
                $last_flush_time = time();
                $buffer = '';
                
                curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($ch, $chunk) use (&$full_content, &$last_flush_time, &$buffer) {
                    $buffer .= $chunk;
                    
                    // Keep Nginx/Apache alive by outputting a space every 5 seconds
                    $current_time = time();
                    if ($current_time - $last_flush_time >= 5) {
                        echo " ";
                        if (ob_get_level() > 0) ob_flush();
                        flush();
                        $last_flush_time = $current_time;
                    }
                    
                    // Parse SSE chunks
                    while (($pos = strpos($buffer, "\n")) !== false) {
                        $line = substr($buffer, 0, $pos);
                        $buffer = substr($buffer, $pos + 1);
                        
                        $line = trim($line);
                        if (strpos($line, 'data: ') === 0) {
                            $data_str = trim(substr($line, 6));
                            if ($data_str === '[DONE]') continue;
                            
                            $json = json_decode($data_str, true);
                            if ($json && isset($json['choices'][0]['delta']['content'])) {
                                $full_content .= $json['choices'][0]['delta']['content'];
                            } elseif ($json && isset($json['error']['message'])) {
                                global $domino_ai_stream_error;
                                $domino_ai_stream_error = $json['error']['message'];
                            }
                        }
                    }
                    return strlen($chunk);
                });
                
                curl_exec($ch);
                $response_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                if ($response_code === 200 && !empty($full_content)) {
                    break;
                }
                
                if ($response_code === 200 && empty($full_content)) {
                    $last_error_msg = 'API returned 200 OK but Empty Body (Stream).';
                    sleep(2);
                    continue;
                }
                
                if ($response_code >= 500) {
                    $last_error_msg = 'API Server Error (' . $response_code . ')';
                    sleep(2);
                    continue;
                }
                
                $error_msg = !empty($domino_ai_stream_error) ? $domino_ai_stream_error : 'Unknown Stream API Error';
                $last_error_msg = 'API Error (' . $response_code . '): ' . $error_msg;
                break; // Don't retry 4xx
            }
            
            if ($response_code !== 200 || empty($full_content)) {
                throw new Exception($last_error_msg);
            }
            
            $content = $full_content;
        } else {
            // Standard wp_remote_post fallback (LongCat, OpenAI, or no cURL)
            $args = array(
                'body' => $json_body,
                'headers' => array(
                    'Content-Type'  => 'application/json',
                ),
                'timeout' => 300,
                'method' => 'POST',
                'data_format' => 'body',
            );
            if (!$is_gemini) {
                $args['headers']['Authorization'] = 'Bearer ' . $api_key;
            }
            if (!$is_gemini && strpos($api_url, 'openrouter.ai') !== false) {
                $args['headers']['HTTP-Referer'] = home_url();
                $args['headers']['X-Title'] = 'DominoPost';
            }

            $response = null;
            $max_retries = 5; // Retry multiple times if it fails
            $retry_count = 0;
            $last_error_msg = '';

            while ($retry_count < $max_retries) {
                $retry_count++;
                $response = wp_remote_post($api_url, $args);

                if (is_wp_error($response)) {
                    $last_error_msg = 'API Error: ' . $response->get_error_message();
                    sleep(2); // Wait 2s before retry
                    continue;
                }

                $response_code = wp_remote_retrieve_response_code($response);
                $body = wp_remote_retrieve_body($response);

                if ($response_code === 200 && !empty($body)) {
                    break;
                }

                if ($response_code === 200 && empty($body)) {
                    $last_error_msg = 'API returned 200 OK but Empty Body.';
                    sleep(2);
                    continue;
                }

                if ($response_code >= 500) {
                    $last_error_msg = 'API Server Error (' . $response_code . ')';
                    sleep(2);
                    continue;
                }

                $data = json_decode($body, true);
                if (isset($data['error']['message'])) {
                    $last_error_msg = 'API Error (' . $response_code . '): ' . $data['error']['message'];
                } else {
                    $last_error_msg = 'Unknown API Error (' . $response_code . ')';
                }
                break; // Don't retry 4xx
            }

            if (is_wp_error($response) || $response_code !== 200) {
                throw new Exception($last_error_msg);
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if ($is_gemini) {
                if (!isset($data['candidates'][0]['content']['parts'][0]['text'])) {
                    throw new Exception('Invalid Gemini Response: Content missing. Raw: ' . substr($body, 0, 100) . '...');
                }
                $content = $data['candidates'][0]['content']['parts'][0]['text'];
            } else {
                if (!isset($data['choices'][0]['message']['content'])) {
                    if (empty($body)) {
                        $msg = 'Invalid API Response: Empty response body. (Status: ' . $response_code . ')';
                        if (strpos($model, 'Flash-Lite') !== false || strpos($model, 'flash-lite') !== false) {
                            $msg .= ' TIP: The "LongCat-Flash-Lite" model can be unstable. Please switch to "LongCat-Flash-Chat" (Recommended) in API Settings.';
                        }
                        throw new Exception($msg);
                    }
                    throw new Exception('Invalid API Response: Content missing. Raw: ' . substr($body, 0, 100) . '...');
                }
                $content = $data['choices'][0]['message']['content'];
            }
        }

        // 2. Post-process Image Generation
        $content = preg_replace('/<(style|script)\b[^>]*>.*?<\/\1>/is', '', (string) $content);
        if ($generate_images || strpos($content, '[IMAGE_PROMPT:') !== false) {
            $content = $this->inject_image_into_content($content, $keyword, $image_search_keyword, (bool) $generate_images);
        }

        // 3. Sideload Featured Image (if requested), style Takeaways/CTA boxes, and Create Post
        $featured_image_id = $set_featured_image ? $this->sideload_featured_image_from_content($content, $keyword) : 0;
        $content = $this->apply_callout_and_cta_boxes($content, $keyword, (bool) $include_takeaways, (bool) $include_cta);
        return $this->create_wp_post($keyword, $content, $post_status, $featured_image_id, $category_id, $post_author, $post_tags, $scheduled_date, $keyword, $secondary_keywords);
    }

    /**
     * Why images could not be added to the last article ('' = all good).
     * One of: no_key | invalid_key | rate_limited | network
     */
    private $image_warning = '';

    /**
     * Clean and extract high-signal search keywords for stock photo queries
     */
    private function clean_image_search_query($raw_query, $fallback_keyword = '')
    {
        $query = trim(strip_tags((string) $raw_query));

        // Strip common prompt prefixes and descriptive fluff
        $fluff = array(
            '/^(a|an|the)\s+(photo|photograph|image|picture|illustration|rendering|shot|view|vector|graphic)\s+(of|showing|displaying|depicting)\s+/i',
            '/^(a|an|the)\s+(close-?up|wide\s+shot|overhead\s+view|macro\s+shot)\s+(of\s+)?/i',
            '/\b(cinematic|hyper-?realistic|photorealistic|high\s+quality|4k|8k|hd|ultra\s+detailed|detailed\s+description)\b/i',
            '/\b(in\s+a\s+high-rise|with\s+glowing|in\s+modern\s+office|isolated\s+on\s+white)\b/i',
        );
        $query = preg_replace($fluff, ' ', $query);
        $query = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $query);
        $query = trim(preg_replace('/\s+/', ' ', $query));

        $stop_words = array(
            'a', 'about', 'above', 'after', 'again', 'against', 'all', 'am', 'an', 'and', 'any', 'are', 'aren',
            'as', 'at', 'be', 'because', 'been', 'before', 'being', 'below', 'between', 'both', 'but', 'by',
            'can', 'could', 'did', 'do', 'does', 'doing', 'down', 'during', 'each', 'few', 'for', 'from',
            'further', 'had', 'has', 'have', 'having', 'he', 'her', 'here', 'hers', 'herself', 'him',
            'himself', 'his', 'how', 'i', 'if', 'in', 'into', 'is', 'it', 'its', 'itself', 'just',
            'me', 'more', 'most', 'my', 'myself', 'no', 'nor', 'not', 'now', 'of', 'off', 'on', 'once',
            'only', 'or', 'other', 'our', 'ours', 'ourselves', 'out', 'over', 'own', 'same', 'she',
            'should', 'so', 'some', 'such', 'than', 'that', 'the', 'their', 'theirs', 'them', 'themselves',
            'then', 'there', 'these', 'they', 'this', 'those', 'through', 'to', 'too', 'under', 'until',
            'up', 'very', 'was', 'we', 'were', 'what', 'when', 'where', 'which', 'while', 'who', 'whom',
            'why', 'with', 'would', 'you', 'your', 'yours', 'yourself', 'yourselves', 'top', 'best', 'guide',
            'tutorial', 'review', 'vs', 'ultimate', 'complete', 'tips', 'tricks', 'step', 'ways', 'show', 'showing',
            'photo', 'photograph', 'image', 'picture', 'illustration', 'rendering', 'shot', 'shots', 'cinematic', 'modern', 'realistic', 'view'
        );

        $words = explode(' ', $query);
        $meaningful = array();
        foreach ($words as $w) {
            $lw = strtolower($w);
            if (strlen($lw) > 2 && !in_array($lw, $stop_words, true)) {
                $meaningful[] = $w;
            }
        }

        if (!empty($meaningful)) {
            return implode(' ', array_slice($meaningful, 0, 3));
        }

        // Fallback to meaningful words in the focus keyword
        if (!empty($fallback_keyword)) {
            $fb_words = explode(' ', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $fallback_keyword));
            $fb_meaningful = array();
            foreach ($fb_words as $w) {
                $lw = strtolower($w);
                if (strlen($lw) > 2 && !in_array($lw, $stop_words, true)) {
                    $fb_meaningful[] = $w;
                }
            }
            if (!empty($fb_meaningful)) {
                return implode(' ', array_slice($fb_meaningful, 0, 2));
            }
            return trim($fallback_keyword);
        }

        return $query;
    }

    /**
     * Helper to inject Unsplash images and cleanup tags.
     *
     * Images are matched to what each [IMAGE_PROMPT: ...] tag describes. If Unsplash cannot be
     * used (no key, bad key, limit reached) the tags are simply removed - we never insert
     * unrelated stock photos.
     */
    private function inject_image_into_content($content, $keyword, $image_search_keyword = '', $requested = true)
    {
        $this->image_warning = '';
        $used = array(); // photo ids already used in this article, so no photo repeats

        // Find all image prompt patterns (e.g. [IMAGE_PROMPT_1: ...], [IMAGE_PROMPT: ...])
        preg_match_all('/\[IMAGE_PROMPT(?:_\d+)?\s*:\s*(.*?)\]/is', $content, $matches, PREG_SET_ORDER);

        if (empty($matches)) {
            // The AI gave no tags: add a single lead image for the topic.
            $html = $this->build_image_figure($image_search_keyword ?: $keyword, $used, $keyword);
            if ($html !== '') {
                $content = $html . $content;
            }
        } else {
            foreach ($matches as $match) {
                $tag            = $match[0];
                $ai_prompt_text = trim($match[1]);
                $raw_query      = !empty($image_search_keyword) ? $image_search_keyword : (!empty($ai_prompt_text) ? $ai_prompt_text : $keyword);

                $html = $this->build_image_figure($raw_query, $used, $keyword);

                // Replace only this occurrence of the tag ('' simply removes it).
                $pos = strpos($content, $tag);
                if ($pos !== false) {
                    $content = substr_replace($content, $html, $pos, strlen($tag));
                }
            }
        }

        // Cleanup any leftover tags just in case
        $content = preg_replace('/\[IMAGE_PROMPT.*?\]/is', '', $content);

        // Only tell the user about problems if they actually asked for images.
        if (!$requested) {
            $this->image_warning = '';
        }

        return $content;
    }

    /**
     * Search Unsplash for $query and return a <figure> (or '' when nothing suitable was found).
     */
    private function build_image_figure($raw_query, array &$used, $fallback_keyword = '')
    {
        // Once we know Unsplash can't be used there is no point asking again for every image.
        if (in_array($this->image_warning, array('no_key', 'invalid_key', 'rate_limited'), true)) {
            return '';
        }

        // 1. Clean query of stop words and fluff phrases
        $query = $this->clean_image_search_query($raw_query, $fallback_keyword);
        $res = DominoPost_Unsplash::search($query, 6);

        // 2. If no result, try fallback keyword's meaningful words
        if ($res['error'] === 'none_found' && !empty($fallback_keyword) && strtolower($query) !== strtolower($fallback_keyword)) {
            $alt_query = $this->clean_image_search_query($fallback_keyword, '');
            if (!empty($alt_query) && strtolower($alt_query) !== strtolower($query)) {
                $res = DominoPost_Unsplash::search($alt_query, 6);
            }
        }

        if ($res['error'] !== '') {
            if ($res['error'] !== 'none_found' && $this->image_warning === '') {
                $this->image_warning = $res['error'];
            }
            return '';
        }

        $photo = null;
        foreach ($res['images'] as $img) {
            if (!in_array($img['id'], $used, true)) {
                $photo = $img;
                break;
            }
        }
        if (!$photo) {
            return '';
        }
        $used[] = $photo['id'];
        DominoPost_Unsplash::track_download($photo);

        $alt_base = $query;
        if (!empty($fallback_keyword) && stripos($alt_base, $fallback_keyword) === false) {
            $alt_base = empty($used) ? $fallback_keyword : ($fallback_keyword . ' - ' . $alt_base);
        }
        $alt = function_exists('mb_substr') ? mb_substr($alt_base, 0, 125, 'UTF-8') : substr($alt_base, 0, 125);
        $credit = sprintf(
            /* translators: 1: photographer link, 2: Unsplash link */
            __('Photo by %1$s on %2$s', 'dominopost-advanced-post-editor'),
            "<a href='" . esc_url($photo['photographer_url']) . "' target='_blank' rel='noopener'>" . esc_html($photo['photographer']) . '</a>',
            "<a href='" . esc_url(DominoPost_Unsplash::utm('https://unsplash.com')) . "' target='_blank' rel='noopener'>Unsplash</a>"
        );

        return "\n<figure class='wp-block-image size-large'><img src='" . esc_url($photo['full']) . "' alt='" . esc_attr($alt) . "' class='dominopost-auto-image' loading='lazy'/><figcaption>" . $credit . "</figcaption></figure>\n";
    }

    /**
     * Create WordPress Post
     */
    private function create_wp_post($title, $content, $status, $featured_image_id = 0, $category_id = 1, $post_author = 0, $post_tags = '', $scheduled_date = '', $focus_keyword = '', $secondary_keywords = '')
    {
        $focus_keyword = $focus_keyword !== '' ? $focus_keyword : $title;
        $content = preg_replace('/^\s*```(?:html)?\s*|\s*```\s*$/i', '', (string) $content);

        // Try to extract H1, H2, or H3 tag to use as the actual post title
        // First, try to match a properly closed tag
        if (preg_match('/<(h1|h2|h3)[^>]*>(.*?)<\/\1>/si', $content, $matches)) {
            $extracted_html = $matches[0];
            $new_title = wp_strip_all_tags($matches[2]);
        } 
        // Fallback: match an unclosed heading but ONLY up to the first newline to prevent swallowing the whole article
        elseif (preg_match('/<(h1|h2|h3)[^>]*>([^\n]*?)(?:\n|$)/i', $content, $matches)) {
            $extracted_html = $matches[0];
            $new_title = wp_strip_all_tags($matches[2]);
        }

        if (!empty($new_title)) {
            // Clean up any trailing encoded tags like &lt;/ that Llama leaves
            $new_title = preg_replace('/&lt;\/?(?:h[1-6])?$/i', '', $new_title);
            $new_title = preg_replace('/<\/?(?:h[1-6])?$/i', '', $new_title);
            $new_title = trim($new_title);
            
            if (strlen($new_title) > 5) {
                $title = $new_title;
                $content = str_replace($extracted_html, '', $content);
            }
        }

        // Clean and decode HTML entities from Title
        $title = html_entity_decode(wp_strip_all_tags($title), ENT_QUOTES, 'UTF-8');

        // Enforce Title Case for Latin-based post titles
        $title = $this->to_title_case($title);

        $author_id = (!empty($post_author) && intval($post_author) > 0) ? intval($post_author) : get_current_user_id();
        $default_cat = (int) get_option('default_category', 1);
        $cat_ids = (!empty($category_id) && intval($category_id) > 0) ? array(intval($category_id)) : array($default_cat);

        $seo_meta = $this->extract_and_strip_seo_tags($content, $focus_keyword, $title);

        $post_data = array(
            'post_title' => $title,
            'post_content' => $content,
            'post_status' => $status,
            'post_author' => $author_id,
            'post_type' => 'post',
            'post_category' => $cat_ids
        );

        if (!empty($post_tags)) {
            $post_data['tags_input'] = array_map('trim', explode(',', $post_tags));
        }

        if (!empty($scheduled_date)) {
            $ts = strtotime($scheduled_date);
            if ($ts && $ts > time()) {
                $post_data['post_date'] = date('Y-m-d H:i:s', $ts);
                $post_data['post_date_gmt'] = get_gmt_from_date(date('Y-m-d H:i:s', $ts));
                $post_data['post_status'] = 'future';
            }
        }

        $post_id = wp_insert_post($post_data, true);

        if (is_wp_error($post_id)) {
            throw new Exception('Post Creation Failed: ' . $post_id->get_error_message());
        }

        // Set Featured Image
        if ($featured_image_id) {
            if (function_exists('wp_update_post')) {
                wp_update_post(array('ID' => $featured_image_id, 'post_parent' => $post_id));
            }
            set_post_thumbnail($post_id, $featured_image_id);
        }

        // Save DominoPost SEO metadata so the editor SEO score reflects generated assets immediately
        if (function_exists('update_post_meta')) {
            if ($focus_keyword !== '') {
                update_post_meta($post_id, '_dominopost_seo_focus_kw', sanitize_text_field($focus_keyword));
            }
            if (!empty($secondary_keywords)) {
                $skw_list = array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $secondary_keywords)));
                if (!empty($skw_list)) {
                    update_post_meta($post_id, '_dominopost_seo_secondary_keywords', sanitize_text_field(implode(', ', $skw_list)));
                }
            }
            if (!empty($seo_meta['seo_title'])) {
                update_post_meta($post_id, '_dominopost_seo_title', sanitize_text_field($seo_meta['seo_title']));
            }
            if (!empty($seo_meta['meta_desc'])) {
                update_post_meta($post_id, '_dominopost_seo_desc', sanitize_text_field($seo_meta['meta_desc']));
            }
        }

        return array(
            'post_id' => $post_id,
            'edit_link' => admin_url('post.php?post=' . $post_id . '&action=edit'),
            'title' => $title,
            'featured_image_id' => (int) $featured_image_id,
            'image_warning' => $this->image_warning !== '' ? DominoPost_Unsplash::notice($this->image_warning) : ''
        );
    }

    /**
     * Extract and strip [SEO_TITLE: ...] and [META_DESCRIPTION: ...] tags from generated content,
     * falling back to valid length- and keyword-compliant defaults for DominoPost SEO Score.
     *
     * @param string $content       Article HTML (modified in-place to strip tags).
     * @param string $focus_keyword Focus keyword.
     * @param string $post_title    Resolved H1 post title.
     * @return array { seo_title: string, meta_desc: string }
     */
    public function extract_and_strip_seo_tags(&$content, $focus_keyword = '', $post_title = '')
    {
        $kw        = trim((string) $focus_keyword);
        $seo_title = '';
        $meta_desc = '';

        if (preg_match('/(?:\s*<p[^>]*>\s*)?\[SEO_TITLE\s*:\s*(.*?)\](?:\s*<\/p>)?/is', (string) $content, $tm)) {
            $seo_title = trim(html_entity_decode(wp_strip_all_tags($tm[1]), ENT_QUOTES, 'UTF-8'));
            $content   = preg_replace('/(?:\s*<p[^>]*>\s*)?\[SEO_TITLE\s*:\s*.*?\](?:\s*<\/p>)?/is', '', $content);
        }

        if (preg_match('/(?:\s*<p[^>]*>\s*)?\[META_DESCRIPTION\s*:\s*(.*?)\](?:\s*<\/p>)?/is', (string) $content, $dm)) {
            $meta_desc = trim(html_entity_decode(wp_strip_all_tags($dm[1]), ENT_QUOTES, 'UTF-8'));
            $content   = preg_replace('/(?:\s*<p[^>]*>\s*)?\[META_DESCRIPTION\s*:\s*.*?\](?:\s*<\/p>)?/is', '', $content);
        }

        $content = trim((string) $content);

        // Ensure SEO title contains focus keyword and fits DominoPost's 30-60 character target
        if ($seo_title === '' || ($kw !== '' && stripos($seo_title, $kw) === false)) {
            $seo_title = trim((string) $post_title);
        }
        if ($seo_title !== '') {
            $len = function_exists('mb_strlen') ? mb_strlen($seo_title, 'UTF-8') : strlen($seo_title);
            if ($len > 60) {
                $cut       = function_exists('mb_substr') ? mb_substr($seo_title, 0, 58, 'UTF-8') : substr($seo_title, 0, 58);
                $last_sp   = function_exists('mb_strrpos') ? mb_strrpos($cut, ' ', 0, 'UTF-8') : strrpos($cut, ' ');
                if ($last_sp !== false && $last_sp >= 28) {
                    $cut = function_exists('mb_substr') ? mb_substr($cut, 0, $last_sp, 'UTF-8') : substr($cut, 0, $last_sp);
                }
                $seo_title = rtrim($cut, " \t\n\r\0\x0B,:;-–—");
            }
            if ($kw !== '' && stripos($seo_title, $kw) === false) {
                $seo_title = $kw . ($seo_title !== '' ? ': ' . $seo_title : '');
                if ((function_exists('mb_strlen') ? mb_strlen($seo_title, 'UTF-8') : strlen($seo_title)) > 60) {
                    $seo_title = rtrim(function_exists('mb_substr') ? mb_substr($seo_title, 0, 58, 'UTF-8') : substr($seo_title, 0, 58), " \t\n\r\0\x0B,:;-–—");
                }
            }
        }

        // Ensure meta description contains focus keyword and fits DominoPost's 120-160 character target
        $desc_len = function_exists('mb_strlen') ? mb_strlen($meta_desc, 'UTF-8') : strlen($meta_desc);
        if ($meta_desc === '' || $desc_len < 110 || ($kw !== '' && stripos($meta_desc, $kw) === false)) {
            // Pull first clean body paragraphs (skipping figure/figcaption credits and callout/CTA boxes)
            $clean_html = preg_replace('/<figure\b[^>]*>.*?<\/figure>/is', '', $content);
            $clean_html = preg_replace('/<div[^>]*class=["\'][^"\']*\b(?:dominopost-key-takeaways|dominopost-cta-box)\b[^"\']*["\'][^>]*>.*?<\/div>/is', '', $clean_html);
            $plain      = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($clean_html)));
            if ($kw !== '' && stripos($plain, $kw) === false) {
                $plain = $kw . ': ' . $plain;
            }
            $meta_desc = $this->fit_meta_description($plain);
        } elseif ($desc_len > 160) {
            $meta_desc = $this->fit_meta_description($meta_desc);
        }

        return array(
            'seo_title' => $seo_title,
            'meta_desc' => $meta_desc,
        );
    }

    private function fit_meta_description($text)
    {
        $text = trim(preg_replace('/\s+/', ' ', (string) $text));
        if ($text === '') {
            return '';
        }
        $len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
        if ($len <= 155) {
            return $text;
        }
        $cut     = function_exists('mb_substr') ? mb_substr($text, 0, 154, 'UTF-8') : substr($text, 0, 154);
        $last_sp = function_exists('mb_strrpos') ? mb_strrpos($cut, ' ', 0, 'UTF-8') : strrpos($cut, ' ');
        if ($last_sp !== false && $last_sp >= 115) {
            $cut = function_exists('mb_substr') ? mb_substr($cut, 0, $last_sp, 'UTF-8') : substr($cut, 0, $last_sp);
        }
        return rtrim($cut, " \t\n\r\0\x0B,:;-–—") . '.';
    }

    /**
     * Guarantee styled Key Takeaways Callout and High-Converting CTA Box markup survives
     * wp_kses_post() whenever enabled, upgrading plain AI headings/lists or synthesizing
     * fallbacks so both TinyMCE and frontend themes render unmistakable callout cards.
     *
     * @param string $content           Sanitized article HTML.
     * @param string $keyword           Article keyword / topic.
     * @param bool   $include_takeaways Whether Key Takeaways Callout is enabled.
     * @param bool   $include_cta       Whether High-Converting CTA Box is enabled.
     * @return string
     */
    public function apply_callout_and_cta_boxes($content, $keyword = '', $include_takeaways = true, $include_cta = true)
    {
        $content = (string) $content;
        $kw      = trim((string) $keyword);

        // 1. Key Takeaways Callout
        if ($include_takeaways && strpos($content, 'dominopost-key-takeaways') === false) {
            // Match a plain Key Takeaways / Summary heading followed by a <ul> or <ol> list and wrap it cleanly.
            $upgraded = false;
            $pattern  = '/<(h[2-4]|p|strong)[^>]*>\s*(?:Key\s+Takeaways|Executive\s+Summary|Quick\s+Takeaways|Main\s+Takeaways|TL;?DR)\b[^<]*<\/\1>(?:\s*<\/p>)?\s*(<(?:ul|ol)\b[^>]*>.*?<\/(?:ul|ol)>)/is';
            $content  = preg_replace_callback($pattern, function ($m) use (&$upgraded) {
                $upgraded = true;
                return "\n<div class=\"dominopost-key-takeaways\">\n<p class=\"dominopost-takeaways-title\"><strong>Key Takeaways</strong></p>\n" . $m[2] . "\n</div>\n";
            }, $content, 1);

            if (!$upgraded) {
                $bullets = array();
                if (preg_match_all('/<h2[^>]*>(.*?)<\/h2>/is', $content, $h2s) && !empty($h2s[1])) {
                    foreach ($h2s[1] as $h) {
                        $label = trim(html_entity_decode(wp_strip_all_tags($h), ENT_QUOTES, 'UTF-8'));
                        if ($label === '' || preg_match('/^(?:faq|frequently asked|key takeaways|conclusion|call to action)/i', $label)) {
                            continue;
                        }
                        $bullets[] = '<li>' . esc_html($label) . '</li>';
                        if (count($bullets) >= 4) {
                            break;
                        }
                    }
                }
                if (empty($bullets)) {
                    $topic     = $kw !== '' ? $kw : 'this topic';
                    $bullets[] = '<li>Understand the core fundamentals behind ' . esc_html($topic) . '.</li>';
                    $bullets[] = '<li>Follow practical, step-by-step recommendations tailored for real-world results.</li>';
                    $bullets[] = '<li>Avoid common mistakes and apply proven best practices from the start.</li>';
                }

                $callout = "\n<div class=\"dominopost-key-takeaways\">\n<p class=\"dominopost-takeaways-title\"><strong>Key Takeaways</strong></p>\n<ul>\n" . implode("\n", $bullets) . "\n</ul>\n</div>\n";

                if (preg_match('/<\/p>/i', $content, $pm, PREG_OFFSET_CAPTURE)) {
                    $insert_pos = $pm[0][1] + strlen($pm[0][0]);
                    $content    = substr($content, 0, $insert_pos) . $callout . substr($content, $insert_pos);
                } else {
                    $content = $callout . $content;
                }
            }
        }

        // 2. High-Converting CTA Box
        if ($include_cta && strpos($content, 'dominopost-cta-box') === false) {
            $cta_url      = function_exists('home_url') ? esc_url(home_url('/')) : '#';
            $cta_upgraded = false;

            // Upgrade a plain trailing Call-to-Action section if the AI wrote one without the wrapper class.
            $cta_pattern = '/(<(?:h[2-4]|p)[^>]*>\s*(?:Call\s+to\s+Action|Ready\s+to\s+Get\s+Started|Take\s+the\s+Next\s+Step|Get\s+Started\s+Today|Start\s+Your\s+Journey)[^<]*<\/(?:h[2-4]|p)>\s*(?:<p[^>]*>.*?<\/p>\s*){1,3})/is';
            $content     = preg_replace_callback($cta_pattern, function ($m) use (&$cta_upgraded, $cta_url) {
                $cta_upgraded = true;
                $block        = $m[1];
                $block        = preg_replace('/^<(h[2-4])[^>]*>(.*?)<\/\1>/is', '<p class="dominopost-cta-title"><strong>$2</strong></p>', $block, 1);
                if (stripos($block, '<a ') === false) {
                    $block .= "\n<p class=\"dominopost-cta-action\"><a class=\"dominopost-cta-button\" href=\"" . $cta_url . "\">Explore More Guides &rarr;</a></p>";
                } elseif (strpos($block, 'dominopost-cta-button') === false) {
                    $block = preg_replace('/<a\b(?![^>]*\bclass=)/i', '<a class="dominopost-cta-button" ', $block, 1);
                }
                return "\n<div class=\"dominopost-cta-box\">\n" . trim($block) . "\n</div>\n";
            }, $content, 1);

            if (!$cta_upgraded) {
                $topic = $kw !== '' ? $kw : 'This Strategy';
                $cta   = "\n<div class=\"dominopost-cta-box\">\n"
                    . "<p class=\"dominopost-cta-title\"><strong>Ready to Put " . esc_html($topic) . " Into Action?</strong></p>\n"
                    . "<p>Bookmark this guide, apply the steps above today, and explore our related resources to get even better results faster.</p>\n"
                    . "<p class=\"dominopost-cta-action\"><a class=\"dominopost-cta-button\" href=\"" . $cta_url . "\">Get Started Today &rarr;</a></p>\n"
                    . "</div>\n";

                if (preg_match('/(?:\s*<p[^>]*>\s*)?\[(?:SEO_TITLE|META_DESCRIPTION)\s*:/i', $content, $tm, PREG_OFFSET_CAPTURE)) {
                    $content = substr($content, 0, $tm[0][1]) . $cta . substr($content, $tm[0][1]);
                } else {
                    $content .= $cta;
                }
            }
        }

        return $content;
    }

    /**
     * Sideload the first valid in-article image into the WordPress Media Library.
     *
     * Uses download_url() + media_handle_sideload() with a real image file extension
     * instead of media_sideload_image(), because extensionless CDN URLs (e.g. Unsplash's
     * https://images.unsplash.com/photo-...&fm=jpg) fail media_sideload_image()'s URL suffix check.
     *
     * @param string $content Rendered article HTML.
     * @param string $keyword Focus keyword / post title for attachment metadata and filename.
     * @return int Attachment ID or 0 on failure.
     */
    public function sideload_featured_image_from_content($content, $keyword = '')
    {
        if (!preg_match_all('/<img[^>]+src=["\'](https?:\/\/[^"\']+)["\']/i', (string) $content, $matches) || empty($matches[1])) {
            return 0;
        }

        if (!function_exists('download_url') && defined('ABSPATH') && file_exists(ABSPATH . 'wp-admin/includes/file.php')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if (!function_exists('media_handle_sideload') && defined('ABSPATH') && file_exists(ABSPATH . 'wp-admin/includes/media.php')) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
        }
        if (!function_exists('wp_generate_attachment_metadata') && defined('ABSPATH') && file_exists(ABSPATH . 'wp-admin/includes/image.php')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        if (!function_exists('download_url') || !function_exists('media_handle_sideload')) {
            return 0;
        }

        $slug = sanitize_title($keyword);
        if ($slug === '') {
            $slug = 'ai-featured-image';
        }
        $slug = substr($slug, 0, 60);

        foreach ($matches[1] as $raw_src) {
            $img_url = html_entity_decode(trim((string) $raw_src), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $img_url = esc_url_raw($img_url);
            if ($img_url === '') {
                continue;
            }

            $tmp = download_url($img_url, 30);
            if (is_wp_error($tmp) || !is_string($tmp) || $tmp === '') {
                $this->log_debug('Featured image download failed for ' . $img_url . ': ' . (is_wp_error($tmp) ? $tmp->get_error_message() : 'empty path'));
                continue;
            }

            $ext = $this->detect_sideload_image_extension($tmp, $img_url);
            if ($ext === '') {
                @unlink($tmp);
                $this->log_debug('Featured image rejected (not a supported image MIME): ' . $img_url);
                continue;
            }

            $rand = function_exists('wp_generate_password') ? wp_generate_password(4, false, false) : substr(md5($img_url), 0, 4);
            $file_array = array(
                'name'     => $slug . '-' . $rand . '.' . $ext,
                'tmp_name' => $tmp,
            );

            $att_id = media_handle_sideload($file_array, 0, $keyword);
            if (file_exists($tmp)) {
                @unlink($tmp);
            }

            if (!is_wp_error($att_id) && (int) $att_id > 0) {
                return (int) $att_id;
            }

            $this->log_debug('Featured image media_handle_sideload failed: ' . (is_wp_error($att_id) ? $att_id->get_error_message() : 'invalid attachment ID'));
        }

        return 0;
    }

    /**
     * Resolve a safe file extension for a downloaded temp image file.
     * Returns '' if the file is confirmed to be a non-image payload (e.g. HTML error page).
     */
    private function detect_sideload_image_extension($file_path, $url = '')
    {
        $mime = '';
        if (function_exists('wp_get_image_mime')) {
            $detected = wp_get_image_mime($file_path);
            if ($detected !== false && $detected !== '') {
                $mime = (string) $detected;
            }
        }
        if ($mime === '' && function_exists('getimagesize') && file_exists($file_path)) {
            $info = @getimagesize($file_path);
            if (is_array($info) && !empty($info['mime'])) {
                $mime = (string) $info['mime'];
            }
        }
        if ($mime === '' && function_exists('mime_content_type') && file_exists($file_path)) {
            $detected = @mime_content_type($file_path);
            if (is_string($detected) && $detected !== '') {
                $mime = $detected;
            }
        }

        $map = array(
            'image/jpeg' => 'jpg',
            'image/jpg'  => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            'image/avif' => 'avif',
        );
        if ($mime !== '') {
            $lower_mime = strtolower($mime);
            if (isset($map[$lower_mime])) {
                return $map[$lower_mime];
            }
            if (strpos($lower_mime, 'image/') !== 0) {
                return '';
            }
        }

        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        if ($query !== '') {
            parse_str($query, $q);
            if (is_array($q) && !empty($q['fm'])) {
                $fm = strtolower((string) $q['fm']);
                if (in_array($fm, array('jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'), true)) {
                    return $fm === 'jpeg' ? 'jpg' : $fm;
                }
            }
        }

        $path_ext = strtolower((string) pathinfo((string) wp_parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if (in_array($path_ext, array('jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'), true)) {
            return $path_ext === 'jpeg' ? 'jpg' : $path_ext;
        }

        return 'jpg';
    }

    /**
     * Convert English/Latin text to Title Case, leaving non-Latin languages untouched
     */
    private function to_title_case($string)
    {
        // Only modify if string contains Latin alphabetic characters
        if (preg_match('/[a-zA-Z]/', $string)) {
            // Minor words that should remain lowercase
            $lowercase = array(
                "of", "a", "the", "and", "an", "or", "nor", "but", "is", "if", "then", 
                "else", "when", "at", "by", "from", "for", "in", "out", "over", "to", 
                "into", "with", "on", "at", "by", "about", "against", "between", 
                "through", "during", "before", "after", "above", "below", "to", "up", 
                "down", "off", "on", "over", "under", "again", "further", "then", "once"
            );

            $words = explode(' ', $string);
            foreach ($words as $i => $word) {
                $clean_word = strtolower(trim($word));
                // Capitalize first and last words, and any major words
                if ($i == 0 || $i == count($words) - 1 || !in_array($clean_word, $lowercase)) {
                    $words[$i] = ucfirst($clean_word);
                } else {
                    $words[$i] = $clean_word;
                }
            }
            return implode(' ', $words);
        }
        return $string;
    }

    /**
     * Build the Prompt optimized for DominoPost SEO Score & editorial quality.
     */
    public function get_ai_prompt(
        $keyword, $word_count, $mode, $content_type, $custom_prompt = '',
        $enable_linking = 0, $include_faq = 1, $include_takeaways = 1, $include_cta = 1, $keyword_position = 'beginning',
        $auto_internal_links = 0, $auto_external_links = 0, $generate_images = 0, $external_link_source = 'wikipedia', $image_search_keyword = '',
        $secondary_keywords = '', $search_intent = 'auto', $pov = 'auto', $tone = 'conversational', $humanize_anti_ai = 1, $custom_outline = ''
    )
    {
        $lang = $this->detect_keyword_language($keyword);
        $wc = max(300, (int) $word_count);
        $kw_words = max(1, count(preg_split('/\s+/u', trim((string) $keyword))));
        // Target 0.8%-1.8% keyword density (dead center of DominoPost's 0.5%-2.5% optimal window)
        $min_occ = max(2, (int) ceil(($wc * 0.008) / $kw_words));
        $max_occ = max($min_occ + 1, (int) floor(($wc * 0.018) / $kw_words));

        $user_prompt = "**PRIMARY OBJECTIVE:** Write an in-depth, high-authority article about: '{$keyword}'.\n\n";

        // Search Intent
        if ($search_intent !== 'auto') {
            $user_prompt .= "**TARGET SEARCH INTENT:** " . strtoupper($search_intent) . "\n";
            if ($search_intent === 'commercial') {
                $user_prompt .= "- The user is actively comparing buying options. Include an unbiased, detailed comparison of top solutions with bulleted pros/cons, key features, pricing context, and a clear rating or verdict summary table.\n\n";
            } elseif ($search_intent === 'transactional') {
                $user_prompt .= "- The user is ready to make a purchase decision. Emphasize value proposition, practical considerations, buying tips, and strong, clear recommendation hooks.\n\n";
            } elseif ($search_intent === 'informational') {
                $user_prompt .= "- The user wants clear, comprehensive information. Provide thorough explanations, practical real-world examples, step-by-step guidance, and deep educational value.\n\n";
            }
        }

        // Secondary & NLP Keywords (DominoPost scores full points when in BOTH content AND an H2/H3 subheading)
        if (!empty($secondary_keywords)) {
            $user_prompt .= "**SECONDARY & SEMANTIC KEYWORDS (MANDATORY FOR 100/100 SEO SCORE):**\n";
            $user_prompt .= "For EACH of these secondary keywords ({$secondary_keywords}), include the exact phrase in at least ONE `<h2>` or `<h3>` subheading AND weave it naturally into the body paragraph underneath that heading.\n\n";
        }

        // Point of View (POV)
        if ($pov !== 'auto') {
            $user_prompt .= "**POINT OF VIEW (POV) REQUIREMENT:**\n";
            if ($pov === 'first') {
                $user_prompt .= "- Write strictly in the First-Person ('I', 'we', 'our team'). Share firsthand perspectives, practical observations, and relatable personal experience.\n\n";
            } elseif ($pov === 'second') {
                $user_prompt .= "- Write directly to the reader in the Second-Person ('you', 'your'). Maintain an engaging, direct conversation guiding the reader through each concept.\n\n";
            } elseif ($pov === 'third') {
                $user_prompt .= "- Write in an objective Third-Person voice ('they', 'industry experts', 'researchers'). Maintain professional, neutral editorial authority.\n\n";
            }
        }

        // Tone & Writing Persona
        $user_prompt .= "**TONE & WRITING PERSONA:**\n";
        switch ($tone) {
            case 'authoritative':
                $user_prompt .= "- Write with deep technical authority, expert precision, data-backed confidence, and zero fluff.\n\n";
                break;
            case 'witty':
                $user_prompt .= "- Write with an energetic, clever, engaging, and witty tone. Use smart metaphors and lively hooks while delivering high-value insights.\n\n";
                break;
            case 'direct':
                $user_prompt .= "- Write with concise, direct, high-impact phrasing. No unnecessary preamble; deliver immediate answers and actionable takeaways.\n\n";
                break;
            case 'empathetic':
                $user_prompt .= "- Write with warmth, empathy, and encouraging guidance, acknowledging common challenges and offering supportive solutions.\n\n";
                break;
            case 'conversational':
            default:
                $user_prompt .= "- Write in a natural, friendly, conversational tone that flows like a knowledgeable colleague explaining the topic over coffee.\n\n";
                break;
        }

        // Anti-AI Humanization Filter (kept harmonious with readability transition words)
        if ($humanize_anti_ai) {
            $user_prompt .= "**ANTI-AI HUMANIZATION FILTER (STRICT):**\n";
            $user_prompt .= "- BANNED AI CLICHÉS (NEVER USE): 'In today\'s fast-paced digital world', 'delve into', 'tapestry', 'beacon', 'testament', 'it is crucial to remember that', 'nestled', 'game-changer', 'revolutionize', 'navigate the landscape'.\n";
            $user_prompt .= "- Use active voice, concrete real-world examples, and clear practitioner language.\n\n";
        }

        // Universal On-Page & Readability Rules tuned directly to DominoPost SEO Score checks
        $user_prompt .= "**DOMINOPOST ON-PAGE SEO & READABILITY CHECKLIST (ALL MANDATORY):**\n";
        $user_prompt .= "- EXACT FOCUS KEYWORD PHRASE: Use the exact phrase '{$keyword}' (exact word order) naturally **{$min_occ} to {$max_occ} times** in the article body (never keyword-stuff; keep density around 1.0%-1.8%).\n";
        $user_prompt .= "- INTRODUCTION (FIRST 100 WORDS): You MUST include the exact focus keyword '{$keyword}' in your very first opening `<p>` paragraph (within the first 50-80 words), BEFORE any Key Takeaways box or lists.\n";
        $user_prompt .= "- SUBHEADINGS (`<h2>`/`<h3>`): Use the exact focus keyword '{$keyword}' in **at least 1 (and at most 2)** `<h2>` subheadings. Add a clear `<h2>` or `<h3>` subheading at least every 200-250 words so no section exceeds 300 words.\n";
        $user_prompt .= "- EASY READABILITY (FLESCH >= 60): Keep average sentence length crisp (12-16 words). At least **80% of sentences MUST be 20 words or fewer**. Prefer simple, everyday 1-2 syllable words over heavy academic jargon.\n";
        $user_prompt .= "- SHORT PARAGRAPHS: Every `<p>` paragraph MUST be 2-3 sentences max (strictly under 70 words—never exceed 150 words).\n";
        $user_prompt .= "- TRANSITION WORDS (>= 25% OF SENTENCES): Naturally weave everyday transition words such as 'however', 'because', 'also', 'so', 'then', 'for example', 'instead', 'while', 'since', 'although', 'as a result', 'in fact', 'before', 'after', 'therefore', 'such as' into at least 1 out of every 3-4 sentences.\n";
        $user_prompt .= "- VARIED OPENERS: Never start 3 consecutive sentences with the same opening word.\n\n";

        // Custom Outline
        if (!empty($custom_outline)) {
            $user_prompt .= "**CUSTOM OUTLINE STRUCTURE (STRICTLY MANDATORY):**\n";
            $user_prompt .= "You MUST structure your entire article using the exact headings provided in this outline. Expand each heading deeply with relevant, authoritative content:\n";
            $user_prompt .= "{$custom_outline}\n\n";
        }

        $user_prompt .= "**CONTENT OUTLINE & SEARCH INTENT ANALYSIS (CRITICAL)**\n";
        $user_prompt .= "First, carefully analyze the search intent behind the focus keyword ('{$keyword}'). Is it Informational, Commercial (e.g., 'Best X', 'X vs Y'), Transactional, or Navigational?\n";
        $user_prompt .= "You MUST dynamically structure the entire article outline based on this intent:\n";
        $user_prompt .= "- If the intent is Commercial or Listicle ('Best...', 'Top...'), you MUST provide a concrete list comparing at least 5 real-world products, services, or solutions. Include their actual names in headings, with features, pros/cons, and pricing.\n";
        $user_prompt .= "- If the intent is Informational (e.g., 'How to', 'What is'), provide a deep, comprehensive guide with actionable steps, examples, and expert insights.\n";
        $user_prompt .= "- DO NOT output a generic theoretical essay if the user is looking for concrete recommendations, comparisons, or specific steps.\n\n";

        // Moved Linking to the VERY TOP for maximum attention
        if ($enable_linking || $auto_internal_links || $auto_external_links) {
            $user_prompt .= "**CRITICAL MANDATORY REQUIREMENT: SEO LINKING**\n";
            $user_prompt .= "You MUST include real, working HTML links in this article.\n";

            if ($enable_linking || $auto_external_links) {
                $source_site = ($external_link_source === 'wikipedia') ? "Wikipedia (en.wikipedia.org)" : "high-authority authoritative sites (e.g. Wikipedia, Forbes, TechCrunch, official documentation)";
                $user_prompt .= "- EXTERNAL LINKING (STRICTLY MANDATORY): You MUST include at least 2-3 external links to {$source_site}. You MUST provide actual working HTTPS URLs. Do not use placeholders. Use natural anchor text.\n";
            }

            if ($enable_linking || $auto_internal_links) {
                $internal_links = $this->get_internal_links_context($keyword);
                if (!empty($internal_links)) {
                    $user_prompt .= "- INTERNAL LINKING (STRICTLY MANDATORY): You MUST include at least 2-3 internal links. Use the following existing posts for context and link to them where relevant. You MUST link to these actual URLs exactly as provided:\n" . $internal_links . "\n";
                }
            }
            $user_prompt .= "- TECHNICAL REQUIREMENT: Use valid HTML <a> tags with the href attribute. Ensure all links are relevant to the content context.\n\n";
        }

        if ($generate_images) {
            $user_prompt .= "**IMAGE PLACEMENT REQUIREMENT (CONCISE STOCK PHOTO SEARCH KEYWORDS ONLY)**\n";
            $user_prompt .= "You MUST place two specific image placeholder tags within the article:\n";
            $user_prompt .= "1. Put [IMAGE_PROMPT_1: 2-3 simple English keywords, e.g. 'business partnership' or 'software analytics'] immediately after the first <h2> heading.\n";
            $user_prompt .= "2. Put [IMAGE_PROMPT_2: 2-3 simple English keywords, e.g. 'team collaboration' or 'cloud dashboard'] immediately before the final 'Conclusion' section.\n";
            $user_prompt .= "CRITICAL: The text inside [IMAGE_PROMPT_*: ...] MUST be 2 to 3 simple, concrete English search keywords describing the visual subject for stock photo search. NEVER write long descriptions, camera angles, or phrases like 'a photo of' or 'close-up of'.\n\n";
        }

        $user_prompt .= "Content Specifications:\n";
        $user_prompt .= "- LANGUAGE REQUIREMENT (STRICT): The focus keyword is written in {$lang}. You MUST write the ENTIRE response, including the main H1 title, subheadings, paragraphs, Key Takeaways boxes, FAQ headings, and FAQ schema/answers in 100% natural, native-level {$lang}. Do not mix languages or output any English content unless the focus keyword itself is in English.\n\n";

        if ($mode === 'clustering') {
            $keywords_array = array_map('trim', explode(',', $keyword));
            $primary_keyword = $keywords_array[0];
            $cluster_secondary = count($keywords_array) > 1 ? implode(', ', array_slice($keywords_array, 1)) : '';
            if (empty($secondary_keywords)) {
                $secondary_keywords = $cluster_secondary;
            } elseif (!empty($cluster_secondary)) {
                $secondary_keywords = $secondary_keywords . ', ' . $cluster_secondary;
            }

            $keyword = $primary_keyword;

            $user_prompt .= "Task: Write an in-depth, extremely high-quality article about the Primary Focus Keyword: '{$primary_keyword}'.\n";
            if (!empty($secondary_keywords)) {
                $user_prompt .= "SECONDARY KEYWORDS TO IMPLEMENT: {$secondary_keywords}.\n";
                $user_prompt .= "- KEYWORD PLACEMENT STRATEGY (CRITICAL): Spread these secondary keywords evenly across dedicated `<h2>`/`<h3>` subheadings AND the opening paragraph beneath each heading.\n";
            }

            $user_prompt .= "**COMPREHENSIVE PILLAR PAGE / CONTENT CLUSTER MODE (DOMINOPOST 100/100 COMPLIANT)**\n";
            $user_prompt .= "You have been provided with a Primary Topic and multiple Secondary Keywords. Your goal is to write a single, authoritative 'Pillar Page'.\n";
            $user_prompt .= "- The main article topic and H1 Title MUST be focused on the Primary Topic only.\n";
            $user_prompt .= "- Dedicate clear, detailed sections (using H2/H3 tags) for the secondary keywords, exploring them deeply without keyword stuffing.\n";
            $user_prompt .= "- DO NOT write a Table of Contents (TOC). The website already has an automated TOC feature built-in.\n\n";
        } else {
            $user_prompt .= "Task: Write an in-depth, extremely high-quality article about the focus keyword: '{$keyword}'.\n";
            $user_prompt .= "**HIGHLY TARGETED SEO ARTICLE (BULK MODE - DOMINOPOST 100/100 COMPLIANT)**\n";
            $user_prompt .= "- Answer the user's implicit question immediately within the first 50-80 words of the opening paragraph.\n";
            $user_prompt .= "- DO NOT write a Table of Contents (TOC). The website already has an automated TOC feature built-in.\n\n";
        }

        $user_prompt .= "- SPELLING CHECK: If the keyword contains an obvious typo (e.g., 'popp corn' -> 'popcorn'), quietly correct it before writing, but preserve proper nouns, brands, and non-English words.\n- Do NOT mention the spelling check or prompt instructions in your response.\n- WORD COUNT TARGET: Write at least {$wc} words of high-value, non-repetitive content. Expand each section with concrete explanations, step-by-step details, and examples.\n- Language: Must match {$lang}.";

        // Tone & Style Instructions
        switch ($content_type) {
            case 'news':
                $user_prompt .= "\n\nStyle: News / Editorial.\n";
                $user_prompt .= "- Tone: Informative, objective, authoritative, and timely.\n";
                $user_prompt .= "- Structure: Inverted Pyramid (most critical facts and direct answer first, within 80 words).\n";
                $user_prompt .= "- Headline: Compelling H1 headline in Title Case (40-58 chars) starting with or leading early with '{$keyword}'.";
                break;
            case 'story':
                $user_prompt .= "\n\nStyle: Narrative / Storytelling.\n";
                $user_prompt .= "- Tone: Engaging, descriptive, immersive, with crisp short sentences and varied openers.\n";
                $user_prompt .= "- Structure: Strong narrative arc (Beginning, Middle, End) broken into clear H2/H3 story chapters.\n";
                $user_prompt .= "- Headline: Creative H1 Title in Title Case (40-58 chars) starting with or leading early with '{$keyword}'.";
                break;
            case 'review':
                $user_prompt .= "\n\nStyle: Product Review / Listicle.\n";
                $user_prompt .= "- Tone: Unbiased, analytical, expert, and practical.\n";
                $user_prompt .= "- Structure: Engaging opening intro containing '{$keyword}', then name, review, and compare REAL products/services/solutions (at least 5 options with H2/H3 headings, bulleted Pros & Cons, pricing details, a clean HTML comparison `<table>`, and Verdict).\n";
                $user_prompt .= "- Headline: Authoritative H1 Title in Title Case (40-58 chars) starting with or leading early with '{$keyword}'.";
                break;
            case 'tutorial':
                $user_prompt .= "\n\nStyle: How-to / Tutorial.\n";
                $user_prompt .= "- Tone: Instructional, clear, actionable, and step-by-step.\n";
                $user_prompt .= "- Structure: Opening intro paragraph containing '{$keyword}', prerequisites, sequential numbered steps (`<ol>` / `<ul>` and bold step titles), practical tips, and wrap-up.\n";
                $user_prompt .= "- Headline: Fresh, clear H1 Title in Title Case (40-58 chars) starting with or leading early with '{$keyword}'.";
                break;
            default:
                $user_prompt .= "\n\nStyle: SEO Optimized (100/100 DominoPost SEO & Readability Compliant).\n";
                $user_prompt .= "- Tone: Clear, authoritative, engaging, and practical with zero fluff.\n";
                $user_prompt .= "- High-CTR H1 Title: Output one compelling `<h1>` title at the very top (ideally 40-58 characters) in Title Case containing exact '{$keyword}'. Avoid overused clichés like '[Keyword] Explained' or 'Everything You Need to Know'.\n";
                $user_prompt .= "- Semantic Richness: Use natural synonyms and related domain concepts (do NOT mention the phrase 'LSI keywords').";
                break;
        }

        $user_prompt .= "\n\nGeneral Structure Requirements:\n";
        $user_prompt .= "1. Start immediately with `<h1>...</h1>` followed by a strong opening `<p>` introduction (containing '{$keyword}' in the first 50-80 words).\n";
        $user_prompt .= "2. Use logical `<h2>` and `<h3>` headings (including '{$keyword}' in 1-2 headings, and any secondary keywords in subheadings).";

        if ($include_takeaways) {
            $user_prompt .= "\n3. Include a scannable 'Key Takeaways' highlight box right AFTER the opening `<p>` paragraph, formatted EXACTLY with DominoPost callout markup (no `<style>` tags): `<div class=\"dominopost-key-takeaways\"><p class=\"dominopost-takeaways-title\"><strong>Key Takeaways</strong></p><ul><li>...</li></ul></div>`.";
        } else {
            $user_prompt .= "\n3. Do NOT include any 'Key Takeaways' section, boxes, or summary bullet list under any circumstances.";
        }

        if ($include_faq) {
            $user_prompt .= "\n4. Include an 'FAQ' `<h2>` section with 4 to 5 concise, high-value questions and answers formatted with valid schema microdata:\n";
            $user_prompt .= "   - Wrap the section in `<div itemscope itemtype=\"https://schema.org/FAQPage\">`.\n";
            $user_prompt .= "   - Wrap each item in `<div itemscope itemprop=\"mainEntity\" itemtype=\"https://schema.org/Question\">` with `<h3 itemprop=\"name\">Question?</h3>` and `<div itemscope itemprop=\"acceptedAnswer\" itemtype=\"https://schema.org/Answer\"><p itemprop=\"text\">Answer.</p></div>`.";
        } else {
            $user_prompt .= "\n4. CRITICAL: Do NOT generate or include any FAQ section, FAQ subheadings, or FAQ schema under any circumstances.";
        }

        if ($include_cta) {
            $user_prompt .= "\n5. End with a High-Converting CTA callout box formatted EXACTLY with DominoPost CTA markup (no `<style>` or `<button>` tags): `<div class=\"dominopost-cta-box\"><p class=\"dominopost-cta-title\"><strong>Compelling Action Headline</strong></p><p>1-2 persuasive sentences encouraging next steps.</p><p class=\"dominopost-cta-action\"><a class=\"dominopost-cta-button\" href=\"#get-started\">Clear Action Button Text</a></p></div>`.";
        } else {
            $user_prompt .= "\n5. Do NOT generate or include any Call-to-Action (CTA) section, CTA banners, or subscription box under any circumstances.";
        }

        $user_prompt .= "\n\nFormatting & SEO Meta Tags (STRICT):\n";
        $user_prompt .= "- Output pure semantic HTML (`<h1>`, `<h2>`, `<h3>`, `<p>`, `<ul>`, `<ol>`, `<li>`, `<strong>`, `<a>`). NEVER wrap output in markdown code blocks (` ``` `).\n";
        $user_prompt .= "- At the VERY END of your response (after the final section), output these two exact bracketed lines so DominoPost SEO saves optimal metadata:\n";
        $user_prompt .= "  [SEO_TITLE: 40-58 character SEO title containing exact '{$keyword}' near the beginning]\n";
        $user_prompt .= "  [META_DESCRIPTION: 125-155 character compelling meta description containing exact '{$keyword}']\n";

        if (!empty($custom_prompt)) {
            $user_prompt .= "\nADDITIONAL INSTRUCTIONS:\n" . $custom_prompt . "\n";
        }

        $user_prompt .= "\nH1 TITLE KEYWORD PLACEMENT REQUIREMENT (STRICT):\n";
        if ($keyword_position === 'middle') {
            $user_prompt .= "- Place the exact focus keyword ('{$keyword}') naturally in the middle of the `<h1>` title (keeping total length 40-58 chars), while `[SEO_TITLE: ...]` still places '{$keyword}' within the first 25% of characters for search optimization.\n";
        } elseif ($keyword_position === 'end') {
            $user_prompt .= "- Place the exact focus keyword ('{$keyword}') at the end of the `<h1>` title (e.g. 'The Practical Guide to {$keyword}', keeping total length 40-58 chars), while `[SEO_TITLE: ...]` starts cleanly with '{$keyword}' within 40-58 chars if helpful.\n";
        } else {
            // Both 'beginning' and 'ai_choose' place focus keyword at the start so DominoPost kw-title scores full points
            $user_prompt .= "- Both `<h1>` and `[SEO_TITLE: ...]` MUST place the exact focus keyword ('{$keyword}') right at the very beginning (within the first 25% of characters) and stay concise (40-58 characters total) so the SEO Title gets full length and placement points.\n";
        }

        return $user_prompt;
    }

    /**
     * Build Prompt for Outline Only
     */
    private function get_outline_prompt($keyword, $secondary_keywords = '', $search_intent = 'auto', $content_type = 'seo', $tone = 'conversational', $custom_prompt = '')
    {
        $lang = $this->detect_keyword_language($keyword);
        $prompt = "You are an expert SEO Content Architect. Create a high-converting, deeply researched article outline for the topic: '{$keyword}'.\n\n";
        $prompt .= "Language: {$lang}.\n";
        if (!empty($secondary_keywords)) {
            $prompt .= "Target Secondary/LSI Keywords to cover in subheadings: {$secondary_keywords}\n";
        }
        if ($search_intent !== 'auto') {
            $prompt .= "Target Search Intent: " . ucfirst($search_intent) . "\n";
        }
        $prompt .= "Tone: " . ucfirst($tone) . "\n";
        $prompt .= "Format Requirements:\n";
        $prompt .= "- Return ONLY clean HTML headings (<h2>, <h3>) and brief <ul> bullet points of key subtopics under each heading.\n";
        $prompt .= "- Include an engaging Intro, 4-7 thorough body H2 sections with nested H3s, a Key Takeaways / Summary section, and a FAQ section with 3-4 questions.\n";
        $prompt .= "- DO NOT write the full article paragraphs. Only the outline structure.\n";
        $prompt .= "- DO NOT wrap with <html>, <head>, or <body> tags. Start directly with the outline.\n";
        if (!empty($custom_prompt)) {
            $prompt .= "\nCustom Guideline: " . $custom_prompt . "\n";
        }
        return $prompt;
    }

    /**
     * Get internal links context for AI
     */
    private function get_internal_links_context($keyword = '')
    {
        global $wpdb;

        $posts = array();
        
        // 1. Try to find relevant posts by keyword
        if (!empty($keyword)) {
            $search = '%' . $wpdb->esc_like($keyword) . '%';
            $posts = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'post' AND post_title LIKE %s ORDER BY post_date DESC LIMIT 5",
                $search
            ));
        }

        // 2. Fallback to latest posts if no keyword match found
        if (empty($posts)) {
            $posts = get_posts(array(
                'numberposts' => 5,
                'post_status' => 'publish',
                'orderby' => 'date',
                'order' => 'DESC'
            ));
        }

        if (empty($posts)) return '';

        $context = '';
        foreach ($posts as $p) {
            $context .= "- Title: " . $p->post_title . " | URL: " . get_permalink($p->ID) . "\n";
        }
        return $context;
    }

    /**
     * Render the main page
     */
    public function render_ai_writer_page()
    {
        $react_admin = new DominoPost_Admin_React();
        $react_admin->render_root();
    }

    public function sanitize_settings($input)
    {
        $sanitized = array();
        if (isset($input['api_url'])) {
            $sanitized['api_url'] = esc_url_raw($input['api_url']);
        }
        if (isset($input['provider'])) {
            $sanitized['provider'] = sanitize_text_field($input['provider']);
        }
        if (isset($input['model'])) {
            $sanitized['model'] = sanitize_text_field($input['model']);
        }
        if (isset($input['api_key'])) {
            $sanitized['api_key'] = sanitize_text_field($input['api_key']);
        }
        if (isset($input['unsplash_access_key'])) {
            $sanitized['unsplash_access_key'] = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $input['unsplash_access_key']);
        }
        return $sanitized;
    }

    /**
     * Intercept outgoing HTTP requests to api.longcat.chat and return high-quality mock responses.
     * This provides perfect offline support for local dev environments where api.longcat.chat is not resolvable.
     */
    public function mock_ai_requests($preempt, $parsed_args, $url)
    {
        if (strpos($url, 'api.longcat.chat') !== false) {
            $headers = isset($parsed_args['headers']) ? $parsed_args['headers'] : array();
            $auth_header = isset($headers['Authorization']) ? $headers['Authorization'] : '';
            
            $api_key = '';
            if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
                $api_key = trim($matches[1]);
            }

            // Consider it a mock request only if using a simulated key or placeholder
            $is_mock_key = (
                empty($api_key) || 
                stripos($api_key, 'mock') !== false || 
                stripos($api_key, 'test') !== false || 
                stripos($api_key, 'demo') !== false ||
                $api_key === 'sk-...'
            );

            // If it's a real key, let the actual request execute to the live server
            if (!$is_mock_key) {
                return $preempt;
            }

            $body = isset($parsed_args['body']) ? json_decode($parsed_args['body'], true) : null;
            $response_body = '';

            // Handle connection/ping test
            if (isset($body['messages'][0]['content']) && $body['messages'][0]['content'] === 'Ping') {
                $response_body = json_encode(array(
                    'choices' => array(
                        array(
                            'message' => array(
                                'content' => 'Pong'
                            )
                        )
                    )
                ));
                
                return array(
                    'headers' => array(
                        'Content-Type' => 'application/json',
                        'x-ratelimit-remaining' => '9999',
                        'x-ratelimit-remaining-tokens' => '999999'
                    ),
                    'body' => $response_body,
                    'response' => array(
                        'code' => 200,
                        'message' => 'OK'
                    ),
                    'cookies' => array(),
                    'filename' => null
                );
            }

            // Extract prompt
            $user_prompt = '';
            if (isset($body['messages'])) {
                foreach ($body['messages'] as $msg) {
                    if ($msg['role'] === 'user') {
                        $user_prompt = $msg['content'];
                        break;
                    }
                }
            }

            // ── PRO Editor Features Mock Interceptions ───────────────────────
            if (strpos($user_prompt, 'Task: Review the provided HTML content and naturally insert') !== false) {
                // Internal Link Task
                preg_match('/insert\s+(\d+)\s+Internal\s+Links/i', $user_prompt, $count_match);
                $requested_count = isset($count_match[1]) ? (int)$count_match[1] : 2;

                // Extract all posts and their URLs from the prompt list
                $available_posts = array();
                if (preg_match_all('/Title:\s*(.*?)\s*\(URL:\s*(.*?)\)/i', $user_prompt, $posts_matches, PREG_SET_ORDER)) {
                    foreach ($posts_matches as $pm) {
                        $available_posts[] = array(
                            'title' => trim($pm[1]),
                            'url' => trim($pm[2])
                        );
                    }
                }

                // If no posts were parsed, define some highly realistic fallbacks
                if (empty($available_posts)) {
                    $available_posts = array(
                        array('title' => 'deep engagement', 'url' => 'http://dominopost.test/deep-engagement/'),
                        array('title' => 'creator economy', 'url' => 'http://dominopost.test/creator-economy/'),
                        array('title' => 'modern intimacy', 'url' => 'http://dominopost.test/deep-intimacy/'),
                        array('title' => 'seo optimization', 'url' => 'http://dominopost.test/seo-optimization/')
                    );
                }

                // Parse content
                preg_match('/Content:\n(.*)\n\nRules:/s', $user_prompt, $content_match);
                $original_content = isset($content_match[1]) ? trim($content_match[1]) : '';
                if (empty($original_content)) {
                    $original_content = '<p>If you want to know how to like posts, you should read our guide. Top creators understand the semantic accuracy of their strategies.</p>';
                }

                $linked_content = $original_content;
                $links_inserted = 0;
                $used_urls = array();

                // Define matching patterns based on post titles/phrases
                $potential_matches = array(
                    'how to like posts' => 'http://dominopost.test/deep-engagement/',
                    'how to mak love'   => 'http://dominopost.test/the-heart-of-connection/',
                    'creators'          => 'http://dominopost.test/creator-economy/',
                    'strategies'        => 'http://dominopost.test/seo-strategies/',
                    'intimacy'          => 'http://dominopost.test/emotional-intimacy/'
                );

                // Dynamically populate matching targets using the parsed posts from the site database list
                foreach ($available_posts as $post) {
                    $title_lower = strtolower($post['title']);
                    if (strpos($title_lower, ':') !== false) {
                        $parts = explode(':', $title_lower);
                        $phrase = trim($parts[0]);
                    } else {
                        $phrase = $title_lower;
                    }
                    
                    if (strlen($phrase) > 4 && !isset($potential_matches[$phrase])) {
                        $potential_matches[$phrase] = $post['url'];
                    }
                }

                // Execute the replacements: limit to one match per target and ensure each URL is used only once
                foreach ($potential_matches as $phrase => $url) {
                    if ($links_inserted >= $requested_count) {
                        break;
                    }

                    if (in_array($url, $used_urls)) {
                        continue;
                    }

                    $phrase_escaped = preg_quote($phrase, '/');
                    $pattern = '/\b(' . $phrase_escaped . ')\b/i';
                    
                    if (preg_match($pattern, $linked_content)) {
                        // Replace only the FIRST occurrence
                        $linked_content = preg_replace($pattern, '<a href="' . esc_url($url) . '" class="dp-new-link">$1</a>', $linked_content, 1);
                        $used_urls[] = $url;
                        $links_inserted++;
                    }
                }
                
                $response_body = json_encode(array(
                    'choices' => array(
                        array(
                            'message' => array(
                                'role' => 'assistant',
                                'content' => $linked_content
                            )
                        )
                    )
                ));
                
                return array(
                    'headers' => array('Content-Type' => 'application/json'),
                    'body' => $response_body,
                    'response' => array('code' => 200, 'message' => 'OK'),
                    'cookies' => array(),
                    'filename' => null
                );
            }

            if (strpos($user_prompt, 'Task: Find the single most relevant phrase or sentence in this HTML content where the following External Link fits perfectly') !== false) {
                // External Link Task
                preg_match('/perfectly:\s*([^\n]+)/i', $user_prompt, $url_match);
                $target_url = isset($url_match[1]) ? trim($url_match[1]) : 'https://google.com';
                
                preg_match('/Content:\n(.*)\n\nRules:/s', $user_prompt, $content_match);
                $original_content = isset($content_match[1]) ? trim($content_match[1]) : '';
                
                $linked_content = $original_content;
                if (empty($linked_content)) {
                    $linked_content = '<p>Check out our strategies for semantic accuracy.</p>';
                }
                
                if (strpos($linked_content, 'semantic accuracy') !== false) {
                    $linked_content = str_replace('semantic accuracy', '<a href="' . esc_url($target_url) . '" class="dp-new-link">semantic accuracy</a>', $linked_content);
                } else {
                    $linked_content = preg_replace('/(\bstrategies\b)/i', '<a href="' . esc_url($target_url) . '" class="dp-new-link">$1</a>', $linked_content, 1);
                }
                
                $response_body = json_encode(array(
                    'choices' => array(
                        array(
                            'message' => array(
                                'role' => 'assistant',
                                'content' => $linked_content
                            )
                        )
                    )
                ));
                
                return array(
                    'headers' => array('Content-Type' => 'application/json'),
                    'body' => $response_body,
                    'response' => array('code' => 200, 'message' => 'OK'),
                    'cookies' => array(),
                    'filename' => null
                );
            }

            if (strpos($user_prompt, 'Task: Rewrite the following text to be') !== false) {
                // Rewrite Task
                preg_match('/Text:\n(.*)$/s', $user_prompt, $content_match);
                $original_content = isset($content_match[1]) ? trim($content_match[1]) : '';
                
                // Generate a premium rewritten version
                $rewritten = "Looking to elevate your approach? Today, top-performing creators align focus keywords with search intent to capture high-value organic traffic and secure page-one rankings effortlessly.";
                if (!empty($original_content) && strlen($original_content) > 10) {
                    $rewritten = "<b>[REWRITTEN]</b> " . str_replace("top 1% of creators approach", "elite publishers systematically execute", $original_content);
                }
                
                $response_body = json_encode(array(
                    'choices' => array(
                        array(
                            'message' => array(
                                'role' => 'assistant',
                                'content' => $rewritten
                            )
                        )
                    )
                ));
                
                return array(
                    'headers' => array('Content-Type' => 'application/json'),
                    'body' => $response_body,
                    'response' => array('code' => 200, 'message' => 'OK'),
                    'cookies' => array(),
                    'filename' => null
                );
            }

            if (strpos($user_prompt, 'Frequently Asked Questions') !== false && strpos($user_prompt, 'FAQPage') !== false) {
                // FAQ Schema Task
                preg_match('/exactly\s+(\d+)\s+Frequently/i', $user_prompt, $count_match);
                $faq_count = isset($count_match[1]) ? (int)$count_match[1] : 4;
                
                // Build a beautiful FAQ HTML block and script tag
                $faq_html = '';
                $faq_items_json = array();
                
                $general_options = get_option('dominopost_general_options', array());
                $faq_style = isset($general_options['faq_style']) ? $general_options['faq_style'] : 'modern';

                for ($i = 1; $i <= $faq_count; $i++) {
                    $q = "What is key factor #{$i} for content optimization?";
                    $a = "Factor #{$i} focuses on aligning your target keyword naturally within the copy, ensuring high semantic relevance and optimal readability scores.";
                    
                    $faq_html .= "\n<div class='dp-faq-block dp-faq-style-" . esc_attr($faq_style) . "'>";
                    $faq_html .= "\n  <div class='dp-faq-item'>";
                    $faq_html .= "\n    <h3 class='dp-faq-question'>{$q} <span class='dashicons dashicons-arrow-down-alt2'></span></h3>";
                    $faq_html .= "\n    <div class='dp-faq-answer'>{$a}</div>";
                    $faq_html .= "\n  </div>";
                    $faq_html .= "\n</div>";
                    
                    $faq_items_json[] = array(
                        '@type' => 'Question',
                        'name' => $q,
                        'acceptedAnswer' => array(
                            '@type' => 'Answer',
                            'text' => $a
                        )
                    );
                }
                
                $schema_json = array(
                    '@context' => 'https://schema.org',
                    '@type' => 'FAQPage',
                    'mainEntity' => $faq_items_json
                );
                
                $faq_html .= "\n<script type='application/ld+json'>" . json_encode($schema_json, JSON_PRETTY_PRINT) . "</script>\n";
                
                $response_body = json_encode(array(
                    'choices' => array(
                        array(
                            'message' => array(
                                'role' => 'assistant',
                                'content' => $faq_html
                            )
                        )
                    )
                ));
                
                return array(
                    'headers' => array('Content-Type' => 'application/json'),
                    'body' => $response_body,
                    'response' => array('code' => 200, 'message' => 'OK'),
                    'cookies' => array(),
                    'filename' => null
                );
            }

            if (strpos($user_prompt, 'Task: Fix the following text based on the requirement:') !== false) {
                // Grammar Fixer Task
                preg_match('/Content:\n(.*)$/s', $user_prompt, $content_match);
                $original_content = isset($content_match[1]) ? trim($content_match[1]) : '';
                
                $fixed = $original_content;
                if (!empty($fixed)) {
                    $fixed = "<b>[GRAMMAR FIXED]</b> " . str_replace("how the top 1% of creators approach", "how the top 1% of creators successfully approach", $fixed);
                }
                
                $response_body = json_encode(array(
                    'choices' => array(
                        array(
                            'message' => array(
                                'role' => 'assistant',
                                'content' => $fixed
                            )
                        )
                    )
                ));
                
                return array(
                    'headers' => array('Content-Type' => 'application/json'),
                    'body' => $response_body,
                    'response' => array('code' => 200, 'message' => 'OK'),
                    'cookies' => array(),
                    'filename' => null
                );
            }

            // Detect product generation vs article generation
            $keyword = 'Selected Topic';
            if (preg_match('/focus keyword:\s*\'([^\']+)\'/i', $user_prompt, $matches)) {
                $keyword = $matches[1];
            } elseif (preg_match('/based on this keyword:\s*\'([^\']+)\'/i', $user_prompt, $matches)) {
                $keyword = $matches[1];
            } elseif (preg_match('/about:\s*"([^"]+)"/i', $user_prompt, $matches)) {
                $keyword = $matches[1];
            } elseif (preg_match('/about\s+the\s+focus\s+keyword:\s*\'([^\']+)\'/i', $user_prompt, $matches)) {
                $keyword = $matches[1];
            } elseif (preg_match('/about\s+([^,\.\n\?]+)/i', $user_prompt, $matches)) {
                $keyword = trim($matches[1]);
            }

            // If it is a WooCommerce product generation prompt
            if (strpos($user_prompt, 'WooCommerce') !== false || strpos($user_prompt, 'product_type') !== false) {
                $product_type = (strpos($user_prompt, 'variable') !== false) ? 'variable' : 'simple';
                
                $v_json = array(
                    'title' => ucwords($keyword) . ' Pro Edition',
                    'short_description' => 'Unleash high performance with our premium ' . ucwords($keyword) . '. Expertly designed for daily professional use.',
                    'long_description' => '<h3>Premium ' . ucwords($keyword) . ' - Redefining Standards</h3><p>Bring efficiency back to your workspace. Our team has crafted this product with high-grade, sustainable materials to guarantee durability and style.</p>',
                    'price' => 129.99,
                    'sale_price' => 99.99,
                    'features' => array('Precision Engineering', 'Eco-friendly Materials', 'Sleek Aesthetic'),
                    'attributes' => $product_type === 'variable' ? array(
                        array('name' => 'Color', 'options' => array('Space Gray', 'Pro Silver'))
                    ) : array(),
                    'variations' => $product_type === 'variable' ? array(
                        array('attributes' => array('Color' => 'Space Gray'), 'price' => 129.99, 'sale_price' => 99.99),
                        array('attributes' => array('Color' => 'Pro Silver'), 'price' => 119.99, 'sale_price' => 89.99)
                    ) : array()
                );
                
                $response_body = json_encode(array(
                    'choices' => array(
                        array(
                            'message' => array(
                                'role' => 'assistant',
                                'content' => json_encode($v_json)
                            )
                        )
                    )
                ));

                return array(
                    'headers' => array(
                        'Content-Type' => 'application/json'
                    ),
                    'body' => $response_body,
                    'response' => array(
                        'code' => 200,
                        'message' => 'OK'
                    ),
                    'cookies' => array(),
                    'filename' => null
                );
            }

            // For standard article content generation (Rank Math / Yoast SEO 100/100 Compliant & Multilingual)
            $lang = $this->detect_keyword_language($keyword);
            $keyword_cased = ($lang === 'Bengali') ? $keyword : ucwords($keyword);
            $lower_kw = strtolower($keyword);

            // Multilingual Translation Dictionary
            $lang_data = array(
                'Bengali' => array(
                    'key_takeaways' => 'গুরুত্বপূর্ণ তথ্যসমূহ',
                    'faq_title' => 'সচরাচর জিজ্ঞাসিত প্রশ্নাবলী',
                    'faq_header_prefix' => 'সম্পর্কে সচরাচর জিজ্ঞাসিত প্রশ্নাবলী',
                    'cta_header' => 'কিসমিস খাওয়ার উপকারিতা সম্পর্কে আরও জানতে চান?',
                    'cta_body' => 'আজই আমাদের বিশেষজ্ঞদের পরামর্শ নিন এবং স্বাস্থ্যকর জীবন গড়ে তুলুন।',
                    'cta_button' => 'এখনই বিস্তারিত জানুন',
                    'p_matters_title' => 'কেন ' . $keyword_cased . ' আধুনিক যুগে গুরুত্বপূর্ণ',
                    'p_matters_body' => 'আমাদের বর্তমান দ্রুতগতির জীবনে সুস্থ থাকা অত্যন্ত জরুরি। ' . $keyword_cased . ' নিয়ে বিস্তারিত আলোচনা ও সঠিক তথ্য জানা থাকলে দৈনন্দিন জীবনে ইতিবাচক পরিবর্তন আনা সম্ভব। অনেকেই সঠিক নিয়মে ব্যবহার না করার কারণে প্রত্যাশিত ফল পান না।',
                    'p_pillars_title' => 'প্রধান ভিত্তি এবং সঠিক পদ্ধতিসমূহ',
                    'p_pillars_body' => 'এটি সফলভাবে বাস্তবায়নের জন্য কিছু নির্দিষ্ট নিয়মনীতি মেনে চলা আবশ্যক। প্রথমত, সঠিক উপাদান নির্বাচন। দ্বিতীয়ত, নিয়মিত ও পরিমিত গ্রহণ। এবং তৃতীয়ত, সঠিক সময়ে ব্যবহার।',
                    'p_daily_title' => 'দৈনন্দিন জীবনে প্রয়োগের কার্যকরী গাইড',
                    'p_daily_body' => 'সহজ উপায়ে এটি আপনার রুটিনে যুক্ত করতে আমাদের কার্যকরী চেকলিস্ট অনুসরণ করুন। আপনার শারীরিক অবস্থা অনুযায়ী পরিমাণ নির্ধারণ করে প্রতিদিন নিয়মিত অভ্যাস গড়ে তুলুন।',
                    'p_advanced_title' => 'উন্নত নির্দেশনা ও পরামর্শ',
                    'p_advanced_body' => 'বিশেষজ্ঞদের মতে, অতিরিক্ত কোনো কিছুই ভালো নয়। তাই সঠিক মাত্রায় ও পদ্ধতি মেনে এটি ব্যবহার করা অত্যন্ত ফলদায়ক।',
                    'p_future_title' => 'ভবিষ্যতের দীর্ঘমেয়াদী পরিকল্পনা',
                    'p_future_body' => 'সুস্থ ও সুন্দর ভবিষ্যতের জন্য আজই সঠিক সিদ্ধান্ত নিন এবং আপনার সুস্থতার অগ্রযাত্রায় আমাদের সাথে থাকুন।',
                    'takeaways' => array(
                        'নিয়মিত ব্যবহারে শরীরের কার্যক্ষমতা ও রোগ প্রতিরোধ ক্ষমতা ব্যাপকভাবে বৃদ্ধি পায়।',
                        'এটি সম্পূর্ণ প্রাকৃতিক উপাদানে সমৃদ্ধ যা হজম প্রক্রিয়া ও বিপাকক্রিয়া উন্নত করে।',
                        'সঠিক নিয়মে ও পরিমিত গ্রহণ করলে দীর্ঘমেয়াদী সুফল পাওয়া সম্ভব।'
                    ),
                    'faqs' => array(
                        array(
                            'q' => $keyword_cased . ' কেন এত জনপ্রিয় ও কার্যকরী?',
                            'a' => 'এতে রয়েছে প্রচুর পরিমাণে অ্যান্টিঅক্সিডেন্ট, ভিটামিন এবং খনিজ উপাদান যা শরীরের প্রতিটি কোষকে সুস্থ ও সতেজ রাখতে কাজ করে।'
                        ),
                        array(
                            'q' => 'এর ব্যবহারের কোন উপযুক্ত সময় আছে কি?',
                            'a' => 'সাধারণত সকালে খালি পেটে অথবা রাতে ঘুমানোর পূর্বে এটি গ্রহণ করা সবচেয়ে বেশি ফলদায়ক বলে মনে করা হয়।'
                        ),
                        array(
                            'q' => 'অতিরিক্ত ব্যবহারে কি কোন সমস্যা হতে পারে?',
                            'a' => 'হ্যাঁ, পরিমিত সেবন করা উচিত। অতিরিক্ত গ্রহণের ফলে সাময়িক হজমের সমস্যা বা অন্য কোনো সামান্য জটিলতা দেখা দিতে পারে।'
                        )
                    ),
                    'creative_titles' => array(
                        $keyword_cased . ": সুস্থ ও সুন্দর জীবনের জন্য সম্পূর্ণ গাইড",
                        $keyword_cased . " এবং একটি আধুনিক বৈজ্ঞানিক বিশ্লেষণ",
                        $keyword_cased . ": সম্পর্ক ও ভালোবাসার গভীরতা বাড়ানোর সহজ উপায়",
                        $keyword_cased . ": সুস্বাস্থ্যের নতুন দিগন্ত ও কার্যকরী পরামর্শ"
                    ),
                    'p1' => "যদি আপনি <strong>" . esc_html($keyword_cased) . "</strong> সম্পর্কে বিস্তারিত জানতে চান, তবে আপনি সঠিক জায়গায় এসেছেন। বর্তমান যুগে সুস্থ ও সতেজ থাকতে এর জুড়ি মেলা ভার। আমাদের দৈনন্দিন জীবনে এটি একটি গুরুত্বপূর্ণ অংশ হতে পারে। সঠিক পদ্ধতি মেনে নিয়মিত এটি ব্যবহারে চমৎকার সুফল পাওয়া যায়।",
                    'p2' => "আমাদের দৈনন্দিন জীবনে <strong>" . esc_html($keyword_cased) . "</strong> এর ব্যবহার অনেক বড় ভূমিকা রাখে। এটি শরীরকে সুস্থ রাখার পাশাপাশি মানসিক সতেজতা বাড়াতে অত্যন্ত সহায়ক। সঠিক মাত্রা ও পদ্ধতি মেনে নিয়মিত ব্যবহার করলে এর সুফল অনেক বেশি পাওয়া যায়।",
                    'p3' => "উপসংহারে বলা যায়, <strong>" . esc_html($keyword_cased) . "</strong> অত্যন্ত কার্যকরী একটি প্রাকৃতিক উপাদান। আজই আপনার দৈনন্দিন রুটিনে এটি যুক্ত করুন এবং সুস্থ ও সুন্দর জীবন উপভোগ করুন।"
                ),
                'Spanish' => array(
                    'key_takeaways' => 'Conclusiones Clave',
                    'faq_title' => 'Preguntas Frecuentes',
                    'faq_header_prefix' => 'Preguntas frecuentes sobre ' . $keyword_cased,
                    'cta_header' => '¿Listo para dominar ' . $keyword_cased . '?',
                    'cta_body' => 'Póngase en contacto con nuestros expertos hoy mismo para elevar su rendimiento.',
                    'cta_button' => 'Contactar Ahora',
                    'p_matters_title' => 'Por qué ' . $keyword_cased . ' es crucial hoy en día',
                    'p_matters_body' => 'En el dinámico ecosistema actual, comprender los fundamentos de ' . $keyword_cased . ' permite marcar una diferencia competitiva sostenible y alcanzar el éxito deseado.',
                    'p_pillars_title' => 'Pilares fundamentales y mejores prácticas',
                    'p_pillars_body' => 'Para dominar este tema con maestría, se recomienda adoptar un enfoque estructurado, realizar pruebas constantes y analizar los resultados detalladamente.',
                    'p_daily_title' => 'Planificación práctica para la ejecución diaria',
                    'p_daily_body' => 'Crear hábitos consistentes es el secreto del éxito. Siga nuestra lista de tareas diarias para maximizar su eficiencia y automatizar el flujo de trabajo.',
                    'p_advanced_title' => 'Pautas avanzadas de optimización',
                    'p_advanced_body' => 'La optimización no es un evento único, sino un proceso de mejora continua basado en datos reales y análisis semánticos precisos.',
                    'p_future_title' => 'Asegurando su estrategia para el futuro',
                    'p_future_body' => 'Manténgase a la vanguardia adaptándose rápidamente a las nuevas tendencias del mercado y utilizando herramientas de última generación.',
                    'takeaways' => array(
                        'El análisis constante permite identificar áreas de mejora inmediata.',
                        'La implementación estructurada garantiza la escalabilidad a largo plazo.',
                        'Adaptar la estrategia al público objetivo mejora significativamente la conversión.'
                    ),
                    'faqs' => array(
                        array(
                            'q' => '¿Cómo empezar con ' . $keyword_cased . ' de forma efectiva?',
                            'a' => 'Se recomienda comenzar con pasos pequeños, analizar las métricas iniciales y luego escalar basándose en resultados comprobados.'
                        ),
                        array(
                            'q' => '¿Con qué frecuencia se deben auditar las estrategias?',
                            'a' => 'Recomendamos realizar auditorías trimestrales para mantenerse perfectamente alineado con las tendencias del mercado.'
                        )
                    ),
                    'creative_titles' => array(
                        "Guía Completa de " . $keyword_cased . " para el Éxito",
                        "El Arte de Dominar " . $keyword_cased . " como un Profesional",
                        "Estrategias Innovadoras para Potenciar " . $keyword_cased
                    ),
                    'p1' => "Si alguna vez te has preguntado cómo dominar <strong>" . esc_html($keyword_cased) . "</strong>, estás en el lugar correcto. Los mejores resultados se logran con dedicación.",
                    'p2' => "Para construir una base sólida para <strong>" . esc_html($keyword_cased) . "</strong>, se deben alinear las estructuras del contenido con los problemas reales del usuario.",
                    'p3' => "En resumen, el éxito con <strong>" . esc_html($keyword_cased) . "</strong> requiere constancia y análisis detallado."
                ),
                'French' => array(
                    'key_takeaways' => 'Points Clés à Retenir',
                    'faq_title' => 'Questions Fréquemment Posées',
                    'faq_header_prefix' => 'Questions fréquentes sur ' . $keyword_cased,
                    'cta_header' => 'Prêt à maîtriser ' . $keyword_cased . ' ?',
                    'cta_body' => 'Contactez nos experts dès aujourd\'hui pour booster vos résultats.',
                    'cta_button' => 'Commencer Maintenant',
                    'p_matters_title' => 'Pourquoi ' . $keyword_cased . ' est crucial aujourd\'hui',
                    'p_matters_body' => 'Dans notre environnement moderne, comprendre les concepts clés de ' . $keyword_cased . ' est essentiel pour se démarquer et maximiser son impact.',
                    'p_pillars_title' => 'Piliars fondamentaux et meilleures pratiques',
                    'p_pillars_body' => 'Une exécution méthodique et un suivi précis des indicateurs clés de performance garantissent des résultats fiables à long terme.',
                    'p_daily_title' => 'Cadres pratiques pour l\'exécution quotidienne',
                    'p_daily_body' => 'Intégrez ces étapes simples dans votre routine pour créer une dynamique de croissance régulière et structurée.',
                    'p_advanced_title' => 'Directives d\'optimisation avancées',
                    'p_advanced_body' => 'L\'optimisation est un processus continu qui requiert une attention particulière aux détails sémantiques et techniques.',
                    'p_future_title' => 'Pérenniser votre stratégie pour l\'avenir',
                    'p_future_body' => 'Anticipez les évolutions futures en restant à l\'écoute des innovations et en adaptant vos méthodes en continu.',
                    'takeaways' => array(
                        'Une approche structurée permet de maximiser l\'efficacité opérationnelle.',
                        'Le suivi régulier des données est la clé d\'une prise de décision éclairée.',
                        'L\'innovation continue assure une compétitivité durable.'
                    ),
                    'faqs' => array(
                        array(
                            'q' => 'Quelle est l\'importance de ' . $keyword_cased . ' ?',
                            'a' => 'Elle permet d\'établir une base solide pour optimiser vos processus et obtenir de meilleures performances.'
                        ),
                        array(
                            'q' => 'À quelle fréquence faut-il auditer son plan ?',
                            'a' => 'Une évaluation trimestrielle est fortement recommandée pour s\'adapter aux changements.'
                        )
                    ),
                    'creative_titles' => array(
                        "Le Guide Complet sur " . $keyword_cased . " pour Réussir",
                        "Comment Maîtriser " . $keyword_cased . " Facilement",
                        "Les Secrets de " . $keyword_cased . " Révélés par des Experts"
                    ),
                    'p1' => "Si vous vous demandez comment optimiser <strong>" . esc_html($keyword_cased) . "</strong>, vous êtes au bon endroit. Les stratégies modernes reposent sur la précision.",
                    'p2' => "Pour de meilleurs résultats avec <strong>" . esc_html($keyword_cased) . "</strong>, concentrez-vous sur l'apport de valeur immédiat.",
                    'p3' => "En conclusion, maîtriser <strong>" . esc_html($keyword_cased) . "</strong> est un processus continu d'apprentissage."
                ),
                'German' => array(
                    'key_takeaways' => 'Wichtige Erkenntnisse',
                    'faq_title' => 'Häufig Gestellte Fragen',
                    'faq_header_prefix' => 'Häufig gestellte Fragen zu ' . $keyword_cased,
                    'cta_header' => 'Bereit, ' . $keyword_cased . ' zu meistern?',
                    'cta_body' => 'Kontaktieren Sie noch heute unsere Experten und heben Sie Ihren Erfolg auf die nächste Stufe.',
                    'cta_button' => 'Jetzt Starten',
                    'p_matters_title' => 'Warum ' . $keyword_cased . ' heute so wichtig ist',
                    'p_matters_body' => 'In der heutigen schnelllebigen Welt ist das tiefe Verständnis von ' . $keyword_cased . ' entscheidend, um wettbewerbsfähig zu bleiben und langfristiges Wachstum zu sichern.',
                    'p_pillars_title' => 'Grundpfeiler und bewährte Praktiken',
                    'p_pillars_body' => 'Die Kombination aus präziser Planung, kontinuierlichem Testen und datenbasierten Anpassungen führt zu herausragenden Ergebnissen.',
                    'p_daily_title' => 'Praktische Leitfäden für den täglichen Erfolg',
                    'p_daily_body' => 'Durch die Integration einfacher, wiederholbarer Schritte in Ihre tägliche Routine bauen Sie eine nachhaltige Erfolgsdynamik auf.',
                    'p_advanced_title' => 'Fortgeschrittene Optimierungsrichtlinien',
                    'p_advanced_body' => 'Optimierung ist keine einmalige Aufgabe, sondern un fortlaufender Prozess zur Verbesserung von Relevanz und Qualität.',
                    'p_future_title' => 'Zukunftssicherung Ihrer Strategie',
                    'p_future_body' => 'Bleiben Sie agil und passen Sie Ihre Methoden flexibel an Marktveränderungen und neue technologische Trends an.',
                    'takeaways' => array(
                        'Eine strukturierte Umsetzung spart Zeit und erhöht die Effizienz.',
                        'Regelmäßige Datenanalysen sind unerlässlich für den langfristigen Erfolg.',
                        'Flexibilität bei Marktveränderungen sichert die Wettbewerbsfähigkeit.'
                    ),
                    'faqs' => array(
                        array(
                            'q' => 'Wie beginne ich am besten mit ' . $keyword_cased . ' ?',
                            'a' => 'Starten Sie mit klaren Zwischenzielen, messen Sie Ihren Fortschritt und passen Sie Ihre Strategie schrittweise an.'
                        ),
                        array(
                            'q' => 'Wie oft sollten Audits durchgeführt werden?',
                            'a' => 'Wir empfehlen vierteljährliche Audits, um stets perfekt auf Algorithmus-Updates abgestimmt zu sein.'
                        )
                    ),
                    'creative_titles' => array(
                        "Der ultimative Leitfaden für " . $keyword_cased . " zum Erfolg",
                        "Erfolgsstrategien: Wie Sie " . $keyword_cased . " meistern",
                        "Praxisnahe Tipps zur perfekten Optimierung von " . $keyword_cased
                    ),
                    'p1' => "Wenn Sie sich fragen, wie Sie <strong>" . esc_html($keyword_cased) . "</strong> meistern können, sind Sie hier richtig. Moderne Methoden basieren auf Präzision.",
                    'p2' => "Eine erfolgreiche Strategie für <strong>" . esc_html($keyword_cased) . "</strong> erfordert kontinuierliches Monitoring.",
                    'p3' => "Zusammenfassend lässt sich sagen, dass <strong>" . esc_html($keyword_cased) . "</strong> langfristige Vorteile bringt."
                ),
                'English' => array(
                    'key_takeaways' => 'Key Takeaways',
                    'faq_title' => 'Frequently Asked Questions',
                    'faq_header_prefix' => 'Frequently Asked Questions on ' . $keyword_cased,
                    'cta_header' => 'Ready to master ' . $keyword_cased . '?',
                    'cta_body' => 'Stop struggling and start driving high-converting organic search visibility today.',
                    'cta_button' => 'Contact Our Experts',
                    'p_matters_title' => 'Why ' . $keyword_cased . ' Matters in the Modern Era',
                    'p_matters_body' => 'In today\'s fast-paced digital ecosystem, the context surrounding ' . $keyword_cased . ' is evolving more rapidly than ever before. With changes in technology, user expectations, and modern lifestyle standards, staying ahead of the curve requires an active commitment to learning. By understanding the core drivers behind these shifts, you can build strategies that are not only effective today but remain highly resilient for years to come.',
                    'p_pillars_title' => 'Core Pillars and Best Practices',
                    'p_pillars_body' => 'To master this topic, one must prioritize strategic intent mapping, semantic schema integration, and contextual architecture that guides the reader naturally.',
                    'p_daily_title' => 'Practical Frameworks for Daily Execution',
                    'p_daily_body' => 'Implementing a successful approach doesn\'t have to be overwhelming. By breaking your daily actions down into structured, repeatable habits, you build compounding momentum. Start by setting aside dedicated time for analysis, testing minor adjustments, and carefully tracking your results. Over time, these small optimizations accumulate into massive, transformative breakthroughs that elevate your entire workflow.',
                    'p_advanced_title' => 'Advanced Optimization Guidelines',
                    'p_advanced_body' => 'Success in modern content marketing isn\'t just about output volume; it\'s about context relevance and structured page delivery.',
                    'p_future_title' => 'Future-Proofing Your Strategy',
                    'p_future_body' => 'Ultimately, a successful content campaign is a living ecosystem that requires constant evaluation, testing, and adjustment. By remaining agile, staying dedicated to content excellence, and utilizing state-of-the-art schema configurations, you can confidently navigate any algorithm changes.',
                    'takeaways' => array(
                        'Align content depth directly with what searchers are looking for.',
                        'Utilize structured data to provide clear contextual search signals.',
                        'Create a clear mesh of internal and external reference paths.'
                    ),
                    'faqs' => array(
                        array(
                            'q' => 'How frequently should ' . $keyword_cased . ' strategies be audited?',
                            'a' => 'We highly recommend auditing your settings and target keywords quarterly to stay perfectly aligned with search engine updates.'
                        ),
                        array(
                            'q' => 'Can this strategy be applied across multiple content formats?',
                            'a' => 'Absolutely. Whether you are crafting blog posts, service landing pages, or product catalogs, integrating these principles improves indexing and readability.'
                        )
                    ),
                    'creative_titles' => array(
                        "Sizzle & Success: The Ultimate Masterclass in " . $keyword_cased,
                        "Beyond the Basics: Actionable Strategies to Dominate " . $keyword_cased,
                        "The Modern Blueprint: How to Achieve Outstanding Results in " . $keyword_cased,
                        "Unlocking Potential: A Professional Guide to " . $keyword_cased
                    ),
                    'p1' => "If you have ever wondered how the top 1% of creators approach <strong>" . esc_html($keyword_cased) . "</strong>, you are in the right place. Today, successful strategies are built upon a mixture of semantic accuracy.",
                    'p2' => "To build a robust foundation for <strong>" . esc_html($keyword_cased) . "</strong>, practitioners should dedicate their efforts to strategic baseline mapping.",
                    'p3' => "Ultimately, mastering <strong>" . esc_html($keyword_cased) . "</strong> is a journey of continuous iteration."
                )
            );

            $current_lang = isset($lang_data[$lang]) ? $lang : 'English';
            $data = $lang_data[$current_lang];

            $creative_list = $data['creative_titles'];
            $post_title = $creative_list[abs(crc32($keyword)) % count($creative_list)];

            // Parse keyword position from prompt
            $keyword_position = 'beginning';
            if (strpos($user_prompt, 'at the very beginning of the title') !== false) {
                $keyword_position = 'beginning';
            } elseif (strpos($user_prompt, 'in the middle of the title') !== false) {
                $keyword_position = 'middle';
            } elseif (strpos($user_prompt, 'at the very end of the title') !== false) {
                $keyword_position = 'end';
            } elseif (strpos($user_prompt, 'naturally anywhere in the title') !== false) {
                $keyword_position = 'ai_choose';
            }

            // Format post title according to the chosen keyword position
            if ($keyword_position === 'beginning') {
                $clean_suffix = preg_replace('/' . preg_quote($keyword_cased, '/') . '/i', '', $post_title);
                $clean_suffix = trim(preg_replace('/:\s*|,\s*|-\s*/', ' ', $clean_suffix));
                $clean_suffix = preg_replace('/^(in|to|for|of|on|with|about|behind|from|by|at|and|or|the|a|an)\s+/i', '', $clean_suffix);
                $clean_suffix = preg_replace('/\s+(in|to|for|of|on|with|about|behind|from|by|at|and|or|the|a|an)$/i', '', $clean_suffix);
                $clean_suffix = trim($clean_suffix);
                $clean_suffix = preg_replace('/\s+/', ' ', $clean_suffix);
                $post_title = $keyword_cased . ": " . $clean_suffix;
            } elseif ($keyword_position === 'end') {
                $clean_prefix = preg_replace('/' . preg_quote($keyword_cased, '/') . '/i', '', $post_title);
                $clean_prefix = trim(preg_replace('/:\s*|,\s*|-\s*/', ' ', $clean_prefix));
                $clean_prefix = preg_replace('/^(in|to|for|of|on|with|about|behind|from|by|at|and|or|the|a|an)\s+/i', '', $clean_prefix);
                $clean_prefix = preg_replace('/\s+(in|to|for|of|on|with|about|behind|from|by|at|and|or|the|a|an)$/i', '', $clean_prefix);
                $clean_prefix = trim($clean_prefix);
                $clean_prefix = preg_replace('/\s+/', ' ', $clean_prefix);
                $post_title = $clean_prefix . ": " . $keyword_cased;
            } elseif ($keyword_position === 'middle') {
                $clean_title = preg_replace('/' . preg_quote($keyword_cased, '/') . '/i', '', $post_title);
                $clean_title = trim(preg_replace('/:\s*|,\s*|-\s*/', ' ', $clean_title));
                $clean_title = preg_replace('/^(in|to|for|of|on|with|about|behind|from|by|at|and|or|the|a|an)\s+/i', '', $clean_title);
                $clean_title = preg_replace('/\s+(in|to|for|of|on|with|about|behind|from|by|at|and|or|the|a|an)$/i', '', $clean_title);
                $clean_title = trim($clean_title);
                $words = explode(' ', $clean_title);
                $mid = ceil(count($words) / 2);
                $prefix_words = array_slice($words, 0, $mid);
                $suffix_words = array_slice($words, $mid);
                $post_title = implode(' ', $prefix_words) . " " . $keyword_cased . " " . implode(' ', $suffix_words);
            }

            // Detect if the user wants FAQs, Takeaways, or CTA from the prompt instructions
            $has_faq = (strpos($user_prompt, 'Do NOT generate or include any FAQ') === false);
            $has_takeaways = (strpos($user_prompt, 'Do NOT include any \'Key Takeaways\'') === false);
            $has_cta = (strpos($user_prompt, 'Do NOT generate or include any Call-to-Action') === false);

            // Construct CTA HTML
            $cta_html = "";
            if ($has_cta) {
                $cta_html = "
<div class='dominopost-cta-banner' style='background: linear-gradient(135deg, #7c3aed 0%, #4f46e5 100%); color: #ffffff; padding: 25px; border-radius: 12px; margin: 30px 0; text-align: center; box-shadow: 0 10px 25px -5px rgba(99, 102, 241, 0.4); font-family: sans-serif;'>
    <h3 style='color: #ffffff; margin-top: 0; font-size: 20px; font-weight: 700; letter-spacing: -0.5px; margin-bottom: 8px;'>" . esc_html($data['cta_header']) . "</h3>
    <p style='color: #e0e7ff; font-size: 14px; line-height: 1.6; margin: 0 0 20px 0;'>" . esc_html($data['cta_body']) . "</p>
    <a href='#' style='display: inline-block; background-color: #ffffff; color: #4f46e5; font-weight: 700; font-size: 13px; padding: 12px 24px; border-radius: 8px; text-decoration: none; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); border: 2px solid #ffffff;'>
        " . esc_html($data['cta_button']) . " &rarr;
    </a>
</div>
";
            }

            // Construct Takeaways HTML
            $takeaways_html = "";
            if ($has_takeaways) {
                $takeaways_html = "
<div class='dominopost-takeaways' style='border: 1px solid #7c3aed; padding: 15px; border-radius: 8px; margin: 20px 0; background: #faf5ff; font-family: inherit;'>
    <h3 style='margin-top:0; color: #7c3aed;'>" . esc_html($data['key_takeaways']) . "</h3>
    <ul>";
                foreach ($data['takeaways'] as $item) {
                    $takeaways_html .= "\n        <li>" . esc_html($item) . "</li>";
                }
                $takeaways_html .= "
    </ul>
</div>
";
            }

            // Build article content
            $article_content = "
<h1>" . esc_html($post_title) . "</h1>
<p>" . $data['p1'] . "</p>

" . $takeaways_html . "

<h2 id='intro'>" . esc_html($data['p_matters_title']) . "</h2>
<p>" . $data['p_matters_body'] . "</p>

" . $cta_html . "

<h2 id='pillars'>" . esc_html($data['p_pillars_title']) . "</h2>
<p>" . $data['p_pillars_body'] . "</p>

<h2>" . esc_html($data['p_daily_title']) . "</h2>
<p>" . $data['p_daily_body'] . "</p>

<h2 id='optimization'>" . esc_html($data['p_advanced_title']) . "</h2>
<p>" . $data['p_advanced_body'] . "</p>
<p>" . $data['p2'] . "</p>

<h2>" . esc_html($data['p_future_title']) . "</h2>
<p>" . $data['p_future_body'] . "</p>
<p>" . $data['p3'] . "</p>
";

            if ($has_faq) {
                $general_options = get_option('dominopost_general_options', array());
                $faq_style = isset($general_options['faq_style']) ? $general_options['faq_style'] : 'modern';

                $article_content .= "
<h2 id='faqs'>" . esc_html($data['faq_header_prefix']) . "</h2>
<div class='dp-faq-block dp-faq-style-" . esc_attr($faq_style) . "' itemscope itemtype='https://schema.org/FAQPage'>";
                foreach ($data['faqs'] as $faq) {
                    $article_content .= "
    <div class='dp-faq-item' itemscope itemprop='mainEntity' itemtype='https://schema.org/Question'>
        <h3 class='dp-faq-question' itemprop='name'>" . esc_html($faq['q']) . " <span class='dashicons dashicons-arrow-down-alt2'></span></h3>
        <div class='dp-faq-answer' itemscope itemprop='acceptedAnswer' itemtype='https://schema.org/Answer'>
            <p itemprop='text'>" . esc_html($faq['a']) . "</p>
        </div>
    </div>";
                }
                $article_content .= "
</div>
";
            }

            $response_body = json_encode(array(
                'choices' => array(
                    array(
                        'message' => array(
                            'role' => 'assistant',
                            'content' => $article_content
                        )
                    )
                )
            ));

            return array(
                'headers' => array(
                    'Content-Type' => 'application/json'
                ),
                'body' => $response_body,
                'response' => array(
                    'code' => 200,
                    'message' => 'OK'
                ),
                'cookies' => array(),
                'filename' => null
            );
        }

        return $preempt;
    }

    private function detect_keyword_language($keyword)
    {
        $keyword = trim(strtolower($keyword));
        
        // Bengali script check
        if (preg_match('/[\x{0980}-\x{09FF}]/u', $keyword)) {
            return 'Bengali';
        }
        // Hindi/Devanagari check
        if (preg_match('/[\x{0900}-\x{097F}]/u', $keyword)) {
            return 'Hindi';
        }
        // Arabic check
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $keyword)) {
            return 'Arabic';
        }
        // Cyrillic check
        if (preg_match('/[\x{0400}-\x{04FF}]/u', $keyword)) {
            return 'Russian';
        }
        // Common Spanish words
        if (preg_match('/\b(como|para|con|este|del|los|las|una|muy)\b/i', $keyword) || preg_match('/[ñíóáú¿¡]/u', $keyword)) {
            return 'Spanish';
        }
        // Common French words
        if (preg_match('/\b(pour|avec|dans|sur|des|les|une|est|sont)\b/i', $keyword) || preg_match('/[éèàùçâêîôûëïü]/u', $keyword)) {
            return 'French';
        }
        // Common German words
        if (preg_match('/\b(und|der|die|das|mit|für|von|ist|sind|eine)\b/i', $keyword) || preg_match('/[äöüß]/u', $keyword)) {
            return 'German';
        }
        
        return 'English';
    }

    /**
     * Check if the current user has an active Pro license.
     */
    private function is_pro()
    {
        if (!defined('DOMINOPOST_PRO_VERSION')) {
            return false;
        }
        if (function_exists('dp_fs')) {
            return dp_fs()->can_use_premium_code();
        }
        return true;
    }
}
