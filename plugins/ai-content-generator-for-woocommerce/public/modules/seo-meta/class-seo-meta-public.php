<?php
/**
 * AI SEO Meta – Public Module
 *
 * The currently supported provider (Yoast SEO) already prints its own
 * <title> and <meta name="description"> tags on the frontend from the same
 * postmeta this module writes to, so there is nothing for this class to
 * output today.
 *
 * It exists as a placeholder/extension point for a future SEO provider that
 * does NOT render its own meta tags (a provider's
 * WTOFE_SEO_Meta_Provider_Interface::outputs_own_meta_tags() would return
 * false in that case) — this module would then be responsible for printing
 * the tags itself, without ever duplicating output next to an active SEO
 * plugin's own tags.
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Public/Modules/SeoMeta
 * @since 1.1.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WTOFE_SEO_Meta_Public {

    /**
     * Registers hooks for this module. Called once from the main plugin
     * bootstrap.
     */
    public static function register_hooks() {
        add_filter( 'pre_get_document_title', array( __CLASS__, 'maybe_filter_document_title' ) );
        add_action( 'wp_head', array( __CLASS__, 'maybe_output_meta_description' ), 1 );
    }

    /**
     * Filters the document <title> — only when the active provider does not
     * already render its own. Yoast SEO, Rank Math, and All in One SEO — the
     * only providers today — all self-output, so this filter is a no-op
     * for every currently supported plugin and simply returns the
     * unmodified value.
     *
     * @param string $title
     * @return string
     */
    public static function maybe_filter_document_title( $title ) {
        if ( ! is_singular( 'product' ) ) {
            return $title;
        }

        $provider = self::get_self_output_provider();
        if ( ! $provider ) {
            return $title;
        }

        $seo_title = $provider->get_meta_title( get_the_ID() );
        return $seo_title ? $seo_title : $title;
    }

    /**
     * Prints the meta description tag ourselves — only when the active
     * provider does not already render its own.
     */
    public static function maybe_output_meta_description() {
        if ( ! is_singular( 'product' ) ) {
            return;
        }

        $provider = self::get_self_output_provider();
        if ( ! $provider ) {
            return;
        }

        $description = $provider->get_meta_description( get_the_ID() );
        if ( $description ) {
            echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
        }
    }

    /**
     * Returns the active provider only if it needs US to output its meta
     * tags (i.e. it does not print its own). Returns null otherwise so
     * callers can bail out with a single check.
     *
     * @return WTOFE_SEO_Meta_Provider_Interface|null
     */
    private static function get_self_output_provider() {
        $provider = WTOFE_SEO_Meta_Provider_Registry::get_active_provider();
        if ( $provider && ! $provider->outputs_own_meta_tags() ) {
            return $provider;
        }
        return null;
    }
}
