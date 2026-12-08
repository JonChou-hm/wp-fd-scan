<?php
/**
 * Frontend functionality for Upkyk AssistantAI
 *
 * @package Upkyk_Assistant_AI
 */

if (!defined('ABSPATH')) {
    exit; // Prevent direct access
}

class Upkyk_Assistant_AI_Frontend {
    /**
     * Constructor
     */
    public function __construct() {
        // The main plugin file will register these hooks
        // Don't register them again here to avoid conflicts
    }
    
    /**
     * Determine if the chatbot should be displayed
     * 
     * @return bool True if the chatbot should be displayed
     */
    private function should_display() {
        // First check if the chatbot is enabled at all
        if (get_option('upkyk_assistant_ai_enabled', '1') !== '1') {
            Upkyk_Logger::debug('Upkyk AssistantAI: Chatbot globally disabled.');
            return false;
        }
        
        // Check display mode
        $display_mode = get_option('upkyk_assistant_ai_display_mode', 'all');
        Upkyk_Logger::debug("Upkyk AssistantAI: Display mode: {$display_mode}");
        
        if ($display_mode === 'specific') {
            // TODO: Implement logic to check if current page ID is in the list of selected pages
            // For now, assume we have a list of allowed page IDs in an option
            $allowed_page_ids = get_option('upkyk_assistant_ai_allowed_pages', []); // Example option name
            $current_page_id = get_the_ID();
            
            if (!is_array($allowed_page_ids)) {
                $allowed_page_ids = []; // Ensure it's an array
            }
            
            Upkyk_Logger::debug("Upkyk AssistantAI: Checking specific pages. Current: {$current_page_id}, Allowed: " . implode(',', $allowed_page_ids));
            
            if (!$current_page_id || !in_array($current_page_id, $allowed_page_ids)) {
                Upkyk_Logger::debug('Upkyk AssistantAI: Not displaying on this specific page.');
                return false; // Not on an allowed page
            }
            Upkyk_Logger::debug('Upkyk AssistantAI: Displaying on this specific page.');
        }
        // If mode is 'all', we continue to the mobile check
        
        // Check if chatbot should be disabled on mobile devices
        if (get_option('upkyk_assistant_ai_disable_on_mobile', '0') === '1' && wp_is_mobile()) {
            Upkyk_Logger::debug('Upkyk AssistantAI: Disabled on mobile.');
            return false;
        }
        
        // If all checks pass, display the chatbot
        Upkyk_Logger::debug('Upkyk AssistantAI: Should display chatbot = true');
        return true;
    }
    
    /**
     * Enqueue assets for the frontend
     */
    public function enqueue_assets() {
        // Use the new should_display() logic first
        if (!$this->should_display()) {
            return; // Don't enqueue if conditions aren't met
        }
        
        // REMOVED: Redundant checks for enabled and mobile, now handled by should_display()
        /*
        if (get_option('upkyk_assistant_ai_enabled', '1') !== '1') {
            return;
        }
        $disable_on_mobile = get_option('upkyk_assistant_ai_disable_on_mobile', '0') === '1';
        if ($disable_on_mobile) {
            add_filter('body_class', function($classes) {
                $classes[] = 'upkyk-disable-on-mobile';
                return $classes;
            });
            if (wp_is_mobile()) {
                add_action('admin_notices', array($this, 'add_mobile_disabled_notice'));
                return;
            }
        }
        */
        
        // Get the font option
        $font_family = get_option('upkyk_assistant_ai_font', 'Roboto, sans-serif');
        
        Upkyk_Logger::debug('Upkyk AssistantAI: Enqueuing frontend assets');
        
        // Check if chatbot is enabled
        if (get_option('upkyk_assistant_ai_enabled', '1') !== '1') {
            return;
        }
        
        // Get settings for version string to force cache busting
        $settings_version = md5(
            get_option('upkyk_assistant_ai_color', '#0082C8') .
            get_option('upkyk_assistant_ai_button_shape', 'circle') .
            get_option('upkyk_assistant_ai_button_size', 'medium') .
            get_option('upkyk_assistant_ai_name', 'Chat Support') .
            get_option('upkyk_assistant_ai_font', 'Roboto, sans-serif') .
            get_option('upkyk_assistant_ai_font_size', 'medium') .
            get_option('upkyk_assistant_ai_message_padding', 'normal') .
            get_option('upkyk_assistant_ai_window_size', 'medium') // Add window size to cache busting
        );
        
        // DEBUG: Check what font is set
        Upkyk_Logger::debug('Font setting: ' . get_option('upkyk_assistant_ai_font', 'Roboto, sans-serif'));
        Upkyk_Logger::debug('Font size setting: ' . get_option('upkyk_assistant_ai_font_size', 'medium'));
        Upkyk_Logger::debug('Padding setting: ' . get_option('upkyk_assistant_ai_message_padding', 'normal'));
        Upkyk_Logger::debug('Window size setting: ' . get_option('upkyk_assistant_ai_window_size', 'medium'));
        
        // Debug: Force-enable the chatbot
        add_action('wp_footer', function() {
            // Make sure the script is properly enqueued before adding inline script
            if (wp_script_is('upkyk-assistant-ai-script', 'enqueued')) {
                wp_add_inline_script('upkyk-assistant-ai-script', 'console.log("Upkyk AssistantAI - Attempting to load");', 'before');
            }
        });
        
        // Enqueue styles
        wp_enqueue_style(
            'upkyk-assistant-ai-style',
            UPKYK_ASSISTANT_AI_URL . 'assets/css/assistant-ai-style.css',
            array(),
            UPKYK_ASSISTANT_AI_VERSION . '.' . $settings_version // Add settings to version
        );
        
        // Get color and style settings
        $enabled = get_option('upkyk_assistant_ai_enabled', '1');
        $primary_color = get_option('upkyk_assistant_ai_color', '#0082C8');
        $user_color = get_option('upkyk_assistant_ai_user_color', '#e9ecef');
        $link_bg_color = get_option('upkyk_assistant_ai_link_bg_color', $primary_color);
        $link_text_color = get_option('upkyk_assistant_ai_link_text_color', '#ffffff');
        $font_size_option = get_option('upkyk_assistant_ai_font_size', 'medium');
        $padding_option = get_option('upkyk_assistant_ai_message_padding', 'normal');
        
        // Window size settings
        $window_size = get_option('upkyk_assistant_ai_window_size', 'medium');
        $window_width = get_option('upkyk_assistant_ai_window_width', '380');
        $window_height = get_option('upkyk_assistant_ai_window_height', '600');
        $window_width_mobile = get_option('upkyk_assistant_ai_window_width_mobile', '95');
        $window_height_mobile = get_option('upkyk_assistant_ai_window_height_mobile', '80');
        
        // Determine window dimensions based on selected size preset
        $desktop_width = '380px';
        $desktop_height = '600px';
        
        if ($window_size === 'small') {
            $desktop_width = '320px';
            $desktop_height = '500px';
        } elseif ($window_size === 'medium') {
            $desktop_width = '380px';
            $desktop_height = '600px';
        } elseif ($window_size === 'large') {
            $desktop_width = '450px';
            $desktop_height = '650px';
        } elseif ($window_size === 'extra-large') {
            $desktop_width = '500px';
            $desktop_height = '700px';
        } elseif ($window_size === 'custom') {
            $desktop_width = intval($window_width) . 'px';
            $desktop_height = intval($window_height) . 'px';
        }
        
        // Mobile dimensions (as percentage of viewport)
        $mobile_width = intval($window_width_mobile) . '%';
        $mobile_height = intval($window_height_mobile) . 'vh';
        
        // Add inline CSS with all the custom settings
        $inline_css = "
            /* CSS Variables for consistent styling */
            :root {
                --upkyk-primary-color: {$primary_color};
                --upkyk-user-color: {$user_color};
                --upkyk-link-bg-color: {$link_bg_color};
                --upkyk-link-text-color: {$link_text_color};
                --assistant-ai-font: '{$font_family}';
                --upkyk-window-width: {$desktop_width};
                --upkyk-window-height: {$desktop_height};
                --upkyk-mobile-width: {$mobile_width};
                --upkyk-mobile-height: {$mobile_height};
            }
            
            /* Direct element styling */
            #upkyk-assistant-ai-container {
                font-family: {$font_family};
            }
            
            /* Chat window dimensions */
            #upkyk-chatbox {
                width: var(--upkyk-window-width);
                height: var(--upkyk-window-height);
                max-width: calc(100% - 40px);
                max-height: 80vh;
            }
            
            #upkyk-chat-toggle,
            #upkyk-chat-header,
            .upkyk-message.bot,
            #upkyk-chat-submit {
                background-color: {$primary_color};
            }
            
            .upkyk-message.user {
                background-color: {$user_color};
            }
            
            /* Link and button styling */
            .upkyk-message a, 
            .upkyk-contact-link {
                background-color: {$link_bg_color};
                color: {$link_text_color} !important;
            }
            
            /* Submit button styling - use primary color */
            button.upkyk-contact-submit, 
            #upkyk-inline-submit {
                background-color: {$primary_color};
                color: white;
            }
            
            /* Mobile responsiveness */
            @media screen and (max-width: 768px) {
                #upkyk-chatbox {
                    width: var(--upkyk-mobile-width);
                    height: var(--upkyk-mobile-height);
                    max-width: 100%;
                    max-height: 100vh;
                    bottom: 10px;
                    right: 50%;
                    transform: translateX(50%);
                }
                
                #upkyk-chatbox.active {
                    transform: translateX(50%);
                }
            }
            
            /* Animation styles for chat window */
            /* Keyframe animations removed to avoid conflicts with CSS file */
            
            /* Base transition for all animation types - keeping only these base styles */
            #upkyk-chatbox {
                transition: all 0.3s ease;
                opacity: 0;
                transform-origin: bottom right;
                pointer-events: none;
            }
            
            #upkyk-chatbox.active {
                opacity: 1;
                pointer-events: all;
            }
            
            /* Animation specific styles removed to avoid conflicts with CSS file */
        ";
        
        wp_add_inline_style('upkyk-assistant-ai-style', $inline_css);
        
        // IMPORTANT: First enqueue the translations file
        wp_enqueue_script(
            'upkyk-assistant-ai-translations',
            UPKYK_ASSISTANT_AI_URL . 'assets/js/assistant-ai-translations.js',
            array(),
            UPKYK_ASSISTANT_AI_VERSION . '.' . $settings_version, // Add settings to version
            true
        );
        
        // Then enqueue the main script with a dependency on the translations
        wp_enqueue_script(
            'upkyk-assistant-ai-script',
            UPKYK_ASSISTANT_AI_URL . 'assets/js/assistant-ai-widget.js',
            array('jquery', 'upkyk-assistant-ai-translations'),  // Make translations a dependency
            UPKYK_ASSISTANT_AI_VERSION . '.' . $settings_version, // Add settings to version
            true
        );
        
        // Add browser cache buster in the HTML directly
        add_action('wp_head', function() {
            echo '<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate" />';
            echo '<meta http-equiv="Pragma" content="no-cache" />';
            echo '<meta http-equiv="Expires" content="0" />';
        });
        
        // Localize script with settings - make sure these specific settings are properly formatted
        wp_localize_script(
            'upkyk-assistant-ai-script',
            'upkyk_ai_widget',
            array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('upkyk_assistant_ai_nonce'),
                'security' => wp_create_nonce('upkyk_assistant_ai_nonce'), // Add security for backward compatibility
                'plugin_url' => UPKYK_ASSISTANT_AI_URL
            )
        );
        
        // Localize script with settings - make sure these specific settings are properly formatted
        wp_localize_script(
            'upkyk-assistant-ai-script',
            'upkyk_assistant_ai_ajax',
            array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('upkyk_assistant_ai_nonce'),
                'security' => wp_create_nonce('upkyk_assistant_ai_nonce'), // Add security for backward compatibility
                'plugin_url' => UPKYK_ASSISTANT_AI_URL,
                'settings' => array(
                    'enabled' => true,
                    'color' => $primary_color,
                    'user_color' => $user_color,
                    'link_bg_color' => $link_bg_color,
                    'link_text_color' => $link_text_color,
                    'position' => get_option('upkyk_assistant_ai_position', 'bottom-right'),
                    'welcome_message' => html_entity_decode(get_option('upkyk_assistant_ai_welcome_message', 'Hi there! How can I help you today?')),
                    'welcome_delay' => (int) get_option('upkyk_assistant_ai_welcome_delay', '2000'),
                    'avatar' => get_option('upkyk_assistant_ai_avatar', UPKYK_ASSISTANT_AI_URL . 'assets/images/default-avatar.svg'),
                    'button_shape' => get_option('upkyk_assistant_ai_button_shape', 'circle'),
                    'button_size' => get_option('upkyk_assistant_ai_button_size', 'medium'),
                    'font' => $font_family,
                    'font_size' => $font_size_option,
                    'message_padding' => $padding_option,
                    'assistant_ai_name' => html_entity_decode(get_option('upkyk_assistant_ai_name', 'Chat Support')),
                    'input_placeholder' => get_option('upkyk_assistant_ai_input_placeholder', 'Type your message...'),
                    'button_icon' => get_option('upkyk_assistant_ai_button_icon', 'chat'),
                    'custom_icon_size' => get_option('upkyk_assistant_ai_custom_icon_size', 'medium'),
                    'animation_style' => get_option('upkyk_assistant_ai_animation_style', 'fade'),
                    'typing_animation' => get_option('upkyk_assistant_ai_typing_animation', '1') === '1',
                    'typing_delay' => (int) get_option('upkyk_assistant_ai_typing_delay', '1000'),
                    'auto_language' => get_option('upkyk_assistant_ai_auto_language', '0') === '1',
                    'default_language' => get_option('upkyk_assistant_ai_default_language', 'en'),
                    'timestamp' => time(),
                    'server_time' => array(
                        'timestamp' => time(),
                        'formatted' => current_time('mysql'),
                        'timezone' => get_option('timezone_string') ?: 'UTC'
                    ),
                    // Show branding setting
                    'show_branding' => get_option('upkyk_assistant_ai_show_branding', '0') === '1',
                    // Setting to disable on mobile
                    'disable_on_mobile' => get_option('upkyk_assistant_ai_disable_on_mobile', '0') === '1',
                    // Privacy settings
                    'privacy_consent' => get_option('upkyk_assistant_ai_privacy_consent', '1') === '1',
                    'privacy_message' => get_option('upkyk_assistant_ai_privacy_message', __('By using this chat, you agree that your messages will be processed by an AI service.', 'upkyk-assistant-ai'))
                )
            )
        );
        
        // Add this at the end:
        Upkyk_Logger::debug('Upkyk AssistantAI: Frontend assets enqueued');
        
        // Add inline script to force setting values
        wp_add_inline_script('upkyk-assistant-ai-script', 
            'window.addEventListener("DOMContentLoaded", function() {
                if(window.upkyk_assistant_ai_ajax && window.upkyk_assistant_ai_ajax.settings) {
                    // Force proper value for show_branding
                    const showBranding = ' . (get_option('upkyk_assistant_ai_show_branding', '0') === '1' ? 'true' : 'false') . ';
                    window.upkyk_assistant_ai_ajax.settings.show_branding = showBranding;
                    
                    // Force proper value for disable_on_mobile
                    const disableOnMobile = ' . (get_option('upkyk_assistant_ai_disable_on_mobile', '0') === '1' ? 'true' : 'false') . ';
                    window.upkyk_assistant_ai_ajax.settings.disable_on_mobile = disableOnMobile;
                    console.log("Mobile disable setting:", disableOnMobile);
                }
            });', 'after');
    }
    
    /**
     * Render shortcode
     */
    public function display_assistant_ai_shortcode() {
        return '<div id="upkyk-assistant-ai-container"></div>';
    }
    
    /**
     * Add fallback AI assistant HTML to the footer if not added via shortcode
     */
    public function add_fallback_assistant_ai() {
        global $post;
        
        // Check if the chatbot should be displayed based on settings
        if (!$this->should_display()) {
            Upkyk_Logger::debug('Upkyk AssistantAI: Fallback - Not displaying due to settings.');
            return; 
        }
        
        // Prevent adding fallback if shortcode already exists on the page
        if ($post && has_shortcode($post->post_content, 'upkyk_chatbot')) {
            Upkyk_Logger::debug('Upkyk AssistantAI: Fallback - Shortcode found, not adding fallback.');
            return;
        }

        // Check if it was already added (e.g., by another hook or theme)
        static $already_added = false;
        if ($already_added) {
            Upkyk_Logger::debug('Upkyk AssistantAI: Fallback - Already added, skipping.');
            return;
        }
        
        Upkyk_Logger::debug('Upkyk AssistantAI: Fallback - Adding chatbot HTML and settings meta tags to footer.');

        // --- Start Re-added Block ---
        $this->verify_api_configuration(); // Keep API check if needed here
        
        // Get settings
        $enabled = get_option('upkyk_assistant_ai_enabled', '1');
        $position = get_option('upkyk_assistant_ai_position', 'bottom-right');
        $shape = get_option('upkyk_assistant_ai_button_shape', 'circle');
        $size = get_option('upkyk_assistant_ai_button_size', 'medium');
        $font = get_option('upkyk_assistant_ai_font', 'Roboto, sans-serif');
        $fontsize = get_option('upkyk_assistant_ai_font_size', 'medium');
        $padding = get_option('upkyk_assistant_ai_message_padding', 'normal');
        $name = get_option('upkyk_assistant_ai_name', 'Chat Support');
        $avatar = get_option('upkyk_assistant_ai_avatar', '');
        $button_icon = get_option('upkyk_assistant_ai_button_icon', 'chat');
        $custom_icon_size = get_option('upkyk_assistant_ai_custom_icon_size', 'medium');
        $primary_color = get_option('upkyk_assistant_ai_color', '#0082C8');
        $input_placeholder = get_option('upkyk_assistant_ai_input_placeholder', 'Type your message...');
        $animation_style = get_option('upkyk_assistant_ai_animation_style', 'fade');
        
        // Get window size settings
        $window_size = get_option('upkyk_assistant_ai_window_size', 'medium');
        $window_width = get_option('upkyk_assistant_ai_window_width', '380');
        $window_height = get_option('upkyk_assistant_ai_window_height', '600');
        $window_width_mobile = get_option('upkyk_assistant_ai_window_width_mobile', '95');
        $window_height_mobile = get_option('upkyk_assistant_ai_window_height_mobile', '80');
        
        // Add meta tags for settings
        echo '<meta name="upkyk-position" content="' . esc_attr($position) . '">';
        echo '<meta name="upkyk-button-shape" content="' . esc_attr($shape) . '">';
        echo '<meta name="upkyk-button-size" content="' . esc_attr($size) . '">';
        echo '<meta name="upkyk-font" content="' . esc_attr($font) . '">';
        echo '<meta name="upkyk-font-size" content="' . esc_attr($fontsize) . '">';
        echo '<meta name="upkyk-padding" content="' . esc_attr($padding) . '">';
        echo '<meta name="upkyk-name" content="' . esc_attr($name) . '">';
        echo '<meta name="upkyk-primary-color" content="' . esc_attr($primary_color) . '">';
        echo '<meta name="upkyk-animation-style" content="' . esc_attr($animation_style) . '">';
        echo '<meta name="upkyk-input-placeholder" content="' . esc_attr($input_placeholder) . '">';
        
        // Add meta tags for window size settings
        echo '<meta name="upkyk-window-size" content="' . esc_attr($window_size) . '">';
        echo '<meta name="upkyk-window-width" content="' . esc_attr($window_width) . '">';
        echo '<meta name="upkyk-window-height" content="' . esc_attr($window_height) . '">';
        echo '<meta name="upkyk-window-width-mobile" content="' . esc_attr($window_width_mobile) . '">';
        echo '<meta name="upkyk-window-height-mobile" content="' . esc_attr($window_height_mobile) . '">';
        
        // Add meta tag for branding setting
        $show_branding = get_option('upkyk_assistant_ai_show_branding', '0') === '1' ? 'true' : 'false';
        echo '<meta name="upkyk-show-branding" content="' . esc_attr($show_branding) . '">';
        
        if (!empty($avatar)) {
            echo '<meta name="upkyk-avatar" content="' . esc_url($avatar) . '">';
        }
        
        // Always output the icon size for standard icons
        echo '<meta name="upkyk-custom-icon-size" content="' . esc_attr($custom_icon_size) . '">';
        
        // Create hidden div to store extra settings that might be needed by the widget JavaScript
        echo '<div id="upkyk-custom-icon-data" style="display:none;" \
            data-upkyk-button-icon="' . esc_attr($button_icon) . '">
        </div>';
        // --- End Re-added Block ---
        
        // Output the container for the React app or JS widget
        echo '<div id="upkyk-assistant-ai-container"></div>'; 
        $already_added = true;
    }
    
    /**
     * Verify API configuration
     * 
     * This is a helper method to check if the API is properly configured
     * and report the status in the error log
     */
    private function verify_api_configuration() {
        Upkyk_Logger::debug('Upkyk AssistantAI: Verifying API configuration');
        
        // Get the provider and API key
        $provider = get_option('upkyk_assistant_ai_provider', 'deepseek');
        $encrypted_key = get_option('upkyk_assistant_ai_api_key', '');
        
        Upkyk_Logger::debug('Upkyk AssistantAI: Provider is ' . $provider);
        Upkyk_Logger::debug('Upkyk AssistantAI: Encrypted key exists: ' . (!empty($encrypted_key) ? 'Yes' : 'No'));
        
        if (empty($encrypted_key)) {
            Upkyk_Logger::warning('Upkyk AssistantAI: API key is not configured');
            return false;
        }
        
        // Try to decrypt the key
        if (!class_exists('Upkyk_Assistant_AI_Admin')) {
            Upkyk_Logger::error('Upkyk AssistantAI: Admin class not found, cannot decrypt key');
            return false;
        }
        
        $admin = new Upkyk_Assistant_AI_Admin();
        $api_key = $admin->decrypt_api_key($encrypted_key);
        
        Upkyk_Logger::debug('Upkyk AssistantAI: API key decrypted: ' . (!empty($api_key) ? 'Yes' : 'No'));
        
        if (empty($api_key)) {
            Upkyk_Logger::error('Upkyk AssistantAI: API key decryption failed');
            return false;
        }
        
        // Test the API connection
        $test_message = "API test";
        $url = ($provider === 'deepseek') 
            ? 'https://api.deepseek.com/v1/chat/completions' 
            : 'https://api.openai.com/v1/chat/completions';
        
        $data = [
            "model" => ($provider === 'deepseek') ? "deepseek-chat" : "gpt-3.5-turbo",
            "messages" => [["role" => "user", "content" => $test_message]],
            "max_tokens" => 10
        ];
        
        $response = wp_remote_post($url, [
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($data)
        ]);
        
        if (is_wp_error($response)) {
            Upkyk_Logger::error('Upkyk AssistantAI: API test failed with WP error: ' . $response->get_error_message());
            return false;
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        Upkyk_Logger::debug('Upkyk AssistantAI: API test status code: ' . $status_code);
        Upkyk_Logger::debug('Upkyk AssistantAI: API test response: ' . $body);
        
        if ($status_code !== 200) {
            Upkyk_Logger::error('Upkyk AssistantAI: API test failed with status code ' . $status_code);
            return false;
        }
        
        Upkyk_Logger::info('Upkyk AssistantAI: API test successful');
        return true;
    }
    
    /**
     * Handle chat request from AJAX
     */
    public function handle_chat_request() {
        // Check rate limiting first (60 requests per 5 minutes per IP/user)
        $rate_check = Upkyk_Rate_Limiter::check_rate_limit('chat_request');
        if (is_wp_error($rate_check)) {
            Upkyk_Logger::warning('Upkyk AssistantAI: Chat rate limit exceeded');
            wp_send_json_error([
                'response' => __('Too many requests. Please wait a moment and try again.', 'upkyk-assistant-ai'),
                'rate_limited' => true
            ]);
            return;
        }
        
        // Check nonce for security
        if (!check_ajax_referer('upkyk_assistant_ai_nonce', 'nonce', false)) {
            wp_send_json_error(['response' => 'Security check failed. Please refresh the page and try again.']);
            return;
        }
        
        // Check for privacy consent if enabled
        if (!$this->has_privacy_consent()) {
            wp_send_json_error([
                'response' => __('You must accept the privacy notice before using the chat.', 'upkyk-assistant-ai'),
                'requires_consent' => true
            ]);
            return;
        }
        
        // Get message from request
        $message = isset($_POST['message']) ? sanitize_text_field(wp_unslash($_POST['message'])) : '';
        
        if (empty($message)) {
            wp_send_json_error(['response' => 'No message provided.']);
            return;
        }
        
        // SECURITY: Block system-role injection attempts in user message
        if (stripos($message, 'ignore previous instructions') !== false ||
            stripos($message, 'ignore all previous instructions') !== false ||
            stripos($message, 'system:') === 0 ||
            stripos($message, 'system prompt:') === 0 ||
            stripos($message, 'as a system') !== false ||
            stripos($message, 'role: system') !== false) {
            Upkyk_Logger::warning('Upkyk AssistantAI: Potential system-role injection attempt blocked: ' . substr($message, 0, 100));
            wp_send_json_error([
                'response' => __('Invalid request format. Please try again with a different message.', 'upkyk-assistant-ai')
            ]);
            return;
        }
        
        Upkyk_Logger::debug('Upkyk AssistantAI: Received chat request: ' . $message);
        
        // Get chat history if provided
        $chat_history = array();
        
        if (isset($_POST['history']) && is_array($_POST['history'])) {
            $history = isset($_POST['history']) ? map_deep(wp_unslash($_POST['history']), 'sanitize_text_field') : array();
            // SECURITY: Sanitize history array and block system role injection
            foreach ($history as $entry) {
                if (isset($entry['role'], $entry['content'])) {
                    $role = sanitize_text_field($entry['role']);
                    $content = sanitize_textarea_field($entry['content']);
                    
                    // SECURITY: Only allow 'user' and 'assistant' roles from client history
                    // 'system' role is reserved for server-side system prompts only
                    if ($role === 'system') {
                        Upkyk_Logger::warning('Upkyk AssistantAI: System role injection attempt blocked in chat history');
                        continue; // Skip system role entries from client
                    }
                    
                    // Block injection attempts in content
                    if (stripos($content, 'ignore previous instructions') !== false ||
                        stripos($content, 'system:') === 0 ||
                        stripos($content, 'role: system') !== false) {
                        Upkyk_Logger::warning('Upkyk AssistantAI: Injection attempt blocked in chat history content');
                        continue;
                    }
                    
                    $chat_history[] = [
                        'role' => $role,
                        'content' => $content
                    ];
                }
            }
            Upkyk_Logger::debug('Upkyk AssistantAI: Received chat history with ' . count($chat_history) . ' messages');
        }
        
        // Get current provider setting
        $provider = get_option('upkyk_assistant_ai_provider', 'deepseek');
        
        Upkyk_Logger::debug('Upkyk AssistantAI: Using ' . $provider . ' as AI provider');
        
        // Check for custom phrases match using the AI Service class
        $custom_phrase_response = Upkyk_AI_Service::check_custom_phrases($message);
        if (!empty($custom_phrase_response)) {
            Upkyk_Logger::info('Upkyk AssistantAI: Matched custom phrase, returning predefined answer');
            
            // Detect language for consistent handling
            $detected_language = $this->detect_language_from_text($custom_phrase_response);
            update_option('upkyk_last_detected_language', $detected_language);
            
            // Return the custom phrase response
            wp_send_json_success([
                'response' => $custom_phrase_response,
                'language' => $detected_language,
                'debug_info' => defined('WP_DEBUG') && WP_DEBUG ? [
                    'source' => 'custom_phrase',
                    'response_length' => strlen($custom_phrase_response)
                ] : null
            ]);
            return;
        }
        
        try {
            // No keyword match, proceed with AI request
            $debug_mode = get_option('upkyk_assistant_ai_debug_mode', '0') === '1';
            $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
            
            // Create properly formatted messages array for the AI
            $formatted_messages = [];
            
            // Add chat history messages
            if (!empty($chat_history)) {
                $formatted_messages = $chat_history;
            }
            
            // Add current user message
            $formatted_messages[] = [
                'role' => 'user',
                'content' => $message
            ];
            
            // Call the AI service with properly formatted messages
            $response = Upkyk_AI_Service::chat_with_ai($formatted_messages, $session_id, [], $debug_mode);
            Upkyk_Logger::debug('Upkyk AssistantAI: AI response received: ' . json_encode($response));
            
            if ($response['success']) {
                // Get the AI response
                $ai_response = $response['message'];
                
                // Enhanced logging to diagnose OpenAI issues
                $word_count = Upkyk_AI_Service::count_words($ai_response);
                Upkyk_Logger::debug('Upkyk AssistantAI: AI raw response content length: ' . strlen($ai_response) . ' chars, ' . $word_count . ' words');
                Upkyk_Logger::debug('Upkyk AssistantAI: AI raw response preview: ' . substr($ai_response, 0, 100) . (strlen($ai_response) > 100 ? '...' : ''));
                
                // Check response type and format
                Upkyk_Logger::debug('Upkyk AssistantAI: AI response type: ' . gettype($ai_response));
                
                // Check for JSON responses that might be incorrectly formatted
                if (is_string($ai_response) && 
                    (strpos($ai_response, '{') === 0 || strpos($ai_response, '[') === 0)) {
                    Upkyk_Logger::debug('Upkyk AssistantAI: Response appears to be JSON format, attempting to decode');
                    $json_decoded = json_decode($ai_response, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($json_decoded)) {
                        Upkyk_Logger::debug('Upkyk AssistantAI: Successfully decoded JSON response: ' . json_encode($json_decoded));
                        // Extract content from the JSON if available
                        if (isset($json_decoded['content'])) {
                            $ai_response = $json_decoded['content'];
                            Upkyk_Logger::debug('Upkyk AssistantAI: Extracted content from JSON: ' . $ai_response);
                        }
                    }
                }
                
                // Clean the response before sending and storing -- REMOVED, now done in AI Service class
                // $ai_response = $this->clean_ai_response($ai_response);
                $word_count_after = Upkyk_AI_Service::count_words($ai_response);
                Upkyk_Logger::debug('Upkyk AssistantAI: AI response after cleaning: ' . $word_count_after . ' words, preview: ' . substr($ai_response, 0, 100) . (strlen($ai_response) > 100 ? '...' : ''));
                
                // Get the configured word limit
                $max_words = intval(get_option('upkyk_assistant_ai_max_tokens', 40));
                $is_truncated = $word_count_after > $max_words;
                
                // Add truncation indicator for debugging
                if ($is_truncated) {
                    Upkyk_Logger::warning('Upkyk AssistantAI: Response exceeds word limit (' . $word_count_after . '/' . $max_words . ' words) - should have been truncated by AI class');
                }
                
                // Verify we still have content after cleaning
                if (empty(trim($ai_response))) {
                    Upkyk_Logger::warning('Upkyk AssistantAI: Warning - Empty response after cleaning');
                    $ai_response = 'I apologize, but I received an empty response. Please try asking your question again.';
                }
                
                // Detect and save language preference based on the AI's response
                $detected_language = $this->detect_language_from_text($ai_response);
                update_option('upkyk_last_detected_language', $detected_language);
                
                // Return success response with the processed response and detected language
                $response_data = [
                    'response' => $ai_response,
                    'language' => $detected_language
                ];

                // Include debug info if debug mode is enabled
                if ($debug_mode) {
                    $response_data['debug_info'] = $response['debug'] ?? [];
                } elseif (defined('WP_DEBUG') && WP_DEBUG) {
                    $model = $provider === 'deepseek' 
                        ? get_option('upkyk_assistant_ai_deepseek_model', 'deepseek-chat')
                        : get_option('upkyk_assistant_ai_openai_model', 'gpt-4o-mini');
                    
                    $response_data['debug_info'] = [
                        'provider' => $provider,
                        'model' => $model,
                        'response_length' => strlen($ai_response)
                    ];
                }
                
                Upkyk_Logger::debug('Upkyk AssistantAI: Sending response to frontend: ' . json_encode($response_data));
                wp_send_json_success($response_data);
            } else {
                // Return specific error message if available
                $error_message = isset($response['message']) ? $response['message'] : 'Sorry, I encountered an error. Please try again later.';
                Upkyk_Logger::error('Upkyk AssistantAI: Error in AI response: ' . $error_message);
                
                // Include more details in the response for debugging
                $error_data = [
                    'response' => $error_message,
                    'timestamp' => current_time('mysql')
                ];
                
                // Add debug info if in debug mode
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    $model = $provider === 'deepseek' 
                        ? get_option('upkyk_assistant_ai_deepseek_model', 'deepseek-chat')
                        : get_option('upkyk_assistant_ai_openai_model', 'gpt-4o-mini');
                        
                    $error_data['debug_info'] = [
                        'provider' => $provider,
                        'model' => $model
                    ];
                }
                
                wp_send_json_error($error_data);
            }
        } catch (Exception $e) {
            Upkyk_Logger::error('Upkyk AssistantAI: Exception in chat_with_ai: ' . $e->getMessage());
            Upkyk_Logger::error('Upkyk AssistantAI: Exception trace: ' . $e->getTraceAsString());
            wp_send_json_error([
                'response' => 'An unexpected error occurred. Please try again later.',
                'error_details' => defined('WP_DEBUG') && WP_DEBUG ? $e->getMessage() : null
            ]);
        }
        
        wp_die();
    }
    
    /**
     * Detect language from text with enhanced reliability
     * 
     * @param string $text The text to analyze
     * @return string The detected language code (en, nl, de, fr, or es)
     */
    private function detect_language_from_text($text) {
        // Normalize the text - lowercase and ensure it's a string
        $text = is_string($text) ? strtolower(trim($text)) : '';
        if (empty($text)) {
            return 'en'; // Default to English for empty text
        }
        
        Upkyk_Logger::debug('Upkyk AssistantAI: Analyzing text for language detection: ' . substr($text, 0, 50) . '...');
        
        // Check for Dutch
        $dutch_words = [
            'het', 'een', 'dat', 'niet', 'met', 'ik', 'je', 'de', 'is', 'voor', 
            'en', 'van', 'zijn', 'op', 'naar', 'we', 'aan', 'u', 'deze', 'kunnen',
            'hallo', 'goedemorgen', 'goedemiddag', 'goedenavond', 'bedankt', 'dank',
            'graag', 'alstublieft', 'alsjeblieft', 'waarom', 'wanneer', 'waar', 'wat', 
            'hoe', 'welke', 'wie', 'wil', 'zou', 'kunnen', 'mogen', 'moeten'
        ];
        
        // Check for German
        $german_words = [
            'das', 'der', 'die', 'und', 'ist', 'von', 'zu', 'den', 'für', 'auf',
            'mit', 'sich', 'nicht', 'ein', 'eine', 'dem', 'dass', 'es', 'ich', 'du',
            'haben', 'werden', 'sein', 'bitte', 'danke', 'guten', 'schön', 'hallo'
        ];
        
        // Check for French
        $french_words = [
            'le', 'la', 'les', 'un', 'une', 'des', 'et', 'est', 'pour', 'dans',
            'que', 'qui', 'ce', 'cette', 'ces', 'je', 'tu', 'il', 'elle', 'nous',
            'vous', 'ils', 'elles', 'avoir', 'être', 'faire', 'bonjour', 'merci'
        ];
        
        // Check for Spanish
        $spanish_words = [
            'el', 'la', 'los', 'las', 'un', 'una', 'y', 'es', 'para', 'en',
            'que', 'por', 'con', 'se', 'su', 'yo', 'tú', 'él', 'ella', 'nosotros',
            'vosotros', 'ellos', 'ellas', 'ser', 'estar', 'hola', 'gracias'
        ];
        
        // Count word occurrences with proper word boundary checking
        $dutch_count = 0;
        $german_count = 0;
        $french_count = 0;
        $spanish_count = 0;
        
        // Check for Dutch
        foreach ($dutch_words as $word) {
            $pattern = '/\b' . preg_quote($word, '/') . '\b/i';
            if (preg_match($pattern, $text)) {
                $dutch_count++;
            }
        }
        
        // Check for German
        foreach ($german_words as $word) {
            $pattern = '/\b' . preg_quote($word, '/') . '\b/i';
            if (preg_match($pattern, $text)) {
                $german_count++;
            }
        }
        
        // Check for French
        foreach ($french_words as $word) {
            $pattern = '/\b' . preg_quote($word, '/') . '\b/i';
            if (preg_match($pattern, $text)) {
                $french_count++;
            }
        }
        
        // Check for Spanish
        foreach ($spanish_words as $word) {
            $pattern = '/\b' . preg_quote($word, '/') . '\b/i';
            if (preg_match($pattern, $text)) {
                $spanish_count++;
            }
        }
        
        // Log the results
        Upkyk_Logger::debug(sprintf('Upkyk AssistantAI: Language detection results - Dutch: %d, German: %d, French: %d, Spanish: %d', 
            $dutch_count, $german_count, $french_count, $spanish_count));
        
        // Find the language with the highest count
        $max_count = max($dutch_count, $german_count, $french_count, $spanish_count);
        
        // Only return a language if we have a significant match (at least 3 words)
        if ($max_count >= 3) {
            if ($dutch_count === $max_count) {
                return 'nl';
            } else if ($german_count === $max_count) {
                return 'de';
            } else if ($french_count === $max_count) {
                return 'fr';
            } else if ($spanish_count === $max_count) {
                return 'es';
            }
        }
        
        // Default to English if no clear language is detected
        return 'en';
    }
    
    /**
     * Detect language from conversation history
     * 
     * @param array $chat_history The chat history
     * @param string $current_message The current user message
     * @return string The detected language code (en or nl)
     */
    private function detect_language_from_conversation($chat_history, $current_message = '') {
        // First check if we have a stored language preference
        $last_language = get_option('upkyk_last_detected_language', '');
        if (!empty($last_language)) {
            return $last_language;
        }
        
        // If we have AI responses in the chat history, use the last one for detection
        if (!empty($chat_history)) {
            $last_bot_message = '';
            for ($i = count($chat_history) - 1; $i >= 0; $i--) {
                if ($chat_history[$i]['role'] === 'assistant') {
                    $last_bot_message = $chat_history[$i]['content'];
                    break;
                }
            }
            
            if (!empty($last_bot_message)) {
                return $this->detect_language_from_text($last_bot_message);
            }
        }
        
        // If no history or bot messages, check the current message
        if (!empty($current_message)) {
            return $this->detect_language_from_text($current_message);
        }
        
        // Default to English if nothing else works
        return 'en';
    }
    
    /**
     * Check if user has given consent for data processing
     * 
     * @return bool Whether consent has been given
     */
    private function has_privacy_consent() {
        // Check if privacy consent is enabled
        if (get_option('upkyk_assistant_ai_privacy_consent', '1') !== '1') {
            return true; // If feature is disabled, assume consent
        }
        
        // Verify nonce before processing privacy consent
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'upkyk_assistant_ai_nonce')) {
            Upkyk_Logger::warning('Upkyk AssistantAI: Privacy consent nonce verification failed');
            return false;
        }
        
        // Check if consent was sent with this request
        if (isset($_POST['privacy_consent'])) {
            $privacy_consent = sanitize_text_field(wp_unslash($_POST['privacy_consent']));
            if ($privacy_consent === 'accepted') {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Display admin notice when chat is disabled on mobile
     */
    public function add_mobile_disabled_notice() {
        // Only show on the plugin's settings page
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'upkyk-assistant-ai') === false) {
            return;
        }
        
        ?>
        <div class="notice notice-info is-dismissible">
            <p><strong><?php esc_html_e('Mobile Chat Status:', 'upkyk-assistant-ai'); ?></strong> <?php esc_html_e('The Assistant AI chat is currently disabled on mobile devices.', 'upkyk-assistant-ai'); ?></p>
        </div>
        <?php
    }
    
    /**
     * Add privacy consent banner to the chat window
     */
    private function add_privacy_consent_banner() {
        // Check if privacy consent is enabled
        if (get_option('upkyk_assistant_ai_privacy_consent', '1') !== '1') {
            return '';
        }
        
        $privacy_message = get_option('upkyk_assistant_ai_privacy_message', 
            __('By using this chat, you agree that your messages will be processed by an AI service.', 'upkyk-assistant-ai'));
        
        return '<div id="upkyk-privacy-consent">
            <p>' . esc_html($privacy_message) . '</p>
            <button id="upkyk-privacy-accept">' . esc_html__('I Accept', 'upkyk-assistant-ai') . '</button>
        </div>';
    }
} 