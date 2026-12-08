<?php
/**
 * CSV Feed generator – equivalent to feeds/product.php in the PrestaShop module.
 *
 * Access via:  https://example.com/olisearch-feed/?search_engine=1
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olisearch_Feed {

    /** @var Olisearch_Engine */
    private $engine;

    /** @var string Currency symbol */
    private $currency_symbol;

    /** @var array Selected feature meta-keys */
    private $feature_keys = [];

    /** @var array Selected attribute group IDs */
    private $attribute_ids = [];

    // -------------------------------------------------------------------------
    // Entry point
    // -------------------------------------------------------------------------

    public function output(): void {
        if ( function_exists( 'set_time_limit' ) ) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Large catalogues can exceed the default time limit.
            @set_time_limit( 3600 );
        }

        // This is a public, read-only feed authenticated by a per-engine token
        // (checked below with hash_equals), not by a form nonce.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        // Resolve engine
        $engine_id = isset( $_GET['search_engine'] ) ? (int) $_GET['search_engine'] : 0;
        if ( ! $engine_id ) {
            status_header( 400 );
            echo 'NOT SEARCH ENGINE';
            return;
        }

        $this->engine = Olisearch_Engine::find( $engine_id );
        if ( ! $this->engine ) {
            status_header( 404 );
            echo 'NOT SEARCH ENGINE';
            return;
        }

        // Authenticate the request: the feed exposes the whole catalogue
        // (prices, stock, SKUs, supplier references), so it must not be
        // world-readable. A per-engine token is required.
        $token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
        if ( empty( $this->engine->feed_token ) || ! hash_equals( $this->engine->feed_token, $token ) ) {
            status_header( 403 );
            echo 'FORBIDDEN';
            return;
        }

        $this->currency_symbol = Olisearch_Tools::get_currency_symbol( $this->engine->currency );

        // Prepare feature / attribute selection
        if ( $this->engine->features_on && $this->engine->features_select !== '' ) {
            $this->feature_keys = array_filter( array_map( 'trim', explode( ',', $this->engine->features_select ) ) );
        } elseif ( $this->engine->features_on ) {
            $this->feature_keys = Olisearch_Tools::get_product_meta_keys();
        }

        if ( $this->engine->attributes_on && $this->engine->attributes_select !== '' ) {
            $this->attribute_ids = array_filter( array_map( 'intval', explode( ',', $this->engine->attributes_select ) ) );
        } elseif ( $this->engine->attributes_on ) {
            $this->attribute_ids = array_keys( Olisearch_Tools::get_attribute_groups() );
        }

        // Output headers
        if ( isset( $_SERVER['HTTPS'] ) ) {
            header( 'Strict-Transport-Security: max-age=500' );
        }
        header( 'Content-Type: text/plain; charset=utf-8' );

        $limit  = isset( $_GET['limit'] )  ? max( 0, (int) $_GET['limit'] )  : 0;
        $offset = isset( $_GET['offset'] ) ? max( 0, (int) $_GET['offset'] ) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        // offset only has effect when paginating (a limit is set); without a
        // limit the full catalogue is returned from the beginning.
        if ( $limit <= 0 ) {
            $offset = 0;
        }

        // Emit the column-name header row only on the first page so paginated
        // pages can be concatenated without repeated headers.
        if ( $offset === 0 ) {
            $this->output_header();
        }
        $this->output_rows( $limit, $offset );
    }

    // -------------------------------------------------------------------------
    // Header row
    // -------------------------------------------------------------------------

    private function output_header(): void {
        $sep = OLISEARCH_TXT_SEPARATOR;

        $cols = [
            'id', 'item_group_id', 'title', 'link',
            'description', 'alternate_description',
            'meta_keywords', 'meta_title', 'meta_description',
            'image_link', 'main_category', 'categories',
            'availability', 'brand', 'mpn', 'ean13', 'upc',
            'reference', 'supplier_reference',
            'extra_title_1', 'extra_title_2', 'tags',
        ];

        if ( $this->engine->showStock ) {
            $cols[] = 'stock_quantity';
        }

        if ( $this->engine->show_prices ) {
            $cols[] = 'discount_price';
            $cols[] = 'price';
            $cols[] = 'sale_price';
        }

        // Variation columns (for variable products)
        $cols[] = 'variation_sku';
        $cols[] = 'variation_ean13';

        // Feature columns
        foreach ( $this->feature_keys as $key ) {
            $cols[] = 'feature_' . Olisearch_Tools::slugify( $key );
        }

        // Attribute columns
        $attr_groups = Olisearch_Tools::get_attribute_groups();
        foreach ( $this->attribute_ids as $gid ) {
            if ( isset( $attr_groups[ $gid ] ) ) {
                $cols[] = 'attribute_' . $gid;
            }
        }

        // Allow other plugins to add extra columns
        $extra_cols = apply_filters( 'olisearch_feed_extra_columns', [] );
        if ( ! empty( $extra_cols ) ) {
            $cols = array_merge( $cols, $extra_cols );
        }

        // Feed is served as text/plain; every column value is already sanitized
        // via Olisearch_Tools::clean_string(), so there is no HTML context to escape.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text feed output.
        echo implode( $sep, $cols ) . PHP_EOL;
        $this->flush();
    }

    // -------------------------------------------------------------------------
    // Data rows
    // -------------------------------------------------------------------------

    private function output_rows( int $limit, int $offset ): void {
        $sep          = OLISEARCH_TXT_SEPARATOR;
        $excluded_ids = $this->engine->get_excluded_product_ids();
        $product_ids  = Olisearch_Tools::get_product_ids( $excluded_ids, $limit, $offset );
        $attr_groups  = Olisearch_Tools::get_attribute_groups();

        // Allow other plugins to inject extra data keyed by product_id
        $extra_data = apply_filters( 'olisearch_feed_extra_data', [], $product_ids );

        foreach ( $product_ids as $product_id ) {
            $product = wc_get_product( $product_id );
            if ( ! $product ) {
                continue;
            }

            // Variable products: output one consolidated row
            if ( $product->is_type( 'variable' ) ) {
                /** @var \WC_Product_Variable $product */
                $this->output_variable_row( $product, $attr_groups, $extra_data );
            } else {
                $this->output_simple_row( $product, $attr_groups, $extra_data );
            }
        }
    }

    // -------------------------------------------------------------------------
    // Simple product row
    // -------------------------------------------------------------------------

    private function output_simple_row( \WC_Product $product, array $attr_groups, array $extra_data ): void {
        $sep  = OLISEARCH_TXT_SEPARATOR;
        $pid  = $product->get_id();
        $cols = [];

        $cols[] = $pid;
        $cols[] = ''; // item_group_id – empty for simple products

        $cols = array_merge( $cols, $this->common_columns( $product ) );

        // Variation-specific (empty for simple)
        $cols[] = Olisearch_Tools::clean_string( $product->get_sku() );
        $cols[] = Olisearch_Tools::clean_string( $product->get_attribute( 'ean13' ) );

        $cols = array_merge( $cols, $this->feature_columns( $pid ) );
        $cols = array_merge( $cols, $this->attribute_columns( $product, $attr_groups ) );
        $cols = array_merge( $cols, $this->extra_columns( $pid, $extra_data ) );

        // Feed is served as text/plain; every column value is already sanitized
        // via Olisearch_Tools::clean_string(), so there is no HTML context to escape.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text feed output.
        echo implode( $sep, $cols ) . PHP_EOL;
        $this->flush();
    }

    // -------------------------------------------------------------------------
    // Variable product consolidated row (one row per variable product)
    // -------------------------------------------------------------------------

    private function output_variable_row( \WC_Product_Variable $product, array $attr_groups, array $extra_data ): void {
        $sep  = OLISEARCH_TXT_SEPARATOR;
        $pid  = $product->get_id();
        $cols = [];

        $cols[] = $pid;
        $cols[] = ''; // item_group_id – empty, same as simple products

        $cols = array_merge( $cols, $this->common_columns_variable( $product ) );

        // Collect variation SKUs and EANs
        $skus  = [];
        $eans  = [];
        $parent_sku = $product->get_sku();
        if ( $parent_sku ) {
            $skus[] = Olisearch_Tools::clean_string( $parent_sku );
        }

        foreach ( $product->get_children() as $variation_id ) {
            $variation = wc_get_product( $variation_id );
            if ( ! $variation || $variation->get_status() !== 'publish' ) {
                continue;
            }
            $vsku = $variation->get_sku();
            if ( $vsku && $vsku !== $parent_sku ) {
                $skus[] = Olisearch_Tools::clean_string( $vsku );
            }
            $vean = $variation->get_attribute( 'ean13' ) ?: get_post_meta( $variation_id, '_ean13', true ) ?: get_post_meta( $variation_id, '_global_unique_id', true );
            if ( $vean ) {
                $eans[] = Olisearch_Tools::clean_string( $vean );
            }
        }

        $cols[] = implode( OLISEARCH_CATEGORY_SEPARATOR, array_unique( $skus ) );
        $cols[] = implode( OLISEARCH_CATEGORY_SEPARATOR, array_unique( $eans ) );

        $cols = array_merge( $cols, $this->feature_columns( $pid ) );
        $cols = array_merge( $cols, $this->attribute_columns( $product, $attr_groups ) );
        $cols = array_merge( $cols, $this->extra_columns( $pid, $extra_data ) );

        // Feed is served as text/plain; every column value is already sanitized
        // via Olisearch_Tools::clean_string(), so there is no HTML context to escape.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text feed output.
        echo implode( $sep, $cols ) . PHP_EOL;
        $this->flush();
    }

    // -------------------------------------------------------------------------
    // Shared column set
    // -------------------------------------------------------------------------

    /**
     * Generates the common columns shared by all row types.
     * Columns: title, link, description, alternate_description,
     *          meta_keywords, meta_title, meta_description, image_link,
     *          main_category, categories, availability, brand,
     *          mpn, ean13, upc, reference, supplier_reference,
     *          extra_title_1, extra_title_2, tags,
     *          [stock_quantity], [discount_price, price, sale_price]
     */
    private function common_columns( \WC_Product $product, ?\WC_Product $parent = null ): array {
        $pid          = $product->get_id();
        $parent_pid   = $parent ? $parent->get_id() : $pid;
        $with_tax     = $this->engine->prices_use_tax;
        $cols         = [];

        // TITLE
        $title = Olisearch_Tools::clean_string( $product->get_name() );
        $cols[] = $title;

        // LINK
        $cols[] = Olisearch_Tools::clean_url( get_permalink( $parent_pid ) );

        // DESCRIPTION (short) and ALTERNATE_DESCRIPTION (long)
        $short = Olisearch_Tools::clean_string( $product->get_short_description() ?: ( $parent ? $parent->get_short_description() : '' ) );
        $long  = Olisearch_Tools::clean_string( $product->get_description() ?: ( $parent ? $parent->get_description() : '' ) );
        $cols[] = $short;
        $cols[] = $long;

        // META KEYWORDS / TITLE / DESCRIPTION (Yoast / RankMath / default)
        $cols[] = Olisearch_Tools::clean_string( $this->get_seo_field( $parent_pid, 'keywords' ) );
        $cols[] = Olisearch_Tools::clean_string( $this->get_seo_field( $parent_pid, 'title' ) );
        $cols[] = Olisearch_Tools::clean_string( $this->get_seo_field( $parent_pid, 'description' ) );

        // IMAGE LINK
        $cols[] = Olisearch_Tools::get_image_url( $product, $this->engine->image_size )
                  ?: ( $parent ? Olisearch_Tools::get_image_url( $parent, $this->engine->image_size ) : '' );

        // MAIN CATEGORY (from parent post)
        $cols[] = Olisearch_Tools::get_main_category( $parent_pid );

        // CATEGORIES
        $cols[] = Olisearch_Tools::get_categories_string( $parent_pid );

        // AVAILABILITY
        $cols[] = Olisearch_Tools::get_availability( $product );

        // BRAND (WooCommerce Brands plugin or post meta)
        $cols[] = Olisearch_Tools::clean_string( $this->get_brand( $parent_pid ) );

        // MPN / EAN13 / UPC / REFERENCE / SUPPLIER_REFERENCE
        $cols[] = Olisearch_Tools::clean_string( get_post_meta( $pid, '_mpn', true ) );
        $cols[] = Olisearch_Tools::clean_string( get_post_meta( $pid, '_ean13', true ) ?: get_post_meta( $pid, '_global_unique_id', true ) );
        $cols[] = Olisearch_Tools::clean_string( get_post_meta( $pid, '_upc', true ) );
        $cols[] = Olisearch_Tools::clean_string( $product->get_sku() );
        $cols[] = Olisearch_Tools::clean_string( get_post_meta( $pid, '_supplier_sku', true ) );

        // EXTRA TITLE fields
        $cols[] = Olisearch_Tools::clean_references( $title );
        $cols[] = Olisearch_Tools::split_references( $title );

        // TAGS
        $cols[] = Olisearch_Tools::get_tags_string( $parent_pid );

        // STOCK QUANTITY
        if ( $this->engine->showStock ) {
            $cols[] = $product->get_stock_quantity() ?? 0;
        }

        // PRICES
        if ( $this->engine->show_prices ) {
            $regular  = Olisearch_Tools::get_price( $product, $with_tax );
            $sale     = Olisearch_Tools::get_sale_price( $product, $with_tax );
            $discount = Olisearch_Tools::get_discount_percent( $regular, $sale );

            $cols[] = $discount;
            $cols[] = $regular > 0 ? Olisearch_Tools::format_price( $regular, $this->currency_symbol ) : '';
            $cols[] = ( $discount > 0 && $sale > 0 ) ? Olisearch_Tools::format_price( $sale, $this->currency_symbol ) : '';
        }

        return $cols;
    }

    // -------------------------------------------------------------------------
    // Common columns for variable products (consolidated from all variations)
    // -------------------------------------------------------------------------

    private function common_columns_variable( \WC_Product_Variable $product ): array {
        $pid      = $product->get_id();
        $with_tax = $this->engine->prices_use_tax;
        $cols     = [];

        // TITLE
        $title = Olisearch_Tools::clean_string( $product->get_name() );
        $cols[] = $title;

        // LINK
        $cols[] = Olisearch_Tools::clean_url( get_permalink( $pid ) );

        // DESCRIPTION
        $cols[] = Olisearch_Tools::clean_string( $product->get_short_description() );
        $cols[] = Olisearch_Tools::clean_string( $product->get_description() );

        // SEO
        $cols[] = Olisearch_Tools::clean_string( $this->get_seo_field( $pid, 'keywords' ) );
        $cols[] = Olisearch_Tools::clean_string( $this->get_seo_field( $pid, 'title' ) );
        $cols[] = Olisearch_Tools::clean_string( $this->get_seo_field( $pid, 'description' ) );

        // IMAGE
        $cols[] = Olisearch_Tools::get_image_url( $product, $this->engine->image_size ) ?: '';

        // CATEGORIES
        $cols[] = Olisearch_Tools::get_main_category( $pid );
        $cols[] = Olisearch_Tools::get_categories_string( $pid );

        // Collect published variations
        $variations = [];
        foreach ( $product->get_children() as $vid ) {
            $v = wc_get_product( $vid );
            if ( $v && $v->get_status() === 'publish' ) {
                $variations[] = $v;
            }
        }

        // AVAILABILITY – in stock if any variation has stock
        if ( ! empty( $variations ) ) {
            $any_in_stock = false;
            foreach ( $variations as $v ) {
                if ( $v->is_in_stock() ) {
                    $any_in_stock = true;
                    break;
                }
            }
            $cols[] = $any_in_stock ? 'in stock' : 'out of stock';
        } else {
            $cols[] = Olisearch_Tools::get_availability( $product );
        }

        // BRAND
        $cols[] = Olisearch_Tools::clean_string( $this->get_brand( $pid ) );

        // MPN / EAN13 / UPC / REFERENCE / SUPPLIER_REFERENCE (from parent)
        $cols[] = Olisearch_Tools::clean_string( get_post_meta( $pid, '_mpn', true ) );
        $cols[] = Olisearch_Tools::clean_string( get_post_meta( $pid, '_ean13', true ) ?: get_post_meta( $pid, '_global_unique_id', true ) );
        $cols[] = Olisearch_Tools::clean_string( get_post_meta( $pid, '_upc', true ) );
        $cols[] = Olisearch_Tools::clean_string( $product->get_sku() );
        $cols[] = Olisearch_Tools::clean_string( get_post_meta( $pid, '_supplier_sku', true ) );

        // EXTRA TITLES
        $cols[] = Olisearch_Tools::clean_references( $title );
        $cols[] = Olisearch_Tools::split_references( $title );

        // TAGS
        $cols[] = Olisearch_Tools::get_tags_string( $pid );

        // STOCK – sum of all variations
        if ( $this->engine->showStock ) {
            $total_stock = 0;
            foreach ( $variations as $v ) {
                $total_stock += (int) $v->get_stock_quantity();
            }
            $cols[] = $total_stock;
        }

        // PRICES – minimum across variations
        if ( $this->engine->show_prices ) {
            $min_regular = null;
            $min_sale    = null;
            foreach ( $variations as $v ) {
                $regular = Olisearch_Tools::get_price( $v, $with_tax );
                $sale    = Olisearch_Tools::get_sale_price( $v, $with_tax );
                if ( $min_regular === null || $regular < $min_regular ) {
                    $min_regular = $regular;
                }
                if ( $sale > 0 && ( $min_sale === null || $sale < $min_sale ) ) {
                    $min_sale = $sale;
                }
            }
            $min_regular = $min_regular ?? 0;
            $discount    = Olisearch_Tools::get_discount_percent( $min_regular, $min_sale ?? 0 );

            $cols[] = $discount;
            $cols[] = $min_regular > 0 ? Olisearch_Tools::format_price( $min_regular, $this->currency_symbol ) : '';
            $cols[] = ( $discount > 0 && $min_sale > 0 ) ? Olisearch_Tools::format_price( $min_sale, $this->currency_symbol ) : '';
        }

        return $cols;
    }

    // -------------------------------------------------------------------------
    // Feature / attribute columns
    // -------------------------------------------------------------------------

    private function feature_columns( int $product_id ): array {
        if ( empty( $this->feature_keys ) ) {
            return [];
        }
        $values = Olisearch_Tools::get_product_features( $product_id, $this->feature_keys );
        $cols   = [];
        foreach ( $this->feature_keys as $key ) {
            $cols[] = isset( $values[ $key ] )
                ? Olisearch_Tools::clean_string( str_replace( '/', '\/', $values[ $key ] ) )
                : '';
        }
        return $cols;
    }

    private function attribute_columns( \WC_Product $product, array $attr_groups ): array {
        if ( empty( $this->attribute_ids ) ) {
            return [];
        }
        $values = Olisearch_Tools::get_product_attributes( $product, $this->attribute_ids );
        $cols   = [];
        foreach ( $this->attribute_ids as $gid ) {
            $cols[] = isset( $values[ $gid ] )
                ? Olisearch_Tools::clean_string( str_replace( '/', '\/', $values[ $gid ] ) )
                : '';
        }
        return $cols;
    }

    private function extra_columns( int $product_id, array $extra_data ): array {
        $extra_cols = apply_filters( 'olisearch_feed_extra_columns', [] );
        if ( empty( $extra_cols ) ) {
            return [];
        }
        $row  = $extra_data[ $product_id ] ?? [];
        $cols = [];
        foreach ( $extra_cols as $col ) {
            $cols[] = isset( $row[ $col ] ) ? Olisearch_Tools::clean_string( $row[ $col ] ) : '';
        }
        return $cols;
    }

    // -------------------------------------------------------------------------
    // SEO / Brand helpers
    // -------------------------------------------------------------------------

    private function get_seo_field( int $post_id, string $field ): string {
        // Yoast SEO
        $map_yoast = [ 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc', 'keywords' => '_yoast_wpseo_focuskw' ];
        if ( isset( $map_yoast[ $field ] ) ) {
            $val = get_post_meta( $post_id, $map_yoast[ $field ], true );
            if ( $val ) {
                return $val;
            }
        }
        // RankMath
        $map_rank = [ 'title' => 'rank_math_title', 'description' => 'rank_math_description', 'keywords' => 'rank_math_focus_keyword' ];
        if ( isset( $map_rank[ $field ] ) ) {
            $val = get_post_meta( $post_id, $map_rank[ $field ], true );
            if ( $val ) {
                return $val;
            }
        }
        // Fallback: post title / excerpt
        if ( $field === 'title' ) {
            return get_the_title( $post_id );
        }
        if ( $field === 'description' ) {
            return get_the_excerpt( $post_id );
        }
        return '';
    }

    private function get_brand( int $product_id ): string {
        // WooCommerce Brands plugin
        $terms = get_the_terms( $product_id, 'product_brand' );
        if ( $terms && ! is_wp_error( $terms ) ) {
            return $terms[0]->name;
        }
        // Fallback: post meta
        return get_post_meta( $product_id, '_brand', true ) ?: '';
    }

    // -------------------------------------------------------------------------
    // Output flush
    // -------------------------------------------------------------------------

    private function flush(): void {
        if ( ob_get_level() > 0 ) {
            ob_flush();
        }
        flush();
    }
}
