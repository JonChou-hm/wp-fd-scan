<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FPFHACD_Scanner {

    private static $phrases        = array();
    private static $case_sensitive = false;
    private static $exact_match    = false;
    private static $scan_elementor = true;
    private static $statuses       = array( 'publish' );

    private static $exclude_types = array(
        'attachment', 'revision', 'nav_menu_item', 'custom_css',
        'customize_changeset', 'oembed_cache', 'user_request',
        'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face',
        'e-floating-buttons',
    );

    public static function init_options() {
        self::$phrases        = FPFHACD_Settings::get_active_phrases();
        self::$case_sensitive = (bool) get_option( 'fpfhacd_case_sensitive', 0 );
        self::$exact_match    = (bool) get_option( 'fpfhacd_exact_match', 0 );
        self::$scan_elementor = (bool) get_option( 'fpfhacd_include_elementor', 1 );

        self::$statuses = array( 'publish' );
        if ( get_option( 'fpfhacd_include_drafts',  0 ) ) self::$statuses[] = 'draft';
        if ( get_option( 'fpfhacd_include_private', 0 ) ) self::$statuses[] = 'private';
    }

    /**
     * Get total post count to scan.
     */
    public static function get_total_posts() {
        global $wpdb;
        $statuses = self::$statuses;
        $st_ph    = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
        $ex_ph    = implode( ',', array_fill( 0, count( self::$exclude_types ), '%s' ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $st_ph/$ex_ph contain only %s placeholders repeated per array count (standard pattern for dynamic-length IN() clauses); the actual values are still passed through $wpdb->prepare(). One-off count for a live scan run, so caching would risk scanning against stale data.
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts}
                 WHERE post_status IN ({$st_ph})
                   AND post_type NOT IN ({$ex_ph})",
                array_merge( $statuses, self::$exclude_types )
            )
        );
        // phpcs:enable
    }

    /**
     * Scan a single batch of posts (offset/limit).
     * Returns number of posts processed.
     */
    public static function scan_batch( $offset, $limit ) {
        global $wpdb;

        self::init_options();

        if ( empty( self::$phrases ) ) return 0;

        $statuses = self::$statuses;
        $st_ph    = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
        $ex_ph    = implode( ',', array_fill( 0, count( self::$exclude_types ), '%s' ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- same dynamic IN() placeholder pattern as get_total_posts(); values are merged into a single array and passed through $wpdb->prepare(). Each call scans a different offset of live content, so caching isn't applicable.
        $posts = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_title, post_type, post_status, post_content, post_excerpt
                 FROM {$wpdb->posts}
                 WHERE post_status IN ({$st_ph})
                   AND post_type NOT IN ({$ex_ph})
                 ORDER BY ID ASC
                 LIMIT %d OFFSET %d",
                array_merge( $statuses, self::$exclude_types, array( $limit, $offset ) )
            )
        );
        // phpcs:enable

        foreach ( $posts as $post ) {
            self::scan_post( $post );
        }

        return count( $posts );
    }

    /**
     * Rescan a single post by ID. Returns number of flags found for that post.
     */
    public static function scan_single_post( $post_id ) {
        self::init_options();
        if ( empty( self::$phrases ) ) return 0;

        $post = get_post( $post_id );
        if ( ! $post ) {
            // Post no longer exists — clear any stale results
            FPFHACD_DB::delete_results_for_post( $post_id );
            return 0;
        }

        self::scan_post( $post );

        // Count how many flags now exist for this post
        global $wpdb;
        $table = $wpdb->prefix . FPFHACD_TABLE;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off recount immediately after scan_post() just rewrote this post's rows; any cache would need instant invalidation anyway.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE post_id = %d",
				$post_id
			)
		);
    }

    private static function scan_post( $post ) {
        $sources = array(
            'post_content' => $post->post_content,
            'post_excerpt' => $post->post_excerpt,
            'post_title'   => $post->post_title,
        );

        // Elementor / postmeta
        if ( self::$scan_elementor ) {
            global $wpdb;

            // _elementor_data
            $elementor_data = get_post_meta( $post->ID, '_elementor_data', true );
            if ( $elementor_data ) {
                // Decode JSON entities so we can scan the raw HTML inside
                $decoded = html_entity_decode( $elementor_data, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                $sources['_elementor_data'] = $decoded;
            }

            // All other postmeta (excluding large serialised fields already covered)
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- intentionally bypasses the meta cache to pull every meta_key except a few large/known ones in a single pass; runs once per post during a scan over live content.
            $meta_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT meta_key, meta_value FROM {$wpdb->postmeta}
                     WHERE post_id = %d
                       AND meta_key NOT IN ('_elementor_data','_elementor_controls_usage','_wp_attachment_metadata')
                       AND meta_value != ''",
                    $post->ID
                )
            );
            foreach ( $meta_rows as $row ) {
                $sources[ 'meta:' . $row->meta_key ] = $row->meta_value;
            }

            // Reusable blocks referenced inside this post
            self::scan_reusable_blocks( $post->ID, $sources );
        }

        // Delete previous results for this post before inserting fresh ones.
        // This ensures manually cleaned pages automatically drop out on rescan.
        FPFHACD_DB::delete_results_for_post( $post->ID );

        foreach ( self::$phrases as $phrase ) {
            foreach ( $sources as $source_name => $content ) {
                if ( ! $content ) continue;
                $count = self::count_matches( $phrase, $content );
                if ( $count > 0 ) {
                    FPFHACD_DB::insert_result( array(
                        'post_id'     => $post->ID,
                        'post_type'   => $post->post_type,
                        'post_status' => $post->post_status,
                        'post_title'  => $post->post_title,
                        'post_url'    => get_permalink( $post->ID ),
                        'phrase'      => $phrase,
                        'match_count' => $count,
                        'source'      => $source_name,
                    ) );
                }
            }
        }
    }

    private static function scan_reusable_blocks( $post_id, &$sources ) {
        // Find wp:block references in post_content
        $post_content = get_post_field( 'post_content', $post_id );
        preg_match_all( '/wp:block\s+{"ref":(\d+)}/', $post_content, $matches );
        if ( empty( $matches[1] ) ) return;

        foreach ( array_unique( $matches[1] ) as $block_id ) {
            $block = get_post( $block_id );
            if ( $block && $block->post_content ) {
                $sources[ 'reusable_block:' . $block_id ] = $block->post_content;
            }
        }
    }

    private static function count_matches( $phrase, $content ) {
        if ( self::$exact_match ) {
            $pattern = '/\b' . preg_quote( $phrase, '/' ) . '\b/';
        } else {
            $pattern = '/' . preg_quote( $phrase, '/' ) . '/';
        }

        if ( ! self::$case_sensitive ) {
            $pattern .= 'i';
        }

        $result = preg_match_all( $pattern, $content, $m );
        return $result ? $result : 0;
    }
}