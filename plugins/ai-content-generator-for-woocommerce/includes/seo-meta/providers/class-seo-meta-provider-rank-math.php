<?php
/**
 * SEO Meta Provider: Rank Math SEO
 *
 * Reads/writes the standard Rank Math product meta title & description
 * fields (`rank_math_title` and `rank_math_description`). Rank Math renders
 * its own <title> and <meta name="description"> tags on the frontend from
 * these same values, so this provider does not need any public-facing
 * output of its own.
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Includes/SeoMeta/Providers
 * @since 1.1.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WTOFE_SEO_Meta_Provider_RankMath implements WTOFE_SEO_Meta_Provider_Interface {

    /** Post meta key Rank Math uses for the SEO title. */
    const META_TITLE = 'rank_math_title';

    /** Post meta key Rank Math uses for the meta description. */
    const META_DESCRIPTION = 'rank_math_description';

    /** @inheritDoc */
    public function get_id() {
        return 'rankmath';
    }

    /** @inheritDoc */
    public function get_label() {
        return __( 'Rank Math SEO', 'ai-content-generator-for-woocommerce' );
    }

    /** @inheritDoc */
    public function is_active() {
        // RANK_MATH_VERSION is defined by both the free and Rank Math Pro plugins.
        return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
    }

    /** @inheritDoc */
    public function get_meta_title( $product_id ) {
        return (string) get_post_meta( absint( $product_id ), self::META_TITLE, true );
    }

    /** @inheritDoc */
    public function get_meta_description( $product_id ) {
        return (string) get_post_meta( absint( $product_id ), self::META_DESCRIPTION, true );
    }

    /** @inheritDoc */
    public function save_meta_title( $product_id, $title ) {
        update_post_meta( absint( $product_id ), self::META_TITLE, sanitize_text_field( $title ) );
    }

    /** @inheritDoc */
    public function save_meta_description( $product_id, $description ) {
        update_post_meta( absint( $product_id ), self::META_DESCRIPTION, sanitize_textarea_field( $description ) );
    }

    /** @inheritDoc */
    public function outputs_own_meta_tags() {
        return true;
    }
}
