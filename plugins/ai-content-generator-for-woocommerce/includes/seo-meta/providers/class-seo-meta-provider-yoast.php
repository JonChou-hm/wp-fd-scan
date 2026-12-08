<?php
/**
 * SEO Meta Provider: Yoast SEO
 *
 * Reads/writes the standard Yoast SEO product meta title & description
 * fields (`_yoast_wpseo_title` and `_yoast_wpseo_metadesc`). Yoast renders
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

class WTOFE_SEO_Meta_Provider_Yoast implements WTOFE_SEO_Meta_Provider_Interface {

    /** Post meta key Yoast uses for the SEO title. */
    const META_TITLE = '_yoast_wpseo_title';

    /** Post meta key Yoast uses for the meta description. */
    const META_DESCRIPTION = '_yoast_wpseo_metadesc';

    /** @inheritDoc */
    public function get_id() {
        return 'yoast';
    }

    /** @inheritDoc */
    public function get_label() {
        return __( 'Yoast SEO', 'ai-content-generator-for-woocommerce' );
    }

    /** @inheritDoc */
    public function is_active() {
        // WPSEO_VERSION is defined by both the free and premium Yoast SEO plugins.
        return defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' );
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
