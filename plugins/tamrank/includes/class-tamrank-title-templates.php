<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class TamRank_Title_Templates {

    const OPTION = 'tam_rank_title_templates';

    const MAX_LENGTH = 500;

    const SEP_MARK = "\x1F";

    const PCT_MARK = "\x1E";

    public static function fields() {
        return array( 'title', 'description' );
    }

    public static function fixed_keys() {
        return array( 'author', 'date', 'search', '404' );
    }

    public static function is_valid_key( $key ) {
        if ( ! is_string( $key ) || '' === $key ) {
            return false;
        }
        if ( in_array( $key, self::fixed_keys(), true ) ) {
            return true;
        }

        return 1 === preg_match( '/^(?:pt|pta):[a-z0-9_-]{1,20}$/D', $key )
            || 1 === preg_match( '/^tax:[a-z0-9_-]{1,32}$/D', $key );
    }

    public static function variables() {
        return array(
            '%title%'         => __( 'Page/post title', 'tam-rank' ),
            '%sitename%'      => __( 'Site name', 'tam-rank' ),
            '%excerpt%'       => __( 'Excerpt/summary', 'tam-rank' ),
            '%date%'          => __( 'Publication date', 'tam-rank' ),
            '%category%'      => __( 'Primary category', 'tam-rank' ),
            '%tag%'           => __( 'Primary tag', 'tam-rank' ),
            '%term%'          => tamrank__( 'p8a_var_term', 'Name of the category, tag or term' ),
            '%author%'        => tamrank__( 'p8a_var_author', 'Author name' ),
            '%archive_title%' => tamrank__( 'p8a_var_archive_title', 'Archive title' ),
            '%page%'          => tamrank__( 'p8a_var_page', 'Page number (“Page 2 of 5”, empty on page 1)' ),
            '%sep%'           => tamrank__( 'p8a_var_sep', 'Title separator' ),
            '%searchphrase%'  => tamrank__( 'p8a_var_searchphrase', 'Search phrase' ),
            '%pt_plural%'     => tamrank__( 'p8a_var_pt_plural', 'Post type name (plural)' ),
        );
    }

    public static function keys() {
        $out = array();

        $attachment_pages = '0' !== (string) get_option( 'wp_attachment_pages_enabled', '1' );

        foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
            if ( ! is_post_type_viewable( $pt ) || ( 'attachment' === $pt->name && ! $attachment_pages ) ) {
                continue;
            }
            $key = 'pt:' . $pt->name;
            if ( self::is_valid_key( $key ) ) {
                $out[ $key ] = array( 'group' => 'pt', 'object' => $pt->name, 'label' => (string) $pt->labels->name );
            }
        }

        foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
            if ( ! is_taxonomy_viewable( $tax ) || ( 'post_format' === $tax->name && ! current_theme_supports( 'post-formats' ) ) ) {
                continue;
            }
            $key = 'tax:' . $tax->name;
            if ( self::is_valid_key( $key ) ) {
                $out[ $key ] = array( 'group' => 'tax', 'object' => $tax->name, 'label' => (string) $tax->labels->name );
            }
        }

        foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
            $shop = 'product' === $pt->name && function_exists( 'wc_get_page_id' ) && (int) wc_get_page_id( 'shop' ) > 0;
            if ( empty( $pt->has_archive ) && ! $shop ) {
                continue;
            }
            $key = 'pta:' . $pt->name;
            if ( self::is_valid_key( $key ) ) {
                $out[ $key ] = array( 'group' => 'pta', 'object' => $pt->name, 'label' => (string) $pt->labels->name );
            }
        }

        $fixed = array(
            'author' => tamrank__( 'p8a_ctx_author', 'Author archive' ),
            'date'   => tamrank__( 'p8a_ctx_date', 'Date archive' ),
            'search' => tamrank__( 'p8a_ctx_search', 'Search results' ),
            '404'    => tamrank__( 'p8a_ctx_404', 'Page not found (404)' ),
        );
        foreach ( $fixed as $key => $label ) {
            $out[ $key ] = array( 'group' => 'fixed', 'object' => '', 'label' => $label );
        }

        return $out;
    }

    public static function all() {
        return self::normalize( get_option( self::OPTION, array() ) );
    }

    public static function get( $key, $field ) {
        $raw = get_option( self::OPTION, array() );
        if ( ! is_array( $raw ) || ! is_string( $key ) || ! isset( $raw[ $key ] ) || ! is_array( $raw[ $key ] ) ) {
            return '';
        }
        if ( ! self::is_valid_key( $key ) || ! in_array( $field, self::fields(), true ) || ! isset( $raw[ $key ][ $field ] ) ) {
            return '';
        }

        return self::clean_text( $raw[ $key ][ $field ] );
    }

    public static function normalize( $value ) {
        if ( ! is_array( $value ) ) {
            return array();
        }

        $out = array();
        foreach ( $value as $key => $pair ) {
            if ( ! self::is_valid_key( $key ) || ! is_array( $pair ) ) {
                continue;
            }
            $clean = array();
            foreach ( self::fields() as $field ) {
                $clean[ $field ] = isset( $pair[ $field ] ) ? self::clean_text( $pair[ $field ] ) : '';
            }
            if ( '' === $clean['title'] && '' === $clean['description'] ) {
                continue;
            }
            $out[ $key ] = $clean;
        }

        return $out;
    }

    public static function sanitize( $input ) {
        $stored = self::all();
        if ( ! is_array( $input ) ) {
            return $stored;
        }

        $out = $stored;
        foreach ( $input as $key => $pair ) {
            if ( ! self::is_valid_key( $key ) ) {
                continue;
            }
            $one = self::normalize( array( $key => is_array( $pair ) ? $pair : array() ) );
            if ( isset( $one[ $key ] ) ) {
                $out[ $key ] = $one[ $key ];
            } else {
                unset( $out[ $key ] );
            }
        }

        return $out;
    }

    private static function clean_text( $value ) {
        if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
            return '';
        }
        $value = str_replace( array( self::PCT_MARK, self::SEP_MARK ), '', (string) $value );
        $value = preg_replace( '/%([a-z_]+)%/', self::PCT_MARK . '$1' . self::PCT_MARK, $value );
        $value = sanitize_text_field( (string) $value );
        $value = str_replace( self::PCT_MARK, '%', $value );

        $len = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
        if ( $len > self::MAX_LENGTH ) {
            $value = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::MAX_LENGTH, 'UTF-8' ) : substr( $value, 0, self::MAX_LENGTH );
            $value = trim( $value );
        }

        return $value;
    }

    public static function key_for_post( $post ) {
        $post = get_post( $post );
        if ( ! $post ) {
            return '';
        }
        if ( (int) get_option( 'page_for_posts' ) === (int) $post->ID && 'page' === get_option( 'show_on_front' ) ) {
            return '';
        }
        if ( self::is_shop_page( $post->ID ) ) {
            return 'pta:product';
        }

        return 'pt:' . $post->post_type;
    }

    public static function key_for_term( $term ) {
        return ( $term instanceof WP_Term ) ? 'tax:' . $term->taxonomy : '';
    }

    public static function context_for_post( $post, $page = 1, $pages = 0 ) {
        $post = get_post( $post );
        if ( ! $post ) {
            return array();
        }
        $pages = (int) $pages > 0 ? (int) $pages : substr_count( (string) $post->post_content, '<!--nextpage-->' ) + 1;

        return array(
            'kind'      => 'post',
            'post_id'   => (int) $post->ID,
            'post_type' => (string) $post->post_type,
            'page'      => max( 1, (int) $page ),
            'pages'     => max( 1, $pages ),
        );
    }

    public static function context_for_term( $term, $page = 1, $pages = 1 ) {
        if ( ! $term instanceof WP_Term ) {
            return array();
        }

        return array(
            'kind'  => 'term',
            'term'  => $term,
            'page'  => max( 1, (int) $page ),
            'pages' => max( 1, (int) $pages ),
        );
    }

    public static function context_for_archive( $key, array $args = array() ) {
        $args = array_merge(
            array( 'user_id' => 0, 'date' => '', 'search' => '', 'page' => 1, 'pages' => 1 ),
            $args
        );
        $ctx = array(
            'page'  => max( 1, (int) $args['page'] ),
            'pages' => max( 1, (int) $args['pages'] ),
        );

        if ( is_string( $key ) && 0 === strpos( $key, 'pta:' ) ) {
            return $ctx + array( 'kind' => 'pta', 'post_type' => substr( $key, 4 ) );
        }
        switch ( $key ) {
            case 'author':
                return $ctx + array( 'kind' => 'author', 'user_id' => (int) $args['user_id'] );
            case 'date':
                return $ctx + array( 'kind' => 'date', 'date' => (string) $args['date'] );
            case 'search':
                return $ctx + array( 'kind' => 'search', 'search' => (string) $args['search'] );
            case '404':
                return $ctx + array( 'kind' => '404' );
        }

        return array();
    }

    public static function current() {
        $none = array( '', array() );
        if ( ! did_action( 'wp' ) ) {
            return $none;
        }

        global $wp_query;
        $paged = max( 1, (int) get_query_var( 'paged' ) );
        $max   = ( $wp_query instanceof WP_Query ) ? max( 1, (int) $wp_query->max_num_pages ) : 1;

        if ( is_singular() ) {
            $post_id = (int) get_queried_object_id();
            $ctx     = self::context_for_post( $post_id, max( 1, (int) get_query_var( 'page' ) ) );
            return $ctx ? array( 'pt:' . $ctx['post_type'], $ctx + array( 'queried' => true ) ) : $none;
        }
        if ( is_front_page() || is_home() ) {
            return $none;
        }
        if ( tamrank_get_shop_page_id_for_context() ) {
            return array( 'pta:product', self::context_for_archive( 'pta:product', array( 'page' => $paged, 'pages' => $max ) ) + array( 'queried' => true ) );
        }
        if ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( ! $term instanceof WP_Term ) {
                return $none;
            }
            return array( self::key_for_term( $term ), self::context_for_term( $term, $paged, $max ) + array( 'queried' => true ) );
        }
        if ( is_search() ) {
            return array( 'search', self::context_for_archive( 'search', array( 'search' => get_search_query(), 'page' => $paged, 'pages' => $max ) ) + array( 'queried' => true ) );
        }
        if ( is_author() ) {
            $author = get_queried_object();
            if ( ! $author instanceof WP_User ) {
                return $none;
            }
            return array( 'author', self::context_for_archive( 'author', array( 'user_id' => $author->ID, 'page' => $paged, 'pages' => $max ) ) + array( 'queried' => true ) );
        }
        if ( is_post_type_archive() ) {
            $pt = get_queried_object();
            if ( ! $pt instanceof WP_Post_Type ) {
                return $none;
            }
            $key = 'pta:' . $pt->name;
            return array( $key, self::context_for_archive( $key, array( 'page' => $paged, 'pages' => $max ) ) + array( 'queried' => true ) );
        }
        if ( is_date() ) {
            return array( 'date', self::context_for_archive( 'date', array( 'date' => self::current_date_title(), 'page' => $paged, 'pages' => $max ) ) + array( 'queried' => true ) );
        }
        if ( is_404() ) {
            return array( '404', self::context_for_archive( '404' ) + array( 'queried' => true ) );
        }

        return $none;
    }

    private static function current_date_title() {
        if ( is_year() ) {
            return (string) get_the_date( 'Y' );
        }
        if ( is_month() ) {
            return (string) get_the_date( 'F Y' );
        }
        if ( is_day() ) {
            return (string) get_the_date();
        }

        return '';
    }

    public static function resolve_post( $post, $field, $page = 1, $pages = 0 ) {
        $key = self::key_for_post( $post );
        if ( '' === $key ) {
            return '';
        }
        $template = self::get( $key, $field );
        if ( '' === $template ) {
            return '';
        }
        if ( 'pta:product' === $key ) {
            return self::render( $template, self::context_for_archive( $key, array( 'page' => $page, 'pages' => max( 1, (int) $pages ) ) ) );
        }

        return self::render( $template, self::context_for_post( $post, $page, $pages ) );
    }

    public static function resolve_current( $field ) {
        $raw = get_option( self::OPTION, array() );
        if ( ! is_array( $raw ) || array() === $raw ) {
            return '';
        }

        list( $key, $ctx ) = self::current();
        if ( '' === $key || ! $ctx ) {
            return '';
        }
        $template = self::get( $key, $field );
        if ( '' === $template ) {
            return '';
        }

        return self::render( $template, $ctx );
    }

    public static function singular_title( $post, $page = 1, $pages = 0 ) {
        $post = get_post( $post );
        if ( ! $post ) {
            return '';
        }
        $post_id = (int) $post->ID;

        $title = get_post_meta( $post_id, '_tam_rank_meta_title', true );
        if ( ! empty( $title ) ) {
            if ( function_exists( 'tamrank_replace_dynamic_variables' ) ) {
                $title = tamrank_replace_dynamic_variables( $title, $post_id );
            }
            return wp_strip_all_tags( $title );
        }

        $template = self::get( 'pt:' . $post->post_type, 'title' );
        if ( '' !== $template ) {
            $rendered = self::render( $template, self::context_for_post( $post, $page, $pages ) );
            if ( '' !== $rendered ) {
                return $rendered;
            }
        }

        $append_site_name = (bool) get_option( 'tam_rank_append_sitename', true );
        $base             = get_the_title( $post_id );
        if ( $append_site_name ) {
            $site = get_bloginfo( 'name' );
            return ( $base && $site ) ? sprintf( '%s %s %s', $base, esc_html( tam_rank_get_title_separator() ), $site ) : $base;
        }

        return $base;
    }

    public static function effective_post_title( $post ) {
        $post = get_post( $post );
        if ( ! $post ) {
            return '';
        }
        $post_id = (int) $post->ID;

        if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) === $post_id ) {
            $blog = get_option( 'tam_rank_blog_title' );
            if ( ! empty( $blog ) ) {
                return wp_strip_all_tags( $blog );
            }
            return get_the_title( $post_id );
        }

        if ( self::is_shop_page( $post_id ) ) {
            $title = get_post_meta( $post_id, '_tam_rank_meta_title', true );
            if ( ! empty( $title ) ) {
                if ( function_exists( 'tamrank_replace_dynamic_variables' ) ) {
                    $title = tamrank_replace_dynamic_variables( $title, $post_id );
                }
                return wp_strip_all_tags( $title );
            }
            return self::resolve_post( $post_id, 'title' );
        }

        return self::singular_title( $post );
    }

    public static function effective_post_description( $post ) {
        $post = get_post( $post );
        if ( ! $post ) {
            return '';
        }
        $post_id = (int) $post->ID;
        $desc    = '';

        $is_posts_page = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) === $post_id;
        if ( ! $is_posts_page ) {
            $desc = get_post_meta( $post_id, '_tam_rank_meta_description', true );
            if ( ! empty( $desc ) && function_exists( 'tamrank_replace_dynamic_variables' ) ) {
                $desc = tamrank_replace_dynamic_variables( $desc, $post_id );
            }
            if ( empty( $desc ) ) {
                $desc = self::resolve_post( $post_id, 'description' );
            }
        }
        if ( empty( $desc ) ) {
            $desc = get_option( 'tam_rank_default_description', '' );
            $desc = is_string( $desc ) ? $desc : '';
        }

        return wp_strip_all_tags( (string) $desc );
    }

    public static function render( $template, array $context ) {
        $template = is_string( $template ) ? $template : '';
        if ( '' === trim( $template ) || empty( $context['kind'] ) ) {
            return '';
        }

        $known  = self::variables();
        $values = array();
        $text   = preg_replace_callback(
            '/%([a-z_]+)%/',
            static function ( $m ) use ( $known, $context, &$values ) {
                $token = $m[0];
                if ( ! isset( $known[ $token ] ) ) {
                    return $token;
                }
                if ( ! array_key_exists( $token, $values ) ) {
                    $values[ $token ] = self::value( $m[1], $context );
                }
                return $values[ $token ];
            },
            $template
        );

        $text = wp_strip_all_tags( (string) $text );
        $text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

        $mark = preg_quote( self::SEP_MARK, '/' );
        $text = (string) preg_replace( '/' . $mark . '(?:\s*' . $mark . ')+/u', self::SEP_MARK, $text );
        $text = trim( (string) preg_replace( '/^(?:\s*' . $mark . '\s*)+|(?:\s*' . $mark . '\s*)+$/u', '', $text ) );
        $text = str_replace( self::SEP_MARK, esc_html( tam_rank_get_title_separator() ), $text );

        return trim( $text );
    }

    private static function value( $name, array $context ) {
        $kind    = (string) $context['kind'];
        $post_id = isset( $context['post_id'] ) ? (int) $context['post_id'] : 0;
        $term    = ( isset( $context['term'] ) && $context['term'] instanceof WP_Term ) ? $context['term'] : null;
        $queried = ! empty( $context['queried'] );

        switch ( $name ) {
            case 'sep':
                return self::SEP_MARK;

            case 'sitename':
                return (string) get_bloginfo( 'name' );

            case 'title':
                if ( 'post' === $kind ) {
                    return $post_id ? (string) get_the_title( $post_id ) : '';
                }
                return self::value( 'archive_title', $context );

            case 'archive_title':
                switch ( $kind ) {
                    case 'term':
                        return $term ? self::term_name( $term, $queried ) : '';
                    case 'pta':
                        return self::post_type_plural( isset( $context['post_type'] ) ? $context['post_type'] : '', $queried );
                    case 'author':
                        return self::value( 'author', $context );
                    case 'date':
                        return isset( $context['date'] ) ? (string) $context['date'] : '';
                    case 'search':
                        $phrase = isset( $context['search'] ) ? (string) $context['search'] : '';
                        /* translators: %s: search query string */
                        return sprintf( tamrank_page__( 'Search results for “%s”', __( 'Search results for “%s”', 'tam-rank' ) ), $phrase );
                }
                return '';

            case 'term':
                return ( 'term' === $kind && $term ) ? self::term_name( $term, $queried ) : '';

            case 'excerpt':
                if ( 'post' === $kind ) {
                    return $post_id ? (string) tamrank_get_post_excerpt( $post_id ) : '';
                }
                if ( 'term' === $kind && $term ) {
                    return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $term->description ) ) );
                }
                return '';

            case 'date':
                if ( 'post' === $kind ) {
                    return $post_id ? (string) get_the_date( '', $post_id ) : '';
                }
                return 'date' === $kind && isset( $context['date'] ) ? (string) $context['date'] : '';

            case 'category':
                if ( 'post' === $kind ) {
                    $primary = $post_id ? tamrank_get_primary_category_term( $post_id, 'category' ) : null;
                    return $primary ? (string) $primary->name : '';
                }
                return ( 'term' === $kind && $term && 'category' === $term->taxonomy ) ? self::term_name( $term, $queried ) : '';

            case 'tag':
                if ( 'post' === $kind ) {
                    return $post_id ? (string) tamrank_get_primary_tag( $post_id ) : '';
                }
                return ( 'term' === $kind && $term && 'post_tag' === $term->taxonomy ) ? self::term_name( $term, $queried ) : '';

            case 'author':
                if ( 'post' === $kind ) {
                    $post = $post_id ? get_post( $post_id ) : null;
                    return $post ? (string) get_the_author_meta( 'display_name', (int) $post->post_author ) : '';
                }
                if ( 'author' === $kind ) {
                    $user = ! empty( $context['user_id'] ) ? get_userdata( (int) $context['user_id'] ) : false;
                    return $user ? (string) $user->display_name : '';
                }
                return '';

            case 'searchphrase':
                return 'search' === $kind && isset( $context['search'] ) ? (string) $context['search'] : '';

            case 'pt_plural':
                if ( 'post' === $kind ) {
                    return self::post_type_plural( isset( $context['post_type'] ) ? $context['post_type'] : get_post_type( $post_id ), false );
                }
                if ( 'pta' === $kind ) {
                    return self::post_type_plural( isset( $context['post_type'] ) ? $context['post_type'] : '', $queried );
                }
                return '';

            case 'page':
                $page  = isset( $context['page'] ) ? (int) $context['page'] : 1;
                $pages = isset( $context['pages'] ) ? (int) $context['pages'] : 1;
                if ( $page < 2 ) {
                    return '';
                }
                /* translators: 1: current page number, 2: total number of pages */
                return sprintf( tamrank_page__( 'Page %1$d of %2$d', __( 'Page %1$d of %2$d', 'tam-rank' ) ), $page, max( $page, $pages ) );
        }

        return '';
    }

    private static function term_name( WP_Term $term, $queried ) {
        if ( $queried && did_action( 'wp' ) && (int) get_queried_object_id() === (int) $term->term_id ) {
            if ( is_category() ) {
                return (string) single_cat_title( '', false );
            }
            if ( is_tag() ) {
                return (string) single_tag_title( '', false );
            }
            if ( is_tax() ) {
                return (string) single_term_title( '', false );
            }
        }

        return (string) $term->name;
    }

    private static function post_type_plural( $post_type, $queried ) {
        $object = $post_type ? get_post_type_object( (string) $post_type ) : null;
        if ( ! $object ) {
            return '';
        }
        if ( $queried && did_action( 'wp' ) && is_post_type_archive( $object->name ) ) {
            return (string) post_type_archive_title( '', false );
        }

        return (string) $object->labels->name;
    }

    private static function is_shop_page( $post_id ) {
        if ( ! function_exists( 'wc_get_page_id' ) ) {
            return false;
        }
        $shop_id = (int) wc_get_page_id( 'shop' );

        return $shop_id > 0 && $shop_id === (int) $post_id && 'page' === get_post_type( $shop_id );
    }
}
