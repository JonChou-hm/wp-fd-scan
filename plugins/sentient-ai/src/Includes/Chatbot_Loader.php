<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Chatbot_Loader {

    public static function init() {
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('wp_footer', [__CLASS__, 'inject_chatbot_ui']);
        add_action('wp_ajax_sentient_ai_get_local_faqs', [__CLASS__, 'ajax_get_local_faqs']);
        add_action('wp_ajax_nopriv_sentient_ai_get_local_faqs', [__CLASS__, 'ajax_get_local_faqs']);

        // Frontend UI translations (fetched on language switch).
        add_action('wp_ajax_sentientai_get_chat_translations', [__CLASS__, 'ajax_get_chat_translations']);
        add_action('wp_ajax_nopriv_sentientai_get_chat_translations', [__CLASS__, 'ajax_get_chat_translations']);

        // Add WooCommerce integration hooks if active
        if (class_exists('WooCommerce')) {
            add_filter('sentient_ai_product_context', [__CLASS__, 'add_woo_context'], 10, 2);
        }
    }

    public static function enqueue_assets() {
        if (!get_option('sentient_ai_assistant_enabled')) {
            return;
        }

        $version = defined('SENTIENTAI_ASSISTANT_VERSION') ? SENTIENTAI_ASSISTANT_VERSION : '1.0.0';
        $welcome_message = get_option('sentient_ai_assistant_welcome_message', '');
        $chat_position = get_option('sentient_ai_chat_position', 'right');
        if ('' === $welcome_message) {
            $welcome_message = esc_html__('Hi! How can I help you today?', 'sentient-ai');
        }
        $welcome_message = sanitize_text_field($welcome_message);

        // Detect visitor language and load translated UI strings (if multilingual).
        $translated_strings = [];
        if (\SentientAi\Language_Handler::is_multilingual_enabled()) {
            $visitor_lang = \SentientAi\Language_Handler::detect_from_browser();
            $translated_strings = \SentientAi\Language_Handler::get_all_ui_translations($visitor_lang);
            if (!empty($translated_strings['welcome'])) {
                $welcome_message = sanitize_text_field($translated_strings['welcome']);
            }
        }

        wp_enqueue_style('sentientai-chatbot', SENTIENTAI_ASSISTANT_URL . 'assets/css/chatbot.css', [], $version);
        wp_enqueue_script('sentientai-chatbot', SENTIENTAI_ASSISTANT_URL . 'assets/js/chatbot.js', ['jquery'], $version, true);

        // Local Brain assets
        if (get_option('sentient_ai_local_brain_enabled', false)) {
            wp_enqueue_script('sentientai-fuse', SENTIENTAI_ASSISTANT_URL . 'assets/js/fuse.min.js', [], $version, true);
            wp_enqueue_script('sentientai-local-brain', SENTIENTAI_ASSISTANT_URL . 'assets/js/local-brain.js', ['sentientai-fuse'], $version, true);
        }



        wp_localize_script('sentientai-chatbot', 'sentientaiSettings', [
            'welcomeMessage' => $welcome_message,
            'ajaxUrl'        => admin_url('admin-ajax.php'),
            'nonce'          => wp_create_nonce('sentient_ai_query_nonce'),
            'homeUrl'        => home_url(),
            'enabled'        => (bool) get_option('sentient_ai_assistant_enabled'),
            'chatPosition'   => in_array($chat_position, ['left', 'right'], true) ? $chat_position : 'right',
            'historyEnabled' => (bool) get_option('sentient_ai_chat_history_enabled', true),
            'showPrivacyNotice' => (bool) get_option('sentient_ai_show_privacy_notice', true),
            'privacyPolicyUrl'  => get_option('sentient_ai_privacy_policy_url', get_privacy_policy_url()),
            'contextSize'    => intval(get_option('sentient_ai_context_size', 5)),
            'getHistoryUrl'  => admin_url('admin-ajax.php'),
            'clearHistoryUrl' => admin_url('admin-ajax.php'),
            'showConfidence' => (bool) get_option('sentient_ai_show_confidence', true),
            'showSources'    => (bool) get_option('sentient_ai_show_sources', true),
            'escalationThreshold' => intval(get_option('sentient_ai_escalation_threshold', 50)),
            'empathyEnabled' => (bool) get_option('sentient_ai_empathy_enabled', true),
            'showSentiment'  => (bool) get_option('sentient_ai_show_sentiment', true),
            'quickReplies'   => !empty($translated_strings['quickReplies']) ? $translated_strings['quickReplies'] : self::get_quick_replies(),
            'cannedResponses' => !empty($translated_strings['cannedResponses']) ? $translated_strings['cannedResponses'] : self::get_canned_responses(),
            'localBrainEnabled' => (bool) get_option('sentient_ai_local_brain_enabled', false),
            'localBrainFaqUrl' => admin_url('admin-ajax.php'),
            'privacyMode'    => (bool) get_option('sentient_ai_privacy_mode', false),
            'widgetTheme'    => get_option('sentient_ai_widget_theme', 'indigo'),
            'primaryColor'   => get_option('sentient_ai_primary_color', '#6366f1'),
            'headerColor'    => get_option('sentient_ai_header_color', '#4f46e5'),
            'borderRadius'   => intval(get_option('sentient_ai_border_radius', 12)),
            'preChatEnabled' => (bool) get_option('sentient_ai_pre_chat_enabled', false),
            'preChatName'    => (bool) get_option('sentient_ai_pre_chat_name', true),
            'preChatEmail'   => (bool) get_option('sentient_ai_pre_chat_email', true),
            'proactiveEnabled' => (bool) get_option('sentient_ai_proactive_enabled', false),
            'proactiveDelay' => intval(get_option('sentient_ai_proactive_delay', 10)),
            'proactiveMessage' => get_option('sentient_ai_proactive_message', ''),
            'calendlyEnabled' => (bool) get_option('sentient_ai_calendly_enabled', false),
            'calendlyUrl'     => get_option('sentient_ai_calendly_url', ''),
            'whatsappNumber'  => get_option('sentient_ai_whatsapp_number', ''),
            'messengerLink'   => get_option('sentient_ai_messenger_link', ''),
            'multilingualEnabled' => (bool) \SentientAi\Language_Handler::is_multilingual_enabled(),
            'defaultLanguage' => \SentientAi\Language_Handler::get_default_language(),
            'availableLanguages' => \SentientAi\Language_Handler::get_available_languages(),
            'detectedLanguage' => \SentientAi\Language_Handler::detect_from_browser(),
            'strings'        => [
                'placeholder' => esc_html__('Type your question...', 'sentient-ai'),
                'moreDetail'  => esc_html__('Please enter a more detailed question.', 'sentient-ai'),
                'waitMessage' => esc_html__('Please wait a moment before asking another question.', 'sentient-ai'),
                'fallback'    => esc_html__('Sorry, I could not understand that.', 'sentient-ai'),
                'error'       => esc_html__('There was an error processing your request.', 'sentient-ai'),
                'aiDisclaimer' => esc_html__('AI Assistant', 'sentient-ai'),
                'privacyNotice' => esc_html__('This is an AI-powered assistant. Your messages may be processed by third-party AI services.', 'sentient-ai'),
                'learnMore'   => esc_html__('Learn more', 'sentient-ai'),
                'historyCleared' => esc_html__('Chat history cleared.', 'sentient-ai'),
                'highConfidence' => esc_html__('High confidence', 'sentient-ai'),
                'mediumConfidence' => esc_html__('Medium confidence', 'sentient-ai'),
                'lowConfidence' => esc_html__('Low confidence', 'sentient-ai'),
                'sourcesLabel' => esc_html__('Sources:', 'sentient-ai'),
                'escalateButton' => esc_html__('Talk to a human', 'sentient-ai'),
                'basedOn' => esc_html__('Based on:', 'sentient-ai'),
                'sentimentFrustrated' => esc_html__('Frustrated', 'sentient-ai'),
                'sentimentConfused' => esc_html__('Confused', 'sentient-ai'),
                'sentimentUrgent' => esc_html__('Urgent', 'sentient-ai'),
                'sentimentHappy' => esc_html__('Happy', 'sentient-ai'),
                'sentimentNeutral' => esc_html__('Neutral', 'sentient-ai'),
                'preChatTitle' => esc_html__('Before we start', 'sentient-ai'),
                'preChatDesc'  => esc_html__('Please introduce yourself', 'sentient-ai'),
                'preChatNamePlaceholder' => esc_html__('Your name', 'sentient-ai'),
                'preChatEmailPlaceholder' => esc_html__('Your email', 'sentient-ai'),
                'preChatStart' => esc_html__('Start Chat', 'sentient-ai'),
                'preChatNameError' => esc_html__('Please enter your name', 'sentient-ai'),
                'preChatEmailError' => esc_html__('Please enter a valid email', 'sentient-ai'),
            ],
            'translatedStrings' => $translated_strings,
        ]);
    }

    /**
     * Get quick replies from settings
     *
     * @return array
     */
    private static function get_quick_replies() {
        $raw = \get_option('sentient_ai_quick_replies', '');
        if (empty($raw)) {
            return [];
        }

        $replies = array_filter(array_map('trim', explode("\n", $raw)));
        return array_slice($replies, 0, 5);
    }

    private static function get_canned_responses() {
        $raw = \get_option('sentient_ai_canned_responses', '');
        if (empty($raw)) {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * AJAX handler to get FAQ data for local brain
     */
    public static function ajax_get_local_faqs() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(\wp_unslash($_POST['nonce'])), 'sentient_ai_query_nonce')) {
            wp_send_json_error('Security check failed.');
        }

        // Rate limit: 10 requests per minute per IP for unauthenticated users
        if (!is_user_logged_in()) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''));
            $rate_key = 'sentient_ai_faq_rate_' . md5($ip);
            $count = (int) get_transient($rate_key);
            if ($count >= 10) {
                wp_send_json_error('Rate limit exceeded. Please try again later.');
            }
            set_transient($rate_key, $count + 1, 60);
        }

        $faqs = \get_posts([
            'post_type'      => 'sentient_ai_faq',
            'posts_per_page' => 50,
            'post_status'    => 'publish',
        ]);

        $data = [];
        foreach ($faqs as $faq) {
            $keywords = \get_post_meta($faq->ID, '_sentient_ai_faq_keywords', true);
            $data[] = [
                'id'       => $faq->ID,
                'title'    => $faq->post_title,
                'content'  => \wp_strip_all_tags($faq->post_content),
                'keywords' => $keywords,
            ];
        }

        wp_send_json_success($data);
    }

    /**
     * AJAX: Fetch translated UI strings for a language (used on language switch).
     * Public endpoint — visitors need it. Reuses the 1-hour cached
     * get_all_ui_translations() so repeated switches are fast.
     */
    public static function ajax_get_chat_translations() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentient_ai_query_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $lang = strtolower(sanitize_text_field(wp_unslash($_POST['lang'] ?? '')));
        if ('' === $lang || 'en' === $lang || !\SentientAi\Language_Handler::is_multilingual_enabled()) {
            wp_send_json_error('Invalid language');
        }

        $translations = \SentientAi\Language_Handler::get_all_ui_translations($lang);

        wp_send_json_success($translations);
    }

    /**
     * Add WooCommerce product context to AI responses
     */
    public static function add_woo_context($context, $query) {
        if (!class_exists('WooCommerce')) {
            return $context;
        }

        // Check if query is product-related
        if (preg_match('/product|price|buy|cart|order|shipping/i', $query)) {
            $cart = WC()->cart;
            if ($cart && !$cart->is_empty()) {
                $context .= "\n\n[Cart Info]: " . $cart->get_cart_contents_count() . " items, subtotal: " . $cart->get_cart_subtotal();
            }
        }

        return $context;
    }

    public static function should_render_chatbot() {
        $rule_type = get_option('sentient_ai_page_rule_type', 'show_all');
        $rule_pages = get_option('sentient_ai_page_rule_pages', '');
        $rule_roles = get_option('sentient_ai_page_rule_roles', '');

        if ($rule_roles === 'logged_in' && !is_user_logged_in()) {
            return false;
        }
        if ($rule_roles === 'logged_out' && is_user_logged_in()) {
            return false;
        }

        // Business hours check
        $bh_raw = get_option('sentient_ai_business_hours', '');
        if (!empty($bh_raw)) {
            $bh = json_decode($bh_raw, true);
            if (!empty($bh['enabled'])) {
                $tz = wp_timezone();
                $current_day = intval((new \DateTime('now', $tz))->format('w'));
                $current_time = (new \DateTime('now', $tz))->format('H:i');
                $open = $bh['open'] ?? '09:00';
                $close = $bh['close'] ?? '17:00';
                $days = $bh['days'] ?? [1, 2, 3, 4, 5];
                if (!in_array($current_day, $days, true)) {
                    return false;
                }
                if ($current_time < $open || $current_time > $close) {
                    return false;
                }
            }
        }

        if ($rule_type !== 'show_all' && !empty($rule_pages)) {
            $lines = array_filter(array_map('trim', explode("\n", $rule_pages)));
            $current_url = trailingslashit(untrailingslashit(filter_input(INPUT_SERVER, 'REQUEST_URI', FILTER_SANITIZE_URL)));
            $current_path = wp_parse_url($current_url, PHP_URL_PATH) ?: '';
            $current_id = get_queried_object_id();
            $matched = false;

            foreach ($lines as $line) {
                if (is_numeric($line) && (int) $line === $current_id) {
                    $matched = true;
                    break;
                }
                $line_path = '/' . ltrim($line, '/');
                if (strpos($current_path, $line_path) !== false) {
                    $matched = true;
                    break;
                }
            }

            if ($rule_type === 'show_selected' && !$matched) {
                return false;
            }
            if ($rule_type === 'hide_selected' && $matched) {
                return false;
            }
        }

        return true;
    }

    public static function inject_chatbot_ui() {
        if (!get_option('sentient_ai_assistant_enabled')) {
            return;
        }

        if (!self::should_render_chatbot()) {
            return;
        }

        $chat_position = get_option('sentient_ai_chat_position', 'right');
        $container_classes = 'sentientai-chatbot-hidden';
        if ('left' === $chat_position) {
            $container_classes .= ' sentientai-position-left';
        } else {
            $container_classes .= ' sentientai-position-right';
        }

        ?>
        <div id="sentientai-chatbot-container" class="<?php echo esc_attr($container_classes); ?>">
            <div id="sentientai-chat-window">
                <div id="sentientai-chat-header">
                    <div class="sentientai-header-content">
                        <span class="sentientai-status-dot"></span>
                        <span class="sentientai-header-title"><?php esc_html_e('Chat with us', 'sentient-ai'); ?></span>
                        <span class="sentientai-ai-badge" title="<?php esc_attr_e('AI-Powered Assistant', 'sentient-ai'); ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 2L2 7l10 5 10-5-10-5z"></path>
                                <path d="M2 17l10 5 10-5"></path>
                                <path d="M2 12l10 5 10-5"></path>
                            </svg>
                            <span class="sentientai-ai-text"><?php esc_html_e('AI', 'sentient-ai'); ?></span>
                        </span>
                    </div>
                    <div class="sentientai-header-actions">
                        <?php $wa = get_option('sentient_ai_whatsapp_number', ''); if ($wa): ?>
                        <a href="https://wa.me/<?php echo esc_attr(preg_replace('/[^0-9]/', '', $wa)); ?>" target="_blank" rel="noopener noreferrer" class="sentientai-header-action" title="WhatsApp" style="padding:4px 6px;font-size:0;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                        </a>
                        <?php endif; ?>
                        <?php $fb = get_option('sentient_ai_messenger_link', ''); if ($fb): ?>
                        <a href="<?php echo esc_url($fb); ?>" target="_blank" rel="noopener noreferrer" class="sentientai-header-action" title="Messenger" style="padding:4px 6px;font-size:0;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 0C5.373 0 0 4.975 0 11.111c0 3.497 1.745 6.616 4.472 8.652V24l4.086-2.242c1.09.301 2.246.464 3.442.464 6.627 0 12-4.974 12-11.111C24 4.975 18.627 0 12 0z"/></svg>
                        </a>
                        <?php endif; ?>
                        <button id="sentientai-export-button" type="button" class="sentientai-header-action" aria-label="<?php esc_attr_e('Export chat as text file', 'sentient-ai'); ?>"><?php esc_html_e('Export', 'sentient-ai'); ?></button>
                        <button id="sentientai-clear-button" type="button" class="sentientai-header-action" aria-label="<?php esc_attr_e('Clear chat history', 'sentient-ai'); ?>"><?php esc_html_e('Clear', 'sentient-ai'); ?></button>
                        <?php if ( \SentientAi\Language_Handler::is_multilingual_enabled() ) : ?>
                        <select id="sentientai-language-select" class="sentientai-header-action sentientai-language-select" aria-label="<?php esc_attr_e('Select language', 'sentient-ai'); ?>">
                            <?php foreach ( \SentientAi\Language_Handler::get_available_languages() as $lang_code => $lang_name ) : ?>
                                <option value="<?php echo esc_attr($lang_code); ?>" <?php selected(\SentientAi\Language_Handler::get_default_language(), $lang_code); ?>><?php echo esc_html($lang_name); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php endif; ?>
                        <button id="sentientai-close-button" type="button" aria-label="<?php esc_attr_e('Close Chatbot', 'sentient-ai'); ?>">×</button>
                    </div>
                </div>
                <?php if ( get_option('sentient_ai_show_privacy_notice', true) ) : ?>
                <div id="sentientai-privacy-notice">
                    <svg class="sentientai-info-icon" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <span class="sentientai-privacy-text">
                        <?php
                        $custom_privacy = get_option('sentient_ai_privacy_notice_text', '');
                        $default_privacy = \SentientAi\Site_Brain::default_privacy_notice();
                        echo esc_html($custom_privacy ? $custom_privacy : $default_privacy);
                        ?>
                        <?php
                        $privacy_url = get_option('sentient_ai_privacy_policy_url', get_privacy_policy_url());
                        if ( $privacy_url ) :
                        ?>
                            <a href="<?php echo esc_url($privacy_url); ?>" target="_blank" rel="noopener noreferrer" class="sentientai-privacy-link">
                                <?php esc_html_e('Learn more', 'sentient-ai'); ?>
                            </a>
                        <?php endif; ?>
                    </span>
                </div>
                <?php endif; ?>
                <?php if ( get_option('sentient_ai_pre_chat_enabled', false) ) : ?>
                <div id="sentientai-pre-chat-form">
                    <div style="padding:20px;text-align:center;">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="var(--sentientai-primary)" stroke-width="1.5" style="margin-bottom:8px;"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <h3 style="margin:0 0 4px;font-size:16px;color:#1e293b;"><?php esc_html_e('Before we start', 'sentient-ai'); ?></h3>
                        <p style="margin:0 0 16px;font-size:13px;color:#94a3b8;"><?php esc_html_e('Please introduce yourself', 'sentient-ai'); ?></p>
                        <div style="display:flex;flex-direction:column;gap:10px;">
                            <?php if ( get_option('sentient_ai_pre_chat_name', true) ) : ?>
                            <input type="text" id="sentientai-pre-chat-name" placeholder="<?php esc_attr_e('Your name', 'sentient-ai'); ?>" style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none;" />
                            <?php endif; ?>
                            <?php if ( get_option('sentient_ai_pre_chat_email', true) ) : ?>
                            <input type="email" id="sentientai-pre-chat-email" placeholder="<?php esc_attr_e('Your email', 'sentient-ai'); ?>" style="width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;outline:none;" />
                            <?php endif; ?>
                            <button id="sentientai-pre-chat-submit" style="width:100%;padding:10px;background:linear-gradient(135deg,var(--sentientai-header),var(--sentientai-primary));color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer;">
                                <?php esc_html_e('Start Chat', 'sentient-ai'); ?>
                            </button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <div id="sentientai-messages" role="log" aria-live="polite" aria-relevant="additions text"></div>
                <div id="sentientai-input-area">
                    <input type="text" id="sentientai-user-input" placeholder="<?php esc_attr_e('Type your question...', 'sentient-ai'); ?>" aria-label="<?php esc_attr_e('Type your question here', 'sentient-ai'); ?>" />
                    <button id="sentientai-send-button" aria-label="<?php esc_attr_e('Send message', 'sentient-ai'); ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="22" y1="2" x2="11" y2="13"></line>
                            <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                        </svg>
                    </button>
                </div>
            </div>

            <button id="sentientai-toggle-button" aria-label="<?php esc_attr_e('Open Chatbot', 'sentient-ai'); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" class="bi bi-chat-left-text" viewBox="0 0 16 16" role="img" aria-hidden="true">
                    <path d="M14 1a1 1 0 0 1 1 1v11.586l-2.293-2.293A1 1 0 0 0 12 11H2a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1h12z" />
                    <path d="M3 3h10v1H3V3zm0 2h10v1H3V5zm0 2h7v1H3V7z" />
                </svg>
                <span class="sentientai-pulse-ring"></span>
            </button>
        </div>
        <?php
    }
}
