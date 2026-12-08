<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class DominoPost_AI_Media_Button
{
    public function __construct()
    {
        add_action('media_buttons', array($this, 'add_ai_button'), 20);
        add_action('admin_footer', array($this, 'add_ai_modal_html'));
        add_action('admin_footer', array($this, 'add_cta_modal_html'));
        add_action('admin_footer', array($this, 'add_editor_enhanced_modals_html'));
        add_action('wp_ajax_dominopost_media_ai_generate', array($this, 'ajax_generate_content'));
        add_action('wp_ajax_dominopost_fetch_keyword_suggestions', array($this, 'ajax_fetch_keywords'));
    }

    public function add_ai_button($editor_id)
    {
        $options = get_option('dominopost_ai_options');
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';

        // Render Generate with AI if API Key is set
        if (!empty($api_key)) {
            ?>
            <button id="dp-ai-generate-btn" type="button" class="button dp-ai-trigger-btn">
                <svg class="dp-ai-icon-spin-hover" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                <span><?php esc_html_e('Generate with AI', 'dominopost-advanced-post-editor'); ?></span>
            </button>
            <?php
        }
        $is_pro = defined('DOMINOPOST_PRO_VERSION') && (!function_exists('dp_fs') || dp_fs()->can_use_premium_code());
        ?>
        <!-- Render DominoPost Tools Button next to them with floating command menu -->
        <div class="dp-wizard-btn-wrapper" style="display: inline-block; position: relative;">
            <button id="dp-wizard-trigger-btn" type="button" class="button dp-wizard-trigger-btn">
                <svg class="dp-wizard-icon-hover" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.6 9.4-4-4L6 17v4h4L21.6 9.4Z"/><path d="m14 8 2 2"/><path d="M9 3v2M5 5v.01M3 9h2M12 2v2M19 14v2M21 18h-2M15 21v-2"/></svg>
                <span><?php esc_html_e('DominoPost Tools', 'dominopost-advanced-post-editor'); ?></span>
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="opacity: 0.85;"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>
            <div id="dp-wizard-menu-container" class="dp-floating-menu" style="position: fixed; z-index: 999999; display: none;">
                <div class="dp-wizard-menu-header">
                    <span style="font-size: 12px; font-weight: 800; color: #0f172a; letter-spacing: -0.1px;">DominoPost Toolkit</span>
                    <span style="font-size: 10px; font-weight: 700; color: <?php echo $is_pro ? '#059669' : '#7c3aed'; ?>; background: <?php echo $is_pro ? '#d1fae5' : '#ede9fe'; ?>; padding: 2px 8px; border-radius: 9999px;">
                        <?php echo $is_pro ? esc_html__('PRO Active', 'dominopost-advanced-post-editor') : esc_html__('Quick Tools', 'dominopost-advanced-post-editor'); ?>
                    </span>
                </div>

                <div class="dp-wizard-menu-section"><?php esc_html_e('Insert &amp; Formatting', 'dominopost-advanced-post-editor'); ?></div>
                <ul class="dp-menu-list">
                    <li class="dp-menu-item" data-action="table">
                        <span class="dp-menu-item-main">
                            <span class="dp-menu-item-icon" style="background: #eff6ff; color: #2563eb;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3h18v18H3zM3 9h18M3 15h18M9 3v18M15 3v18"/></svg>
                            </span>
                            <span class="dp-menu-item-label">Insert Styled Table</span>
                        </span>
                    </li>
                    <li class="dp-menu-item" data-action="cta">
                        <span class="dp-menu-item-main">
                            <span class="dp-menu-item-icon" style="background: #ecfdf5; color: #059669;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="10" rx="2"/><polyline points="10 9.5 14.5 12 10 14.5" fill="currentColor" stroke="none"/></svg>
                            </span>
                            <span class="dp-menu-item-label">Insert CTA Button</span>
                        </span>
                    </li>
                    <li class="dp-menu-item" data-action="generate_image">
                        <span class="dp-menu-item-main">
                            <span class="dp-menu-item-icon" style="background: #fdf4ff; color: #c026d3;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                            </span>
                            <span class="dp-menu-item-label">Generate Image</span>
                        </span>
                    </li>
                </ul>

                <div class="dp-wizard-menu-section" style="border-top: 1px solid #f1f5f9; padding-top: 10px;"><?php esc_html_e('AI Optimization &amp; Polish', 'dominopost-advanced-post-editor'); ?></div>
                <ul class="dp-menu-list">
                    <li class="dp-menu-item" data-action="internal_link">
                        <span class="dp-menu-item-main">
                            <span class="dp-menu-item-icon" style="background: #f5f3ff; color: #7c3aed;">🔗</span>
                            <span class="dp-menu-item-label">AI Smart Internal Link</span>
                        </span>
                        <?php if (!$is_pro) : ?><span class="dp-menu-pro-pill">PRO</span><?php endif; ?>
                    </li>
                    <li class="dp-menu-item" data-action="external_link">
                        <span class="dp-menu-item-main">
                            <span class="dp-menu-item-icon" style="background: #ecfeff; color: #0891b2;">🌐</span>
                            <span class="dp-menu-item-label">AI Smart External Link</span>
                        </span>
                        <?php if (!$is_pro) : ?><span class="dp-menu-pro-pill">PRO</span><?php endif; ?>
                    </li>
                    <li class="dp-menu-item" data-action="rewrite">
                        <span class="dp-menu-item-main">
                            <span class="dp-menu-item-icon" style="background: #fffbeb; color: #d97706;">✨</span>
                            <span class="dp-menu-item-label">AI Smart Rewrite</span>
                        </span>
                        <?php if (!$is_pro) : ?><span class="dp-menu-pro-pill">PRO</span><?php endif; ?>
                    </li>
                    <li class="dp-menu-item" data-action="faq">
                        <span class="dp-menu-item-main">
                            <span class="dp-menu-item-icon" style="background: #fef2f2; color: #dc2626;">❓</span>
                            <span class="dp-menu-item-label">AI FAQ Schema</span>
                        </span>
                        <?php if (!$is_pro) : ?><span class="dp-menu-pro-pill">PRO</span><?php endif; ?>
                    </li>
                    <li class="dp-menu-item" data-action="grammar">
                        <span class="dp-menu-item-main">
                            <span class="dp-menu-item-icon" style="background: #f0fdfa; color: #0d9488;">🔩</span>
                            <span class="dp-menu-item-label">1-Click AI Grammar Fixer</span>
                        </span>
                        <?php if (!$is_pro) : ?><span class="dp-menu-pro-pill">PRO</span><?php endif; ?>
                    </li>
                    <li class="dp-menu-item" data-action="seo_keyword">
                        <span class="dp-menu-item-main">
                            <span class="dp-menu-item-icon" style="background: #ecfdf5; color: #059669;">🔑</span>
                            <span class="dp-menu-item-label">Focus Keyword Optimization</span>
                        </span>
                        <?php if (!$is_pro) : ?><span class="dp-menu-pro-pill">PRO</span><?php endif; ?>
                    </li>
                </ul>
            </div>
        </div>
        <?php
    }

    public function add_ai_modal_html()
    {
        $screen = get_current_screen();
        if (!$screen || !in_array($screen->base, array('post', 'page'))) {
            return;
        }

        $options = get_option('dominopost_ai_options');
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';
        if (empty($api_key)) {
            return;
        }

        $nonce = wp_create_nonce('dp_media_ai_nonce');
        $is_pro = defined('DOMINOPOST_PRO_VERSION') && (!function_exists('dp_fs') || dp_fs()->can_use_premium_code());
        ?>
        <div id="dp-ai-modal-overlay" class="dp-ai-modal-overlay" style="display: none;">
            <div class="dp-ai-modal-box">
                <!-- Header -->
                <div class="dp-ai-modal-header" style="background: linear-gradient(135deg, #7c3aed 0%, #4f46e5 100%); color: #fff; border-bottom: none;">
                    <div class="dp-ai-modal-title" style="color: #fff;">
                        <span class="dp-ai-modal-title-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                        </span>
                        <?php esc_html_e('Generate with AI', 'dominopost-advanced-post-editor'); ?>
                    </div>
                    <button type="button" class="dp-ai-modal-close" aria-label="<?php esc_attr_e('Close', 'dominopost-advanced-post-editor'); ?>">&times;</button>
                </div>

                <!-- Body -->
                <div class="dp-ai-modal-body">
                    <p class="dp-ai-modal-subtitle">
                        <?php esc_html_e('Enter a focus keyword and DominoPost AI will draft a complete, SEO-optimized article directly for your editor.', 'dominopost-advanced-post-editor'); ?>
                    </p>

                    <!-- Alert message container -->
                    <div id="dp-ai-modal-error" class="dp-ai-alert dp-ai-alert-danger" style="display: none;"></div>

                    <?php if (!$is_pro) : ?>
                        <div style="background: linear-gradient(135deg, #2b1872 0%, #4f46e5 100%); border-radius: 12px; padding: 14px 16px; color: #ffffff; margin-bottom: 18px; display: flex; align-items: flex-start; gap: 12px;">
                            <span style="background: rgba(253, 224, 71, 0.18); color: #fde047; border: 1px solid rgba(253, 224, 71, 0.45); font-size: 10px; font-weight: 800; padding: 2px 8px; border-radius: 9999px; flex-shrink: 0; margin-top: 2px;">50% OFF PRO</span>
                            <div style="font-size: 12.5px; line-height: 1.45;">
                                <strong><?php esc_html_e('Year Ending Sale:', 'dominopost-advanced-post-editor'); ?></strong>
                                <?php esc_html_e('Classic editor "Generate with AI" is a PRO toolkit feature. Upgrade to DominoPost PRO to generate and insert articles directly in this editor.', 'dominopost-advanced-post-editor'); ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Input Fields -->
                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Focus Keyword', 'dominopost-advanced-post-editor'); ?> <span class="dp-ai-required">*</span></label>
                        <input type="text" id="dp-ai-focus-keyword" class="dp-ai-input" placeholder="<?php esc_attr_e('e.g. Best WooCommerce plugins 2026', 'dominopost-advanced-post-editor'); ?>" />
                    </div>

                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label">
                            <?php esc_html_e('Secondary Keywords', 'dominopost-advanced-post-editor'); ?>
                            <span class="dp-ai-label-hint">(<?php esc_html_e('optional, comma or newline separated', 'dominopost-advanced-post-editor'); ?>)</span>
                        </label>
                        <textarea id="dp-ai-secondary-keywords" class="dp-ai-textarea" rows="3" placeholder="<?php esc_attr_e('e.g. SEO tips, keyword clustering, content marketing...', 'dominopost-advanced-post-editor'); ?>"></textarea>
                    </div>

                    <div class="dp-ai-form-row">
                        <div class="dp-ai-form-col">
                            <label class="dp-ai-label"><?php esc_html_e('Content Type', 'dominopost-advanced-post-editor'); ?></label>
                            <select id="dp-ai-content-type" class="dp-ai-select">
                                <option value="seo"><?php esc_html_e('SEO Optimized Article', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="news"><?php esc_html_e('News / Journalistic Editorial', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="story"><?php esc_html_e('Creative Storytelling Arc', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="review"><?php esc_html_e('Product / Service Critique', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="tutorial"><?php esc_html_e('Detailed How-to Blueprint', 'dominopost-advanced-post-editor'); ?></option>
                            </select>
                        </div>
                        <div class="dp-ai-form-col">
                            <label class="dp-ai-label"><?php esc_html_e('Word Count', 'dominopost-advanced-post-editor'); ?></label>
                            <input type="number" id="dp-ai-word-count" class="dp-ai-input" value="1000" min="100" max="5000" />
                        </div>
                    </div>

                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label-checkbox">
                            <input type="checkbox" id="dp-ai-toggle-custom" />
                            <?php esc_html_e('Custom Instructions', 'dominopost-advanced-post-editor'); ?>
                        </label>
                        <textarea id="dp-ai-custom-prompt" class="dp-ai-textarea dp-ai-custom-textarea" rows="2" style="display: none;" placeholder="<?php esc_attr_e('e.g. Use casual tone. Target beginners. Include FAQ section.', 'dominopost-advanced-post-editor'); ?>"></textarea>
                    </div>

                    <!-- Output Preview Container -->
                    <div id="dp-ai-preview-box" class="dp-ai-preview-box" style="display: none;">
                        <div class="dp-ai-preview-title"><?php esc_html_e('Content Generated', 'dominopost-advanced-post-editor'); ?></div>
                        <div id="dp-ai-preview-content" class="dp-ai-preview-content"></div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="dp-ai-modal-footer">
                    <button type="button" class="button dp-ai-btn-cancel dp-ai-modal-close"><?php esc_html_e('Cancel', 'dominopost-advanced-post-editor'); ?></button>

                    <?php if (!$is_pro) : ?>
                        <a href="<?php echo esc_url('https://dominopress.com/plugin/dominopost?ref=' . urlencode(wp_parse_url(home_url(), PHP_URL_HOST))); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary dp-ai-btn-primary" style="background: linear-gradient(135deg, #fde047 0%, #facc15 100%) !important; color: #111827 !important; text-decoration: none !important; box-shadow: 0 4px 12px rgba(250, 204, 21, 0.35) !important;">
                            <?php esc_html_e('Claim 50% OFF PRO Deal →', 'dominopost-advanced-post-editor'); ?>
                        </a>
                    <?php else : ?>
                        <button type="button" id="dp-ai-generate-submit" class="button button-primary dp-ai-btn-submit dp-ai-btn-primary" data-nonce="<?php echo esc_attr($nonce); ?>" style="background: linear-gradient(135deg, #7c3aed 0%, #4f46e5 100%) !important; color: #ffffff !important; box-shadow: 0 4px 12px rgba(124, 58, 237, 0.28) !important;">
                            <span class="dp-ai-spinner" style="display: none;"></span>
                            <span class="dp-ai-submit-text"><?php esc_html_e('Generate Article', 'dominopost-advanced-post-editor'); ?></span>
                        </button>
                    <?php endif; ?>

                    <button type="button" id="dp-ai-insert-submit" class="button button-primary dp-ai-btn-insert dp-ai-btn-primary" style="display: none; background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important; color: #ffffff !important;">
                        <?php esc_html_e('Insert into Post', 'dominopost-advanced-post-editor'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    public function ajax_generate_content()
    {
        check_ajax_referer('dp_media_ai_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Unauthorized');
        }

        $prompt = isset($_POST['prompt']) ? sanitize_textarea_field($_POST['prompt']) : '';
        if (empty($prompt)) {
            wp_send_json_error('Focus Keyword is required.');
        }

        $secondary_keywords = isset($_POST['secondary_keywords']) ? sanitize_textarea_field($_POST['secondary_keywords']) : '';
        $content_type = isset($_POST['content_type']) ? sanitize_text_field($_POST['content_type']) : 'seo';
        $word_count = isset($_POST['word_count']) ? intval($_POST['word_count']) : 1000;
        $custom_prompt = isset($_POST['custom_prompt']) ? sanitize_textarea_field($_POST['custom_prompt']) : '';

        $options = get_option('dominopost_ai_options');
        if (empty($options['api_key'])) {
            wp_send_json_error('API Key is missing. Please configure AI Writer settings.');
        }

        // Classic editor AI generator is a PRO feature by default
        if (!defined('DOMINOPOST_PRO_VERSION')) {
            wp_send_json_error('The classic editor AI integration is a PRO feature. Please upgrade to DominoPost PRO.');
        }



        // Increase limits
        if (function_exists('set_time_limit')) {
            set_time_limit(300);
        }

        try {
            $html = $this->call_ai($prompt, $secondary_keywords, $content_type, $word_count, $custom_prompt, $options);
            // Clean up common Llama/Groq markdown hallucinations BEFORE wp_kses_post
            // Fix unclosed closing tags that Llama forgets the '>' on (e.g., "Popularity</strong ")
            $html = preg_replace('/<\/(h[1-6]|p|strong|em|b|i|a|ul|ol|li|div|span)\b(?![>])/i', '</$1>', $html);
            
            // Strip out weird malformed markdown/HTML combos Llama sometimes does (like "### <h2>Title</")
            $html = preg_replace('/^#{1,6}\s*(<h[1-6]>.*?<\/h[1-6]>)$/im', '$1', $html); // If it has both markdown and full HTML heading, strip markdown
            $html = preg_replace('/<\/?(?:h[1-6])?$/im', '', $html); // Strip trailing malformed open tags like </ or <h2
            
            $html = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $html);
            $html = preg_replace('/(?<!\*)\*(?!\*)(.*?)(?<!\*)\*(?!\*)/', '<em>$1</em>', $html);
            $html = preg_replace('/^### (.*?)$/m', '<h3>$1</h3>', $html);
            $html = preg_replace('/^## (.*?)$/m', '<h2>$1</h2>', $html);
            $html = preg_replace('/^# (.*?)$/m', '<h1>$1</h1>', $html);
            $html = preg_replace('/^(.*?)(?:h[1-6]>)$/m', '<h3>$1</h3>', $html);

            $html = wp_kses_post($html);
            
            // Final cleanup for any stray encoded tags Llama left that survived wp_kses_post
            $html = preg_replace('/&lt;\/?(?:h[1-6])?(\s*<\/(?:h[1-6])>)/i', '$1', $html);
            $html = preg_replace('/<\/?(?:h[1-6])?(\s*<\/(?:h[1-6])>)/i', '$1', $html);
            $html = preg_replace('/&lt;\/?(?:h[1-6])?$/im', '', $html);
            
            // Increment daily usage
            DominoPost_Settings::increment_daily_usage('articles');
            
            wp_send_json_success(array('html' => $html));
        } catch (Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    private function call_ai($keyword, $secondary_keywords, $content_type, $word_count, $custom_prompt, $options)
    {
        $api_url = isset($options['api_url']) && !empty($options['api_url']) ? $options['api_url'] : 'https://api.openai.com/v1/chat/completions';
        $model = isset($options['model']) && !empty($options['model']) ? $options['model'] : 'gpt-3.5-turbo';
        $api_key = isset($options['api_key']) ? $options['api_key'] : '';
        $is_gemini = (isset($options['provider']) && $options['provider'] === 'gemini');

        $prompt = $this->get_ai_prompt($keyword, $secondary_keywords, $word_count, $content_type, $custom_prompt);

        $system_prompt = "You are an expert SEO content writer and WordPress editor. Output your response in valid HTML format (using <h2>, <h3>, <p>, <ul>, etc.) but DO NOT include the <html>, <head>, or <body> tags. Start directly with the content. Ensure it is highly readable and well-formatted.";

        if ($is_gemini) {
            $api_url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";
            $body = array(
                'contents' => array(
                    array(
                        'parts' => array(
                            array('text' => "System: " . $system_prompt . "\n\nUser: " . $prompt)
                        )
                    )
                ),
                'generationConfig' => array('temperature' => 0.7)
            );
            $headers = array('Content-Type' => 'application/json');
        } else {
            $body = array(
                'model' => $model,
                'messages' => array(
                    array('role' => 'system', 'content' => $system_prompt),
                    array('role' => 'user', 'content' => $prompt)
                ),
                'temperature' => 0.7
            );
            $headers = array('Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key);
        }

        $args = array(
            'body' => json_encode($body),
            'headers' => $headers,
            'timeout' => 300,
            'method' => 'POST',
            'data_format' => 'body',
            'httpversion' => '1.1'
        );

        $response = wp_remote_post($api_url, $args);
        
        if (is_wp_error($response)) {
            throw new Exception('API Request Failed: ' . $response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code !== 200) {
            $error_msg = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown API Error';
            throw new Exception("AI Error ({$code}): {$error_msg}");
        }

        if ($is_gemini) {
            if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
                return $data['candidates'][0]['content']['parts'][0]['text'];
            }
        } else {
            if (isset($data['choices'][0]['message']['content'])) {
                return $data['choices'][0]['message']['content'];
            }
        }

        throw new Exception('AI yielded no content.');
    }

    private function get_ai_prompt($keyword, $secondary_keywords, $word_count, $content_type, $custom_prompt = '')
    {
        $user_prompt = "Task: Write an article about '{$keyword}'.\n\n";

        if (!empty($secondary_keywords)) {
            $user_prompt .= "**COMPREHENSIVE PILLAR PAGE / CONTENT CLUSTER MODE**\n";
            $user_prompt .= "You have been provided with a Primary Topic and multiple Secondary/LSI Keywords. Your goal is to write a single, authoritative 'Pillar Page'.\n";
            $user_prompt .= "- The article MUST comprehensively cover the primary topic.\n";
            $user_prompt .= "- Dedicate clear, detailed sections (using H2/H3 tags) for the following secondary keywords:\n{$secondary_keywords}\n";
            $user_prompt .= "- Ensure semantic relevance between all provided subtopics to build topical authority.\n\n";
        } else {
            $user_prompt .= "**HIGHLY TARGETED SEO ARTICLE (SINGLE POST MODE)**\n";
            $user_prompt .= "Your goal is to write a deeply focused, highly targeted article for this single specific topic/keyword.\n";
            $user_prompt .= "- Do not stray off-topic. Keep the search intent highly specific to the provided keyword.\n";
            $user_prompt .= "- Answer the user's implicit question immediately in the introduction.\n\n";
        }

        $user_prompt .= "- SPELLING CHECK: If the keyword contains an obvious typo (e.g., 'popp corn' -> 'popcorn'), quietly correct it before writing.\n- CRITICAL EXCEPTION: Do NOT alter the spelling of proper nouns, names, or non-English words (e.g., Bengali words) unless it is undeniably a typo. If it is a valid name or local term, keep the exact spelling provided.\n- Do NOT mention the spelling check or instructions in your response.\n- Length: Approximately {$word_count} words.\n- Language: Must match the language of the provided keyword.";

        // Tone & Style Instructions
        switch ($content_type) {
            case 'news':
                $user_prompt .= "\n\nStyle: News / Editorial.\n- Tone: Informative, objective, and timely.\n- Structure: Inverted Pyramid (most important info first).\n- Use strong headlines and clear facts.\n- SEO Checklist:\n    1. Include the intended keyword in the H1 title and first paragraph.\n    2. Use journalistic language.";
                break;
            case 'story':
                $user_prompt .= "\n\nStyle: Narrative / Storytelling.\n- Tone: Engaging, descriptive, and immersive.\n- Use a compelling narrative arc (Beginning, Middle, End).\n- SEO Checklist:\n    1. Weave the intended keyword naturally into the story.\n    2. Focus on reader engagement over strict keyword density.";
                break;
            case 'review':
                $user_prompt .= "\n\nStyle: Product / Service Review.\n- Tone: Analytical, unbiased, and helpful.\n- Structure: Introduction, Features, Pros & Cons, Verdict.\n- Include a comparison table if applicable.\n- SEO Checklist:\n    1. Use 'Review', 'Best', 'vs' modifiers with the intended keyword.\n    2. Include specific feature details.";
                break;
            case 'tutorial':
            case 'howto':
                $user_prompt .= "\n\nStyle: How-to / Tutorial.\n- Tone: Instructional, clear, and step-by-step.\n- Use numbered lists for steps.\n- SEO Checklist:\n    1. Use 'How to' or 'Guide' in the title with the intended keyword.\n    2. Target 'Featured Snippets' with clear list formatting.";
                break;
            default:
                $user_prompt .= "\n\nStyle: SEO Optimized.\n- Tone: Professional, balanced, and engaging.\n- Focus on keyword relevance and readability.\n- SEO Checklist (Strictly Follow):\n    1. Include the main intended keyword in the first paragraph (first 100 words).\n    2. Maintain a natural, contextual keyword density.\n    3. Use the main intended keyword in at least one H2 heading.\n    4. Include LSI (Latent Semantic Indexing) and related conceptual keywords naturally throughout the text.\n    5. Keep paragraphs short (3-4 sentences maximum) to improve mobile readability.\n    6. Use bullet points and lists to break up text and try to win Google Featured Snippets.\n    7. Write a compelling, hook-driven summary at the start.\n    8. IMPORTANT: Keep the exact spelling for names or proper nouns as provided.";
                break;
        }

        $user_prompt .= "\n\nHUMANIZATION & LANGUAGE GUIDELINES (CRITICAL):
    - **Language Authenticity:** Write in 100% natural, native-level language. Do NOT simply translate English phrases word-for-word. Use culturally relevant idioms, sentence structures, and vocabulary appropriate for the target audience.
    - **Avoid 'Google Translate' Style:** If writing in a non-English language (like Bengali, Spanish, etc.), ensure the flow is smooth and conversational. Avoid awkward phrasing that sounds like a direct translation.
    - **Originality:** Write as if you are a native speaker writing an original piece, not translating one.
    - **Sentence Variety:** Use varied sentence lengths (short impacts, long explanations), natural transitions, and an active voice.
    - **No Clichés:** Avoid overused AI start words like 'Understanding', 'Unveiling', 'Navigating', or 'In the world of'. Start with a direct hook or question.
    
    General Structure Requirements:
    1. Start with a catchy Introduction that follows the humanization guidelines.
    2. Use multiple H2 and H3 headings to break up the text.
    3. Include a 'Key Takeaways' section.
    4. Include a 'FAQ' section with at least 3 questions and answers.
        
        Formatting:
        - Use HTML tags (<h2>, <p>, <ul>, <li>, <strong>).
        - Ensure high readability.
        - Do not output markdown, output pure HTML.";

        if (!empty($custom_prompt)) {
            $user_prompt .= "\n\nADDITIONAL INSTRUCTIONS:\n" . $custom_prompt;
        }

        return $user_prompt;
    }

    public function add_cta_modal_html()
    {
        $screen = get_current_screen();
        if (!$screen || !in_array($screen->base, array('post', 'page'))) {
            return;
        }
        ?>
        <div id="dp-cta-modal-overlay" class="dp-ai-modal-overlay" style="display: none;">
            <div class="dp-ai-modal-box dp-cta-modal-box" style="max-width: 520px;">
                <!-- Header -->
                <div class="dp-ai-modal-header dp-cta-modal-header" style="background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%); color: #fff; border-bottom: none;">
                    <div class="dp-ai-modal-title" style="color: #fff;">
                        <span class="dp-ai-modal-title-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="10" rx="2"/><polyline points="10 9.5 14.5 12 10 14.5" fill="currentColor" stroke="none"/></svg>
                        </span>
                        <?php esc_html_e('Insert Call-to-Action Button', 'dominopost-advanced-post-editor'); ?>
                    </div>
                    <button type="button" class="dp-ai-modal-close dp-cta-modal-close" aria-label="<?php esc_attr_e('Close', 'dominopost-advanced-post-editor'); ?>">&times;</button>
                </div>

                <!-- Body -->
                <div class="dp-ai-modal-body">
                    <p class="dp-ai-modal-subtitle">
                        <?php esc_html_e('Configure your animated Call-to-Action button with a live preview before inserting into your post.', 'dominopost-advanced-post-editor'); ?>
                    </p>

                    <div id="dp-cta-modal-error" class="dp-ai-alert dp-ai-alert-danger" style="display: none;"></div>

                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Button Text', 'dominopost-advanced-post-editor'); ?> <span class="dp-ai-required">*</span></label>
                        <input type="text" id="dp-cta-text" class="dp-ai-input" value="Download Now" placeholder="e.g. Download Guide" />
                    </div>

                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Destination / Download URL', 'dominopost-advanced-post-editor'); ?></label>
                        <input type="text" id="dp-cta-url" class="dp-ai-input" placeholder="https://example.com/file.zip" />
                    </div>

                    <div class="dp-ai-form-row">
                        <div class="dp-ai-form-col">
                            <label class="dp-ai-label"><?php esc_html_e('Animation Style', 'dominopost-advanced-post-editor'); ?></label>
                            <select id="dp-cta-style" class="dp-ai-select">
                                <option value="pulse"><?php esc_html_e('Pulse Animation', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="bounce"><?php esc_html_e('Bounce Animation', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="glow"><?php esc_html_e('Glow Animation', 'dominopost-advanced-post-editor'); ?></option>
                            </select>
                        </div>
                        <div class="dp-ai-form-col">
                            <label class="dp-ai-label"><?php esc_html_e('Alignment', 'dominopost-advanced-post-editor'); ?></label>
                            <select id="dp-cta-position" class="dp-ai-select">
                                <option value="left"><?php esc_html_e('Left', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="center" selected><?php esc_html_e('Center', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="right"><?php esc_html_e('Right', 'dominopost-advanced-post-editor'); ?></option>
                            </select>
                        </div>
                    </div>

                    <!-- LIVE PREVIEW BOX -->
                    <div class="dp-cta-preview-wrapper" style="border: 1px dashed #cbd5e1; border-radius: 12px; padding: 24px 18px 18px; background: #f8fafc; text-align: center; position: relative; margin-top: 18px;">
                        <span class="dp-cta-preview-badge" style="position: absolute; top: -10px; left: 16px; background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%); color: #fff; font-size: 10px; font-weight: 800; padding: 3px 10px; border-radius: 9999px; text-transform: uppercase; letter-spacing: 0.5px;">Live Preview</span>
                        <div id="dp-cta-preview-container" class="dominopost-download-wrapper dominopost-align-center" style="min-height: 54px; display: flex; align-items: center; justify-content: center; margin: 0 auto; width: 100%;">
                            <a href="#" class="dominopost-download-btn dominopost-download-pulse" id="dp-cta-preview-btn" style="pointer-events: none; text-decoration: none;">Download Now</a>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="dp-ai-modal-footer">
                    <button type="button" class="button dp-ai-btn-cancel dp-cta-modal-close"><?php esc_html_e('Cancel', 'dominopost-advanced-post-editor'); ?></button>
                    <button type="button" id="dp-cta-insert-submit" class="button button-primary dp-ai-btn-primary" style="background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%) !important; color: #fff !important; box-shadow: 0 4px 12px rgba(37, 99, 235, 0.28) !important;">
                        <?php esc_html_e('Insert into Post', 'dominopost-advanced-post-editor'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    public function add_editor_enhanced_modals_html()
    {
        $screen = get_current_screen();
        if (!$screen || !in_array($screen->base, array('post', 'page'))) {
            return;
        }
        ?>
        <!-- 1. Insert Table Modal -->
        <div id="dp-table-modal-overlay" class="dp-ai-modal-overlay" style="display: none;">
            <div class="dp-ai-modal-box" style="max-width: 520px;">
                <div class="dp-ai-modal-header" style="background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%); color: #fff; border-bottom: none;">
                    <div class="dp-ai-modal-title" style="color: #fff;">
                        <span class="dp-ai-modal-title-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3h18v18H3zM3 9h18M3 15h18M9 3v18M15 3v18"/></svg>
                        </span>
                        <?php esc_html_e('Insert Styled Table', 'dominopost-advanced-post-editor'); ?>
                    </div>
                    <button type="button" class="dp-modal-close-trigger dp-ai-modal-close" aria-label="<?php esc_attr_e('Close', 'dominopost-advanced-post-editor'); ?>">&times;</button>
                </div>
                <div class="dp-ai-modal-body">
                    <p class="dp-ai-modal-subtitle"><?php esc_html_e('Set your dimensions and choose a clean responsive style for your post table.', 'dominopost-advanced-post-editor'); ?></p>
                    <div class="dp-ai-form-row">
                        <div class="dp-ai-form-col">
                            <label class="dp-ai-label"><?php esc_html_e('Rows', 'dominopost-advanced-post-editor'); ?></label>
                            <input type="number" id="dp-table-rows" class="dp-ai-input" value="4" min="1" max="50" />
                        </div>
                        <div class="dp-ai-form-col">
                            <label class="dp-ai-label"><?php esc_html_e('Columns', 'dominopost-advanced-post-editor'); ?></label>
                            <input type="number" id="dp-table-cols" class="dp-ai-input" value="3" min="1" max="10" />
                        </div>
                    </div>
                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Visual Style', 'dominopost-advanced-post-editor'); ?></label>
                        <select id="dp-table-style" class="dp-ai-select">
                            <option value="modern"><?php esc_html_e('Modern Classic (Default)', 'dominopost-advanced-post-editor'); ?></option>
                            <option value="minimal"><?php esc_html_e('Minimalist Slate', 'dominopost-advanced-post-editor'); ?></option>
                            <option value="comparison"><?php esc_html_e('Comparison Matrix (High Color)', 'dominopost-advanced-post-editor'); ?></option>
                            <option value="zebra"><?php esc_html_e('Clean Zebra Stripes', 'dominopost-advanced-post-editor'); ?></option>
                        </select>
                    </div>
                    <div class="dp-table-preview-box">
                        <div class="dp-table-preview-label">
                            <span><?php esc_html_e('Live Style Preview', 'dominopost-advanced-post-editor'); ?></span>
                            <span id="dp-table-preview-dims" style="color: #64748b; font-weight: 600;">4 &times; 3</span>
                        </div>
                        <div id="dp-table-preview-render"></div>
                    </div>
                </div>
                <div class="dp-ai-modal-footer">
                    <button type="button" class="button dp-ai-btn-cancel dp-ai-modal-close"><?php esc_html_e('Cancel', 'dominopost-advanced-post-editor'); ?></button>
                    <button type="button" id="dp-table-insert-submit" class="button button-primary dp-ai-btn-primary" style="background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%) !important; color: #fff !important; box-shadow: 0 4px 12px rgba(99, 102, 241, 0.28) !important;">
                        <?php esc_html_e('Insert Table', 'dominopost-advanced-post-editor'); ?>
                    </button>
                </div>
            </div>
        </div>

        <!-- 2. AI Smart Internal Link Modal -->
        <div id="dp-internal-link-modal-overlay" class="dp-ai-modal-overlay" style="display: none;">
            <div class="dp-ai-modal-box" style="max-width: 480px;">
                <div class="dp-ai-modal-header" style="background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%); color: #fff; border-bottom: none;">
                    <div class="dp-ai-modal-title" style="color: #fff;">
                        <span class="dp-ai-modal-title-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                        </span>
                        <?php esc_html_e('AI Smart Internal Linking', 'dominopost-advanced-post-editor'); ?>
                    </div>
                    <button type="button" class="dp-modal-close-trigger dp-ai-modal-close" aria-label="<?php esc_attr_e('Close', 'dominopost-advanced-post-editor'); ?>">&times;</button>
                </div>
                <div class="dp-ai-modal-body">
                    <p class="dp-ai-modal-subtitle"><?php esc_html_e('AI will scan your published articles and naturally inject contextual internal links to strengthen site architecture and SEO.', 'dominopost-advanced-post-editor'); ?></p>
                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Maximum Links to Insert', 'dominopost-advanced-post-editor'); ?></label>
                        <select id="dp-internal-link-count" class="dp-ai-select">
                            <option value="1">1 Link</option>
                            <option value="2">2 Links</option>
                            <option value="3" selected>3 Links (Recommended)</option>
                            <option value="5">5 Links</option>
                            <option value="10">10 Links (Maximum)</option>
                        </select>
                    </div>
                </div>
                <div class="dp-ai-modal-footer">
                    <button type="button" class="button dp-ai-btn-cancel dp-ai-modal-close"><?php esc_html_e('Cancel', 'dominopost-advanced-post-editor'); ?></button>
                    <button type="button" id="dp-internal-link-submit" class="button button-primary dp-ai-btn-primary" style="background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%) !important; color: #fff !important; box-shadow: 0 4px 12px rgba(37, 99, 235, 0.28) !important;">
                        <?php esc_html_e('Start Linking', 'dominopost-advanced-post-editor'); ?>
                    </button>
                </div>
            </div>
        </div>

        <!-- 3. Insert External Link Modal -->
        <div id="dp-external-link-modal-overlay" class="dp-ai-modal-overlay" style="display: none;">
            <div class="dp-ai-modal-box" style="max-width: 500px;">
                <div class="dp-ai-modal-header" style="background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%); color: #fff; border-bottom: none;">
                    <div class="dp-ai-modal-title" style="color: #fff;">
                        <span class="dp-ai-modal-title-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                        </span>
                        <?php esc_html_e('Smart External Link Placement', 'dominopost-advanced-post-editor'); ?>
                    </div>
                    <button type="button" class="dp-modal-close-trigger dp-ai-modal-close" aria-label="<?php esc_attr_e('Close', 'dominopost-advanced-post-editor'); ?>">&times;</button>
                </div>
                <div class="dp-ai-modal-body">
                    <p class="dp-ai-modal-subtitle"><?php esc_html_e('Paste a trusted reference URL and AI will match it to the best anchor phrase inside your content.', 'dominopost-advanced-post-editor'); ?></p>
                    <div id="dp-external-link-modal-error" class="dp-ai-alert dp-ai-alert-danger" style="display: none;"></div>
                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Target External URL', 'dominopost-advanced-post-editor'); ?> <span class="dp-ai-required">*</span></label>
                        <input type="url" id="dp-external-link-url" class="dp-ai-input" placeholder="https://en.wikipedia.org/wiki/Search_engine_optimization" value="https://" />
                    </div>
                </div>
                <div class="dp-ai-modal-footer">
                    <button type="button" class="button dp-ai-btn-cancel dp-ai-modal-close"><?php esc_html_e('Cancel', 'dominopost-advanced-post-editor'); ?></button>
                    <button type="button" id="dp-external-link-submit" class="button button-primary dp-ai-btn-primary" style="background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%) !important; color: #fff !important; box-shadow: 0 4px 12px rgba(14, 165, 233, 0.28) !important;">
                        <?php esc_html_e('Place Link Smartly', 'dominopost-advanced-post-editor'); ?>
                    </button>
                </div>
            </div>
        </div>

        <!-- 4. Generate AI FAQ Block Modal -->
        <div id="dp-faq-modal-overlay" class="dp-ai-modal-overlay" style="display: none;">
            <div class="dp-ai-modal-box" style="max-width: 520px;">
                <div class="dp-ai-modal-header" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #fff; border-bottom: none;">
                    <div class="dp-ai-modal-title" style="color: #fff;">
                        <span class="dp-ai-modal-title-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/><circle cx="12" cy="12" r="10"/></svg>
                        </span>
                        <?php esc_html_e('AI FAQ Schema Generator', 'dominopost-advanced-post-editor'); ?>
                    </div>
                    <button type="button" class="dp-modal-close-trigger dp-ai-modal-close" aria-label="<?php esc_attr_e('Close', 'dominopost-advanced-post-editor'); ?>">&times;</button>
                </div>
                <div class="dp-ai-modal-body">
                    <p class="dp-ai-modal-subtitle"><?php esc_html_e('Generate tailored Frequently Asked Questions with rich FAQPage schema markup from your post draft.', 'dominopost-advanced-post-editor'); ?></p>
                    <div id="dp-faq-modal-error" class="dp-ai-alert dp-ai-alert-danger" style="display: none;"></div>

                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Number of Questions', 'dominopost-advanced-post-editor'); ?></label>
                        <select id="dp-faq-count" class="dp-ai-select">
                            <option value="2">2 Questions</option>
                            <option value="4" selected>4 Questions (Recommended)</option>
                            <option value="6">6 Questions</option>
                            <option value="10">10 Questions</option>
                        </select>
                    </div>

                    <div id="dp-faq-preview-box" class="dp-ai-preview-box" style="display: none;">
                        <div class="dp-ai-preview-title"><?php esc_html_e('Generated FAQ Preview', 'dominopost-advanced-post-editor'); ?></div>
                        <div id="dp-faq-preview-content" class="dp-ai-preview-content"></div>
                    </div>
                </div>
                <div class="dp-ai-modal-footer">
                    <button type="button" class="button dp-ai-btn-cancel dp-ai-modal-close"><?php esc_html_e('Cancel', 'dominopost-advanced-post-editor'); ?></button>

                    <button type="button" id="dp-faq-submit" class="button button-primary dp-ai-btn-primary" data-nonce="<?php echo esc_attr(wp_create_nonce('dominopost_ai_nonce')); ?>" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important; color: #fff !important; box-shadow: 0 4px 12px rgba(217, 119, 6, 0.28) !important;">
                        <span class="dp-ai-spinner" style="display: none;"></span>
                        <span class="dp-ai-submit-text"><?php esc_html_e('Generate FAQs', 'dominopost-advanced-post-editor'); ?></span>
                    </button>

                    <button type="button" id="dp-faq-insert-submit" class="button button-primary dp-ai-btn-primary" style="display: none; background: linear-gradient(135deg, #7c3aed 0%, #4f46e5 100%) !important; color: #fff !important;">
                        <?php esc_html_e('Insert FAQ Block', 'dominopost-advanced-post-editor'); ?>
                    </button>
                </div>
            </div>
        </div>

        <!-- 5. 1-Click AI Grammar Fixer Modal -->
        <div id="dp-grammar-modal-overlay" class="dp-ai-modal-overlay" style="display: none;">
            <div class="dp-ai-modal-box" style="max-width: 580px;">
                <div class="dp-ai-modal-header" style="background: linear-gradient(135deg, #334155 0%, #0f172a 100%); color: #fff; border-bottom: none;">
                    <div class="dp-ai-modal-title" style="color: #fff;">
                        <span class="dp-ai-modal-title-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                        </span>
                        <?php esc_html_e('1-Click AI Grammar Fixer', 'dominopost-advanced-post-editor'); ?>
                    </div>
                    <button type="button" class="dp-modal-close-trigger dp-ai-modal-close" aria-label="<?php esc_attr_e('Close', 'dominopost-advanced-post-editor'); ?>">&times;</button>
                </div>
                <div class="dp-ai-modal-body">
                    <p class="dp-ai-modal-subtitle"><?php esc_html_e('Choose how to polish your draft. If text is highlighted in the editor, only your selection is fixed.', 'dominopost-advanced-post-editor'); ?></p>
                    <div id="dp-grammar-modal-error" class="dp-ai-alert dp-ai-alert-danger" style="display: none;"></div>

                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Polish Level', 'dominopost-advanced-post-editor'); ?></label>
                        <select id="dp-grammar-fix-type" class="dp-ai-select">
                            <option value="spelling"><?php esc_html_e('Fix Spelling Mistakes Only', 'dominopost-advanced-post-editor'); ?></option>
                            <option value="grammar"><?php esc_html_e('Fix Grammar & Punctuation', 'dominopost-advanced-post-editor'); ?></option>
                            <option value="improved"><?php esc_html_e('Improve Sentence Flow (Deep Polish)', 'dominopost-advanced-post-editor'); ?></option>
                            <option value="all" selected><?php esc_html_e('Fix All Issues (Complete Polish)', 'dominopost-advanced-post-editor'); ?></option>
                        </select>
                    </div>

                    <div id="dp-grammar-preview-box" class="dp-ai-preview-box" style="display: none;">
                        <div class="dp-ai-preview-title" style="display: flex; align-items: center; gap: 8px;">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            <?php esc_html_e('AI Fixes Identified', 'dominopost-advanced-post-editor'); ?>
                        </div>
                        <ul id="dp-grammar-changes-list" style="margin: 8px 0 14px; padding-left: 18px; font-size: 12.5px; color: #334155; line-height: 1.5; list-style-type: disc;"></ul>

                        <div class="dp-ai-preview-title" style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.4px; color: #64748b;"><?php esc_html_e('Preview Fixed Content', 'dominopost-advanced-post-editor'); ?></div>
                        <div id="dp-grammar-preview-content" class="dp-ai-preview-content"></div>
                    </div>
                </div>
                <div class="dp-ai-modal-footer">
                    <button type="button" class="button dp-ai-btn-cancel dp-ai-modal-close"><?php esc_html_e('Cancel', 'dominopost-advanced-post-editor'); ?></button>

                    <button type="button" id="dp-grammar-submit" class="button button-primary dp-ai-btn-primary" data-nonce="<?php echo esc_attr(wp_create_nonce('dominopost_ai_nonce')); ?>" style="background: linear-gradient(135deg, #334155 0%, #0f172a 100%) !important; color: #fff !important;">
                        <span class="dp-ai-spinner" style="display: none;"></span>
                        <span class="dp-ai-submit-text"><?php esc_html_e('Fix Content Now', 'dominopost-advanced-post-editor'); ?></span>
                    </button>

                    <button type="button" id="dp-grammar-insert-submit" class="button button-primary dp-ai-btn-primary" style="display: none; background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important; color: #fff !important;">
                        <?php esc_html_e('Apply Fixes & Close', 'dominopost-advanced-post-editor'); ?>
                    </button>
                </div>
            </div>
        </div>

        <!-- 6. Focus Keyword Optimization Modal -->
        <div id="dp-keyword-modal-overlay" class="dp-ai-modal-overlay" style="display: none;">
            <div class="dp-ai-modal-box" style="max-width: 500px;">
                <div class="dp-ai-modal-header" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: #fff; border-bottom: none;">
                    <div class="dp-ai-modal-title" style="color: #fff;">
                        <span class="dp-ai-modal-title-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3l-2.5 2.5"/></svg>
                        </span>
                        <?php esc_html_e('Focus Keyword Optimization', 'dominopost-advanced-post-editor'); ?>
                    </div>
                    <button type="button" class="dp-modal-close-trigger dp-ai-modal-close" aria-label="<?php esc_attr_e('Close', 'dominopost-advanced-post-editor'); ?>">&times;</button>
                </div>
                <div class="dp-ai-modal-body">
                    <div id="dp-keyword-modal-error" class="dp-ai-alert dp-ai-alert-danger" style="display: none;"></div>
                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Primary Focus Keyword', 'dominopost-advanced-post-editor'); ?> <span class="dp-ai-required">*</span></label>
                        <input type="text" id="dp-keyword-primary" class="dp-ai-input" placeholder="e.g. digital marketing tips" />
                    </div>
                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Secondary Keyphrases (Optional)', 'dominopost-advanced-post-editor'); ?></label>
                        <input type="text" id="dp-keyword-secondary" class="dp-ai-input" placeholder="e.g. seo strategy, content planning" />
                    </div>
                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Target Keyword Frequency', 'dominopost-advanced-post-editor'); ?></label>
                        <select id="dp-keyword-frequency" class="dp-ai-select">
                            <option value="1">1 time (Organic / Light)</option>
                            <option value="3" selected>3 times (Moderate)</option>
                            <option value="5">5 times (Balanced)</option>
                            <option value="8">8 times (SEO Driven)</option>
                            <option value="10">10 times (Aggressive)</option>
                        </select>
                    </div>
                </div>
                <div class="dp-ai-modal-footer">
                    <button type="button" class="button dp-ai-btn-cancel dp-ai-modal-close"><?php esc_html_e('Cancel', 'dominopost-advanced-post-editor'); ?></button>
                    <button type="button" id="dp-keyword-submit" class="button button-primary dp-ai-btn-primary" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important; color: #fff !important; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.28) !important;">
                        <?php esc_html_e('Optimize Content', 'dominopost-advanced-post-editor'); ?>
                    </button>
                </div>
            </div>
        </div>

        <!-- 7. AI Smart Rewrite Modal -->
        <div id="dp-rewrite-modal-overlay" class="dp-ai-modal-overlay" style="display: none;">
            <div class="dp-ai-modal-box" style="max-width: 580px;">
                <div class="dp-ai-modal-header" style="background: linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%); color: #fff; border-bottom: none;">
                    <div class="dp-ai-modal-title" style="color: #fff;">
                        <span class="dp-ai-modal-title-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                        </span>
                        <?php esc_html_e('AI Smart Rewrite', 'dominopost-advanced-post-editor'); ?>
                    </div>
                    <button type="button" class="dp-modal-close-trigger dp-ai-modal-close" aria-label="<?php esc_attr_e('Close', 'dominopost-advanced-post-editor'); ?>">&times;</button>
                </div>
                <div class="dp-ai-modal-body">
                    <div id="dp-rewrite-modal-error" class="dp-ai-alert dp-ai-alert-danger" style="display: none;"></div>

                    <div class="dp-ai-form-group">
                        <label class="dp-ai-label"><?php esc_html_e('Selected Text for Rewrite', 'dominopost-advanced-post-editor'); ?></label>
                        <div id="dp-rewrite-original-preview" style="max-height: 110px; overflow-y: auto; padding: 12px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; font-size: 13px; color: #64748b; font-style: italic; line-height: 1.5;"></div>
                    </div>

                    <div class="dp-ai-form-row" style="margin-bottom: 0;">
                        <div class="dp-ai-form-col">
                            <label class="dp-ai-label"><?php esc_html_e('Rewrite Tone', 'dominopost-advanced-post-editor'); ?></label>
                            <select id="dp-rewrite-tone" class="dp-ai-select">
                                <option value="professional"><?php esc_html_e('Professional & Clear', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="friendly"><?php esc_html_e('Friendly & Engaging', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="concise"><?php esc_html_e('Short & Concise', 'dominopost-advanced-post-editor'); ?></option>
                                <option value="creative"><?php esc_html_e('Creative & Storytelling', 'dominopost-advanced-post-editor'); ?></option>
                            </select>
                        </div>
                        <div class="dp-ai-form-col">
                            <label class="dp-ai-label"><?php esc_html_e('Custom Instruction', 'dominopost-advanced-post-editor'); ?></label>
                            <input type="text" id="dp-rewrite-custom-prompt" class="dp-ai-input" placeholder="e.g. rewrite as a bullet list" />
                        </div>
                    </div>

                    <!-- Rewrite Preview area -->
                    <div id="dp-rewrite-preview-box" class="dp-ai-preview-box" style="display: none; border-color: #ddd6fe;">
                        <div class="dp-ai-preview-title" style="color: #6d28d9;"><?php esc_html_e('AI Draft Revision', 'dominopost-advanced-post-editor'); ?></div>
                        <div id="dp-rewrite-preview-content" class="dp-ai-preview-content" style="border-color: #ddd6fe;"></div>
                    </div>
                </div>
                <div class="dp-ai-modal-footer">
                    <button type="button" class="button dp-ai-btn-cancel dp-ai-modal-close"><?php esc_html_e('Cancel', 'dominopost-advanced-post-editor'); ?></button>

                    <button type="button" id="dp-rewrite-submit" class="button button-primary dp-ai-btn-primary" data-nonce="<?php echo esc_attr(wp_create_nonce('dominopost_ai_nonce')); ?>" style="background: linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%) !important; color: #fff !important; box-shadow: 0 4px 12px rgba(109, 40, 217, 0.28) !important;">
                        <span class="dp-ai-spinner" style="display: none;"></span>
                        <span class="dp-ai-submit-text"><?php esc_html_e('Magic Rewrite', 'dominopost-advanced-post-editor'); ?></span>
                    </button>

                    <button type="button" id="dp-rewrite-insert-submit" class="button button-primary dp-ai-btn-primary" style="display: none; background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important; color: #fff !important;">
                        <?php esc_html_e('Replace Selection', 'dominopost-advanced-post-editor'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }
    public function ajax_fetch_keywords()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'dominopost_ai_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $keyword = isset($_POST['keyword']) ? sanitize_text_field($_POST['keyword']) : '';
        if (empty($keyword)) {
            wp_send_json_error('Keyword is required');
        }

        $url = 'https://suggestqueries.google.com/complete/search?client=chrome&q=' . urlencode($keyword);
        $response = wp_remote_get($url, array(
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36'
        ));

        if (is_wp_error($response)) {
            wp_send_json_error('Failed to fetch from Google: ' . $response->get_error_message());
        }

        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code !== 200) {
            wp_send_json_error('Google returned status: ' . $status_code);
        }

        $body = wp_remote_retrieve_body($response);
        
        // Remove UTF-8 BOM if present
        if (0 === strpos(bin2hex($body), 'efbbbf')) {
           $body = substr($body, 3);
        }
        $body = trim($body);

        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            wp_send_json_error('JSON Decode Error (' . json_last_error() . '): ' . json_last_error_msg() . '. Body sample: ' . substr($body, 0, 100));
        }

        if (!$data || !isset($data[1])) {
            wp_send_json_error('Invalid data structure. Expected array with suggestions at index 1.');
        }

        wp_send_json_success($data[1]);
    }
}
