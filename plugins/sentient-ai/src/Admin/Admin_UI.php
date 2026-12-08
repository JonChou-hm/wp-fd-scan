<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Admin_UI {

    public static function sanitize_checkbox($value) {
        return !empty($value) ? 1 : 0;
    }

    public static function sanitize_text_setting($value) {
        return sanitize_text_field($value);
    }

    public static function sanitize_welcome_message($value) {
        return sanitize_textarea_field($value);
    }

    public static function sanitize_default_language($value) {
        $code = strtolower(sanitize_text_field($value));
        return \SentientAi\Language_Handler::normalize_language($code);
    }

    public static function sanitize_available_languages($value) {
        $all   = \SentientAi\Language_Handler::get_supported_languages();
        $lines = array_filter(array_map('trim', explode("\n", (string) $value)));
        $out   = [];

        foreach ($lines as $line) {
            $code = strtolower($line);
            if (isset($all[$code]) && !in_array($code, $out, true)) {
                $out[] = $code;
            }
        }

        $default = \SentientAi\Language_Handler::get_default_language();
        if (!in_array($default, $out, true)) {
            array_unshift($out, $default);
        }

        return implode("\n", $out);
    }

    public static function sanitize_translations($value) {
        if (empty($value)) {
            return '';
        }
        $data = json_decode($value, true);
        if (!is_array($data)) {
            return '';
        }
        $sanitized = [];
        foreach ($data as $lang => $strings) {
            $lang = strtolower(sanitize_text_field($lang));
            if (!is_array($strings)) {
                continue;
            }
            $sanitized[$lang] = [];
            foreach ($strings as $key => $val) {
                $key = sanitize_text_field($key);
                if (is_string($val)) {
                    $sanitized[$lang][$key] = sanitize_text_field($val);
                } elseif (is_array($val)) {
                    $sanitized[$lang][$key] = array_map('sanitize_text_field', $val);
                }
            }
        }
        return wp_json_encode($sanitized);
    }

    public static function sanitize_provider($value) {
        $allowed = ['openai', 'claude', 'gemini', 'openrouter', 'huggingface'];
        if (empty($value)) {
            return get_option('sentient_ai_ai_provider', 'openai');
        }
        return in_array($value, $allowed, true) ? $value : 'openai';
    }

    public static function sanitize_chat_position($value) {
        $allowed = ['right', 'left'];
        return in_array($value, $allowed, true) ? $value : 'right';
    }

    public static function sanitize_canned_responses($value) {
        if (empty($value)) {
            return '';
        }
        $decoded = json_decode($value, true);
        if (!is_array($decoded)) {
            return '';
        }
        $sanitized = [];
        foreach ($decoded as $item) {
            if (isset($item['label'], $item['response'])) {
                $sanitized[] = [
                    'label'    => sanitize_text_field($item['label']),
                    'response' => sanitize_textarea_field($item['response']),
                ];
            }
        }
        return wp_json_encode($sanitized);
    }

    public static function sanitize_business_hours($value) {
        if (empty($value)) {
            return '';
        }
        $data = json_decode($value, true);
        if (!is_array($data)) {
            return '';
        }
        $sanitized = [
            'enabled' => !empty($data['enabled']),
            'open'    => preg_match('/^\d{2}:\d{2}$/', $data['open'] ?? '') ? $data['open'] : '09:00',
            'close'   => preg_match('/^\d{2}:\d{2}$/', $data['close'] ?? '') ? $data['close'] : '17:00',
            'days'    => [],
        ];
        if (!empty($data['days']) && is_array($data['days'])) {
            foreach ($data['days'] as $d) {
                $day = intval($d);
                if ($day >= 0 && $day <= 6) {
                    $sanitized['days'][] = $day;
                }
            }
        }
        return wp_json_encode($sanitized);
    }

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_settings_page']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_notices', [__CLASS__, 'maybe_show_ai_key_notice']);
        add_action('admin_notices', [__CLASS__, 'maybe_show_api_error_notice']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_filter('default_title', [__CLASS__, 'set_default_faq_title'], 10, 2);
        add_filter('default_content', [__CLASS__, 'set_default_faq_content'], 10, 2);
        add_filter('wp_redirect', [__CLASS__, 'preserve_settings_tab'], 10, 2);
        add_filter('plugin_action_links_' . SENTIENTAI_ASSISTANT_BASENAME, [__CLASS__, 'add_plugins_page_link']);
        add_action('admin_post_sentientai_quick_settings', [__CLASS__, 'handle_quick_settings']);
        add_action('wp_ajax_sentientai_help_search', [__CLASS__, 'handle_help_search']);
        add_action('wp_ajax_sentientai_dismiss_error', [__CLASS__, 'handle_dismiss_error']);
        add_action('wp_ajax_sentient_ai_export_settings', [__CLASS__, 'ajax_export_settings']);
        add_action('wp_ajax_sentient_ai_import_settings', [__CLASS__, 'ajax_import_settings']);
        add_action('wp_ajax_sentientai_clear_debug_errors', [__CLASS__, 'ajax_clear_debug_errors']);

        // Token & Cost Chart
        add_action('wp_ajax_sentientai_usage_chart_data', [__CLASS__, 'ajax_usage_chart_data']);
        add_action('wp_ajax_sentientai_export_usage', [__CLASS__, 'ajax_export_usage']);

        // Conversation Export
        add_action('wp_ajax_sentient_ai_export_conversations_csv', [__CLASS__, 'ajax_export_conversations_csv']);
        add_action('wp_ajax_sentient_ai_export_conversations_pdf', [__CLASS__, 'ajax_export_conversations_pdf']);

        // Query Charts
        add_action('wp_ajax_sentientai_query_chart_data', [__CLASS__, 'ajax_query_chart_data']);
        add_action('wp_ajax_sentientai_faq_ai_chart_data', [__CLASS__, 'ajax_faq_ai_chart_data']);
        add_action('wp_ajax_sentientai_top_queries_data', [__CLASS__, 'ajax_top_queries_data']);
        add_action('wp_ajax_sentientai_sentiment_chart_data', [__CLASS__, 'ajax_sentiment_chart_data']);
        add_action('wp_ajax_sentientai_sentiment_timeline_data', [__CLASS__, 'ajax_sentiment_timeline_data']);
        add_action('wp_ajax_sentientai_topic_frequency_data', [__CLASS__, 'ajax_topic_frequency_data']);
        add_action('wp_ajax_sentientai_most_matched_faqs_data', [__CLASS__, 'ajax_most_matched_faqs_data']);
        add_action('wp_ajax_sentientai_language_chart_data', [__CLASS__, 'ajax_language_chart_data']);

        // Translated UI Strings
        add_action('wp_ajax_sentientai_get_ui_translations', [__CLASS__, 'ajax_get_ui_translations']);
        add_action('wp_ajax_sentientai_save_ui_translation', [__CLASS__, 'ajax_save_ui_translation']);
        add_action('wp_ajax_sentientai_clear_ui_translations', [__CLASS__, 'ajax_clear_ui_translations']);
        add_action('wp_ajax_sentientai_translate_ui_strings', [__CLASS__, 'ajax_translate_ui_strings']);
    }

    public static function handle_quick_settings() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['sentientai_quick_nonce'] ?? '', 'sentientai_quick_settings')) {
            wp_die('Security check failed');
        }
        update_option('sentient_ai_assistant_enabled', isset($_POST['sentient_ai_assistant_enabled']) ? 1 : 0);
        if (!empty($_POST['sentient_ai_ai_provider'])) {
            update_option('sentient_ai_ai_provider', sanitize_text_field(wp_unslash($_POST['sentient_ai_ai_provider'])));
        }
        if (!empty($_POST['sentient_ai_widget_position'])) {
            update_option('sentient_ai_widget_position', sanitize_text_field(wp_unslash($_POST['sentient_ai_widget_position'])));
        }
        wp_safe_redirect(admin_url('admin.php?page=sentientai-assistant-settings&updated=1'));
        exit;
    }

    public static function handle_help_search() {
        check_ajax_referer('sentientai_help_search', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        $query = sanitize_text_field(wp_unslash($_POST['query'] ?? ''));
        if (empty($query)) {
            wp_send_json_error('Empty query');
        }

        // Local FAQ knowledge base (no external API calls)
        $docs = [
            ['q' => 'setup enable quick start', 'a' => 'Go to Dashboard > Quick Settings. Toggle "Enable Chatbot" on, select your AI Provider, and save. Then go to Settings > Providers to add your API key.'],
            ['q' => 'api key provider openai claude gemini', 'a' => 'Go to Settings > Providers tab. Select your provider dropdown. Paste your API key. OpenAI: platform.openai.com | Claude: console.anthropic.com | Gemini: aistudio.google.com | OpenRouter: openrouter.ai | HuggingFace: huggingface.co/settings/tokens'],
            ['q' => 'widget position color bubble', 'a' => 'Go to Settings > Widget tab. Change position (bottom-right/left), set colors, customize greeting message and bubble label. Set which pages show the chatbot.'],
            ['q' => 'faq training knowledge base', 'a' => 'Go to Training > FAQ tab. Add Q&A pairs manually or bulk import. FAQs are the primary knowledge base. You can also train from existing pages/posts.'],
            ['q' => 'memory conversation history', 'a' => 'Enable Memory in Settings > Features > Memory tab. Conversations stored in your WordPress database. View history in Analytics > Conversations.'],
            ['q' => 'autopilot automatic ai answers', 'a' => 'Enable Autopilot in Settings > Features > Autopilot tab. AI generates answers when no FAQ match is found. Combine with Glass Box for transparency.'],
            ['q' => 'glass box source transparency', 'a' => 'Enable Glass Box in Settings > Features > Glass Box tab. Shows users the source page/FAQ for each answer. Builds trust.'],
            ['q' => 'privacy gdpr data', 'a' => 'All data stays on your WordPress site. No external tracking. Configure retention in Settings > Privacy tab. GDPR compliant.'],
            ['q' => 'woocommerce product order', 'a' => 'Enable in Settings > Features > WooCommerce tab. Chatbot answers product questions, checks order status. Requires WooCommerce plugin.'],
            ['q' => 'vector database semantic search pinecone supabase', 'a' => 'Configure in Tools > Vector DB tab. Supports Local MySQL (free, 10K posts), Pinecone (cloud), Supabase (pgvector). Auto-indexes posts/pages/FAQs.'],
            ['q' => 'mcp model context protocol external ai', 'a' => 'Configure in Tools > MCP tab. Connects Claude Desktop, Cursor, and other AI tools to your knowledge base via REST API.'],
            ['q' => 'analytics logs queries conversations', 'a' => 'Go to Analytics tab. Query Logs show all questions/responses. Conversations shows full sessions. Usage Stats track daily volume. Export data available.'],
            ['q' => 'embed wordpress installation', 'a' => 'Auto-loads via WordPress hook — no manual code needed. For manual embed, add JS snippet to theme. Compatible with Elementor, Divi, Beaver Builder.'],
            ['q' => 'troubleshoot error not working', 'a' => '1) Check enabled in Dashboard. 2) Verify API key. 3) Check provider API status. 4) Train more FAQs. 5) Check page visibility settings. 6) Check PHP error log.'],
            ['q' => 'roles access permission admin', 'a' => 'Configure in Settings > Features > Role Limits. Set limits for admin/editor/subscriber. Control who views analytics and modifies settings.'],
            ['q' => 'calendly appointment booking', 'a' => 'Enable in Settings > Features > Calendly tab. Enter your Calendly URL. Chatbot schedules meetings directly from chat.'],
            ['q' => 'content aware page context', 'a' => 'Enable in Settings > Features > Content-Aware tab. Chatbot reads current page content for relevant answers. Great for product pages and docs.'],
            ['q' => 'empathy emotional tone', 'a' => 'Enable in Settings > Features > Empathy tab. Detects user frustration and adjusts tone. Useful for support and healthcare sites.'],
            ['q' => 'page rules show hide specific', 'a' => 'Configure in Settings > Features > Page Rules. Show/hide on specific pages. Set different greetings per page. URL pattern rules.'],
            ['q' => 'dashboard overview stats', 'a' => 'Dashboard shows: Total Queries, Today count, Sessions, FAQ count. Quick Settings with Enable toggle, Provider, Widget Position. System Status and Quick Actions.'],
        ];
        $keywords = explode(' ', strtolower($query));
        $best_match = null;
        $best_score = 0;
        foreach ($docs as $doc) {
            $score = 0;
            foreach ($keywords as $kw) {
                if (strlen($kw) < 2) continue;
                if (strpos($doc['q'], $kw) !== false) $score += 2;
                if (strpos($doc['a'], $kw) !== false) $score += 1;
            }
            if ($score > $best_score) {
                $best_score = $score;
                $best_match = $doc;
            }
        }
        $contact = '<div class="sai-help-contact"><span>Still stuck?</span><a class="sai-help-contact-btn sai-help-contact-email" href="mailto:info@dynamicweblab.com">Email us</a><a class="sai-help-contact-btn sai-help-contact-wa" href="https://wa.me/971581812436" target="_blank">WhatsApp us</a></div>';
        $answer = $best_match && $best_score > 0
            ? $best_match['a']
            : 'I can help with: Setup, API Keys, Widget, FAQs, Memory, Autopilot, Glass Box, Privacy, WooCommerce, Vector DB, MCP, Analytics, Embedding, Troubleshooting, Roles, Calendly, Content-Aware, Empathy, Page Rules. Try asking about any of these topics!' . $contact;

        wp_send_json_success(['answer' => $answer]);
    }

    public static function add_plugins_page_link($links) {
        $dashboard_url = admin_url('admin.php?page=sentientai-assistant-settings');
        $settings_url = admin_url('admin.php?page=sentientai-settings');
        $dashboard_link = '<a href="' . esc_url($dashboard_url) . '">' . esc_html__('Dashboard', 'sentient-ai') . '</a>';
        $settings_link = '<a href="' . esc_url($settings_url) . '">' . esc_html__('Settings', 'sentient-ai') . '</a>';
        array_unshift($links, $dashboard_link, $settings_link);
        return $links;
    }

    public static function preserve_settings_tab($location, $status) {
        if (isset($_POST['sentientai_active_tab'])) {
            $tab = sanitize_key(wp_unslash($_POST['sentientai_active_tab']));
            if (strpos($location, 'sentientai-settings') !== false) {
                $location = remove_query_arg('tab', $location);
                $location = add_query_arg('tab', $tab, $location);
            }
        }
        return $location;
    }

    public static function add_settings_page() {
        add_menu_page(
            __('Sentient AI Chatbot', 'sentient-ai'),
            __('Sentient AI', 'sentient-ai'),
            'manage_options',
            'sentientai-assistant-settings',
            [__CLASS__, 'render_dashboard_page'],
            'dashicons-format-chat',
            60
        );

        // Dashboard (default page)
        add_submenu_page(
            'sentientai-assistant-settings',
            __('Dashboard', 'sentient-ai'),
            __('Dashboard', 'sentient-ai'),
            'manage_options',
            'sentientai-assistant-settings',
            [__CLASS__, 'render_dashboard_page']
        );

        // Settings
        add_submenu_page(
            'sentientai-assistant-settings',
            __('Settings', 'sentient-ai'),
            __('Settings', 'sentient-ai'),
            'manage_options',
            'sentientai-settings',
            [__CLASS__, 'render_settings_page']
        );

        // Analytics group
        add_submenu_page(
            'sentientai-assistant-settings',
            __('Analytics', 'sentient-ai'),
            __('Analytics', 'sentient-ai'),
            'manage_options',
            'sentientai-analytics',
            [__CLASS__, 'render_analytics_page']
        );

        // Training group
        add_submenu_page(
            'sentientai-assistant-settings',
            __('Training', 'sentient-ai'),
            __('Training', 'sentient-ai'),
            'manage_options',
            'sentientai-training',
            [__CLASS__, 'render_training_page']
        );

        // Tools group
        add_submenu_page(
            'sentientai-assistant-settings',
            __('Tools', 'sentient-ai'),
            __('Tools', 'sentient-ai'),
            'manage_options',
            'sentientai-tools',
            [__CLASS__, 'render_tools_page']
        );

        // Setup & Usage group
        add_submenu_page(
            'sentientai-assistant-settings',
            __('Setup & Usage', 'sentient-ai'),
            __('Setup & Usage', 'sentient-ai'),
            'manage_options',
            'sentientai-setup-usage',
            [__CLASS__, 'render_setup_usage_page']
        );
    }

    public static function enqueue_assets() {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'sentientai-') === false) {
            return;
        }

        wp_enqueue_style(
            'sentientai-admin-css',
            plugins_url('../../assets/css/admin.css', __FILE__),
            [],
            defined('SENTIENTAI_ASSISTANT_VERSION') ? SENTIENTAI_ASSISTANT_VERSION : '1.0'
        );

        // Only load JS on settings, dashboard, and analytics pages
        if (strpos($screen->id, 'sentientai-settings') !== false || strpos($screen->id, 'sentientai-assistant-settings') !== false || strpos($screen->id, 'sentientai-analytics') !== false) {
            wp_enqueue_script(
                'sentientai-admin-js',
                plugins_url('../../assets/js/admin.js', __FILE__),
                ['jquery'],
                defined('SENTIENTAI_ASSISTANT_VERSION') ? SENTIENTAI_ASSISTANT_VERSION : '1.0',
                true
            );
            $checkbox_settings = [
                'sentient_ai_assistant_enabled',
                'sentient_ai_enable_file_logging',
                'sentient_ai_show_privacy_notice',
                'sentient_ai_chat_history_enabled',
                'sentient_ai_show_confidence',
                'sentient_ai_show_sources',
                'sentient_ai_empathy_enabled',
                'sentient_ai_show_sentiment',
                'sentient_ai_pre_chat_enabled',
                'sentient_ai_pre_chat_name',
                'sentient_ai_pre_chat_email',
                'sentient_ai_content_aware_enabled',
                'sentient_ai_proactive_enabled',
                'sentient_ai_role_limit_enabled',
                'sentient_ai_calendly_enabled',
                'sentient_ai_learning_enabled',
                'sentient_ai_auto_faq_enabled',
                'sentient_ai_autopilot_enabled',
                'sentient_ai_local_brain_enabled',
                'sentient_ai_privacy_mode',
                'sentient_ai_woo_product_info',
                'sentient_ai_woo_order_status',
                'sentient_ai_woo_recommendations',
                'sentient_ai_woo_cart_info',
                'sentient_ai_woo_webhooks_enabled',
                'sentient_ai_vibe_search_enabled',
                'sentient_ai_visual_shop_enabled',
                'sentient_ai_gift_concierge_enabled',
                'sentient_ai_delete_data_on_uninstall',
                'sentient_ai_multilingual_enabled',
                'sentient_ai_auto_translate_content',
            ];
            $checkbox_values = [];
            foreach ($checkbox_settings as $setting) {
                $checkbox_values[$setting] = (bool) get_option($setting);
            }
            wp_localize_script('sentientai-admin-js', 'sentientaiAdminSettings', [
                'provider'        => get_option('sentient_ai_ai_provider'),
                'checkboxValues'  => $checkbox_values,
                'chartNonce'      => wp_create_nonce('sentientai_chart_nonce'),
                'exportNonce'     => wp_create_nonce('sentientai_export_nonce'),
                'transNonce'      => wp_create_nonce('sentientai_trans_nonce'),
            ]);
            wp_localize_script('sentientai-admin-js', 'sentientAiImportExport', [
                'nonces' => [
                    'export' => wp_create_nonce('sentient_ai_export_nonce'),
                    'import' => wp_create_nonce('sentient_ai_import_nonce'),
                ],
            ]);

            // Inline script for log display toggling
            wp_add_inline_script('sentientai-admin-js', "
            document.addEventListener('DOMContentLoaded', function() {
                document.querySelectorAll('.sai-show-more').forEach(function(link) {
                    link.addEventListener('click', function(e) {
                        e.preventDefault();
                        var logId = this.dataset.logId;
                        document.getElementById(logId + '-full').style.display = 'block';
                        document.getElementById(logId + '-short').style.display = 'none';
                    });
                });

                document.querySelectorAll('.sai-show-less').forEach(function(link) {
                    link.addEventListener('click', function(e) {
                        e.preventDefault();
                        var logId = this.dataset.logId;
                        document.getElementById(logId + '-full').style.display = 'none';
                        document.getElementById(logId + '-short').style.display = 'block';
                    });
                });

                // Settings Export
                var exportBtn = document.getElementById('sai-export-settings');
                if (exportBtn) {
                    exportBtn.addEventListener('click', function() {
                        var form = document.createElement('form');
                        form.method = 'POST';
                        form.action = ajaxurl;
                        form.target = '_blank';

                        var actionInput = document.createElement('input');
                        actionInput.type = 'hidden';
                        actionInput.name = 'action';
                        actionInput.value = 'sentient_ai_export_settings';
                        form.appendChild(actionInput);

                        var nonceInput = document.createElement('input');
                        nonceInput.type = 'hidden';
                        nonceInput.name = 'nonce';
                        nonceInput.value = sentientAiImportExport.nonces.export;
                        form.appendChild(nonceInput);

                        document.body.appendChild(form);
                        form.submit();
                        document.body.removeChild(form);
                    });
                }

                // Settings Import
                var importBtn = document.getElementById('sai-import-settings');
                var importFile = document.getElementById('sai-import-file');
                var importStatus = document.getElementById('sai-import-status');

                if (importBtn && importFile) {
                    importBtn.addEventListener('click', function() {
                        importFile.click();
                    });

                    importFile.addEventListener('change', function() {
                        if (this.files.length === 0) return;

                        var formData = new FormData();
                        formData.append('action', 'sentient_ai_import_settings');
                        formData.append('nonce', sentientAiImportExport.nonces.import);
                        formData.append('sai_import_file', this.files[0]);

                        importStatus.style.display = 'block';
                        importStatus.innerHTML = '<p style=\"color:#64748b;\">Importing...</p>';

                        fetch(ajaxurl, {
                            method: 'POST',
                            body: formData,
                        })
                        .then(function(response) { return response.json(); })
                        .then(function(data) {
                            if (data.success) {
                                importStatus.innerHTML = '<p style=\"color:#16a34a;font-weight:600;\">' + data.data.message + '</p>';
                            } else {
                                importStatus.innerHTML = '<p style=\"color:#dc2626;font-weight:600;\">Error: ' + data.data + '</p>';
                            }
                        })
                        .catch(function(err) {
                            importStatus.innerHTML = '<p style=\"color:#dc2626;font-weight:600;\">Import failed: ' + err.message + '</p>';
                        });

                        importFile.value = '';
                    });
                }

                // UI Translations Management
                var transLang = document.getElementById('sentientai-ui-trans-lang');
                var transFields = document.getElementById('sentientai-ui-trans-fields');
                var transWelcome = document.getElementById('sentientai-ui-trans-welcome');
                var transPlaceholder = document.getElementById('sentientai-ui-trans-placeholder');
                var transQuick = document.getElementById('sentientai-ui-trans-quick');
                var transPrivacy = document.getElementById('sentientai-ui-trans-privacy');
                var transHeader = document.getElementById('sentientai-ui-trans-header');
                var transStatus = document.getElementById('sentientai-ui-trans-status');

                if (transLang) {
                    var transNonce = (typeof sentientaiAdminSettings !== 'undefined') ? sentientaiAdminSettings.transNonce : '';

                    function showTransStatus(msg, isError) {
                        if (!transStatus) return;
                        transStatus.style.display = 'block';
                        transStatus.innerHTML = '<p style=\"color:' + (isError ? '#dc2626' : '#16a34a') + ';font-weight:600;\">' + msg + '</p>';
                        setTimeout(function() { transStatus.style.display = 'none'; }, 4000);
                    }

                    function loadTranslations(lang) {
                        if (!lang || lang === 'en') {
                            transFields.style.display = 'none';
                            return;
                        }
                        transFields.style.display = 'block';

                        // Show English defaults immediately so the fields are never
                        // empty while the AJAX request is in flight (or if it fails).
                        transWelcome.value = 'Hi! How can I help you today?';
                        transPlaceholder.value = 'Type your question...';
                        transQuick.value = '';
                        transPrivacy.value = 'This is an AI-powered assistant. Your messages may be processed by third-party AI services.';
                        transHeader.value = 'Chat with us';

                        jQuery.ajax({
                            url: ajaxurl,
                            method: 'POST',
                            data: { action: 'sentientai_get_ui_translations', nonce: transNonce, lang: lang },
                            success: function(res) {
                                if (res && res.success && res.data) {
                                    var d = res.data;
                                    transWelcome.value = d.welcome || '';
                                    transPlaceholder.value = d.placeholder || '';
                                    transQuick.value = d.quickReplies || '';
                                    transPrivacy.value = d.privacyNotice || '';
                                    transHeader.value = d.headerTitle || '';
                                }
                            }
                        });
                    }

                    transLang.addEventListener('change', function() {
                        if (!this.value) {
                            transFields.style.display = 'none';
                            return;
                        }
                        loadTranslations(this.value);
                    });

                    // Save button
                    var saveBtn = document.getElementById('sentientai-ui-trans-save');
                    if (saveBtn) {
                        saveBtn.addEventListener('click', function() {
                            var lang = transLang.value;
                            if (!lang || lang === 'en') return;
                            saveBtn.disabled = true;
                            saveBtn.textContent = 'Saving...';

                            var fields = {
                                welcome: transWelcome.value,
                                placeholder: transPlaceholder.value,
                                quickReplies: transQuick.value,
                                privacyNotice: transPrivacy.value,
                                headerTitle: transHeader.value
                            };

                            jQuery.post(ajaxurl, {
                                action: 'sentientai_save_ui_translation',
                                nonce: transNonce,
                                lang: lang,
                                fields: fields
                            }, function(res) {
                                saveBtn.disabled = false;
                                saveBtn.textContent = 'Save Translations';
                                if (res && res.success) {
                                    showTransStatus('Translations saved successfully.', false);
                                } else {
                                    var msg = (res && res.data) ? res.data : 'Save failed. Please try again.';
                                    showTransStatus(msg, true);
                                }
                            });
                        });
                    }

                    // Auto-Translate All: translate via the AI provider server-side and save.
                    var autoBtn = document.getElementById('sentientai-ui-trans-auto');
                    if (autoBtn) {
                        autoBtn.addEventListener('click', function() {
                            var lang = transLang.value;
                            if (!lang || lang === 'en') return;
                            autoBtn.disabled = true;
                            autoBtn.textContent = 'Translating...';

                            jQuery.post(ajaxurl, {
                                action: 'sentientai_translate_ui_strings',
                                nonce: transNonce,
                                lang: lang
                            }, function(res) {
                                autoBtn.disabled = false;
                                autoBtn.textContent = 'Auto-Translate All';
                                if (res && res.success) {
                                    showTransStatus('Auto-translation complete.', false);
                                    loadTranslations(lang);
                                } else {
                                    var msg = (res && res.data) ? res.data : 'Auto-translate failed. Please try again.';
                                    showTransStatus(msg, true);
                                }
                            });
                        });
                    }

                    // Clear button
                    var clearBtn = document.getElementById('sentientai-ui-trans-clear');
                    if (clearBtn) {
                        clearBtn.addEventListener('click', function() {
                            var lang = transLang.value;
                            if (!lang || lang === 'en') return;
                            if (!confirm('Clear all translations for this language?')) return;
                            jQuery.post(ajaxurl, {
                                action: 'sentientai_clear_ui_translations',
                                nonce: transNonce,
                                lang: lang
                            }, function(res) {
                                if (res && res.success) {
                                    transWelcome.value = '';
                                    transPlaceholder.value = '';
                                    transQuick.value = '';
                                    transPrivacy.value = '';
                                    transHeader.value = '';
                                    showTransStatus('Translations cleared.', false);
                                }
                            });
                        });
                    }
                }
            });
            ");
        }
    }

    public static function register_settings() {
        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_assistant_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_enable_file_logging',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_show_privacy_notice',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_chat_history_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_chat_position',
            [
                'type'              => 'string',
                'sanitize_callback' => [__CLASS__, 'sanitize_chat_position'],
                'default'           => 'right',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_privacy_policy_url',
            [
                'type'              => 'string',
                'sanitize_callback' => 'esc_url_raw',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_privacy_notice_text',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_assistant_welcome_message',
            [
                'type'              => 'string',
                'sanitize_callback' => [__CLASS__, 'sanitize_welcome_message'],
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_context_size',
            [
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 5,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_show_confidence',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_show_sources',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_escalation_threshold',
            [
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 50,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_empathy_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_show_sentiment',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_frustration_threshold',
            [
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 3,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_custom_system_prompt',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_quick_replies',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_cost_per_1k',
            [
                'type'              => 'number',
                'sanitize_callback' => 'floatval',
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_cost_alert_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => false,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_cost_alert_threshold',
            [
                'type'              => 'number',
                'sanitize_callback' => 'floatval',
                'default'           => 10,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_cost_alert_period',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'monthly',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_pre_chat_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_pre_chat_name',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_pre_chat_email',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_canned_responses',
            [
                'type'              => 'string',
                'sanitize_callback' => [__CLASS__, 'sanitize_canned_responses'],
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_page_rule_type',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'show_all',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_page_rule_pages',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_page_rule_roles',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_content_aware_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_business_hours',
            [
                'type'              => 'string',
                'sanitize_callback' => [__CLASS__, 'sanitize_business_hours'],
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_proactive_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_proactive_delay',
            [
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 10,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_proactive_message',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_role_limit_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_role_limit_queries',
            [
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 50,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_calendly_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_calendly_url',
            [
                'type'              => 'string',
                'sanitize_callback' => 'esc_url_raw',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_banned_ips',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_banned_words',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_whatsapp_number',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_messenger_link',
            [
                'type'              => 'string',
                'sanitize_callback' => 'esc_url_raw',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_learning_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_auto_faq_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_autopilot_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_schema_auto_output',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_schema_default_type',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'Article',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_schema_validate_on_save',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_schema_provider',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'openai',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_local_brain_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_privacy_mode',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_delete_data_on_uninstall',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_multilingual_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_auto_translate_content',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_default_language',
            [
                'type'              => 'string',
                'sanitize_callback' => [__CLASS__, 'sanitize_default_language'],
                'default'           => 'en',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_available_languages',
            [
                'type'              => 'string',
                'sanitize_callback' => [__CLASS__, 'sanitize_available_languages'],
                'default'           => 'en',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_widget_theme',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'indigo',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_primary_color',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_hex_color',
                'default'           => '#6366f1',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_header_color',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_hex_color',
                'default'           => '#4f46e5',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_border_radius',
            [
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 12,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_woo_product_info',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_woo_order_status',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_woo_recommendations',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_woo_cart_info',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_woo_webhooks_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_woo_webhook_secret',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_vibe_search_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_visual_shop_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_visual_shop_domains',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => "instagram.com\npinterest.com",
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_gift_concierge_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_ai_provider',
            [
                'type'              => 'string',
                'sanitize_callback' => [__CLASS__, 'sanitize_provider'],
                'default'           => 'openai',
            ]
        );

        $text_fields = [
            'sentient_ai_assistant_api_key',
            'sentient_ai_claude_api_key',
            'sentient_ai_gemini_api_key',
            'sentient_ai_openrouter_api_key',
            'sentient_ai_openai_model',
            'sentient_ai_openai_assistant_id',
            'sentient_ai_claude_model',
            'sentient_ai_gemini_model',
            'sentient_ai_openrouter_model',
            'sentient_ai_huggingface_api_key',
            'sentient_ai_huggingface_model',
            'sentient_ai_claude_assistant_id',
            'sentient_ai_gemini_assistant_id',
            'sentient_ai_huggingface_assistant_id',
            'sentient_ai_embedding_model',
            'sentient_ai_openrouter_embedding_model',
            'sentient_ai_gemini_embedding_model',
            'sentient_ai_huggingface_embedding_model',
        ];

        foreach ($text_fields as $field) {
            register_setting(
                'sentient_ai_assistant_options',
                $field,
                [
                    'type'              => 'string',
                    'sanitize_callback' => [__CLASS__, 'sanitize_text_setting'],
                    'default'           => '',
                ]
            );
        }

        // Failover settings
        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_failover_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_failover_chain',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            ]
        );

        // Log cleanup settings
        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_log_cleanup_enabled',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 1,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_log_retention_days',
            [
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 90,
            ]
        );

        register_setting(
            'sentient_ai_assistant_options',
            'sentient_ai_cleanup_file_logs',
            [
                'type'              => 'boolean',
                'sanitize_callback' => [__CLASS__, 'sanitize_checkbox'],
                'default'           => 0,
            ]
        );
    }

    public static function render_dashboard_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }
        global $wpdb;

        $enabled = get_option('sentient_ai_assistant_enabled', 0);
        $provider = get_option('sentient_ai_ai_provider', 'openai');
        $widget_position = get_option('sentient_ai_widget_position', 'bottom-right');
        $api_key_map = [
            'openai'     => 'sentient_ai_assistant_api_key',
            'claude'     => 'sentient_ai_claude_api_key',
            'gemini'     => 'sentient_ai_gemini_api_key',
            'openrouter' => 'sentient_ai_openrouter_api_key',
            'huggingface'=> 'sentient_ai_huggingface_api_key',
        ];
        $api_key_set = !empty(get_option($api_key_map[$provider] ?? ''));

        $logs_table = $wpdb->prefix . 'sentient_ai_logs';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Real-time dashboard stats, cannot be cached
        $total_queries = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$logs_table}");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Real-time dashboard stats, cannot be cached
        $today_queries = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$logs_table} WHERE created_at >= %s",
            gmdate('Y-m-d 00:00:00')
        ));

        $faq_count = wp_count_posts('sentient_ai_faq');
        $faq_total = (int) ($faq_count->publish ?? 0);

        $conversations_table = $wpdb->prefix . 'sentient_ai_conversations';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Real-time dashboard stats, cannot be cached
        $total_sessions = (int) $wpdb->get_var("SELECT COUNT(DISTINCT session_id) FROM {$conversations_table}");

        ?>
        <div class="sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:8px"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                        <?php esc_html_e('Sentient AI Dashboard', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Overview of your AI chatbot performance', 'sentient-ai'); ?></p>
                </div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-settings')); ?>" class="sai-header-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 00.12-.61l-1.92-3.32a.488.488 0 00-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 00-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.07.62-.07.94s.02.64.07.94l-2.03 1.58a.49.49 0 00-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6A3.6 3.6 0 0115.6 12 3.611 3.611 0 0112 15.6z"/></svg>
                    <?php esc_html_e('Settings', 'sentient-ai'); ?>
                </a>
            </div>

            <?php
            $sai_status = \SentientAi\Setup_Wizard::get_setup_status();
            if (!$sai_status['all_done']) :
                $sai_setup_url = \SentientAi\Setup_Wizard::setup_url();
            ?>
            <div class="sai-card" style="border-left:4px solid #f59e0b;">
                <div class="sai-card-body" style="display:flex;align-items:center;gap:16px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="#f59e0b"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>
                    <div>
                        <strong style="color:#1e293b;"><?php esc_html_e('Your chatbot is not live yet', 'sentient-ai'); ?></strong>
                        <p style="margin:4px 0 0;font-size:13px;color:#64748b;">
                            <?php if (!$enabled) : ?>
                                <?php esc_html_e('The chat widget is off. You can turn it on in about a minute. No API key is needed.', 'sentient-ai'); ?>
                            <?php else : ?>
                                <?php esc_html_e('The chatbot has no answers yet. Build them from your own pages. No API key is needed.', 'sentient-ai'); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <a href="<?php echo esc_url($sai_setup_url); ?>" class="sai-btn sai-btn-primary" style="margin-left:auto;white-space:nowrap;">
                        <?php esc_html_e('Set up my chatbot', 'sentient-ai'); ?>
                    </a>
                </div>
            </div>
            <?php endif; ?>

            <div class="sai-stats">
                <div class="sai-stat">
                    <div class="sai-stat-icon indigo">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="12" width="4" height="9" rx="1"/><rect x="10" y="7" width="4" height="14" rx="1"/><rect x="17" y="3" width="4" height="18" rx="1"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($total_queries)); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Total Queries', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22,4 12,14.01 9,11.01"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($today_queries)); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Today', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon amber">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($total_sessions)); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Sessions', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon blue">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($faq_total)); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('FAQs', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <?php
            // Token & Cost stats
            $total_tokens = class_exists('SentientAi\Logger') ? \SentientAi\Logger::get_total_tokens('month') : 0;
            $total_cost = class_exists('SentientAi\Logger') ? \SentientAi\Logger::get_total_cost('month') : 0;
            $avg_latency = class_exists('SentientAi\Logger') ? \SentientAi\Logger::get_avg_latency('month') : 0;
            $provider_usage = class_exists('SentientAi\Logger') ? \SentientAi\Logger::get_usage_by_provider('month') : [];
            ?>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin-bottom:20px;">
                <div class="sai-card" style="border-left:4px solid #8b5cf6;">
                    <div style="padding:20px;">
                        <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
                            <div style="width:40px;height:40px;border-radius:10px;background:#f5f3ff;display:flex;align-items:center;justify-content:center;">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="#8b5cf6"><path d="M20 7h-4V4c0-1.1-.9-2-2-2h-4c-1.1 0-2 .9-2 2v3H4c-1.1 0-2 .9-2 2v11c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V9c0-1.1-.9-2-2-2zM10 4h4v3h-4V4z"/></svg>
                            </div>
                            <div>
                                <div style="font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.5px;"><?php esc_html_e('Tokens Used', 'sentient-ai'); ?></div>
                                <div style="font-size:24px;font-weight:700;color:#1e293b;"><?php echo esc_html(number_format($total_tokens)); ?></div>
                            </div>
                        </div>
                        <div style="font-size:11px;color:#94a3b8;"><?php esc_html_e('Last 30 days', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-card" style="border-left:4px solid #10b981;">
                    <div style="padding:20px;">
                        <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
                            <div style="width:40px;height:40px;border-radius:10px;background:#f0fdf4;display:flex;align-items:center;justify-content:center;">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="#10b981"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1.41 16.09V20h-2.67v-1.93c-1.71-.36-3.16-1.46-3.27-3.4h1.96c.1 1.05.82 1.87 2.65 1.87 1.96 0 2.4-.98 2.4-1.59 0-.83-.44-1.61-2.67-2.14-2.48-.6-4.18-1.62-4.18-3.67 0-1.72 1.39-2.84 3.11-3.21V4h2.67v1.95c1.86.45 2.79 1.86 2.85 3.39H14.3c-.05-1.11-.64-1.87-2.22-1.87-1.5 0-2.4.68-2.4 1.64 0 .84.65 1.39 2.67 1.94s4.18 1.36 4.18 3.87c0 1.88-1.44 2.92-3.12 3.19z"/></svg>
                            </div>
                            <div>
                                <div style="font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.5px;"><?php esc_html_e('Estimated Cost', 'sentient-ai'); ?></div>
                                <div style="font-size:24px;font-weight:700;color:#1e293b;">$<?php echo esc_html(number_format($total_cost, 4)); ?></div>
                            </div>
                        </div>
                        <div style="font-size:11px;color:#94a3b8;"><?php esc_html_e('Last 30 days', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-card" style="border-left:4px solid #f59e0b;">
                    <div style="padding:20px;">
                        <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
                            <div style="width:40px;height:40px;border-radius:10px;background:#fffbeb;display:flex;align-items:center;justify-content:center;">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="#f59e0b"><path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67z"/></svg>
                            </div>
                            <div>
                                <div style="font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.5px;"><?php esc_html_e('Avg Latency', 'sentient-ai'); ?></div>
                                <div style="font-size:24px;font-weight:700;color:#1e293b;"><?php echo esc_html(number_format($avg_latency, 0)); ?>ms</div>
                            </div>
                        </div>
                        <div style="font-size:11px;color:#94a3b8;"><?php esc_html_e('Last 30 days', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-card" style="border-left:4px solid #f59e0b;">
                    <div style="padding:20px;">
                        <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
                            <div style="width:40px;height:40px;border-radius:10px;background:#fffbeb;display:flex;align-items:center;justify-content:center;">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="#f59e0b"><path d="M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.2c.12 2.19 1.76 3.42 3.68 3.83V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.7-4.4z"/></svg>
                            </div>
                            <div>
                                <div style="font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.5px;"><?php esc_html_e('Cost per Query', 'sentient-ai'); ?></div>
                                <div style="font-size:24px;font-weight:700;color:#1e293b;">
                                    <?php
                                    $total_ai_queries = !empty($provider_usage) ? array_sum(array_column($provider_usage, 'requests')) : 0;
                                    $cost_per_query = $total_ai_queries > 0 ? $total_cost / $total_ai_queries : 0;
                                    ?>
                                    $<?php echo esc_html(number_format($cost_per_query, 6)); ?>
                                </div>
                            </div>
                        </div>
                        <div style="font-size:11px;color:#94a3b8;"><?php esc_html_e('Average per AI request', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <?php
            // Budget alert bar
            $alert_enabled = get_option('sentient_ai_cost_alert_enabled', false);
            $alert_threshold = floatval(get_option('sentient_ai_cost_alert_threshold', 10));
            $alert_period = get_option('sentient_ai_cost_alert_period', 'monthly');
            if ($alert_enabled && $alert_threshold > 0) :
                $period_cost = class_exists('SentientAi\Logger') ? \SentientAi\Logger::get_total_cost($alert_period) : 0;
                $pct = min(100, round(($period_cost / $alert_threshold) * 100));
                $is_warning = $pct >= 80;
            ?>
            <div class="sai-budget-bar <?php echo $is_warning ? 'warning' : ''; ?>" style="margin-bottom:20px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="<?php echo $is_warning ? '#ef4444' : '#f59e0b'; ?>"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
                <div style="flex:1;">
                    <div class="sai-budget-bar-track">
                        <div class="sai-budget-bar-fill" style="width:<?php echo esc_attr($pct); ?>%"></div>
                    </div>
                </div>
                <span class="sai-budget-label">
                    <?php
                    printf(
                        esc_html__('$%1$s / $%2$s (%3$s%%) this %4$s', 'sentient-ai'),
                        number_format($period_cost, 2),
                        number_format($alert_threshold, 2),
                        absint($pct),
                        esc_html($alert_period)
                    );
                    ?>
                </span>
            </div>
            <?php endif; ?>

            <?php if (!empty($provider_usage)) : ?>
            <div class="sai-card" style="margin-bottom:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#6366f1"><path d="M20 7h-4V4c0-1.1-.9-2-2-2h-4c-1.1 0-2 .9-2 2v3H4c-1.1 0-2 .9-2 2v11c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V9c0-1.1-.9-2-2-2zM10 4h4v3h-4V4z"/></svg>
                            <?php esc_html_e('Provider Usage', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('Token usage breakdown by AI provider (last 30 days)', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <div style="display:grid;grid-template-columns:repeat(<?php echo absint(min(count($provider_usage), 5)); ?>, 1fr);gap:12px;">
                        <?php foreach ($provider_usage as $pid => $data) : ?>
                            <div style="text-align:center;padding:16px;background:#f8fafc;border-radius:10px;border:1px solid #e2e8f0;">
                                <div style="font-size:13px;font-weight:600;color:#1e293b;text-transform:capitalize;margin-bottom:8px;"><?php echo esc_html($pid); ?></div>
                                <div style="font-size:20px;font-weight:700;color:#6366f1;"><?php echo esc_html(number_format($data['tokens'])); ?></div>
                                <div style="font-size:11px;color:#64748b;"><?php esc_html_e('tokens', 'sentient-ai'); ?></div>
                                <div style="font-size:13px;color:#10b981;margin-top:4px;">$<?php echo esc_html(number_format($data['cost'], 4)); ?></div>
                                <div style="font-size:11px;color:#94a3b8;"><?php echo esc_html(number_format($data['requests'])); ?> <?php esc_html_e('requests', 'sentient-ai'); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php
            // Model breakdown
            $model_usage = class_exists('SentientAi\Logger') ? \SentientAi\Logger::get_usage_by_model('month') : [];
            if (!empty($model_usage)) :
            ?>
            <div class="sai-card" style="margin-bottom:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#8b5cf6"><path d="M4 8h4V4H4v4zm6 12h4v-4h-4v4zm-6 0h4v-4H4v4zm0-6h4v-4H4v4zm6 0h4v-4h-4v4zm6-10v4h4V4h-4zm-6 4h4V4h-4v4zm6 6h4v-4h-4v4zm0 6h4v-4h-4v4z"/></svg>
                            <?php esc_html_e('Model Breakdown', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('Token usage by provider and model (last 30 days)', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <div class="sai-table-wrap">
                        <table class="sai-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Provider', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('Model', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('Tokens', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('Cost', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('Requests', 'sentient-ai'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($model_usage as $row) : ?>
                                    <tr>
                                        <td><span class="sai-badge purple"><?php echo esc_html(ucfirst($row['provider'])); ?></span></td>
                                        <td><code style="font-size:12px;"><?php echo esc_html($row['model']); ?></code></td>
                                        <td><strong><?php echo esc_html(number_format((int) $row['total_tokens'])); ?></strong></td>
                                        <td>$<?php echo esc_html(number_format((float) $row['total_cost'], 6)); ?></td>
                                        <td><?php echo esc_html(number_format((int) $row['request_count'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php
            $schema_status = class_exists('\SentientAi\Schema_Generator') ? \SentientAi\Schema_Generator::get_schema_status() : null;
            $geo_last_scan = get_option('sentient_ai_geo_last_scan', '');
            ?>

            <div class="sai-chart-container">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#6366f1"><polyline points="22,12 18,12 15,21 9,3 6,12 2,12"/></svg>
                            <?php esc_html_e('Token & Cost Usage', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('Daily AI token consumption and estimated cost', 'sentient-ai'); ?></p>
                    </div>
                    <button class="sai-btn-export" onclick="SentientAIChart.exportCSV()" style="margin-left:auto;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7,10 12,15 17,10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        <?php esc_html_e('Export CSV', 'sentient-ai'); ?>
                    </button>
                </div>
                <div class="sai-card-body" id="sai-usage-chart">
                    <div style="text-align:center;padding:40px;color:#94a3b8;"><?php esc_html_e('Loading chart...', 'sentient-ai'); ?></div>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;">
                <div class="sai-card" style="border-left:4px solid #6366f1;">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="#6366f1"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zM6 20V4h7v5h5v11H6z"/></svg>
                                <?php esc_html_e('Schema Markup', 'sentient-ai'); ?>
                            </h2>
                            <p><?php esc_html_e('Structured data status across your site', 'sentient-ai'); ?></p>
                        </div>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=schema')); ?>" class="sai-header-btn" style="font-size:12px;padding:6px 14px;">
                            <?php esc_html_e('Manage', 'sentient-ai'); ?> &rarr;
                        </a>
                    </div>
                    <div class="sai-card-body">
                        <?php if ($schema_status): ?>
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:16px;">
                                <div style="text-align:center;padding:12px;background:#f0fdf4;border-radius:8px;">
                                    <div style="font-size:24px;font-weight:700;color:#166534;"><?php echo esc_html($schema_status['with_schema']); ?></div>
                                    <div style="font-size:12px;color:#166534;"><?php esc_html_e('With Schema', 'sentient-ai'); ?></div>
                                </div>
                                <div style="text-align:center;padding:12px;background:#fef2f2;border-radius:8px;">
                                    <div style="font-size:24px;font-weight:700;color:#991b1b;"><?php echo esc_html($schema_status['without_schema']); ?></div>
                                    <div style="font-size:12px;color:#991b1b;"><?php esc_html_e('Missing', 'sentient-ai'); ?></div>
                                </div>
                                <div style="text-align:center;padding:12px;background:#f8fafc;border-radius:8px;">
                                    <div style="font-size:24px;font-weight:700;color:#1e293b;"><?php echo esc_html($schema_status['total']); ?></div>
                                    <div style="font-size:12px;color:#64748b;"><?php esc_html_e('Total Posts', 'sentient-ai'); ?></div>
                                </div>
                            </div>
                            <?php if (!empty($schema_status['by_type'])): ?>
                                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                                    <?php foreach ($schema_status['by_type'] as $type => $count): ?>
                                        <span class="sai-badge blue"><?php echo esc_html($type); ?>: <?php echo esc_html($count->count); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($schema_status['without_schema'] > 0): ?>
                                <div style="margin-top:12px;">
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=schema&schema_action=bulk')); ?>" class="sai-btn sai-btn-primary" style="font-size:12px;padding:6px 14px;width:100%;justify-content:center;">
                                        <?php printf(esc_html__('Generate Schema for %d Posts', 'sentient-ai'), esc_html($schema_status['without_schema'])); ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <p style="color:#94a3b8;font-size:13px;"><?php esc_html_e('Schema Generator not loaded.', 'sentient-ai'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="sai-card" style="border-left:4px solid #10b981;">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="#10b981"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>
                                <?php esc_html_e('GEO Scanner', 'sentient-ai'); ?>
                            </h2>
                            <p><?php esc_html_e('Generative Engine Optimization health', 'sentient-ai'); ?></p>
                        </div>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=geo')); ?>" class="sai-header-btn" style="font-size:12px;padding:6px 14px;">
                            <?php esc_html_e('Scan', 'sentient-ai'); ?> &rarr;
                        </a>
                    </div>
                    <div class="sai-card-body">
                        <?php
                        global $wpdb;
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Real-time dashboard stats, cannot be cached
                        $geo_score = (int) $wpdb->get_var("SELECT AVG(CAST(pm.meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID WHERE pm.meta_key = 'sentient_ai_geo_score' AND p.post_type = 'post' AND p.post_status = 'publish'");
                        $geo_score = $geo_score ? round($geo_score) : 0;
                        $score_color = $geo_score >= 70 ? '#166534' : ($geo_score >= 40 ? '#92400e' : '#991b1b');
                        $score_bg = $geo_score >= 70 ? '#f0fdf4' : ($geo_score >= 40 ? '#fffbeb' : '#fef2f2');
                        ?>
                        <div style="display:flex;align-items:center;gap:20px;margin-bottom:16px;">
                            <div style="text-align:center;padding:16px 24px;background:<?php echo esc_attr($score_bg); ?>;border-radius:12px;min-width:90px;">
                                <div style="font-size:32px;font-weight:700;color:<?php echo esc_attr($score_color); ?>;"><?php echo esc_html($geo_score); ?></div>
                                <div style="font-size:11px;color:<?php echo esc_attr($score_color); ?>;text-transform:uppercase;font-weight:600;"><?php esc_html_e('Avg Score', 'sentient-ai'); ?></div>
                            </div>
                            <div style="flex:1;">
                                <div style="margin-bottom:8px;">
                                    <span style="font-size:13px;color:#64748b;"><?php esc_html_e('Last scan:', 'sentient-ai'); ?></span>
                                    <span style="font-size:13px;font-weight:600;color:#1e293b;"><?php echo $geo_last_scan ? esc_html(gmdate('M j, g:i A', strtotime($geo_last_scan))) : esc_html__('Never', 'sentient-ai'); ?></span>
                                </div>
                                <div style="background:#e2e8f0;border-radius:6px;height:8px;overflow:hidden;">
                                    <div style="background:<?php echo esc_attr($score_color); ?>;height:100%;width:<?php echo esc_attr($geo_score); ?>%;border-radius:6px;transition:width .3s;"></div>
                                </div>
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=geo')); ?>" class="sai-btn sai-btn-outline" style="font-size:12px;padding:6px 12px;justify-content:center;text-align:center;">
                                <?php esc_html_e('Run Full Scan', 'sentient-ai'); ?>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=geo')); ?>" class="sai-btn sai-btn-outline" style="font-size:12px;padding:6px 12px;justify-content:center;text-align:center;">
                                <?php esc_html_e('View Report', 'sentient-ai'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="sai-dashboard-quick-settings">
                <?php wp_nonce_field('sentientai_quick_settings', 'sentientai_quick_nonce'); ?>
                <input type="hidden" name="action" value="sentientai_quick_settings">
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;margin-bottom:20px;">
                    <div class="sai-card">
                        <div class="sai-card-hdr"><div><h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#6366f1"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                            <?php esc_html_e('Quick Settings', 'sentient-ai'); ?>
                        </h2></div></div>
                        <div class="sai-card-body">
                            <label style="display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid #f1f5f9;cursor:pointer;">
                                <input type="checkbox" name="sentient_ai_assistant_enabled" value="1" <?php checked($enabled); ?> style="width:20px;height:20px;accent-color:#6366f1;">
                                <div>
                                    <strong style="font-size:14px;"><?php esc_html_e('Enable Chatbot', 'sentient-ai'); ?></strong>
                                    <div style="font-size:12px;color:#64748b;"><?php esc_html_e('Show chat widget on frontend', 'sentient-ai'); ?></div>
                                </div>
                            </label>
                            <div style="padding:12px 0;">
                                <label style="font-size:13px;font-weight:600;color:#475569;display:block;margin-bottom:6px;"><?php esc_html_e('AI Provider', 'sentient-ai'); ?></label>
                                <select name="sentient_ai_ai_provider" style="width:100%;padding:8px 12px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px;">
                                    <option value="openai" <?php selected($provider, 'openai'); ?>>OpenAI</option>
                                    <option value="claude" <?php selected($provider, 'claude'); ?>>Claude</option>
                                    <option value="gemini" <?php selected($provider, 'gemini'); ?>>Gemini</option>
                                    <option value="openrouter" <?php selected($provider, 'openrouter'); ?>>OpenRouter</option>
                                    <option value="huggingface" <?php selected($provider, 'huggingface'); ?>>HuggingFace</option>
                                </select>
                            </div>
                            <div style="padding:4px 0 0;">
                                <label style="font-size:13px;font-weight:600;color:#475569;display:block;margin-bottom:6px;"><?php esc_html_e('Widget Position', 'sentient-ai'); ?></label>
                                <select name="sentient_ai_widget_position" style="width:100%;padding:8px 12px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px;">
                                    <option value="bottom-right" <?php selected($widget_position, 'bottom-right'); ?>><?php esc_html_e('Bottom Right', 'sentient-ai'); ?></option>
                                    <option value="bottom-left" <?php selected($widget_position, 'bottom-left'); ?>><?php esc_html_e('Bottom Left', 'sentient-ai'); ?></option>
                                </select>
                            </div>
                            <div style="padding:12px 0 0;">
                                <button type="submit" class="sai-btn sai-btn-primary" style="width:100%;justify-content:center;"><?php esc_html_e('Save Quick Settings', 'sentient-ai'); ?></button>
                            </div>
                        </div>
                    </div>

                    <div class="sai-card">
                        <div class="sai-card-hdr"><div><h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#10b981"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>
                            <?php esc_html_e('System Status', 'sentient-ai'); ?>
                        </h2></div></div>
                        <div class="sai-card-body">
                            <table style="width:100%;font-size:14px;">
                                <tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #f1f5f9;"><?php esc_html_e('Chatbot', 'sentient-ai'); ?></td><td style="padding:8px 0;text-align:right;border-bottom:1px solid #f1f5f9;">
                                    <?php if ($enabled) : ?><span class="sai-badge green"><?php esc_html_e('Active', 'sentient-ai'); ?></span><?php else : ?><span class="sai-badge gray"><?php esc_html_e('Disabled', 'sentient-ai'); ?></span><?php endif; ?>
                                </td></tr>
                                <tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #f1f5f9;"><?php esc_html_e('Provider', 'sentient-ai'); ?></td><td style="padding:8px 0;text-align:right;border-bottom:1px solid #f1f5f9;">
                                    <?php if ($api_key_set) : ?><span class="sai-badge green"><?php echo esc_html(ucfirst($provider)); ?></span><?php elseif (!\SentientAi\Site_Brain::has_any_ai_key()) : ?><span class="sai-badge green"><?php esc_html_e('Your site\'s content', 'sentient-ai'); ?></span><?php else : ?><span class="sai-badge amber"><?php echo esc_html(ucfirst($provider)); ?></span><?php endif; ?>
                                </td></tr>
                                <tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #f1f5f9;"><?php esc_html_e('API Key', 'sentient-ai'); ?></td><td style="padding:8px 0;text-align:right;border-bottom:1px solid #f1f5f9;">
                                    <?php if ($api_key_set) : ?><span class="sai-badge green"><?php esc_html_e('Configured', 'sentient-ai'); ?></span><?php elseif (!\SentientAi\Site_Brain::has_any_ai_key()) : ?><span class="sai-badge gray"><?php esc_html_e('Optional, not used', 'sentient-ai'); ?></span><?php else : ?><span class="sai-badge red"><?php esc_html_e('Missing', 'sentient-ai'); ?></span><?php endif; ?>
                                </td></tr>
                                <tr><td style="padding:8px 0;color:#64748b;"><?php esc_html_e('Version', 'sentient-ai'); ?></td><td style="padding:8px 0;text-align:right;">
                                    <span class="sai-badge blue"><?php echo esc_html(defined('SENTIENTAI_ASSISTANT_VERSION') ? SENTIENTAI_ASSISTANT_VERSION : '—'); ?></span>
                                </td></tr>
                            </table>
                        </div>
                    </div>

                    <div class="sai-card">
                        <div class="sai-card-hdr"><div><h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#f59e0b"><path d="M13 3a9 9 0 00-9 9H1l3.89 3.89.07.14L9 12H6c0-3.87 3.13-7 7-7s7 3.13 7 7-3.13 7-7 7c-1.93 0-3.68-.79-4.94-2.06l-1.42 1.42A8.954 8.954 0 0013 21a9 9 0 000-18z"/></svg>
                            <?php esc_html_e('Quick Actions', 'sentient-ai'); ?>
                        </h2></div></div>
                        <div class="sai-card-body" style="display:flex;flex-direction:column;gap:10px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-settings&tab=general')); ?>" class="sai-btn sai-btn-outline" style="justify-content:center;">
                                <?php esc_html_e('Full Settings', 'sentient-ai'); ?>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-training&sub_tab=train')); ?>" class="sai-btn sai-btn-outline" style="justify-content:center;">
                                <?php esc_html_e('Train Assistant', 'sentient-ai'); ?>
                            </a>
                            <a href="<?php echo esc_url(admin_url('edit.php?post_type=sentient_ai_faq')); ?>" class="sai-btn sai-btn-outline" style="justify-content:center;">
                                <?php esc_html_e('Manage FAQs', 'sentient-ai'); ?>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=logs')); ?>" class="sai-btn sai-btn-outline" style="justify-content:center;">
                                <?php esc_html_e('Query Logs', 'sentient-ai'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        <?php
        self::render_help_chatbot();
    }

    public static function render_settings_page() {
        $current_provider = get_option('sentient_ai_ai_provider', 'openai');
        $failover_enabled  = get_option('sentient_ai_failover_enabled');
        $last_working_provider = get_transient('sentient_ai_last_working_provider');
        $active_tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'general';
        $valid_tabs = ['general', 'providers', 'widget', 'features', 'privacy', 'debug', 'help'];
        if (!in_array($active_tab, $valid_tabs)) $active_tab = 'general';
        $base_url = admin_url('admin.php?page=sentientai-settings');
        ?>
        <style>
            .sai-wrap{max-width:1100px;margin:20px auto;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
            .sai-header{background:linear-gradient(135deg,#6366f1,#8b5cf6);border-radius:16px;padding:32px 40px;margin-bottom:24px;display:flex;align-items:center;justify-content:space-between;color:#fff}
            .sai-header h1{font-size:28px;font-weight:700;margin:0 0 4px}
            .sai-header p{margin:0;opacity:.85;font-size:15px}
            .sai-header-btn{display:inline-flex;align-items:center;gap:8px;padding:10px 20px;background:rgba(255,255,255,.2);color:#fff;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.3);transition:all .2s}
            .sai-header-btn:hover{background:rgba(255,255,255,.3);color:#fff;transform:translateY(-1px)}
            .sai-tabs{display:flex;gap:4px;background:#fff;border-radius:12px;padding:6px;margin-bottom:24px;box-shadow:0 1px 3px rgba(0,0,0,.08);border:1px solid #e5e7eb}
            .sai-tab{padding:12px 24px;border-radius:8px;font-weight:600;font-size:14px;color:#6b7280;text-decoration:none;transition:all .2s;white-space:nowrap}
            .sai-tab:hover{color:#4f46e5;background:#f5f3ff}
            .sai-tab.active{background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;box-shadow:0 2px 8px rgba(99,102,241,.3)}
            .sai-card{background:#fff;border-radius:12px;border:1px solid #e5e7eb;margin-bottom:20px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.04)}
            .sai-card-hdr{padding:20px 24px;border-bottom:1px solid #f1f5f9;display:flex;align-items:center;gap:14px}
            .sai-card-hdr h2{margin:0;font-size:18px;font-weight:700;color:#1e293b;display:flex;align-items:center;gap:10px}
            .sai-card-hdr p{margin:4px 0 0;font-size:13px;color:#94a3b8}
            .sai-card-body{padding:24px}
            .sai-field{margin-bottom:24px}
            .sai-field:last-child{margin-bottom:0}
            .sai-label{display:block;font-weight:600;font-size:14px;color:#374151;margin-bottom:8px}
            .sai-desc{margin-top:6px;font-size:13px;color:#94a3b8;line-height:1.5}
            .sai-input,.sai-select,.sai-textarea{width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;transition:all .2s;background:#fff}
            .sai-input:focus,.sai-select:focus,.sai-textarea:focus{outline:none;border-color:#6366f1;box-shadow:0 0 0 3px rgba(99,102,241,.12)}
            .sai-toggle-row{display:flex;align-items:center;gap:14px;padding:16px 20px;background:#f8fafc;border-radius:10px;border:1px solid #e2e8f0;transition:all .2s}
            .sai-toggle-row:hover{border-color:#c7d2fe}
            .sai-toggle{position:relative;width:44px;height:24px;flex-shrink:0}
            .sai-toggle input{opacity:0;width:0;height:0}
            .sai-toggle span{position:absolute;cursor:pointer;inset:0;background:#cbd5e1;border-radius:24px;transition:.3s}
            .sai-toggle span:before{content:"";position:absolute;height:18px;width:18px;left:3px;bottom:3px;background:#fff;border-radius:50%;transition:.3s}
            .sai-toggle input:checked+span{background:linear-gradient(135deg,#6366f1,#8b5cf6)}
            .sai-toggle input:checked+span:before{transform:translateX(20px)}
            .sai-toggle-text{flex:1}
            .sai-toggle-text strong{display:block;font-size:14px;color:#1e293b;margin-bottom:2px}
            .sai-toggle-text span{font-size:13px;color:#94a3b8}
            .sai-info-box{background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:16px 20px;margin-top:16px}
            .sai-info-box strong{display:block;font-size:14px;color:#166534;margin-bottom:8px}
            .sai-info-box ul{margin:0;padding-left:20px;font-size:13px;color:#4b5563;line-height:2}
            .sai-provider-card{background:#fff;border:2px solid #e5e7eb;border-radius:12px;overflow:hidden;transition:all .3s}
            .sai-provider-card.active{border-color:#6366f1;box-shadow:0 0 0 3px rgba(99,102,241,.12)}
            .sai-provider-hdr{padding:16px 20px;display:flex;align-items:center;gap:14px;cursor:pointer;background:#f8fafc;border-bottom:1px solid #e5e7eb;transition:background .2s}
            .sai-provider-hdr:hover{background:#f1f5f9}
            .sai-provider-hdr h3{margin:0;font-size:16px;font-weight:700;color:#1e293b;display:flex;align-items:center;gap:10px}
            .sai-provider-badge{font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;text-transform:uppercase;letter-spacing:.5px}
            .sai-provider-badge.on{background:#dcfce7;color:#166534}
            .sai-provider-badge.off{background:#f1f5f9;color:#94a3b8}
            .sai-provider-body{padding:20px;display:none}
            .sai-provider-card.open .sai-provider-body{display:block}
            .sai-submit-bar{background:linear-gradient(135deg,#f8fafc,#f1f5f9);border-radius:12px;padding:24px 32px;text-align:center;border:1px solid #e5e7eb}
            .sai-submit-btn{display:inline-flex;align-items:center;gap:10px;padding:14px 40px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;border:none;border-radius:10px;font-size:16px;font-weight:700;cursor:pointer;transition:all .3s;box-shadow:0 4px 14px rgba(99,102,241,.3)}
            .sai-submit-btn:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(99,102,241,.4)}
            .sai-submit-note{margin:10px 0 0;font-size:13px;color:#94a3b8}

            /* ===== Utility Classes ===== */

            /* Flexbox */
            .sai-flex{display:flex}
            .sai-flex-col{display:flex;flex-direction:column}
            .sai-flex-wrap{flex-wrap:wrap}
            .sai-flex-center{align-items:center}
            .sai-flex-between{justify-content:space-between}
            .sai-gap-xs{gap:6px}
            .sai-gap-sm{gap:8px}
            .sai-gap-md{gap:12px}
            .sai-gap-lg{gap:16px}
            .sai-gap-xl{gap:20px}
            .sai-gap-2xl{gap:24px}

            /* Grid */
            .sai-grid-2{display:grid;grid-template-columns:1fr 1fr}
            .sai-grid-3{display:grid;grid-template-columns:repeat(3,1fr)}
            .sai-grid-4{display:grid;grid-template-columns:repeat(4,1fr)}

            /* Spacing */
            .sai-mt-0{margin-top:0}
            .sai-mt-sm{margin-top:8px}
            .sai-mt-md{margin-top:12px}
            .sai-mt-lg{margin-top:16px}
            .sai-mt-xl{margin-top:20px}
            .sai-mb-0{margin-bottom:0}
            .sai-mb-sm{margin-bottom:8px}
            .sai-mb-md{margin-bottom:12px}
            .sai-mb-lg{margin-bottom:16px}
            .sai-p-sm{padding:10px 14px}
            .sai-p-md{padding:16px 20px}
            .sai-p-lg{padding:20px 24px}
            .sai-p-xl{padding:24px}

            /* Borders & Backgrounds */
            .sai-rounded{border-radius:6px}
            .sai-rounded-md{border-radius:8px}
            .sai-rounded-lg{border-radius:10px}
            .sai-rounded-xl{border-radius:12px}
            .sai-border{border:1px solid #e2e8f0}
            .sai-border-2{border:2px solid #e2e8f0}
            .sai-bg-subtle{background:#f8fafc}
            .sai-bg-white{background:#fff}
            .sai-bg-green{background:#f0fdf4}
            .sai-bg-blue{background:#eef2ff}

            /* Text */
            .sai-text-sm{font-size:13px}
            .sai-text-md{font-size:14px}
            .sai-text-muted{color:#6b7280}
            .sai-text-faint{color:#94a3b8}
            .sai-text-bold{font-weight:600}
            .sai-text-bolder{font-weight:700}
            .sai-text-center{text-align:center}
            .sai-leading{line-height:1.5}
            .sai-monospace{font-family:monospace}

            /* Interactive */
            .sai-hover-border{cursor:pointer;transition:border-color .15s}
            .sai-hover-border:hover{border-color:#c7d2fe}
            .sai-hover-bg{cursor:pointer;transition:background .15s}
            .sai-hover-bg:hover{background:#f5f3ff}

            /* Layout */
            .sai-w-full{width:100%}
            .sai-flex-1{flex:1}
            .sai-shrink-0{flex-shrink:0}
            .sai-overflow-hidden{overflow:hidden}
            .sai-sticky{position:sticky;top:80px}

            /* Stats Cards */
            .sai-stat{padding:20px;text-align:center}
            .sai-stat-val{font-size:28px;font-weight:700;color:#6366f1}
            .sai-stat-label{font-size:13px;color:#6b7280;margin-top:4px}

            /* Card variant */
            .sai-card-full{padding:16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px}

            /* Info box variants */
            .sai-info-green{padding:16px 20px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;display:flex;gap:14px;align-items:flex-start}
            .sai-info-blue{padding:16px;background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px}
            .sai-info-yellow{padding:16px 20px;background:#fffbeb;border:1px solid #fde68a;border-radius:10px;display:flex;gap:14px;align-items:flex-start}

            /* Theme card */
            .sai-theme-card{display:flex;flex-direction:column;align-items:center;gap:8px;padding:14px 8px;border-radius:10px;cursor:pointer;text-align:center;transition:all .15s}
            .sai-theme-card:hover{border-color:var(--theme-color, #6366f1) !important}
            .sai-swatch{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:20px;box-shadow:0 2px 8px rgba(0,0,0,.15)}

            /* Pre-chat field card */
            .sai-field-card{display:flex;align-items:center;gap:10px;cursor:pointer;font-size:14px;color:#374151;padding:12px 20px;background:#fff;border:2px solid #e2e8f0;border-radius:10px;transition:all .15s;flex:1}

            /* API key notice */
            .sai-key-notice{margin-top:12px;padding:14px 18px;background:linear-gradient(135deg,#fef3c7,#fef9c3);border:1px solid #f59e0b;border-radius:10px;display:flex;align-items:center;gap:14px}
            .sai-key-icon{width:40px;height:40px;background:#f59e0b;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
            .sai-key-icon.checked{width:32px;height:32px;background:#22c55e;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0}

            /* Canned response row */
            .sai-canned-row{display:flex;gap:8px;align-items:center;padding:10px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px}
            .sai-canned-input{flex:1;padding:8px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;background:#fff}
            .sai-canned-input-wide{flex:2;padding:8px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;background:#fff}
            .sai-canned-btn{background:none;color:#dc2626;border:1px solid #fecaca;border-radius:6px;width:32px;height:32px;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;transition:all .15s}
            .sai-canned-btn:hover{background:#fef2f2}
            .sai-add-canned{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:#fff;color:#6366f1;border:2px dashed #c7d2fe;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;transition:all .15s}
            .sai-add-canned:hover{background:#f5f3ff;border-color:#6366f1}

            /* Table docs */
            .sai-docs-table{width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px}
            .sai-docs-table td{padding:10px 14px;border:1px solid #e5e7eb}
            .sai-docs-table td:first-child{font-weight:600;width:220px}
            .sai-docs-table tr:nth-child(odd){background:#f8fafc}

            /* Preview widget */
            .sai-preview-card{overflow:visible}
            .sai-preview-wrap{width:300px;border-radius:16px;overflow:hidden;box-shadow:0 8px 30px rgba(0,0,0,.12);border:1px solid #e5e7eb;background:#fff}
            .sai-preview-header{height:60px;display:flex;align-items:center;justify-content:space-between;padding:0 16px}
            .sai-preview-msg-area{height:280px;background:#fafafa;padding:16px;display:flex;flex-direction:column;gap:12px;overflow-y:auto}
            .sai-msg-bot{align-self:flex-start;max-width:85%;background:#f3f4f6;padding:10px 14px;border-radius:12px 12px 12px 4px;font-size:13px;color:#374151;line-height:1.5}
            .sai-msg-user{align-self:flex-end;max-width:85%;padding:10px 14px;border-radius:12px 12px 4px 12px;font-size:13px;color:#fff;line-height:1.5}
            .sai-preview-input{padding:12px 16px;border-top:1px solid #f1f5f9;display:flex;gap:8px;align-items:center;background:#fff}
            .sai-preview-input input{flex:1;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;outline:none;background:#f9fafb}
            .sai-preview-send{width:36px;height:36px;border:none;border-radius:8px;cursor:pointer;display:flex;align-items:center;justify-content:center}

            /* Toggle disabled */
            .sai-toggle-disabled{opacity:.5;pointer-events:none}

            @media(max-width:768px){.sai-header{flex-direction:column;gap:16px;text-align:center;padding:24px}.sai-tabs{overflow-x:auto;flex-wrap:nowrap}.sai-tab{padding:10px 16px;font-size:13px}}
        </style>

        <div class="sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:8px"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
                        <?php esc_html_e('Sentient AI', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Configure your AI-powered chatbot assistant', 'sentient-ai'); ?></p>
                </div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=logs')); ?>" class="sai-header-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M3 13h8v-2H3v2zm0 4h8v-2H3v2zm0-8h8V7H3v2zm10 8h8v-2h-8v2zm0-4h8v-2h-8v2zm0-6v2h8V7h-8z"/></svg>
                    <?php esc_html_e('View Logs', 'sentient-ai'); ?>
                </a>
            </div>

            <div class="sai-tabs">
                <?php
                $tabs = [
                    'general'  => ['label' => __('General', 'sentient-ai'),  'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 00.12-.61l-1.92-3.32a.488.488 0 00-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 00-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.07.62-.07.94s.02.64.07.94l-2.03 1.58a.49.49 0 00-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6A3.6 3.6 0 1115.6 12 3.611 3.611 0 0112 15.6z"/></svg>'],
                    'providers' => ['label' => __('AI Providers', 'sentient-ai'), 'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M21 11.18V8l-6-3.5L9 4.68 3 8v3.18c0 4.53 3.17 8.77 7.5 9.82.56-.13 1.09-.36 1.58-.66A8.96 8.96 0 0012 19c-4.97 0-9-4.03-9-9s4.03-9 9-9 9 4.03 9 9c0 1.24-.28 2.42-.78 3.48l1.78 1.18z"/></svg>'],
                    'widget'    => ['label' => __('Widget', 'sentient-ai'),    'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 22C6.49 22 2 17.51 2 12S6.49 2 12 2s10 4.04 10 9c0 3.31-2.69 6-6 6h-1.77c-.28 0-.5.22-.5.5 0 .12.05.23.13.33.41.47.64 1.06.64 1.67A2.5 2.5 0 0112 22zm0-18c-4.41 0-8 3.59-8 8s3.59 8 8 8c.28 0 .5-.22.5-.5a.54.54 0 00-.14-.35c-.41-.46-.63-1.05-.63-1.65a2.5 2.5 0 012.5-2.5H16c2.21 0 4-1.79 4-4 0-3.86-3.59-7-8-7z"/></svg>'],
                    'features'  => ['label' => __('Features', 'sentient-ai'),  'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm-2 16l-4-4 1.41-1.41L10 14.17l6.59-6.59L18 9l-8 8z"/></svg>'],
                    'privacy'   => ['label' => __('Privacy', 'sentient-ai'),   'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zM12 17c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>'],
                    'debug'     => ['label' => __('Debug', 'sentient-ai'),    'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M20 8h-2.81c-.45-.78-1.07-1.4-1.82-1.81V3c0-.55-.45-1-1-1H8c-.55 0-1 .45-1 1v3.19C5.45 7.6 4.83 8.21 4.38 9H2c-.55 0-1 .45-1 1v4c0 .55.45 1 1 1h2.81c.45.78 1.07 1.4 1.82 1.81V21c0 .55.45 1 1 1h8c.55 0 1-.45 1-1v-3.19c.75-.41 1.37-1.03 1.82-1.81H22c.55 0 1-.45 1-1v-4c0-.55-.45-1-1-1zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.65 0-3 1.35-3 3s1.35 3 3 3 3-1.35 3-3-1.35-3-3-3z"/></svg>'],
                    'help'      => ['label' => __('Help', 'sentient-ai'),      'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 17h-2v-2h2v2zm2.07-7.75l-.9.92C13.45 12.9 13 13.5 13 15h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H8c0-2.21 1.79-4 4-4s4 1.79 4 4c0 .88-.36 1.68-.93 2.25z"/></svg>'],
                ];
                foreach ($tabs as $key => $t) : ?>
                    <a href="<?php echo esc_url(add_query_arg('tab', $key, $base_url)); ?>" class="sai-tab <?php echo $active_tab === $key ? 'active' : ''; ?>">
                        <?php echo wp_kses_post($t['icon']); ?> <?php echo esc_html($t['label']); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields('sentient_ai_assistant_options'); ?>
                <input type="hidden" name="sentientai_active_tab" value="<?php echo esc_attr($active_tab); ?>" />
                <?php
                // Preserve API keys from other tabs so they aren't lost on save.
                if ($active_tab !== 'providers') {
                    $preserve_keys = [
                        'sentient_ai_assistant_api_key',
                        'sentient_ai_claude_api_key',
                        'sentient_ai_gemini_api_key',
                        'sentient_ai_openrouter_api_key',
                        'sentient_ai_huggingface_api_key',
                        'sentient_ai_openai_model',
                        'sentient_ai_openai_assistant_id',
                        'sentient_ai_claude_model',
                        'sentient_ai_claude_assistant_id',
                        'sentient_ai_gemini_model',
                        'sentient_ai_gemini_assistant_id',
                        'sentient_ai_openrouter_model',
                        'sentient_ai_huggingface_model',
                        'sentient_ai_huggingface_assistant_id',
                        'sentient_ai_embedding_model',
                        'sentient_ai_openrouter_embedding_model',
                        'sentient_ai_gemini_embedding_model',
                        'sentient_ai_huggingface_embedding_model',
                    ];
                    foreach ($preserve_keys as $pk) {
                        $val = get_option($pk, '');
                        if (!empty($val)) {
                            echo '<input type="hidden" name="' . esc_attr($pk) . '" value="' . esc_attr($val) . '" />';
                        }
                    }
                }

                // Always preserve language settings when their inputs are not
                // rendered (the Multilingual / Translated UI Strings cards live
                // on the Features tab). Emitting these on the Features tab would
                // clash with the rendered checkboxes, so skip it there.
                if ($active_tab !== 'features') {
                    $lang_preserve = ['sentient_ai_available_languages', 'sentient_ai_default_language', 'sentient_ai_multilingual_enabled', 'sentient_ai_auto_translate_content'];
                    foreach ($lang_preserve as $lp) {
                        $val = get_option($lp, '');
                        if ('' !== $val) {
                            echo '<input type="hidden" name="' . esc_attr($lp) . '" value="' . esc_attr($val) . '" />';
                        }
                    }
                }
                ?>
                <?php do_settings_sections('sentient_ai_assistant_options'); ?>

                <?php if ($active_tab === 'general') : ?>
                    <div class="sai-card">
                        <div class="sai-card-hdr">
                            <div>
                                <h2>
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="#6366f1"><path d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 00.12-.61l-1.92-3.32a.488.488 0 00-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 00-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.07.62-.07.94s.02.64.07.94l-2.03 1.58a.49.49 0 00-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6A3.6 3.6 0 1115.6 12 3.611 3.611 0 0112 15.6z"/></svg>
                                    <?php esc_html_e('General Settings', 'sentient-ai'); ?>
                                </h2>
                                <p><?php esc_html_e('Basic configuration for your chatbot', 'sentient-ai'); ?></p>
                            </div>
                        </div>
                        <div class="sai-card-body">
                            <div class="sai-field">
                                <div class="sai-toggle-row">
                                    <label class="sai-toggle"><input type="checkbox" name="sentient_ai_assistant_enabled" value="1" <?php checked(1, get_option('sentient_ai_assistant_enabled'), true); ?> /><span></span></label>
                                    <div class="sai-toggle-text"><strong><?php esc_html_e('Enable Chatbot', 'sentient-ai'); ?></strong><span><?php esc_html_e('Activate the chatbot on your website', 'sentient-ai'); ?></span></div>
                                </div>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Welcome Message', 'sentient-ai'); ?></label>
                                <input type="text" name="sentient_ai_assistant_welcome_message" value="<?php echo esc_attr(get_option('sentient_ai_assistant_welcome_message')); ?>" class="sai-input" placeholder="<?php esc_attr_e('Hello! How can I help you today?', 'sentient-ai'); ?>" />
                                <p class="sai-desc"><?php esc_html_e('First message users see when opening the chatbot', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('AI Provider', 'sentient-ai'); ?></label>
                                <select name="sentient_ai_ai_provider" class="sai-select" id="sentient_ai_ai_provider">
                                    <option value="openai" <?php selected($current_provider, 'openai'); ?>><?php esc_html_e('OpenAI (GPT)', 'sentient-ai'); ?></option>
                                    <option value="claude" <?php selected($current_provider, 'claude'); ?>><?php esc_html_e('Claude (Anthropic)', 'sentient-ai'); ?></option>
                                    <option value="gemini" <?php selected($current_provider, 'gemini'); ?>><?php esc_html_e('Google Gemini', 'sentient-ai'); ?></option>
                                    <option value="openrouter" <?php selected($current_provider, 'openrouter'); ?>><?php esc_html_e('OpenRouter', 'sentient-ai'); ?></option>
                                    <option value="huggingface" <?php selected($current_provider, 'huggingface'); ?>><?php esc_html_e('Hugging Face', 'sentient-ai'); ?></option>
                                </select>
                                <p class="sai-desc"><?php esc_html_e('Choose which AI service to use for your chatbot', 'sentient-ai'); ?></p>
                                <?php
                                $api_key_map = [
                                    'openai'     => 'sentient_ai_assistant_api_key',
                                    'claude'     => 'sentient_ai_claude_api_key',
                                    'gemini'     => 'sentient_ai_gemini_api_key',
                                    'openrouter' => 'sentient_ai_openrouter_api_key',
                                    'huggingface'=> 'sentient_ai_huggingface_api_key',
                                ];
                                $provider_names = [
                                    'openai'     => 'OpenAI',
                                    'claude'     => 'Claude',
                                    'gemini'     => 'Gemini',
                                    'openrouter' => 'OpenRouter',
                                    'huggingface'=> 'Hugging Face',
                                ];
                                $current_key = get_option($api_key_map[$current_provider] ?? '', '');
                                $providers_url = esc_url(add_query_arg('tab', 'providers', $base_url));
                                ?>
                                <?php if (empty($current_key)) : ?>
                                    <div style="margin-top:12px;padding:14px 18px;background:linear-gradient(135deg,#fef3c7,#fef9c3);border:1px solid #f59e0b;border-radius:10px;display:flex;align-items:center;gap:14px">
                                        <div style="width:40px;height:40px;background:#f59e0b;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="#fff"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>
                                        </div>
                                        <div style="flex:1">
                                            <strong style="color:#92400e;font-size:14px"><?php echo esc_html(sprintf(__('API key required for %s', 'sentient-ai'), $provider_names[$current_provider] ?? $current_provider)); ?></strong>
                                            <p style="margin:4px 0 0;font-size:13px;color:#a16207"><?php esc_html_e('Add your API key to start using the chatbot.', 'sentient-ai'); ?></p>
                                        </div>
                                        <a href="<?php echo esc_url($providers_url); ?>" style="display:inline-flex;align-items:center;gap:6px;padding:10px 20px;background:#f59e0b;color:#fff;border-radius:8px;font-weight:700;font-size:13px;text-decoration:none;white-space:nowrap;transition:all .2s;box-shadow:0 2px 8px rgba(245,158,11,.3)">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M13.025 1l-2.847 2.828 6.176 6.176h-16.354v3.992h16.354l-6.176 6.176 2.847 2.828 10.975-11z"/></svg>
                                            <?php esc_html_e('Set API Key', 'sentient-ai'); ?>
                                        </a>
                                    </div>
                                <?php else : ?>
                                    <div style="margin-top:12px;padding:12px 18px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;display:flex;align-items:center;gap:12px">
                                        <div style="width:32px;height:32px;background:#22c55e;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="#fff"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>
                                        </div>
                                        <div style="flex:1">
                                            <strong style="color:#166534;font-size:13px"><?php echo esc_html(sprintf(__('API key configured for %s', 'sentient-ai'), $provider_names[$current_provider] ?? $current_provider)); ?></strong>
                                        </div>
                                        <a href="<?php echo esc_url($providers_url); ?>" style="font-size:13px;color:#16a34a;font-weight:600;text-decoration:none"><?php esc_html_e('Change', 'sentient-ai'); ?> →</a>
                                    </div>
                                <?php endif; ?>
                                <?php
                                // Show error alert if current provider has recent errors
                                $all_errors = get_option('sentient_ai_provider_errors', []);
                                $debug_url = esc_url(add_query_arg('tab', 'debug', $base_url));
                                if (!empty($all_errors) && is_array($all_errors)) {
                                    $provider_errors = array_filter($all_errors, function($e) use ($current_provider) {
                                        return ($e['provider'] ?? '') === $current_provider;
                                    });
                                    if (!empty($provider_errors)) {
                                        $latest_error = end($provider_errors);
                                ?>
                                    <div style="margin-top:12px;padding:14px 18px;background:linear-gradient(135deg,#fef2f2,#fee2e2);border:1px solid #fca5a5;border-radius:10px;display:flex;align-items:center;gap:14px">
                                        <div style="width:40px;height:40px;background:#ef4444;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="#fff"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
                                        </div>
                                        <div style="flex:1">
                                            <strong style="color:#991b1b;font-size:14px"><?php echo esc_html(sprintf(__('Provider error for %s', 'sentient-ai'), $provider_names[$current_provider] ?? $current_provider)); ?></strong>
                                            <p style="margin:4px 0 0;font-size:13px;color:#b91c1c;max-width:500px;word-break:break-word;"><?php echo esc_html(wp_trim_words($latest_error['error'] ?? '', 20, '...')); ?></p>
                                        </div>
                                        <a href="<?php echo esc_url($debug_url); ?>" style="display:inline-flex;align-items:center;gap:6px;padding:10px 20px;background:#ef4444;color:#fff;border-radius:8px;font-weight:700;font-size:13px;text-decoration:none;white-space:nowrap;box-shadow:0 2px 8px rgba(239,68,68,.3)">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M20 8h-2.81c-.45-.78-1.07-1.4-1.82-1.81V3c0-.55-.45-1-1-1H8c-.55 0-1 .45-1 1v3.19C5.45 7.6 4.83 8.21 4.38 9H2c-.55 0-1 .45-1 1v4c0 .55.45 1 1 1h2.81c.45.78 1.07 1.4 1.82 1.81V21c0 .55.45 1 1 1h8c.55 0 1-.45 1-1v-3.19c.75-.41 1.37-1.03 1.82-1.81H22c.55 0 1-.45 1-1v-4c0-.55-.45-1-1-1zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.65 0-3 1.35-3 3s1.35 3 3 3 3-1.35 3-3-1.35-3-3-3z"/></svg>
                                            <?php esc_html_e('View Debug Log', 'sentient-ai'); ?>
                                        </a>
                                    </div>
                                <?php
                                    }
                                }
                                ?>
                                <?php if ($failover_enabled && $last_working_provider) : ?>
                                    <?php if ($last_working_provider !== $current_provider) : ?>
                                        <div style="margin-top:12px;padding:12px 18px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;display:flex;align-items:center;gap:12px">
                                            <div style="width:32px;height:32px;background:#22c55e;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="#fff"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>
                                            </div>
                                            <div style="flex:1">
                                                <strong style="color:#166534;font-size:13px"><?php echo esc_html(sprintf(__('Failover active — %s is handling requests', 'sentient-ai'), $provider_names[$last_working_provider] ?? $last_working_provider)); ?></strong>
                                            </div>
                                            <a href="<?php echo esc_url($providers_url); ?>" style="font-size:13px;color:#16a34a;font-weight:600;text-decoration:none"><?php esc_html_e('Configure', 'sentient-ai'); ?> →</a>
                                        </div>
                                    <?php else : ?>
                                        <div style="margin-top:12px;padding:10px 16px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;display:flex;align-items:center;gap:10px">
                                            <span style="width:8px;height:8px;border-radius:50%;background:#22c55e;"></span>
                                            <span style="color:#166534;font-size:13px;font-weight:600;"><?php esc_html_e('Failover ready — primary provider operating normally', 'sentient-ai'); ?></span>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Chat Bubble Position', 'sentient-ai'); ?></label>
                                <select name="sentient_ai_chat_position" class="sai-select">
                                    <option value="right" <?php selected(get_option('sentient_ai_chat_position', 'right'), 'right'); ?>><?php esc_html_e('Bottom Right', 'sentient-ai'); ?></option>
                                    <option value="left" <?php selected(get_option('sentient_ai_chat_position', 'right'), 'left'); ?>><?php esc_html_e('Bottom Left', 'sentient-ai'); ?></option>
                                </select>
                                <p class="sai-desc"><?php esc_html_e('Select where the floating chatbot appears on the screen.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <div class="sai-toggle-row">
                                    <label class="sai-toggle"><input type="checkbox" name="sentient_ai_chat_history_enabled" value="1" <?php checked(1, get_option('sentient_ai_chat_history_enabled', 1), true); ?> /><span></span></label>
                                    <div class="sai-toggle-text"><strong><?php esc_html_e('Enable Session Chat History', 'sentient-ai'); ?></strong><span><?php esc_html_e('Keep conversation history in the visitor browser tab and allow export as TXT.', 'sentient-ai'); ?></span></div>
                                </div>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Conversation Context Size', 'sentient-ai'); ?></label>
                                <select name="sentient_ai_context_size" class="sai-select">
                                    <option value="0" <?php selected(get_option('sentient_ai_context_size', 5), 0); ?>><?php esc_html_e('Disabled', 'sentient-ai'); ?></option>
                                    <option value="3" <?php selected(get_option('sentient_ai_context_size', 5), 3); ?>>3</option>
                                    <option value="5" <?php selected(get_option('sentient_ai_context_size', 5), 5); ?>>5</option>
                                    <option value="10" <?php selected(get_option('sentient_ai_context_size', 5), 10); ?>>10</option>
                                    <option value="15" <?php selected(get_option('sentient_ai_context_size', 5), 15); ?>>15</option>
                                    <option value="20" <?php selected(get_option('sentient_ai_context_size', 5), 20); ?>>20</option>
                                </select>
                                <p class="sai-desc"><?php esc_html_e('Number of previous messages to send as context to the AI.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Quick Reply Suggestions', 'sentient-ai'); ?></label>
                                <textarea name="sentient_ai_quick_replies" class="sai-textarea" rows="3" placeholder="<?php esc_attr_e("What are your pricing plans?\nHow do I get started?\nTell me about your features", 'sentient-ai'); ?>"><?php echo esc_textarea(get_option('sentient_ai_quick_replies')); ?></textarea>
                                <p class="sai-desc"><?php esc_html_e('Suggested questions shown after the welcome message (one per line, max 5).', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Cost per 1,000 Queries ($)', 'sentient-ai'); ?></label>
                                <input type="number" name="sentient_ai_cost_per_1k" value="<?php echo esc_attr(get_option('sentient_ai_cost_per_1k', 0)); ?>" class="sai-input" step="0.01" min="0" style="width:200px;" />
                                <p class="sai-desc"><?php esc_html_e('Set your estimated API cost per 1,000 chatbot queries. This enables cost estimation on the Usage Stats page and dashboard widget. Leave at 0 to disable.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field" style="border-top:1px solid #e5e7eb;padding-top:20px;">
                                <label class="sai-label"><?php esc_html_e('Budget Alerts', 'sentient-ai'); ?></label>
                                <div class="sai-toggle-row" style="margin-bottom:12px;">
                                    <label class="sai-toggle"><input type="checkbox" name="sentient_ai_cost_alert_enabled" value="1" <?php checked(1, get_option('sentient_ai_cost_alert_enabled', false), true); ?> /><span></span></label>
                                    <div class="sai-toggle-text"><strong><?php esc_html_e('Enable Cost Alerts', 'sentient-ai'); ?></strong><span><?php esc_html_e('Warn when AI usage cost exceeds a threshold', 'sentient-ai'); ?></span></div>
                                </div>
                                <div style="display:flex;gap:16px;flex-wrap:wrap;">
                                    <div>
                                        <label class="sai-label" style="font-size:12px;"><?php esc_html_e('Spending Limit ($)', 'sentient-ai'); ?></label>
                                        <input type="number" name="sentient_ai_cost_alert_threshold" value="<?php echo esc_attr(get_option('sentient_ai_cost_alert_threshold', 10)); ?>" step="0.01" min="0" style="width:120px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;" />
                                    </div>
                                    <div>
                                        <label class="sai-label" style="font-size:12px;"><?php esc_html_e('Period', 'sentient-ai'); ?></label>
                                        <select name="sentient_ai_cost_alert_period" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
                                            <option value="daily" <?php selected(get_option('sentient_ai_cost_alert_period', 'monthly'), 'daily'); ?>><?php esc_html_e('Daily', 'sentient-ai'); ?></option>
                                            <option value="weekly" <?php selected(get_option('sentient_ai_cost_alert_period', 'monthly'), 'weekly'); ?>><?php esc_html_e('Weekly', 'sentient-ai'); ?></option>
                                            <option value="monthly" <?php selected(get_option('sentient_ai_cost_alert_period', 'monthly'), 'monthly'); ?>><?php esc_html_e('Monthly', 'sentient-ai'); ?></option>
                                        </select>
                                    </div>
                                </div>
                                <p class="sai-desc" style="margin-top:8px;"><?php esc_html_e('When AI usage cost exceeds this limit in the selected period, a warning will appear on the dashboard.', 'sentient-ai'); ?></p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($active_tab === 'providers') : ?>
                    <div class="sai-card">
                        <div class="sai-card-hdr">
                            <div>
                                <h2>
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="#6366f1"><path d="M21 11.18V8l-6-3.5L9 4.68 3 8v3.18c0 4.53 3.17 8.77 7.5 9.82.56-.13 1.09-.36 1.58-.66A8.96 8.96 0 0012 19c-4.97 0-9-4.03-9-9s4.03-9 9-9 9 4.03 9 9c0 1.24-.28 2.42-.78 3.48l1.78 1.18z"/></svg>
                                    <?php esc_html_e('AI Provider Configuration', 'sentient-ai'); ?>
                                </h2>
                                <p><?php esc_html_e('Enter your API keys and configure models for each provider', 'sentient-ai'); ?></p>
                            </div>
                        </div>
                        <div class="sai-card-body" style="display:grid;gap:16px">
                            <div class="sai-field" style="padding-bottom:20px;margin-bottom:0;border-bottom:1px solid #e5e7eb;">
                                <div class="sai-toggle-row">
                                    <label class="sai-toggle"><input type="hidden" name="sentient_ai_proactive_enabled" value="0" /><input type="checkbox" name="sentient_ai_proactive_enabled" value="1" <?php checked(1, get_option('sentient_ai_proactive_enabled'), true); ?> /><span></span></label>
                                    <div class="sai-toggle-text"><strong><?php esc_html_e('Proactive Chat', 'sentient-ai'); ?></strong><span><?php esc_html_e('Automatically open the chatbot after a few seconds', 'sentient-ai'); ?></span></div>
                                </div>
                                <div style="display:flex;gap:16px;margin-top:12px;flex-wrap:wrap;">
                                    <div>
                                        <label class="sai-label" style="font-size:12px;margin-bottom:4px;"><?php esc_html_e('Delay (seconds)', 'sentient-ai'); ?></label>
                                        <input type="number" name="sentient_ai_proactive_delay" value="<?php echo esc_attr(get_option('sentient_ai_proactive_delay', 10)); ?>" style="width:100px;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;" />
                                    </div>
                                    <div style="flex:2;min-width:200px;">
                                        <label class="sai-label" style="font-size:12px;margin-bottom:4px;"><?php esc_html_e('Welcome Message', 'sentient-ai'); ?></label>
                                        <input type="text" name="sentient_ai_proactive_message" value="<?php echo esc_attr(get_option('sentient_ai_proactive_message', '')); ?>" placeholder="<?php esc_attr_e('Hi! Need help?', 'sentient-ai'); ?>" style="width:100%;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;" />
                                    </div>
                                </div>
                            </div>
                            <?php
                            $providers = [
                                'openai' => [
                                    'name' => 'OpenAI',
                                    'icon' => '<svg width="28" height="28" viewBox="0 0 24 24" fill="#10a37f"><path d="M22.282 9.821a5.985 5.985 0 00-.516-4.91 6.046 6.046 0 00-6.51-2.9A6.065 6.065 0 0014.92 3.9a5.985 5.985 0 00-3.997 2.9 6.046 6.046 0 00.743 7.097 5.98 5.98 0 00.51 4.911 6.051 6.051 0 006.515 2.9A5.985 5.985 0 0013.26 24a6.056 6.056 0 005.772-4.206 5.99 5.99 0 003.997-2.9 6.056 6.056 0 00-.747-7.073zM13.26 22.43a4.476 4.476 0 01-2.876-1.04l.141-.081 4.779-2.758a.795.795 0 00.392-.681v-6.737l2.02 1.168a.071.071 0 01.038.052v5.583a4.504 4.504 0 01-4.494 4.494zM3.6 18.304a4.47 4.47 0 01-.535-3.014l.142.085 4.783 2.759a.771.771 0 00.78 0l5.843-3.369v2.332a.08.08 0 01-.033.062L9.74 19.95a4.5 4.5 0 01-6.14-1.646zM2.34 7.896a4.485 4.485 0 012.366-1.973V11.6a.766.766 0 00.388.676l5.815 3.355-2.02 1.168a.076.076 0 01-.071 0l-4.83-2.786A4.504 4.504 0 012.34 7.872zm16.597 3.855l-5.833-3.387L15.119 7.2a.076.076 0 01.071 0l4.83 2.791a4.494 4.494 0 01-.676 8.105v-5.678a.79.79 0 00-.407-.667zm2.01-3.023l-.141-.085-4.774-2.782a.776.776 0 00-.785 0L9.409 9.23V6.897a.066.066 0 01.028-.061l4.83-2.787a4.5 4.5 0 016.68 4.66zm-12.64 4.135l-2.02-1.164a.08.08 0 01-.038-.057V6.075a4.5 4.5 0 017.375-3.453l-.142.08L8.704 5.46a.795.795 0 00-.393.681zm1.097-2.365l2.602-1.5 2.607 1.5v2.999l-2.597 1.5-2.607-1.5z"/></svg>',
                                    'fields' => [
                                        ['name' => 'sentient_ai_assistant_api_key', 'label' => 'API Key', 'placeholder' => 'sk-...', 'desc' => 'Get your API key from platform.openai.com'],
                                        ['name' => 'sentient_ai_openai_model', 'label' => 'Model', 'type' => 'select', 'options' => ['gpt-4o-mini' => 'GPT-4o Mini', 'gpt-4o' => 'GPT-4o', 'gpt-4.1' => 'GPT-4.1', 'gpt-4.1-mini' => 'GPT-4.1 Mini']],
                                        ['name' => 'sentient_ai_openai_assistant_id', 'label' => 'Assistant ID (Optional)', 'placeholder' => 'asst_...', 'desc' => 'Use a pre-configured OpenAI Assistant'],
                                        ['name' => 'sentient_ai_embedding_model', 'label' => 'Embedding Model', 'type' => 'select', 'options' => ['text-embedding-3-small' => 'Text Embedding 3 Small', 'text-embedding-3-large' => 'Text Embedding 3 Large']],
                                    ],
                                ],
                                'claude' => [
                                    'name' => 'Claude (Anthropic)',
                                    'icon' => '<svg width="28" height="28" viewBox="0 0 24 24" fill="#d97706"><path d="M4.709 15.955l4.72-2.783-1.632-2.759-4.72 2.783 1.632 2.759zm5.964-7.397l4.72-2.783 1.632 2.759-4.72 2.783-1.632-2.759zm5.964 0l4.72-2.783 1.632 2.759-4.72 2.783-1.632-2.759zM4.709 20.045l4.72-2.783-1.632-2.759-4.72 2.783 1.632 2.759zm5.964-7.397l4.72-2.783 1.632 2.759-4.72 2.783-1.632-2.759zm5.964 0l4.72-2.783 1.632 2.759-4.72 2.783-1.632-2.759z"/></svg>',
                                    'fields' => [
                                        ['name' => 'sentient_ai_claude_api_key', 'label' => 'API Key', 'placeholder' => 'sk-ant-...', 'desc' => 'Get your API key from console.anthropic.com'],
                                        ['name' => 'sentient_ai_claude_model', 'label' => 'Model', 'type' => 'select', 'options' => ['claude-sonnet-4-5' => 'Claude Sonnet 4.5', 'claude-4-sonnet' => 'Claude 4 Sonnet', 'claude-3-5-haiku-latest' => 'Claude 3.5 Haiku', 'claude-3-5-sonnet-latest' => 'Claude 3.5 Sonnet', 'claude-3-opus-latest' => 'Claude 3 Opus']],
                                    ],
                                ],
                                'gemini' => [
                                    'name' => 'Google Gemini',
                                    'icon' => '<svg width="28" height="28" viewBox="0 0 24 24"><path d="M12 24A14.304 14.304 0 000 12 14.304 14.304 0 0012 0a14.304 14.304 0 000 24z" fill="#4285F4"/><path d="M12 24A14.304 14.304 0 0024 12H12v12z" fill="#34A853"/><path d="M12 0A14.304 14.304 0 000 12h12V0z" fill="#EA4335"/><path d="M12 0v12H0A14.304 14.304 0 0112 0z" fill="#FBBC05"/></svg>',
                                    'fields' => [
                                        ['name' => 'sentient_ai_gemini_api_key', 'label' => 'API Key', 'placeholder' => 'AIza...', 'desc' => 'Get your API key from aistudio.google.com'],
                                        ['name' => 'sentient_ai_gemini_model', 'label' => 'Model', 'type' => 'select', 'options' => ['gemini-2.0-flash' => 'Gemini 2.0 Flash', 'gemini-2.5-flash' => 'Gemini 2.5 Flash', 'gemini-2.5-pro' => 'Gemini 2.5 Pro']],
                                    ],
                                ],
                                'openrouter' => [
                                    'name' => 'OpenRouter',
                                    'icon' => '<svg width="28" height="28" viewBox="0 0 24 24" fill="#6366f1"><path d="M12 0C5.373 0 0 5.373 0 12s5.373 12 12 12 12-5.373 12-12S18.627 0 12 0zm5.568 8.16c-.18 1.897-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.697.064-1.226-.461-1.901-.903-1.056-.692-1.653-1.123-2.678-1.799-1.185-.78-.417-1.21.258-1.911.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.139-5.062 3.345-.479.329-.913.489-1.302.481-.428-.009-1.252-.242-1.865-.441-.751-.244-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.831-2.529 6.998-3.015 3.333-1.386 4.025-1.627 4.477-1.635.099-.001.321.023.465.141a.506.506 0 01.171.326c.016.093.036.306.02.472z"/></svg>',
                                    'fields' => [
                                        ['name' => 'sentient_ai_openrouter_api_key', 'label' => 'API Key', 'placeholder' => 'sk-or-...', 'desc' => 'Get your API key from openrouter.ai'],
                                        ['name' => 'sentient_ai_openrouter_model', 'label' => 'Model', 'type' => 'select', 'options' => [
                                            'anthropic/claude-sonnet-4' => 'Claude Sonnet 4',
                                            'anthropic/claude-3.5-sonnet' => 'Claude 3.5 Sonnet',
                                            'openai/gpt-4o' => 'GPT-4o',
                                            'openai/gpt-4o-mini' => 'GPT-4o Mini',
                                            'google/gemini-2.5-flash' => 'Gemini 2.5 Flash',
                                            'google/gemini-2.5-pro' => 'Gemini 2.5 Pro',
                                            'meta-llama/llama-4-scout' => 'Llama 4 Scout',
                                            'deepseek/deepseek-chat' => 'DeepSeek Chat',
                                        ]],
                                    ],
                                ],
                                'huggingface' => [
                                    'name' => 'Hugging Face',
                                    'icon' => '<svg width="28" height="28" viewBox="0 0 24 24" fill="#f59e0b"><path d="M12 2a3 3 0 00-3 3v1a3 3 0 006 0V5a3 3 0 00-3-3zM5.5 9A2.5 2.5 0 003 11.5v1A2.5 2.5 0 005.5 15H6v3.5A2.5 2.5 0 008.5 21h7a2.5 2.5 0 002.5-2.5V15h.5a2.5 2.5 0 002.5-2.5v-1A2.5 2.5 0 0018.5 9h-1a3 3 0 01-6 0h-5z"/></svg>',
                                    'fields' => [
                                        ['name' => 'sentient_ai_huggingface_api_key', 'label' => 'API Key', 'placeholder' => 'hf_...', 'desc' => 'Get your API key from huggingface.co'],
                                        ['name' => 'sentient_ai_huggingface_model', 'label' => 'Model', 'type' => 'select', 'options' => [
                                             'deepseek-ai/DeepSeek-R1' => 'DeepSeek R1',
                                             'google/gemma-2-2b-it' => 'Gemma 2 2B IT',
                                             'Qwen/Qwen2.5-7B-Instruct-1M' => 'Qwen2.5 7B Instruct',
                                             'Qwen/Qwen2.5-Coder-32B-Instruct' => 'Qwen2.5 Coder 32B',
                                             'meta-llama/Llama-3.3-70B-Instruct' => 'Llama 3.3 70B',
                                             'microsoft/Phi-4-reasoning-plus' => 'Phi-4 Reasoning Plus',
                                             'google/gemma-3-27b-it' => 'Gemma 3 27B',
                                         ]],
                                    ],
                                ],
                            ];
                            $last_working_provider = get_transient('sentient_ai_last_working_provider');
                            foreach ($providers as $pid => $p) : ?>
                                <div class="sai-provider-card <?php echo $current_provider === $pid ? 'open active' : ''; ?>" data-provider="<?php echo esc_attr($pid); ?>">
                                    <div class="sai-provider-hdr" onclick="this.parentElement.classList.toggle('open')">
                                        <?php echo wp_kses_post($p['icon']); ?>
                                        <h3 style="flex:1"><?php echo esc_html($p['name']); ?></h3>
                                        <?php if ($current_provider === $pid) : ?>
                                            <span class="sai-provider-badge on"><?php esc_html_e('Active', 'sentient-ai'); ?></span>
                                        <?php else : ?>
                                            <span class="sai-provider-badge off"><?php esc_html_e('Inactive', 'sentient-ai'); ?></span>
                                        <?php endif; ?>
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="#94a3b8" style="transition:transform .3s"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6z"/></svg>
                                    </div>
                                    <div class="sai-provider-body">
                                        <?php foreach ($p['fields'] as $f) : ?>
                            <div class="sai-field" style="border-top:1px solid #e5e7eb;padding-top:20px;">
                                                <label class="sai-label"><?php echo esc_html($f['label']); ?></label>
                                                <?php if (isset($f['type']) && $f['type'] === 'select') : ?>
                                                    <select name="<?php echo esc_attr($f['name']); ?>" class="sai-select">
                                                        <?php foreach ($f['options'] as $val => $lbl) : ?>
                                                            <option value="<?php echo esc_attr($val); ?>" <?php selected(get_option($f['name']), $val); ?>><?php echo esc_html($lbl); ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                <?php else : ?>
                                                    <input type="password" name="<?php echo esc_attr($f['name']); ?>" value="<?php echo esc_attr(get_option($f['name'])); ?>" class="sai-input" placeholder="<?php echo esc_attr($f['placeholder'] ?? ''); ?>" />
                                                <?php endif; ?>
                                                <?php if (!empty($f['desc'])) : ?>
                                                    <p class="sai-desc"><?php echo esc_html($f['desc']); ?></p>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                        <!-- Failover Settings -->
                        <div class="sai-settings-group" style="margin-top:24px;">
                            <h3 style="margin:0 0 4px;font-size:15px;color:#1e293b;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2" style="vertical-align:middle;margin-right:4px;"><path d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4.5c-.77-.833-2.694-.833-3.464 0L3.34 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>
                                <?php esc_html_e('Provider Failover', 'sentient-ai'); ?>
                            </h3>
                            <p class="sai-desc" style="margin:0 0 16px;"><?php esc_html_e('Automatically try fallback providers when the primary fails.', 'sentient-ai'); ?></p>

                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Enable Failover', 'sentient-ai'); ?></label>
                                <label class="sai-toggle">
                                    <input type="checkbox" name="sentient_ai_failover_enabled" value="1" <?php checked(get_option('sentient_ai_failover_enabled'), 1); ?> />
                                    <span class="sai-toggle-slider"></span>
                                </label>
                                <p class="sai-desc"><?php esc_html_e('When enabled, if the primary AI provider fails, the system will automatically try the next available provider.', 'sentient-ai'); ?></p>
                            </div>

                            <div class="sai-field" style="margin-top:16px;">
                                <label class="sai-label"><?php esc_html_e('Failover Chain', 'sentient-ai'); ?></label>
                                <input type="text" name="sentient_ai_failover_chain" value="<?php echo esc_attr(get_option('sentient_ai_failover_chain', '')); ?>" class="sai-input" placeholder="openai, claude, gemini, openrouter, huggingface" style="max-width:400px;" />
                                <p class="sai-desc"><?php esc_html_e('Comma-separated list of providers in fallback order. Leave empty to try all providers. The primary provider is always tried first.', 'sentient-ai'); ?></p>
                            </div>

                            <?php
                            // Show provider status
                            if (class_exists('SentientAi\Failover_Handler')) {
                                $statuses = Failover_Handler::get_provider_status();
                                $debug_prov_tab_url = esc_url(add_query_arg('tab', 'debug', $base_url));
                                ?>
                                <div style="margin-top:16px;">
                                    <label class="sai-label"><?php esc_html_e('Provider Status', 'sentient-ai'); ?></label>
                                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">
                                <?php foreach ($statuses as $pid => $status) :
                                    $state = $status['state'];
                                    switch ($state) {
                                        case 'active':
                                            $badge_bg = '#f0fdf4';
                                            $badge_border = '#bbf7d0';
                                            $dot_color = '#22c55e';
                                            $label = __('Active', 'sentient-ai');
                                            break;
                                        case 'error':
                                            $badge_bg = '#fef2f2';
                                            $badge_border = '#fecaca';
                                            $dot_color = '#ef4444';
                                            $label = __('Error', 'sentient-ai');
                                            break;
                                        case 'configured':
                                            $badge_bg = '#f8fafc';
                                            $badge_border = '#e2e8f0';
                                            $dot_color = '#94a3b8';
                                            $label = '';
                                            break;
                                        case 'inactive':
                                        default:
                                            $badge_bg = '#f8fafc';
                                            $badge_border = '#e2e8f0';
                                            $dot_color = '#cbd5e1';
                                            $label = __('No key', 'sentient-ai');
                                            break;
                                    }
                                ?>
                                    <div style="position:relative;display:flex;flex-direction:column;gap:4px;">
                                        <div style="display:flex;align-items:center;gap:6px;padding:6px 12px;border-radius:8px;font-size:12px;background:<?php echo esc_attr($badge_bg); ?>;border:1px solid <?php echo esc_attr($badge_border); ?>;">
                                            <span style="width:8px;height:8px;border-radius:50%;background:<?php echo esc_attr($dot_color); ?>;"></span>
                                            <?php echo esc_html(ucfirst($pid)); ?>
                                            <?php if ($label) : ?>
                                                <span style="font-size:11px;color:<?php echo esc_attr($dot_color); ?>;font-weight:600;margin-left:2px;"><?php echo esc_html($label); ?></span>
                                            <?php endif; ?>
                                            <?php if ($state === 'error') : ?>
                                                <span style="color:#ef4444;font-weight:600;">&#9888;</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($state === 'error' && !empty($status['latest_error'])) : ?>
                                            <div style="padding:4px 8px;background:#fef2f2;border:1px solid #fecaca;border-radius:6px;font-size:11px;color:#991b1b;max-width:260px;word-break:break-word;line-height:1.4;">
                                                <?php echo esc_html(wp_trim_words($status['latest_error'], 12, '...')); ?>
                                                <a href="<?php echo esc_url($debug_prov_tab_url); ?>" style="color:#ef4444;font-weight:600;text-decoration:none;margin-left:4px;">→</a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php
                            }
                            ?>
                        </div>
                        </div>
                    </div>

                    <?php
                    // Show error alert on providers tab for the current provider
                    $provider_errors_all = get_option('sentient_ai_provider_errors', []);
                    if (!empty($provider_errors_all) && is_array($provider_errors_all)) {
                        $current_prov_errors = array_filter($provider_errors_all, function($e) use ($current_provider) {
                            return ($e['provider'] ?? '') === $current_provider;
                        });
                        if (!empty($current_prov_errors)) {
                            $latest_prov_error = end($current_prov_errors);
                            $debug_prov_url = esc_url(add_query_arg('tab', 'debug', $base_url));
                    ?>
                            <div style="margin:20px 0 0;padding:14px 18px;background:linear-gradient(135deg,#fef2f2,#fee2e2);border:1px solid #fca5a5;border-radius:10px;display:flex;align-items:center;gap:14px">
                                <div style="width:40px;height:40px;background:#ef4444;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="#fff"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
                                </div>
                                <div style="flex:1">
                                    <strong style="color:#991b1b;font-size:14px"><?php echo esc_html(sprintf(__('Provider error for %s', 'sentient-ai'), $providers[$current_provider]['name'] ?? $current_provider)); ?></strong>
                                    <p style="margin:4px 0 0;font-size:13px;color:#b91c1c;max-width:500px;word-break:break-word;"><?php echo esc_html(wp_trim_words($latest_prov_error['error'] ?? '', 20, '...')); ?></p>
                                </div>
                                <a href="<?php echo esc_url($debug_prov_url); ?>" style="display:inline-flex;align-items:center;gap:6px;padding:10px 20px;background:#ef4444;color:#fff;border-radius:8px;font-weight:700;font-size:13px;text-decoration:none;white-space:nowrap;box-shadow:0 2px 8px rgba(239,68,68,.3)">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M20 8h-2.81c-.45-.78-1.07-1.4-1.82-1.81V3c0-.55-.45-1-1-1H8c-.55 0-1 .45-1 1v3.19C5.45 7.6 4.83 8.21 4.38 9H2c-.55 0-1 .45-1 1v4c0 .55.45 1 1 1h2.81c.45.78 1.07 1.4 1.82 1.81V21c0 .55.45 1 1 1h8c.55 0 1-.45 1-1v-3.19c.75-.41 1.37-1.03 1.82-1.81H22c.55 0 1-.45 1-1v-4c0-.55-.45-1-1-1zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.65 0-3 1.35-3 3s1.35 3 3 3 3-1.35 3-3-1.35-3-3-3z"/></svg>
                                    <?php esc_html_e('View Debug Log', 'sentient-ai'); ?>
                                </a>
                            </div>
                    <?php
                        }
                    }
                    ?>
                <?php endif; ?>

                <?php if ($active_tab === 'widget') : ?>
                    <?php
                    $current_theme = get_option('sentient_ai_widget_theme', 'indigo');
                    $themes = [
                        'indigo'  => ['label' => 'Indigo',  'primary' => '#6366f1', 'header' => '#4f46e5', 'icon' => '💜'],
                        'ocean'   => ['label' => 'Ocean',   'primary' => '#0ea5e9', 'header' => '#0284c7', 'icon' => '🌊'],
                        'emerald' => ['label' => 'Emerald', 'primary' => '#10b981', 'header' => '#059669', 'icon' => '💚'],
                        'rose'    => ['label' => 'Rose',    'primary' => '#f43f5e', 'header' => '#e11d48', 'icon' => '🌸'],
                        'amber'   => ['label' => 'Amber',   'primary' => '#f59e0b', 'header' => '#d97706', 'icon' => '✨'],
                        'slate'   => ['label' => 'Slate',   'primary' => '#475569', 'header' => '#334155', 'icon' => '🪨'],
                    ];
                    ?>
                    <div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start;">
                        <!-- Left Column: Settings -->
                        <div>
                            <!-- Theme Picker -->
                            <div class="sai-card">
                                <div class="sai-card-hdr">
                                    <div>
                                        <h2>
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="#6366f1"><path d="M12 22C6.49 22 2 17.51 2 12S6.49 2 12 2s10 4.04 10 9c0 3.31-2.69 6-6 6h-1.77c-.28 0-.5.22-.5.5 0 .12.05.23.13.33.41.47.64 1.06.64 1.67A2.5 2.5 0 0112 22zm0-18c-4.41 0-8 3.59-8 8s3.59 8 8 8c.28 0 .5-.22.5-.5a.54.54 0 00-.14-.35c-.41-.46-.63-1.05-.63-1.65a2.5 2.5 0 012.5-2.5H16c2.21 0 4-1.79 4-4 0-3.86-3.59-7-8-7z"/></svg>
                                            <?php esc_html_e('Theme', 'sentient-ai'); ?>
                                        </h2>
                                        <p><?php esc_html_e('Choose a preset or create your own', 'sentient-ai'); ?></p>
                                    </div>
                                </div>
                                <div class="sai-card-body">
                                    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:20px;">
                                        <?php foreach ($themes as $key => $t) : ?>
                                        <label style="display:flex;flex-direction:column;align-items:center;gap:8px;padding:14px 8px;background:<?php echo $current_theme === $key ? '#f0f0ff' : '#f8fafc'; ?>;border:2px solid <?php echo $current_theme === $key ? esc_attr($t['primary']) : '#e2e8f0'; ?>;border-radius:10px;cursor:pointer;transition:all .15s;text-align:center;" onmouseover="this.style.borderColor='<?php echo esc_attr($t['primary']); ?>'" onmouseout="this.style.borderColor='<?php echo $current_theme === $key ? esc_attr($t['primary']) : '#e2e8f0'; ?>'">
                                            <input type="radio" name="sentient_ai_widget_theme" value="<?php echo esc_attr($key); ?>" <?php checked($current_theme, $key); ?> style="display:none;" />
                                            <div style="width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,<?php echo esc_attr($t['header']); ?>,<?php echo esc_attr($t['primary']); ?>);display:flex;align-items:center;justify-content:center;font-size:20px;box-shadow:0 2px 8px <?php echo esc_attr($t['primary']); ?>40;"><?php echo wp_kses_post($t['icon']); ?></div>
                                            <span style="font-size:13px;font-weight:600;color:#1e293b;"><?php echo esc_html($t['label']); ?></span>
                                        </label>
                                        <?php endforeach; ?>
                                    </div>
                                    <div style="display:flex;align-items:center;gap:8px;padding:10px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
                                        <input type="radio" name="sentient_ai_widget_theme" value="custom" <?php checked($current_theme, 'custom'); ?> id="theme-custom" />
                                        <label for="theme-custom" style="font-size:13px;font-weight:600;color:#1e293b;cursor:pointer;">🎨 <?php esc_html_e('Custom Colors', 'sentient-ai'); ?></label>
                                    </div>
                                </div>
                            </div>

                            <!-- Custom Colors -->
                            <div class="sai-card" id="sai-custom-colors">
                                <div class="sai-card-hdr">
                                    <div>
                                        <h2><?php esc_html_e('Custom Colors', 'sentient-ai'); ?></h2>
                                        <p><?php esc_html_e('Pick your brand colors — applied on top of any preset', 'sentient-ai'); ?></p>
                                    </div>
                                </div>
                                <div class="sai-card-body">
                                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
                                        <div>
                                            <label class="sai-label"><?php esc_html_e('Primary Color', 'sentient-ai'); ?></label>
                                            <div class="sai-flex sai-flex-center sai-gap-md">
                                                <input type="color" name="sentient_ai_primary_color" value="<?php echo esc_attr(get_option('sentient_ai_primary_color', '#6366f1')); ?>" style="width:48px;height:42px;border:2px solid #e2e8f0;border-radius:8px;cursor:pointer;padding:2px;" class="sai-color-picker" />
                                                <input type="text" value="<?php echo esc_attr(get_option('sentient_ai_primary_color', '#6366f1')); ?>" style="width:90px;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;font-family:monospace;" class="sai-color-hex" data-target="sentient_ai_primary_color" />
                                            </div>
                                            <p class="sai-desc"><?php esc_html_e('Chat bubble, send button, links', 'sentient-ai'); ?></p>
                                        </div>
                                        <div>
                                            <label class="sai-label"><?php esc_html_e('Header Color', 'sentient-ai'); ?></label>
                                            <div class="sai-flex sai-flex-center sai-gap-md">
                                                <input type="color" name="sentient_ai_header_color" value="<?php echo esc_attr(get_option('sentient_ai_header_color', '#4f46e5')); ?>" style="width:48px;height:42px;border:2px solid #e2e8f0;border-radius:8px;cursor:pointer;padding:2px;" class="sai-color-picker" />
                                                <input type="text" value="<?php echo esc_attr(get_option('sentient_ai_header_color', '#4f46e5')); ?>" style="width:90px;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;font-family:monospace;" class="sai-color-hex" data-target="sentient_ai_header_color" />
                                            </div>
                                            <p class="sai-desc"><?php esc_html_e('Chat window header gradient', 'sentient-ai'); ?></p>
                                        </div>
                                    </div>
                                    <div style="margin-top:20px;">
                                        <label class="sai-label"><?php esc_html_e('Border Radius', 'sentient-ai'); ?></label>
                                        <div style="display:flex;align-items:center;gap:16px;">
                                            <input type="range" name="sentient_ai_border_radius" min="0" max="24" value="<?php echo esc_attr(get_option('sentient_ai_border_radius', 12)); ?>" style="flex:1;accent-color:#6366f1;" class="sai-radius-slider" />
                                            <span style="min-width:50px;text-align:center;padding:6px 12px;background:#f1f5f9;border-radius:6px;font-weight:700;color:#1e293b;font-size:14px;" class="sai-radius-value"><?php echo esc_html(get_option('sentient_ai_border_radius', 12)); ?>px</span>
                                        </div>
                                        <div style="display:flex;justify-content:space-between;margin-top:4px;font-size:11px;color:#94a3b8;">
                                            <span><?php esc_html_e('Square', 'sentient-ai'); ?></span>
                                            <span><?php esc_html_e('Round', 'sentient-ai'); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Canned Responses -->
                            <div class="sai-card">
                                <div class="sai-card-hdr">
                                    <div>
                                        <h2><?php esc_html_e('Quick Replies', 'sentient-ai'); ?></h2>
                                        <p><?php esc_html_e('Clickable suggestion buttons shown after the welcome message', 'sentient-ai'); ?></p>
                                    </div>
                                </div>
                                <div class="sai-card-body">
                                    <div id="sentientai-canned-responses" style="display:flex;flex-direction:column;gap:10px;">
                                        <?php
                                        $canned = get_option('sentient_ai_canned_responses', '');
                                        $canned = $canned ? json_decode($canned, true) : [];
                                        if (!is_array($canned)) $canned = [];
                                        $canned = array_values($canned);
                                        if (empty($canned)) $canned = [['label' => '', 'response' => '']];
                                        foreach ($canned as $i => $item):
                                        ?>
                                        <div class="canned-row" style="display:flex;gap:8px;align-items:center;padding:10px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
                                            <span style="color:#94a3b8;font-size:16px;cursor:grab;">⋮⋮</span>
                                            <input type="text" placeholder="<?php esc_attr_e('Button label (e.g. "Pricing")', 'sentient-ai'); ?>" value="<?php echo esc_attr($item['label']); ?>" style="flex:1;padding:8px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;background:#fff;" data-type="label" />
                                            <input type="text" placeholder="<?php esc_attr_e('Bot response text', 'sentient-ai'); ?>" value="<?php echo esc_attr($item['response']); ?>" style="flex:2;padding:8px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;background:#fff;" data-type="response" />
                                            <button type="button" class="canned-remove" title="<?php esc_attr_e('Remove', 'sentient-ai'); ?>" style="background:none;color:#dc2626;border:1px solid #fecaca;border-radius:6px;width:32px;height:32px;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;transition:all .15s;" onmouseover="this.style.background='#fef2f2'" onmouseout="this.style.background='none'">×</button>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="button" id="sentientai-add-canned" style="margin-top:12px;display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:#fff;color:#6366f1;border:2px dashed #c7d2fe;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;transition:all .15s;" onmouseover="this.style.background='#f5f3ff';this.style.borderColor='#6366f1'" onmouseout="this.style.background='#fff';this.style.borderColor='#c7d2fe'">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
                                        <?php esc_html_e('Add Quick Reply', 'sentient-ai'); ?>
                                    </button>
                                    <input type="hidden" name="sentient_ai_canned_responses" id="sentientai-canned-json" value="<?php echo esc_attr(get_option('sentient_ai_canned_responses', '')); ?>" />
                                </div>
                            </div>

                            <!-- Pre-Chat Form -->
                            <div class="sai-card">
                                <div class="sai-card-hdr">
                                    <div>
                                        <h2><?php esc_html_e('Pre-Chat Form', 'sentient-ai'); ?></h2>
                                        <p><?php esc_html_e('Collect visitor name and email before they start chatting', 'sentient-ai'); ?></p>
                                    </div>
                                </div>
                                <div class="sai-card-body">
                                    <div class="sai-toggle-row">
                                        <label class="sai-toggle"><input type="hidden" name="sentient_ai_pre_chat_enabled" value="0" /><input type="checkbox" name="sentient_ai_pre_chat_enabled" value="1" <?php checked(1, get_option('sentient_ai_pre_chat_enabled'), true); ?> /><span></span></label>
                                        <div class="sai-toggle-text"><strong><?php esc_html_e('Enable Pre-Chat Form', 'sentient-ai'); ?></strong><span><?php esc_html_e('Visitors fill in their info before the chat starts', 'sentient-ai'); ?></span></div>
                                    </div>
                                    <div style="margin-top:16px;padding:16px 20px;background:linear-gradient(135deg,#f0fdf4,#ecfdf5);border:1px solid #bbf7d0;border-radius:10px;display:flex;gap:14px;align-items:flex-start;">
                                        <div style="width:36px;height:36px;background:#22c55e;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:18px;">💬</div>
                                        <div style="flex:1;">
                                            <strong style="display:block;font-size:14px;color:#166534;margin-bottom:2px;"><?php esc_html_e('How it works', 'sentient-ai'); ?></strong>
                                            <p style="margin:0;font-size:13px;color:#4b5563;line-height:1.5;">
                                                <?php esc_html_e('When a visitor opens the chat, they\'ll see a form asking for their info first. Once submitted, the chat starts normally. Collected data is saved to Sentient AI → Contacts.', 'sentient-ai'); ?>
                                            </p>
                                        </div>
                                    </div>
                                    <div style="margin-top:16px;display:flex;gap:20px;">
                                        <label class="sai-field-card" onmouseover="this.style.borderColor='#c7d2fe'" onmouseout="this.style.borderColor='#e2e8f0'">
                                            <input type="checkbox" name="sentient_ai_pre_chat_name" value="1" <?php checked(1, get_option('sentient_ai_pre_chat_name', 1), true); ?> style="width:18px;height:18px;accent-color:#6366f1;" />
                                            <div class="sai-flex sai-flex-col sai-gap-xs">
                                                <span style="font-weight:600;">👤 <?php esc_html_e('Name', 'sentient-ai'); ?></span>
                                                <span style="font-size:12px;color:#94a3b8;"><?php esc_html_e('Ask for visitor\'s name', 'sentient-ai'); ?></span>
                                            </div>
                                        </label>
                                        <label class="sai-field-card" onmouseover="this.style.borderColor='#c7d2fe'" onmouseout="this.style.borderColor='#e2e8f0'">
                                            <input type="checkbox" name="sentient_ai_pre_chat_email" value="1" <?php checked(1, get_option('sentient_ai_pre_chat_email', 1), true); ?> style="width:18px;height:18px;accent-color:#6366f1;" />
                                            <div class="sai-flex sai-flex-col sai-gap-xs">
                                                <span style="font-weight:600;">📧 <?php esc_html_e('Email', 'sentient-ai'); ?></span>
                                                <span style="font-size:12px;color:#94a3b8;"><?php esc_html_e('Ask for visitor\'s email', 'sentient-ai'); ?></span>
                                            </div>
                                        </label>
                                    </div>
                                    <div style="margin-top:16px;padding:12px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;display:flex;gap:10px;align-items:center;">
                                        <span style="font-size:13px;color:#6366f1;">🔗</span>
                                        <span class="sai-text-sm sai-text-muted"><?php esc_html_e('Data appears in', 'sentient-ai'); ?></span>
                                        <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-tools&sub_tab=contacts')); ?>" style="font-size:13px;color:#6366f1;font-weight:600;text-decoration:none;"><?php esc_html_e('Sentient AI → Contacts', 'sentient-ai'); ?></a>
                                        <span class="sai-text-sm sai-text-muted"><?php esc_html_e('and persists per browser session', 'sentient-ai'); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Right Column: Live Preview -->
                        <div style="position:sticky;top:80px;">
                            <div class="sai-card" style="overflow:visible;">
                                <div class="sai-card-hdr" style="border-bottom:none;padding-bottom:0;">
                                    <div>
                                        <h2><?php esc_html_e('Live Preview', 'sentient-ai'); ?></h2>
                                        <p><?php esc_html_e('See how your chatbot looks', 'sentient-ai'); ?></p>
                                    </div>
                                </div>
                                <div class="sai-card-body" style="padding:24px;display:flex;justify-content:center;">
                                    <div style="width:300px;border-radius:16px;overflow:hidden;box-shadow:0 8px 30px rgba(0,0,0,.12);border:1px solid #e5e7eb;background:#fff;" id="sai-preview-widget">
                                        <!-- Header -->
                                        <div id="sai-preview-header" style="height:60px;background:linear-gradient(135deg,<?php echo esc_attr(get_option('sentient_ai_header_color', '#4f46e5')); ?>,<?php echo esc_attr(get_option('sentient_ai_primary_color', '#6366f1')); ?>);display:flex;align-items:center;justify-content:space-between;padding:0 16px;">
                                            <div style="display:flex;align-items:center;gap:10px;">
                                                <div style="width:8px;height:8px;background:#34d399;border-radius:50%;box-shadow:0 0 0 2px rgba(255,255,255,.2);"></div>
                                                <span style="color:#fff;font-weight:600;font-size:15px;">Chat with us</span>
                                                <span style="background:rgba(255,255,255,.15);padding:2px 8px;border-radius:6px;font-size:10px;color:#fff;font-weight:700;">AI</span>
                                            </div>
                                            <button style="background:rgba(255,255,255,.12);border:none;color:#fff;width:28px;height:28px;border-radius:6px;cursor:pointer;font-size:18px;">×</button>
                                        </div>
                                        <!-- Messages -->
                                        <div style="height:280px;background:#fafafa;padding:16px;display:flex;flex-direction:column;gap:12px;overflow-y:auto;">
                                            <div style="align-self:flex-start;max-width:85%;background:#f3f4f6;padding:10px 14px;border-radius:12px 12px 12px 4px;font-size:13px;color:#374151;line-height:1.5;">
                                                Hi! How can I help you today? 👋
                                            </div>
                                            <div style="align-self:flex-end;max-width:85%;background:<?php echo esc_attr(get_option('sentient_ai_primary_color', '#6366f1')); ?>;padding:10px 14px;border-radius:12px 12px 4px 12px;font-size:13px;color:#fff;line-height:1.5;">
                                                What are your pricing plans?
                                            </div>
                                            <div style="align-self:flex-start;max-width:85%;background:#f3f4f6;padding:10px 14px;border-radius:12px 12px 12px 4px;font-size:13px;color:#374151;line-height:1.5;">
                                                We offer 3 plans starting at $9/mo. Would you like details? 📊
                                                <div style="margin-top:8px;display:flex;gap:6px;">
                                                    <span style="background:#fff;border:1px solid #e2e8f0;padding:3px 10px;border-radius:12px;font-size:11px;color:#6366f1;cursor:pointer;">Yes, tell me more</span>
                    </div>
                </div>

                <div class="sai-chart-container" style="margin-bottom:0;">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="#f59e0b"><path d="M3 13h8v-2H3v2zm0 4h8v-2H3v2zm0-8h8V7H3v2zm10 8h8v-2h-8v2zm0-4h8v-2h-8v2zm0-6v2h8V7h-8z"/></svg>
                                <?php esc_html_e('Top 10 Queries', 'sentient-ai'); ?>
                            </h2>
                            <p id="sai-top-queries-summary"></p>
                        </div>
                        <div class="sai-chart-period-selector">
                            <button type="button" class="sai-top-queries-btn" onclick="saiLoadTopQueriesChart(7, this)">7d</button>
                            <button type="button" class="sai-top-queries-btn active" onclick="saiLoadTopQueriesChart(30, this)">30d</button>
                            <button type="button" class="sai-top-queries-btn" onclick="saiLoadTopQueriesChart(90, this)">90d</button>
                        </div>
                    </div>
                    <div class="sai-card-body" id="sai-top-queries-chart" style="min-height:200px;position:relative;">
                        <div id="sai-top-queries-tooltip" class="sai-chart-tooltip"></div>
                        <div id="sai-top-queries-chart-content">
                            <div style="text-align:center;padding:40px;color:#94a3b8;"><?php esc_html_e('Loading chart...', 'sentient-ai'); ?></div>
                        </div>
                    </div>
                </div>
            </div>
                                        <!-- Input -->
                                        <div style="padding:12px 16px;border-top:1px solid #f1f5f9;display:flex;gap:8px;align-items:center;background:#fff;">
                                            <input type="text" placeholder="Type your question..." style="flex:1;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;outline:none;background:#f9fafb;" readonly />
                                            <button style="width:36px;height:36px;background:<?php echo esc_attr(get_option('sentient_ai_primary_color', '#6366f1')); ?>;border:none;border-radius:8px;cursor:pointer;display:flex;align-items:center;justify-content:center;">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="#fff"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <script>
                    jQuery(document).ready(function($) {
                        // Theme picker
                        $('input[name="sentient_ai_widget_theme"]').on('change', function() {
                            var val = $(this).val();
                            var themes = <?php echo wp_json_encode($themes); ?>;
                            if (val !== 'custom' && themes[val]) {
                                $('input[name="sentient_ai_primary_color"]').val(themes[val].primary).trigger('input');
                                $('input[name="sentient_ai_header_color"]').val(themes[val].header).trigger('input');
                            }
                            updatePreview();
                        });

                        // Color pickers sync
                        $('.sai-color-picker').on('input', function() {
                            var name = $(this).attr('name');
                            $(this).siblings('.sai-color-hex').val($(this).val());
                            $('input[name="' + name + '"][type="text"]').val($(this).val());
                            updatePreview();
                        });

                        $('.sai-color-hex').on('input', function() {
                            var target = $(this).data('target');
                            var val = $(this).val();
                            if (/^#[0-9A-Fa-f]{6}$/.test(val)) {
                                $('input[name="' + target + '"][type="color"]').val(val);
                                updatePreview();
                            }
                        });

                        // Border radius slider
                        $('.sai-radius-slider').on('input', function() {
                            $('.sai-radius-value').text($(this).val() + 'px');
                            updatePreview();
                        });

                        function updatePreview() {
                            var primary = $('input[name="sentient_ai_primary_color"]').val() || '#6366f1';
                            var header = $('input[name="sentient_ai_header_color"]').val() || '#4f46e5';
                            var radius = $('input[name="sentient_ai_border_radius"]').val() || '12';

                            $('#sai-preview-header').css('background', 'linear-gradient(135deg,' + header + ',' + primary + ')');
                            $('#sai-preview-widget').css('border-radius', radius + 'px');
                            $('#sai-preview-widget .sai-msg-bot').css('background', primary);
                            $('#sai-preview-widget input[type="text"]').css('border-color', primary + '40');
                            $('#sai-preview-widget button[style*="background:' + (primary || '#6366f1') + '"]').css('background', primary);
                        }
                    });
                    </script>
                <?php endif; ?>

                <?php if ($active_tab === 'features') : ?>
                    <?php
                    $feature_cards = [
                        [
                            'title' => __('Sentient Memory: Continuous Learning', 'sentient-ai'),
                            'desc' => __('AI learns from every interaction and improves over time', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#10b981"><path d="M13 3a9 9 0 00-9 9H1l3.89 3.89.07.14L9 12H6c0-3.87 3.13-7 7-7s7 3.13 7 7-3.13 7-7 7c-1.93 0-3.68-.79-4.94-2.06l-1.42 1.42A8.954 8.954 0 0013 21a9 9 0 000-18zm-1 5v5l4.28 2.54.72-1.21-3.5-2.08V8H12z"/></svg>',
                            'fields' => [
                                ['name' => 'sentient_ai_learning_enabled', 'label' => 'Enable Continuous Learning', 'desc' => 'Track interactions, learn from user feedback, and automatically improve response quality over time.'],
                                ['name' => 'sentient_ai_auto_faq_enabled', 'label' => 'Auto-Generate FAQ Suggestions', 'desc' => 'When a question is asked 5+ times with good responses, suggest creating an FAQ entry automatically.'],
                            ],
                            'info' => __('How Sentient Memory Works:', 'sentient-ai'),
                            'info_items' => [
                                __('Tracks every query and response', 'sentient-ai'),
                                __('Automatically clusters questions into topics', 'sentient-ai'),
                                __('Learns from thumbs up/down feedback', 'sentient-ai'),
                                __('Suggests FAQs for frequently asked questions', 'sentient-ai'),
                                __('Identifies trending topics and low-quality answers', 'sentient-ai'),
                            ],
                        ],
                        [
                            'title' => __('WordPress Autopilot', 'sentient-ai'),
                            'desc' => __('AI agent that manages your WordPress site through chat', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#3b82f6"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>',
                            'fields' => [
                                ['name' => 'sentient_ai_autopilot_enabled', 'label' => 'Enable WordPress Autopilot', 'desc' => 'Allow admins to perform WordPress tasks through the chatbot. Only Administrator role can use Autopilot commands.'],
                            ],
                        ],
                        [
                            'title' => __('Local Brain: Privacy-First AI', 'sentient-ai'),
                            'desc' => __('Process AI interactions locally — zero API costs, full privacy', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#8b5cf6"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>',
                            'fields' => [
                                ['name' => 'sentient_ai_local_brain_enabled', 'label' => 'Enable Local Brain', 'desc' => 'Use fuzzy search to match FAQs locally in the browser. No data sent to external APIs. Works offline!'],
                                ['name' => 'sentient_ai_privacy_mode', 'label' => 'Privacy Mode (Never Send to External APIs)', 'desc' => 'Chatbot ONLY uses local FAQ database. No data is ever sent to external AI services.'],
                            ],
                        ],
                        [
                            'title' => __('Glass Box: Transparency', 'sentient-ai'),
                            'desc' => __('Show confidence scores and source attribution on AI responses', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#f59e0b"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>',
                            'fields' => [
                                ['name' => 'sentient_ai_show_confidence', 'label' => 'Show Confidence Scores', 'desc' => 'Display confidence badges (High/Medium/Low) on each AI response.'],
                                ['name' => 'sentient_ai_show_sources', 'label' => 'Show Source Attribution', 'desc' => 'Show which pages or FAQs the AI used to generate its answer.'],
                            ],
                            'select' => [
                                'name' => 'sentient_ai_escalation_threshold',
                                'label' => 'Escalation Threshold',
                                'options' => ['30' => '30% (Only very low confidence)', '50' => '50% (Default)', '70' => '70% (More aggressive)', '0' => 'Disabled'],
                                'desc' => 'When confidence is below this threshold, offer "Talk to a human" button.',
                            ],
                        ],
                        [
                            'title' => __('Empathy Engine: Emotion-Aware AI', 'sentient-ai'),
                            'desc' => __('Detect user emotion and adapt AI response tone automatically', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#ef4444"><path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm3.5-9c.83 0 1.5-.67 1.5-1.5S16.33 8 15.5 8 14 8.67 14 9.5s.67 1.5 1.5 1.5zm-7 0c.83 0 1.5-.67 1.5-1.5S9.33 8 8.5 8 7 8.67 7 9.5 7.67 11 8.5 11zm3.5 6.5c2.33 0 4.31-1.46 5.11-3.5H6.89c.8 2.04 2.78 3.5 5.11 3.5z"/></svg>',
                            'fields' => [
                                ['name' => 'sentient_ai_empathy_enabled', 'label' => 'Enable Empathy Engine', 'desc' => 'Analyze user messages for emotion and adapt the AI response tone automatically.'],
                                ['name' => 'sentient_ai_show_sentiment', 'label' => 'Show Sentiment Indicator', 'desc' => 'Display detected emotion (frustrated, confused, etc.) on user messages.'],
                            ],
                            'select' => [
                                'name' => 'sentient_ai_frustration_threshold',
                                'label' => 'Frustration Escalation Threshold',
                                'options' => ['2' => '2 messages (Aggressive)', '3' => '3 messages (Default)', '5' => '5 messages (Patient)'],
                                'desc' => 'After this many frustrated messages in a row, force escalation to human support.',
                            ],
                            'textarea' => [
                                'name' => 'sentient_ai_custom_system_prompt',
                                'label' => 'Custom AI System Prompt',
                                'placeholder' => 'You are a helpful assistant for our website. Provide concise, accurate answers...',
                                'desc' => 'Override the default AI system prompt. Controls how the AI behaves, its tone, and rules to follow. Leave empty to use the default prompt.',
                                'rows' => 4,
                            ],
                        ],
                        [
                            'title' => __('Content-Aware Responses', 'sentient-ai'),
                            'desc' => __('AI uses the current page content to give more relevant answers', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#6366f1"><path d="M14 2H6c-1.1 0-2 .9-2 2v16c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V8l-6-6zm-1 7V3.5L18.5 9H13zM6 20V4h5v7h7v9H6z"/></svg>',
                            'fields' => [
                                ['name' => 'sentient_ai_content_aware_enabled', 'label' => 'Enable Content-Aware Responses', 'desc' => 'When a user asks a question on a page, the AI automatically reads that page\'s content to provide more accurate, context-aware answers.'],
                            ],
                            'info' => __('How Content-Aware works:', 'sentient-ai'),
                            'info_items' => [
                                __('When the chatbot is opened on a page, we send the page title and URL with the query', 'sentient-ai'),
                                __('The AI fetches the page content and uses it as context for the response', 'sentient-ai'),
                                __('Works with any post, page, product, or custom post type', 'sentient-ai'),
                                __('No additional setup needed — just enable and the AI handles the rest', 'sentient-ai'),
                            ],
                        ],
                        [
                            'title' => __('WooCommerce Deep Integration', 'sentient-ai'),
                            'desc' => __('Product lookup, order status, recommendations, and cart info in chat', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#8b5cf6"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 10.99h7c-.53 4.12-3.28 7.79-7 8.94V12H5V6.3l7-3.11v8.8z"/></svg>',
                            'fields' => [
                                ['name' => 'sentient_ai_woo_product_info', 'label' => 'Product Info Lookup', 'desc' => 'Allow the chatbot to search and display product information by name or SKU.', 'default' => 1],
                                ['name' => 'sentient_ai_woo_order_status', 'label' => 'Order Status Checking', 'desc' => 'Allow customers to check their order status through the chatbot. Uses HPOS (High-Performance Order Storage) when available.'],
                                ['name' => 'sentient_ai_woo_recommendations', 'label' => 'Product Recommendations', 'desc' => 'Show popular product recommendations in chat responses.'],
                                ['name' => 'sentient_ai_woo_cart_info', 'label' => 'Cart Information', 'desc' => 'Allow the chatbot to display the current user\'s cart contents and total.'],
                            ],
                            'info' => __('WooCommerce Features:', 'sentient-ai'),
                            'info_items' => [
                                __('HPOS (High-Performance Order Storage) compatible — reads orders from custom wc_orders tables when enabled', 'sentient-ai'),
                                __('Product data is automatically vectorized for semantic search (title, description, attributes, reviews, FAQs, variations)', 'sentient-ai'),
                                __('Real-time webhooks fire on orders, stock changes, and reviews — logged and actionable', 'sentient-ai'),
                                __('One-click reindex all products button for vector database population', 'sentient-ai'),
                                __('WooCommerce features respect user enable/disable toggles', 'sentient-ai'),
                            ],
                        ],
                        [
                            'title' => __('Conversational Commerce Engine', 'sentient-ai'),
                            'desc' => __('AI shopping assistant: vibe search, visual shop, and gift concierge', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#ec4899"><path d="M21 9l-9-7-9 7v11h18V9zM11 18H7v-4h4v4zm6 0h-4v-4h4v4zM7 11l5-4 5 4H7z"/></svg>',
                            'fields' => [
                                ['name' => 'sentient_ai_vibe_search_enabled', 'label' => 'Semantic Vibe Search', 'desc' => 'Users describe what they want in natural language ("waterproof running shoes for Seattle rain, flat feet, $150 budget") — AI finds matching products by meaning.', 'default' => 0],
                                ['name' => 'sentient_ai_visual_shop_enabled', 'label' => 'Visual "Shop the Look"', 'desc' => 'Users paste an image URL (Instagram, Pinterest), AI describes it and finds visually similar products. Secured by allowed domain list.', 'default' => 0],
                                ['name' => 'sentient_ai_gift_concierge_enabled', 'label' => 'Gift Concierge', 'desc' => 'Guided gift-finding mode. AI asks 5 questions about the recipient and builds a personalized gift guide.', 'default' => 0],
                            ],
                            'textarea' => [
                                'name' => 'sentient_ai_visual_shop_domains',
                                'label' => 'Allowed Image Domains (one per line)',
                                'rows' => 2,
                                'default' => "instagram.com\npinterest.com",
                                'desc' => 'Only images from these domains can be analyzed. Leave empty to allow all (not recommended).',
                            ],
                            'info' => __('Commerce Engine Features:', 'sentient-ai'),
                            'info_items' => [
                                __('Vibe Search uses Vector DB embeddings to understand context — rain = waterproof, flat feet = arch support, marathon = durability', 'sentient-ai'),
                                __('Visual Shop requires OpenAI API key for image analysis. Allowed domains list prevents abuse.', 'sentient-ai'),
                                __('Gift Concierge matches products by interest, occasion, personality, and budget with rating boosts', 'sentient-ai'),
                                __('All features are toggleable and respect WooCommerce product visibility settings', 'sentient-ai'),
                            ],
                        ],
                        [
                            'title' => __('Data Management', 'sentient-ai'),
                            'desc' => __('Control what happens to your data when the plugin is deleted', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#64748b"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>',
                            'fields' => [
                                ['name' => 'sentient_ai_delete_data_on_uninstall', 'label' => 'Delete all data when plugin is uninstalled', 'desc' => 'When enabled, all plugin data (settings, API keys, database tables, uploaded files) is permanently deleted when the plugin is removed. Leave unchecked to preserve your data — you can safely reinstall and pick up where you left off.', 'default' => 0],
                            ],
                            'info' => __('About Data Management:', 'sentient-ai'),
                            'info_items' => [
                                __('By default, this is OFF — your settings and data are preserved when you delete the plugin', 'sentient-ai'),
                                __('Enable this only if you want a full, permanent cleanup when removing the plugin', 'sentient-ai'),
                                __('This setting itself is also removed once you enable full deletion', 'sentient-ai'),
                            ],
                        ],
                        [
                            'title' => __('Multilingual Chatbot', 'sentient-ai'),
                            'desc' => __('Automatically respond to visitors in their language', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#f59e0b"><path d="M12.87 15.07l-2.54-2.51.03-.03A17.52 17.52 0 0014.07 6H17V4h-7V2H8v2H1v2h11.17C11.5 7.92 10.44 9.75 9 11.35 8.07 10.32 7.3 9.19 6.69 8h-2c.73 1.63 1.73 3.17 2.98 4.56l-5.09 5.02L4 19l5-5 3.11 3.11.76-2.04zM18.5 10h-2L12 22h2l1.12-3h4.75L21 22h2l-4.5-12zm-2.62 7l1.62-4.33L19.12 17h-3.24z"/></svg>',
                            'fields' => [
                                ['name' => 'sentient_ai_multilingual_enabled', 'label' => 'Enable Multilingual Chatbot', 'desc' => 'Detect each visitor\'s browser language and instruct the AI to respond in the same language. A language switcher appears in the chat header.', 'default' => 0],
                                ['name' => 'sentient_ai_auto_translate_content', 'label' => 'Auto-Translate New Content', 'desc' => 'Automatically translate uploaded knowledge base files and FAQs into your available languages in the background. Pre-translated content is served instantly without per-query translation calls. Requires multilingual mode.', 'default' => 0],
                            ],
                            'select' => [
                                'name' => 'sentient_ai_default_language',
                                'label' => 'Default Language',
                                'options' => \SentientAi\Language_Handler::get_supported_languages(),
                                'desc' => 'Used when the visitor\'s language cannot be detected or is not available.',
                            ],
                            'textarea' => [
                                'name' => 'sentient_ai_available_languages',
                                'label' => 'Available Languages (one code per line)',
                                'rows' => 4,
                                'default' => 'en',
                                'desc' => 'Language codes the chatbot will support. The default language is always included. Example: en, ar, es, fr — one per line.',
                            ],
                        ],
                        [
                            'title' => __('Translated UI Strings', 'sentient-ai'),
                            'desc' => __('Translate chatbot interface strings for each language', 'sentient-ai'),
                            'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="#10b981"><path d="M12.87 15.07l-2.54-2.51.03-.03A17.52 17.52 0 0014.07 6H17V4h-7V2H8v2H1v2h11.17C11.5 7.92 10.44 9.75 9 11.35 8.07 10.32 7.3 9.19 6.69 8h-2c.73 1.63 1.73 3.17 2.98 4.56l-5.09 5.02L4 19l5-5 3.11 3.11.76-2.04zM18.5 10h-2L12 22h2l1.12-3h4.75L21 22h2l-4.5-12zm-2.62 7l1.62-4.33L19.12 17h-3.24z"/></svg>',
                            'custom_render' => true,
                            'fields' => [],
                        ],
                    ];
                    ?>
                    <?php foreach ($feature_cards as $card) : ?>
                        <div class="sai-card">
                            <div class="sai-card-hdr">
                                <div>
                                    <h2><?php echo wp_kses_post($card['icon']); ?> <?php echo esc_html($card['title']); ?></h2>
                                    <p><?php echo esc_html($card['desc']); ?></p>
                                </div>
                            </div>
                            <div class="sai-card-body">
                                <?php if (!empty($card['custom_render'])) : ?>
                                    <div id="sentientai-ui-translations-wrap">
                                        <div class="sai-field">
                                            <label class="sai-label"><?php esc_html_e('Select Language', 'sentient-ai'); ?></label>
                                            <select id="sentientai-ui-trans-lang" class="sai-select">
                                                <?php
                                                // Use configured available languages first; if only English is
                                                // configured (or none), fall back to all supported non-English
                                                // languages so the admin can still manage translations.
                                                $trans_options = [];
                                                $trans_avail   = \SentientAi\Language_Handler::get_available_languages();
                                                foreach ($trans_avail as $trans_code => $trans_name) {
                                                    if ('en' !== $trans_code) {
                                                        $trans_options[$trans_code] = $trans_name;
                                                    }
                                                }
                                                if (empty($trans_options)) {
                                                    $all_supported = \SentientAi\Language_Handler::get_supported_languages();
                                                    foreach ($all_supported as $trans_code => $trans_name) {
                                                        if ('en' !== $trans_code) {
                                                            $trans_options[$trans_code] = $trans_name;
                                                        }
                                                    }
                                                }
                                                ?>
                                                <option value="" disabled selected><?php esc_html_e('Select a language...', 'sentient-ai'); ?></option>
                                                <?php foreach ($trans_options as $trans_code => $trans_name) :
                                                ?>
                                                    <option value="<?php echo esc_attr($trans_code); ?>"><?php echo esc_html($trans_name); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <p class="sai-desc"><?php esc_html_e('Select a language to edit its translated UI strings. Untranslated strings fall back to English.', 'sentient-ai'); ?></p>
                                        </div>
                                        <div id="sentientai-ui-trans-fields" style="display:none;">
                                            <div class="sai-field">
                                                <label class="sai-label"><?php esc_html_e('Welcome Message', 'sentient-ai'); ?></label>
                                                <input type="text" id="sentientai-ui-trans-welcome" class="sai-input" placeholder="<?php esc_attr_e('Hi! How can I help you today?', 'sentient-ai'); ?>" />
                                            </div>
                                            <div class="sai-field">
                                                <label class="sai-label"><?php esc_html_e('Input Placeholder', 'sentient-ai'); ?></label>
                                                <input type="text" id="sentientai-ui-trans-placeholder" class="sai-input" placeholder="<?php esc_attr_e('Type your question...', 'sentient-ai'); ?>" />
                                            </div>
                                            <div class="sai-field">
                                                <label class="sai-label"><?php esc_html_e('Quick Replies (one per line)', 'sentient-ai'); ?></label>
                                                <textarea id="sentientai-ui-trans-quick" class="sai-textarea" rows="3" placeholder="<?php esc_attr_e("What are your pricing plans?\nHow do I get started?", 'sentient-ai'); ?>"></textarea>
                                            </div>
                                            <div class="sai-field">
                                                <label class="sai-label"><?php esc_html_e('Privacy Notice', 'sentient-ai'); ?></label>
                                                <textarea id="sentientai-ui-trans-privacy" class="sai-textarea" rows="2" placeholder="<?php esc_attr_e('This is an AI-powered assistant. Your messages may be processed by third-party AI services.', 'sentient-ai'); ?>"></textarea>
                                            </div>
                                            <div class="sai-field">
                                                <label class="sai-label"><?php esc_html_e('Header Title', 'sentient-ai'); ?></label>
                                                <input type="text" id="sentientai-ui-trans-header" class="sai-input" placeholder="<?php esc_attr_e('Chat with us', 'sentient-ai'); ?>" />
                                            </div>
                                            <div style="display:flex;gap:10px;margin-top:12px;flex-wrap:wrap;">
                                                <button type="button" id="sentientai-ui-trans-save" class="button button-primary"><?php esc_html_e('Save Translations', 'sentient-ai'); ?></button>
                                                <button type="button" id="sentientai-ui-trans-auto" class="button"><?php esc_html_e('Auto-Translate All', 'sentient-ai'); ?></button>
                                                <button type="button" id="sentientai-ui-trans-clear" class="button" style="color:#dc2626;"><?php esc_html_e('Clear Translations', 'sentient-ai'); ?></button>
                                            </div>
                                            <div id="sentientai-ui-trans-status" style="margin-top:10px;display:none;"></div>
                                        </div>
                                    </div>
                                <?php else : ?>
                                <?php foreach ($card['fields'] as $f) : ?>
                                    <div class="sai-field">
                                        <div class="sai-toggle-row">
                                            <label class="sai-toggle"><input type="checkbox" name="<?php echo esc_attr($f['name']); ?>" value="1" <?php checked(1, get_option($f['name'], isset($f['default']) ? $f['default'] : 1), true); ?> /><span></span></label>
                                            <div class="sai-toggle-text"><strong><?php echo esc_html($f['label']); ?></strong><span><?php echo esc_html($f['desc']); ?></span></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (!empty($card['select'])) : ?>
                                    <?php $s = $card['select']; ?>
                                    <div class="sai-field">
                                        <label class="sai-label"><?php echo esc_html($s['label']); ?></label>
                                        <select name="<?php echo esc_attr($s['name']); ?>" class="sai-select">
                                            <?php foreach ($s['options'] as $v => $l) : ?>
                                                <option value="<?php echo esc_attr($v); ?>" <?php selected(get_option($s['name'], 50), $v); ?>><?php echo esc_html($l); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if (!empty($s['desc'])) : ?>
                                            <p class="sai-desc"><?php echo esc_html($s['desc']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($card['textarea'])) : ?>
                                    <?php $ta = $card['textarea']; ?>
                                    <div class="sai-field" style="margin-top:12px;padding-left:58px;">
                                        <label class="sai-label" style="font-size:12px;"><?php echo esc_html($ta['label']); ?></label>
                                        <textarea name="<?php echo esc_attr($ta['name']); ?>" rows="<?php echo intval($ta['rows'] ?? 3); ?>" class="sai-input" placeholder="<?php echo esc_attr($ta['placeholder'] ?? ''); ?>"><?php echo esc_textarea(get_option($ta['name'], $ta['default'] ?? '')); ?></textarea>
                                        <?php if (!empty($ta['desc'])) : ?>
                                            <p class="sai-desc"><?php echo esc_html($ta['desc']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($card['info'])) : ?>
                                    <div class="sai-info-box">
                                        <strong><?php echo esc_html($card['info']); ?></strong>
                                        <ul>
                                            <?php foreach ($card['info_items'] ?? [] as $item) : ?>
                                                <li><?php echo esc_html($item); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                                <?php endif; /* custom_render */ ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if ($active_tab === 'features') : ?>
                <div class="sai-card">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="#6366f1"><path d="M9 17H7V10H9V17M13 17H11V7H13V17M17 17H15V13H17V17M19.5 19.1H4.5V5H19.5V19.1Z"/></svg>
                                <?php esc_html_e('Page Visibility Rules', 'sentient-ai'); ?>
                            </h2>
                            <p><?php esc_html_e('Control where and for whom the chatbot appears on your site', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                    <div class="sai-card-body">
                        <div class="sai-field">
                            <label class="sai-label"><?php esc_html_e('Visibility Rule', 'sentient-ai'); ?></label>
                            <select name="sentient_ai_page_rule_type" class="sai-select" style="width:auto;">
                                <option value="show_all" <?php selected(get_option('sentient_ai_page_rule_type', 'show_all'), 'show_all'); ?>><?php esc_html_e('Show on All Pages', 'sentient-ai'); ?></option>
                                <option value="show_selected" <?php selected(get_option('sentient_ai_page_rule_type', 'show_all'), 'show_selected'); ?>><?php esc_html_e('Show Only on Selected Pages', 'sentient-ai'); ?></option>
                                <option value="hide_selected" <?php selected(get_option('sentient_ai_page_rule_type', 'show_all'), 'hide_selected'); ?>><?php esc_html_e('Hide on Selected Pages', 'sentient-ai'); ?></option>
                            </select>
                            <p class="sai-desc"><?php esc_html_e('Choose whether to show the chatbot everywhere, or only on / hide from specific pages', 'sentient-ai'); ?></p>
                        </div>
                        <div class="sai-field">
                            <label class="sai-label"><?php esc_html_e('Page URLs or IDs', 'sentient-ai'); ?></label>
                            <textarea name="sentient_ai_page_rule_pages" class="sai-textarea" rows="3" placeholder="<?php esc_attr_e("/contact\n/pricing\n/privacy-policy\nor: 12, 45, 87", 'sentient-ai'); ?>"><?php echo esc_textarea(get_option('sentient_ai_page_rule_pages', '')); ?></textarea>
                            <p class="sai-desc"><?php esc_html_e('One per line. Use page slugs (/contact), URLs, or post IDs (12).', 'sentient-ai'); ?></p>
                        </div>
                        <div class="sai-field">
                            <label class="sai-label"><?php esc_html_e('User Roles', 'sentient-ai'); ?></label>
                            <select name="sentient_ai_page_rule_roles" class="sai-select" style="width:auto;">
                                <option value="" <?php selected(get_option('sentient_ai_page_rule_roles', ''), ''); ?>><?php esc_html_e('All Roles', 'sentient-ai'); ?></option>
                                <option value="logged_in" <?php selected(get_option('sentient_ai_page_rule_roles', ''), 'logged_in'); ?>><?php esc_html_e('Logged-in Users Only', 'sentient-ai'); ?></option>
                                <option value="logged_out" <?php selected(get_option('sentient_ai_page_rule_roles', ''), 'logged_out'); ?>><?php esc_html_e('Logged-out Users Only', 'sentient-ai'); ?></option>
                            </select>
                            <p class="sai-desc"><?php esc_html_e('Restrict chatbot visibility to specific user groups.', 'sentient-ai'); ?></p>
                        </div>
                        <div class="sai-field" style="border-top:1px solid #e5e7eb;padding-top:20px;margin-top:8px;">
                            <?php
                            $bh = get_option('sentient_ai_business_hours', '');
                            $bh_data = $bh ? json_decode($bh, true) : ['enabled' => false, 'open' => '09:00', 'close' => '17:00', 'days' => [1,2,3,4,5]];
                            $day_names = [__('Sun', 'sentient-ai'), __('Mon', 'sentient-ai'), __('Tue', 'sentient-ai'), __('Wed', 'sentient-ai'), __('Thu', 'sentient-ai'), __('Fri', 'sentient-ai'), __('Sat', 'sentient-ai')];
                            ?>
                            <div class="sai-toggle-row" style="margin-bottom:12px;">
                                <label class="sai-toggle"><input type="checkbox" id="sentientai-bh-toggle" value="1" <?php checked(!empty($bh_data['enabled'])); ?> /><span></span></label>
                                <div class="sai-toggle-text"><strong><?php esc_html_e('Business Hours Only', 'sentient-ai'); ?></strong><span><?php esc_html_e('Only show the chatbot during specified hours', 'sentient-ai'); ?></span></div>
                            </div>
                            <div id="sentientai-bh-fields" style="display:<?php echo !empty($bh_data['enabled']) ? 'flex' : 'none'; ?>;gap:16px;flex-wrap:wrap;padding-left:48px;">
                                <div>
                                    <label class="sai-label" style="font-size:12px;margin-bottom:4px;"><?php esc_html_e('Open', 'sentient-ai'); ?></label>
                                    <input type="time" id="sentientai-bh-open" value="<?php echo esc_attr($bh_data['open'] ?? '09:00'); ?>" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;" />
                                </div>
                                <div>
                                    <label class="sai-label" style="font-size:12px;margin-bottom:4px;"><?php esc_html_e('Close', 'sentient-ai'); ?></label>
                                    <input type="time" id="sentientai-bh-close" value="<?php echo esc_attr($bh_data['close'] ?? '17:00'); ?>" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;" />
                                </div>
                                <div>
                                    <label class="sai-label" style="font-size:12px;margin-bottom:4px;"><?php esc_html_e('Days', 'sentient-ai'); ?></label>
                                    <div style="display:flex;gap:4px;">
                                        <?php foreach ($day_names as $i => $name): ?>
                                            <label style="display:flex;flex-direction:column;align-items:center;gap:2px;cursor:pointer;font-size:11px;color:#64748b;">
                                                <input type="checkbox" class="bh-day" value="<?php echo esc_attr($i); ?>" <?php echo in_array($i, $bh_data['days'] ?? [1,2,3,4,5]) ? 'checked' : ''; ?> style="accent-color:#6366f1;" />
                                                <?php echo esc_html($name); ?>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" name="sentient_ai_business_hours" id="sentientai-bh-json" value="<?php echo esc_attr($bh); ?>" />
                        </div>
                    </div>
                </div>
                <div class="sai-card" style="border-left:4px solid #8b5cf6;">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="#8b5cf6"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 10.99h7c-.53 4.12-3.28 7.79-7 8.94V12H5V6.3l7-3.11v8.8z"/></svg>
                                <?php esc_html_e('Role-Based Query Limits', 'sentient-ai'); ?>
                            </h2>
                            <p><?php esc_html_e('Set maximum queries per user role to control API costs', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                    <div class="sai-card-body">
                        <div class="sai-field">
                            <div class="sai-toggle-row">
                                <input type="hidden" name="sentient_ai_role_limit_enabled" value="0" />
                                <label class="sai-toggle"><input type="checkbox" name="sentient_ai_role_limit_enabled" value="1" <?php checked(1, get_option('sentient_ai_role_limit_enabled'), true); ?> /><span></span></label>
                                <div class="sai-toggle-text"><strong><?php esc_html_e('Enable Query Limits', 'sentient-ai'); ?></strong><span><?php esc_html_e('Limit the number of queries per user per day based on their role', 'sentient-ai'); ?></span></div>
                            </div>
                        </div>
                        <div class="sai-field" id="sentientai-role-limit-field">
                            <label class="sai-label"><?php esc_html_e('Max Queries per User per Day', 'sentient-ai'); ?></label>
                            <input type="number" name="sentient_ai_role_limit_queries" value="<?php echo esc_attr(get_option('sentient_ai_role_limit_queries', 50)); ?>" min="0" max="1000" class="sai-input" style="width:150px;" />
                            <p class="sai-desc"><?php esc_html_e('When a logged-in user exceeds this limit, the chatbot will show a rate limit message for the rest of the day.', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                </div>
                <div class="sai-card" style="border-left:4px solid #10b981;">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="#10b981"><path d="M19 3h-1V1h-2v2H8V1H6v2H5c-1.11 0-2 .9-2 2v14c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 3c1.66 0 3 1.34 3 3s-1.34 3-3 3-3-1.34-3-3 1.34-3 3-3zm6 12H6v-1c0-2 4-3.1 6-3.1s6 1.1 6 3.1v1z"/></svg>
                                <?php esc_html_e('Meeting Booking (Calendly)', 'sentient-ai'); ?>
                            </h2>
                            <p><?php esc_html_e('Let visitors book meetings directly from the chat', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                    <div class="sai-card-body">
                        <div class="sai-field">
                            <div class="sai-toggle-row">
                                <input type="hidden" name="sentient_ai_calendly_enabled" value="0" />
                                <label class="sai-toggle"><input type="checkbox" name="sentient_ai_calendly_enabled" value="1" <?php checked(1, get_option('sentient_ai_calendly_enabled'), true); ?> /><span></span></label>
                                <div class="sai-toggle-text"><strong><?php esc_html_e('Enable Meeting Booking', 'sentient-ai'); ?></strong><span><?php esc_html_e('Show a "Book a meeting" button in the chatbot', 'sentient-ai'); ?></span></div>
                            </div>
                        </div>
                        <div class="sai-field">
                            <label class="sai-label"><?php esc_html_e('Calendly URL', 'sentient-ai'); ?></label>
                            <input type="url" name="sentient_ai_calendly_url" value="<?php echo esc_attr(get_option('sentient_ai_calendly_url', '')); ?>" class="sai-input" placeholder="https://calendly.com/your-name" />
                            <p class="sai-desc"><?php esc_html_e('Paste your Calendly booking link. A "Schedule a meeting" button will appear in the chat.', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($active_tab === 'privacy') : ?>
                    <div class="sai-card">
                        <div class="sai-card-hdr">
                            <div>
                                <h2>
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="#6366f1"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zM12 17c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
                                    <?php esc_html_e('Privacy & Compliance', 'sentient-ai'); ?>
                                </h2>
                                <p><?php esc_html_e('Ensure GDPR/CCPA compliance and data protection', 'sentient-ai'); ?></p>
                            </div>
                        </div>
                        <div class="sai-card-body">
                            <div class="sai-field">
                                <div class="sai-toggle-row">
                                    <label class="sai-toggle"><input type="checkbox" name="sentient_ai_show_privacy_notice" value="1" <?php checked(1, get_option('sentient_ai_show_privacy_notice', 1), true); ?> /><span></span></label>
                                    <div class="sai-toggle-text"><strong><?php esc_html_e('Show Privacy Notice', 'sentient-ai'); ?></strong><span><?php esc_html_e('Display AI disclosure and data privacy notice. Recommended for GDPR/CCPA compliance.', 'sentient-ai'); ?></span></div>
                                </div>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Custom Privacy Notice Text', 'sentient-ai'); ?></label>
                                <textarea name="sentient_ai_privacy_notice_text" class="sai-textarea" rows="3" placeholder="<?php esc_attr_e('This is an AI-powered assistant. Your messages may be processed by third-party AI services.', 'sentient-ai'); ?>"><?php echo esc_textarea(get_option('sentient_ai_privacy_notice_text', '')); ?></textarea>
                                <p class="sai-desc"><?php esc_html_e('Custom message shown in the chat privacy notice. Leave blank to use the default text.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Privacy Policy URL', 'sentient-ai'); ?></label>
                                <input type="url" name="sentient_ai_privacy_policy_url" value="<?php echo esc_attr(get_option('sentient_ai_privacy_policy_url', get_privacy_policy_url())); ?>" class="sai-input" placeholder="<?php echo esc_attr(get_privacy_policy_url()); ?>" />
                                <p class="sai-desc"><?php esc_html_e('Link to your privacy policy. Leave blank to use site default.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <div class="sai-toggle-row">
                                    <label class="sai-toggle"><input type="checkbox" name="sentient_ai_enable_file_logging" value="1" <?php checked(1, get_option('sentient_ai_enable_file_logging'), true); ?> /><span></span></label>
                                    <div class="sai-toggle-text"><strong><?php esc_html_e('Enable File Logging', 'sentient-ai'); ?></strong><span><?php esc_html_e('Log chatbot events to a file for debugging purposes.', 'sentient-ai'); ?></span></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Log Cleanup Settings -->
                    <div class="sai-card" style="margin-top:20px;border-left:4px solid #f59e0b;">
                        <div class="sai-card-hdr">
                            <div>
                                <h2>
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="#f59e0b"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                                    <?php esc_html_e('Scheduled Log Cleanup', 'sentient-ai'); ?>
                                </h2>
                                <p><?php esc_html_e('Automatically purge old log entries to keep your database lean', 'sentient-ai'); ?></p>
                            </div>
                        </div>
                        <div class="sai-card-body">
                            <div class="sai-field">
                                <div class="sai-toggle-row">
                                    <input type="hidden" name="sentient_ai_log_cleanup_enabled" value="0" />
                                    <label class="sai-toggle"><input type="checkbox" name="sentient_ai_log_cleanup_enabled" value="1" <?php checked(1, get_option('sentient_ai_log_cleanup_enabled', 1), true); ?> /><span></span></label>
                                    <div class="sai-toggle-text"><strong><?php esc_html_e('Enable Automatic Cleanup', 'sentient-ai'); ?></strong><span><?php esc_html_e('Run daily cleanup to remove old log entries', 'sentient-ai'); ?></span></div>
                                </div>
                            </div>
                            <div class="sai-field">
                                <label class="sai-label"><?php esc_html_e('Retention Period (days)', 'sentient-ai'); ?></label>
                                <input type="number" name="sentient_ai_log_retention_days" value="<?php echo esc_attr(get_option('sentient_ai_log_retention_days', 90)); ?>" min="7" max="365" class="sai-input" style="width:150px;" />
                                <p class="sai-desc"><?php esc_html_e('Log entries older than this many days will be automatically deleted. Default: 90 days.', 'sentient-ai'); ?></p>
                            </div>
                            <div class="sai-field">
                                <div class="sai-toggle-row">
                                    <input type="hidden" name="sentient_ai_cleanup_file_logs" value="0" />
                                    <label class="sai-toggle"><input type="checkbox" name="sentient_ai_cleanup_file_logs" value="1" <?php checked(1, get_option('sentient_ai_cleanup_file_logs'), false); ?> /><span></span></label>
                                    <div class="sai-toggle-text"><strong><?php esc_html_e('Also Clear File Logs', 'sentient-ai'); ?></strong><span><?php esc_html_e('Clear the debug.log file during cleanup', 'sentient-ai'); ?></span></div>
                                </div>
                            </div>
                            <?php
                            $last_cleanup = get_transient('sentient_ai_last_cleanup');
                            if ($last_cleanup) :
                            ?>
                            <div style="margin-top:12px;padding:12px;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0;font-size:13px;">
                                <strong><?php esc_html_e('Last Cleanup:', 'sentient-ai'); ?></strong>
                                <?php echo esc_html($last_cleanup['date']); ?>
                                &mdash;
                                <?php
                                printf(
                                    esc_html__('Deleted %d entries', 'sentient-ai'),
                                    absint($last_cleanup['deleted'])
                                );
                                ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Settings Import/Export -->
                    <div class="sai-card" style="margin-top:20px;border-left:4px solid #0ea5e9;">
                        <div class="sai-card-hdr">
                            <div>
                                <h2>
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="#0ea5e9"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                                    <?php esc_html_e('Settings Import / Export', 'sentient-ai'); ?>
                                </h2>
                                <p><?php esc_html_e('Transfer your plugin configuration between sites', 'sentient-ai'); ?></p>
                            </div>
                        </div>
                        <div class="sai-card-body">
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
                                <div style="padding:20px;background:#f0fdf4;border-radius:10px;border:1px solid #bbf7d0;">
                                    <h4 style="margin:0 0 8px;color:#166534;">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="#166534" style="vertical-align:middle;margin-right:4px;"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                                        <?php esc_html_e('Export Settings', 'sentient-ai'); ?>
                                    </h4>
                                    <p style="font-size:13px;color:#166534;margin:0 0 12px;"><?php esc_html_e('Download all plugin settings as a JSON file.', 'sentient-ai'); ?></p>
                                    <button type="button" id="sai-export-settings" class="button button-primary" style="background:#166534;border-color:#166534;">
                                        <?php esc_html_e('Download Settings', 'sentient-ai'); ?>
                                    </button>
                                </div>
                                <div style="padding:20px;background:#fef2f2;border-radius:10px;border:1px solid #fecaca;">
                                    <h4 style="margin:0 0 8px;color:#991b1b;">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="#991b1b" style="vertical-align:middle;margin-right:4px;"><path d="M9 16h6v-6h4l-7-7-7 7h4v6zm-4 2h14v2H5v-2z"/></svg>
                                        <?php esc_html_e('Import Settings', 'sentient-ai'); ?>
                                    </h4>
                                    <p style="font-size:13px;color:#991b1b;margin:0 0 12px;"><?php esc_html_e('Upload a previously exported settings file. This will overwrite current settings.', 'sentient-ai'); ?></p>
                                    <input type="file" id="sai-import-file" accept=".json" style="display:none;" />
                                    <button type="button" id="sai-import-settings" class="button button-secondary">
                                        <?php esc_html_e('Choose File & Import', 'sentient-ai'); ?>
                                    </button>
                                </div>
                            </div>
                            <div id="sai-import-status" style="margin-top:12px;display:none;"></div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($active_tab === 'debug') :
                    $provider_errors = get_option('sentient_ai_provider_errors', []);
                    $provider_names = [
                        'openai'      => 'OpenAI',
                        'claude'      => 'Claude',
                        'gemini'      => 'Gemini',
                        'openrouter'  => 'OpenRouter',
                        'huggingface' => 'Hugging Face',
                    ];
                ?>
                <div class="sai-card">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="#6366f1"><path d="M20 8h-2.81c-.45-.78-1.07-1.4-1.82-1.81V3c0-.55-.45-1-1-1H8c-.55 0-1 .45-1 1v3.19C5.45 7.6 4.83 8.21 4.38 9H2c-.55 0-1 .45-1 1v4c0 .55.45 1 1 1h2.81c.45.78 1.07 1.4 1.82 1.81V21c0 .55.45 1 1 1h8c.55 0 1-.45 1-1v-3.19c.75-.41 1.37-1.03 1.82-1.81H22c.55 0 1-.45 1-1v-4c0-.55-.45-1-1-1zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.65 0-3 1.35-3 3s1.35 3 3 3 3-1.35 3-3-1.35-3-3-3z"/></svg>
                                <?php esc_html_e('Provider Debug Log', 'sentient-ai'); ?>
                            </h2>
                            <p><?php esc_html_e('AI provider errors and API failures. Shows the last 50 errors.', 'sentient-ai'); ?></p>
                        </div>
                        <?php if (!empty($provider_errors)) : ?>
                        <button type="button" id="sai-clear-debug-errors" class="sai-btn sai-btn-outline" style="white-space:nowrap;border-color:#fecaca;color:#991b1b;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="margin-right:4px;"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                            <?php esc_html_e('Clear All Errors', 'sentient-ai'); ?>
                        </button>
                        <?php endif; ?>
                    </div>
                    <div class="sai-card-body">
                        <?php if (empty($provider_errors)) : ?>
                            <div style="text-align:center;padding:40px;color:#94a3b8;">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="#e2e8f0" style="margin-bottom:12px;"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                                <p style="margin:0;font-size:14px;"><?php esc_html_e('No provider errors recorded yet.', 'sentient-ai'); ?></p>
                                <p style="margin:4px 0 0;font-size:13px;"><?php esc_html_e('Errors will appear here when AI providers fail.', 'sentient-ai'); ?></p>
                            </div>
                        <?php else : ?>
                            <div class="sai-table-wrap">
                                <table class="sai-table">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e('Time', 'sentient-ai'); ?></th>
                                            <th><?php esc_html_e('Provider', 'sentient-ai'); ?></th>
                                            <th><?php esc_html_e('Error', 'sentient-ai'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (array_reverse($provider_errors) as $err) : ?>
                                            <tr>
                                                <td>
                                                    <div style="font-weight:600;color:#1e293b;white-space:nowrap;"><?php echo esc_html($err['timestamp'] ?? ''); ?></div>
                                                </td>
                                                <td>
                                                    <span class="sai-badge blue"><?php echo esc_html($provider_names[$err['provider'] ?? ''] ?? ucfirst($err['provider'] ?? 'unknown')); ?></span>
                                                </td>
                                                <td>
                                                    <div style="color:#64748b;font-size:13px;max-width:600px;word-break:break-word;">
                                                        <?php echo esc_html($err['error'] ?? ''); ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <script>
                document.addEventListener('DOMContentLoaded', function() {
                    var btn = document.getElementById('sai-clear-debug-errors');
                    if (btn) {
                        btn.addEventListener('click', function() {
                            if (!confirm('<?php echo esc_js(__('Are you sure you want to clear all provider errors?', 'sentient-ai')); ?>')) return;
                            jQuery.post(ajaxurl, { action: 'sentientai_clear_debug_errors', nonce: '<?php echo esc_js(wp_create_nonce('sentientai_clear_debug_errors')); ?>' }, function(res) {
                                if (res && res.success) location.reload();
                            });
                        });
                    }
                });
                </script>
                <?php endif; ?>

                <?php if ($active_tab === 'help') : ?>
                <div class="sai-card">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="#6366f1"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 17h-2v-2h2v2zm2.07-7.75l-.9.92C13.45 12.9 13 13.5 13 15h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H8c0-2.21 1.79-4 4-4s4 1.79 4 4c0 .88-.36 1.68-.93 2.25z"/></svg>
                                <?php esc_html_e('Feature Guide & Documentation', 'sentient-ai'); ?>
                            </h2>
                            <p><?php esc_html_e('Complete reference for every setting in the plugin', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                    <div class="sai-card-body" style="line-height:1.7">

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('General Tab', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('Enable Chatbot', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Master switch. Turns the chatbot on or off across your entire site.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Welcome Message', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('First message users see when they open the chat. Use it to greet visitors or set expectations.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('AI Provider', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Choose which AI service powers your chatbot (OpenAI, Claude, Gemini, OpenRouter, Hugging Face). Each requires its own API key.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Chat Bubble Position', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Where the floating chat button appears: bottom-right or bottom-left.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Session Chat History', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Keep conversation history in the browser tab so users can scroll back. Also enables the Export button.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Context Size', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('How many previous messages to send as context to the AI. More = better understanding but higher API cost.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Quick Reply Suggestions', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Clickable suggestion chips shown after the welcome message (one per line, max 5). Helps guide visitors.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Cost per 1,000 Queries', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Estimated API cost per 1K queries. Enables cost tracking on the Usage Stats page and dashboard widget.', 'sentient-ai'); ?></td></tr>
                        </table>

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('AI Providers Tab', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('API Keys', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Enter the API key for your chosen provider. Keys are stored securely in the database and never exposed to visitors.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Model Selection', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Choose the AI model. Different models have different capabilities, speed, and cost. Check your provider for options.', 'sentient-ai'); ?></td></tr>
                        </table>

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('Widget Tab', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('Widget Theme', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Color preset (Indigo, Ocean, Emerald, Rose, Amber, Slate) or Custom for full control.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Primary / Header Color', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Custom colors for the chat bubble and header gradient. Use hex codes.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Border Radius', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Rounded corners of the chat window (0 = square, 24 = very round).', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Canned Responses', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Predefined quick-reply buttons. Each has a label (what the visitor clicks) and a response (what the bot sends).', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Pre-Chat Form', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Collect visitor name and/or email before they start chatting. Data is saved to Sentient AI → Contacts. Persists per browser session.', 'sentient-ai'); ?></td></tr>
                        </table>

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('Features Tab', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('Self-Learning AI', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('AI learns from user feedback (thumbs up/down), clusters topics, and suggests new FAQs. View progress in Learning Dashboard.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Auto FAQ Generation', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Automatically creates FAQ entries from low-confidence conversations. Review them in the FAQ manager.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('WordPress Autopilot', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Admin-only feature. Perform WordPress tasks (create posts, manage plugins, etc.) through the chatbot using slash commands.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Local Brain', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Fuzzy-search FAQs in the browser. Zero API cost, works offline, full privacy. Enable alongside cloud AI for best results.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Privacy Mode', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Chatbot uses ONLY the local FAQ database. No data is ever sent to external AI services. Best for sensitive environments.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Glass Box (Confidence + Sources)', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Shows confidence percentage and which pages/FAQs the AI used. Builds trust. Escalation threshold auto-offers "Talk to a human" for low-confidence answers.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Empathy Engine', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Detects user emotion (frustrated, confused, urgent, happy) and adapts AI tone. After N frustrated messages, auto-escalates to human support.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Content-Aware Responses', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('AI reads the current page content to give more relevant answers. Works with posts, pages, products, and custom post types.', 'sentient-ai'); ?></td></tr>
                        </table>

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('Privacy Tab', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('Privacy Notice', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Shows an AI disclosure banner in the chat window. Recommended for GDPR/CCPA compliance.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Privacy Policy URL', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Link shown in the privacy notice. Defaults to your WordPress privacy policy page.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('File Logging', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Logs chatbot events to wp-content/sentientai-logs/ for debugging. Disable in production.', 'sentient-ai'); ?></td></tr>
                        </table>

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('Privacy & Visibility Settings', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('Page Rules', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Show everywhere, show only on specific pages, or hide on specific pages. Enter page IDs or URL paths (one per line).', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('User Role Filter', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Show chatbot only to logged-in users, only to guests, or to everyone.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Business Hours', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Only show chatbot during specified hours and days. Visitors outside hours see nothing.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Rate Limiting', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Max queries per logged-in user per day. Prevents abuse. Resets daily.', 'sentient-ai'); ?></td></tr>
                        </table>

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('Contact Collection', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('Pre-Chat Form', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Enable in Widget tab. Collects name and/or email before chatting. Visitors must complete it to start a conversation.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Where Data Goes', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Saved to Sentient AI → Contacts admin page. Also attached to each chat query for context. Stored per session in browser.', 'sentient-ai'); ?></td></tr>
                        </table>

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('MCP Server (Model Context Protocol)', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('What is MCP?', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Model Context Protocol is an open standard that lets AI agents (Claude Desktop, Cursor, ChatGPT, etc.) connect to your WordPress site. They can query your chatbot, search FAQs, manage content, and more.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('How to Enable', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Go to Sentient AI → MCP Server. Toggle "Enable MCP Server" on and copy the API key.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Available Tools', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('sentientai_chat, sentientai_search_faq, sentientai_list_faqs, sentientai_create_faq, sentientai_get_contacts, sentientai_get_stats, sentientai_get_low_confidence, sentientai_manage_wp', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Resources', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('sentientai://faqs, sentientai://stats, sentientai://contacts — read-only data sources for AI agents.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Prompts', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('sentientai_site_overview, sentientai_faq_improvement — pre-built prompts for common tasks.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Security', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('All requests require Bearer token authentication. WordPress management commands require admin login. API key can be regenerated anytime.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Client Setup', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('In Claude Desktop or Cursor, add the endpoint URL and API key to your MCP config. See MCP Server page for config examples.', 'sentient-ai'); ?></td></tr>
                        </table>

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('GEO Scanner (Generative Engine Optimization)', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('What is GEO?', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Generative Engine Optimization ensures your content gets cited by AI-powered search engines (Google SGE, Perplexity, ChatGPT Search). The scanner analyzes your content and scores how likely it is to be cited.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('How to Use', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Go to Sentient AI → GEO Scanner. Click on any content to scan it. You\'ll get a score (0-100) with breakdown by factor and actionable suggestions.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('10 Factors Analyzed', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Content Length, Structured Data, FAQ Section, Citations, Statistics, Author Credibility, Content Structure, Meta Description, Lists & Tables, Title Optimization.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Quick Fixes', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Some issues can be auto-fixed: adding Article schema, adding FAQ schema section. Click "Apply" next to any quick fix.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Target Score', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Aim for 75+ score. Content scoring below 50 needs significant improvement. Above 80 is well-optimized for AI citation.', 'sentient-ai'); ?></td></tr>
                        </table>

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('Admin Pages', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:12px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('Sentient AI (Settings)', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Main settings page with 7 tabs: General, Providers, Widget, Features, Privacy, Help.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Query Logs', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('View all chatbot queries, responses, confidence scores, and session data.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Conversations', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Full conversation threads grouped by session. See the complete chat flow.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Low Confidence', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Queries where the AI was unsure. Use these to improve your FAQ database.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Sentiment Analytics', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Charts showing user emotion trends over time. Identify frustration patterns.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Learning Dashboard', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Track AI learning progress: topic clusters, feedback trends, suggested FAQs.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Autopilot Log', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('History of admin commands executed through the chatbot (Autopilot feature).', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Sentient Insights', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('AI-generated recommendations to improve your chatbot performance.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Contacts', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Visitor contact info collected via the Pre-Chat Form. Shows name, email, IP, query count, last seen.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Vector DB', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Semantic AI search with two-tier architecture: Local MySQL for shared hosting, Pinecone/Supabase for scale.', 'sentient-ai'); ?></td></tr>
                        </table>

                        <h3 style="margin:0 0 12px;color:#4f46e5;font-size:16px;border-bottom:2px solid #e5e7eb;padding-bottom:8px"><?php esc_html_e('Vector Database (Semantic Search)', 'sentient-ai'); ?></h3>
                        <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px">
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;width:220px;border:1px solid #e5e7eb"><?php esc_html_e('What it does', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Finds relevant content by meaning, not just keywords. When a visitor asks a question, the chatbot searches for semantically similar content using vector embeddings.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Local MySQL Engine', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Stores embeddings in your WordPress MySQL database. Uses PHP cosine similarity. No external APIs, no custom PHP extensions. Works on shared hosting (Bluehost, SiteGround, GoDaddy). Best for up to 10K posts.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Pinecone Engine', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Cloud vector database. SOC 2 & GDPR compliant. Handles millions of vectors. Requires API key and index name. Free tier available.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Supabase Engine', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Cloud database with pgvector. SOC 2 compliant. Requires project URL and service role key. Free tier available.', 'sentient-ai'); ?></td></tr>
                            <tr style="background:#f8fafc"><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Embeddings', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Uses OpenAI text-embedding-ada-002 if configured. Falls back to built-in hash-based embedding that works without any API key.', 'sentient-ai'); ?></td></tr>
                            <tr><td style="padding:10px 14px;font-weight:600;border:1px solid #e5e7eb"><?php esc_html_e('Auto-Indexing', 'sentient-ai'); ?></td><td style="padding:10px 14px;border:1px solid #e5e7eb"><?php esc_html_e('Vectors are automatically generated when posts, pages, or FAQs are saved. View index status in Sentient AI → Vector DB.', 'sentient-ai'); ?></td></tr>
                        </table>

                    </div>
                </div>
                <?php endif; ?>

                <div class="sai-submit-bar">
                    <button type="submit" class="sai-submit-btn">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M17 3H5c-1.11 0-2 .9-2 2v14c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V7l-4-4zm-5 16c-1.66 0-3-1.34-3-3s1.34-3 3-3 3 1.34 3 3-1.34 3-3 3zm3-10H5V5h10v4z"/></svg>
                        <?php esc_html_e('Save Settings', 'sentient-ai'); ?>
                    </button>
                    <p class="sai-submit-note"><?php esc_html_e('Changes take effect immediately after saving.', 'sentient-ai'); ?></p>
                </div>
            </form>
        </div>



        <?php
        self::render_help_chatbot();
    }

    public static function render_help_chatbot() {
        ?>
        <div id="sai-help-chatbot">
            <div id="sai-help-chatbot-window">
                <div class="sai-help-header">
                    <div class="sai-help-header-left">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12c0 2.84 1.16 5.41 3.04 7.28L4 22l3.04-1.04C8.89 22.06 10.41 22.5 12 22.5c5.52 0 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
                        <div>
                            <div class="sai-help-header-title">Sentient AI Help</div>
                        </div>
                    </div>
                    <button class="sai-help-close" id="sai-help-close-btn">&times;</button>
                </div>
                <div class="sai-help-messages" id="sai-help-messages">
                    <div class="sai-help-msg-row">
                        <div class="sai-help-avatar">
                            <svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12c0 2.84 1.16 5.41 3.04 7.28L4 22l3.04-1.04C8.89 22.06 10.41 22.5 12 22.5c5.52 0 10-4.48 10-10S17.52 2 12 2z"/></svg>
                        </div>
                        <div class="sai-help-bubble bot">
                            Hi! I can help you configure Sentient AI. Ask me about:
                            <div class="sai-help-quick-wrap">
                                <button class="sai-help-quick" data-query="How to setup?">How to setup?</button>
                                <button class="sai-help-quick" data-query="API Key help">API Key help</button>
                                <button class="sai-help-quick" data-query="Widget options">Widget options</button>
                                <button class="sai-help-quick" data-query="FAQ training">FAQ training</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="sai-help-input-bar">
                    <input id="sai-help-input" class="sai-help-input" type="text" placeholder="Type your question...">
                    <button class="sai-help-send-btn" id="sai-help-send-btn">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
                    </button>
                </div>
            </div>
            <button class="sai-help-fab" id="sai-help-fab">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12c0 2.84 1.16 5.41 3.04 7.28L4 22l3.04-1.04C8.89 22.06 10.41 22.5 12 22.5c5.52 0 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
            </button>
        </div>
        <script>
        (function() {
            var saiHelpFAQs = [
                {q:'setup enable activate enable quick start installation getting started configure turn on', a:'Go to Settings > General tab. 1) Enable the chatbot toggle. 2) Select your AI provider (OpenAI, Claude, etc). 3) Enter your API key. 4) Click Save. The chatbot will appear on your site instantly!'},
                {q:'api key provider openai claude gemini openrouter huggingface token connect', a:'Open your provider dashboard (e.g. platform.openai.com), create an API key, paste it in Settings > Providers tab. We support OpenAI, Claude, Gemini, OpenRouter, and HuggingFace.'},
                {q:'widget options customize position color bubble greeting label appearance', a:'Go to Settings > Widget tab to customize position (bottom-right/left), colors, greeting message, and the bubble label. You can also set which pages show the chatbot.'},
                {q:'faq training knowledge base teach train qa pair import bulk', a:'Go to Training > FAQ tab to add Q&A pairs. The chatbot uses these as its knowledge base. You can also bulk import FAQs or train from existing pages/posts.'},
                {q:'memory conversation history chat remember context', a:'Sentient AI remembers previous conversations. Enable Memory in Settings > Features > Memory tab. Conversations are stored in your WordPress database.'},
                {q:'autopilot automatic ai answer fallback no match', a:'Autopilot mode lets the AI automatically answer without FAQ matches. Enable it in Settings > Features > Autopilot tab. It uses your AI provider to generate answers.'},
                {q:'glass box source transparency citation show origin', a:'Glass Box transparency shows users the source of each answer. Enable in Settings > Features > Glass Box tab.'},
                {q:'privacy gdpr data retention delete compliance', a:'All data stays on your WordPress site. No external tracking. Configure data retention in Settings > Privacy tab.'},
                {q:'woocommerce product order status shop integration', a:'Enable WooCommerce integration in Settings > Features > WooCommerce tab. The chatbot can answer product questions and order status.'},
                {q:'mcp model context protocol external tool connect claude cursor rest api', a:'MCP (Model Context Protocol) lets external AI tools connect to your chatbot. Configure in Tools > MCP tab.'},
                {q:'vector db semantic search embedding pinecone supabase mysql local', a:'Vector DB stores content embeddings for semantic search. Configure in Tools > Vector DB tab. Supports Local MySQL, Pinecone, and Supabase.'},
                {q:'analytics stats log usage query conversation report', a:'Go to Analytics tab. Query Logs show all questions/responses. Usage Stats track daily volume. Export data available.'},
                {q:'troubleshoot error not working broken fix debug', a:'1) Check enabled in Dashboard. 2) Verify API key. 3) Check provider API status. 4) Train more FAQs. 5) Check page visibility settings. 6) Check PHP error log.'},
                {q:'roles permission access capability admin editor subscriber', a:'Configure in Settings > Features > Role Limits. Set limits for admin/editor/subscriber. Control who views analytics and modifies settings.'},
                {q:'calendly appointment booking schedule meeting', a:'Enable in Settings > Features > Calendly tab. Enter your Calendly URL. Chatbot schedules meetings directly from chat.'},
                {q:'content aware page context url product specific', a:'Enable in Settings > Features > Content-Aware tab. Chatbot reads current page content for relevant answers.'},
                {q:'empathy emotional tone sentiment frustrated kind', a:'Enable in Settings > Features > Empathy tab. Detects user frustration and adjusts tone.'},
                {q:'page rules show hide specific pages urls conditions', a:'Configure in Settings > Features > Page Rules. Show/hide on specific pages. Set different greetings per page.'},
                {q:'embed shortcode elementor divi beaver builder manual', a:'Auto-loads via WordPress hook. For manual embed use [sentient_ai_chat] shortcode. Compatible with Elementor, Divi, Beaver Builder.'},
                {q:'help contact support docs documentation guide', a:'Click any topic above or type your question. For detailed docs visit searchjetengine.com/docs/'}
            ];
            function saiHelpFind(query) {
                var words = query.toLowerCase().replace(/[^a-z0-9 ]/g,'').trim().split(/\s+/);
                var best = null, bestScore = 0;
                for (var i = 0; i < saiHelpFAQs.length; i++) {
                    var score = 0, doc = saiHelpFAQs[i];
                    for (var w = 0; w < words.length; w++) {
                        var kw = words[w];
                        if (kw.length < 2) continue;
                        if (doc.q.indexOf(kw) !== -1) score += 2;
                        if (doc.a.indexOf(kw) !== -1) score += 1;
                    }
                    if (score > bestScore) { bestScore = score; best = doc; }
                }
                return best && bestScore > 0 ? best.a : null;
            }
            function saiHelpSend(text) {
                if (!text || text.length < 2) return;
                var box = document.getElementById('sai-help-messages');
                var input = document.getElementById('sai-help-input');
                input.value = '';
                var userHtml = '<div class="sai-help-msg-row user"><div class="sai-help-bubble user">' + text.replace(/</g,'&lt;') + '</div></div>';
                box.insertAdjacentHTML('beforeend', userHtml);
                box.scrollTop = box.scrollHeight;
                var localAnswer = saiHelpFind(text);
                var contactHtml = '<div class="sai-help-contact"><span>Still stuck?</span><a class="sai-help-contact-btn sai-help-contact-email" href="mailto:info@dynamicweblab.com">Email us</a><a class="sai-help-contact-btn sai-help-contact-wa" href="https://wa.me/971581812436" target="_blank">WhatsApp us</a></div>';
                if (localAnswer) {
                    setTimeout(function(){
                        var botHtml = '<div class="sai-help-msg-row"><div class="sai-help-avatar"><svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12c0 2.84 1.16 5.41 3.04 7.28L4 22l3.04-1.04C8.89 22.06 10.41 22.5 12 22.5c5.52 0 10-4.48 10-10S17.52 2 12 2z"/></svg></div><div class="sai-help-bubble bot">' + localAnswer + '</div></div>';
                        box.insertAdjacentHTML('beforeend', botHtml);
                        box.scrollTop = box.scrollHeight;
                    }, 300);
                    return;
                }
                var xhr = new XMLHttpRequest();
                xhr.open('POST', '<?php echo esc_url(admin_url('admin-ajax.php')); ?>', true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.onreadystatechange = function() {
                    if (xhr.readyState === 4 && xhr.status === 200) {
                        var resp = JSON.parse(xhr.responseText);
                        var answer = resp.data && resp.data.answer ? resp.data.answer : 'I can help with setup, API keys, widget options, FAQ training, and more.' + contactHtml;
                        var botHtml = '<div class="sai-help-msg-row"><div class="sai-help-avatar"><svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12c0 2.84 1.16 5.41 3.04 7.28L4 22l3.04-1.04C8.89 22.06 10.41 22.5 12 22.5c5.52 0 10-4.48 10-10S17.52 2 12 2z"/></svg></div><div class="sai-help-bubble bot">' + answer + '</div></div>';
                        box.insertAdjacentHTML('beforeend', botHtml);
                        box.scrollTop = box.scrollHeight;
                    }
                };
                xhr.send('action=sentientai_help_search&nonce=<?php echo esc_js(wp_create_nonce('sentientai_help_search')); ?>&query=' + encodeURIComponent(text));
            }
            document.addEventListener('DOMContentLoaded', function() {
                var fab = document.getElementById('sai-help-fab');
                var windowEl = document.getElementById('sai-help-chatbot-window');
                var closeBtn = document.getElementById('sai-help-close-btn');
                var sendBtn = document.getElementById('sai-help-send-btn');
                var input = document.getElementById('sai-help-input');
                fab.addEventListener('click', function() {
                    windowEl.classList.toggle('open');
                });
                closeBtn.addEventListener('click', function() {
                    windowEl.classList.remove('open');
                });
                sendBtn.addEventListener('click', function() {
                    saiHelpSend(input.value);
                });
                input.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') saiHelpSend(this.value);
                });
                document.querySelectorAll('.sai-help-quick').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        saiHelpSend(this.getAttribute('data-query'));
                    });
                });
            });
        })();
        </script>
        <?php
    }

    private static function render_group_tabs($group, $tabs, $current_tab) {
        $base = admin_url('admin.php?page=sentientai-' . $group);
        ?>
        <div class="sai-breadcrumb">
            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-assistant-settings')); ?>"><?php esc_html_e('Sentient AI', 'sentient-ai'); ?></a>
            <span class="sai-breadcrumb-sep">›</span>
            <span><?php echo esc_html(ucfirst(str_replace('-', ' ', $group))); ?></span>
            <span class="sai-breadcrumb-sep">›</span>
            <span class="sai-breadcrumb-current"><?php echo esc_html($tabs[$current_tab]); ?></span>
        </div>
        <div class="sai-tabs sai-group-tabs">
            <?php foreach ($tabs as $key => $label) : ?>
                <a href="<?php echo esc_url(add_query_arg('sub_tab', $key, $base)); ?>" class="sai-tab <?php echo $current_tab === $key ? 'active' : ''; ?>">
                    <?php echo esc_html($label); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php
    }

    public static function render_analytics_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }
        $tabs = [
            'logs'         => __('Query Logs', 'sentient-ai'),
            'conversations'=> __('Conversations', 'sentient-ai'),
            'low-confidence'=> __('Low Confidence', 'sentient-ai'),
            'sentiment'    => __('Sentiment', 'sentient-ai'),
            'learning'     => __('Learning', 'sentient-ai'),
            'insights'     => __('Insights', 'sentient-ai'),
        ];
        $active = isset($_GET['sub_tab']) ? sanitize_text_field(wp_unslash($_GET['sub_tab'])) : 'logs';
        if (!isset($tabs[$active])) $active = 'logs';

        self::render_group_tabs('analytics', $tabs, $active);

        switch ($active) {
            case 'logs':         self::render_logs_page(); break;
            case 'conversations':self::render_conversations_page(); break;
            case 'low-confidence':self::render_low_confidence_page(); break;
            case 'sentiment':    self::render_sentiment_page(); break;
            case 'learning':     self::render_learning_page(); break;
            case 'insights':     self::render_insights_page(); break;
        }
        self::render_help_chatbot();
    }

    public static function render_training_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }
        $tabs = [
            'train'  => __('Train Assistant', 'sentient-ai'),
            'import' => __('Import FAQs', 'sentient-ai'),
        ];
        $active = isset($_GET['sub_tab']) ? sanitize_text_field(wp_unslash($_GET['sub_tab'])) : 'train';
        if (!isset($tabs[$active])) $active = 'train';

        self::render_group_tabs('training', $tabs, $active);

        switch ($active) {
            case 'train':  \SentientAi\Admin_Train::render_train_page(); break;
            case 'import': \SentientAi\Admin_Import::render_import_page(); break;
        }
        self::render_help_chatbot();
    }

    public static function render_tools_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }
        $tabs = [
            'autopilot' => __('Autopilot', 'sentient-ai'),
            'schema'    => __('Schema Generator', 'sentient-ai'),
            'mcp'       => __('MCP Server', 'sentient-ai'),
            'geo'       => __('GEO Scanner', 'sentient-ai'),
            'vector'    => __('Vector DB', 'sentient-ai'),
            'contacts'  => __('Contacts', 'sentient-ai'),
        ];
        $active = isset($_GET['sub_tab']) ? sanitize_text_field(wp_unslash($_GET['sub_tab'])) : 'autopilot';
        if (!isset($tabs[$active])) $active = 'autopilot';

        self::render_group_tabs('tools', $tabs, $active);

        switch ($active) {
            case 'autopilot': self::render_autopilot_page(); break;
            case 'schema':    \SentientAi\Schema_Generator::render_page(); break;
            case 'mcp':       \SentientAi\MCP_Server::render_settings_page(); break;
            case 'geo':       \SentientAi\GEO_Scanner::render_page(); break;
            case 'vector':    \SentientAi\Vector_DB::render_settings_page(); break;
            case 'contacts':  \SentientAi\Contact_Manager::render_page(); break;
        }
        self::render_help_chatbot();
    }

    public static function render_setup_usage_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }
        $tabs = [
            'setup' => __('Setup Wizard', 'sentient-ai'),
            'usage' => __('Usage Stats', 'sentient-ai'),
        ];
        $active = isset($_GET['sub_tab']) ? sanitize_text_field(wp_unslash($_GET['sub_tab'])) : 'setup';
        if (!isset($tabs[$active])) $active = 'setup';

        self::render_group_tabs('setup-usage', $tabs, $active);

        switch ($active) {
            case 'setup': \SentientAi\Setup_Wizard::render_setup_page(); break;
            case 'usage': \SentientAi\Usage_Stats::render_stats_page(); break;
        }
        self::render_help_chatbot();
    }

    public static function render_logs_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }
        global $wpdb;

        // Verify nonce for search and pagination
        $search_term = '';
        if (isset($_GET['s']) || isset($_GET['paged'])) {
            if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'sentient_ai_logs_action')) {
                wp_die(esc_html__('Security check failed.', 'sentient-ai'));
            }
            $search_term = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        }

        $table_name = $wpdb->prefix . 'sentient_ai_logs';

        $per_page = 20;
        $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($paged - 1) * $per_page;

        // Build the query with proper preparation
        if ($search_term) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Log listing requires direct query with search/pagination
            $logs = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$table_name} WHERE query LIKE %s ORDER BY created_at DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    '%' . $wpdb->esc_like($search_term) . '%',
                    $per_page,
                    $offset
                )
            );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Log listing requires direct query with search/pagination
            $total_items = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_name} WHERE query LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    '%' . $wpdb->esc_like($search_term) . '%'
                )
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Log listing requires direct query with pagination
            $logs = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$table_name} ORDER BY created_at DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $per_page,
                    $offset
                )
            );
            $total_items = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }
        $total_pages = ceil($total_items / $per_page);

        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14,2 14,8 20,8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10,9 9,9 8,9"/></svg>
                        <?php esc_html_e('Query Logs', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('View and manage chatbot conversation history', 'sentient-ai'); ?></p>
                </div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-assistant-settings')); ?>" class="sai-header-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 15.5A3.5 3.5 0 0 1 8.5 12A3.5 3.5 0 0 1 12 8.5A3.5 3.5 0 0 1 15.5 12A3.5 3.5 0 0 1 12 15.5M19.43 12.98C19.47 12.66 19.5 12.34 19.5 12C19.5 11.66 19.47 11.34 19.43 11.02L21.54 9.37C21.73 9.22 21.78 8.95 21.66 8.73L19.66 5.27C19.54 5.05 19.27 4.96 19.05 5.05L16.56 6.05C16.04 5.65 15.48 5.32 14.87 5.07L14.49 2.42C14.46 2.18 14.25 2 14 2H10C9.75 2 9.54 2.18 9.51 2.42L9.13 5.07C8.52 5.32 7.96 5.66 7.44 6.05L4.95 5.05C4.73 4.96 4.46 5.05 4.34 5.27L2.34 8.73C2.22 8.95 2.27 9.22 2.46 9.37L4.57 11.02C4.53 11.34 4.5 11.67 4.5 12C4.5 12.33 4.53 12.66 4.57 12.98L2.46 14.63C2.27 14.78 2.22 15.05 2.34 15.27L4.34 18.73C4.46 18.95 4.73 19.03 4.95 18.95L7.44 17.94C7.96 18.34 8.52 18.68 9.13 18.93L9.51 21.58C9.54 21.82 9.75 22 10 22H14C14.25 22 14.46 21.82 14.49 21.58L14.87 18.93C15.48 18.68 16.04 18.34 16.56 17.94L19.05 18.95C19.27 19.03 19.54 18.95 19.66 18.73L21.66 15.27C21.78 15.05 21.73 14.78 21.54 14.63L19.43 12.98Z"/></svg>
                    <?php esc_html_e('Settings', 'sentient-ai'); ?>
                </a>
            </div>

            <div class="sai-stats">
                <div class="sai-stat">
                    <div class="sai-stat-icon indigo">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="12" width="4" height="9" rx="1"/><rect x="10" y="7" width="4" height="14" rx="1"/><rect x="17" y="3" width="4" height="18" rx="1"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($total_items)); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Total Queries', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon blue">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 014 4v14a3 3 0 00-3-3H2z"/><path d="M22 3h-6a4 4 0 00-4 4v14a3 3 0 013-3h7z"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($paged . ' / ' . max(1, $total_pages)); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Current Page', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon amber">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($per_page); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Per Page', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22,4 12,14.01 9,11.01"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($search_term ? count($logs) : $total_items); ?></div>
                        <div class="sai-stat-lbl"><?php echo $search_term ? esc_html__('Found Results', 'sentient-ai') : esc_html__('Total Records', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <div class="sai-chart-container" style="margin-bottom:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#6366f1"><polyline points="22,12 18,12 15,21 9,3 6,12 2,12"/></svg>
                            <?php esc_html_e('Queries Over Time', 'sentient-ai'); ?>
                        </h2>
                        <p id="sai-query-chart-summary"></p>
                    </div>
                    <div class="sai-chart-period-selector">
                        <button type="button" class="sai-chart-period-btn" onclick="saiLoadQueryChart(7, this)">7d</button>
                        <button type="button" class="sai-chart-period-btn active" onclick="saiLoadQueryChart(30, this)">30d</button>
                        <button type="button" class="sai-chart-period-btn" onclick="saiLoadQueryChart(90, this)">90d</button>
                    </div>
                </div>
                <div class="sai-card-body" id="sai-query-chart" style="min-height:200px;position:relative;">
                    <div id="sai-query-chart-tooltip" class="sai-chart-tooltip"></div>
                    <div id="sai-query-chart-svg"></div>
                </div>
            </div>

            <script>
            var saiQueryChartNonce = '<?php echo esc_js(wp_create_nonce('sentientai_chart_nonce')); ?>';
            function saiLoadQueryChart(days, btn) {
                document.querySelectorAll('.sai-chart-period-btn').forEach(function(b) { b.classList.remove('active'); });
                if (btn) btn.classList.add('active');
                jQuery.post(ajaxurl, {
                    action: 'sentientai_query_chart_data',
                    days: days,
                    nonce: saiQueryChartNonce
                }, function(response) {
                    if (response.success) {
                        saiRenderQueryChart(response.data.data, response.data.total, response.data.avg);
                    }
                });
            }
            function saiRenderQueryChart(data, total, avg) {
                var container = document.getElementById('sai-query-chart-svg');
                var summary = document.getElementById('sai-query-chart-summary');
                if (!data || data.length === 0) {
                    container.innerHTML = '<div style="text-align:center;padding:40px;color:#94a3b8;"><?php echo esc_js(__('No query data found for this period.', 'sentient-ai')); ?></div>';
                    summary.textContent = '';
                    return;
                }
                summary.textContent = total + ' queries | avg ' + avg + '/day';
                var W = 700, H = 240, pad = 40, padB = 50;
                var maxVal = Math.max.apply(null, data.map(function(d) { return parseInt(d.count); }));
                if (maxVal === 0) maxVal = 1;
                var chartW = W - pad * 2;
                var chartH = H - padB - 10;
                var step = chartW / Math.max(data.length - 1, 1);

                var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" style="width:100%;height:auto;" xmlns="http://www.w3.org/2000/svg">';

                // Grid lines
                for (var i = 0; i <= 4; i++) {
                    var y = pad + (chartH / 4) * i;
                    var val = Math.round(maxVal - (maxVal / 4) * i);
                    svg += '<line x1="' + pad + '" y1="' + y + '" x2="' + (W - pad) + '" y2="' + y + '" stroke="#e2e8f0" stroke-width="1"/>';
                    svg += '<text x="' + (pad - 8) + '" y="' + (y + 4) + '" text-anchor="end" font-size="10" fill="#94a3b8">' + val + '</text>';
                }

                // Area fill
                var areaPath = 'M';
                data.forEach(function(d, i) {
                    var x = pad + i * step;
                    var y = pad + chartH - (parseInt(d.count) / maxVal) * chartH;
                    areaPath += (i === 0 ? '' : ' L') + x + ',' + y;
                });
                areaPath += ' L' + (pad + (data.length - 1) * step) + ',' + (pad + chartH);
                areaPath += ' L' + pad + ',' + (pad + chartH) + ' Z';
                svg += '<path d="' + areaPath + '" fill="rgba(99,102,241,0.1)"/>';

                // Line
                var linePath = '';
                data.forEach(function(d, i) {
                    var x = pad + i * step;
                    var y = pad + chartH - (parseInt(d.count) / maxVal) * chartH;
                    linePath += (i === 0 ? 'M' : ' L') + x + ',' + y;
                });
                svg += '<path d="' + linePath + '" fill="none" stroke="#6366f1" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';

                // Dots + labels
                var labelStep = Math.max(1, Math.floor(data.length / 7));
                data.forEach(function(d, i) {
                    var x = pad + i * step;
                    var y = pad + chartH - (parseInt(d.count) / maxVal) * chartH;
                    svg += '<circle cx="' + x + '" cy="' + y + '" r="3" fill="#6366f1" stroke="#fff" stroke-width="1.5" class="sai-chart-dot" data-index="' + i + '"/>';
                    if (i % labelStep === 0 || i === data.length - 1) {
                        var label = d.date.substring(5);
                        svg += '<text x="' + x + '" y="' + (H - 8) + '" text-anchor="middle" font-size="9" fill="#94a3b8">' + label + '</text>';
                    }
                });

                svg += '</svg>';
                container.innerHTML = svg;

                // Add tooltip event listeners (same pattern as Token & Cost chart)
                var dots = container.querySelectorAll('.sai-chart-dot');
                var tooltip = document.getElementById('sai-query-chart-tooltip');
                var containerRect = container.getBoundingClientRect();
                dots.forEach(function(dot) {
                    dot.addEventListener('mouseenter', function(e) {
                        var idx = parseInt(this.getAttribute('data-index'));
                        var d = data[idx];
                        tooltip.innerHTML = '<strong>' + d.date + '</strong>' + d.count + ' queries';
                        var rect = this.getBoundingClientRect();
                        tooltip.style.display = 'block';
                        tooltip.style.left = (e.clientX - containerRect.left + 15) + 'px';
                        tooltip.style.top = (e.clientY - containerRect.top - 50) + 'px';
                    });
                    dot.addEventListener('mouseleave', function() {
                        tooltip.style.display = 'none';
                    });
                });
            }
            jQuery(function() { saiLoadQueryChart(30, document.querySelector('.sai-chart-period-btn.active')); });
            </script>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;">
            <div class="sai-chart-container" style="margin-bottom:0;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#10b981"><path d="M11 2v20c5.52 0 10-4.48 10-10S16.52 2 11 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8v16z"/></svg>
                            <?php esc_html_e('FAQ vs AI Ratio', 'sentient-ai'); ?>
                        </h2>
                        <p id="sai-faq-ai-summary"></p>
                    </div>
                        <div class="sai-chart-period-selector">
                            <button type="button" class="sai-faq-ai-btn" onclick="saiLoadFaqAiChart(7, this)">7d</button>
                            <button type="button" class="sai-faq-ai-btn active" onclick="saiLoadFaqAiChart(30, this)">30d</button>
                            <button type="button" class="sai-faq-ai-btn" onclick="saiLoadFaqAiChart(90, this)">90d</button>
                        </div>
                    </div>
                    <div class="sai-card-body" id="sai-faq-ai-chart" style="min-height:200px;position:relative;display:flex;align-items:center;justify-content:center;gap:30px;">
                        <div id="sai-faq-ai-tooltip" class="sai-chart-tooltip"></div>
                        <div id="sai-faq-ai-chart-content"></div>
                    </div>
                </div>

                <div class="sai-chart-container" style="margin-bottom:0;">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="#f59e0b"><path d="M3 13h8v-2H3v2zm0 4h8v-2H3v2zm0-8h8V7H3v2zm10 8h8v-2h-8v2zm0-4h8v-2h-8v2zm0-6v2h8V7h-8z"/></svg>
                                <?php esc_html_e('Top 10 Queries', 'sentient-ai'); ?>
                            </h2>
                            <p id="sai-top-queries-summary"></p>
                        </div>
                        <div class="sai-chart-period-selector">
                            <button type="button" class="sai-top-queries-btn" onclick="saiLoadTopQueriesChart(7, this)">7d</button>
                            <button type="button" class="sai-top-queries-btn active" onclick="saiLoadTopQueriesChart(30, this)">30d</button>
                            <button type="button" class="sai-top-queries-btn" onclick="saiLoadTopQueriesChart(90, this)">90d</button>
                        </div>
                    </div>
                    <div class="sai-card-body" id="sai-top-queries-chart" style="min-height:200px;position:relative;">
                        <div id="sai-top-queries-tooltip" class="sai-chart-tooltip"></div>
                        <div id="sai-top-queries-chart-content">
                            <div style="text-align:center;padding:40px;color:#94a3b8;"><?php esc_html_e('Loading chart...', 'sentient-ai'); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="sai-chart-container" style="margin-bottom:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#10b981"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                            <?php esc_html_e('Most Matched FAQs', 'sentient-ai'); ?>
                        </h2>
                        <p id="sai-most-matched-faqs-summary"></p>
                    </div>
                        <div class="sai-chart-period-selector">
                        <button type="button" class="sai-most-matched-faqs-btn" onclick="saiLoadMostMatchedFaqsChart(7, this)">7d</button>
                        <button type="button" class="sai-most-matched-faqs-btn active" onclick="saiLoadMostMatchedFaqsChart(30, this)">30d</button>
                        <button type="button" class="sai-most-matched-faqs-btn" onclick="saiLoadMostMatchedFaqsChart(90, this)">90d</button>
                    </div>
                </div>
                <div class="sai-card-body" id="sai-most-matched-faqs-chart" style="min-height:200px;position:relative;">
                    <div id="sai-most-matched-faqs-tooltip" class="sai-chart-tooltip"></div>
                    <div id="sai-most-matched-faqs-svg">
                        <div style="text-align:center;padding:40px;color:#94a3b8;"><?php esc_html_e('Loading chart...', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <div class="sai-chart-container" style="margin-bottom:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#6366f1"><path d="M12.87 15.07l-2.54-2.51.03-.03A17.52 17.52 0 0014.07 6H17V4h-7V2H8v2H1v2h11.17C11.5 7.92 10.44 9.75 9 11.35 8.07 10.32 7.3 9.19 6.69 8h-2c.73 1.63 1.73 3.17 2.98 4.56l-5.09 5.02L4 19l5-5 3.11 3.11.76-2.04zM18.5 10h-2L12 22h2l1.12-3h4.75L21 22h2l-4.5-12zm-2.62 7l1.62-4.33L19.12 17h-3.24z"/></svg>
                            <?php esc_html_e('Language Distribution', 'sentient-ai'); ?>
                        </h2>
                        <p id="sai-language-summary"></p>
                    </div>
                    <div class="sai-chart-period-selector">
                        <button type="button" class="sai-language-btn" onclick="saiLoadLanguageChart(7, this)">7d</button>
                        <button type="button" class="sai-language-btn active" onclick="saiLoadLanguageChart(30, this)">30d</button>
                        <button type="button" class="sai-language-btn" onclick="saiLoadLanguageChart(90, this)">90d</button>
                    </div>
                </div>
                <div class="sai-card-body" id="sai-language-chart" style="min-height:200px;position:relative;display:flex;align-items:center;justify-content:center;gap:30px;flex-wrap:wrap;">
                    <div id="sai-language-tooltip" class="sai-chart-tooltip"></div>
                    <div id="sai-language-chart-content">
                        <div style="text-align:center;padding:40px;color:#94a3b8;"><?php esc_html_e('Loading chart...', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <script>
            var saiLanguageNonce = '<?php echo esc_js(wp_create_nonce('sentientai_chart_nonce')); ?>';
            var saiLanguageNames = <?php echo wp_json_encode(\SentientAi\Language_Handler::get_supported_languages()); ?>;
            function saiLoadLanguageChart(days, btn) {
                document.querySelectorAll('.sai-language-btn').forEach(function(b) { b.classList.remove('active'); });
                if (btn) btn.classList.add('active');
                jQuery.post(ajaxurl, {
                    action: 'sentientai_language_chart_data',
                    days: days,
                    nonce: saiLanguageNonce
                }, function(response) {
                    if (response.success) {
                        saiRenderLanguageChart(response.data);
                    }
                });
            }
            function saiRenderLanguageChart(data) {
                var container = document.getElementById('sai-language-chart-content');
                var summary = document.getElementById('sai-language-summary');
                if (!data || !data.total || data.total === 0) {
                    container.innerHTML = '<div style="text-align:center;padding:40px;color:#94a3b8;"><?php echo esc_js(__('No language data yet.', 'sentient-ai')); ?></div>';
                    summary.textContent = '';
                    return;
                }
                summary.textContent = data.total + ' <?php echo esc_js(__('tagged queries', 'sentient-ai')); ?>';

                var colors = ['#6366f1', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#0ea5e9', '#ec4899', '#14b8a6', '#f97316', '#84cc16'];
                var rows = data.data || [];
                var cx = 90, cy = 90, r = 65, sw = 28;
                var circ = 2 * Math.PI * r;
                var svg = '<svg viewBox="0 0 180 180" width="180" height="180" xmlns="http://www.w3.org/2000/svg">';
                svg += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="#f1f5f9" stroke-width="' + sw + '"/>';
                var offset = 0;
                for (var i = 0; i < rows.length; i++) {
                    var count = parseInt(rows[i].count, 10) || 0;
                    var pct = data.total > 0 ? (count / data.total) * 100 : 0;
                    var dash = (pct / 100) * circ;
                    var color = colors[i % colors.length];
                    svg += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="' + color + '" stroke-width="' + sw + '" stroke-dasharray="' + dash + ' ' + circ + '" transform="rotate(' + (offset / data.total * 360 - 90) + ' ' + cx + ' ' + cy + ')" style="transition:stroke-dasharray 0.5s;cursor:pointer"></circle>';
                    offset += count;
                }
                svg += '<text x="' + cx + '" y="' + (cy - 8) + '" text-anchor="middle" font-size="22" font-weight="700" fill="#1e293b">' + rows.length + '</text>';
                svg += '<text x="' + cx + '" y="' + (cy + 10) + '" text-anchor="middle" font-size="11" fill="#64748b"><?php echo esc_js(__('languages', 'sentient-ai')); ?></text>';
                svg += '</svg>';

                var legend = '<div style="display:flex;flex-direction:column;gap:10px;min-width:180px;max-width:260px;">';
                for (var j = 0; j < rows.length; j++) {
                    var c = parseInt(rows[j].count, 10) || 0;
                    var p = data.total > 0 ? Math.round((c / data.total) * 100) : 0;
                    var col = colors[j % colors.length];
                    var code = rows[j].language;
                    var name = saiLanguageNames[code] || code;
                    legend += '<div style="display:flex;align-items:center;gap:8px;">';
                    legend += '<span style="width:10px;height:10px;border-radius:50%;background:' + col + ';display:inline-block;flex-shrink:0;"></span>';
                    legend += '<span style="font-size:13px;font-weight:600;color:#1e293b;flex:1;">' + name + '</span>';
                    legend += '<span style="font-size:12px;color:#64748b;">' + c + ' (' + p + '%)</span>';
                    legend += '</div>';
                }
                legend += '</div>';

                container.innerHTML = svg + legend;
            }
            jQuery(function() { saiLoadLanguageChart(30, document.querySelector('.sai-language-btn.active')); });
            </script>

            <script>
            var saiMostMatchedFaqsNonce = '<?php echo esc_js(wp_create_nonce('sentientai_chart_nonce')); ?>';
            function saiLoadMostMatchedFaqsChart(days, btn) {
                document.querySelectorAll('.sai-most-matched-faqs-btn').forEach(function(b) { b.classList.remove('active'); });
                if (btn) btn.classList.add('active');
                jQuery.post(ajaxurl, {
                    action: 'sentientai_most_matched_faqs_data',
                    days: days,
                    nonce: saiMostMatchedFaqsNonce
                }, function(response) {
                    if (response.success) {
                        saiRenderMostMatchedFaqsChart(response.data.data);
                    }
                });
            }
            function saiRenderMostMatchedFaqsChart(data) {
                var container = document.getElementById('sai-most-matched-faqs-svg');
                var summary = document.getElementById('sai-most-matched-faqs-summary');
                if (!data || data.length === 0) {
                    container.innerHTML = '<div style="text-align:center;padding:40px;color:#94a3b8;">No FAQ matches found for this period.</div>';
                    summary.textContent = '';
                    return;
                }

                var total = 0;
                data.forEach(function(d) { total += parseInt(d.match_count); });
                summary.textContent = data.length + ' FAQs matched | ' + total + ' total matches';

                var maxCount = Math.max.apply(null, data.map(function(d) { return parseInt(d.match_count); }));
                var barHeight = 28;
                var labelWidth = 220;
                var valueWidth = 50;
                var barAreaWidth = 460;

                var colors = ['#10b981', '#0ea5e9', '#6366f1', '#8b5cf6', '#f59e0b', '#ef4444', '#ec4899', '#14b8a6', '#3b82f6', '#a855f7'];

                var svg = '<svg viewBox="0 0 ' + (labelWidth + barAreaWidth + valueWidth + 10) + ' ' + (data.length * (barHeight + 8) + 20) + '" style="width:100%;height:auto;" xmlns="http://www.w3.org/2000/svg">';

                data.forEach(function(d, i) {
                    var y = i * (barHeight + 8) + 10;
                    var barWidth = Math.max((parseInt(d.match_count) / maxCount) * barAreaWidth, 4);
                    var title = d.title.length > 28 ? d.title.substring(0, 28) + '...' : d.title;

                    svg += '<text x="' + (labelWidth - 8) + '" y="' + (y + barHeight / 2 + 4) + '" text-anchor="end" font-size="11" fill="#475569">' + title + '</text>';
                    svg += '<rect x="' + labelWidth + '" y="' + y + '" width="' + barWidth + '" height="' + barHeight + '" rx="4" fill="' + colors[i % colors.length] + '" style="cursor:pointer" class="sai-most-matched-faqs-bar" data-index="' + i + '"/>';
                    svg += '<text x="' + (labelWidth + barWidth + 8) + '" y="' + (y + barHeight / 2 + 4) + '" font-size="11" font-weight="600" fill="#64748b">' + d.match_count + '</text>';
                });

                svg += '</svg>';
                container.innerHTML = svg;

                var bars = container.querySelectorAll('.sai-most-matched-faqs-bar');
                var tooltip = document.getElementById('sai-most-matched-faqs-tooltip');
                var containerRect = document.getElementById('sai-most-matched-faqs-chart').getBoundingClientRect();
                bars.forEach(function(bar) {
                    bar.addEventListener('mouseenter', function(e) {
                        var idx = parseInt(this.getAttribute('data-index'));
                        var d = data[idx];
                        tooltip.innerHTML = '<strong>' + d.title + '</strong>Matched ' + d.match_count + ' times';
                        tooltip.style.display = 'block';
                        tooltip.style.left = (e.clientX - containerRect.left + 15) + 'px';
                        tooltip.style.top = (e.clientY - containerRect.top - 50) + 'px';
                    });
                    bar.addEventListener('mouseleave', function() {
                        tooltip.style.display = 'none';
                    });
                });
            }
            jQuery(function() { saiLoadMostMatchedFaqsChart(30, document.querySelector('.sai-most-matched-faqs-btn.active')); });
            </script>

            <script>
            var saiFaqAiChartNonce = '<?php echo esc_js(wp_create_nonce('sentientai_chart_nonce')); ?>';
            function saiLoadFaqAiChart(days, btn) {
                document.querySelectorAll('.sai-faq-ai-btn').forEach(function(b) { b.classList.remove('active'); });
                if (btn) btn.classList.add('active');
                jQuery.post(ajaxurl, {
                    action: 'sentientai_faq_ai_chart_data',
                    days: days,
                    nonce: saiFaqAiChartNonce
                }, function(response) {
                    if (response.success) {
                        saiRenderFaqAiChart(response.data);
                    }
                });
            }
            function saiRenderFaqAiChart(data) {
                var container = document.getElementById('sai-faq-ai-chart-content');
                var summary = document.getElementById('sai-faq-ai-summary');
                if (!data || data.total === 0) {
                    container.innerHTML = '<div style="text-align:center;padding:40px;color:#94a3b8;"><?php echo esc_js(__('No data found for this period.', 'sentient-ai')); ?></div>';
                    summary.textContent = '';
                    return;
                }
                summary.textContent = data.total + ' total responses';

                var cx = 90, cy = 90, r = 65, sw = 28;
                var circ = 2 * Math.PI * r;
                var faqDash = (data.faq_pct / 100) * circ;
                var aiDash = circ - faqDash;

                var svg = '<svg viewBox="0 0 180 180" width="180" height="180" xmlns="http://www.w3.org/2000/svg">';

                // Background circle
                svg += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="#f1f5f9" stroke-width="' + sw + '"/>';

                // FAQ segment (green)
                if (data.faq > 0) {
                    svg += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="#10b981" stroke-width="' + sw + '" stroke-dasharray="' + faqDash + ' ' + circ + '" transform="rotate(-90 ' + cx + ' ' + cy + ')" style="transition:stroke-dasharray 0.5s;cursor:pointer;filter:drop-shadow(0 2px 4px rgba(16,185,129,0.3))" onmouseover="saiShowFaqAiTooltip(event,\'FAQ\',\'' + data.faq + '\',\'' + data.faq_pct + '%\')" onmouseout="saiHideFaqAiTooltip()"></circle>';
                }

                // AI segment (purple)
                if (data.ai > 0) {
                    svg += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="#8b5cf6" stroke-width="' + sw + '" stroke-dasharray="' + aiDash + ' ' + circ + '" transform="rotate(' + (data.faq_pct * 3.6 - 90) + ' ' + cx + ' ' + cy + ')" style="transition:stroke-dasharray 0.5s;cursor:pointer;filter:drop-shadow(0 2px 4px rgba(139,92,246,0.3))" onmouseover="saiShowFaqAiTooltip(event,\'AI\',\'' + data.ai + '\',\'' + data.ai_pct + '%\')" onmouseout="saiHideFaqAiTooltip()"></circle>';
                }

                // Center text
                svg += '<text x="' + cx + '" y="' + (cy - 8) + '" text-anchor="middle" font-size="22" font-weight="700" fill="#1e293b">' + (data.faq > 0 ? data.faq_pct : data.ai_pct) + '%</text>';
                svg += '<text x="' + cx + '" y="' + (cy + 10) + '" text-anchor="middle" font-size="11" fill="#64748b">' + (data.faq > 0 ? 'FAQ' : 'AI') + '</text>';

                svg += '</svg>';

                // Legend with progress bars
                var legend = '<div style="display:flex;flex-direction:column;gap:16px;min-width:160px;">';

                legend += '<div>';
                legend += '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">';
                legend += '<div style="display:flex;align-items:center;gap:8px;">';
                legend += '<span style="width:10px;height:10px;border-radius:50%;background:#10b981;display:inline-block;box-shadow:0 0 0 3px rgba(16,185,129,0.2)"></span>';
                legend += '<span style="font-size:13px;font-weight:600;color:#1e293b;">FAQ</span>';
                legend += '</div>';
                legend += '<span style="font-size:13px;font-weight:700;color:#10b981;">' + data.faq_pct + '%</span>';
                legend += '</div>';
                legend += '<div style="background:#f1f5f9;border-radius:4px;height:8px;overflow:hidden;">';
                legend += '<div style="background:linear-gradient(90deg,#10b981,#34d399);height:100%;width:' + data.faq_pct + '%;border-radius:4px;transition:width 0.5s"></div>';
                legend += '</div>';
                legend += '<span style="font-size:11px;color:#64748b;">' + data.faq + ' queries</span>';
                legend += '</div>';

                legend += '<div>';
                legend += '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">';
                legend += '<div style="display:flex;align-items:center;gap:8px;">';
                legend += '<span style="width:10px;height:10px;border-radius:50%;background:#8b5cf6;display:inline-block;box-shadow:0 0 0 3px rgba(139,92,246,0.2)"></span>';
                legend += '<span style="font-size:13px;font-weight:600;color:#1e293b;">AI</span>';
                legend += '</div>';
                legend += '<span style="font-size:13px;font-weight:700;color:#8b5cf6;">' + data.ai_pct + '%</span>';
                legend += '</div>';
                legend += '<div style="background:#f1f5f9;border-radius:4px;height:8px;overflow:hidden;">';
                legend += '<div style="background:linear-gradient(90deg,#8b5cf6,#a78bfa);height:100%;width:' + data.ai_pct + '%;border-radius:4px;transition:width 0.5s"></div>';
                legend += '</div>';
                legend += '<span style="font-size:11px;color:#64748b;">' + data.ai + ' queries</span>';
                legend += '</div>';

                legend += '</div>';

                container.innerHTML = svg + legend;
            }
            function saiShowFaqAiTooltip(evt, label, count, pct) {
                var tooltip = document.getElementById('sai-faq-ai-tooltip');
                var chartContainer = document.getElementById('sai-faq-ai-chart');
                var containerRect = chartContainer.getBoundingClientRect();
                tooltip.innerHTML = '<strong>' + label + '</strong><br/>' + count + ' (' + pct + ')';
                tooltip.style.display = 'block';
                tooltip.style.left = (evt.clientX - containerRect.left + 15) + 'px';
                tooltip.style.top = (evt.clientY - containerRect.top - 50) + 'px';
            }
            function saiHideFaqAiTooltip() {
                document.getElementById('sai-faq-ai-tooltip').style.display = 'none';
            }
            jQuery(function() { saiLoadFaqAiChart(30, document.querySelector('.sai-faq-ai-btn.active')); });
            </script>

            <script>
            var saiTopQueriesNonce = '<?php echo esc_js(wp_create_nonce('sentientai_chart_nonce')); ?>';
            function saiLoadTopQueriesChart(days, btn) {
                document.querySelectorAll('.sai-top-queries-btn').forEach(function(b) { b.classList.remove('active'); });
                if (btn) btn.classList.add('active');
                jQuery.post(ajaxurl, {
                    action: 'sentientai_top_queries_data',
                    days: days,
                    nonce: saiTopQueriesNonce
                }, function(response) {
                    if (response.success) {
                        saiRenderTopQueriesChart(response.data.data);
                    }
                });
            }
            function saiRenderTopQueriesChart(data) {
                var container = document.getElementById('sai-top-queries-chart-content');
                var summary = document.getElementById('sai-top-queries-summary');
                if (!data || data.length === 0) {
                    container.innerHTML = '<div style="text-align:center;padding:40px;color:#94a3b8;"><?php echo esc_js(__('No query data found for this period.', 'sentient-ai')); ?></div>';
                    summary.textContent = '';
                    return;
                }
                var total = data.reduce(function(s, d) { return s + parseInt(d.count); }, 0);
                summary.textContent = total + ' queries in top 10';

                var maxCount = Math.max.apply(null, data.map(function(d) { return parseInt(d.count); }));
                var barHeight = 28;
                var labelWidth = 160;
                var valueWidth = 40;
                var barAreaWidth = 500;
                var chartHeight = data.length * (barHeight + 8) + 20;

                var svg = '<svg viewBox="0 0 ' + (labelWidth + barAreaWidth + valueWidth + 10) + ' ' + chartHeight + '" style="width:100%;height:auto;" xmlns="http://www.w3.org/2000/svg">';

                var colors = ['#6366f1', '#8b5cf6', '#a78bfa', '#c4b5fd', '#ddd6fe', '#e0e7ff', '#eef2ff', '#f5f3ff', '#f5f3ff', '#f5f3ff'];

                data.forEach(function(d, i) {
                    var y = i * (barHeight + 8) + 10;
                    var barWidth = (parseInt(d.count) / maxCount) * barAreaWidth;
                    var query = d.query.length > 22 ? d.query.substring(0, 22) + '...' : d.query;

                    // Label
                    svg += '<text x="' + (labelWidth - 8) + '" y="' + (y + barHeight / 2 + 4) + '" text-anchor="end" font-size="11" fill="#475569">' + query + '</text>';

                    // Bar
                    svg += '<rect x="' + labelWidth + '" y="' + y + '" width="' + barWidth + '" height="' + barHeight + '" rx="4" fill="' + colors[i] + '" style="transition:width 0.5s;cursor:pointer" onmouseover="saiShowTopQueriesTooltip(event,\'' + d.query.replace(/'/g, "\\'") + '\',\'' + d.count + '\')" onmouseout="saiHideTopQueriesTooltip()"/>';

                    // Value
                    svg += '<text x="' + (labelWidth + barWidth + 8) + '" y="' + (y + barHeight / 2 + 4) + '" font-size="11" font-weight="600" fill="#64748b">' + d.count + '</text>';
                });

                svg += '</svg>';
                container.innerHTML = svg;
            }
            function saiShowTopQueriesTooltip(evt, query, count) {
                var tooltip = document.getElementById('sai-top-queries-tooltip');
                var chartContainer = document.getElementById('sai-top-queries-chart');
                var containerRect = chartContainer.getBoundingClientRect();
                tooltip.innerHTML = '<strong>' + query + '</strong><br/>' + count + ' queries';
                tooltip.style.display = 'block';
                tooltip.style.left = (evt.clientX - containerRect.left + 15) + 'px';
                tooltip.style.top = (evt.clientY - containerRect.top - 50) + 'px';
            }
            function saiHideTopQueriesTooltip() {
                document.getElementById('sai-top-queries-tooltip').style.display = 'none';
            }
            jQuery(function() { saiLoadTopQueriesChart(30, document.querySelector('.sai-top-queries-btn.active')); });
            </script>

            <div class="sai-card">
                <div class="sai-card-body">
                    <form method="get" class="sai-search">
                        <input type="hidden" name="page" value="sentientai-analytics" />
                        <input type="hidden" name="sub_tab" value="logs" />
                        <?php wp_nonce_field('sentient_ai_logs_action', '_wpnonce', false); ?>
                        <input type="text" name="s" value="<?php echo esc_attr($search_term); ?>" class="sai-input" placeholder="<?php esc_attr_e('Search queries...', 'sentient-ai'); ?>" />
                        <button type="submit" class="sai-btn sai-btn-primary"><?php esc_html_e('Search', 'sentient-ai'); ?></button>
                        <?php if ($search_term): ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=logs')); ?>" class="sai-btn sai-btn-outline"><?php esc_html_e('Clear', 'sentient-ai'); ?></a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 3C6.5 3 2 6.6 2 11C2 13.2 3.2 15.2 5 16.5V21L8.5 19L12 21L15.5 19L19 21V16.5C20.8 15.2 22 13.2 22 11C22 6.6 17.5 3 12 3M8 12H16V10H8V12Z"/></svg>
                            <?php esc_html_e('Conversation Logs', 'sentient-ai'); ?>
                        </h2>
                        <p><?php echo $search_term ? sprintf(esc_html__('Showing results for: %s', 'sentient-ai'), '<strong>' . esc_html($search_term) . '</strong>') : esc_html__('Recent chatbot conversations and responses', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-table-wrap">
                    <table class="sai-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Time', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('User Query', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Type', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('FAQ ID', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('AI Response', 'sentient-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $faq_page_data = [];
                            foreach ($logs as $log) {
                                $faq_page_data[$log->id] = [
                                    'query' => $log->query,
                                    'response' => $log->response,
                                ];
                            }
                            $faq_page_key = 'sentient_ai_faq_page_' . md5(serialize(wp_list_pluck($logs, 'id')));
                            set_transient($faq_page_key, $faq_page_data, HOUR_IN_SECONDS);
                            ?>
                            <?php if ($logs): ?>
                                <?php foreach ($logs as $log): ?>
                                    <?php
                                    $short_text = wp_trim_words($log->response, 20, '...');
                                    $unique_id = 'ai-response-' . $log->id;
                                    $create_faq_url = admin_url('post-new.php?post_type=sentient_ai_faq&faq_page=' . $faq_page_key . '&faq_id=' . $log->id);
                                    ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight:600;color:#1e293b;"><?php echo esc_html(gmdate('M j, Y', strtotime($log->created_at))); ?></div>
                                            <div style="font-size:12px;color:#94a3b8;"><?php echo esc_html(gmdate('g:i A', strtotime($log->created_at))); ?></div>
                                        </td>
                                        <td><strong><?php echo esc_html($log->query); ?></strong></td>
                                        <td>
                                            <?php
                                            $badge_cls = $log->response_type === 'faq' ? 'green' : 'blue';
                                            ?>
                                            <span class="sai-badge <?php echo esc_attr($badge_cls); ?>"><?php echo esc_html(ucfirst($log->response_type)); ?></span>
                                        </td>
                                        <td>
                                            <?php if ($log->faq_id): ?>
                                                <span class="sai-badge purple">#<?php echo esc_html($log->faq_id); ?></span>
                                            <?php else: ?>
                                                <span style="color:#94a3b8;">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div id="<?php echo esc_attr($unique_id); ?>-short" style="color:#64748b;">
                                                <?php echo esc_html($short_text); ?>
                                                <a href="#" class="sai-show-more" data-log-id="<?php echo esc_attr($unique_id); ?>" style="color:#6366f1;text-decoration:none;margin-left:4px;font-size:13px;font-weight:600;"><?php esc_html_e('Show more', 'sentient-ai'); ?></a>
                                            </div>
                                            <div id="<?php echo esc_attr($unique_id); ?>-full" style="display:none;color:#64748b;">
                                                <?php echo nl2br(esc_html($log->response)); ?>
                                                <a href="#" class="sai-show-less" data-log-id="<?php echo esc_attr($unique_id); ?>" style="color:#6366f1;text-decoration:none;margin-left:4px;font-size:13px;font-weight:600;"><?php esc_html_e('Show less', 'sentient-ai'); ?></a>
                                            </div>
                                            <div style="margin-top:8px;">
                                                <a href="<?php echo esc_url($create_faq_url); ?>" class="sai-btn sai-btn-primary" style="font-size:12px;padding:5px 12px;">
                                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.9 22 6 22H18C19.1 22 20 21.1 20 20V8L14 2M18 20H6V4H13V9H18V20Z"/></svg>
                                                    <?php esc_html_e('Create FAQ', 'sentient-ai'); ?>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5">
                                        <div class="sai-empty">
                                            <svg width="64" height="64" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20M16.59 7.58L10 14.17L7.41 11.59L6 13L10 17L18 9L16.59 7.58Z"/></svg>
                                            <h3><?php esc_html_e('No logs found', 'sentient-ai'); ?></h3>
                                            <p><?php esc_html_e('Start using the chatbot to see conversation logs here.', 'sentient-ai'); ?></p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="sai-pagination">
                        <?php
                        $base_url = remove_query_arg('paged');
                        $base_url = add_query_arg('_wpnonce', wp_create_nonce('sentient_ai_logs_action'), $base_url);
                        $base_url = add_query_arg('paged', '%#%', $base_url);

                        echo wp_kses_post(paginate_links([
                            'base'      => $base_url,
                            'format'    => '',
                            'current'   => $paged,
                            'total'     => $total_pages,
                            'prev_text' => '&laquo; ' . esc_html__('Previous', 'sentient-ai'),
                            'next_text' => esc_html__('Next', 'sentient-ai') . ' &raquo;',
                            'type'      => 'plain'
                        ]));
                        ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    public static function maybe_show_ai_key_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'sentientai-assistant-settings') === false) {
            return;
        }

        // With no key at all the chatbot answers from the site's own content: a normal setup, not a warning.
        // Warn only when a key exists for some provider but not for the one selected.
        if (!\SentientAi\Site_Brain::has_any_ai_key()) {
            return;
        }

        $key_options = [
            'openai'      => 'sentient_ai_assistant_api_key',
            'claude'      => 'sentient_ai_claude_api_key',
            'gemini'      => 'sentient_ai_gemini_api_key',
            'openrouter'  => 'sentient_ai_openrouter_api_key',
            'huggingface' => 'sentient_ai_huggingface_api_key',
        ];
        $provider = get_option('sentient_ai_ai_provider');
        if (isset($key_options[$provider]) && !get_option($key_options[$provider])) {
            echo '<div class="notice notice-warning"><p>' . esc_html__('AI Provider is selected but no API key is provided.', 'sentient-ai') . '</p></div>';
        }
    }

    public static function maybe_show_api_error_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'sentientai-assistant-settings') === false) {
            return;
        }

        $error = get_transient('sentient_ai_last_api_error');
        if (empty($error) || !is_array($error)) {
            return;
        }

        $provider_names = [
            'openai'      => 'OpenAI',
            'claude'      => 'Claude',
            'gemini'      => 'Gemini',
            'openrouter'  => 'OpenRouter',
            'huggingface' => 'Hugging Face',
        ];

        $provider_label = $provider_names[$error['provider']] ?? ucfirst($error['provider']);
        $model          = $error['model'] ?: 'N/A';
        $error_msg      = $error['error'];
        $status         = $error['status'] ?: 'N/A';
        $timestamp      = $error['timestamp'];

        $nonce = wp_create_nonce('sentientai_dismiss_error');
        $dismiss_url = admin_url('admin-ajax.php?action=sentientai_dismiss_error&nonce=' . $nonce);

        echo '<div class="notice notice-error" style="border-left-color:#dc3545;">';
        echo '<p><strong>Sentient AI — Provider Error</strong></p>';
        echo '<p><strong>Provider:</strong> ' . esc_html($provider_label) . ' &nbsp; <strong>Model:</strong> ' . esc_html($model) . '</p>';
        echo '<p><strong>Error:</strong> ' . esc_html($error_msg) . ' &nbsp; (HTTP ' . esc_html($status) . ')</p>';
        echo '<p><strong>Time:</strong> ' . esc_html($timestamp) . '</p>';
        echo '<p><a href="' . esc_url($dismiss_url) . '" class="button button-secondary" style="margin-top:8px;">Dismiss</a> ';
        echo '<a href="' . esc_url(admin_url('admin.php?page=sentientai-settings&tab=providers')) . '" class="button button-primary" style="margin-top:8px;">Check Provider Settings</a></p>';
        echo '</div>';
    }

    public static function handle_dismiss_error() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_GET['nonce'] ?? '', 'sentientai_dismiss_error')) {
            wp_die('Security check failed');
        }
        delete_transient('sentient_ai_last_api_error');
        delete_transient('sentient_ai_error_email_sent');
        wp_safe_redirect(admin_url('admin.php?page=sentientai-settings&tab=providers'));
        exit;
    }

    /**
     * AJAX handler for clearing provider debug errors.
     */
    public static function ajax_clear_debug_errors() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_clear_debug_errors')) {
            wp_send_json_error('Invalid nonce');
        }
        update_option('sentient_ai_provider_errors', [], false);
        wp_send_json_success();
    }

    /**
     * AJAX: Get saved translations for a language (admin UI).
     */
    public static function ajax_get_ui_translations() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_trans_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $lang = sanitize_text_field(wp_unslash($_POST['lang'] ?? ''));
        if ('' === $lang || 'en' === $lang) {
            wp_send_json_error('Invalid language');
        }

        $all_translations = json_decode(get_option('sentient_ai_multilingual_translations', ''), true);
        if (!is_array($all_translations)) {
            $all_translations = [];
        }
        $saved = isset($all_translations[$lang]) && is_array($all_translations[$lang]) ? $all_translations[$lang] : [];

        // English defaults so the admin sees the originals alongside translations.
        $defaults = [
            'welcome'      => 'Hi! How can I help you today?',
            'placeholder'  => 'Type your question...',
            'quickReplies' => '',
            'privacyNotice'=> 'This is an AI-powered assistant. Your messages may be processed by third-party AI services.',
            'headerTitle'  => 'Chat with us',
        ];

        $result = $defaults;
        foreach ($saved as $key => $val) {
            if (is_string($val) && '' !== $val) {
                $result[$key] = $val;
            } elseif (is_array($val)) {
                $result[$key] = implode("\n", $val);
            }
        }

        wp_send_json_success($result);
    }

    /**
     * AJAX: Save translations for a language (admin UI).
     * Accepts a `fields` object with the allowed keys.
     */
    public static function ajax_save_ui_translation() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_trans_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $lang   = strtolower(sanitize_text_field(wp_unslash($_POST['lang'] ?? '')));
        $fields = isset($_POST['fields']) && is_array($_POST['fields']) ? wp_unslash($_POST['fields']) : [];

        if ('' === $lang || 'en' === $lang || empty($fields)) {
            wp_send_json_error('Invalid parameters');
        }

        $allowed_keys = ['welcome', 'placeholder', 'quickReplies', 'privacyNotice', 'headerTitle'];

        $all_translations = json_decode(get_option('sentient_ai_multilingual_translations', ''), true);
        if (!is_array($all_translations)) {
            $all_translations = [];
        }
        if (!isset($all_translations[$lang]) || !is_array($all_translations[$lang])) {
            $all_translations[$lang] = [];
        }

        foreach ($fields as $key => $value) {
            $key = sanitize_text_field($key);
            if (!in_array($key, $allowed_keys, true)) {
                continue;
            }
            $value = sanitize_text_field($value);

            if ('quickReplies' === $key) {
                $lines = array_filter(array_map('trim', explode("\n", $value)));
                $all_translations[$lang][$key] = array_slice($lines, 0, 5);
            } else {
                $all_translations[$lang][$key] = $value;
            }
        }

        update_option('sentient_ai_multilingual_translations', wp_json_encode($all_translations), false);

        // Invalidate the group cache so the frontend picks up the change.
        wp_cache_delete('sai_ui_strings_' . $lang, 'sentientai');

        wp_send_json_success();
    }

    /**
     * AJAX: Clear all translations for a language (admin UI).
     */
    public static function ajax_clear_ui_translations() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_trans_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $lang = strtolower(sanitize_text_field(wp_unslash($_POST['lang'] ?? '')));
        if ('' === $lang || 'en' === $lang) {
            wp_send_json_error('Invalid language');
        }

        $all_translations = json_decode(get_option('sentient_ai_multilingual_translations', ''), true);
        if (!is_array($all_translations)) {
            $all_translations = [];
        }

        unset($all_translations[$lang]);
        update_option('sentient_ai_multilingual_translations', wp_json_encode($all_translations), false);

        wp_cache_delete('sai_ui_strings_' . $lang, 'sentientai');

        wp_send_json_success();
    }

    /**
     * AJAX: Auto-translate all UI strings for a language via the AI provider
     * and save the result. Reports a clean error when the provider is
     * unavailable instead of saving untranslated English values.
     */
    public static function ajax_translate_ui_strings() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_trans_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $lang = strtolower(sanitize_text_field(wp_unslash($_POST['lang'] ?? '')));
        if ('' === $lang || 'en' === $lang) {
            wp_send_json_error('Invalid language');
        }

        $translated = \SentientAi\Language_Handler::translate_ui_strings($lang);
        if (empty($translated)) {
            wp_send_json_error('Translation provider unavailable. Add API credits or enter translations manually.');
        }

        $all_translations = json_decode(get_option('sentient_ai_multilingual_translations', ''), true);
        if (!is_array($all_translations)) {
            $all_translations = [];
        }
        if (!isset($all_translations[$lang]) || !is_array($all_translations[$lang])) {
            $all_translations[$lang] = [];
        }

        foreach ($translated as $key => $value) {
            $all_translations[$lang][$key] = $value;
        }

        update_option('sentient_ai_multilingual_translations', wp_json_encode($all_translations), false);

        wp_cache_delete('sai_ui_strings_' . $lang, 'sentientai');

        wp_send_json_success();
    }

    /**
     * AJAX handler for exporting settings as JSON.
     */
    public static function ajax_export_settings() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentient_ai_export_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $options = get_option('sentient_ai_assistant_options', []);

        // Also include non-registered options
        $extra_options = [
            'sentient_ai_ai_provider',
            'sentient_ai_widget_position',
            'sentient_ai_whatsapp_number',
            'sentient_ai_business_hours',
            'sentient_ai_role_limit_queries',
        ];

        foreach ($extra_options as $opt) {
            $options[$opt] = get_option($opt, '');
        }

        $export_data = [
            'version'    => SENTIENTAI_ASSISTANT_VERSION,
            'exported'   => current_time('mysql'),
            'site_url'   => get_site_url(),
            'options'    => $options,
        ];

        // Output as JSON download
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="sentient-ai-settings-' . gmdate('Y-m-d') . '.json"');
        header('Cache-Control: no-cache, must-revalidate');
        echo wp_json_encode($export_data, JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * AJAX handler for importing settings from JSON.
     */
    public static function ajax_import_settings() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentient_ai_import_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        if (empty($_FILES['sai_import_file'])) {
            wp_send_json_error('No file uploaded');
        }

        $file = $_FILES['sai_import_file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            wp_send_json_error('Upload error: ' . $file['error']);
        }

        // Validate file extension
        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        if (strtolower($ext) !== 'json') {
            wp_send_json_error('Invalid file type. Please upload a .json file.');
        }

        // Read file contents
        $content = file_get_contents($file['tmp_name']);
        if ($content === false) {
            wp_send_json_error('Failed to read uploaded file');
        }

        $data = json_decode($content, true);
        if (!is_array($data) || empty($data['options'])) {
            wp_send_json_error('Invalid settings file format');
        }

        // Sanitize and update options
        $imported = 0;
        $sanitizers = [
            'sentient_ai_assistant_enabled'      => 'absint',
            'sentient_ai_chat_history_enabled'    => 'absint',
            'sentient_ai_show_privacy_notice'     => 'absint',
            'sentient_ai_enable_file_logging'     => 'absint',
            'sentient_ai_show_confidence'         => 'absint',
            'sentient_ai_failover_enabled'        => 'absint',
            'sentient_ai_log_cleanup_enabled'     => 'absint',
            'sentient_ai_cleanup_file_logs'       => 'absint',
            'sentient_ai_chat_position'           => 'sanitize_text_field',
            'sentient_ai_ai_provider'             => 'sanitize_text_field',
            'sentient_ai_context_size'            => 'absint',
            'sentient_ai_role_limit_queries'      => 'absint',
            'sentient_ai_log_retention_days'      => 'absint',
            'sentient_ai_privacy_policy_url'      => 'esc_url_raw',
            'sentient_ai_privacy_notice_text'     => 'sanitize_textarea_field',
            'sentient_ai_assistant_welcome_message'=> 'sanitize_textarea_field',
            'sentient_ai_failover_chain'          => 'sanitize_text_field',
            'sentient_ai_cost_alert_enabled'     => 'absint',
            'sentient_ai_cost_alert_threshold'   => 'floatval',
            'sentient_ai_cost_alert_period'      => 'sanitize_text_field',
            'sentient_ai_custom_system_prompt'    => 'sanitize_textarea_field',
            'sentient_ai_schema_auto_output'      => 'absint',
            'sentient_ai_schema_default_type'     => 'sanitize_text_field',
            'sentient_ai_schema_validate_on_save' => 'absint',
            'sentient_ai_schema_provider'         => 'sanitize_text_field',
        ];

        foreach ($data['options'] as $key => $value) {
            $key = (string) $key;
            // Only this plugin's own options. A settings file must never write core options
            // such as default_role, users_can_register or siteurl.
            if (0 !== strpos($key, 'sentient_ai_') || !is_scalar($value)) {
                continue;
            }
            // Skip internal WordPress options
            if (strpos($key, '_transient_') === 0) {
                continue;
            }

            // Apply sanitizer if defined
            if (isset($sanitizers[$key])) {
                $value = call_user_func($sanitizers[$key], $value);
            } else {
                $value = sanitize_text_field($value);
            }

            update_option($key, $value);
            $imported++;
        }

        wp_send_json_success([
            'imported' => $imported,
            'message'  => sprintf(
                /* translators: %d: number of imported settings */
                esc_html__('Successfully imported %d settings.', 'sentient-ai'),
                $imported
            ),
        ]);
    }

    /**
     * AJAX handler for usage chart data.
     */
    public static function ajax_usage_chart_data() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_chart_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $days = min(90, max(1, intval($_POST['days'] ?? 30)));
        $daily = class_exists('SentientAi\Logger') ? \SentientAi\Logger::get_daily_usage($days) : [];

        $labels = [];
        $tokens = [];
        $cost = [];
        $requests = [];

        foreach ($daily as $row) {
            $labels[] = gmdate('M j', strtotime($row['date']));
            $tokens[] = (int) $row['tokens'];
            $cost[] = (float) $row['cost'];
            $requests[] = (int) $row['requests'];
        }

        wp_send_json_success([
            'labels'   => $labels,
            'tokens'   => $tokens,
            'cost'     => $cost,
            'requests' => $requests,
        ]);
    }

    /**
     * AJAX handler for exporting usage data as CSV.
     */
    public static function ajax_export_usage() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_export_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $period = sanitize_key($_POST['period'] ?? 'month');
        $logs = class_exists('SentientAi\Logger') ? \SentientAi\Logger::get_logs_with_usage(1, 10000, $period) : [];

        $csv = '"Date","Provider","Model","Tokens","Cost","Latency (ms)","Response Type","Query"' . "\n";
        foreach ($logs as $log) {
            $csv .= '"' . esc_sql($log['created_at']) . '",';
            $csv .= '"' . esc_sql($log['provider']) . '",';
            $csv .= '"' . esc_sql($log['model']) . '",';
            $csv .= intval($log['tokens_used']) . ',';
            $csv .= '"' . number_format(floatval($log['estimated_cost']), 6) . '",';
            $csv .= intval($log['latency_ms']) . ',';
            $csv .= '"' . esc_sql($log['response_type']) . '",';
            $csv .= '"' . esc_sql(mb_substr(wp_strip_all_tags($log['query']), 0, 200)) . '"' . "\n";
        }

        wp_send_json_success(['csv' => $csv]);
    }

    /**
     * AJAX handler for exporting conversations as CSV.
     */
    public static function ajax_export_conversations_csv() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_export_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';

        if ($session_id) {
            $messages = \SentientAi\Conversation_Handler::get_conversation_messages($session_id);
            $csv = '"Time","Role","Message"' . "\n";
            foreach ($messages as $msg) {
                $csv .= '"' . esc_sql($msg->created_at) . '",';
                $csv .= '"' . esc_sql($msg->role) . '",';
                $csv .= '"' . esc_sql(wp_strip_all_tags($msg->message)) . '"' . "\n";
            }
        } else {
            $result = \SentientAi\Conversation_Handler::get_conversations(10000, 1, $search);
            $csv = '"Session ID","User","Messages","Started","Last Active"' . "\n";
            foreach ($result['conversations'] as $conv) {
                $csv .= '"' . esc_sql($conv->session_id) . '",';
                $csv .= '"' . ($conv->user_id ? 'User #' . $conv->user_id : 'Guest') . '",';
                $csv .= intval($conv->message_count) . ',';
                $csv .= '"' . esc_sql($conv->started) . '",';
                $csv .= '"' . esc_sql($conv->last_active) . '"' . "\n";
            }
        }

        wp_send_json_success(['csv' => $csv]);
    }

    /**
     * AJAX handler for exporting a conversation as printable HTML (save as PDF).
     */
    public static function ajax_export_conversations_pdf() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_export_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        if (!$session_id) {
            wp_send_json_error('No session specified');
        }

        $messages = \SentientAi\Conversation_Handler::get_conversation_messages($session_id);
        if (empty($messages)) {
            wp_send_json_error('No messages found');
        }

        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . esc_html__('Conversation Export', 'sentient-ai') . '</title>';
        $html .= '<style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 13px; color: #1e293b; padding: 30px; line-height: 1.5; }
            h1 { font-size: 18px; margin-bottom: 4px; }
            .meta { font-size: 12px; color: #64748b; margin-bottom: 24px; }
            .msg { margin-bottom: 12px; padding: 10px 14px; border-radius: 8px; max-width: 80%; }
            .msg-user { background: #eef2ff; margin-left: auto; border: 1px solid #e0e7ff; }
            .msg-bot { background: #f8fafc; border: 1px solid #e2e8f0; }
            .msg-label { font-size: 11px; font-weight: 600; margin-bottom: 4px; text-transform: uppercase; letter-spacing: 0.5px; }
            .msg-user .msg-label { color: #6366f1; }
            .msg-bot .msg-label { color: #475569; }
            .msg-time { font-size: 10px; color: #94a3b8; float: right; }
            .msg-text { font-size: 13px; white-space: pre-wrap; word-wrap: break-word; }
            @media print { body { padding: 15px; } .msg { break-inside: avoid; } }
        </style></head><body>';
        $html .= '<h1>' . esc_html__('Conversation Export', 'sentient-ai') . '</h1>';
        $html .= '<p class="meta">' . esc_html__('Session:', 'sentient-ai') . ' ' . esc_html($session_id) . ' | ';
        $html .= esc_html(count($messages)) . ' ' . esc_html__('messages', 'sentient-ai') . ' | ';
        $html .= esc_html(gmdate('F j, Y', strtotime($messages[0]->created_at))) . '</p>';

        foreach ($messages as $msg) {
            $class = $msg->role === 'assistant' ? 'msg-bot' : 'msg-user';
            $label = $msg->role === 'assistant' ? __('Bot', 'sentient-ai') : __('User', 'sentient-ai');
            $html .= '<div class="msg ' . $class . '">';
            $html .= '<div class="msg-label">' . esc_html($label) . '<span class="msg-time">' . esc_html(gmdate('g:i A', strtotime($msg->created_at))) . '</span></div>';
            $html .= '<div class="msg-text">' . esc_html($msg->message) . '</div>';
            $html .= '</div>';
        }

        $html .= '<p style="text-align:center;font-size:11px;color:#94a3b8;margin-top:30px;">' . esc_html__('Generated by Sentient AI', 'sentient-ai') . '</p>';
        $html .= '</body></html>';

        wp_send_json_success(['html' => $html]);
    }

    /**
     * Get daily query counts for chart.
     *
     * @param int $days Number of days to look back.
     * @return array Array of ['date' => string, 'count' => int].
     */
    public static function get_daily_query_counts($days = 30) {
        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics queries for admin dashboard
        return $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(created_at) as date, COUNT(*) as count
             FROM {$table}
             WHERE created_at >= %s
             GROUP BY DATE(created_at)
             ORDER BY date ASC",
            $date
        ), ARRAY_A) ?: [];
    }

    /**
     * AJAX handler for query chart data.
     */
    public static function ajax_query_chart_data() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_chart_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $days = intval($_POST['days'] ?? 30);
        $data = self::get_daily_query_counts($days);
        $total = array_sum(array_column($data, 'count'));
        $avg = count($data) ? round($total / count($data)) : 0;

        wp_send_json_success(['data' => $data, 'total' => $total, 'avg' => $avg]);
    }

    /**
     * Get FAQ vs AI response counts.
     *
     * @param int $days Number of days to look back.
     * @return array ['faq' => int, 'ai' => int]
     */
    public static function get_faq_ai_counts($days = 30) {
        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics queries for admin dashboard
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT
                SUM(CASE WHEN response_type = 'faq' THEN 1 ELSE 0 END) as faq_count,
                SUM(CASE WHEN response_type = 'ai' THEN 1 ELSE 0 END) as ai_count
             FROM {$table}
             WHERE created_at >= %s",
            $date
        ));

        return [
            'faq' => intval($stats->faq_count ?? 0),
            'ai'  => intval($stats->ai_count ?? 0),
        ];
    }

    /**
     * AJAX handler for FAQ vs AI chart data.
     */
    public static function ajax_faq_ai_chart_data() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_chart_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $days = intval($_POST['days'] ?? 30);
        $counts = self::get_faq_ai_counts($days);
        $total = $counts['faq'] + $counts['ai'];
        $faq_pct = $total > 0 ? round(($counts['faq'] / $total) * 100, 1) : 0;
        $ai_pct = $total > 0 ? round(($counts['ai'] / $total) * 100, 1) : 0;

        wp_send_json_success([
            'faq'     => $counts['faq'],
            'ai'      => $counts['ai'],
            'total'   => $total,
            'faq_pct' => $faq_pct,
            'ai_pct'  => $ai_pct,
        ]);
    }

    /**
     * Get top queries from logs.
     *
     * @param int $days Number of days to look back.
     * @return array Array of ['query' => string, 'count' => int].
     */
    public static function get_top_queries($days = 30, $limit = 10) {
        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics queries for admin dashboard
        return $wpdb->get_results($wpdb->prepare(
            "SELECT query, COUNT(*) as count
             FROM {$table}
             WHERE created_at >= %s
             GROUP BY query
             ORDER BY count DESC
             LIMIT %d",
            $date,
            $limit
        ), ARRAY_A) ?: [];
    }

    /**
     * AJAX handler for top queries chart data.
     */
    public static function ajax_top_queries_data() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_chart_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $days = intval($_POST['days'] ?? 30);
        $data = self::get_top_queries($days, 10);

        wp_send_json_success(['data' => $data]);
    }

    /**
     * AJAX handler for topic frequency chart data.
     */
    public static function ajax_topic_frequency_data() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_chart_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $days = intval($_POST['days'] ?? 30);
        $topics = Topic_Clusterer::get_topic_distribution($days);

        $data = [];
        foreach ($topics as $topic) {
            $data[] = [
                'topic'   => (string) $topic->topic,
                'count'   => intval($topic->count),
                'avg_sat' => $topic->avg_sat !== null ? round(floatval($topic->avg_sat) * 100) : 0,
            ];
        }

        wp_send_json_success(['data' => $data]);
    }

    /**
     * Get most frequently matched FAQs from logs.
     *
     * @param int $days  Number of days to look back.
     * @param int $limit Maximum results.
     * @return array Array of ['faq_id' => int, 'title' => string, 'match_count' => int].
     */
    public static function get_most_matched_faqs($days = 30, $limit = 10) {
        global $wpdb;
        $logs = $wpdb->prefix . 'sentient_ai_logs';
        $posts = $wpdb->prefix . 'posts';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics queries for admin dashboard
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT l.faq_id, p.post_title as title, COUNT(*) as match_count
             FROM {$logs} l
             LEFT JOIN {$posts} p ON l.faq_id = p.ID
             WHERE l.faq_id IS NOT NULL AND l.faq_id > 0 AND l.created_at >= %s
             GROUP BY l.faq_id
             ORDER BY match_count DESC
             LIMIT %d",
            $date,
            $limit
        ), ARRAY_A) ?: [];

        foreach ($results as &$row) {
            $row['title'] = $row['title'] ?: ('FAQ #' . $row['faq_id']);
        }
        unset($row);

        return $results;
    }

    /**
     * AJAX handler for most matched FAQs chart data.
     */
    public static function ajax_most_matched_faqs_data() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_chart_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $days = intval($_POST['days'] ?? 30);
        $data = self::get_most_matched_faqs($days, 10);

        wp_send_json_success(['data' => $data]);
    }

    /**
     * AJAX: language distribution chart data.
     */
    public static function ajax_language_chart_data() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_chart_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $days = intval($_POST['days'] ?? 30);
        $data = \SentientAi\Logger::get_language_distribution($days);
        $total = 0;
        foreach ($data as $row) {
            $total += (int) $row['count'];
        }

        wp_send_json_success(['data' => $data, 'total' => $total]);
    }

    /**
     * Get sentiment distribution from logs.
     *
     * @param int $days Number of days to look back.
     * @return array Array of emotion => count.
     */
    public static function get_sentiment_distribution($days = 30) {
        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics queries for admin dashboard
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT user_sentiment, COUNT(*) as count
             FROM {$table}
             WHERE created_at >= %s AND user_sentiment IS NOT NULL
             GROUP BY user_sentiment",
            $date
        ), ARRAY_A) ?: [];

        $distribution = [
            'happy'      => 0,
            'neutral'    => 0,
            'frustrated' => 0,
            'confused'   => 0,
            'urgent'     => 0,
        ];

        foreach ($results as $row) {
            $emotion = $row['user_sentiment'];
            if (isset($distribution[$emotion])) {
                $distribution[$emotion] = intval($row['count']);
            }
        }

        return $distribution;
    }

    /**
     * Get daily sentiment counts over time.
     *
     * @param int $days Number of days to look back.
     * @return array List of ['date' => string, 'frustrated' => int, 'confused' => int, 'urgent' => int, 'happy' => int, 'neutral' => int].
     */
    public static function get_sentiment_timeline($days = 30) {
        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics queries for admin dashboard
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(created_at) as date, user_sentiment, COUNT(*) as count
             FROM {$table}
             WHERE created_at >= %s AND user_sentiment IS NOT NULL
             GROUP BY DATE(created_at), user_sentiment
             ORDER BY date ASC",
            $date
        ), ARRAY_A) ?: [];

        $timeline = [];
        foreach ($results as $row) {
            $d = $row['date'];
            $emotion = $row['user_sentiment'];
            if (!isset($timeline[$d])) {
                $timeline[$d] = [
                    'date'       => $d,
                    'frustrated' => 0,
                    'confused'   => 0,
                    'urgent'     => 0,
                    'happy'      => 0,
                    'neutral'    => 0,
                ];
            }
            if (array_key_exists($emotion, $timeline[$d])) {
                $timeline[$d][$emotion] = intval($row['count']);
            }
        }

        return array_values($timeline);
    }

    /**
     * AJAX handler for sentiment chart data.
     */
    public static function ajax_sentiment_chart_data() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_chart_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $days = intval($_POST['days'] ?? 30);
        $distribution = self::get_sentiment_distribution($days);
        $total = array_sum($distribution);

        wp_send_json_success([
            'distribution' => $distribution,
            'total'        => $total,
        ]);
    }

    /**
     * AJAX handler for sentiment over time chart data.
     */
    public static function ajax_sentiment_timeline_data() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sentientai_chart_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $days = intval($_POST['days'] ?? 30);
        $data = self::get_sentiment_timeline($days);

        $totals = [
            'frustrated' => 0,
            'confused'   => 0,
            'urgent'     => 0,
            'happy'      => 0,
            'neutral'    => 0,
        ];
        foreach ($data as $row) {
            foreach ($totals as $key => $value) {
                $totals[$key] += intval($row[$key]);
            }
        }

        wp_send_json_success([
            'data'   => $data,
            'totals' => $totals,
        ]);
    }

    /**
     * Set default FAQ title from transient data
     *
     * @param string  $title The default title.
     * @param WP_Post $post  The post object.
     * @return string
     */
    public static function set_default_faq_title($title, $post) {
        if ($post->post_type !== 'sentient_ai_faq') {
            return $title;
        }

        if (!current_user_can('edit_posts')) {
            return $title;
        }

        if (!isset($_GET['faq_page']) || !isset($_GET['faq_id'])) {
            return $title;
        }

        $faq_page_key = sanitize_text_field(wp_unslash($_GET['faq_page']));
        $faq_id = intval($_GET['faq_id']);
        $faq_page_data = get_transient($faq_page_key);

        if (!$faq_page_data || !isset($faq_page_data[$faq_id]['query'])) {
            return $title;
        }

        return sanitize_text_field($faq_page_data[$faq_id]['query']);
    }

    /**
     * Set default FAQ content from transient data
     *
     * @param string  $content The default content.
     * @param WP_Post $post    The post object.
     * @return string
     */
    public static function set_default_faq_content($content, $post) {
        if ($post->post_type !== 'sentient_ai_faq') {
            return $content;
        }

        if (!current_user_can('edit_posts')) {
            return $content;
        }

        if (!isset($_GET['faq_page']) || !isset($_GET['faq_id'])) {
            return $content;
        }

        $faq_page_key = sanitize_text_field(wp_unslash($_GET['faq_page']));
        $faq_id = intval($_GET['faq_id']);
        $faq_page_data = get_transient($faq_page_key);

        if (!$faq_page_data || !isset($faq_page_data[$faq_id]['response'])) {
            return $content;
        }

        return wp_kses_post($faq_page_data[$faq_id]['response']);
    }

    /**
     * Render the conversations admin page
     */
    public static function render_conversations_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        // Handle delete conversation
        if (isset($_POST['sentient_ai_delete_conversation']) && isset($_POST['session_id'])) {
            if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'sentient_ai_conversations_action')) {
                wp_die(esc_html__('Security check failed.', 'sentient-ai'));
            }
            $delete_session = sanitize_text_field(wp_unslash($_POST['session_id']));
            \SentientAi\Conversation_Handler::clear_conversation($delete_session);
            echo '<div class="notice notice-success"><p>' . esc_html__('Conversation deleted.', 'sentient-ai') . '</p></div>';
        }

        // Handle purge old conversations
        if (isset($_POST['sentient_ai_purge_conversations'])) {
            if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'sentient_ai_conversations_action')) {
                wp_die(esc_html__('Security check failed.', 'sentient-ai'));
            }
            $days = isset($_POST['purge_days']) ? intval($_POST['purge_days']) : 90;
            \SentientAi\Conversation_Handler::delete_old_conversations($days);
            echo '<div class="notice notice-success"><p>' . esc_html__('Old conversations purged.', 'sentient-ai') . '</p></div>';
        }

        $search_term = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $lang_filter = isset($_GET['lang_filter']) ? sanitize_text_field(wp_unslash($_GET['lang_filter'])) : '';

        $result = \SentientAi\Conversation_Handler::get_conversations(20, $paged, $search_term, $lang_filter);
        $conversations = $result['conversations'];
        $total = $result['total'];
        $total_pages = $result['total_pages'];

        // View individual conversation
        $view_session = isset($_GET['view']) ? sanitize_text_field(wp_unslash($_GET['view'])) : '';
        $messages = [];
        if ($view_session) {
            $messages = \SentientAi\Conversation_Handler::get_conversation_messages($view_session);
        }

        ?>
        <div class="wrap sai-wrap">
            <script>
            var saiExportNonce = '<?php echo esc_js(wp_create_nonce('sentientai_export_nonce')); ?>';
            function saiExportConv(type, sessionId) {
                if (!sessionId) return;
                jQuery.post(ajaxurl, {
                    action: 'sentient_ai_export_conversations_' + type,
                    nonce: saiExportNonce,
                    session_id: sessionId,
                }, function(response) {
                    if (!response.success) { alert(response.data || 'Export failed'); return; }
                    if (type === 'csv') {
                        var blob = new Blob([response.data.csv], { type: 'text/csv;charset=utf-8;' });
                        var link = document.createElement('a');
                        link.href = URL.createObjectURL(blob);
                        link.download = 'sentientai-conversation-' + sessionId.substring(0,12) + '.csv';
                        link.click();
                        URL.revokeObjectURL(link.href);
                    } else {
                        var w = window.open('', '_blank');
                        w.document.write(response.data.html);
                        w.document.close();
                    }
                }).fail(function() { alert('Export failed. Check console.'); });
            }
            function saiExportAllCsv(search) {
                jQuery.post(ajaxurl, {
                    action: 'sentient_ai_export_conversations_csv',
                    nonce: saiExportNonce,
                    search: search || '',
                }, function(response) {
                    if (!response.success) { alert(response.data || 'Export failed'); return; }
                    var blob = new Blob([response.data.csv], { type: 'text/csv;charset=utf-8;' });
                    var link = document.createElement('a');
                    link.href = URL.createObjectURL(blob);
                    link.download = 'sentientai-all-conversations-' + new Date().toISOString().slice(0,10) + '.csv';
                    link.click();
                    URL.revokeObjectURL(link.href);
                }).fail(function() { alert('Export failed. Check console.'); });
            }
            </script>
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/><line x1="9" y1="9" x2="15" y2="9"/><line x1="9" y1="13" x2="13" y2="13"/></svg>
                        <?php esc_html_e('Conversations', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('View and manage chatbot conversations', 'sentient-ai'); ?></p>
                </div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-assistant-settings')); ?>" class="sai-header-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 15.5A3.5 3.5 0 0 1 8.5 12A3.5 3.5 0 0 1 12 8.5A3.5 3.5 0 0 1 15.5 12A3.5 3.5 0 0 1 12 15.5M19.43 12.98C19.47 12.66 19.5 12.34 19.5 12C19.5 11.66 19.47 11.34 19.43 11.02L21.54 9.37C21.73 9.22 21.78 8.95 21.66 8.73L19.66 5.27C19.54 5.05 19.27 4.96 19.05 5.05L16.56 6.05C16.04 5.65 15.48 5.32 14.87 5.07L14.49 2.42C14.46 2.18 14.25 2 14 2H10C9.75 2 9.54 2.18 9.51 2.42L9.13 5.07C8.52 5.32 7.96 5.66 7.44 6.05L4.95 5.05C4.73 4.96 4.46 5.05 4.34 5.27L2.34 8.73C2.22 8.95 2.27 9.22 2.46 9.37L4.57 11.02C4.53 11.34 4.5 11.67 4.5 12C4.5 12.33 4.53 12.66 4.57 12.98L2.46 14.63C2.27 14.78 2.22 15.05 2.34 15.27L4.34 18.73C4.46 18.95 4.73 19.03 4.95 18.95L7.44 17.94C7.96 18.34 8.52 18.68 9.13 18.93L9.51 21.58C9.54 21.82 9.75 22 10 22H14C14.25 22 14.46 21.82 14.49 21.58L14.87 18.93C15.48 18.68 16.04 18.34 16.56 17.94L19.05 18.95C19.27 19.03 19.54 18.95 19.66 18.73L21.66 15.27C21.78 15.05 21.73 14.78 21.54 14.63L19.43 12.98Z"/></svg>
                    <?php esc_html_e('Settings', 'sentient-ai'); ?>
                </a>
            </div>

            <?php if ($view_session): ?>
                <div class="sai-card">
                    <div class="sai-card-hdr">
                        <div>
                            <h2><?php esc_html_e('Conversation Details', 'sentient-ai'); ?></h2>
                            <p><?php printf(esc_html__('Session: %s', 'sentient-ai'), '<code style="background:#f1f5f9;padding:2px 8px;border-radius:4px;font-size:13px;">' . esc_html($view_session) . '</code>'); ?></p>
                        </div>
                    </div>
                    <div class="sai-card-body">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=conversations')); ?>" class="sai-btn sai-btn-outline" style="margin-bottom:20px;">
                            &larr; <?php esc_html_e('Back to Conversations', 'sentient-ai'); ?>
                        </a>

                        <?php if (empty($messages)): ?>
                            <div class="sai-empty">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="currentColor"><path d="M20 2H4C2.9 2 2 2.9 2 4V22L6 18H20C21.1 18 22 17.1 22 16V4C22 2.9 21.1 2 20 2Z"/></svg>
                                <h3><?php esc_html_e('No messages in this conversation.', 'sentient-ai'); ?></h3>
                            </div>
                        <?php else: ?>
                            <div style="display:flex;flex-direction:column;gap:10px;">
                                <?php foreach ($messages as $msg): ?>
                                    <div class="sai-msg <?php echo $msg->role === 'assistant' ? 'sai-msg-bot' : 'sai-msg-user'; ?>">
                                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                                            <strong style="font-size:13px;"><?php echo $msg->role === 'assistant' ? esc_html__('Bot', 'sentient-ai') : esc_html__('User', 'sentient-ai'); ?></strong>
                                            <span class="sai-msg-time"><?php echo esc_html(gmdate('M j, Y g:i A', strtotime($msg->created_at))); ?></span>
                                        </div>
                                        <div style="font-size:14px;line-height:1.6;"><?php echo nl2br(esc_html($msg->message)); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div style="margin-top:20px;padding-top:16px;border-top:1px solid #f1f5f9;">
                            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                                <button type="button" class="sai-btn sai-btn-primary" onclick="saiExportConv('csv', '<?php echo esc_js($view_session); ?>')">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="vertical-align:middle;margin-right:4px;"><path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.9 22 6 22H18C19.1 22 20 21.1 20 20V8L14 2M18 20H6V4H13V9H18V20M12.7 11.2L9.5 14.4L12.7 17.6L11.3 19L7.1 14.4L11.3 9.8L12.7 11.2Z"/></svg>
                                    <?php esc_html_e('Export CSV', 'sentient-ai'); ?>
                                </button>
                                <button type="button" class="sai-btn sai-btn-primary" onclick="saiExportConv('pdf', '<?php echo esc_js($view_session); ?>')">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="vertical-align:middle;margin-right:4px;"><path d="M20 2H8C6.9 2 6 2.9 6 4V16C6 17.1 6.9 18 8 18H20C21.1 18 22 17.1 22 16V4C22 2.9 21.1 2 20 2M20 16H8V4H20V16M4 6H2V20C2 21.1 2.9 22 4 22H18V20H4V6M12 9.2L15.2 12.4L12 15.6L13.4 17L17.6 12.4L13.4 7.8L12 9.2Z"/></svg>
                                    <?php esc_html_e('Export PDF', 'sentient-ai'); ?>
                                </button>
                                <form method="post" onsubmit="return confirm('<?php esc_attr_e('Delete this conversation?', 'sentient-ai'); ?>');">
                                    <?php wp_nonce_field('sentient_ai_conversations_action'); ?>
                                    <input type="hidden" name="session_id" value="<?php echo esc_attr($view_session); ?>" />
                                    <button type="submit" name="sentient_ai_delete_conversation" class="sai-btn sai-btn-danger">
                                        <?php esc_html_e('Delete Conversation', 'sentient-ai'); ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

            <?php else: ?>
                <div class="sai-card">
                    <div class="sai-card-body">
                        <form method="get" class="sai-search">
                            <input type="hidden" name="page" value="sentientai-analytics" />
                            <input type="hidden" name="sub_tab" value="conversations" />
                            <input type="text" name="s" value="<?php echo esc_attr($search_term); ?>" class="sai-input" placeholder="<?php esc_attr_e('Search conversations...', 'sentient-ai'); ?>" />
                            <select name="lang_filter" class="sai-select" style="width:auto;">
                                <option value=""><?php esc_html_e('All languages', 'sentient-ai'); ?></option>
                                <?php foreach (\SentientAi\Language_Handler::get_supported_languages() as $lang_code => $lang_name) : ?>
                                    <option value="<?php echo esc_attr($lang_code); ?>" <?php selected($lang_filter, $lang_code); ?>><?php echo esc_html($lang_name); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="sai-btn sai-btn-primary"><?php esc_html_e('Search', 'sentient-ai'); ?></button>
                            <?php if ($search_term || $lang_filter): ?>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=conversations')); ?>" class="sai-btn sai-btn-outline"><?php esc_html_e('Clear', 'sentient-ai'); ?></a>
                            <?php endif; ?>
                        </form>
                    </div>
                    <div class="sai-card-ftr" style="padding:0 20px 16px;">
                        <button type="button" class="sai-btn sai-btn-primary" onclick="saiExportAllCsv('<?php echo esc_js($search_term); ?>')">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="vertical-align:middle;margin-right:6px;"><path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.9 22 6 22H18C19.1 22 20 21.1 20 20V8L14 2M18 20H6V4H13V9H18V20M12.7 11.2L9.5 14.4L12.7 17.6L11.3 19L7.1 14.4L11.3 9.8L12.7 11.2Z"/></svg>
                            <?php esc_html_e('Export All CSV', 'sentient-ai'); ?>
                        </button>
                    </div>
                </div>

                <div class="sai-stats">
                    <div class="sai-stat">
                        <div class="sai-stat-icon indigo">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
                        </div>
                        <div>
                            <div class="sai-stat-val"><?php echo esc_html(number_format($total)); ?></div>
                            <div class="sai-stat-lbl"><?php esc_html_e('Total Conversations', 'sentient-ai'); ?></div>
                        </div>
                    </div>
                    <div class="sai-stat">
                        <div class="sai-stat-icon blue">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12,2 2,7 12,12 22,7"/><polyline points="2,17 12,22 22,17"/><polyline points="2,12 12,17 22,12"/></svg>
                        </div>
                        <div>
                            <div class="sai-stat-val"><?php echo esc_html($paged . ' / ' . max(1, $total_pages)); ?></div>
                            <div class="sai-stat-lbl"><?php esc_html_e('Current Page', 'sentient-ai'); ?></div>
                        </div>
                    </div>
                </div>

                <div class="sai-card">
                    <div class="sai-table-wrap">
                        <table class="sai-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Session', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('User', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('Language', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('Messages', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('Started', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('Last Active', 'sentient-ai'); ?></th>
                                    <th><?php esc_html_e('Actions', 'sentient-ai'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($conversations)): ?>
                                    <tr>
                                        <td colspan="7">
                                            <div class="sai-empty">
                                                <svg width="48" height="48" viewBox="0 0 24 24" fill="currentColor"><path d="M20 2H4C2.9 2 2 2.9 2 4V22L6 18H20C21.1 18 22 17.1 22 16V4C22 2.9 21.1 2 20 2Z"/></svg>
                                                <h3><?php esc_html_e('No conversations found', 'sentient-ai'); ?></h3>
                                                <p><?php esc_html_e('Conversations will appear here once users start chatting.', 'sentient-ai'); ?></p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($conversations as $conv): ?>
                                        <tr>
                                            <td><code style="background:#f1f5f9;padding:2px 8px;border-radius:4px;font-size:13px;"><?php echo esc_html(substr($conv->session_id, 0, 16)) . '...'; ?></code></td>
                                            <td><?php echo $conv->user_id ? esc_html('User #' . $conv->user_id) : '<span class="sai-badge gray">' . esc_html__('Guest', 'sentient-ai') . '</span>'; ?></td>
                                            <td>
                                                <?php if (!empty($conv->language)) : ?>
                                                    <span class="sai-badge blue"><?php echo esc_html(\SentientAi\Language_Handler::get_language_name($conv->language)); ?></span>
                                                <?php else : ?>
                                                    <span style="color:#94a3b8;">&mdash;</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><strong><?php echo esc_html($conv->message_count); ?></strong></td>
                                            <td><?php echo esc_html(gmdate('M j, Y g:i A', strtotime($conv->started))); ?></td>
                                            <td><?php echo esc_html(gmdate('M j, Y g:i A', strtotime($conv->last_active))); ?></td>
                                            <td>
                                                <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=conversations&view=' . $conv->session_id)); ?>" class="sai-btn sai-btn-primary" style="font-size:12px;padding:5px 12px;">
                                                    <?php esc_html_e('View', 'sentient-ai'); ?>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="sai-card" style="border-left:4px solid #ef4444;">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M13 17H11V15H13V17M13 13H11V7H13V13Z"/></svg>
                                <?php esc_html_e('Maintenance', 'sentient-ai'); ?>
                            </h2>
                            <p><?php esc_html_e('Permanently delete old conversations to free up space', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                    <div class="sai-card-body">
                        <form method="post" onsubmit="return confirm('<?php esc_attr_e('Purge old conversations?', 'sentient-ai'); ?>');" style="display:flex;align-items:end;gap:16px;flex-wrap:wrap;">
                            <?php wp_nonce_field('sentient_ai_conversations_action'); ?>
                            <div class="sai-field" style="margin-bottom:0;">
                                <label class="sai-label"><?php esc_html_e('Delete conversations older than', 'sentient-ai'); ?></label>
                                <select name="purge_days" class="sai-select" style="width:auto;">
                                    <option value="30">30 <?php esc_html_e('days', 'sentient-ai'); ?></option>
                                    <option value="60">60 <?php esc_html_e('days', 'sentient-ai'); ?></option>
                                    <option value="90" selected>90 <?php esc_html_e('days', 'sentient-ai'); ?></option>
                                    <option value="180">180 <?php esc_html_e('days', 'sentient-ai'); ?></option>
                                    <option value="365">365 <?php esc_html_e('days', 'sentient-ai'); ?></option>
                                </select>
                            </div>
                            <button type="submit" name="sentient_ai_purge_conversations" class="sai-btn sai-btn-danger">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M19 4H15.5L14.5 3H9.5L8.5 4H5V6H19M6 19A2 2 0 0 0 8 21H16A2 2 0 0 0 18 19V7H6V19Z"/></svg>
                                <?php esc_html_e('Purge Old Conversations', 'sentient-ai'); ?>
                            </button>
                        </form>
                    </div>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="sai-pagination">
                        <?php
                        echo wp_kses_post(paginate_links([
                            'base'    => add_query_arg('paged', '%#%'),
                            'format'  => '',
                            'current' => $paged,
                            'total'   => $total_pages,
                            'prev_text' => '&laquo; ' . esc_html__('Previous', 'sentient-ai'),
                            'next_text' => esc_html__('Next', 'sentient-ai') . ' &raquo;',
                            'type'      => 'plain'
                        ]));
                        ?>
                    </div>
                <?php endif; ?>

            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render the low confidence queries admin page
     */
    public static function render_low_confidence_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        // Handle delete
        if (isset($_POST['sentient_ai_delete_log']) && isset($_POST['log_id'])) {
            if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'sentient_ai_low_confidence_action')) {
                wp_die(esc_html__('Security check failed.', 'sentient-ai'));
            }
            global $wpdb;
            $log_id = intval($_POST['log_id']);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single row delete by ID
            $wpdb->delete($wpdb->prefix . 'sentient_ai_logs', ['id' => $log_id], ['%d']);
            echo '<div class="notice notice-success"><p>' . esc_html__('Query deleted.', 'sentient-ai') . '</p></div>';
        }

        $stats = Confidence_Scorer::get_stats();
        $low_queries = Confidence_Scorer::get_low_confidence_queries(50);
        $threshold = intval(get_option('sentient_ai_escalation_threshold', 50));

        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <?php esc_html_e('Low Confidence Queries', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Questions the AI couldn\'t answer well — consider creating FAQs for these', 'sentient-ai'); ?></p>
                </div>
            </div>

            <div class="sai-stats">
                <div class="sai-stat">
                    <div class="sai-stat-icon indigo">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['average']); ?>%</div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Avg Confidence', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9,12 11,14 15,10"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['high']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('High (80%+)', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon amber">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['medium']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Medium (50-79%)', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon red">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="9" y1="9" x2="15" y2="15"/><line x1="15" y1="9" x2="9" y2="15"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['low']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Low (<50%)', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M13 17H11V15H13V17M13 13H11V7H13V13Z"/></svg>
                            <?php esc_html_e('Queries Below Threshold', 'sentient-ai'); ?>
                        </h2>
                        <p><?php printf(esc_html__('Showing queries with confidence below %d%%', 'sentient-ai'), absint($threshold)); ?></p>
                    </div>
                </div>
                <div class="sai-table-wrap">
                    <table class="sai-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Time', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Query', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Confidence', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Type', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Actions', 'sentient-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($low_queries)): ?>
                                <tr>
                                    <td colspan="5">
                                        <div class="sai-empty">
                                            <svg width="48" height="48" viewBox="0 0 24 24" fill="currentColor"><path d="M16 6L18.29 8.29L13.41 13.17L9.41 9.17L2 16.59L3.41 18L9.41 12L13.41 16L20.71 8.71L23 11V6H16Z"/></svg>
                                            <h3><?php esc_html_e('No low confidence queries', 'sentient-ai'); ?></h3>
                                            <p><?php esc_html_e('All queries are above the confidence threshold. Great!', 'sentient-ai'); ?></p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($low_queries as $query): ?>
                                    <tr>
                                        <td><?php echo esc_html(gmdate('M j, Y g:i A', strtotime($query->created_at))); ?></td>
                                        <td><strong><?php echo esc_html($query->query); ?></strong></td>
                                        <td>
                                            <?php
                                            $level = Confidence_Scorer::get_level($query->confidence_score);
                                            $badge_cls = $level === 'high' ? 'green' : ($level === 'medium' ? 'amber' : 'red');
                                            ?>
                                            <span class="sai-badge <?php echo esc_attr($badge_cls); ?>"><?php echo esc_html($query->confidence_score . '%'); ?></span>
                                        </td>
                                        <td><span class="sai-badge blue"><?php echo esc_html(ucfirst($query->response_type)); ?></span></td>
                                        <td>
                                            <div class="sai-flex sai-flex-center sai-gap-sm">
                                                <?php
                                                $temp_id = wp_generate_password(12, false);
                                                set_transient('sentient_ai_faq_' . $temp_id, [
                                                    'query' => $query->query,
                                                    'response' => $query->response
                                                ], HOUR_IN_SECONDS);
                                                $create_faq_url = admin_url('post-new.php?post_type=sentient_ai_faq&faq_temp=' . $temp_id);
                                                ?>
                                                <a href="<?php echo esc_url($create_faq_url); ?>" class="sai-btn sai-btn-primary" style="font-size:12px;padding:5px 12px;">
                                                    <?php esc_html_e('Create FAQ', 'sentient-ai'); ?>
                                                </a>
                                                <form method="post" style="display:inline;" onsubmit="return confirm('<?php esc_attr_e('Delete this log entry?', 'sentient-ai'); ?>');">
                                                    <?php wp_nonce_field('sentient_ai_low_confidence_action'); ?>
                                                    <input type="hidden" name="log_id" value="<?php echo esc_attr($query->id); ?>" />
                                                    <button type="submit" name="sentient_ai_delete_log" class="sai-btn sai-btn-danger" style="font-size:12px;padding:5px 12px;">
                                                        <?php esc_html_e('Delete', 'sentient-ai'); ?>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render the sentiment analytics page
     */
    public static function render_sentiment_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        $days = isset($_GET['days']) ? max(7, intval($_GET['days'])) : 30;
        $stats = Sentiment_Analyzer::get_stats($days);
        $frustrated = Sentiment_Analyzer::get_frustrated_queries(20);

        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 00-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 00-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 000-7.78z"/><polyline points="2,12 6,12 8,8 10,16 12,12 14,10 16,14 18,12 22,12" stroke-width="1.5"/></svg>
                        <?php esc_html_e('Sentiment Analytics', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Understand how your users feel and how the AI adapts', 'sentient-ai'); ?></p>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-body">
                    <div class="sai-flex sai-flex-center sai-gap-lg sai-flex-wrap">
                        <label class="sai-label" style="margin-bottom:0;"><?php esc_html_e('Time Range', 'sentient-ai'); ?></label>
                        <div style="display:flex;gap:8px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=sentiment&days=7')); ?>" class="sai-btn <?php echo $days === 7 ? 'sai-btn-primary' : 'sai-btn-outline'; ?>">7 <?php esc_html_e('days', 'sentient-ai'); ?></a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=sentiment&days=30')); ?>" class="sai-btn <?php echo $days === 30 ? 'sai-btn-primary' : 'sai-btn-outline'; ?>">30 <?php esc_html_e('days', 'sentient-ai'); ?></a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=sentiment&days=90')); ?>" class="sai-btn <?php echo $days === 90 ? 'sai-btn-primary' : 'sai-btn-outline'; ?>">90 <?php esc_html_e('days', 'sentient-ai'); ?></a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="sai-stats">
                <div class="sai-stat">
                    <div class="sai-stat-icon green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['happy']['count']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Happy', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon blue">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="8" y1="15" x2="16" y2="15"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['neutral']['count']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Neutral', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon amber">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M16 16s-1.5-2-4-2-4 2-4 2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['confused']['count']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Confused', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon red">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13,2 3,14 12,14 11,22 21,10 12,10"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['urgent']['count']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Urgent', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon purple">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M16 16s-1.5-2-4-2-4 2-4 2"/><line x1="8" y1="9" x2="10" y2="11"/><line x1="14" y1="9" x2="16" y2="11"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['frustrated']['count']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Frustrated', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon indigo">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['total']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Total Analyzed', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;">
                <div class="sai-chart-container" style="margin-bottom:0;">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="#8b5cf6"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                                <?php esc_html_e('Emotion Distribution', 'sentient-ai'); ?>
                            </h2>
                            <p id="sai-sentiment-chart-summary"></p>
                        </div>
                        <div class="sai-chart-period-selector">
                            <button type="button" class="sai-sentiment-btn <?php echo $days === 7 ? 'active' : ''; ?>" onclick="saiLoadSentimentChart(7, this)">7d</button>
                            <button type="button" class="sai-sentiment-btn <?php echo $days === 30 ? 'active' : ''; ?>" onclick="saiLoadSentimentChart(30, this)">30d</button>
                            <button type="button" class="sai-sentiment-btn <?php echo $days === 90 ? 'active' : ''; ?>" onclick="saiLoadSentimentChart(90, this)">90d</button>
                        </div>
                    </div>
                    <div class="sai-card-body" id="sai-sentiment-chart" style="min-height:200px;position:relative;display:flex;align-items:center;justify-content:center;gap:30px;">
                        <div id="sai-sentiment-tooltip" class="sai-chart-tooltip"></div>
                        <div id="sai-sentiment-chart-content">
                            <div style="text-align:center;padding:40px;color:#94a3b8;"><?php esc_html_e('Loading chart...', 'sentient-ai'); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <script>
            var saiSentimentChartNonce = '<?php echo esc_js(wp_create_nonce('sentientai_chart_nonce')); ?>';
            function saiLoadSentimentChart(days, btn) {
                document.querySelectorAll('.sai-sentiment-btn').forEach(function(b) { b.classList.remove('active'); });
                if (btn) btn.classList.add('active');
                jQuery.post(ajaxurl, {
                    action: 'sentientai_sentiment_chart_data',
                    days: days,
                    nonce: saiSentimentChartNonce
                }, function(response) {
                    if (response.success) {
                        saiRenderSentimentChart(response.data);
                    }
                });
            }
            function saiRenderSentimentChart(data) {
                var container = document.getElementById('sai-sentiment-chart-content');
                var summary = document.getElementById('sai-sentiment-chart-summary');
                if (!data || data.total === 0) {
                    container.innerHTML = '<div style="text-align:center;padding:40px;color:#94a3b8;">No sentiment data found.</div>';
                    summary.textContent = '';
                    return;
                }
                summary.textContent = data.total + ' total analyzed';

                var emotions = [
                    { key: 'happy', label: 'Happy', color: '#10b981', icon: '😊' },
                    { key: 'neutral', label: 'Neutral', color: '#94a3b8', icon: '😐' },
                    { key: 'frustrated', label: 'Frustrated', color: '#ef4444', icon: '😤' },
                    { key: 'confused', label: 'Confused', color: '#f59e0b', icon: '😕' },
                    { key: 'urgent', label: 'Urgent', color: '#8b5cf6', icon: '🚨' }
                ];

                var cx = 90, cy = 90, r = 65, sw = 28;
                var circ = 2 * Math.PI * r;
                var svg = '<svg viewBox="0 0 180 180" width="180" height="180" xmlns="http://www.w3.org/2000/svg">';
                svg += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="#f1f5f9" stroke-width="' + sw + '"/>';

                var offset = 0;
                emotions.forEach(function(e) {
                    if (data.distribution[e.key] > 0) {
                        var pct = (data.distribution[e.key] / data.total) * 100;
                        var dash = (pct / 100) * circ;
                        svg += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="' + e.color + '" stroke-width="' + sw + '" stroke-dasharray="' + dash + ' ' + circ + '" transform="rotate(' + (offset * 3.6 - 90) + ' ' + cx + ' ' + cy + ')" style="transition:stroke-dasharray 0.5s;cursor:pointer;filter:drop-shadow(0 2px 4px rgba(0,0,0,0.1))" onmouseover="saiShowSentimentTooltip(event,\'' + e.icon + ' ' + e.label + '\',\'' + data.distribution[e.key] + '\',\'' + pct.toFixed(1) + '%\')" onmouseout="saiHideSentimentTooltip()"/>';
                        offset += pct;
                    }
                });

                svg += '<text x="' + cx + '" y="' + (cy - 5) + '" text-anchor="middle" font-size="16" font-weight="700" fill="#1e293b">' + data.total + '</text>';
                svg += '<text x="' + cx + '" y="' + (cy + 10) + '" text-anchor="middle" font-size="10" fill="#64748b">total</text>';
                svg += '</svg>';

                var legend = '<div style="display:flex;flex-direction:column;gap:10px;min-width:160px;">';
                emotions.forEach(function(e) {
                    if (data.distribution[e.key] > 0) {
                        var pct = ((data.distribution[e.key] / data.total) * 100).toFixed(1);
                        legend += '<div style="display:flex;align-items:center;gap:8px;">';
                        legend += '<span style="font-size:14px;">' + e.icon + '</span>';
                        legend += '<span style="font-size:13px;font-weight:600;color:#1e293b;min-width:80px;">' + e.label + '</span>';
                        legend += '<span style="font-size:12px;color:' + e.color + ';font-weight:700;">' + pct + '%</span>';
                        legend += '<span style="font-size:11px;color:#64748b;">(' + data.distribution[e.key] + ')</span>';
                        legend += '</div>';
                    }
                });
                legend += '</div>';

                container.innerHTML = svg + legend;
            }
            function saiShowSentimentTooltip(evt, label, count, pct) {
                var tooltip = document.getElementById('sai-sentiment-tooltip');
                var chartContainer = document.getElementById('sai-sentiment-chart');
                var containerRect = chartContainer.getBoundingClientRect();
                tooltip.innerHTML = '<strong>' + label + '</strong><br/>' + count + ' (' + pct + ')';
                tooltip.style.display = 'block';
                tooltip.style.left = (evt.clientX - containerRect.left + 15) + 'px';
                tooltip.style.top = (evt.clientY - containerRect.top - 50) + 'px';
            }
            function saiHideSentimentTooltip() {
                document.getElementById('sai-sentiment-tooltip').style.display = 'none';
            }
            jQuery(function() { saiLoadSentimentChart(<?php echo esc_js($days); ?>, document.querySelector('.sai-sentiment-btn.active')); });
            </script>

            <div class="sai-chart-container" style="margin-bottom:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#6366f1" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                            <?php esc_html_e('Sentiment Over Time', 'sentient-ai'); ?>
                        </h2>
                        <p id="sai-sentiment-timeline-summary"></p>
                    </div>
                        <div class="sai-chart-period-selector">
                            <button type="button" class="sai-sentiment-timeline-btn <?php echo $days === 7 ? 'active' : ''; ?>" onclick="saiLoadSentimentTimeline(7, this)">7d</button>
                            <button type="button" class="sai-sentiment-timeline-btn <?php echo $days === 30 ? 'active' : ''; ?>" onclick="saiLoadSentimentTimeline(30, this)">30d</button>
                            <button type="button" class="sai-sentiment-timeline-btn <?php echo $days === 90 ? 'active' : ''; ?>" onclick="saiLoadSentimentTimeline(90, this)">90d</button>
                        </div>
                </div>
                <div class="sai-card-body" id="sai-sentiment-timeline-chart" style="min-height:200px;position:relative;">
                    <div id="sai-sentiment-timeline-tooltip" class="sai-chart-tooltip"></div>
                    <div id="sai-sentiment-timeline-svg">
                        <div style="text-align:center;padding:40px;color:#94a3b8;"><?php esc_html_e('Loading chart...', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <script>
            function saiLoadSentimentTimeline(days, btn) {
                document.querySelectorAll('.sai-sentiment-timeline-btn').forEach(function(b) { b.classList.remove('active'); });
                if (btn) btn.classList.add('active');
                jQuery.post(ajaxurl, {
                    action: 'sentientai_sentiment_timeline_data',
                    days: days,
                    nonce: saiSentimentChartNonce
                }, function(response) {
                    if (response.success) {
                        saiRenderSentimentTimeline(response.data.data, response.data.totals);
                    }
                });
            }
            function saiRenderSentimentTimeline(data, totals) {
                var container = document.getElementById('sai-sentiment-timeline-svg');
                var summary = document.getElementById('sai-sentiment-timeline-summary');
                if (!data || data.length === 0) {
                    container.innerHTML = '<div style="text-align:center;padding:40px;color:#94a3b8;">No sentiment data found for this period.</div>';
                    summary.textContent = '';
                    return;
                }

                var emotions = [
                    { key: 'happy', label: 'Happy', color: '#10b981', icon: '😊' },
                    { key: 'neutral', label: 'Neutral', color: '#94a3b8', icon: '😐' },
                    { key: 'frustrated', label: 'Frustrated', color: '#ef4444', icon: '😤' },
                    { key: 'confused', label: 'Confused', color: '#f59e0b', icon: '😕' },
                    { key: 'urgent', label: 'Urgent', color: '#8b5cf6', icon: '🚨' }
                ];

                var totalCount = 0;
                emotions.forEach(function(e) { totalCount += (totals[e.key] || 0); });
                summary.textContent = totalCount + ' total emotions tracked';

                var W = 700, H = 260, pad = 40, padB = 50, padT = 10;
                var maxVal = 0;
                data.forEach(function(d) {
                    emotions.forEach(function(e) { if (d[e.key] > maxVal) maxVal = d[e.key]; });
                });
                if (maxVal === 0) maxVal = 1;
                var chartW = W - pad * 2;
                var chartH = H - padB - padT;
                var step = chartW / Math.max(data.length - 1, 1);

                var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" style="width:100%;height:auto;" xmlns="http://www.w3.org/2000/svg">';

                for (var i = 0; i <= 4; i++) {
                    var y = padT + (chartH / 4) * i;
                    var val = Math.round(maxVal - (maxVal / 4) * i);
                    svg += '<line x1="' + pad + '" y1="' + y + '" x2="' + (W - pad) + '" y2="' + y + '" stroke="#e2e8f0" stroke-width="1"/>';
                    svg += '<text x="' + (pad - 8) + '" y="' + (y + 4) + '" text-anchor="end" font-size="10" fill="#94a3b8">' + val + '</text>';
                }

                var labelStep = Math.max(1, Math.floor(data.length / 7));
                data.forEach(function(d, i) {
                    var x = pad + i * step;
                    if (i % labelStep === 0 || i === data.length - 1) {
                        var label = d.date.substring(5);
                        svg += '<text x="' + x + '" y="' + (H - 8) + '" text-anchor="middle" font-size="9" fill="#94a3b8">' + label + '</text>';
                    }
                });

                emotions.forEach(function(e) {
                    var linePath = '';
                    data.forEach(function(d, i) {
                        var x = pad + i * step;
                        var y = padT + chartH - (d[e.key] / maxVal) * chartH;
                        linePath += (i === 0 ? 'M' : ' L') + x + ',' + y;
                    });
                    svg += '<path d="' + linePath + '" fill="none" stroke="' + e.color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';
                    data.forEach(function(d, i) {
                        if (d[e.key] > 0) {
                            var x = pad + i * step;
                            var y = padT + chartH - (d[e.key] / maxVal) * chartH;
                            svg += '<circle cx="' + x + '" cy="' + y + '" r="3" fill="' + e.color + '" stroke="#fff" stroke-width="1.5" class="sai-sentiment-tl-dot" data-index="' + i + '" data-emotion="' + e.key + '"/>';
                        }
                    });
                });

                svg += '</svg>';

                var legend = '<div style="display:flex;flex-wrap:wrap;gap:16px;justify-content:center;margin-top:12px;">';
                emotions.forEach(function(e) {
                    legend += '<div style="display:flex;align-items:center;gap:6px;">';
                    legend += '<span style="font-size:14px;">' + e.icon + '</span>';
                    legend += '<span style="width:12px;height:12px;border-radius:50%;background:' + e.color + ';display:inline-block;"></span>';
                    legend += '<span style="font-size:12px;font-weight:600;color:#1e293b;">' + e.label + '</span>';
                    legend += '<span style="font-size:11px;color:#64748b;">(' + (totals[e.key] || 0) + ')</span>';
                    legend += '</div>';
                });
                legend += '</div>';

                container.innerHTML = svg + legend;

                var dots = container.querySelectorAll('.sai-sentiment-tl-dot');
                var tooltip = document.getElementById('sai-sentiment-timeline-tooltip');
                var containerRect = document.getElementById('sai-sentiment-timeline-chart').getBoundingClientRect();
                dots.forEach(function(dot) {
                    dot.addEventListener('mouseenter', function(e) {
                        var idx = parseInt(this.getAttribute('data-index'));
                        var emo = this.getAttribute('data-emotion');
                        var d = data[idx];
                        var label = emo;
                        emotions.forEach(function(x) { if (x.key === emo) label = x.label; });
                        tooltip.innerHTML = '<strong>' + d.date + '</strong><br/>' + label + ': ' + d[emo];
                        tooltip.style.display = 'block';
                        tooltip.style.left = (e.clientX - containerRect.left + 15) + 'px';
                        tooltip.style.top = (e.clientY - containerRect.top - 50) + 'px';
                    });
                    dot.addEventListener('mouseleave', function() {
                        tooltip.style.display = 'none';
                    });
                });
            }
            jQuery(function() { saiLoadSentimentTimeline(<?php echo esc_js($days); ?>, document.querySelector('.sai-sentiment-timeline-btn.active')); });
            </script>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M15.5 11H14V7H10V11H8.5L12 14.5 15.5 11Z"/></svg>
                            <?php esc_html_e('Frustrated User Queries', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('These users showed frustration — review and consider creating FAQs', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-table-wrap">
                    <table class="sai-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Time', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Query', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Sentiment Score', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Actions', 'sentient-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($frustrated)): ?>
                                <tr>
                                    <td colspan="4">
                                        <div class="sai-empty">
                                            <svg width="48" height="48" viewBox="0 0 24 24" fill="currentColor"><path d="M16.59 7.58L10 14.17L7.41 11.59L6 13L10 17L18 9L16.59 7.58Z"/></svg>
                                            <h3><?php esc_html_e('No frustrated queries', 'sentient-ai'); ?></h3>
                                            <p><?php esc_html_e('No users showed frustration in this period. Great!', 'sentient-ai'); ?></p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($frustrated as $query): ?>
                                    <tr>
                                        <td><?php echo esc_html(gmdate('M j, Y g:i A', strtotime($query->created_at))); ?></td>
                                        <td><strong><?php echo esc_html($query->query); ?></strong></td>
                                        <td>
                                            <span class="sai-badge red"><?php echo esc_html(round($query->sentiment_score * 100) . '%'); ?></span>
                                        </td>
                                        <td>
                                            <?php
                                            $temp_id = wp_generate_password(12, false);
                                            set_transient('sentient_ai_faq_' . $temp_id, [
                                                'query' => $query->query,
                                                'response' => $query->response
                                            ], HOUR_IN_SECONDS);
                                            $create_faq_url = admin_url('post-new.php?post_type=sentient_ai_faq&faq_temp=' . $temp_id);
                                            ?>
                                            <a href="<?php echo esc_url($create_faq_url); ?>" class="sai-btn sai-btn-primary" style="font-size:12px;padding:5px 12px;">
                                                <?php esc_html_e('Create FAQ', 'sentient-ai'); ?>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render the learning dashboard page
     */
    public static function render_learning_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        // Handle batch FAQ generation
        if (isset($_POST['sentient_ai_batch_generate_faqs'])) {
            if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(\wp_unslash($_POST['_wpnonce'])), 'sentient_ai_learning_action')) {
                wp_die(esc_html__('Security check failed.', 'sentient-ai'));
            }
            $results = Auto_FAQ::batch_generate(false);
            echo '<div class="notice notice-success"><p>';
            printf(
                esc_html__('Generated %d FAQ drafts from %d eligible topics.', 'sentient-ai'),
                absint($results['created']),
                absint($results['total'])
            );
            echo '</p></div>';
        }

        $days = isset($_GET['days']) ? max(7, intval($_GET['days'])) : 30;
        $stats = Memory_Handler::get_stats($days);
        $topics = Topic_Clusterer::get_topic_distribution($days);
        $trending = Topic_Clusterer::get_trending_topics(7);
        $candidates = Auto_FAQ::get_candidates();
        $low_quality = Memory_Handler::get_low_quality(10);
        $auto_faq_stats = Auto_FAQ::get_stats();

        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c0 1.66 2.69 3 6 3s6-1.34 6-3v-5"/></svg>
                        <?php esc_html_e('Learning Dashboard', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('See what your AI has learned and how it improves', 'sentient-ai'); ?></p>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-body">
                    <div class="sai-flex sai-flex-center sai-gap-lg sai-flex-wrap">
                        <label class="sai-label" style="margin-bottom:0;"><?php esc_html_e('Time Range', 'sentient-ai'); ?></label>
                        <div style="display:flex;gap:8px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=learning&days=7')); ?>" class="sai-btn <?php echo $days === 7 ? 'sai-btn-primary' : 'sai-btn-outline'; ?>">7 <?php esc_html_e('days', 'sentient-ai'); ?></a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=learning&days=30')); ?>" class="sai-btn <?php echo $days === 30 ? 'sai-btn-primary' : 'sai-btn-outline'; ?>">30 <?php esc_html_e('days', 'sentient-ai'); ?></a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=learning&days=90')); ?>" class="sai-btn <?php echo $days === 90 ? 'sai-btn-primary' : 'sai-btn-outline'; ?>">90 <?php esc_html_e('days', 'sentient-ai'); ?></a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="sai-stats">
                <div class="sai-stat">
                    <div class="sai-stat-icon indigo">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($stats['total_interactions'])); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Total Interactions', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($stats['unique_queries'])); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Unique Queries', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon blue">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 9V5a3 3 0 00-3-3l-4 9v11h11.28a2 2 0 002-1.7l1.38-9a2 2 0 00-2-2.3zM7 22H4a2 2 0 01-2-2v-7a2 2 0 012-2h3"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['thumbs_up']); ?> / <?php echo esc_html($stats['thumbs_down']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Thumbs Up / Down', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon amber">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['low_quality_count']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Low Quality', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <div class="sai-chart-container" style="margin-bottom:20px;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#6366f1"><path d="M9 17H7V10H9V17M13 17H11V7H13V17M17 17H15V13H17V17M19.5 19.1H4.5V5H19.5V19.1Z"/></svg>
                            <?php esc_html_e('Topic Frequency', 'sentient-ai'); ?>
                        </h2>
                        <p id="sai-topic-frequency-summary"></p>
                    </div>
                    <div class="sai-chart-period-selector">
                        <button type="button" class="sai-topic-frequency-btn <?php echo $days === 7 ? 'active' : ''; ?>" onclick="saiLoadTopicFrequencyChart(7, this)">7d</button>
                        <button type="button" class="sai-topic-frequency-btn <?php echo $days === 30 ? 'active' : ''; ?>" onclick="saiLoadTopicFrequencyChart(30, this)">30d</button>
                        <button type="button" class="sai-topic-frequency-btn <?php echo $days === 90 ? 'active' : ''; ?>" onclick="saiLoadTopicFrequencyChart(90, this)">90d</button>
                    </div>
                </div>
                <div class="sai-card-body" id="sai-topic-frequency-chart" style="min-height:200px;position:relative;">
                    <div id="sai-topic-frequency-tooltip" class="sai-chart-tooltip"></div>
                    <div id="sai-topic-frequency-svg">
                        <div style="text-align:center;padding:40px;color:#94a3b8;"><?php esc_html_e('Loading chart...', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <script>
            var saiTopicFrequencyNonce = '<?php echo esc_js(wp_create_nonce('sentientai_chart_nonce')); ?>';
            function saiLoadTopicFrequencyChart(days, btn) {
                document.querySelectorAll('.sai-topic-frequency-btn').forEach(function(b) { b.classList.remove('active'); });
                if (btn) btn.classList.add('active');
                jQuery.post(ajaxurl, {
                    action: 'sentientai_topic_frequency_data',
                    days: days,
                    nonce: saiTopicFrequencyNonce
                }, function(response) {
                    if (response.success) {
                        saiRenderTopicFrequencyChart(response.data.data);
                    }
                });
            }
            function saiRenderTopicFrequencyChart(data) {
                var container = document.getElementById('sai-topic-frequency-svg');
                var summary = document.getElementById('sai-topic-frequency-summary');
                if (!data || data.length === 0) {
                    container.innerHTML = '<div style="text-align:center;padding:40px;color:#94a3b8;">No topic data found for this period.</div>';
                    summary.textContent = '';
                    return;
                }

                var total = 0;
                data.forEach(function(d) { total += d.count; });
                summary.textContent = data.length + ' topics | ' + total + ' total interactions';

                var maxCount = Math.max.apply(null, data.map(function(d) { return d.count; }));
                var barHeight = 28;
                var labelWidth = 180;
                var valueWidth = 40;
                var barAreaWidth = 500;

                var colors = ['#6366f1', '#6f63f2', '#7c61f3', '#885ff4', '#955ef5', '#a25cf6', '#af5bf7', '#bc59f8', '#c957fa', '#d656fb',
                              '#e054fc', '#e46dfd', '#e986fd', '#ed9ffe', '#f1b7fe', '#f5d0fe', '#f8e0fe', '#fbeafe', '#fdf2ff', '#fef9ff'];

                var svg = '<svg viewBox="0 0 ' + (labelWidth + barAreaWidth + valueWidth + 10) + ' ' + (data.length * (barHeight + 8) + 20) + '" style="width:100%;height:auto;" xmlns="http://www.w3.org/2000/svg">';

                data.forEach(function(d, i) {
                    var y = i * (barHeight + 8) + 10;
                    var barWidth = Math.max((d.count / maxCount) * barAreaWidth, 4);
                    var topic = d.topic.length > 24 ? d.topic.substring(0, 24) + '...' : d.topic;

                    svg += '<text x="' + (labelWidth - 8) + '" y="' + (y + barHeight / 2 + 4) + '" text-anchor="end" font-size="11" fill="#475569">' + topic + '</text>';

                    svg += '<rect x="' + labelWidth + '" y="' + y + '" width="' + barWidth + '" height="' + barHeight + '" rx="4" fill="' + colors[i % colors.length] + '" style="cursor:pointer" class="sai-topic-frequency-bar" data-index="' + i + '"/>';

                    svg += '<text x="' + (labelWidth + barWidth + 8) + '" y="' + (y + barHeight / 2 + 4) + '" font-size="11" font-weight="600" fill="#64748b">' + d.count + '</text>';
                });

                svg += '</svg>';

                container.innerHTML = svg;

                var bars = container.querySelectorAll('.sai-topic-frequency-bar');
                var tooltip = document.getElementById('sai-topic-frequency-tooltip');
                var containerRect = document.getElementById('sai-topic-frequency-chart').getBoundingClientRect();
                bars.forEach(function(bar) {
                    bar.addEventListener('mouseenter', function(e) {
                        var idx = parseInt(this.getAttribute('data-index'));
                        var d = data[idx];
                        tooltip.innerHTML = '<strong>' + d.topic + '</strong>' + d.count + ' interactions<br/>Satisfaction: ' + d.avg_sat + '%';
                        tooltip.style.display = 'block';
                        tooltip.style.left = (e.clientX - containerRect.left + 15) + 'px';
                        tooltip.style.top = (e.clientY - containerRect.top - 50) + 'px';
                    });
                    bar.addEventListener('mouseleave', function() {
                        tooltip.style.display = 'none';
                    });
                });
            }
            jQuery(function() { saiLoadTopicFrequencyChart(<?php echo esc_js($days); ?>, document.querySelector('.sai-topic-frequency-btn.active')); });
            </script>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M16 6L18.29 8.29L13.41 13.17L9.41 9.17L2 16.59L3.41 18L9.41 12L13.41 16L20.71 8.71L23 11V6H16Z"/></svg>
                            <?php esc_html_e('Trending Topics (7d)', 'sentient-ai'); ?>
                        </h2>
                    </div>
                </div>
                <div class="sai-table-wrap">
                    <table class="sai-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Topic', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Growth', 'sentient-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($trending)): ?>
                                <tr><td colspan="2" style="text-align:center;color:#94a3b8;padding:24px;"><?php esc_html_e('No trending topics yet.', 'sentient-ai'); ?></td></tr>
                            <?php else: ?>
                                <?php foreach ($trending as $t): ?>
                                    <tr>
                                        <td><strong><?php echo esc_html($t['topic']); ?></strong></td>
                                        <td><span class="sai-badge green">+<?php echo esc_html($t['growth']); ?>%</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="sai-card" style="border-left:4px solid #8b5cf6;">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20M15.5 11H14V7H10V11H8.5L12 14.5 15.5 11Z"/></svg>
                            <?php esc_html_e('Auto-FAQ Suggestions', 'sentient-ai'); ?>
                        </h2>
                        <p><?php printf(esc_html__('Topics asked %d+ times with good responses — ready for FAQ creation', 'sentient-ai'), absint(Auto_FAQ::MIN_ASK_COUNT)); ?></p>
                    </div>
                </div>
                <div class="sai-card-body">
                    <?php if (empty($candidates)): ?>
                        <div class="sai-empty" style="padding:30px;">
                            <svg width="48" height="48" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20M15.5 11H14V7H10V11H8.5L12 14.5 15.5 11Z"/></svg>
                            <p><?php esc_html_e('No FAQ candidates yet. As users ask questions, the AI will identify patterns and suggest FAQs.', 'sentient-ai'); ?></p>
                        </div>
                    <?php else: ?>
                        <div style="margin-bottom:16px;">
                            <strong><?php echo esc_html(count($candidates)); ?> <?php esc_html_e('topics ready for FAQ creation:', 'sentient-ai'); ?></strong>
                        </div>
                        <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:20px;">
                            <?php foreach ($candidates as $c): ?>
                                <div style="display:flex;justify-content:space-between;align-items:center;padding:10px 14px;background:#f8fafc;border-radius:8px;">
                                    <strong><?php echo esc_html($c->topic_name); ?></strong>
                                    <span class="sai-badge blue"><?php printf(esc_html__('asked %d times', 'sentient-ai'), absint($c->query_count)); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <form method="post">
                            <?php wp_nonce_field('sentient_ai_learning_action'); ?>
                            <button type="submit" name="sentient_ai_batch_generate_faqs" class="sai-btn sai-btn-success">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.9 22 6 22H18C19.1 22 20 21.1 20 20V8L14 2M18 20H6V4H13V9H18V20Z"/></svg>
                                <?php esc_html_e('Generate FAQ Drafts', 'sentient-ai'); ?>
                            </button>
                            <span style="margin-left:12px;color:#94a3b8;font-size:13px;"><?php esc_html_e('Creates draft posts for review before publishing', 'sentient-ai'); ?></span>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M15.5 11H14V7H10V11H8.5L12 14.5 15.5 11Z"/></svg>
                            <?php esc_html_e('Low Quality Answers', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('Queries with thumbs down or multiple follow-ups — needs improvement', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-table-wrap">
                    <table class="sai-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Query', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Topic', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Feedback', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Actions', 'sentient-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($low_quality)): ?>
                                <tr><td colspan="4" style="text-align:center;color:#94a3b8;padding:24px;"><?php esc_html_e('No low quality answers found. Great job!', 'sentient-ai'); ?></td></tr>
                            <?php else: ?>
                                <?php foreach ($low_quality as $q): ?>
                                    <tr>
                                        <td><strong><?php echo esc_html(wp_trim_words($q->query_text, 10, '...')); ?></strong></td>
                                        <td><?php echo esc_html($q->topic ?: '-'); ?></td>
                                        <td>
                                            <div class="sai-flex sai-flex-center sai-gap-sm">
                                                <?php if ($q->thumbs_down > 0): ?>
                                                    <span class="sai-badge red"><?php echo esc_html($q->thumbs_down); ?> down</span>
                                                <?php endif; ?>
                                                <?php if ($q->follow_up_count >= 3): ?>
                                                    <span class="sai-badge amber"><?php echo esc_html($q->follow_up_count); ?> follow-ups</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php
                                            $temp_id = wp_generate_password(12, false);
                                            set_transient('sentient_ai_faq_' . $temp_id, [
                                                'query' => $q->query_text,
                                                'response' => $q->response_text
                                            ], HOUR_IN_SECONDS);
                                            $create_faq_url = admin_url('post-new.php?post_type=sentient_ai_faq&faq_temp=' . $temp_id);
                                            ?>
                                            <a href="<?php echo esc_url($create_faq_url); ?>" class="sai-btn sai-btn-primary" style="font-size:12px;padding:5px 12px;">
                                                <?php esc_html_e('Improve', 'sentient-ai'); ?>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render the autopilot activity log page
     */
    public static function render_autopilot_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        $stats = Autopilot_Agent::get_stats();
        $activity = Autopilot_Agent::get_activity_log(50);
        $actions = Autopilot_Agent::get_available_actions();

        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4"/><line x1="8" y1="16" x2="8" y2="16"/><line x1="16" y1="16" x2="16" y2="16"/></svg>
                        <?php esc_html_e('WordPress Autopilot', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('AI agent that manages your WordPress site', 'sentient-ai'); ?></p>
                </div>
            </div>

            <div class="sai-stats">
                <div class="sai-stat">
                    <div class="sai-stat-icon indigo">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13,2 3,14 12,14 11,22 21,10 12,10"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['total_actions']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Total Actions', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['today_actions']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Today', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon blue">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4,17 10,11 4,5"/><line x1="12" y1="19" x2="20" y2="19"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(count($actions)); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Available Commands', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20"/></svg>
                            <?php esc_html_e('Available Commands', 'sentient-ai'); ?>
                        </h2>
                        <p><?php esc_html_e('Type these in the chatbot to perform actions', 'sentient-ai'); ?></p>
                    </div>
                </div>
                <div class="sai-table-wrap">
                    <table class="sai-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Command', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Description', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Requires Approval', 'sentient-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($actions as $action): ?>
                                <tr>
                                    <td><code style="background:#f1f5f9;padding:2px 8px;border-radius:4px;font-size:13px;"><?php echo esc_html($action['action']); ?></code></td>
                                    <td><?php echo esc_html($action['description']); ?></td>
                                    <td>
                                        <?php if ($action['requires_approval']): ?>
                                            <span class="sai-badge amber">Yes</span>
                                        <?php else: ?>
                                            <span class="sai-badge green">No</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20"/></svg>
                            <?php esc_html_e('Recent Activity', 'sentient-ai'); ?>
                        </h2>
                    </div>
                </div>
                <div class="sai-table-wrap">
                    <table class="sai-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Time', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Action', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('Query', 'sentient-ai'); ?></th>
                                <th><?php esc_html_e('User', 'sentient-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($activity)): ?>
                                <tr>
                                    <td colspan="4">
                                        <div class="sai-empty">
                                            <svg width="48" height="48" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20"/></svg>
                                            <h3><?php esc_html_e('No autopilot activity yet', 'sentient-ai'); ?></h3>
                                            <p><?php esc_html_e('Actions will appear here when admins use Autopilot commands in the chatbot.', 'sentient-ai'); ?></p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($activity as $log): ?>
                                    <tr>
                                        <td><?php echo esc_html(gmdate('M j, Y g:i A', strtotime($log->created_at))); ?></td>
                                        <td><code style="background:#f1f5f9;padding:2px 8px;border-radius:4px;font-size:13px;"><?php echo esc_html($log->action); ?></code></td>
                                        <td><?php echo esc_html(wp_trim_words($log->query, 8, '...')); ?></td>
                                        <td><?php echo esc_html($log->user_name ?: 'System'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render the Sentient Insights page
     */
    public static function render_insights_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        $days = isset($_GET['days']) ? max(7, intval($_GET['days'])) : 30;
        $insights = Sentient_Insights::get_insights($days);
        $stats = Sentient_Insights::get_stats($days);

        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M12 2a7 7 0 00-4 12.7V17h8v-2.3A7 7 0 0012 2z"/></svg>
                        <?php esc_html_e('Sentient Insights', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Actionable recommendations to improve your chatbot', 'sentient-ai'); ?></p>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-body">
                    <div class="sai-flex sai-flex-center sai-gap-lg sai-flex-wrap">
                        <label class="sai-label" style="margin-bottom:0;"><?php esc_html_e('Time Range', 'sentient-ai'); ?></label>
                        <div style="display:flex;gap:8px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=insights&days=7')); ?>" class="sai-btn <?php echo $days === 7 ? 'sai-btn-primary' : 'sai-btn-outline'; ?>">7 <?php esc_html_e('days', 'sentient-ai'); ?></a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=insights&days=30')); ?>" class="sai-btn <?php echo $days === 30 ? 'sai-btn-primary' : 'sai-btn-outline'; ?>">30 <?php esc_html_e('days', 'sentient-ai'); ?></a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=sentientai-analytics&sub_tab=insights&days=90')); ?>" class="sai-btn <?php echo $days === 90 ? 'sai-btn-primary' : 'sai-btn-outline'; ?>">90 <?php esc_html_e('days', 'sentient-ai'); ?></a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="sai-stats">
                <div class="sai-stat">
                    <div class="sai-stat-icon blue">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.21 15.89A10 10 0 118 2.83"/><path d="M22 12A10 10 0 0012 2v10z"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['total']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Total Insights', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon red">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2c1.5 3.5 4 5.5 4 9a4 4 0 11-8 0c0-3.5 2.5-5.5 4-9z"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['high']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('High Priority', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon amber">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12,6 12,12 16,14"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['medium']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Medium Priority', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22,4 12,14.01 9,11.01"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html($stats['low']); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Low Priority', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>

            <?php if (empty($insights)): ?>
                <div class="sai-card">
                    <div class="sai-card-body">
                        <div class="sai-empty">
                            <svg width="48" height="48" viewBox="0 0 24 24" fill="currentColor"><path d="M9 17H7V10H9V17M13 17H11V7H13V17M17 17H15V13H17V17M19.5 19.1H4.5V5H19.5V19.1Z"/></svg>
                            <h3><?php esc_html_e('No insights available', 'sentient-ai'); ?></h3>
                            <p><?php esc_html_e('Start using the chatbot to generate insights and recommendations.', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($insights as $insight): ?>
                    <?php
                    $priority_map = [
                        'high'   => ['red', '#ef4444', 'rgba(239,68,68,.08)'],
                        'medium' => ['amber', '#f59e0b', 'rgba(245,158,11,.08)'],
                        'low'    => ['green', '#10b981', 'rgba(16,185,129,.08)'],
                    ];
                    [$badge_cls, $color, $bg] = $priority_map[$insight['priority']];
                    ?>
                    <div class="sai-card" style="border-left:4px solid <?php echo esc_attr($color); ?>;">
                        <div class="sai-card-body">
                            <div style="display:flex;align-items:flex-start;gap:16px;">
                                <div style="flex:1;">
                                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:10px;">
                                        <span class="sai-badge <?php echo esc_attr($badge_cls); ?>"><?php echo esc_html($insight['priority']); ?></span>
                                        <span style="color:#94a3b8;font-size:13px;"><?php echo esc_html($insight['type']); ?></span>
                                    </div>
                                    <h3 style="margin:0 0 8px;font-size:16px;color:#1e293b;"><?php echo esc_html($insight['title']); ?></h3>
                                    <p style="margin:0 0 12px;color:#64748b;line-height:1.6;"><?php echo esc_html($insight['description']); ?></p>
                                    <div style="background:<?php echo esc_attr($bg); ?>;padding:12px 16px;border-radius:8px;font-size:14px;color:#334155;">
                                        <strong style="color:<?php echo esc_attr($color); ?>;">Action:</strong> <?php echo esc_html($insight['action']); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
    }
}
