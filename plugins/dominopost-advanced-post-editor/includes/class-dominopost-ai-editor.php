<?php

class DominoPost_AI_Editor {

    public function __construct() {
        // Hooks for AJAX
        add_action('wp_ajax_dominopost_editor_auto_internal_link', array($this, 'ajax_internal_link'));
        add_action('wp_ajax_dominopost_editor_smart_external_link', array($this, 'ajax_external_link'));
        add_action('wp_ajax_dominopost_editor_ai_rewrite', array($this, 'ajax_rewrite'));
        add_action('wp_ajax_dominopost_editor_generate_faq', array($this, 'ajax_faq'));
        add_action('wp_ajax_dominopost_editor_grammar_fix', array($this, 'ajax_grammar_fix'));
        add_action('wp_ajax_dominopost_editor_seo_keyword', array($this, 'ajax_seo_keyword'));
    }

    public function ajax_internal_link() { $this->handle_ai_task('internal_link'); }
    public function ajax_external_link() { $this->handle_ai_task('external_link'); }
    public function ajax_rewrite() { $this->handle_ai_task('rewrite'); }
    public function ajax_faq() { $this->handle_ai_task('faq'); }
    public function ajax_grammar_fix() { $this->handle_ai_task('grammar_fix'); }
    public function ajax_seo_keyword() { $this->handle_ai_task('seo_keyword'); }

    private function handle_ai_task($task) {
        if (!defined('DOMINOPOST_PRO_VERSION')) {
            wp_send_json_error('This is a PRO feature. Please activate DominoPost PRO to use it.');
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'dominopost_ai_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $content = isset($_POST['content']) ? wp_unslash($_POST['content']) : '';
        $options = get_option('dominopost_ai_options');
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';

        if (empty($api_key)) wp_send_json_error('API Key Missing in DominoPost Settings');
        if (empty($content)) wp_send_json_error('Content is empty');

        $prompt = "";
        switch($task) {
            case 'internal_link':
                $link_count = isset($_POST['link_count']) ? (int)$_POST['link_count'] : 3;
                $internal_links = $this->get_internal_links_context();
                $prompt = "Task: Review the provided HTML content and naturally insert {$link_count} Internal Links from this list of sites posts:\n{$internal_links}\n\nContent:\n{$content}\n\nRules:\n1. Insert natural <a> tags with class='dp-new-link'.\n2. DISTRIBUTE LINKS: Ensure links are scattered naturally throughout the entire article. DO NOT put more than 1 link in the same paragraph.\n3. Return ONLY the updated HTML. No conversational text.\n4. Keep the exact HTML structure.";
                break;
            case 'external_link':
                $target_url = isset($_POST['target_url']) ? esc_url_raw($_POST['target_url']) : '';
                $prompt = "Task: Find the single most relevant phrase or sentence in this HTML content where the following External Link fits perfectly: {$target_url}\n\nContent:\n{$content}\n\nRules:\n1. Insert the link naturally using an <a> tag with class='dp-new-link'.\n2. Return ONLY the updated HTML. No conversational text.\n3. Output pure HTML.";
                break;
            case 'rewrite':
                $tone = isset($_POST['tone']) ? sanitize_text_field($_POST['tone']) : 'professional';
                $custom_prompt = isset($_POST['custom_prompt']) ? sanitize_textarea_field($_POST['custom_prompt']) : '';
                $prompt = "Task: Rewrite the following text to be {$tone}.\n";
                if (!empty($custom_prompt)) $prompt .= "Custom Instructions: {$custom_prompt}\n";
                $prompt .= "\nTone guide:\n- Professional: authoritative, clear, objective.\n- Friendly: warm, personal, using 'you' and 'we'.\n- Concise: short, direct, no fluff.\n- Creative: engaging, descriptive, unique.\n\nRules:\n1. Maintain the original meaning.\n2. Return ONLY the rewritten text. No conversational markers.\n3. If the input is HTML, maintain the HTML structure.\n\nText:\n{$content}";
                break;
            case 'faq':
                $general_options = get_option('dominopost_general_options', array());
                $faq_style = isset($general_options['faq_style']) ? $general_options['faq_style'] : 'modern';
                $faq_count = isset($_POST['faq_count']) ? (int)$_POST['faq_count'] : 4;
                $prompt = "Task: Analyze the content and generate exactly {$faq_count} Frequently Asked Questions (FAQ) relevant to your article.\n\nRules:\n1. Wrap each FAQ in this EXACT HTML structure:\n<div class='dp-faq-block dp-faq-style-{$faq_style}'>\n  <div class='dp-faq-item'>\n    <div class='dp-faq-question'>QUESTION TEXT <span class='dashicons dashicons-arrow-down-alt2'></span></div>\n    <div class='dp-faq-answer'>ANSWER TEXT</div>\n  </div>\n</div>\n2. ALSO generate a <script type='application/ld+json'> script for the FAQPage schema containing the same questions and answers.\n3. Return BOTH the HTML and the Script tag together.\n4. Output ONLY the resulting code. No conversational text.\n\nArticle Content:\n" . wp_strip_all_tags($content);
                break;
            case 'grammar_fix':
                $fix_type = isset($_POST['fix_type']) ? sanitize_text_field($_POST['fix_type']) : 'all';
                $prompt = "Task: Analyze and fix the following text based on the requirement: {$fix_type}.\n\nRequirements for '{$fix_type}':\n";
                if ($fix_type === 'spelling') $prompt .= "- Fix ONLY spelling mistakes. Keep grammar and style as is.\n";
                if ($fix_type === 'grammar') $prompt .= "- Fix grammar, punctuation, and syntax while keeping the tone.\n";
                if ($fix_type === 'improved') $prompt .= "- Improve sentence structure, clarity, and flow while fixing all errors.\n";
                if ($fix_type === 'all') $prompt .= "- Fix spelling, grammar, and improve the overall flow of the text.\n";
                
                $prompt .= "\nRules:\n";
                $prompt .= "1. Return a JSON object with two fields:\n";
                $prompt .= "   - 'fixed_content': The corrected content.\n";
                $prompt .= "   - 'changes': An array of strings describing exactly what was fixed (e.g. ['Corrected spelling of...', 'Improved flow in...']). Keep these descriptions short and clear.\n";
                $prompt .= "2. Maintain all HTML tags and attributes perfectly in 'fixed_content'.\n";
                $prompt .= "3. Output ONLY the JSON object. No other text.\n\nContent:\n{$content}";
                break;
            case 'seo_keyword':
                $primary_keyword = isset($_POST['primary_keyword']) ? sanitize_text_field($_POST['primary_keyword']) : '';
                $secondary_keywords = isset($_POST['secondary_keywords']) ? sanitize_text_field($_POST['secondary_keywords']) : '';
                $frequency = isset($_POST['frequency']) ? (int)$_POST['frequency'] : 3;
                
                $prompt = "Task: Optimize the following HTML content for a Primary Focus Keyword and optional Secondary Keywords (Keyword Clustering).\n\n" .
                          "Primary Focus Keyword: '{$primary_keyword}'\n" .
                          "Secondary Keywords: '{$secondary_keywords}'\n" .
                          "Desired Frequency of Primary Keyword: exactly {$frequency} times.\n\n" .
                          "Rules:\n" .
                          "1. Naturally integrate the Primary Focus Keyword ('{$primary_keyword}') into the text exactly {$frequency} times. Spread them naturally (e.g. in headings, body paragraphs).\n" .
                          "2. Distribute the Secondary Keywords ('{$secondary_keywords}') throughout the content naturally where relevant.\n" .
                          "3. Do NOT break the existing HTML tags, attributes, or links. Keep the content flow, tone, and format intact.\n" .
                          "4. Return ONLY the updated HTML content. No introductory, explanatory, or concluding text.\n\n" .
                          "HTML Content:\n{$content}";
                break;
        }

        try {
            $updated_content = $this->call_ai($prompt, $options);
            
            // Strip markdown wraps if present
            $updated_content = preg_replace('/^```(?:html|json|text)?\s*/i', '', $updated_content);
            $updated_content = preg_replace('/```$/', '', $updated_content);
            $updated_content = trim($updated_content);

            // If grammar_fix, we expect JSON. Let's try to parse it.
            if ($task === 'grammar_fix') {
                $json_data = json_decode($updated_content, true);
                if ($json_data && isset($json_data['fixed_content'])) {
                    wp_send_json_success($json_data);
                }
            }

            wp_send_json_success($updated_content);
        } catch (Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    private function call_ai($prompt, $options) {
        $api_url = isset($options['api_url']) && !empty($options['api_url']) ? $options['api_url'] : 'https://api.openai.com/v1/chat/completions';
        $model = isset($options['model']) && !empty($options['model']) ? $options['model'] : 'gpt-3.5-turbo';
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';

        $body = array(
            'model' => $model,
            'messages' => array(
                array('role' => 'system', 'content' => 'You are an expert WordPress editor. Return ONLY pure results.'),
                array('role' => 'user', 'content' => $prompt)
            ),
            'temperature' => 0.3
        );

        $headers = array('Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key);
        if (strpos($api_url, 'openrouter.ai') !== false) {
            $headers['HTTP-Referer'] = home_url();
            $headers['X-Title']      = 'DominoPost';
        }

        // Increase PHP execution time limit for slow AI responses
        if (function_exists('set_time_limit')) {
            set_time_limit(300);
        }

        $args = array(
            'body' => json_encode($body),
            'headers' => $headers,
            'timeout' => 300,
            'method' => 'POST'
        );

        $response = wp_remote_post($api_url, $args);
        if (is_wp_error($response)) throw new Exception($response->get_error_message());
        
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (isset($data['error'])) throw new Exception($data['error']['message']);
        
        return $data['choices'][0]['message']['content'];
    }

    private function get_internal_links_context() {
        $posts = get_posts(array('post_type' => 'post', 'posts_per_page' => 50, 'post_status' => 'publish'));
        $links_text = "";
        foreach ($posts as $p) {
            $links_text .= "- Title: " . $p->post_title . " (URL: " . get_permalink($p->ID) . ")\n";
        }
        return $links_text;
    }
}
