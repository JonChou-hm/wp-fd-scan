<?php
// Source-to-destination mapping lookups intentionally use WordPress post meta.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
if ( ! defined( 'ABSPATH' ) ) exit;

class Multixor_Media {
    const META_SHARED          = '_multixor_shared_media';
    const META_SOURCE_BLOG     = '_multixor_source_blog_id';
    const META_SOURCE_ATTACH   = '_multixor_source_attachment_id';
    const META_SOURCE_BASE_URL = '_multixor_source_upload_baseurl';

    public static function init() {
        add_filter( 'wp_get_attachment_url', array( __CLASS__, 'filter_attachment_url' ), 9999, 2 );
        add_filter( 'wp_calculate_image_srcset', array( __CLASS__, 'filter_srcset' ), 9999, 5 );
        add_filter( 'wp_prepare_attachment_for_js', array( __CLASS__, 'filter_attachment_js' ), 9999, 3 );
    }

    public static function filter_attachment_url( $url, $attachment_id ) {
        if ( ! get_post_meta( $attachment_id, self::META_SHARED, true ) ) return $url;

        $base = get_post_meta( $attachment_id, self::META_SOURCE_BASE_URL, true );
        $file = get_post_meta( $attachment_id, '_wp_attached_file', true );

        if ( $base && $file ) {
            return trailingslashit( $base ) . ltrim( $file, '/' );
        }
        return $url;
    }

    public static function filter_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
        if ( ! is_array( $sources ) || ! get_post_meta( $attachment_id, self::META_SHARED, true ) ) return $sources;

        $base = get_post_meta( $attachment_id, self::META_SOURCE_BASE_URL, true );
        $file = isset( $image_meta['file'] ) ? $image_meta['file'] : get_post_meta( $attachment_id, '_wp_attached_file', true );
        if ( ! $base || ! $file ) return $sources;

        $dir = trailingslashit( dirname( $file ) );
        foreach ( $sources as &$source ) {
            if ( empty( $source['url'] ) ) continue;
            $name = wp_basename( wp_parse_url( $source['url'], PHP_URL_PATH ) );
            $source['url'] = trailingslashit( $base ) . ( '.' === $dir ? '' : $dir ) . $name;
        }
        unset( $source );
        return $sources;
    }

    public static function filter_attachment_js( $response, $attachment, $meta ) {
        if ( empty( $response['id'] ) || ! get_post_meta( $response['id'], self::META_SHARED, true ) ) return $response;

        $base = get_post_meta( $response['id'], self::META_SOURCE_BASE_URL, true );
        $file = get_post_meta( $response['id'], '_wp_attached_file', true );
        if ( ! $base || ! $file ) return $response;

        $dir = trailingslashit( dirname( $file ) );
        $response['url'] = trailingslashit( $base ) . ltrim( $file, '/' );

        if ( ! empty( $response['sizes'] ) && is_array( $response['sizes'] ) ) {
            foreach ( $response['sizes'] as &$size ) {
                if ( empty( $size['url'] ) ) continue;
                $name = wp_basename( wp_parse_url( $size['url'], PHP_URL_PATH ) );
                $size['url'] = trailingslashit( $base ) . ( '.' === $dir ? '' : $dir ) . $name;
            }
            unset( $size );
        }
        return $response;
    }

    public static function copy_attachment( $source_blog_id, $source_attachment_id, $destination_blog_id, $mode, $destination_parent = 0 ) {
        switch_to_blog( $source_blog_id );
        $source = get_post( $source_attachment_id );
        $source_url = wp_get_attachment_url( $source_attachment_id );
        $source_file = get_post_meta( $source_attachment_id, '_wp_attached_file', true );
        $source_meta = wp_get_attachment_metadata( $source_attachment_id );
        $source_alt = get_post_meta( $source_attachment_id, '_wp_attachment_image_alt', true );
        $uploads = wp_upload_dir();
        $source_baseurl = $uploads['baseurl'];
        restore_current_blog();

        if ( ! $source || 'attachment' !== $source->post_type ) {
            return new WP_Error( 'invalid_attachment', 'Invalid source attachment.' );
        }

        if ( 'original' === $mode ) {
            return array( 'id' => 0, 'url' => $source_url, 'source_id' => $source_attachment_id );
        }

        switch_to_blog( $destination_blog_id );

        // Reuse an existing attachment created from this exact source.
        $existing = get_posts( array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_query'     => array(
                'relation' => 'AND',
                array( 'key' => self::META_SOURCE_BLOG, 'value' => (string) $source_blog_id ),
                array( 'key' => self::META_SOURCE_ATTACH, 'value' => (string) $source_attachment_id ),
            ),
        ) );
        if ( $existing ) {
            $id = (int) $existing[0];
            $url = wp_get_attachment_url( $id );
            restore_current_blog();
            return array( 'id' => $id, 'url' => $url, 'source_id' => $source_attachment_id );
        }

        if ( 'shared' === $mode ) {
            $attachment = array(
                'post_mime_type' => $source->post_mime_type,
                'post_title'     => $source->post_title,
                'post_content'   => $source->post_content,
                'post_excerpt'   => $source->post_excerpt,
                'post_status'    => 'inherit',
                'post_parent'    => $destination_parent,
                'guid'           => $source_url,
            );
            $id = wp_insert_attachment( $attachment, false, $destination_parent, true );
            if ( is_wp_error( $id ) ) {
                restore_current_blog();
                return $id;
            }

            update_post_meta( $id, '_wp_attached_file', $source_file );
            if ( $source_meta ) update_post_meta( $id, '_wp_attachment_metadata', $source_meta );
            if ( '' !== $source_alt ) update_post_meta( $id, '_wp_attachment_image_alt', $source_alt );
            update_post_meta( $id, self::META_SHARED, 1 );
            update_post_meta( $id, self::META_SOURCE_BLOG, $source_blog_id );
            update_post_meta( $id, self::META_SOURCE_ATTACH, $source_attachment_id );
            update_post_meta( $id, self::META_SOURCE_BASE_URL, $source_baseurl );

            $url = wp_get_attachment_url( $id );
            restore_current_blog();
            return array( 'id' => (int) $id, 'url' => $url, 'source_id' => $source_attachment_id );
        }

        if ( 'duplicate' === $mode ) {
            if ( ! function_exists( 'download_url' ) ) require_once ABSPATH . 'wp-admin/includes/file.php';
            if ( ! function_exists( 'media_handle_sideload' ) ) {
                require_once ABSPATH . 'wp-admin/includes/media.php';
                require_once ABSPATH . 'wp-admin/includes/image.php';
            }

            $tmp = download_url( $source_url );
            if ( is_wp_error( $tmp ) ) {
                restore_current_blog();
                return $tmp;
            }

            $filename = wp_basename( wp_parse_url( $source_url, PHP_URL_PATH ) );
            $file_array = array( 'name' => $filename, 'tmp_name' => $tmp );
            $id = media_handle_sideload( $file_array, $destination_parent, $source->post_title, array(
                'post_excerpt' => $source->post_excerpt,
                'post_content' => $source->post_content,
            ) );

            if ( is_wp_error( $id ) ) {
                @wp_delete_file( $tmp );
                restore_current_blog();
                return $id;
            }

            if ( '' !== $source_alt ) update_post_meta( $id, '_wp_attachment_image_alt', $source_alt );
            update_post_meta( $id, self::META_SOURCE_BLOG, $source_blog_id );
            update_post_meta( $id, self::META_SOURCE_ATTACH, $source_attachment_id );
            $url = wp_get_attachment_url( $id );
            restore_current_blog();
            return array( 'id' => (int) $id, 'url' => $url, 'source_id' => $source_attachment_id );
        }

        restore_current_blog();
        return new WP_Error( 'invalid_media_mode', 'Unknown media mode.' );
    }
}
