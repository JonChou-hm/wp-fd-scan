<?php
if (!defined('ABSPATH')) {
    exit;
}

class DominoPilot_AI_Settings
{
    public static function init()
    {
        add_action('admin_menu', array(__CLASS__, 'add_admin_menu'));
        add_action('admin_init', array(__CLASS__, 'register_settings'));
        add_action('admin_notices', array(__CLASS__, 'display_notices'));
    }

    public static function add_admin_menu()
    {
        add_menu_page(
            __('DominoPilot – Live Chat Assistant', 'dominopilot-ai'),
            __('DominoPilot', 'dominopilot-ai'),
            'manage_options',
            'dominopilot-ai',
            array(__CLASS__, 'render_admin_page'),
            'dashicons-format-chat',
            6
        );
    }

    public static function register_settings()
    {
        register_setting(DOMINOPILOT_AI_OPTION_GROUP, DOMINOPILOT_AI_OPTION_NAME, array(__CLASS__, 'sanitize_settings'));

        add_settings_section(
            'domino_pilot_chat_section',
            __('Live Chat Assistant Configuration', 'dominopilot-ai'),
            '__return_false',
            'dominopilot-ai-settings'
        );

        add_settings_field('chat_title', __('Chat Window Title', 'dominopilot-ai'), array(__CLASS__, 'render_field_chat_title'), 'dominopilot-ai-settings', 'domino_pilot_chat_section');
        add_settings_field('chat_welcome_message', __('Welcome Message', 'dominopilot-ai'), array(__CLASS__, 'render_field_chat_welcome_message'), 'dominopilot-ai-settings', 'domino_pilot_chat_section');
        add_settings_field('chat_thinking_text', __('"AI is thinking..." Text', 'dominopilot-ai'), array(__CLASS__, 'render_field_chat_thinking_text'), 'dominopilot-ai-settings', 'domino_pilot_chat_section');
        add_settings_field('chat_assistant_name', __('AI Assistant Name', 'dominopilot-ai'), array(__CLASS__, 'render_field_chat_assistant_name'), 'dominopilot-ai-settings', 'domino_pilot_chat_section');
        add_settings_field('chat_assistant_avatar', __('AI Assistant Avatar URL', 'dominopilot-ai'), array(__CLASS__, 'render_field_chat_assistant_avatar'), 'dominopilot-ai-settings', 'domino_pilot_chat_section');
        add_settings_field('chat_theme_color', __('Theme Color', 'dominopilot-ai'), array(__CLASS__, 'render_field_chat_theme_color'), 'dominopilot-ai-settings', 'domino_pilot_chat_section');
        add_settings_field('enable_chat', __('Enable Live Chat', 'dominopilot-ai'), array(__CLASS__, 'render_field_enable_chat'), 'dominopilot-ai-settings', 'domino_pilot_chat_section');
        add_settings_field('chat_prompt', __('Chat System Prompt', 'dominopilot-ai'), array(__CLASS__, 'render_field_chat_prompt'), 'dominopilot-ai-settings', 'domino_pilot_chat_section');
        add_settings_field('chat_knowledgebase', __('Knowledgebase / FAQ', 'dominopilot-ai'), array(__CLASS__, 'render_field_chat_knowledgebase'), 'dominopilot-ai-settings', 'domino_pilot_chat_section');
        add_settings_field('chat_context_source', __('Data Source', 'dominopilot-ai'), array(__CLASS__, 'render_field_chat_context_source'), 'dominopilot-ai-settings', 'domino_pilot_chat_section');
    }

    public static function sanitize_settings($input)
    {
        $old_options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        if (!is_array($old_options)) $old_options = array();
        
        $sanitized = $old_options;
        $tab = isset($_POST['dp_tab_submitted']) ? sanitize_text_field($_POST['dp_tab_submitted']) : 'chat_settings';

        if ($tab === 'chat_settings') {
            $enable = isset($input['enable_chat']) ? '1' : '0';
            
            if ($enable === '1') {
                $provider = isset($old_options['chat_api_provider']) ? $old_options['chat_api_provider'] : 'gemini';
                $has_key = false;
                if ($provider === 'gemini' && !empty($old_options['chat_gemini_key'])) $has_key = true;
                if ($provider === 'openrouter' && !empty($old_options['chat_openrouter_key'])) $has_key = true;
                if ($provider === 'custom' && !empty($old_options['chat_custom_key'])) $has_key = true;
                
                if (!$has_key) {
                    $enable = '0';
                    add_settings_error('domino_pilot_messages', 'missing_api_key', __('Live Chat cannot be enabled until you provide an API Key in the AI Configuration tab.', 'dominopilot-ai'), 'error');
                }
            }

            $sanitized['enable_chat'] = $enable;
            $sanitized['chat_prompt'] = sanitize_textarea_field($input['chat_prompt']);
            $sanitized['chat_title'] = sanitize_text_field($input['chat_title']);
            $sanitized['chat_welcome_message'] = sanitize_text_field($input['chat_welcome_message']);
            $sanitized['chat_thinking_text'] = sanitize_text_field($input['chat_thinking_text']);
            $sanitized['chat_assistant_name'] = sanitize_text_field($input['chat_assistant_name']);
            $sanitized['chat_assistant_avatar'] = esc_url_raw($input['chat_assistant_avatar']);
            
            if (isset($input['chat_theme_color']) && preg_match('/^#([a-f0-9]{3}){1,2}$/i', $input['chat_theme_color'])) {
                $sanitized['chat_theme_color'] = $input['chat_theme_color'];
            } else {
                $sanitized['chat_theme_color'] = '#0073aa';
            }
            $sanitized['chat_knowledgebase'] = sanitize_textarea_field($input['chat_knowledgebase']);
            $sanitized['chat_context_source'] = isset($input['chat_context_source']) ? sanitize_text_field($input['chat_context_source']) : 'both';
        } elseif ($tab === 'ai_config') {
            $sanitized['chat_api_provider'] = isset($input['chat_api_provider']) ? sanitize_text_field($input['chat_api_provider']) : 'gemini';
            $sanitized['chat_gemini_key'] = isset($input['chat_gemini_key']) ? sanitize_text_field($input['chat_gemini_key']) : '';
            $sanitized['chat_gemini_model'] = isset($input['chat_gemini_model']) ? sanitize_text_field($input['chat_gemini_model']) : 'gemini-3-flash-preview';
            $sanitized['chat_openrouter_key'] = isset($input['chat_openrouter_key']) ? sanitize_text_field($input['chat_openrouter_key']) : '';
            $sanitized['chat_openrouter_model'] = isset($input['chat_openrouter_model']) ? sanitize_text_field($input['chat_openrouter_model']) : 'nvidia/nemotron-3-ultra-550b-a55b:free';
            $sanitized['chat_custom_url'] = isset($input['chat_custom_url']) ? esc_url_raw($input['chat_custom_url']) : '';
            $sanitized['chat_custom_model'] = isset($input['chat_custom_model']) ? sanitize_text_field($input['chat_custom_model']) : '';
            $sanitized['chat_custom_key'] = isset($input['chat_custom_key']) ? sanitize_text_field($input['chat_custom_key']) : '';

            $provider = $sanitized['chat_api_provider'];
            $has_key = false;
            if ($provider === 'gemini' && !empty($sanitized['chat_gemini_key'])) $has_key = true;
            if ($provider === 'openrouter' && !empty($sanitized['chat_openrouter_key'])) $has_key = true;
            if ($provider === 'custom' && !empty($sanitized['chat_custom_key'])) $has_key = true;

            if (!$has_key && isset($sanitized['enable_chat']) && $sanitized['enable_chat'] === '1') {
                $sanitized['enable_chat'] = '0';
                add_settings_error('domino_pilot_messages', 'missing_api_key', __('Live Chat has been automatically disabled because the API Key is missing for the selected provider.', 'dominopilot-ai'), 'error');
            }
        }

        return $sanitized;
    }

    public static function render_field_enable_chat()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        $checked = isset($options['enable_chat']) ? checked($options['enable_chat'], '1', false) : '';
        echo '<label class="dp-toggle-switch">';
        echo '<input type="checkbox" name="' . esc_attr(DOMINOPILOT_AI_OPTION_NAME) . '[enable_chat]" value="1" ' . esc_attr($checked) . ' />';
        echo '<span class="dp-slider round"></span>';
        echo '</label>';
        echo '<p class="description" style="margin-top: 10px;">' . esc_html__('Show the AI Live Chat widget on the frontend website.', 'dominopilot-ai') . '</p>';
    }

    public static function render_field_chat_prompt()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        $default = "You are an AI assistant for this specific website. You MUST ONLY answer questions related to the website's content, products, or general relevant topics (e.g., e-commerce queries, product details, services offered). If a user asks about anything completely unrelated (e.g., politics, coding, history, how to tie a tie), politely decline and steer them back to our offerings.";
        $value = isset($options['chat_prompt']) && !empty($options['chat_prompt']) ? $options['chat_prompt'] : $default;
        echo '<textarea name="' . esc_attr(DOMINOPILOT_AI_OPTION_NAME) . '[chat_prompt]" rows="4" class="large-text">' . esc_textarea($value) . '</textarea>';
        echo '<p class="description">' . esc_html__('Instructions defining how the AI should behave with users.', 'dominopilot-ai') . '</p>';
    }

    public static function render_field_chat_knowledgebase()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        $value = isset($options['chat_knowledgebase']) ? $options['chat_knowledgebase'] : '';
        echo '<textarea name="' . esc_attr(DOMINOPILOT_AI_OPTION_NAME) . '[chat_knowledgebase]" rows="6" class="large-text">' . esc_textarea($value) . '</textarea>';
        echo '<p class="description">' . esc_html__('Enter company details, refund policies, FAQs, or any raw data the AI should know to answer general questions.', 'dominopilot-ai') . '</p>';
    }

    public static function render_field_chat_context_source()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        $value = isset($options['chat_context_source']) ? $options['chat_context_source'] : 'both';
        echo '<select name="' . esc_attr(DOMINOPILOT_AI_OPTION_NAME) . '[chat_context_source]">';
        echo '<option value="both" ' . selected($value, 'both', false) . '>' . esc_html__('Knowledgebase & Site Content (Posts/Products)', 'dominopilot-ai') . '</option>';
        echo '<option value="knowledgebase_only" ' . selected($value, 'knowledgebase_only', false) . '>' . esc_html__('Knowledgebase Only', 'dominopilot-ai') . '</option>';
        echo '<option value="site_content_only" ' . selected($value, 'site_content_only', false) . '>' . esc_html__('Site Content Only (Posts/Products)', 'dominopilot-ai') . '</option>';
        echo '</select>';
        echo '<p class="description">' . esc_html__('Choose where the AI should pull its answers from.', 'dominopilot-ai') . '</p>';
    }

    public static function render_field_chat_title()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        $value = isset($options['chat_title']) && !empty($options['chat_title']) ? $options['chat_title'] : 'Live Assistant';
        echo '<input type="text" name="' . esc_attr(DOMINOPILOT_AI_OPTION_NAME) . '[chat_title]" value="' . esc_attr($value) . '" class="regular-text" />';
        echo '<p class="description">' . esc_html__('The title shown at the top of the chat window.', 'dominopilot-ai') . '</p>';
    }

    public static function render_field_chat_welcome_message()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        $value = isset($options['chat_welcome_message']) && !empty($options['chat_welcome_message']) ? $options['chat_welcome_message'] : "Hello! I'm the website assistant. How can I help you today?";
        echo '<input type="text" name="' . esc_attr(DOMINOPILOT_AI_OPTION_NAME) . '[chat_welcome_message]" value="' . esc_attr($value) . '" class="large-text" />';
        echo '<p class="description">' . esc_html__('The first message the AI sends to the user.', 'dominopilot-ai') . '</p>';
    }

    public static function render_field_chat_thinking_text()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        $value = isset($options['chat_thinking_text']) && !empty($options['chat_thinking_text']) ? $options['chat_thinking_text'] : 'AI is thinking...';
        echo '<input type="text" name="' . esc_attr(DOMINOPILOT_AI_OPTION_NAME) . '[chat_thinking_text]" value="' . esc_attr($value) . '" class="regular-text" />';
        echo '<p class="description">' . esc_html__('Text shown while waiting for the AI to respond.', 'dominopilot-ai') . '</p>';
    }

    public static function render_field_chat_assistant_name()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        $value = isset($options['chat_assistant_name']) ? $options['chat_assistant_name'] : '';
        echo '<input type="text" name="' . esc_attr(DOMINOPILOT_AI_OPTION_NAME) . '[chat_assistant_name]" value="' . esc_attr($value) . '" class="regular-text" placeholder="e.g., Support Bot" />';
        echo '<p class="description">' . esc_html__('Optional name to display for the AI.', 'dominopilot-ai') . '</p>';
    }

    public static function render_field_chat_assistant_avatar()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        $value = isset($options['chat_assistant_avatar']) ? $options['chat_assistant_avatar'] : '';
        echo '<input type="text" name="' . esc_attr(DOMINOPILOT_AI_OPTION_NAME) . '[chat_assistant_avatar]" value="' . esc_url($value) . '" class="regular-text" placeholder="https://..." />';
        echo '<p class="description">' . esc_html__('URL of the avatar image to display next to AI messages.', 'dominopilot-ai') . '</p>';
    }

    public static function render_field_chat_theme_color()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        $value = isset($options['chat_theme_color']) && !empty($options['chat_theme_color']) ? $options['chat_theme_color'] : '#0073aa';
        echo '<input type="color" name="' . esc_attr(DOMINOPILOT_AI_OPTION_NAME) . '[chat_theme_color]" value="' . esc_attr($value) . '" />';
        echo '<p class="description">' . esc_html__('Primary color for the chat widget.', 'dominopilot-ai') . '</p>';
    }

    public static function display_notices()
    {
        settings_errors('domino_pilot_messages');
    }

    public static function render_admin_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $active_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'chat_settings';
        ?>
        <div class="wrap dominopilot-admin-wrap">
            <div class="dp-admin-header">
                <div class="dp-header-text">
                    <h1><?php echo esc_html__('DominoPilot AI Assistant', 'dominopilot-ai'); ?></h1>
                    <p class="subtitle"><?php echo esc_html__('Manage your intelligent assistant and connect your own AI models.', 'dominopilot-ai'); ?></p>
                </div>
                <div class="dp-version-badge">v<?php echo esc_html(DOMINOPILOT_AI_VERSION); ?></div>
            </div>

            <nav class="nav-tab-wrapper dp-nav-tabs">
                <a href="?page=dominopilot-ai&tab=chat_settings" class="nav-tab <?php echo $active_tab == 'chat_settings' ? 'nav-tab-active' : ''; ?>">
                    <span class="dashicons dashicons-format-chat"></span> <?php _e('Chat Settings', 'dominopilot-ai'); ?>
                </a>
                <a href="?page=dominopilot-ai&tab=ai_config" class="nav-tab <?php echo $active_tab == 'ai_config' ? 'nav-tab-active' : ''; ?>">
                    <span class="dashicons dashicons-networking"></span> <?php _e('AI Configuration', 'dominopilot-ai'); ?>
                </a>
            </nav>

            <div class="dp-admin-grid">
                <div class="dp-admin-main">
                    <?php if ($active_tab == 'chat_settings') : ?>
                        <form action="options.php" method="post" class="dp-settings-form">
                            <input type="hidden" name="dp_tab_submitted" value="chat_settings">
                            <div class="dp-card">
                                <div class="dp-card-header">
                                    <span class="dashicons dashicons-admin-generic"></span>
                                    <h2><?php echo esc_html__('General Chat Settings', 'dominopilot-ai'); ?></h2>
                                </div>
                                <div class="dp-card-body">
                                    <?php
                                    settings_fields(DOMINOPILOT_AI_OPTION_GROUP);
                                    do_settings_sections('dominopilot-ai-settings');
                                    ?>
                                </div>
                                <div class="dp-card-footer">
                                    <?php submit_button(__('Save Changes', 'dominopilot-ai'), 'primary large'); ?>
                                </div>
                            </div>
                        </form>
                    <?php else : 
                        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
                        $provider = isset($options['chat_api_provider']) ? $options['chat_api_provider'] : 'gemini';
                    ?>
                        <form action="options.php" method="post" class="dp-settings-form">
                            <input type="hidden" name="dp_tab_submitted" value="ai_config">
                            <?php settings_fields(DOMINOPILOT_AI_OPTION_GROUP); ?>
                            
                            <div class="dp-card">
                                <div class="dp-card-header">
                                    <span class="dashicons dashicons-networking"></span>
                                    <h2><?php echo esc_html__('AI Provider Configuration', 'dominopilot-ai'); ?></h2>
                                </div>
                                <div class="dp-card-body">
                                    <table class="form-table" role="presentation">
                                        <tbody>
                                            <tr>
                                                <th scope="row"><label><?php _e('Active Provider', 'dominopilot-ai'); ?></label></th>
                                                <td>
                                                    <select name="<?php echo esc_attr(DOMINOPILOT_AI_OPTION_NAME); ?>[chat_api_provider]" id="api_provider_select">
                                                        <option value="gemini" <?php selected($provider, 'gemini'); ?>>Google Gemini</option>
                                                        <option value="openrouter" <?php selected($provider, 'openrouter'); ?>>OpenRouter</option>
                                                        <option value="custom" <?php selected($provider, 'custom'); ?>>Custom Endpoint</option>
                                                    </select>
                                                    <p class="description"><?php _e('Select which AI service powers your live chat.', 'dominopilot-ai'); ?></p>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>

                                    <!-- Gemini Config -->
                                    <table class="form-table provider-config" id="gemini_config" role="presentation" <?php echo $provider !== 'gemini' ? 'style="display:none;"' : ''; ?>>
                                        <tbody>
                                            <tr>
                                                <th scope="row"><label><?php _e('Gemini API Key', 'dominopilot-ai'); ?></label></th>
                                                <td>
                                                    <input type="password" name="<?php echo esc_attr(DOMINOPILOT_AI_OPTION_NAME); ?>[chat_gemini_key]" value="<?php echo esc_attr(isset($options['chat_gemini_key']) ? $options['chat_gemini_key'] : ''); ?>" class="regular-text" />
                                                    <p class="description">Get a free key from <a href="https://aistudio.google.com/app/apikey" target="_blank">Google AI Studio</a>.</p>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row"><label><?php _e('Gemini Model', 'dominopilot-ai'); ?></label></th>
                                                <td>
                                                    <select name="<?php echo esc_attr(DOMINOPILOT_AI_OPTION_NAME); ?>[chat_gemini_model]">
                                                        <?php 
                                                        $gemini_model = isset($options['chat_gemini_model']) ? $options['chat_gemini_model'] : 'gemini-3-flash-preview';
                                                        $models = [
                                                            'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite',
                                                            'gemini-3-flash-preview' => 'Gemini 3 Flash',
                                                            'gemini-2.5-flash-lite' => 'Gemini 2.5 Flash-Lite'
                                                        ];
                                                        foreach ($models as $val => $label) {
                                                            echo '<option value="' . esc_attr($val) . '" ' . selected($gemini_model, $val, false) . '>' . esc_html($label) . '</option>';
                                                        }
                                                        ?>
                                                    </select>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>

                                    <!-- OpenRouter Config -->
                                    <table class="form-table provider-config" id="openrouter_config" role="presentation" <?php echo $provider !== 'openrouter' ? 'style="display:none;"' : ''; ?>>
                                        <tbody>
                                            <tr>
                                                <th scope="row"><label><?php _e('OpenRouter API Key', 'dominopilot-ai'); ?></label></th>
                                                <td>
                                                    <input type="password" name="<?php echo esc_attr(DOMINOPILOT_AI_OPTION_NAME); ?>[chat_openrouter_key]" value="<?php echo esc_attr(isset($options['chat_openrouter_key']) ? $options['chat_openrouter_key'] : ''); ?>" class="regular-text" />
                                                    <p class="description">Get your API key from <a href="https://openrouter.ai/keys" target="_blank">OpenRouter</a>.</p>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row"><label><?php _e('OpenRouter Model', 'dominopilot-ai'); ?></label></th>
                                                <td>
                                                    <select name="<?php echo esc_attr(DOMINOPILOT_AI_OPTION_NAME); ?>[chat_openrouter_model]">
                                                        <?php 
                                                        $or_model = isset($options['chat_openrouter_model']) ? $options['chat_openrouter_model'] : 'nvidia/nemotron-3-ultra-550b-a55b:free';
                                                        $models = [
                                                            'nvidia/nemotron-3-ultra-550b-a55b:free' => 'Nvidia Nemotron 3 Ultra (Free)',
                                                            'poolside/laguna-s-2.1:free' => 'Poolside Laguna S 2.1 (Free)',
                                                            'cohere/north-mini-code:free' => 'Cohere North Mini Code (Free)',
                                                            'inclusionai/ling-3.0-tiny:free' => 'InclusionAI Ling 3.0 Tiny (Free)'
                                                        ];
                                                        if (!array_key_exists($or_model, $models)) $models[$or_model] = $or_model . ' (Custom)';
                                                        foreach ($models as $val => $label) {
                                                            echo '<option value="' . esc_attr($val) . '" ' . selected($or_model, $val, false) . '>' . esc_html($label) . '</option>';
                                                        }
                                                        ?>
                                                    </select>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>

                                    <!-- Custom Config -->
                                    <table class="form-table provider-config" id="custom_config" role="presentation" <?php echo $provider !== 'custom' ? 'style="display:none;"' : ''; ?>>
                                        <tbody>
                                            <tr>
                                                <th scope="row"><label><?php _e('API Endpoint URL', 'dominopilot-ai'); ?></label></th>
                                                <td>
                                                    <input type="text" name="<?php echo esc_attr(DOMINOPILOT_AI_OPTION_NAME); ?>[chat_custom_url]" value="<?php echo esc_url(isset($options['chat_custom_url']) ? $options['chat_custom_url'] : ''); ?>" class="regular-text" placeholder="https://api.openai.com/v1/chat/completions" />
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row"><label><?php _e('API Model Name', 'dominopilot-ai'); ?></label></th>
                                                <td>
                                                    <input type="text" name="<?php echo esc_attr(DOMINOPILOT_AI_OPTION_NAME); ?>[chat_custom_model]" value="<?php echo esc_attr(isset($options['chat_custom_model']) ? $options['chat_custom_model'] : ''); ?>" class="regular-text" placeholder="gpt-4o, llama-3, etc." />
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row"><label><?php _e('API Secret Key', 'dominopilot-ai'); ?></label></th>
                                                <td>
                                                    <input type="password" name="<?php echo esc_attr(DOMINOPILOT_AI_OPTION_NAME); ?>[chat_custom_key]" value="<?php echo esc_attr(isset($options['chat_custom_key']) ? $options['chat_custom_key'] : ''); ?>" class="regular-text" />
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="dp-card-footer">
                                    <?php submit_button(__('Save Changes', 'dominopilot-ai'), 'primary large'); ?>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="dp-admin-sidebar">
                    <div class="dp-card dp-status-card">
                        <div class="dp-card-header">
                            <span class="dashicons dashicons-yes-alt"></span>
                            <h2><?php echo esc_html__('System Status', 'dominopilot-ai'); ?></h2>
                        </div>
                        <div class="dp-card-body">
                            <ul class="dp-status-list">
                                <li><strong><?php _e('API Connectivity:', 'dominopilot-ai'); ?></strong> <span class="status-online"><?php _e('Active', 'dominopilot-ai'); ?></span></li>
                                <li><strong><?php _e('Chat Component:', 'dominopilot-ai'); ?></strong> <span><?php _e('Ready', 'dominopilot-ai'); ?></span></li>
                                <li><strong><?php _e('AI Engine:', 'dominopilot-ai'); ?></strong> <span style="text-transform: capitalize;"><?php 
                                    $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
                                    echo isset($options['chat_api_provider']) ? esc_html($options['chat_api_provider']) : 'Gemini'; 
                                ?></span></li>
                            </ul>
                        </div>
                    </div>

                    <div class="dp-card dp-pro-card">
                        <div class="dp-card-header">
                            <span class="dashicons dashicons-cart"></span>
                            <h2><?php echo esc_html__('WooCommerce Sync', 'dominopilot-ai'); ?></h2>
                            <span class="badge badge-soon"><?php _e('Coming Soon', 'dominopilot-ai'); ?></span>
                        </div>
                        <div class="dp-card-body">
                            <p><?php echo esc_html__('Unlock full e-commerce intelligence. The assistant will soon be able to handle:', 'dominopilot-ai'); ?></p>
                            <ul class="dp-feature-list">
                                <li><span class="dashicons dashicons-arrow-right-alt2"></span> <?php _e('Real-time Stock Checks', 'dominopilot-ai'); ?></li>
                                <li><span class="dashicons dashicons-arrow-right-alt2"></span> <?php _e('Price Comparison & Discounts', 'dominopilot-ai'); ?></li>
                                <li><span class="dashicons dashicons-arrow-right-alt2"></span> <?php _e('Product Size & Variety Finding', 'dominopilot-ai'); ?></li>
                                <li><span class="dashicons dashicons-arrow-right-alt2"></span> <?php _e('Smart Cart Recommendations', 'dominopilot-ai'); ?></li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <style>
            .dominopilot-admin-wrap {
                margin: 20px 20px 0 0;
                max-width: 1200px;
            }
            .dp-admin-header {
                display: flex;
                justify-content: space-between;
                align-items: center;
                margin-bottom: 15px;
            }
            .dp-admin-header h1 {
                margin: 0;
                font-size: 23px;
                font-weight: 400;
            }
            .dp-admin-header p.subtitle {
                margin: 5px 0 0;
                color: #50575e;
                font-size: 14px;
            }
            .dp-version-badge {
                padding: 4px 10px;
                background: #fff;
                border: 1px solid #c3c4c7;
                border-radius: 4px;
                font-weight: 600;
                color: #50575e;
                font-size: 12px;
            }
            .dp-nav-tabs {
                margin-bottom: 20px;
                border-bottom: 1px solid #c3c4c7;
                display: flex;
                padding-top: 10px;
            }
            .dp-nav-tabs .nav-tab {
                border-bottom: none;
                margin: 0 4px -1px 0;
                display: flex;
                align-items: center;
                gap: 6px;
                padding: 8px 16px;
                font-weight: 600;
                background: #f0f0f1;
                border: 1px solid #c3c4c7;
                border-bottom: none;
                border-radius: 4px 4px 0 0;
                color: #50575e;
                transition: all 0.1s;
                text-decoration: none;
                font-size: 14px;
            }
            .dp-nav-tabs .nav-tab:hover {
                background: #fff;
                color: #2271b1;
            }
            .dp-nav-tabs .nav-tab-active {
                background: #f0f0f1;
                color: #1d2327;
                border-bottom: 1px solid #f0f0f1;
            }
            .dp-nav-tabs .nav-tab .dashicons {
                font-size: 16px;
                height: 16px;
                width: 16px;
            }
            .dp-admin-grid {
                display: flex;
                gap: 20px;
                width: 100%;
            }
            .dp-admin-main {
                flex: 1;
                max-width: 800px;
            }
            .dp-admin-sidebar {
                width: 280px;
            }
            .dp-card {
                background: #fff;
                border: 1px solid #c3c4c7;
                border-radius: 4px;
                margin-bottom: 20px;
                box-shadow: 0 1px 1px rgba(0,0,0,0.04);
            }
            .dp-card-header {
                padding: 12px 20px;
                border-bottom: 1px solid #f0f0f1;
                display: flex;
                align-items: center;
                gap: 8px;
            }
            .dp-card-header h2 {
                margin: 0;
                font-size: 15px;
                font-weight: 600;
                color: #1d2327;
                flex: 1;
            }
            .dp-card-header .dashicons {
                color: #2271b1;
                font-size: 20px;
                width: 20px;
                height: 20px;
            }
            .dp-card-body {
                padding: 20px;
            }
            .dp-card-footer {
                padding: 12px 20px;
                background: #f6f7f7;
                border-top: 1px solid #f0f0f1;
                text-align: right;
            }
            
            /* Form Table Overrides */
            .dp-settings-form table.form-table {
                margin-top: 0;
            }
            .dp-settings-form table.form-table th {
                width: 200px;
                padding: 15px 10px 15px 0;
                font-weight: 600;
                color: #1d2327;
            }
            .dp-settings-form table.form-table td {
                padding: 15px 10px;
            }
            .dp-settings-form input[type="text"], 
            .dp-settings-form input[type="password"], 
            .dp-settings-form textarea, 
            .dp-settings-form select {
                width: 100%;
                max-width: 500px;
                padding: 6px 8px;
                border: 1px solid #8c8f94;
                border-radius: 3px;
                box-shadow: 0 0 0 transparent;
                transition: box-shadow .1s linear;
                font-size: 14px;
            }
            .dp-settings-form input[type="color"] {
                border: 1px solid #8c8f94;
                border-radius: 3px;
                height: 30px;
                padding: 0;
            }
            .dp-settings-form input:focus, 
            .dp-settings-form textarea:focus, 
            .dp-settings-form select:focus {
                border-color: #2271b1;
                box-shadow: 0 0 0 1px #2271b1;
                outline: 2px solid transparent;
            }
            .dp-settings-form .description {
                margin-top: 6px;
                font-size: 13px;
                color: #646970;
            }
            
            /* Status List */
            .dp-status-list {
                margin: 0;
                list-style: none;
            }
            .dp-status-list li {
                display: flex;
                justify-content: space-between;
                margin-bottom: 10px;
                padding-bottom: 10px;
                border-bottom: 1px solid #f0f0f1;
                font-size: 13px;
            }
            .dp-status-list li:last-child {
                margin-bottom: 0;
                padding-bottom: 0;
                border-bottom: none;
            }
            .status-online {
                color: #00a32a;
                font-weight: 600;
            }
            
            /* Badges */
            .badge {
                background: #f0f0f1;
                color: #3c434a;
                font-size: 11px;
                font-weight: 600;
                padding: 2px 6px;
                border-radius: 3px;
                border: 1px solid #c3c4c7;
            }
            .badge-soon {
                background: #e5f5fa;
                color: #0073aa;
                border-color: #72aee6;
            }
            
            /* Features */
            .dp-feature-list {
                margin: 12px 0;
                list-style: none;
            }
            .dp-feature-list li {
                margin-bottom: 8px;
                display: flex;
                align-items: center;
                gap: 6px;
                font-size: 13px;
                color: #3c434a;
            }
            .dp-feature-list li .dashicons {
                font-size: 16px;
                width: 16px;
                height: 16px;
                color: #00a32a;
            }
            
            /* Custom toggle switch */
            .dp-toggle-switch {
                position: relative;
                display: inline-block;
                width: 40px;
                height: 20px;
                vertical-align: middle;
            }
            .dp-toggle-switch input {
                opacity: 0;
                width: 0;
                height: 0;
            }
            .dp-slider {
                position: absolute;
                cursor: pointer;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: #8c8f94;
                transition: .2s;
                border-radius: 20px;
            }
            .dp-slider:before {
                position: absolute;
                content: "";
                height: 16px;
                width: 16px;
                left: 2px;
                bottom: 2px;
                background-color: white;
                transition: .2s;
                border-radius: 50%;
            }
            input:checked + .dp-slider {
                background-color: #2271b1;
            }
            input:focus + .dp-slider {
                box-shadow: 0 0 0 1px #2271b1;
            }
            input:checked + .dp-slider:before {
                transform: translateX(20px);
            }
            
            /* Extras */
            .dp-coming-soon-hero {
                text-align: center;
                padding: 20px 0 30px;
            }
            .dp-coming-soon-hero .dashicons {
                font-size: 48px;
                width: 48px;
                height: 48px;
                color: #2271b1;
                opacity: 0.2;
                margin-bottom: 10px;
            }
            .dp-coming-soon-hero h3 {
                font-size: 18px;
                margin: 0 0 10px;
            }
            .dp-coming-soon-hero p {
                font-size: 14px;
                color: #646970;
                margin: 0 auto;
            }
            .dp-mockup-fields {
                background: #f0f0f1;
                border: 1px solid #c3c4c7;
                border-radius: 4px;
                padding: 20px;
                margin: 15px 0;
                opacity: 0.6;
            }
            .dp-mockup-field {
                margin-bottom: 15px;
            }
            .dp-mockup-field:last-child {
                margin-bottom: 0;
            }
            .dp-mockup-field label {
                display: block;
                font-weight: 600;
                margin-bottom: 5px;
                font-size: 13px;
            }
            .dp-input-placeholder {
                background: #fff;
                border: 1px solid #8c8f94;
                padding: 6px 8px;
                border-radius: 3px;
                color: #a7aaad;
                font-family: monospace;
            }
            @media (max-width: 1100px) {
                .dp-admin-grid {
                    flex-direction: column;
                }
                .dp-admin-sidebar {
                    width: 100%;
                }
            }
        </style>
        <script>
            jQuery(document).ready(function($) {
                $('#api_provider_select').on('change', function() {
                    $('.provider-config').hide();
                    $('#' + $(this).val() + '_config').show();
                });
            });
        </script>
        <?php
    }
}
