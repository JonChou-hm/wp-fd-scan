<?php
/**
 * Frontend functionality: renders the AI-generated badge on product pages.
 *
 * @since 1.0.5
 */
class AI_Content_Generator_For_WooCommerce_Public {

    /**
     * Appends the AI badge after the short description (excerpt) if applicable.
     * Hooked to woocommerce_short_description filter.
     *
     * @param string $content
     * @return string
     */
    public function maybe_append_ai_badge( $content ) {
        return $this->append_badge_if_eligible( $content );
    }

    /**
     * Appends the AI badge after the main description on single product pages.
     * Hooked to the_content filter.
     *
     * @param string $content
     * @return string
     */
    public function maybe_append_ai_badge_to_description( $content ) {
        if ( ! is_singular( 'product' ) || ! in_the_loop() || ! is_main_query() ) {
            return $content;
        }
        return $this->append_badge_if_eligible( $content );
    }

    /**
     * Core logic: appends the badge markup if the badge option is on
     * and the current product is flagged as AI-generated.
     *
     * @param string $content
     * @return string
     */
    private function append_badge_if_eligible( $content ) {
        if ( ! AI_Content_Generator_For_WooCommerce_Helper::is_badge_enabled() ) {
            return $content;
        }

        $post_id = get_the_ID();
        if ( ! $post_id || ! get_post_meta( $post_id, '_wtofe_ai_generated', true ) ) {
            return $content;
        }

        $message = AI_Content_Generator_For_WooCommerce_Helper::get_badge_message();

        $badge = sprintf(
            '<p class="wtofe-ai-badge">%s %s</p>',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" width="14" height="14" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>',
            esc_html( $message )
        );

        return $content . $badge;
    }

    /**
     * Enqueues the minimal frontend stylesheet for the badge.
     */
    public function enqueue_styles() {
        if ( ! AI_Content_Generator_For_WooCommerce_Helper::is_badge_enabled() ) {
            return;
        }
        wp_enqueue_style(
            'wtofe-ai-badge',
            WTOFE_AI_PLUGIN_URL . 'public/css/ai-badge.css',
            array(),
            WTOFE_AI_VERSION
        );
    }
}
