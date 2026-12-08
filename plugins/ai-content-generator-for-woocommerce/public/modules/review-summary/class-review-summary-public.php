<?php
/**
 * Review Summary – Public Module
 *
 * Injects the AI Review Summary block at the top of the WooCommerce reviews
 * section on single product pages.
 *
 * IMPORTANT: WooCommerce core does NOT fire a "woocommerce_before_reviews"
 * action — templates/single-product-reviews.php has no generic hook at its
 * top. The reliable extension point is the "Reviews" entry inside the
 * woocommerce_product_tabs filter: we wrap its callback so our summary
 * renders immediately before WooCommerce's own reviews tab callback
 * (woocommerce_product_reviews_tab(), which calls comments_template()).
 *
 * This works regardless of theme, because every theme that uses the
 * standard WooCommerce tabs renders the Reviews tab through this filter.
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Public/Modules/ReviewSummary
 * @since 1.1.1
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WTOFE_Review_Summary_Public {

    /**
     * Registers frontend hooks.
     * Called once during plugin boot.
     */
    public static function register_hooks() {
        // Priority 20 so we run after WooCommerce (10) and most theme/plugin
        // tab modifications, ensuring the 'reviews' key already exists.
        add_filter( 'woocommerce_product_tabs',    array( __CLASS__, 'wrap_reviews_tab_callback' ), 20 );
        add_action( 'wp_enqueue_scripts',          array( __CLASS__, 'enqueue_styles' ) );
    }

    /**
     * Wraps the core "reviews" tab callback so our summary renders first,
     * immediately followed by WooCommerce's native reviews output.
     *
     * @param array $tabs
     * @return array
     */
    public static function wrap_reviews_tab_callback( $tabs ) {
        if ( isset( $tabs['reviews']['callback'] ) ) {
            $tabs['reviews']['callback'] = array( __CLASS__, 'render_reviews_tab' );
        }
        return $tabs;
    }

    /**
     * Renders the AI summary followed by WooCommerce's native reviews tab
     * content (the same callback WooCommerce would have used).
     */
    public static function render_reviews_tab() {
        self::render_summary();

        if ( function_exists( 'comments_template' ) ) {
            comments_template();
        }
    }

    /**
     * Enqueues the frontend stylesheet when the feature is enabled.
     * Styles are scoped and lightweight — no JS required on the frontend.
     */
    public static function enqueue_styles() {
        if ( ! WTOFE_Review_Summary_Generator::is_enabled() ) {
            return;
        }

        if ( ! is_singular( 'product' ) ) {
            return;
        }

        wp_enqueue_style(
            'wtofe-review-summary',
            WTOFE_AI_PLUGIN_URL . 'public/modules/review-summary/assets/css/review-summary.css',
            array(),
            WTOFE_AI_VERSION
        );
    }

    /**
     * Renders the AI Review Summary block above the reviews list.
     * No output if: feature disabled, no product context, or no summary stored.
     */
    public static function render_summary() {
        if ( ! WTOFE_Review_Summary_Generator::is_enabled() ) {
            return;
        }

        $product_id = get_the_ID();
        if ( ! $product_id ) {
            return;
        }

        $summary_data = WTOFE_Review_Summary_Generator::get_summary_data( $product_id );
        if ( ! $summary_data || empty( $summary_data['summary'] ) ) {
            return;
        }

        $review_count = (string) get_post_meta( $product_id, WTOFE_Review_Summary_Generator::META_REVIEW_COUNT, true );

        require WTOFE_AI_PLUGIN_DIR . 'public/modules/review-summary/partials/review-summary-display.php';
    }
}
