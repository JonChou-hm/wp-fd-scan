<?php
/**
 * Chatbot bubble HTML.
 *
 * Variables available:
 *   $chatbot_name, $avatar_url, $primary_color, $bubble_color, $text_color
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>

<!-- CSS custom properties injected inline so they work without a build step -->
<style>
    :root {
        --wtofe-chat-primary: <?php echo esc_attr( $primary_color ); ?>;
        --wtofe-chat-bubble:  <?php echo esc_attr( $bubble_color ); ?>;
        --wtofe-chat-text:    <?php echo esc_attr( $text_color ); ?>;
    }
</style>

<!-- Floating action button -->
<button id="wtofe-chatbot-fab" aria-label="<?php echo esc_attr( $chatbot_name ); ?>" title="<?php echo esc_attr( $chatbot_name ); ?>">
    <?php if ( $avatar_url ) : ?>
<img src="<?php echo esc_url( $avatar_url ); ?>" alt="<?php echo esc_attr( $chatbot_name ); ?>">
    <?php else : ?>
        <!-- Default chat icon SVG -->
        <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" width="26" height="26">
            <path d="M21 15C21 15.5304 20.7893 16.0391 20.4142 16.4142C20.0391 16.7893 19.5304 17 19 17H7L3 21V5C3 4.46957 3.21071 3.96086 3.58579 3.58579C3.96086 3.21071 4.46957 3 5 3H19C19.5304 3 20.0391 3.21071 20.4142 3.58579C20.7893 3.96086 21 4.46957 21 5V15Z"
                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    <?php endif; ?>
    <span id="wtofe-chatbot-fab-unread" style="display:none;"></span>
</button>

<!-- Chat window -->
<div id="wtofe-chatbot-window" role="dialog" aria-label="<?php echo esc_attr( $chatbot_name ); ?>" aria-modal="true">

    <!-- Header -->
    <div id="wtofe-chatbot-header">
        <div id="wtofe-chatbot-header-info">
            <?php if ( $avatar_url ) : ?>
                <img src="<?php echo esc_url( $avatar_url ); ?>" class="wtofe-chatbot-avatar-sm" alt="">
            <?php else : ?>
                <div class="wtofe-chatbot-avatar-placeholder">
                    <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" width="20" height="20">
                        <path d="M21 15C21 15.5304 20.7893 16.0391 20.4142 16.4142C20.0391 16.7893 19.5304 17 19 17H7L3 21V5C3 4.46957 3.21071 3.96086 3.58579 3.58579C3.96086 3.21071 4.46957 3 5 3H19C19.5304 3 20.0391 3.21071 20.4142 3.58579C20.7893 3.96086 21 4.46957 21 5V15Z"
                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
            <?php endif; ?>
            <div>
                <div id="wtofe-chatbot-name">
                    <?php echo esc_html( $chatbot_name ); ?>
                </div>                
                <div id="wtofe-chatbot-status">
                    <span class="wtofe-status-dot"></span>
                    <?php esc_html_e( 'Online', 'ai-content-generator-for-woocommerce' ); ?>
                </div>
            </div>
        </div>
        <div id="wtofe-chatbot-header-actions">
            <button id="wtofe-chatbot-clear" title="<?php esc_attr_e( 'Clear chat history', 'ai-content-generator-for-woocommerce' ); ?>" aria-label="<?php esc_attr_e( 'Clear chat', 'ai-content-generator-for-woocommerce' ); ?>">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none">
                    <path d="M3 6H5H21" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    <path d="M8 6V4C8 3.44772 8.44772 3 9 3H15C15.5523 3 16 3.44772 16 4V6M19 6L18.1326 19.1406C18.0554 20.1871 17.1914 21 16.1422 21H7.8578C6.80862 21 5.94458 20.1871 5.86737 19.1406L5 6H19Z"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </button>
            <button id="wtofe-chatbot-close" aria-label="<?php esc_attr_e( 'Close chatbot', 'ai-content-generator-for-woocommerce' ); ?>">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none">
                    <path d="M18 6L6 18M6 6L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </button>
        </div>
    </div>

    <!-- Messages area -->
    <div id="wtofe-chatbot-messages" aria-live="polite"></div>

    <!-- Typing indicator (hidden by default) -->
    <div id="wtofe-chatbot-typing" style="display:none;">
        <div class="wtofe-bubble wtofe-bubble-bot">
            <span class="wtofe-typing-dot"></span>
            <span class="wtofe-typing-dot"></span>
            <span class="wtofe-typing-dot"></span>
        </div>
    </div>

    <!-- Import context pill — shown above input area when a CSV context is pending -->
    <div id="wtofe-import-badge-slot"></div>

    <!-- Input area -->
    <div id="wtofe-chatbot-input-area">
        <div id="wtofe-chatbot-input-row">
            <?php if ( ! empty( $is_admin_bubble ) ) : ?>
            <!-- Hidden CSV file input — triggered by the paperclip button (admin only) -->
            <input type="file" id="wtofe-chatbot-csv-input" accept=".csv" style="display:none;" aria-hidden="true">
            <button id="wtofe-chatbot-import-btn"
                title="<?php esc_attr_e( 'Import products from CSV', 'ai-content-generator-for-woocommerce' ); ?>"
                aria-label="<?php esc_attr_e( 'Import products from CSV', 'ai-content-generator-for-woocommerce' ); ?>">
                <!-- Paperclip SVG -->
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M21.44 11.05L12.25 20.24C11.1242 21.3658 9.59723 21.9983 8.005 21.9983C6.41277 21.9983 4.88584 21.3658 3.76 20.24C2.63416 19.1142 2.00166 17.5872 2.00166 15.995C2.00166 14.4028 2.63416 12.8758 3.76 11.75L12.33 3.18C13.0806 2.42975 14.0991 2.00895 15.1604 2.00895C16.2216 2.00895 17.2401 2.42975 17.9907 3.18C18.7409 3.93063 19.1617 4.94905 19.1617 6.01C19.1617 7.07095 18.7409 8.08938 17.9907 8.84L9.41 17.41C9.03472 17.7853 8.52573 17.996 7.995 17.996C7.46427 17.996 6.95528 17.7853 6.58 17.41C6.20472 17.0347 5.99399 16.5257 5.99399 15.995C5.99399 15.4643 6.20472 14.9553 6.58 14.58L15.07 6.1" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </button>
            <?php endif; ?>
            <textarea id="wtofe-chatbot-input"
                placeholder="<?php echo esc_attr( get_option( 'wtofe_chatbot_placeholder', __( 'Ask me anything about the store…', 'ai-content-generator-for-woocommerce' ) ) ); ?>"
                rows="1"
                aria-label="<?php esc_attr_e( 'Chat message', 'ai-content-generator-for-woocommerce' ); ?>"
                maxlength="2000"></textarea>
            <button id="wtofe-chatbot-send" aria-label="<?php esc_attr_e( 'Send message', 'ai-content-generator-for-woocommerce' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none">
                    <path d="M22 2L11 13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M22 2L15 22L11 13L2 9L22 2Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </button>
        </div>
    </div>

</div><!-- /#wtofe-chatbot-window -->
