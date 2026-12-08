<?php
/**
 * Utility / helper functions – equivalent to OLITools.php in the PrestaShop module.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olisearch_Tools {

    // -------------------------------------------------------------------------
    // Shop languages
    // -------------------------------------------------------------------------

    /**
     * Shop languages [ iso => label ]: WPML, Polylang or the WordPress locale.
     * The keys match the language the front end detects.
     */
    public static function get_languages(): array {
        $langs = [];
        // WPML
        if ( function_exists( 'icl_get_languages' ) ) {
            foreach ( icl_get_languages() as $lang ) {
                $langs[ $lang['language_code'] ] = $lang['native_name'];
            }
            return $langs;
        }
        // Polylang
        if ( function_exists( 'pll_languages_list' ) ) {
            foreach ( pll_languages_list( [ 'fields' => 'slug' ] ) as $slug ) {
                $langs[ $slug ] = strtoupper( $slug );
            }
            return $langs;
        }
        // Fallback: WordPress locale
        $locale                       = get_locale();
        $langs[ substr( $locale, 0, 2 ) ] = $locale;
        return $langs;
    }

    // -------------------------------------------------------------------------
    // String cleaning
    // -------------------------------------------------------------------------

    public static function clean_string( string $text ): string {
        // Remove HTML tags
        $text = wp_strip_all_tags( $text );
        // Decode HTML entities
        $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        // Collapse whitespace / newlines
        $text = preg_replace( '/[\r\n\t]+/', ' ', $text );
        $text = preg_replace( '/\s{2,}/', ' ', $text );
        // Remove pipe (our CSV separator)
        $text = str_replace( OLISEARCH_TXT_SEPARATOR, '', $text );
        return trim( $text );
    }

    public static function clean_url( string $url ): string {
        $url = esc_url_raw( $url );
        // Force https
        $url = str_replace( 'http://', 'https://', $url );
        return $url;
    }

    public static function slugify( string $text ): string {
        return sanitize_title( $text );
    }

    public static function escape_slashes( string $text ): string {
        return str_replace( '/', '\/', $text );
    }

    public static function split_references( string $title ): string {
        // Extract alphanumeric tokens that look like part numbers
        preg_match_all( '/[A-Z0-9]{3,}/', strtoupper( $title ), $matches );
        return implode( ' ', $matches[0] ?? [] );
    }

    public static function clean_references( string $title ): string {
        // Remove anything that looks like a reference code
        return trim( preg_replace( '/[A-Z0-9]{6,}/i', '', $title ) );
    }

    // -------------------------------------------------------------------------
    // Currency
    // -------------------------------------------------------------------------

    public static function get_currency_symbol( string $iso_code ): string {
        $currencies = get_woocommerce_currencies();
        // WooCommerce stores symbols separately
        if ( function_exists( 'get_woocommerce_currency_symbol' ) ) {
            // Temporarily switch currency for symbol lookup
            $symbols = [
                'EUR' => '€', 'USD' => '$', 'GBP' => '£', 'JPY' => '¥',
                'CHF' => 'Fr', 'CAD' => '$', 'AUD' => '$', 'MXN' => '$',
                'BRL' => 'R$', 'SEK' => 'kr', 'NOK' => 'kr', 'DKK' => 'kr',
            ];
            return $symbols[ strtoupper( $iso_code ) ] ?? $iso_code;
        }
        return $iso_code;
    }

    // -------------------------------------------------------------------------
    // Pricing
    // -------------------------------------------------------------------------

    /**
     * Returns the regular (base) price of a product, optionally including tax.
     */
    public static function get_price( \WC_Product $product, bool $with_tax ): float {
        $price = (float) $product->get_regular_price();
        if ( $price <= 0 ) {
            $price = (float) $product->get_price();
        }
        if ( $with_tax ) {
            $price = (float) wc_get_price_including_tax( $product, [ 'price' => $price ] );
        } else {
            $price = (float) wc_get_price_excluding_tax( $product, [ 'price' => $price ] );
        }
        return $price;
    }

    /**
     * Returns the sale price (or regular price if not on sale).
     */
    public static function get_sale_price( \WC_Product $product, bool $with_tax ): float {
        $sale = $product->get_sale_price();
        if ( $sale === '' || $sale === null ) {
            return self::get_price( $product, $with_tax );
        }
        $price = (float) $sale;
        if ( $with_tax ) {
            $price = (float) wc_get_price_including_tax( $product, [ 'price' => $price ] );
        } else {
            $price = (float) wc_get_price_excluding_tax( $product, [ 'price' => $price ] );
        }
        return $price;
    }

    /**
     * Calculates discount percentage between regular and sale price.
     */
    public static function get_discount_percent( float $regular, float $sale ): int {
        if ( $regular <= 0 || $sale >= $regular ) {
            return 0;
        }
        return (int) round( ( ( $regular - $sale ) / $regular ) * 100 );
    }

    /**
     * Format a float price with the given currency symbol.
     */
    public static function format_price( float $price, string $currency_symbol ): string {
        return number_format( $price, 2, '.', '' ) . ' ' . $currency_symbol;
    }

    // -------------------------------------------------------------------------
    // Product data helpers
    // -------------------------------------------------------------------------

    /**
     * Returns all published WooCommerce product IDs, excluding the given list.
     */
    public static function get_product_ids( array $excluded_ids = [], int $limit = -1, int $offset = 0 ): array {
        $args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => $limit > 0 ? $limit : -1,
            'offset'         => $offset,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ];

        if ( version_compare( WC()->version, '3.0', '>=' ) ) {
            $args['tax_query'] = [
                [
                    'taxonomy' => 'product_visibility',
                    'field'    => 'name',
                    'terms'    => 'exclude-from-catalog',
                    'operator' => 'NOT IN',
                ],
            ];
        } else {
            $args['meta_query'] = [
                [
                    'key'     => '_visibility',
                    'value'   => 'hidden',
                    'compare' => '!=',
                ],
            ];
        }
        
        if ( ! empty( $excluded_ids ) ) {
            $args['post__not_in'] = array_map( 'intval', $excluded_ids );
        }

        return get_posts( $args );
    }

    /**
     * Returns all category paths for a product as a string separated by OLISEARCH_CATEGORY_SEPARATOR.
     */
    public static function get_categories_string( int $product_id ): string {
        $terms = get_the_terms( $product_id, 'product_cat' );
        if ( ! $terms || is_wp_error( $terms ) ) {
            return '';
        }
        $paths = [];
        foreach ( $terms as $term ) {
            $paths[] = self::get_term_path( $term );
        }
        return implode( OLISEARCH_CATEGORY_SEPARATOR, $paths );
    }

    public static function get_main_category( int $product_id ): string {
        $terms = get_the_terms( $product_id, 'product_cat' );
        if ( ! $terms || is_wp_error( $terms ) ) {
            return '';
        }
        return self::clean_string( $terms[0]->name );
    }

    private static function get_term_path( \WP_Term $term ): string {
        $names = [ self::clean_string( $term->name ) ];
        $parent_id = $term->parent;
        while ( $parent_id ) {
            $parent = get_term( $parent_id, 'product_cat' );
            if ( ! $parent || is_wp_error( $parent ) ) {
                break;
            }
            array_unshift( $names, self::clean_string( $parent->name ) );
            $parent_id = $parent->parent;
        }
        return implode( ' > ', $names );
    }

    /**
     * Returns product tags as slash-separated string.
     */
    public static function get_tags_string( int $product_id ): string {
        $terms = get_the_terms( $product_id, 'product_tag' );
        if ( ! $terms || is_wp_error( $terms ) ) {
            return '';
        }
        return implode( '/', array_map( fn( $t ) => self::clean_string( $t->name ), $terms ) );
    }

    /**
     * Returns product image URL for the given size.
     */
    public static function get_image_url( \WC_Product $product, string $size = 'woocommerce_thumbnail' ): string {
        $image_id = $product->get_image_id();
        if ( ! $image_id ) {
            return '';
        }
        $src = wp_get_attachment_image_url( $image_id, $size );
        return $src ? self::clean_url( $src ) : '';
    }

    /**
     * Returns WooCommerce attribute groups: [ id => name ]
     */
    public static function get_attribute_groups(): array {
        $taxonomies = wc_get_attribute_taxonomies();
        $result     = [];
        foreach ( $taxonomies as $tax ) {
            $result[ (int) $tax->attribute_id ] = $tax->attribute_label;
        }
        return $result;
    }

    /**
     * Returns product custom fields (post meta) that are not private.
     * Equivalent to PrestaShop "features".
     */
    public static function get_product_meta_keys(): array {
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT DISTINCT meta_key FROM {$wpdb->postmeta}
             WHERE meta_key NOT LIKE '\_%'
               AND post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type='product' AND post_status='publish')
             ORDER BY meta_key ASC",
            ARRAY_A
        );
        return array_column( $rows ?: [], 'meta_key' );
    }

    /**
     * Returns attribute values for a product, keyed by attribute group id.
     */
    public static function get_product_attributes( \WC_Product $product, array $selected_ids = [] ): array {
        $result     = [];
        $attributes = $product->get_attributes();
        $groups     = self::get_attribute_groups();

        foreach ( $attributes as $key => $attr ) {
            // Find the group id
            $group_id = null;
            foreach ( $groups as $gid => $gname ) {
                if ( 'pa_' . sanitize_title( $gname ) === $key || wc_attribute_taxonomy_name_by_id( $gid ) === $key ) {
                    $group_id = $gid;
                    break;
                }
            }

            if ( $group_id === null ) {
                continue;
            }

            if ( ! empty( $selected_ids ) && ! in_array( $group_id, $selected_ids ) ) {
                continue;
            }

            if ( $attr->is_taxonomy() ) {
                $terms  = wc_get_product_terms( $product->get_id(), $key, [ 'fields' => 'names' ] );
                $result[ $group_id ] = implode( ',', $terms );
            } else {
                $result[ $group_id ] = implode( ',', $attr->get_options() );
            }
        }

        return $result;
    }

    /**
     * Returns selected post meta values for a product.
     */
    public static function get_product_features( int $product_id, array $meta_keys ): array {
        $result = [];
        foreach ( $meta_keys as $key ) {
            $val = get_post_meta( $product_id, $key, true );
            if ( $val !== '' && $val !== false ) {
                $result[ $key ] = is_array( $val ) ? implode( ', ', $val ) : (string) $val;
            }
        }
        return $result;
    }

    /**
     * Returns availability string for a WooCommerce product.
     */
    public static function get_availability( \WC_Product $product ): string {
        if ( $product->is_in_stock() ) {
            return 'in stock';
        }
        return 'out of stock';
    }
}
