<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Shortcodes {

    public static function init() {
        add_shortcode('sentient_ai_chat', [__CLASS__, 'render_chatbot']);
    }

    public static function render_chatbot() {
        // Enqueue assets if not already enqueued
        if ( ! wp_script_is( 'sentientai-chatbot', 'enqueued' ) ) {
            Chatbot_Loader::enqueue_assets();
        }

        $chat_position = get_option('sentient_ai_chat_position', 'right');
        $container_classes = 'sentientai-shortcode sentientai-chatbot-hidden';
        if ('left' === $chat_position) {
            $container_classes .= ' sentientai-position-left';
        } else {
            $container_classes .= ' sentientai-position-right';
        }

        ob_start();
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
                        <button id="sentientai-export-button" type="button" class="sentientai-header-action" aria-label="<?php esc_attr_e('Export chat as text file', 'sentient-ai'); ?>"><?php esc_html_e('Export', 'sentient-ai'); ?></button>
                        <button id="sentientai-clear-button" type="button" class="sentientai-header-action" aria-label="<?php esc_attr_e('Clear chat history', 'sentient-ai'); ?>"><?php esc_html_e('Clear', 'sentient-ai'); ?></button>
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
        return ob_get_clean();
    }
}
