<?php
/**
 * SEO Meta Provider: All in One SEO (AIOSEO)
 *
 * Unlike Yoast SEO and Rank Math, AIOSEO (v4+) stores its per-post SEO title
 * & description in its own database table rather than simple post meta, via
 * the `\AIOSEO\Plugin\Common\Models\Post` model. This provider goes through
 * that model so the values show up correctly in AIOSEO's own metabox and
 * frontend output.
 *
 * All read/write calls are wrapped defensively — if AIOSEO's classes aren't
 * available for any reason (e.g. mid-upgrade), the methods simply return an
 * empty string / no-op instead of throwing a fatal error.
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Includes/SeoMeta/Providers
 * @since 1.1.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WTOFE_SEO_Meta_Provider_AIOSEO implements WTOFE_SEO_Meta_Provider_Interface {

    /** @inheritDoc */
    public function get_id() {
        return 'aioseo';
    }

    /** @inheritDoc */
    public function get_label() {
        return __( 'All in One SEO', 'ai-content-generator-for-woocommerce' );
    }

    /** @inheritDoc */
    public function is_active() {
        return function_exists( 'aioseo' )
            || defined( 'AIOSEO_VERSION' )
            || class_exists( '\AIOSEO\Plugin\AIOSEO' );
    }

    /** @inheritDoc */
    public function get_meta_title( $product_id ) {
        $model = $this->get_model( $product_id );
        return $model ? (string) $model->title : '';
    }

    /** @inheritDoc */
    public function get_meta_description( $product_id ) {
        $model = $this->get_model( $product_id );
        return $model ? (string) $model->description : '';
    }

    /** @inheritDoc */
    public function save_meta_title( $product_id, $title ) {
        $model = $this->get_model( $product_id );
        if ( ! $model ) {
            return;
        }
        $model->title = sanitize_text_field( $title );
        $this->save_model( $model );
    }

    /** @inheritDoc */
    public function save_meta_description( $product_id, $description ) {
        $model = $this->get_model( $product_id );
        if ( ! $model ) {
            return;
        }
        $model->description = sanitize_textarea_field( $description );
        $this->save_model( $model );
    }

    /** @inheritDoc */
    public function outputs_own_meta_tags() {
        return true;
    }

    /**
     * Fetches (or lazily creates) the AIOSEO post model for a product.
     *
     * @param int $product_id
     * @return object|null
     */
    private function get_model( $product_id ) {
        $product_id = absint( $product_id );

        if ( ! $product_id || ! class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) ) {
            return null;
        }

        try {
            return \AIOSEO\Plugin\Common\Models\Post::getPost( $product_id );
        } catch ( \Throwable $e ) {
            return null;
        }
    }

    /**
     * Saves an AIOSEO post model, tolerating any runtime errors from AIOSEO's
     * own code.
     *
     * @param object $model
     * @return void
     */
    private function save_model( $model ) {
        try {
            $model->save();
        } catch ( \Throwable $e ) {
            // Nothing more we can do — AIOSEO's own model failed to persist.
        }
    }
}
