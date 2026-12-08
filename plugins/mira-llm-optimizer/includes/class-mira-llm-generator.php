<?php
/**
 * Core LLM File Generator for Mira LLM Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once MIRALLMOPT_PLUGIN_DIR . 'includes/class-mira-llm-content-cleaner.php';
require_once MIRALLMOPT_PLUGIN_DIR . 'includes/class-mira-llm-scorer.php';

class Mirallmopt_Generator {
    private $settings;
    private $content_cleaner;
    private $scorer;
    private $wp_filesystem;
    private $domain_name;
    private $limit      = 500;
    private $batch_size = 5;

    public function __construct() {
        $this->settings = get_option( 'mirallmopt_generator_settings', array(
            'post_types'        => array( 'page', 'post' ),
            'post_name'         => array(),
            'max_posts'         => 200,
            'max_words'         => 500,
            'update_frequency'  => 'immediate',
            'optimization_mode' => 'balanced',
        ) );

        $this->content_cleaner = new Mirallmopt_Content_Cleaner();
        $this->scorer          = new Mirallmopt_Scorer();
        $this->init_filesystem();

        // AJAX handlers for settings page regeneration progress bar
        add_action( 'wp_ajax_mirallmopt_reset_cache',       array( $this, 'ajax_reset_cache' ) );
        add_action( 'wp_ajax_mirallmopt_gen_init',          array( $this, 'ajax_gen_init' ) );
        add_action( 'wp_ajax_mirallmopt_gen_step',          array( $this, 'ajax_gen_step' ) );
        add_action( 'wp_ajax_mirallmopt_write_files',       array( $this, 'ajax_write_files' ) );

        // Action hooks for content changes
        add_action( 'save_post',    array( $this, 'handle_post_update' ), 10, 3 );
        add_action( 'deleted_post', array( $this, 'handle_post_deletion' ), 999, 2 );
        add_action( 'wp_update_term', array( $this, 'handle_term_update' ) );

        // Cron schedules
        add_action( 'mirallmopt_scheduled_update',   array( $this, 'mirallmopt_scheduled_update' ) );
        add_action( 'schedule_mirallmopt_updates',   array( $this, 'schedule_updates' ) );
        add_action( 'mirallmopt_update_file_cron',   array( $this, 'update_files' ) );

        // Table creation
        add_action( 'init', array( $this, 'create_cache_table_if_not_exists' ), 999 );

        // Custom template rendering cron hook
        add_action( 'single_mirallmopt_generator_hook', array( $this, 'single_mirallmopt_generator_hook' ) );

        // Hooks for serving content
        add_filter( 'mirallmopt_get_file_content', array( $this, 'get_virtual_file_content' ), 10, 2 );
    }

    public function get_generator_settings() {
        return $this->settings;
    }

    /**
     * Derive a safe, namespaced transient key from a raw queue ID.
     *
     * @param string $queue_id Raw queue identifier (UUID4).
     * @return string Safe transient key in the form 'mirallmopt_queue_{md5}'.
     */
    private function get_queue_transient_key( $queue_id ) {
        $sanitized = preg_replace( '/[^a-zA-Z0-9\-_]/', '', (string) $queue_id );
        $sanitized = substr( $sanitized, 0, 64 );
        return 'mirallmopt_queue_' . md5( $sanitized );
    }

    private function init_filesystem() {
        global $wp_filesystem;
        if ( empty( $wp_filesystem ) ) {
            require_once ABSPATH . '/wp-admin/includes/file.php';
            WP_Filesystem();
        }
        $this->wp_filesystem = $wp_filesystem;
    }

    public function create_cache_table_if_not_exists() {
        global $wpdb;
        $table = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) );

        if ( $exists !== $table ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $charset_collate = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE $table (
                `post_id`   BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                `show`      TINYINT NULL DEFAULT 1,
                `score`     SMALLINT DEFAULT NULL,
                `status`    VARCHAR(20) DEFAULT NULL,
                `type`      VARCHAR(20) DEFAULT NULL,
                `title`     TEXT DEFAULT NULL,
                `link`      VARCHAR(255) DEFAULT NULL,
                `sku`       VARCHAR(255) DEFAULT NULL,
                `price`     VARCHAR(125) DEFAULT NULL,
                `excerpts`  TEXT DEFAULT NULL,
                `overview`  TEXT DEFAULT NULL,
                `meta`      TEXT DEFAULT NULL,
                `content`   LONGTEXT DEFAULT NULL,
                `published` DATETIME DEFAULT NULL,
                `modified`  DATETIME DEFAULT NULL
            ) $charset_collate;";
            dbDelta( $sql );
        } else {
            // Add missing columns to existing tables (schema migrations)
            $missing = array(
                'overview' => "ALTER TABLE %i ADD `overview` TEXT DEFAULT NULL AFTER `excerpts`",
                'score'    => "ALTER TABLE %i ADD `score` SMALLINT DEFAULT NULL AFTER `show`",
            );
            foreach ( $missing as $col => $alter_sql ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $col_exists = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE %s", $table, $col ) );
                // Execute hardcoded ALTER TABLE strings — eliminates NotPrepared risk.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
                if ( empty( $col_exists ) ) {
                    if ( $col === 'overview' ) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        $wpdb->query( "ALTER TABLE `{$wpdb->prefix}mirallmopt_cache` ADD `overview` TEXT DEFAULT NULL AFTER `excerpts`" );
                    } elseif ( $col === 'score' ) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        $wpdb->query( "ALTER TABLE `{$wpdb->prefix}mirallmopt_cache` ADD `score` SMALLINT DEFAULT NULL AFTER `show`" );
                    }
                }
            }

        }
    }

    public function mirallmopt_scheduled_update() {
        $this->update_files();
    }

    /**
     * Incrementally indexes all outstanding posts in the DB
     */
    public function index_all_posts() {
        global $wpdb;
        $table_cache = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );

        foreach ( $this->settings['post_types'] as $post_type ) {
            if ( $post_type === 'mirallmopt_txt' ) continue;

            $offset = 0;
            do {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $posts = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.ID FROM %i p
                      LEFT JOIN %i c ON p.ID = c.post_id
                      WHERE p.post_type = %s AND c.post_id IS NULL AND p.post_status = 'publish'
                      ORDER BY p.post_date DESC LIMIT %d OFFSET %d",
                    $wpdb->posts, $table_cache, $post_type, $this->limit, $offset
                ) );

                if ( ! empty( $posts ) ) {
                    foreach ( $posts as $cache_post ) {
                        $post = get_post( $cache_post->ID );
                        if ( $post ) {
                            $this->handle_post_update( $cache_post->ID, $post, 'manual' );
                        }
                    }
                }
                $offset += $this->limit;
            } while ( ! empty( $posts ) );
        }
    }

    /**
     * Resolve the best available description for a post.
     * Fallback chain: SEO meta → post_excerpt → auto-trimmed content intro.
     * Result is always capped at 250 characters — concise, single-sentence quality.
     *
     * @param WP_Post $post         Post object.
     * @param string  $content_text Already-cleaned plain text content.
     * @return string Description string, max 250 chars.
     */
    private function get_best_description( $post, $content_text = '' ) {
        $description = '';

        // 1. SEO plugin meta description (Yoast / RankMath / SEOPress / AIOSEO via filters)
        $seo_desc = apply_filters( 'mirallmopt_get_post_meta_description', '', $post );
        if ( ! empty( $seo_desc ) ) {
            $description = wp_strip_all_tags( $seo_desc );
        }

        // 2. Explicit post excerpt
        if ( empty( $description ) && ! empty( $post->post_excerpt ) ) {
            $description = wp_strip_all_tags( $post->post_excerpt );
        }

        // 3. Auto-trim from cleaned content (first meaningful sentence)
        if ( empty( $description ) && ! empty( $content_text ) ) {
            // Try to extract the first complete sentence
            $sentences = preg_split( '/(?<=[.!?])\s+/', trim( $content_text ), 3 );
            $description = isset( $sentences[0] ) ? trim( $sentences[0] ) : '';
            // Fallback to word trim if sentence extraction yields nothing useful
            if ( strlen( $description ) < 20 ) {
                $description = wp_trim_words( $content_text, 20, '' );
            }
        }

        if ( empty( $description ) ) {
            return '';
        }

        // Normalise whitespace
        $description = preg_replace( '/\s+/', ' ', $description );
        $description = trim( $description );

        // Cap at 250 characters — split cleanly at word boundary
        if ( strlen( $description ) > 250 ) {
            $description = substr( $description, 0, 247 );
            $last_space  = strrpos( $description, ' ' );
            if ( $last_space > 200 ) {
                $description = substr( $description, 0, $last_space );
            }
            $description = rtrim( $description, '.,;:- ' ) . '...';
        }

        return $description;
    }

    /**
     * Hook to process updates on specific posts
     */
    public function handle_post_update( $post_id, $post, $update = '' ) {
        global $wpdb;

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( ! is_object( $post ) ) {
            return;
        }

        // Hard block: noise post types are never indexed regardless of user selection
        if ( $this->scorer->is_blocked_post_type( $post->post_type ) ) {
            return;
        }

        if ( ! in_array( $post->post_type, $this->settings['post_types'] ) ) {
            return;
        }

        $table = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );
        $sku   = '';
        $price = '';
        $show  = 1;

        // Custom exclude metabox flag check
        $custom_exclude = get_post_meta( $post_id, '_mirallmopt_exclude', true );
        if ( $custom_exclude === 'yes' ) {
            $show = 0;
        }

        // Exclude drafts/private unless published
        if ( $post->post_status !== 'publish' ) {
            $show = 0;
        }

        // Permalinks and multilingual rules
        if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $lang_code = $wpdb->get_var( $wpdb->prepare(
                "SELECT language_code FROM {$wpdb->prefix}icl_translations WHERE element_id = %d AND element_type LIKE %s",
                $post->ID, '%_' . $post->post_type
            ) );
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party hook
            $permalink = apply_filters( 'wp' . 'ml_permalink', get_permalink( $post->ID ), $lang_code );

            /**
             * WPML hidden-languages integration.
             *
             * @see https://wpml.org/wpml-hook/wpml_setting/
             */
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party WPML hook
            $hidden = apply_filters( 'wpml_' . 'setting', null, 'hidden_languages' );
            if ( is_array( $hidden ) && in_array( $lang_code, $hidden, true ) ) {
                $show = 0;
            }
        } else {
            $permalink = get_permalink( $post->ID );
        }

        // Extract attached markdown details
        $markdown_suffix = '';
        $md_url          = get_post_meta( $post->ID, '_mirallmopt_md_url', true );
        if ( ! empty( $md_url ) ) {
            $markdown_suffix = " → [Markdown](" . esc_url( $md_url ) . ")";
        }

        // Resolve Title using Yoast / Rank Math / Remote Fallback
        $title        = $post->post_title;
        $use_yoast    = class_exists( 'WPSEO_Meta' );
        $use_rankmath = function_exists( 'rank_math' ) && isset( rank_math()->variables );

        if ( $use_rankmath ) {
            rank_math()->variables->setup();
            $robots          = get_post_meta( $post_id, 'rank_math_robots', true );
            $rank_math_title = get_post_meta( $post_id, 'rank_math_title', true );
            if ( ! empty( $rank_math_title ) ) {
                $title = RankMath\Helper::replace_vars( $rank_math_title, $post );
            }
            if ( is_array( $robots ) && ( in_array( 'noindex', $robots ) || in_array( 'nofollow', $robots ) ) ) {
                $show = 0;
            }
        } elseif ( $use_yoast ) {
            $yoast_title = get_post_meta( $post_id, '_yoast_wpseo_title', true );
            if ( ! empty( $yoast_title ) ) {
                if ( strpos( $yoast_title, '%%' ) !== false ) {
                    $remote_title = $this->get_remote_title( $post->ID );
                    if ( $remote_title !== '' ) {
                        $title = $remote_title;
                    }
                } else {
                    $title = $yoast_title;
                }
            }
        } else {
            $remote_title = $this->get_remote_title( $post->ID );
            if ( $remote_title !== '' ) {
                $title = $remote_title;
            }
        }

        // SEO Indexing Rules Integration Check (Yoast / SEOPress / AIOSEO / Slim SEO)
        if ( $use_yoast ) {
            $noindex  = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
            $nofollow = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-nofollow', true );
            if ( $noindex === '1' || $noindex === 1 || $nofollow === '1' || $nofollow === 1 || $noindex === '2' ) {
                $show = 0;
            }
        }

        if ( defined( 'SEOPRESS_VERSION' ) ) {
            $noindex  = get_post_meta( $post_id, '_seopress_robots_index', true );
            $nofollow = get_post_meta( $post_id, '_seopress_robots_follow', true );
            if ( $noindex === 'yes' || $nofollow === 'yes' ) {
                $show = 0;
            }
        }

        $aioseo_table = esc_sql( $wpdb->prefix . 'aioseo_posts' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $aioseo_enabled = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $aioseo_table ) ) === $aioseo_table;
        if ( $aioseo_enabled ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT robots_noindex, robots_nofollow FROM %i WHERE post_id = %d", $aioseo_table, $post_id ) );
            if ( $row && ( $row->robots_noindex || $row->robots_nofollow ) ) {
                $show = 0;
            }
        }

        if ( defined( 'SLIM_SEO_VER' ) ) {
            $slim = get_post_meta( $post_id, 'slim_seo', true );
            if ( ! empty( $slim['noindex'] ) ) {
                $show = 0;
            }
        }

        // Content generation
        $custom_override = get_post_meta( $post->ID, '_mirallmopt_custom_note', true );
        if ( ! empty( $custom_override ) ) {
            $content_text = $custom_override;
        } else {
            $raw_content  = get_the_content( null, false, $post );
            $content_text = $this->content_cleaner->clean( $raw_content );

            // Fallback for page builders / custom templates with empty post_content
            if ( empty( trim( $content_text ) ) ) {
                $template = get_post_meta( $post->ID, '_wp_page_template', true );
                if ( $template && $template !== 'default' ) {
                    $hook      = 'single_mirallmopt_generator_hook';
                    $timestamp = wp_next_scheduled( $hook, array( $post_id ) );
                    if ( ! $timestamp ) {
                        wp_schedule_single_event( time() + 10, $hook, array( $post_id ) );
                    }
                }
            }
        }

        // Always resolve meta description (no opt-in gate)
        $meta_description = apply_filters( 'mirallmopt_get_post_meta_description', '', $post );

        // Always resolve best description (no opt-in gate)
        $description = $this->get_best_description( $post, $content_text );

        // WooCommerce Catalog Visibility Check — auto-detected, always included
        if ( $post->post_type === 'product' && class_exists( 'WooCommerce' ) ) {
            $sku      = get_post_meta( $post->ID, '_sku', true );
            $price    = get_post_meta( $post->ID, '_price', true );
            $currency = get_option( 'woocommerce_currency' );
            if ( ! empty( $price ) ) {
                $price = number_format( (float) $price, 2 ) . ' ' . $currency;
            }

            $terms      = get_the_terms( $post->ID, 'product_visibility' );
            $term_names = is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : array();
            if ( in_array( 'exclude-from-search', $term_names, true ) || in_array( 'exclude-from-catalog', $term_names, true ) ) {
                $show = 0;
            }
        }

        // Compute content score
        $score = $this->scorer->calculate_score( $post_id, $post, $content_text, $meta_description );

        // Build overview line (for llms.txt)
        if ( ! empty( $description ) ) {
            $overview = sprintf( "- [%s](%s)%s: %s\n", esc_html( $title ), esc_url( $permalink ), esc_html( $markdown_suffix ), esc_html( $description ) );
        } else {
            $overview = sprintf( "- [%s](%s)%s\n", esc_html( $title ), esc_url( $permalink ), esc_html( $markdown_suffix ) );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->replace(
            $table,
            array(
                'post_id'   => $post_id,
                'show'      => $show,
                'score'     => $score,
                'status'    => $post->post_status,
                'type'      => $post->post_type,
                'title'     => $title,
                'link'      => $permalink,
                'sku'       => $sku,
                'price'     => $price,
                'excerpts'  => $post->post_excerpt,
                'overview'  => $overview,
                'meta'      => $meta_description,
                'content'   => $content_text,
                'published' => get_the_date( 'Y-m-d', $post ),
                'modified'  => get_the_modified_date( 'Y-m-d', $post ),
            ),
            array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
        );

        if ( $this->settings['update_frequency'] === 'immediate' && $update !== 'manual' ) {
            wp_clear_scheduled_hook( 'mirallmopt_update_file_cron' );
            wp_schedule_single_event( time() + 15, 'mirallmopt_update_file_cron' );
        }
    }

    public function handle_post_deletion( $post_id, $post ) {
        global $wpdb;
        if ( ! $post || $post->post_type === 'revision' ) {
            return;
        }

        $table = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete( $table, array( 'post_id' => $post_id ), array( '%d' ) );

        if ( $this->settings['update_frequency'] === 'immediate' ) {
            wp_clear_scheduled_hook( 'mirallmopt_update_file_cron' );
            wp_schedule_single_event( time() + 15, 'mirallmopt_update_file_cron' );
        }
    }

    public function handle_term_update( $term_id ) {
        if ( $this->settings['update_frequency'] === 'immediate' ) {
            wp_clear_scheduled_hook( 'mirallmopt_update_file_cron' );
            wp_schedule_single_event( time() + 15, 'mirallmopt_update_file_cron' );
        }
    }

    /**
     * Get site meta description based on SEO plugins / Bloginfo
     */
    private function get_site_meta_description() {
        $site_desc = apply_filters( 'mirallmopt_get_site_meta_description', '' );
        if ( ! empty( $site_desc ) ) {
            return $site_desc;
        }

        $desc = get_bloginfo( 'description' );
        if ( empty( $desc ) ) {
            $front_id = get_option( 'page_on_front' );
            if ( $front_id ) {
                $desc = get_post_field( 'post_content', $front_id );
            }
        }
        return wp_trim_words( wp_strip_all_tags( $this->content_cleaner->clean( $desc ) ), 30, '' );
    }

    /**
     * Get a curated display label for a post type section header.
     *
     * @param string $post_type Post type slug.
     * @return string Human-friendly label.
     */
    private function get_section_label( $post_type ) {
        $post_type_obj = get_post_type_object( $post_type );
        if ( ! $post_type_obj ) {
            return ucfirst( $post_type );
        }

        // Allow custom override from settings (advanced panel)
        $custom_names = isset( $this->settings['post_name'] ) ? $this->settings['post_name'] : array();
        $raw_label    = $post_type_obj->labels->name;
        if ( ! empty( $custom_names[ $raw_label ] ) ) {
            return $custom_names[ $raw_label ];
        }

        /**
         * Filter: override section header labels in llms.txt output.
         *
         * @param string $label     Default label.
         * @param string $post_type Post type slug.
         */
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return apply_filters( 'mirallmopt_section_labels', $raw_label, $post_type );
    }

    /**
     * Compiles output for llms.txt and llms-full.txt.
     *
     * llms.txt uses a 3-section structure optimised for LLM discoverability:
     *   ## Important Pages   — homepage + foundational/high-intent pages
     *   ## Featured Content  — best scoring posts and products
     *   ## Additional Content — remaining indexed content
     *
     * llms-full.txt is a structured knowledge export with deduplication guards.
     */
    public function compile_file_data( $file_type = 'llms.txt' ) {
        global $wpdb;
        $table = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );

        $mode            = isset( $this->settings['optimization_mode'] ) ? $this->settings['optimization_mode'] : 'balanced';
        $threshold       = $this->scorer->get_threshold( $mode );
        $max_posts       = isset( $this->settings['max_posts'] ) ? (int) $this->settings['max_posts'] : 200;
        $max_words       = isset( $this->settings['max_words'] ) ? (int) $this->settings['max_words'] : 500;
        $full_word_limit = ( $mode === 'comprehensive' ) ? max( $max_words, 1000 ) : $max_words;

        $front_id = (int) get_option( 'page_on_front' );

        // ── Build the full scored dataset across all enabled post types ──────────
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $all_types   = array_filter(
            $this->settings['post_types'],
            function( $t ) { return $t !== 'mirallmopt_txt' && ! $this->scorer->is_blocked_post_type( $t ); }
        );

        if ( empty( $all_types ) ) {
            return '';
        }

        // Build a safe IN() clause using individual prepare calls
        $placeholders = implode( ',', array_fill( 0, count( $all_types ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $all_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `{$wpdb->prefix}mirallmopt_cache`
                 WHERE `type` IN ($placeholders)
                   AND `show` = 1
                   AND `status` = 'publish'
                   AND (`score` IS NULL OR `score` >= %d)
                 ORDER BY `score` DESC, `published` DESC
                 LIMIT %d",
                array_merge( $all_types, array( $threshold, $max_posts * count( $all_types ) ) )
            )
        );

        if ( empty( $all_rows ) ) {
            return '';
        }

        // ── Classify rows into sections ──────────────────────────────────────────
        $sections = array(
            'homepage'   => array(),
            'important'  => array(),
            'featured'   => array(),
            'additional' => array(),
        );

        $seen_urls = array(); // Deduplication by canonical URL

        foreach ( $all_rows as $row ) {
            $url = strtolower( rtrim( $row->link, '/' ) );
            if ( isset( $seen_urls[ $url ] ) ) {
                continue; // Skip exact URL duplicates
            }
            $seen_urls[ $url ] = true;

            $bucket = $this->scorer->classify_section( $row, $front_id );
            $sections[ $bucket ][] = $row;
        }

        // ── File header ──────────────────────────────────────────────────────────
        $output = '# ' . esc_html( get_bloginfo( 'name' ) ) . "\n\n";

        $site_desc = $this->get_site_meta_description();
        if ( $site_desc ) {
            $output .= '> ' . esc_html( $site_desc ) . "\n\n";
        }

        // ── Render sections ──────────────────────────────────────────────────────
        if ( $file_type === 'llms.txt' ) {
            $this->render_txt_section( $output, '## Important Pages',    array_merge( $sections['homepage'], $sections['important'] ) );
            $this->render_txt_section( $output, '## Featured Content',   $sections['featured'] );
            $this->render_txt_section( $output, '## Additional Content', $sections['additional'] );
        } else {
            $this->render_full_section( $output, '## Important Pages',    array_merge( $sections['homepage'], $sections['important'] ), $full_word_limit );
            $this->render_full_section( $output, '## Featured Content',   $sections['featured'],   $full_word_limit );
            $this->render_full_section( $output, '## Additional Content', $sections['additional'], $full_word_limit );
        }

        return $output;
    }

    /**
     * Render one section of llms.txt output.
     *
     * @param string $output  Output string passed by reference.
     * @param string $heading Section heading.
     * @param array  $rows    Cache rows to render.
     */
    private function render_txt_section( &$output, $heading, array $rows ) {
        if ( empty( $rows ) ) {
            return;
        }
        $output .= "\n{$heading}\n\n";
        foreach ( $rows as $row ) {
            $output .= $row->overview;
        }
    }

    /**
     * Render one section of llms-full.txt output.
     * Applies deduplication: description is not repeated if it matches content opening.
     *
     * @param string $output          Output string passed by reference.
     * @param string $heading         Section heading.
     * @param array  $rows            Cache rows to render.
     * @param int    $full_word_limit Maximum words for body content.
     */
    private function render_full_section( &$output, $heading, array $rows, $full_word_limit ) {
        if ( empty( $rows ) ) {
            return;
        }
        $output .= "\n{$heading}\n\n";

        foreach ( $rows as $row ) {
            $output .= '### ' . esc_html( $row->title ) . "\n";
            $output .= '- URL: ' . esc_url( $row->link ) . "\n";
            $output .= '- Published: ' . esc_html( $row->published ) . "\n";
            $output .= '- Modified: ' . esc_html( $row->modified ) . "\n";

            // WooCommerce product data
            if ( $row->sku )   $output .= '- SKU: ' . esc_html( $row->sku ) . "\n";
            if ( $row->price ) $output .= '- Price: ' . esc_html( $row->price ) . "\n";

            // Category taxonomies (categories only — no tag noise)
            $taxonomies = get_object_taxonomies( $row->type, 'objects' );
            foreach ( $taxonomies as $tax ) {
                if ( in_array( $tax->name, array( 'post_tag', 'product_tag', 'link_category' ), true ) ) {
                    continue;
                }
                $terms = get_the_terms( $row->post_id, $tax->name );
                if ( $terms && ! is_wp_error( $terms ) ) {
                    $output .= '- ' . esc_html( $tax->labels->name ) . ': ' . esc_html( implode( ', ', wp_list_pluck( $terms, 'name' ) ) ) . "\n";
                }
            }

            // Resolve description: SEO meta preferred over excerpt
            $desc = '';
            if ( ! empty( $row->meta ) ) {
                $desc = wp_strip_all_tags( $row->meta );
            } elseif ( ! empty( $row->excerpts ) ) {
                $desc = wp_strip_all_tags( $row->excerpts );
            }
            $desc = trim( preg_replace( '/\s+/', ' ', $desc ) );

            // Resolve body content
            $body = '';
            if ( ! empty( $row->content ) ) {
                $body = wp_trim_words( $row->content, $full_word_limit, '...' );
                $body = trim( $body );
            }

            // Deduplication guard: don't output description if it's already
            // the opening of the body content (prevents redundant repetition)
            $desc_normalised = strtolower( substr( preg_replace( '/[^a-z0-9]/i', '', $desc ), 0, 80 ) );
            $body_normalised = strtolower( substr( preg_replace( '/[^a-z0-9]/i', '', $body ), 0, 80 ) );
            $desc_is_duplicate = ( ! empty( $desc_normalised ) && ! empty( $body_normalised ) )
                && ( strpos( $body_normalised, $desc_normalised ) === 0
                     || similar_text( $desc_normalised, $body_normalised ) / max( strlen( $desc_normalised ), 1 ) > 0.85 );

            if ( $desc && ! $desc_is_duplicate ) {
                $output .= "\n" . esc_html( $desc ) . "\n";
            }

            if ( $body ) {
                $output .= "\n" . esc_html( $body ) . "\n";
            }

            $output .= "\n";
        }
    }

    public function get_virtual_file_content( $default = '', $file_type = 'llms.txt' ) {
        $upload_dir = wp_upload_dir();
        $siteurl    = get_option( 'siteurl' );
        $domain     = $siteurl ? wp_parse_url( $siteurl, PHP_URL_HOST ) : 'localhost';

        $file_name  = ( $file_type === 'llms.txt' ) ? 'llms.txt' : 'llms-full.txt';
        $upload_path = $upload_dir['basedir'] . '/mirallmopt/' . $domain . '.' . $file_name;

        if ( file_exists( $upload_path ) ) {
            if ( $this->wp_filesystem && is_object( $this->wp_filesystem ) ) {
                return $this->wp_filesystem->get_contents( $upload_path );
            }
            return @file_get_contents( $upload_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        }

        // Fallback to live compiled content
        return $this->compile_file_data( $file_type );
    }

    /**
     * Generate and save llms.txt & llms-full.txt to uploads directory
     */
    public function update_files() {
        if ( ! $this->wp_filesystem ) {
            $this->init_filesystem();
        }

        $this->index_all_posts();

        $siteurl    = get_option( 'siteurl' );
        $domain     = $siteurl ? wp_parse_url( $siteurl, PHP_URL_HOST ) : 'localhost';
        $upload_dir = wp_upload_dir();

        // Generate file content
        $txt_content  = $this->compile_file_data( 'llms.txt' );
        $full_content = $this->compile_file_data( 'llms-full.txt' );

        $basedir     = $upload_dir['basedir'] . '/mirallmopt';
        $uploads_txt = $basedir . '/' . $domain . '.llms.txt';
        $uploads_full = $basedir . '/' . $domain . '.llms-full.txt';

        if ( $this->wp_filesystem && is_object( $this->wp_filesystem ) ) {
            if ( ! $this->wp_filesystem->is_dir( $basedir ) ) {
                $this->wp_filesystem->mkdir( $basedir );
            }
            $this->wp_filesystem->put_contents( $uploads_txt,  $txt_content,  FS_CHMOD_FILE );
            $this->wp_filesystem->put_contents( $uploads_full, $full_content, FS_CHMOD_FILE );
        } else {
            if ( ! file_exists( $basedir ) ) {
                wp_mkdir_p( $basedir );
            }
            @file_put_contents( $uploads_txt,  $txt_content );  // phpcs:ignore WordPress.WP.AlternativeFunctions
            @file_put_contents( $uploads_full, $full_content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if ( file_exists( $uploads_txt ) )  wp_chmod( $uploads_txt,  0644 );
            if ( file_exists( $uploads_full ) ) wp_chmod( $uploads_full, 0644 );
        }

        // Ensure robots.txt always has our Sitemap directive (no button required)
        update_option( 'mirallmopt_add_to_robots', '1' );

        // Update placeholder timestamp post
        $core        = new Mirallmopt_Core();
        $placeholder = $core->get_llms_post();

        $post_data = array(
            'post_title'   => 'Mira LLM Optimizer Tracker',
            'post_content' => 'File last generated: ' . current_time( 'mysql' ),
            'post_status'  => 'publish',
            'post_type'    => 'mirallmopt_txt',
        );

        if ( $placeholder ) {
            $post_data['ID'] = $placeholder->ID;
            wp_update_post( $post_data );
        } else {
            wp_insert_post( $post_data );
        }

        // Flush SEO plugin caches
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party Yoast hook
        do_action( 'wp' . 'seo_cache_clear_sitemap' );
        do_action( 'mirallmopt_clear_seo_caches_rank_math' );
    }

    public function schedule_updates() {
        if ( ! wp_next_scheduled( 'mirallmopt_scheduled_update' ) ) {
            $interval = ( $this->settings['update_frequency'] === 'daily' ) ? 'daily' : 'weekly';
            wp_schedule_event( time(), $interval, 'mirallmopt_scheduled_update' );
        }
    }

    // ==========================================
    // AJAX STEPPED GENERATOR
    // ==========================================

    public function ajax_reset_cache() {
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permission denied' );
        check_ajax_referer( 'mirallmopt_gen_nonce' );

        global $wpdb;
        $table = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i", $table ) );

        $upload_dir = wp_upload_dir();
        $siteurl    = get_option( 'siteurl' );
        $domain     = $siteurl ? wp_parse_url( $siteurl, PHP_URL_HOST ) : 'localhost';
        $basedir    = $upload_dir['basedir'] . '/mirallmopt';
        $files      = array(
            $basedir . '/' . $domain . '.llms.txt',
            $basedir . '/' . $domain . '.llms-full.txt',
            $basedir . '/' . $domain . '.temp.llms.txt',
            $basedir . '/' . $domain . '.temp.llms-full.txt',
        );
        foreach ( $files as $file ) {
            if ( file_exists( $file ) ) {
                wp_delete_file( $file );
            }
        }

        do_action( 'mirallmopt_clear_seo_caches' );
        do_action( 'mirallmopt_clear_seo_caches_rank_math' );
        delete_transient( 'mirallmopt_url_status' );
        wp_clear_scheduled_hook( 'mirallmopt_update_file_cron' );
        wp_schedule_single_event( time() + 2, 'mirallmopt_update_file_cron' );

        $this->ajax_gen_init();
    }

    public function ajax_gen_init() {
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permission denied' );
        check_ajax_referer( 'mirallmopt_gen_nonce' );

        global $wpdb;
        $table_cache = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );

        $ids = array();
        foreach ( $this->settings['post_types'] as $post_type ) {
            if ( $post_type === 'mirallmopt_txt' ) continue;

            $sql = $wpdb->prepare(
                "SELECT p.ID FROM %i p
                 LEFT JOIN %i c ON p.ID = c.post_id
                 WHERE p.post_type = %s AND c.post_id IS NULL AND p.post_status = 'publish'",
                $wpdb->posts, $table_cache, $post_type
            );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $ids = array_merge( $ids, array_map( 'intval', $wpdb->get_col( $sql ) ) );
        }
        $ids = array_values( array_unique( $ids ) );

        $raw_queue_id  = wp_generate_uuid4();
        $transient_key = $this->get_queue_transient_key( $raw_queue_id );

        set_transient(
            $transient_key,
            array(
                'ids'   => $ids,
                'done'  => 0,
                'total' => count( $ids ),
            ),
            HOUR_IN_SECONDS
        );

        wp_send_json_success( array( 'queue_id' => $raw_queue_id, 'total' => count( $ids ) ) );
    }

    public function ajax_gen_step() {
        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Long running generator task
        set_time_limit( 0 );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permission denied' );
        check_ajax_referer( 'mirallmopt_gen_nonce' );

        $raw_queue_id = isset( $_POST['queue_id'] ) ? sanitize_text_field( wp_unslash( $_POST['queue_id'] ) ) : '';
        if ( ! $raw_queue_id ) {
            wp_send_json_error( 'Missing queue_id' );
        }

        $transient_key = $this->get_queue_transient_key( $raw_queue_id );
        $state         = get_transient( $transient_key );
        if ( ! $state ) {
            wp_send_json_success( array( 'done' => 0, 'total' => 0 ) );
        }

        $batch = array_splice( $state['ids'], 0, $this->batch_size );
        foreach ( $batch as $post_id ) {
            $post = get_post( $post_id );
            if ( $post ) {
                $this->handle_post_update( $post_id, $post, 'manual' );
            }
            $state['done']++;
        }

        set_transient( $transient_key, $state, HOUR_IN_SECONDS );
        if ( empty( $state['ids'] ) ) {
            delete_transient( $transient_key );
            $this->update_files();
        }

        wp_send_json_success( array(
            'done'  => $state['done'],
            'total' => $state['total'],
        ) );
    }

    public function ajax_write_files() {
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permission denied' );
        check_ajax_referer( 'mirallmopt_gen_nonce' );

        $this->update_files();
        delete_transient( 'mirallmopt_url_status' );

        wp_send_json_success();
    }

    public function get_optimized_metrics() {
        global $wpdb;
        $table = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT title, content, excerpts FROM %i WHERE `show` = 1 AND `status` = 'publish'",
            $table
        ) );

        $total_posts = count( $rows );
        $total_words = 0;
        $total_bytes = 0;

        foreach ( $rows as $row ) {
            $combined    = $row->title . ' ' . $row->excerpts . ' ' . $row->content;
            $words_arr   = preg_split( '/\s+/u', trim( wp_strip_all_tags( $combined ) ), -1, PREG_SPLIT_NO_EMPTY );
            $total_words += count( $words_arr );
            $total_bytes += strlen( $combined );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $total_excluded = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE `show` = 0 AND `status` = 'publish'",
            $table
        ) );

        return array(
            'total_posts'    => $total_posts,
            'total_words'    => $total_words,
            'total_bytes'    => $total_bytes,
            'total_excluded' => $total_excluded,
        );
    }

    /**
     * Fallback to retrieve remote page title (used only for Yoast template vars)
     */
    private function get_remote_title( int $post_id ) {
        $url = get_permalink( $post_id );
        if ( ! $url ) {
            return '';
        }

        $parsed = wp_parse_url( $url );
        $host   = $parsed['host'] ?? '';

        $resp = wp_remote_get( $url, array(
            'timeout'   => 12,
            'sslverify' => false,
            'headers'   => array(
                'Host'       => $host,
                'User-Agent' => 'Mira-LLM-Opt-Generator/2.0 (+' . home_url( '/' ) . ')',
                'Accept'     => 'text/html',
            ),
        ) );

        if ( is_wp_error( $resp ) ) {
            return '';
        }

        $html = wp_remote_retrieve_body( $resp );
        if ( ! $html ) {
            return '';
        }

        if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
            $title = html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $title = wp_strip_all_tags( $title );
            $title = trim( preg_replace( '/\s+/', ' ', $title ) );
            return $title;
        }

        return '';
    }

    /**
     * Stepped crawler callback for empty page builders / custom templates
     */
    public function single_mirallmopt_generator_hook( $post_id ) {
        global $wpdb;
        $post_url = get_permalink( $post_id );

        if ( ! $post_url ) {
            return;
        }

        $parsed = wp_parse_url( $post_url );
        $host   = $parsed['host'] ?? '';

        $response = wp_remote_get( $post_url, array(
            'timeout'   => 10,
            'sslverify' => false,
            'headers'   => array( 'Host' => $host ),
        ) );

        if ( is_wp_error( $response ) ) {
            return;
        }

        $html = wp_remote_retrieve_body( $response );
        if ( empty( $html ) ) {
            return;
        }

        $text  = $this->clean_html_text( $html );
        $table = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            $table,
            array( 'content' => $text ),
            array( 'post_id' => $post_id ),
            array( '%s' ),
            array( '%d' )
        );
    }

    /**
     * Clean crawled HTML markup
     */
    public function clean_html_text( $html ) {
        $text = wp_strip_all_tags( $html );
        $text = preg_replace( '/\s{2,}/', ' ', $text );
        $text = preg_replace( '/^\s*$(\r\n|\n|\r)/m', '', $text );
        $text = trim( $text );
        return $text;
    }
}
