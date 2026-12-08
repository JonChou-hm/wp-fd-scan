<?php
// Source-to-destination mapping lookups intentionally use WordPress post meta.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
if ( ! defined( 'ABSPATH' ) ) exit;

class Multixor_Copier {
    const META_SOURCE_BLOG = '_multixor_source_blog_id';
    const META_SOURCE_POST = '_multixor_source_post_id';
    const META_BATCH       = '_multixor_copy_batch_id';

    private $media_map = array();

    public function copy( $source_blog_id, $source_post_id, array $destination_blog_ids, array $options ) {
        $batch_id = wp_generate_uuid4();
        $results = array();

        switch_to_blog( $source_blog_id );
        $source = get_post( $source_post_id );
        if ( ! $source ) {
            restore_current_blog();
            return new WP_Error( 'source_missing', 'Source content not found.' );
        }

        $source_meta = get_post_meta( $source_post_id );
        $source_taxonomies = get_object_taxonomies( $source->post_type );
        $featured_id = get_post_thumbnail_id( $source_post_id );
        $detected_elementor = ! empty( $source_meta['_elementor_data'][0] ) || 'builder' === ( $source_meta['_elementor_edit_mode'][0] ?? '' );
        $elementor_mode = $options['elementor'] ?? 'auto';
        $is_elementor = 'force' === $elementor_mode || ( 'standard' !== $elementor_mode && $detected_elementor );
        restore_current_blog();

        foreach ( $destination_blog_ids as $dest_blog_id ) {
            $dest_blog_id = (int) $dest_blog_id;
            if ( $dest_blog_id === (int) $source_blog_id ) continue;
            $this->media_map = array();

            $result = $this->copy_to_site( $source_blog_id, $source, $source_meta, $source_taxonomies, $featured_id, $is_elementor, $dest_blog_id, $options, $batch_id );
            $results[ $dest_blog_id ] = is_wp_error( $result ) ? array( 'ok' => false, 'error' => $result->get_error_message() ) : array( 'ok' => true, 'post_id' => $result );
        }

        Multixor_Logger::add( array(
            'time'        => current_time( 'mysql', true ),
            'batch_id'    => $batch_id,
            'source_blog' => (int) $source_blog_id,
            'source_post' => (int) $source_post_id,
            'results'     => $results,
        ) );

        return array( 'batch_id' => $batch_id, 'results' => $results );
    }

    private function copy_to_site( $source_blog_id, $source, $source_meta, $taxonomies, $featured_id, $is_elementor, $dest_blog_id, $options, $batch_id ) {
        switch_to_blog( $dest_blog_id );

        $existing = get_posts( array(
            'post_type'      => $source->post_type,
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_query'     => array(
                'relation' => 'AND',
                array( 'key' => self::META_SOURCE_BLOG, 'value' => (string) $source_blog_id ),
                array( 'key' => self::META_SOURCE_POST, 'value' => (string) $source->ID ),
            ),
        ) );

        $behavior = $options['existing'] ?? 'update';

        // Product duplicate prevention: if tracking metadata is missing, reuse an exact SKU match.
        if ( ! $existing && 'product' === $source->post_type && 'create' !== $behavior ) {
            $source_sku = '';
            switch_to_blog( $source_blog_id );
            $source_sku = (string) get_post_meta( $source->ID, '_sku', true );
            restore_current_blog();
            switch_to_blog( $dest_blog_id );
            if ( $source_sku && function_exists( 'wc_get_product_id_by_sku' ) ) {
                $sku_id = (int) wc_get_product_id_by_sku( $source_sku );
                if ( $sku_id && 'product' === get_post_type( $sku_id ) ) $existing = array( $sku_id );
            }
        }

        if ( $existing && 'skip' === $behavior ) {
            $id = (int) $existing[0];
            restore_current_blog();
            return $id;
        }

        $postarr = array(
            'post_type'      => $source->post_type,
            'post_title'     => $source->post_title,
            'post_content'   => $source->post_content,
            'post_excerpt'   => $source->post_excerpt,
            'post_status'    => ( 'same' === ( $options['status'] ?? 'same' ) ) ? $source->post_status : sanitize_key( $options['status'] ),
            'post_name'      => ( 'title' === ( $options['slug_mode'] ?? 'source' ) ) ? sanitize_title( $source->post_title ) : $source->post_name,
            'comment_status' => $source->comment_status,
            'ping_status'    => $source->ping_status,
            'menu_order'     => $source->menu_order,
            'post_date'      => ! empty( $options['keep_date'] ) ? $source->post_date : current_time( 'mysql' ),
            'post_date_gmt'  => ! empty( $options['keep_date'] ) ? $source->post_date_gmt : current_time( 'mysql', true ),
        );

        if ( $existing && 'update' === $behavior ) {
            $postarr['ID'] = (int) $existing[0];
            $existing_post = get_post( $postarr['ID'] );

            if ( $existing_post ) {
                if ( array_key_exists( 'sync_title', $options ) && empty( $options['sync_title'] ) ) {
                    $postarr['post_title'] = $existing_post->post_title;
                }
                if ( array_key_exists( 'sync_content', $options ) && empty( $options['sync_content'] ) ) {
                    $postarr['post_content'] = $existing_post->post_content;
                }
                if ( array_key_exists( 'sync_excerpt', $options ) && empty( $options['sync_excerpt'] ) ) {
                    $postarr['post_excerpt'] = $existing_post->post_excerpt;
                }
                if ( array_key_exists( 'sync_status', $options ) && empty( $options['sync_status'] ) ) {
                    $postarr['post_status'] = $existing_post->post_status;
                }
                if ( array_key_exists( 'sync_slug', $options ) && empty( $options['sync_slug'] ) ) {
                    $postarr['post_name'] = $existing_post->post_name;
                }
            }

            if ( 'existing' === ( $options['slug_mode'] ?? 'source' ) ) {
                if ( $existing_post ) $postarr['post_name'] = $existing_post->post_name;
            }
            $dest_post_id = wp_update_post( wp_slash( $postarr ), true );
        } else {
            $dest_post_id = wp_insert_post( wp_slash( $postarr ), true );
        }

        if ( is_wp_error( $dest_post_id ) ) {
            restore_current_blog();
            return $dest_post_id;
        }

        update_post_meta( $dest_post_id, self::META_SOURCE_BLOG, $source_blog_id );
        update_post_meta( $dest_post_id, self::META_SOURCE_POST, $source->ID );
        update_post_meta( $dest_post_id, self::META_BATCH, $batch_id );
        restore_current_blog();

        // Featured image first so Elementor dynamic featured-image references work.
        if ( ! empty( $options['featured'] ) && $featured_id ) {
            $mapped = $this->map_attachment( $source_blog_id, $featured_id, $dest_blog_id, $options['media_mode'], $dest_post_id );
            if ( ! is_wp_error( $mapped ) && ! empty( $mapped['id'] ) ) {
                switch_to_blog( $dest_blog_id );
                set_post_thumbnail( $dest_post_id, $mapped['id'] );
                restore_current_blog();
            }
        }

        if ( ! empty( $options['meta'] ) ) {
            $this->copy_meta( $source_blog_id, $source->ID, $source_meta, $dest_blog_id, $dest_post_id, $options, $is_elementor );
        }

        if ( ! empty( $options['taxonomies'] ) ) {
            $this->copy_taxonomies( $source_blog_id, $source->ID, $dest_blog_id, $dest_post_id, $taxonomies );
        }

        // WooCommerce products are copied explicitly only when the selected source item is a product.
        // This includes product gallery media and all variations for variable products.
        if ( 'product' === $source->post_type ) {
            $this->copy_product_gallery( $source_blog_id, $source->ID, $dest_blog_id, $dest_post_id, $options );
            $this->copy_product_variations( $source_blog_id, $source->ID, $dest_blog_id, $dest_post_id, $options, $batch_id );
            switch_to_blog( $dest_blog_id );
            if ( function_exists( 'wc_delete_product_transients' ) ) wc_delete_product_transients( $dest_post_id );
            if ( function_exists( 'wc_get_product' ) ) {
                $dest_product = wc_get_product( $dest_post_id );
                if ( $dest_product ) $dest_product->save();
            }
            restore_current_blog();
        }

        if ( $is_elementor && ! empty( $options['elementor_regenerate'] ) ) {
            switch_to_blog( $dest_blog_id );
            try {
                if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
                    $css_file = new \Elementor\Core\Files\CSS\Post( $dest_post_id );
                    $css_file->update();
                } elseif ( class_exists( '\Elementor\Plugin' ) ) {
                    \Elementor\Plugin::$instance->files_manager->clear_cache();
                }
            } catch ( Throwable $e ) {
                // Non-fatal; content copy has already completed.
            }
            clean_post_cache( $dest_post_id );
            restore_current_blog();
        }

        return (int) $dest_post_id;
    }

    private function copy_meta( $source_blog_id, $source_post_id, $source_meta, $dest_blog_id, $dest_post_id, $options, $is_elementor ) {
        $excluded = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_thumbnail_id', '_product_image_gallery', self::META_SOURCE_BLOG, self::META_SOURCE_POST, self::META_BATCH );

        $acf_keys = array();
        if ( ! empty( $options['sync_acf'] ) && ( $options['meta_mode'] ?? 'all' ) !== 'all' ) {
            switch_to_blog( $source_blog_id );
            if ( function_exists( 'get_field_objects' ) ) {
                $fields = get_field_objects( $source_post_id, false, false );
                if ( is_array( $fields ) ) {
                    foreach ( $fields as $field ) {
                        if ( empty( $field['name'] ) ) continue;
                        $acf_keys[] = (string) $field['name'];
                        $acf_keys[] = '_' . (string) $field['name'];
                    }
                }
            }
            restore_current_blog();
        }

        switch_to_blog( $dest_blog_id );
        foreach ( $source_meta as $key => $values ) {
            if ( in_array( $key, $excluded, true ) ) continue;
            if ( ! $this->should_copy_meta_key( $key, $options, $acf_keys, $is_elementor ) ) continue;
            delete_post_meta( $dest_post_id, $key );

            foreach ( $values as $raw ) {
                $value = maybe_unserialize( $raw );

                if ( '_elementor_data' === $key && is_string( $value ) ) {
                    $value = $this->remap_elementor_json( $source_blog_id, $value, $dest_blog_id, $options['media_mode'], $dest_post_id, ! empty( $options['elementor_dynamic'] ) );
                }

                add_post_meta( $dest_post_id, $key, wp_slash( $value ) );
            }
        }
        restore_current_blog();
    }

    private function should_copy_meta_key( $key, $options, $acf_keys, $is_elementor ) {
        $mode = $options['meta_mode'] ?? 'all';

        // Manual copy and "all meta" mode keep the existing behavior.
        if ( 'all' === $mode ) return true;

        // Elementor's own post metadata must remain together when Elementor sync is enabled.
        if ( $is_elementor && 0 === strpos( $key, '_elementor_' ) ) return true;

        if ( ! empty( $options['sync_acf'] ) && in_array( $key, (array) $acf_keys, true ) ) return true;

        if ( ! empty( $options['sync_rank_math'] ) && 0 === strpos( $key, 'rank_math_' ) ) return true;

        if ( ! empty( $options['sync_yoast'] ) && 0 === strpos( $key, '_yoast_wpseo_' ) ) return true;

        // Crocoblock / JetEngine / JetWooBuilder commonly use these prefixes.
        if ( ! empty( $options['sync_jet'] ) ) {
            foreach ( array( '_jet_', 'jet_', '_jetwoo', 'jetwoo', '_jet_woo', 'jet_woo' ) as $prefix ) {
                if ( 0 === strpos( $key, $prefix ) ) return true;
            }
        }

        // WooCommerce product/variation data outside the explicitly handled gallery.
        if ( ! empty( $options['sync_woo_extra'] ) ) {
            foreach ( array(
                '_sku','_price','_regular_price','_sale_price','_sale_price_dates_',
                '_stock','_stock_status','_manage_stock','_backorders','_sold_individually',
                '_virtual','_downloadable','_download_','_weight','_length','_width','_height',
                '_tax_','_product_','_variation_','_wc_'
            ) as $prefix ) {
                if ( 0 === strpos( $key, $prefix ) ) return true;
            }
        }

        // Individually selected metadata keys discovered from the master source site.
        if ( ! empty( $options['selected_meta_keys'] ) && in_array( $key, (array) $options['selected_meta_keys'], true ) ) return true;

        // User-defined exact keys or wildcard prefixes, one per line or comma-separated.
        $custom = (string) ( $options['custom_meta_patterns'] ?? '' );
        if ( '' !== trim( $custom ) ) {
            $patterns = preg_split( '/[\r\n,]+/', $custom );
            foreach ( (array) $patterns as $pattern ) {
                $pattern = trim( $pattern );
                if ( '' === $pattern ) continue;

                if ( '*' === substr( $pattern, -1 ) ) {
                    $prefix = substr( $pattern, 0, -1 );
                    if ( '' !== $prefix && 0 === strpos( $key, $prefix ) ) return true;
                } elseif ( $key === $pattern ) {
                    return true;
                }
            }
        }

        return false;
    }

    private function copy_taxonomies( $source_blog_id, $source_post_id, $dest_blog_id, $dest_post_id, $taxonomies ) {
        switch_to_blog( $source_blog_id );
        $source_terms = array();
        foreach ( $taxonomies as $taxonomy ) {
            $terms = wp_get_object_terms( $source_post_id, $taxonomy );
            if ( ! is_wp_error( $terms ) ) $source_terms[ $taxonomy ] = $terms;
        }
        restore_current_blog();

        switch_to_blog( $dest_blog_id );
        foreach ( $source_terms as $taxonomy => $terms ) {
            if ( ! taxonomy_exists( $taxonomy ) ) continue;
            $ids = array();
            foreach ( $terms as $term ) {
                $existing = term_exists( $term->slug, $taxonomy );
                if ( ! $existing ) {
                    $existing = wp_insert_term( $term->name, $taxonomy, array( 'slug' => $term->slug, 'description' => $term->description ) );
                }
                if ( ! is_wp_error( $existing ) ) $ids[] = (int) ( is_array( $existing ) ? $existing['term_id'] : $existing );
            }
            wp_set_object_terms( $dest_post_id, $ids, $taxonomy, false );
        }
        restore_current_blog();
    }

    private function remap_elementor_json( $source_blog_id, $json, $dest_blog_id, $media_mode, $dest_post_id, $remap_dynamic = true ) {
        $data = json_decode( $json, true );
        if ( JSON_ERROR_NONE !== json_last_error() ) return $json;

        $walk = function ( &$node ) use ( &$walk, $source_blog_id, $dest_blog_id, $media_mode, $dest_post_id, $remap_dynamic ) {
            if ( ! is_array( $node ) ) return;

            // Elementor media controls normally store an attachment ID beside its URL.
            if ( isset( $node['id'], $node['url'] ) && is_numeric( $node['id'] ) && is_string( $node['url'] ) ) {
                $source_attachment_id = (int) $node['id'];
                switch_to_blog( $source_blog_id );
                $is_attachment = 'attachment' === get_post_type( $source_attachment_id );
                restore_current_blog();

                if ( $is_attachment ) {
                    $mapped = $this->map_attachment( $source_blog_id, $source_attachment_id, $dest_blog_id, $media_mode, $dest_post_id );
                    if ( ! is_wp_error( $mapped ) ) {
                        if ( ! empty( $mapped['id'] ) ) $node['id'] = $mapped['id'];
                        if ( ! empty( $mapped['url'] ) ) $node['url'] = $mapped['url'];
                    }
                }
            }

            foreach ( $node as $key => &$child ) {
                if ( $remap_dynamic && is_string( $key ) ) {
                    $child = $this->remap_elementor_dynamic_value( $key, $child, $source_blog_id, $dest_blog_id );
                }
                if ( is_array( $child ) ) $walk( $child );
            }
            unset( $child );
        };

        $walk( $data );
        return wp_json_encode( $data );
    }

    /**
     * Remap Elementor query references which are site-local IDs.
     * This covers common Posts/Products/Loop query controls such as
     * query_include_term_ids, categories, product_ids and posts_ids.
     */
    private function remap_elementor_dynamic_value( $key, $value, $source_blog_id, $dest_blog_id ) {
        $key = strtolower( (string) $key );

        $is_term_key = (bool) preg_match( '/(?:^|_)(?:term|terms|category|categories|cat|tag|tags|taxonomy)(?:_|$)/', $key );
        $is_post_key = (bool) preg_match( '/(?:posts?_ids?|products?_ids?|product_ids?|manual_selection|include_ids|exclude_ids)$/', $key );

        // Elementor Pro commonly uses these exact query keys.
        if ( in_array( $key, array( 'query_include_term_ids', 'query_exclude_term_ids' ), true ) ) $is_term_key = true;
        if ( in_array( $key, array( 'query_posts_ids', 'query_exclude_ids', 'query_include_ids' ), true ) ) $is_post_key = true;

        if ( ! $is_term_key && ! $is_post_key ) {
            // Also support values formatted as taxonomy:123.
            if ( is_string( $value ) && preg_match( '/^([a-z0-9_\-]+):(\d+)$/i', $value, $m ) ) {
                $mapped = $this->map_term_id( $source_blog_id, (int) $m[2], $dest_blog_id, $m[1] );
                return $mapped ? $m[1] . ':' . $mapped : '';
            }
            return $value;
        }

        $mapper = $is_term_key ? 'map_term_id' : 'map_post_id';

        if ( is_array( $value ) ) {
            $mapped_value = array();
            foreach ( $value as $index => $item ) {
                if ( is_numeric( $item ) ) {
                    $mapped_id = $this->{$mapper}( $source_blog_id, (int) $item, $dest_blog_id );
                    if ( $mapped_id ) $mapped_value[] = $mapped_id;
                } elseif ( is_string( $item ) && preg_match( '/^([a-z0-9_\-]+):(\d+)$/i', $item, $m ) && $is_term_key ) {
                    $mapped_id = $this->map_term_id( $source_blog_id, (int) $m[2], $dest_blog_id, $m[1] );
                    if ( $mapped_id ) $mapped_value[] = $m[1] . ':' . $mapped_id;
                } else {
                    // Preserve non-ID configuration values exactly as Elementor stored them.
                    $mapped_value[ $index ] = $item;
                }
            }
            return array_values( $mapped_value );
        }

        if ( is_numeric( $value ) ) {
            $mapped_id = $this->{$mapper}( $source_blog_id, (int) $value, $dest_blog_id );
            return $mapped_id ?: '';
        }

        // Some controls serialize multiple IDs as a comma-separated string.
        if ( is_string( $value ) && preg_match( '/^\s*\d+(?:\s*,\s*\d+)+\s*$/', $value ) ) {
            $ids = array_map( 'intval', preg_split( '/\s*,\s*/', trim( $value ) ) );
            $ids = array_values( array_filter( array_map( function ( $id ) use ( $mapper, $source_blog_id, $dest_blog_id ) {
                return $this->{$mapper}( $source_blog_id, $id, $dest_blog_id );
            }, $ids ) ) );
            return implode( ',', $ids );
        }

        return $value;
    }

    private function map_term_id( $source_blog_id, $source_term_id, $dest_blog_id, $forced_taxonomy = '' ) {
        $source_term_id = (int) $source_term_id;
        if ( ! $source_term_id ) return $source_term_id;

        switch_to_blog( $source_blog_id );
        $term = $forced_taxonomy ? get_term( $source_term_id, $forced_taxonomy ) : get_term( $source_term_id );
        restore_current_blog();

        if ( ! $term || is_wp_error( $term ) ) return $source_term_id;

        switch_to_blog( $dest_blog_id );
        $exists = taxonomy_exists( $term->taxonomy ) ? term_exists( $term->slug, $term->taxonomy ) : false;
        restore_current_blog();

        // Dynamic query references are reference-only. Never create terms or
        // reuse a source-site ID on the destination because IDs are site-local.
        if ( ! $exists || is_wp_error( $exists ) ) return 0;
        return (int) ( is_array( $exists ) ? $exists['term_id'] : $exists );
    }

    private function map_post_id( $source_blog_id, $source_post_id, $dest_blog_id ) {
        $source_post_id = (int) $source_post_id;
        if ( ! $source_post_id ) return $source_post_id;

        switch_to_blog( $source_blog_id );
        $source_post = get_post( $source_post_id );
        $sku = '';
        if ( $source_post && 'product' === $source_post->post_type && function_exists( 'wc_get_product' ) ) {
            $product = wc_get_product( $source_post_id );
            if ( $product ) $sku = (string) $product->get_sku();
        }
        restore_current_blog();

        if ( ! $source_post ) return $source_post_id;

        switch_to_blog( $dest_blog_id );
        $mapped = 0;

        // Prefer our own source relationship when the referenced object was copied previously.
        $tracked = get_posts( array(
            'post_type'      => $source_post->post_type,
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_query'     => array(
                'relation' => 'AND',
                array( 'key' => self::META_SOURCE_BLOG, 'value' => (string) $source_blog_id ),
                array( 'key' => self::META_SOURCE_POST, 'value' => (string) $source_post_id ),
            ),
        ) );
        if ( $tracked ) $mapped = (int) $tracked[0];

        // WooCommerce products are most reliably matched between regional sites by SKU.
        if ( ! $mapped && $sku && function_exists( 'wc_get_product_id_by_sku' ) ) {
            $mapped = (int) wc_get_product_id_by_sku( $sku );
        }

        // Generic fallback: same post type + same slug.
        if ( ! $mapped && $source_post->post_name ) {
            $found = get_page_by_path( $source_post->post_name, OBJECT, $source_post->post_type );
            if ( $found ) $mapped = (int) $found->ID;
        }
        restore_current_blog();

        // Referenced content is never copied implicitly. If there is no existing
        // destination match, return 0 instead of the source ID. This prevents a
        // page copy from creating products or accidentally querying an unrelated
        // destination object that happens to share the same numeric ID.
        return $mapped ?: 0;
    }


    public function copy_terms( $source_blog_id, $taxonomy, array $source_term_ids, array $destination_blog_ids, array $options ) {
        $batch_id = wp_generate_uuid4();
        $results = array();

        foreach ( $destination_blog_ids as $dest_blog_id ) {
            $results[ (int) $dest_blog_id ] = array();
            foreach ( $source_term_ids as $source_term_id ) {
                $result = $this->copy_term_to_site( $source_blog_id, $taxonomy, (int) $source_term_id, (int) $dest_blog_id, $options );
                $results[ (int) $dest_blog_id ][ (int) $source_term_id ] = is_wp_error( $result )
                    ? array( 'ok' => false, 'error' => $result->get_error_message() )
                    : array( 'ok' => true, 'term_id' => (int) $result );
            }
        }

        Multixor_Logger::add( array(
            'time'        => current_time( 'mysql', true ),
            'batch_id'    => $batch_id,
            'source_blog' => (int) $source_blog_id,
            'source_post' => 0,
            'results'     => $results,
        ) );
        return array( 'batch_id' => $batch_id, 'results' => $results );
    }

    private function copy_term_to_site( $source_blog_id, $taxonomy, $source_term_id, $dest_blog_id, $options ) {
        switch_to_blog( $source_blog_id );
        $term = get_term( $source_term_id, $taxonomy );
        $term_meta = get_term_meta( $source_term_id );
        $source_parent_id = ( $term && ! is_wp_error( $term ) ) ? (int) $term->parent : 0;
        restore_current_blog();
        if ( ! $term || is_wp_error( $term ) ) return new WP_Error( 'source_term_missing', 'Source term not found.' );

        $dest_parent_id = 0;
        if ( $source_parent_id ) {
            $parent_result = $this->copy_term_to_site( $source_blog_id, $taxonomy, $source_parent_id, $dest_blog_id, $options );
            if ( ! is_wp_error( $parent_result ) ) $dest_parent_id = (int) $parent_result;
        }

        switch_to_blog( $dest_blog_id );
        if ( ! taxonomy_exists( $taxonomy ) ) {
            restore_current_blog();
            return new WP_Error( 'taxonomy_missing', 'Destination taxonomy does not exist.' );
        }

        $existing = term_exists( $term->slug, $taxonomy );
        if ( $existing ) {
            $dest_term_id = (int) ( is_array( $existing ) ? $existing['term_id'] : $existing );
            wp_update_term( $dest_term_id, $taxonomy, array(
                'name'        => $term->name,
                'slug'        => $term->slug,
                'description' => $term->description,
                'parent'      => $dest_parent_id,
            ) );
        } else {
            $created = wp_insert_term( $term->name, $taxonomy, array(
                'slug'        => $term->slug,
                'description' => $term->description,
                'parent'      => $dest_parent_id,
            ) );
            if ( is_wp_error( $created ) ) {
                restore_current_blog();
                return $created;
            }
            $dest_term_id = (int) $created['term_id'];
        }
        restore_current_blog();

        // Copy term metadata. WooCommerce category thumbnail IDs are remapped as media.
        switch_to_blog( $dest_blog_id );
        foreach ( $term_meta as $key => $values ) {
            delete_term_meta( $dest_term_id, $key );
            foreach ( $values as $raw ) {
                $value = maybe_unserialize( $raw );
                if ( 'thumbnail_id' === $key && is_numeric( $value ) && (int) $value ) {
                    restore_current_blog();
                    $mapped = $this->map_attachment( $source_blog_id, (int) $value, $dest_blog_id, $options['media_mode'] ?? 'duplicate', 0 );
                    switch_to_blog( $dest_blog_id );
                    if ( ! is_wp_error( $mapped ) && ! empty( $mapped['id'] ) ) $value = (int) $mapped['id'];
                }
                add_term_meta( $dest_term_id, $key, wp_slash( $value ) );
            }
        }
        restore_current_blog();
        return $dest_term_id;
    }

    private function copy_product_gallery( $source_blog_id, $source_product_id, $dest_blog_id, $dest_product_id, $options ) {
        switch_to_blog( $source_blog_id );
        $gallery = (string) get_post_meta( $source_product_id, '_product_image_gallery', true );
        restore_current_blog();
        if ( '' === $gallery ) {
            switch_to_blog( $dest_blog_id );
            delete_post_meta( $dest_product_id, '_product_image_gallery' );
            restore_current_blog();
            return;
        }

        $mapped_ids = array();
        foreach ( array_filter( array_map( 'absint', explode( ',', $gallery ) ) ) as $attachment_id ) {
            $mapped = $this->map_attachment( $source_blog_id, $attachment_id, $dest_blog_id, $options['media_mode'] ?? 'duplicate', $dest_product_id );
            if ( ! is_wp_error( $mapped ) && ! empty( $mapped['id'] ) ) $mapped_ids[] = (int) $mapped['id'];
        }
        switch_to_blog( $dest_blog_id );
        update_post_meta( $dest_product_id, '_product_image_gallery', implode( ',', $mapped_ids ) );
        restore_current_blog();
    }

    private function copy_product_variations( $source_blog_id, $source_product_id, $dest_blog_id, $dest_product_id, $options, $batch_id ) {
        switch_to_blog( $source_blog_id );
        $variation_ids = get_posts( array(
            'post_type'      => 'product_variation',
            'post_status'    => array( 'publish', 'private', 'draft' ),
            'post_parent'    => $source_product_id,
            'posts_per_page' => -1,
            'orderby'        => 'menu_order ID',
            'order'          => 'ASC',
            'fields'         => 'ids',
        ) );
        restore_current_blog();

        foreach ( $variation_ids as $source_variation_id ) {
            switch_to_blog( $source_blog_id );
            $variation = get_post( $source_variation_id );
            $meta = get_post_meta( $source_variation_id );
            $thumb = get_post_thumbnail_id( $source_variation_id );
            $sku = (string) get_post_meta( $source_variation_id, '_sku', true );
            restore_current_blog();
            if ( ! $variation ) continue;

            switch_to_blog( $dest_blog_id );
            $existing_id = 0;
            if ( $sku && function_exists( 'wc_get_product_id_by_sku' ) ) $existing_id = (int) wc_get_product_id_by_sku( $sku );
            if ( $existing_id && 'product_variation' !== get_post_type( $existing_id ) ) $existing_id = 0;
            if ( ! $existing_id ) {
                $tracked = get_posts( array(
                    'post_type' => 'product_variation', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids',
                    'meta_query' => array(
                        array( 'key' => self::META_SOURCE_BLOG, 'value' => (string) $source_blog_id ),
                        array( 'key' => self::META_SOURCE_POST, 'value' => (string) $source_variation_id ),
                    ),
                ) );
                if ( $tracked ) $existing_id = (int) $tracked[0];
            }

            $arr = array(
                'post_type'      => 'product_variation',
                'post_parent'    => $dest_product_id,
                'post_status'    => $variation->post_status,
                'post_title'     => $variation->post_title,
                'post_name'      => $variation->post_name,
                'menu_order'     => $variation->menu_order,
                'post_excerpt'   => $variation->post_excerpt,
            );
            if ( $existing_id ) $arr['ID'] = $existing_id;
            $dest_variation_id = $existing_id ? wp_update_post( wp_slash( $arr ), true ) : wp_insert_post( wp_slash( $arr ), true );
            if ( is_wp_error( $dest_variation_id ) ) { restore_current_blog(); continue; }

            update_post_meta( $dest_variation_id, self::META_SOURCE_BLOG, $source_blog_id );
            update_post_meta( $dest_variation_id, self::META_SOURCE_POST, $source_variation_id );
            update_post_meta( $dest_variation_id, self::META_BATCH, $batch_id );
            $excluded = array( '_edit_lock', '_edit_last', '_thumbnail_id', self::META_SOURCE_BLOG, self::META_SOURCE_POST, self::META_BATCH );
            foreach ( $meta as $key => $values ) {
                if ( in_array( $key, $excluded, true ) ) continue;
                delete_post_meta( $dest_variation_id, $key );
                foreach ( $values as $raw ) add_post_meta( $dest_variation_id, $key, wp_slash( maybe_unserialize( $raw ) ) );
            }
            restore_current_blog();

            if ( $thumb ) {
                $mapped = $this->map_attachment( $source_blog_id, $thumb, $dest_blog_id, $options['media_mode'] ?? 'duplicate', $dest_variation_id );
                if ( ! is_wp_error( $mapped ) && ! empty( $mapped['id'] ) ) {
                    switch_to_blog( $dest_blog_id ); set_post_thumbnail( $dest_variation_id, $mapped['id'] ); restore_current_blog();
                }
            }
        }

        switch_to_blog( $dest_blog_id );
        if ( function_exists( 'WC_Product_Variable' ) ) {
            try { WC_Product_Variable::sync( $dest_product_id ); } catch ( Throwable $e ) {}
        }
        restore_current_blog();
    }

    private function map_attachment( $source_blog_id, $source_attachment_id, $dest_blog_id, $mode, $dest_post_id ) {
        if ( isset( $this->media_map[ $source_attachment_id ] ) ) return $this->media_map[ $source_attachment_id ];
        $mapped = Multixor_Media::copy_attachment( $source_blog_id, $source_attachment_id, $dest_blog_id, $mode, $dest_post_id );
        if ( ! is_wp_error( $mapped ) ) $this->media_map[ $source_attachment_id ] = $mapped;
        return $mapped;
    }
}
