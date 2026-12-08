<?php
/**
 * SEO Meta Generator
 *
 * Core logic for the AI SEO Meta module:
 *   - Builds the AI prompt from the product's existing content.
 *   - Calls the shared Helper API (feature: 'meta') and parses the
 *     structured JSON response.
 *   - Reads/saves values through the currently active
 *     WTOFE_SEO_Meta_Provider_Registry provider (Yoast SEO, Rank Math, or
 *     All in One SEO).
 *
 * This class is intentionally self-contained. It calls only:
 *   AI_Content_Generator_For_WooCommerce_Helper  (shared API + logging)
 *   WTOFE_SEO_Meta_Provider_Registry             (active SEO plugin)
 *   Standard WordPress/WooCommerce functions
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Includes/SeoMeta
 * @since 1.1.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WTOFE_SEO_Meta_Generator {

    /** Feature key used for per-feature model/token/temperature overrides. */
    const FEATURE = 'meta';

    // -------------------------------------------------------------------------
    // Generation
    // -------------------------------------------------------------------------

    /**
     * Generates an SEO meta title & description suggestion for a product.
     *
     * Does NOT save anything — the caller (AJAX handler) previews the result
     * to the user first, matching the "generate → preview → apply" flow used
     * by every other generation feature in this plugin.
     *
     * @param int $product_id
     * @return array{title:string,description:string,model:string}|WP_Error
     */
    public static function generate( $product_id ) {
        $product_id = absint( $product_id );

        if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
            return new WP_Error( 'invalid_product', __( 'Invalid product ID.', 'ai-content-generator-for-woocommerce' ) );
        }

        $product = wc_get_product( $product_id );
        if ( ! $product ) {
            return new WP_Error( 'invalid_product', __( 'Invalid product ID.', 'ai-content-generator-for-woocommerce' ) );
        }

        $title_length = self::get_title_length();
        $desc_length  = self::get_description_length();

        $name               = $product->get_name();
        $short_description  = wp_strip_all_tags( $product->get_short_description() );
        $description        = wp_strip_all_tags( $product->get_description() );
        $categories         = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );

        if ( '' === trim( $name ) ) {
            return new WP_Error(
                'missing_title',
                __( 'Please enter a product name first — the AI needs it as a starting point.', 'ai-content-generator-for-woocommerce' )
            );
        }

        AI_Content_Generator_For_WooCommerce_Helper::log_debug(
            'Generating SEO meta title/description',
            array( 'product_id' => $product_id )
        );

        $context  = "Product Name: {$name}.";
        if ( ! empty( $short_description ) ) { $context .= ' Short Description: ' . $short_description . '.'; }
        if ( ! empty( $description ) )       { $context .= ' Description: ' . $description . '.'; }
        if ( ! empty( $categories ) )        { $context .= ' Categories: ' . implode( ', ', $categories ) . '.'; }

        $brand = self::get_brand_name();

        // Budget the primary-keyword + differentiator portion of the title so
        // that, once assembled with " – " and " | {$brand}", the final title
        // still fits within the configured target length. The AI is asked
        // for the two components separately (not a pre-formatted title
        // string) because that lets us assemble and enforce the template in
        // PHP — reliably, every time — instead of hoping the model formats
        // it correctly and always remembers to include the brand.
        $reserved_for_brand = mb_strlen( ' | ' . $brand );
        $keyword_budget     = max( 15, $title_length - $reserved_for_brand );

        $messages = array(
            array(
                'role'    => 'system',
                'content' => 'You are an SEO specialist writing meta titles and meta descriptions for e-commerce '
                    . 'product pages. '
                    . 'STRICT OUTPUT RULES: '
                    . '(1) Return ONLY a valid JSON object — no markdown, no code fences, no preamble. '
                    . '(2) The object must contain exactly three keys: "keyword" (string), "differentiator" (string), '
                    . 'and "description" (string). '
                    . '(3) Plain text only — no HTML tags, no quotation marks, no pipes (|) or dashes (– or -) inside '
                    . 'the "keyword" or "differentiator" values themselves — those characters are added separately.',
            ),
            array(
                'role'    => 'user',
                'content' => "Based on the following product information, write the components of an SEO title, plus a meta description.\n\n"
                    . $context . "\n\n"
                    . 'The SEO title will be assembled as: "keyword – differentiator | ' . $brand . "\".\n\n"
                    . "Requirements for \"keyword\": the primary product keyword/phrase a shopper would search for — "
                    . "usually close to the product name, read naturally, no keyword stuffing.\n"
                    . "Requirements for \"differentiator\": a short key benefit, feature, or differentiator (2-5 words, "
                    . "e.g. \"Free Shipping\", \"Handmade in Italy\", \"Waterproof & Lightweight\") that makes this "
                    . "product stand out — leave it as an empty string if nothing specific applies, do not invent one.\n"
                    . "Combined, \"keyword\" and \"differentiator\" together must fit within about {$keyword_budget} "
                    . "characters, since the brand name is appended separately.\n"
                    . "Requirements for \"description\": a compelling, factual summary that encourages clicks, mention the "
                    . "key benefit or use case, stay within about {$desc_length} characters (never exceed it), end with a "
                    . "complete sentence (do not cut off mid-word).",
            ),
        );

        $data = AI_Content_Generator_For_WooCommerce_Helper::call_chat_api( $messages, 300, 0.8, self::FEATURE );

        if ( is_wp_error( $data ) ) {
            return $data;
        }

        $raw_text = isset( $data['choices'][0]['message']['content'] )
            ? (string) $data['choices'][0]['message']['content']
            : '';

        $parsed = self::parse_json_response( $raw_text, $brand, $title_length, $desc_length );

        if ( is_wp_error( $parsed ) ) {
            AI_Content_Generator_For_WooCommerce_Helper::log_debug(
                'SEO meta JSON parse failed',
                array( 'product_id' => $product_id, 'raw' => $raw_text )
            );
            return $parsed;
        }

        $parsed['model'] = isset( $data['model'] ) ? (string) $data['model'] : '';

        return $parsed;
    }

    /**
     * Saves a generated (or manually edited) title & description via the
     * currently active SEO plugin provider.
     *
     * @param int    $product_id
     * @param string $title
     * @param string $description
     * @return true|WP_Error
     */
    public static function save( $product_id, $title, $description ) {
        $provider = WTOFE_SEO_Meta_Provider_Registry::get_active_provider();

        if ( ! $provider ) {
            return new WP_Error(
                'no_seo_plugin',
                __( 'No supported SEO plugin is active.', 'ai-content-generator-for-woocommerce' )
            );
        }

        $product_id = absint( $product_id );
        if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
            return new WP_Error( 'invalid_product', __( 'Invalid product ID.', 'ai-content-generator-for-woocommerce' ) );
        }

        $provider->save_meta_title( $product_id, $title );
        $provider->save_meta_description( $product_id, $description );

        AI_Content_Generator_For_WooCommerce_Helper::log_debug(
            'SEO meta saved',
            array( 'product_id' => $product_id, 'provider' => $provider->get_id() )
        );

        return true;
    }

    // -------------------------------------------------------------------------
    // Response parsing
    // -------------------------------------------------------------------------

    /**
     * Parses the AI JSON response and assembles the final SEO title from its
     * components using the enforced template:
     *
     *   {Primary Keyword} – {Differentiator} | {Brand}
     *
     * with graceful degradation when the target length doesn't leave room
     * for every segment (see ::assemble_title()).
     *
     * @param string $raw_text
     * @param string $brand
     * @param int    $title_length
     * @param int    $desc_length
     * @return array{title:string,description:string}|WP_Error
     */
    private static function parse_json_response( $raw_text, $brand, $title_length, $desc_length ) {
        $clean = preg_replace( '/^```(?:json)?\s*/i', '', trim( $raw_text ) );
        $clean = preg_replace( '/\s*```\s*$/i', '', $clean );
        $clean = trim( $clean );

        $data = json_decode( $clean, true );

        if ( ! is_array( $data ) || empty( $data['keyword'] ) ) {
            return new WP_Error(
                'json_parse_error',
                __( 'The AI returned an unexpected response format. Please try again.', 'ai-content-generator-for-woocommerce' )
            );
        }

        $keyword        = self::clean_segment( (string) $data['keyword'] );
        $differentiator = self::clean_segment( (string) ( $data['differentiator'] ?? '' ) );
        $description    = sanitize_textarea_field( (string) ( $data['description'] ?? '' ) );

        $title = self::assemble_title( $keyword, $differentiator, $brand, $title_length );

        // Hard safety trim in case the model overshoots the requested description length.
        if ( function_exists( 'mb_substr' ) && mb_strlen( $description ) > $desc_length + 25 ) {
            $description = trim( mb_substr( $description, 0, $desc_length ) ) . '…';
        }

        return array(
            'title'       => $title,
            'description' => $description,
        );
    }

    /**
     * Strips stray quotes/pipes/dashes the model may have added around a
     * component value, since those characters are supplied by the template.
     *
     * @param string $value
     * @return string
     */
    private static function clean_segment( $value ) {
        $value = sanitize_text_field( $value );
        $value = trim( $value, " \t\n\r\0\x0B\"'" );
        $value = trim( preg_replace( '/^[\-–|]+|[\-–|]+$/u', '', $value ) );
        return $value;
    }

    /**
     * Assembles the final SEO title from its components, following the
     * template:
     *
     *   {Keyword} – {Differentiator} | {Brand}
     *
     * and gracefully dropping segments — differentiator first, then brand —
     * if the full template would exceed the target length. The primary
     * keyword is never dropped or silently replaced; it is only truncated
     * as an absolute last resort.
     *
     * @param string $keyword
     * @param string $differentiator
     * @param string $brand
     * @param int    $max_length
     * @return string
     */
    public static function assemble_title( $keyword, $differentiator, $brand, $max_length ) {
        $keyword = trim( $keyword );
        if ( '' === $keyword ) {
            return trim( $brand );
        }

        $candidates = array();

        if ( '' !== $differentiator && '' !== $brand ) {
            $candidates[] = $keyword . ' – ' . $differentiator . ' | ' . $brand;
        }
        if ( '' !== $brand ) {
            $candidates[] = $keyword . ' | ' . $brand;
        }
        if ( '' !== $differentiator ) {
            $candidates[] = $keyword . ' – ' . $differentiator;
        }
        $candidates[] = $keyword;

        foreach ( $candidates as $candidate ) {
            if ( mb_strlen( $candidate ) <= $max_length ) {
                return $candidate;
            }
        }

        // Nothing fits even at keyword-only — truncate the keyword itself.
        return trim( mb_substr( $keyword, 0, $max_length ) );
    }

    // -------------------------------------------------------------------------
    // Settings helpers
    // -------------------------------------------------------------------------

    /** @return int Target maximum length (characters) for the meta title. */
    public static function get_title_length() {
        $length = (int) get_option( 'wtofe_seo_meta_title_length', 60 );
        return $length < 30 ? 60 : $length;
    }

    /** @return int Target maximum length (characters) for the meta description. */
    public static function get_description_length() {
        $length = (int) get_option( 'wtofe_seo_meta_desc_length', 155 );
        return $length < 70 ? 155 : $length;
    }

    /**
     * @return string Brand/store name used as the final segment of the SEO
     *                title template. Falls back to the site name when the
     *                admin hasn't set a custom one.
     */
    public static function get_brand_name() {
        $brand = trim( (string) get_option( 'wtofe_seo_meta_brand_name', '' ) );
        return '' !== $brand ? $brand : trim( wp_strip_all_tags( get_bloginfo( 'name' ) ) );
    }
}
