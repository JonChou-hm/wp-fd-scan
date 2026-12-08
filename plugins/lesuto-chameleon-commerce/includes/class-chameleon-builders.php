<?php
/**
 * Page-builder coexistence for the shared WordPress plugin.
 *
 * Detect an editor/preview, skip content surgery while someone is editing,
 * and register another builder's REST meta only when that builder is loaded.
 * Do not restyle Divi, Elementor, or a merchant theme from here.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Builders {

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'init', [ $this, 'register_compat' ], 20 );
        add_filter( 'get_post_metadata', [ $this, 'divi_store_page_layout' ], 10, 4 );
    }

    /** Re-entry guard while divi_store_page_layout() reads the stored value. */
    private static $reading_divi_layout = false;

    /**
     * Divi gives a page with no saved layout its site-wide default, usually a right sidebar, so
     * a Lesuto product or catalog page lost a fifth of its width to an empty sidebar column.
     * Divi reads `_et_pb_page_layout` straight from post meta (no filter of its own), so answer
     * that read with `et_no_sidebar` for pages Lesuto owns when the merchant never chose a layout.
     * Nothing is written: a layout picked in Divi's page settings always wins, and other pages
     * keep Divi's default.
     *
     * @param mixed  $value     Null unless another filter answered.
     * @param int    $object_id Post id.
     * @param string $meta_key  Requested key.
     * @param bool   $single    Single value requested.
     * @return mixed
     */
    public function divi_store_page_layout( $value, $object_id, $meta_key, $single ) {
        if ( $meta_key !== '_et_pb_page_layout' || $value !== null || self::$reading_divi_layout || is_admin() ) {
            return $value;
        }
        $object_id = (int) $object_id;
        if ( $object_id < 1 || $object_id !== (int) get_queried_object_id() || ! self::divi_is_loaded() || ! self::is_lesuto_store_page( $object_id ) ) {
            return $value;
        }
        self::$reading_divi_layout = true;
        $saved = get_post_meta( $object_id, '_et_pb_page_layout', true );
        self::$reading_divi_layout = false;
        if ( is_string( $saved ) && $saved !== '' ) {
            return $value;
        }
        return $single ? 'et_no_sidebar' : [ 'et_no_sidebar' ];
    }

    /** Catalog routes and the store pages the plugin created (typed by Pages or catalog nav). */
    private static function is_lesuto_store_page( int $post_id ): bool {
        foreach ( [ 'lesuto_product_slug', 'lesuto_collection_slug', 'lesuto_brand_slug', 'lesuto_blog_slug' ] as $var ) {
            if ( (string) get_query_var( $var, '' ) !== '' ) {
                return true;
            }
        }
        return (string) get_post_meta( $post_id, '_lesuto_page_type', true ) !== ''
            || (string) get_post_meta( $post_id, '_lesuto_type_code', true ) !== '';
    }

    /**
     * True while a shopper-facing editor or preview is rewriting the page.
     * Gutenberg wp-admin is already skipped by is_admin() on the_content filters.
     */
    public static function is_editing_or_preview(): bool {
        if ( function_exists( 'is_preview' ) && is_preview() ) {
            return true;
        }
        if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
            return true;
        }
        if ( self::divi_is_loaded() ) {
            if ( ! empty( $_GET['et_fb'] ) || ! empty( $_GET['et_pb_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                return true;
            }
            if ( function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled() ) {
                return true;
            }
            if ( function_exists( 'is_et_pb_preview' ) && is_et_pb_preview() ) {
                return true;
            }
        }
        if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) ) {
            if ( ! empty( $_GET['elementor-preview'] ) || ! empty( $_GET['elementor_library'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                return true;
            }
            $elementor = \Elementor\Plugin::$instance;
            if ( $elementor && isset( $elementor->preview ) && method_exists( $elementor->preview, 'is_preview_mode' ) && $elementor->preview->is_preview_mode() ) {
                return true;
            }
        }
        return false;
    }

    public static function divi_is_loaded(): bool {
        if ( defined( 'ET_BUILDER_VERSION' ) || defined( 'ET_CORE_VERSION' ) ) {
            return true;
        }
        if ( function_exists( 'et_setup_theme' ) ) {
            return true;
        }
        if ( function_exists( 'get_template' ) && get_template() === 'Divi' ) {
            return true;
        }
        return false;
    }

    /**
     * Divi REST-saves _et_gb_content_width without registering it. WordPress
     * rejects the save and Cart/Account fall back to classic. Only register
     * those keys when Divi is actually on the site.
     */
    public function register_compat(): void {
        if ( ! self::divi_is_loaded() ) {
            return;
        }
        $keys = [
            '_et_gb_content_width',
            '_et_pb_use_builder',
            '_et_pb_page_layout',
            '_et_pb_built_for_post_type',
        ];
        foreach ( $keys as $key ) {
            register_post_meta(
                'page',
                $key,
                [
                    'single'        => true,
                    'type'          => 'string',
                    'show_in_rest'  => true,
                    'auth_callback' => static function ( $allowed, $meta_key, $object_id ) {
                        unset( $allowed, $meta_key );
                        return current_user_can( 'edit_post', (int) $object_id );
                    },
                ]
            );
        }
    }
}
