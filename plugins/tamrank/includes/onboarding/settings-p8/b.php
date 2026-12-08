<?php
/** TamRank settings takeover, P8b: posts and terms kept out of the sitemap (#23) (1.3.14). */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class TamRank_Settings_P8b {

    /** Post and term meta "keep out of the sitemap" (TamRank_Sitemap::EXCLUDE_META). */
    const META = '_tam_rank_exclude_from_sitemap';

    /** Per-object backup of META from before the takeover; '' = it was not set. */
    const BACKUP_KEY = '_tamrank_sitemap_exclude_backup';

    /**
     * The source's exclusion lists.
     * @param string $plugin yoast|rankmath|aioseo.
     * @return array{posts:int[],terms:int[]}|null Null when the source has no list.
     */
    private static function source_ids( $plugin ) {
        $posts = array();
        $terms = array();

        if ( 'rankmath' === $plugin ) {
            $settings = get_option( 'rank-math-options-sitemap', array() );
            $settings = is_array( $settings ) ? $settings : array();
            $posts    = wp_parse_id_list( isset( $settings['exclude_posts'] ) ? (string) $settings['exclude_posts'] : '' );
            $terms    = wp_parse_id_list( isset( $settings['exclude_terms'] ) ? (string) $settings['exclude_terms'] : '' );
        } elseif ( 'aioseo' === $plugin ) {
            $options  = TamRank_Settings_P8::aioseo_blob( get_option( 'aioseo_options' ) );
            $advanced = isset( $options['sitemap']['general']['advancedSettings'] ) && is_array( $options['sitemap']['general']['advancedSettings'] )
                ? $options['sitemap']['general']['advancedSettings']
                : array();
            $posts    = self::aioseo_ids( isset( $advanced['excludePosts'] ) ? $advanced['excludePosts'] : array() );
            $terms    = self::aioseo_ids( isset( $advanced['excludeTerms'] ) ? $advanced['excludeTerms'] : array() );
        }

        $posts = array_values( array_filter( array_unique( array_map( 'intval', $posts ) ) ) );
        $terms = array_values( array_filter( array_unique( array_map( 'intval', $terms ) ) ) );

        if ( empty( $posts ) && empty( $terms ) ) {
            return null;
        }

        return array( 'posts' => $posts, 'terms' => $terms );
    }

    /**
     * IDs of one AIOSEO exclusion list, read the way AIOSEO reads it.
     * @param mixed $items Numbers, JSON strings with "value", or decoded arrays.
     * @return int[]
     */
    private static function aioseo_ids( $items ) {
        $ids = array();
        foreach ( (array) $items as $item ) {
            if ( is_numeric( $item ) ) {
                $ids[] = (int) $item;
                continue;
            }
            if ( is_string( $item ) ) {
                $item = json_decode( html_entity_decode( $item, ENT_QUOTES, 'UTF-8' ), true );
            } elseif ( is_object( $item ) ) {
                $item = (array) $item;
            }
            if ( is_array( $item ) && isset( $item['value'] ) && is_numeric( $item['value'] ) ) {
                $ids[] = (int) $item['value'];
            }
        }

        return $ids;
    }

    /**
     * May this ID carry the meta?
     * @param int $id
     * @return bool
     */
    private static function post_exists( $id ) {
        $post = get_post( (int) $id );
        return $post instanceof WP_Post && 'attachment' !== $post->post_type && 'revision' !== $post->post_type;
    }

    /**
     * @param int $id
     * @return bool
     */
    private static function term_exists( $id ) {
        $term = get_term( (int) $id );
        return $term instanceof WP_Term;
    }

    /**
     * Hand the lists to write_sitemap() and drop the 'exclusions' gap: TamRank has the setting now.
     * @param array  $config
     * @param string $plugin
     * @return array
     */
    public static function read_sitemap( array $config, $plugin ) {
        if ( ! isset( $config['unmappable'] ) || ! in_array( 'exclusions', (array) $config['unmappable'], true ) ) {
            return $config;
        }

        $config['unmappable'] = array_values( array_diff( (array) $config['unmappable'], array( 'exclusions' ) ) );

        $ids = self::source_ids( $plugin );
        if ( null !== $ids ) {
            $config['exclusions'] = $ids;
        }

        return $config;
    }

    /**
     * Set the meta on every listed post and term, with a backup per object.
     * @param array  $report
     * @param array  $source_config
     * @param string $plugin
     * @return array
     */
    public static function write_sitemap( array $report, array $source_config, $plugin ) {
        if ( empty( $source_config['exclusions'] ) || ! is_array( $source_config['exclusions'] ) ) {
            return $report;
        }
        $ids = $source_config['exclusions'];

        $hold = class_exists( 'TamRank_Sitemap' );
        if ( $hold ) {
            TamRank_Sitemap::$hold_exclusion_clear = true;
        }

        $result = array(
            'posts'         => 0,
            'terms'         => 0,
            'missing_posts' => array(),
            'missing_terms' => array(),
        );
        $written = 0;

        foreach ( isset( $ids['posts'] ) ? (array) $ids['posts'] : array() as $id ) {
            $id = (int) $id;
            if ( ! self::post_exists( $id ) ) {
                $result['missing_posts'][] = $id;
                continue;
            }
            $state = self::apply( 'post', $id );
            $written += 'written' === $state ? 1 : 0;
            $result['posts'] += 'off' === $state ? 0 : 1;
        }

        foreach ( isset( $ids['terms'] ) ? (array) $ids['terms'] : array() as $id ) {
            $id = (int) $id;
            if ( ! self::term_exists( $id ) ) {
                $result['missing_terms'][] = $id;
                continue;
            }
            $state = self::apply( 'term', $id );
            $written += 'written' === $state ? 1 : 0;
            $result['terms'] += 'off' === $state ? 0 : 1;
        }

        if ( $hold ) {
            TamRank_Sitemap::$hold_exclusion_clear = false;
        }
        if ( $written > 0 && function_exists( 'tam_rank_flush_sitemap_transients' ) ) {
            tam_rank_flush_sitemap_transients();
        }

        $report['exclusions'] = $result;

        return $report;
    }

    /**
     * Flag one object, unless an earlier run already did.
     * @param string $type post|term.
     * @param int    $id
     * @return string 'written', 'kept' (flagged already) or 'off' (taken over
     */
    private static function apply( $type, $id ) {
        $get = 'post' === $type ? 'get_post_meta' : 'get_term_meta';
        $add = 'post' === $type ? 'add_post_meta' : 'add_term_meta';
        $set = 'post' === $type ? 'update_post_meta' : 'update_term_meta';

        $current = (string) $get( $id, self::META, true );

        if ( metadata_exists( $type, $id, self::BACKUP_KEY ) ) {
            return '1' === $current ? 'kept' : 'off';
        }
        if ( '1' === $current ) {
            return 'kept';
        }

        $add( $id, self::BACKUP_KEY, $current, true );
        $set( $id, self::META, '1' );

        return 'written';
    }

    /**
     * The wizard's sitemap card counts every listed post and term that exists.
     * @param array  $counts
     * @param string $plugin
     * @return array
     */
    public static function category_counts( array $counts, $plugin ) {
        $ids = self::source_ids( (string) $plugin );
        if ( null === $ids || ! isset( $counts['sitemap_config'] ) ) {
            return $counts;
        }

        $n = 0;
        foreach ( $ids['posts'] as $id ) {
            $n += self::post_exists( $id ) ? 1 : 0;
        }
        foreach ( $ids['terms'] as $id ) {
            $n += self::term_exists( $id ) ? 1 : 0;
        }
        $counts['sitemap_config'] = (int) $counts['sitemap_config'] + $n;

        return $counts;
    }

    /**
     * "N posts and M terms kept out of the sitemap", plus a line per kind of ID that no longer exists.
     * @param string[] $lines
     * @param array    $sitemap
     * @return string[]
     */
    public static function sitemap_report_lines( array $lines, array $sitemap ) {
        if ( empty( $sitemap['exclusions'] ) || ! is_array( $sitemap['exclusions'] ) ) {
            return $lines;
        }
        $ex = $sitemap['exclusions'];

        $posts = isset( $ex['posts'] ) ? (int) $ex['posts'] : 0;
        $terms = isset( $ex['terms'] ) ? (int) $ex['terms'] : 0;

        $parts = array();
        if ( $posts > 0 ) {
            $parts[] = 1 === $posts
                ? tamrank__( 'sitemap_exclusions_posts_one', '1 post' )
                : sprintf( tamrank__( 'sitemap_exclusions_posts', '%d posts' ), $posts );
        }
        if ( $terms > 0 ) {
            $parts[] = 1 === $terms
                ? tamrank__( 'sitemap_exclusions_terms_one', '1 term' )
                : sprintf( tamrank__( 'sitemap_exclusions_terms', '%d terms' ), $terms );
        }
        if ( 2 === count( $parts ) ) {
            /* translators: 1: "3 posts", 2: "2 terms". */
            $lines[] = sprintf( tamrank__( 'report_sitemap_exclusions_both', '%1$s and %2$s kept out of the sitemap, as in your old plugin. They can still be found in search results.' ), $parts[0], $parts[1] );
        } elseif ( 1 === count( $parts ) ) {
            /* translators: %s: "3 posts" or "2 terms". */
            $lines[] = sprintf( tamrank__( 'report_sitemap_exclusions_one', '%s kept out of the sitemap, as in your old plugin. They can still be found in search results.' ), $parts[0] );
        }

        if ( ! empty( $ex['missing_posts'] ) ) {
            $lines[] = sprintf(
                tamrank__( 'report_sitemap_exclusions_missing_posts', 'Not taken over, because these posts no longer exist on this site (ID): %s' ),
                implode( ', ', array_map( 'intval', (array) $ex['missing_posts'] ) )
            );
        }
        if ( ! empty( $ex['missing_terms'] ) ) {
            $lines[] = sprintf(
                tamrank__( 'report_sitemap_exclusions_missing_terms', 'Not taken over, because these terms no longer exist on this site (ID): %s' ),
                implode( ', ', array_map( 'intval', (array) $ex['missing_terms'] ) )
            );
        }

        return $lines;
    }

    /**
     * Put META back on every object the takeover flagged, then drop the backup.
     * @return void
     */
    public static function rollback() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- admin-context rollback read of the backup markers this package wrote; the key is bound through prepare(); caching not applicable.
        $post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::BACKUP_KEY ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- same, on core termmeta.
        $term_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s", self::BACKUP_KEY ) );

        if ( empty( $post_ids ) && empty( $term_ids ) ) {
            return;
        }

        $hold = class_exists( 'TamRank_Sitemap' );
        if ( $hold ) {
            TamRank_Sitemap::$hold_exclusion_clear = true;
        }

        foreach ( array_map( 'intval', $post_ids ) as $id ) {
            $before = (string) get_post_meta( $id, self::BACKUP_KEY, true );
            if ( '' === $before ) {
                delete_post_meta( $id, self::META );
            } else {
                update_post_meta( $id, self::META, $before );
            }
            delete_post_meta( $id, self::BACKUP_KEY );
        }

        foreach ( array_map( 'intval', $term_ids ) as $id ) {
            $before = (string) get_term_meta( $id, self::BACKUP_KEY, true );
            if ( '' === $before ) {
                delete_term_meta( $id, self::META );
            } else {
                update_term_meta( $id, self::META, $before );
            }
            delete_term_meta( $id, self::BACKUP_KEY );
        }

        if ( $hold ) {
            TamRank_Sitemap::$hold_exclusion_clear = false;
        }
        if ( function_exists( 'tam_rank_flush_sitemap_transients' ) ) {
            tam_rank_flush_sitemap_transients();
        }
    }
}
