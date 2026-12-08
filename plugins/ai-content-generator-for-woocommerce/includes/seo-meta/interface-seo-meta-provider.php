<?php
/**
 * SEO Meta Provider Interface
 *
 * Every supported SEO plugin (Yoast SEO, Rank Math, and All in One SEO
 * today; SEOPress, etc. can be added the same way later) implements this
 * interface so the rest of
 * the "AI SEO Meta" module can read/write meta title & description without
 * caring which plugin actually owns the fields.
 *
 * To add support for a new SEO plugin:
 *   1. Create includes/seo-meta/providers/class-seo-meta-provider-{slug}.php
 *      implementing this interface.
 *   2. Register it in WTOFE_SEO_Meta_Provider_Registry::get_providers().
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Includes/SeoMeta
 * @since 1.1.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface WTOFE_SEO_Meta_Provider_Interface {

    /**
     * Unique, stable identifier for this provider (e.g. 'yoast').
     *
     * @return string
     */
    public function get_id();

    /**
     * Human readable label used in settings screens (e.g. 'Yoast SEO').
     *
     * @return string
     */
    public function get_label();

    /**
     * Whether this SEO plugin is currently installed & active.
     *
     * @return bool
     */
    public function is_active();

    /**
     * Returns the currently stored meta title for a product, if any.
     *
     * @param int $product_id
     * @return string
     */
    public function get_meta_title( $product_id );

    /**
     * Returns the currently stored meta description for a product, if any.
     *
     * @param int $product_id
     * @return string
     */
    public function get_meta_description( $product_id );

    /**
     * Persists the meta title for a product.
     *
     * @param int    $product_id
     * @param string $title
     * @return void
     */
    public function save_meta_title( $product_id, $title );

    /**
     * Persists the meta description for a product.
     *
     * @param int    $product_id
     * @param string $description
     * @return void
     */
    public function save_meta_description( $product_id, $description );

    /**
     * Whether this SEO plugin already renders its own <title>/meta description
     * tags on the frontend from the values above. Almost always true for a
     * real SEO plugin — kept as a hook point for possible future providers
     * (e.g. a "no SEO plugin" fallback) that would need our public module to
     * print the tags itself.
     *
     * @return bool
     */
    public function outputs_own_meta_tags();
}
