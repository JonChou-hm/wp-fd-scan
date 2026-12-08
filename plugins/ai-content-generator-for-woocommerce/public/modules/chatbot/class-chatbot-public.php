<?php
/**
 * Public Chatbot Module
 *
 * Handles frontend script/style loading and bubble rendering
 * for logged-in customers on the configured pages.
 *
 * @since 1.0.9
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class AI_Content_Generator_Chatbot_Public {

    public function __construct() {
        // Use priority 99 so WooCommerce has fully set up its query flags before we check them.
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 99 );
        add_action( 'wp_footer',          array( $this, 'render_chatbot_html' ), 99 );
    }

    /**
     * Determines whether the chatbot should appear on the current page.
     */
    public function should_show() {
        if ( ! (bool) get_option( 'wtofe_chatbot_enabled', false ) ) {
            return false;
        }

        $allow_guests = (bool) get_option( 'wtofe_chatbot_allow_guests', false );
        if ( ! is_user_logged_in() && ! $allow_guests ) {
            return false;
        }

        $selected = (array) get_option( 'wtofe_chatbot_pages', array() );
        if ( empty( $selected ) ) {
            return false;
        }

        // WooCommerce Specific Checks
        if ( function_exists( 'is_woocommerce' ) ) {
            
            if ( is_shop() ) {
                $shop_page_id = wc_get_page_id( 'shop' );
                if ( in_array( $shop_page_id, $selected ) || in_array( 'shop', $selected, true ) ) {
                    return true;
                }
            }

            if ( is_product() ) {
                // Check if the generic 'product' string is enabled
                if ( in_array( 'product', $selected, true ) ) {
                    return true;
                }
            }
            
            // Optional: Support for standard WC pages if they are dynamically checked
            if ( is_cart() && in_array( wc_get_page_id( 'cart' ), $selected ) ) return true;
            if ( is_checkout() && in_array( wc_get_page_id( 'checkout' ), $selected ) ) return true;
            if ( is_account_page() && in_array( wc_get_page_id( 'myaccount' ), $selected ) ) return true;
        }

        // 3. General Page/Post fallback (for standard non-WC pages)
        $post_id = get_queried_object_id();
        if ( $post_id && in_array( $post_id, $selected ) ) {
            return true;
        }

        return false;
    }


    /**
     * Lightweight pre-check used during wp_enqueue_scripts (priority 99).
     * WC conditionals ARE available at this point but we keep this lean —
     * it only returns false when we are definitely NOT on a relevant page,
     * avoiding unnecessary asset loads on unrelated pages.
     */
    private function is_potentially_visible_page() {
        if ( ! function_exists( 'is_woocommerce' ) ) {
            // WooCommerce not active; fall back to checking if any non-WC page IDs are selected.
            $selected = (array) get_option( 'wtofe_chatbot_pages', array() );
            $post_id  = get_queried_object_id();
            return $post_id && in_array( (string) $post_id, array_map( 'strval', $selected ), true );
        }

        // True for any WC page or a page whose ID is in the selected list.
        if ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) {
            return true;
        }

        $selected = (array) get_option( 'wtofe_chatbot_pages', array() );
        $post_id  = get_queried_object_id();
        if ( $post_id && in_array( (string) $post_id, array_map( 'strval', $selected ), true ) ) {
            return true;
        }

        return false;
    }

    /**
     * Enqueues the chatbot CSS and JS if needed.
     */
    public function enqueue_assets() {
        // Bail early on obvious non-matches that don't need WC conditionals.
        if ( ! (bool) get_option( 'wtofe_chatbot_enabled', false ) ) {
            return;
        }

        $allow_guests = (bool) get_option( 'wtofe_chatbot_allow_guests', false );
        if ( ! is_user_logged_in() && ! $allow_guests ) {
            return;
        }

        $selected = (array) get_option( 'wtofe_chatbot_pages', array() );
        if ( empty( $selected ) ) {
            return;
        }

        // WC conditionals are now safe at priority 99, but as an extra guard
        // we confirm we are on a WC-relevant request before loading assets.
        if ( ! $this->is_potentially_visible_page() ) {
            return;
        }

        wp_enqueue_style(
            'wtofe-chatbot',
            WTOFE_AI_PLUGIN_URL . 'public/modules/chatbot/assets/css/chatbot.css',
            array(),
            WTOFE_AI_VERSION
        );

        wp_enqueue_script(
            'wtofe-chatbot',
            WTOFE_AI_PLUGIN_URL . 'public/modules/chatbot/assets/js/chatbot.js',
            array( 'jquery' ),
            WTOFE_AI_VERSION,
            true
        );

        $is_admin = is_user_logged_in() && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) );

        wp_localize_script( 'wtofe-chatbot', 'wtofeChatbot', array(
            'restUrl' => esc_url_raw( set_url_scheme( rest_url( 'wtofe-ai/v1/chatbot' ), is_ssl() ? 'https' : 'http' ) ),            'nonce'       => wp_create_nonce( 'wp_rest' ),
            'welcomeMsg'  => get_option( 'wtofe_chatbot_welcome_message', __( 'Hi! How can I help you today?', 'ai-content-generator-for-woocommerce' ) ),
            'placeholder' => $is_admin
                ? __( 'Ask me to create a product, update an order, generate content…', 'ai-content-generator-for-woocommerce' )
                : get_option( 'wtofe_chatbot_placeholder', __( 'Ask me anything about the store…', 'ai-content-generator-for-woocommerce' ) ),
            'chatbotName' => get_option( 'wtofe_chatbot_name', 'Store Assistant' ),
            'isAdmin'     => $is_admin,
            'isGuest'     => ! is_user_logged_in(),
            'i18n'        => array(
                'sending'   => __( 'Sending…', 'ai-content-generator-for-woocommerce' ),
                'error'     => __( 'Something went wrong. Please try again.', 'ai-content-generator-for-woocommerce' ),
                'clearChat' => __( 'Clear chat', 'ai-content-generator-for-woocommerce' ),
                'closeChat' => __( 'Close chat', 'ai-content-generator-for-woocommerce' ),
                'typeHere'  => $is_admin
                    ? __( 'Ask me to create a product, update an order, generate content…', 'ai-content-generator-for-woocommerce' )
                    : get_option( 'wtofe_chatbot_placeholder', __( 'Ask me anything about the store…', 'ai-content-generator-for-woocommerce' ) ),
            ),
        ) );
    }

    /**
     * Outputs the chatbot HTML shell in the footer.
     */
    public function render_chatbot_html() {

        if ( ! $this->should_show() ) {
            return;
        }

        $chatbot_name  = esc_html( get_option( 'wtofe_chatbot_name', 'Store Assistant' ) );
        $avatar_url    = esc_url( get_option( 'wtofe_chatbot_avatar_url', '' ) );
        $primary_color = esc_attr( get_option( 'wtofe_chatbot_primary_color', '#000000' ) );
        $bubble_color  = esc_attr( get_option( 'wtofe_chatbot_bubble_color', '#000000' ) );
        $text_color    = esc_attr( get_option( 'wtofe_chatbot_text_color', '#ffffff' ) );

        $is_admin_bubble = false;
        require WTOFE_AI_PLUGIN_DIR . 'public/modules/chatbot/chatbot-bubble.php';
    }
}
