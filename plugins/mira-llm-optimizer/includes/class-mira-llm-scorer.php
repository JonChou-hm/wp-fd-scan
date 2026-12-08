<?php
/**
 * Content Scoring Engine for Mira LLM Optimizer
 *
 * Computes a relevance score (0–100) for each post to determine:
 *  - Whether it appears in llms.txt (based on mode threshold)
 *  - Its sort order and section placement in output
 *
 * Developers can adjust scores and lists via provided filters.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Mirallmopt_Scorer {

    /**
     * Post types that are inherently noise — builder templates, attachments,
     * reusable blocks, nav items. Always blocked regardless of user selection.
     *
     * @var array
     */
    private $blocked_post_types = [
        'attachment',
        'nav_menu_item',
        'revision',
        'custom_css',
        'customize_changeset',
        'oembed_cache',
        'user_request',
        'wp_block',           // Reusable blocks
        'wp_template',        // FSE templates
        'wp_template_part',   // FSE template parts
        'wp_global_styles',   // FSE global styles
        'wp_navigation',      // FSE navigation
        'elementor_library',  // Elementor templates/kits
        'e-landing-page',     // Elementor landing pages
        'ct_template',        // Oxygen builder templates
        'fl-builder-template', // Beaver Builder templates
        'seedprod',           // SeedProd templates
        'popup',              // Popup post types
        'acf-field-group',    // ACF field groups
        'acf-field',          // ACF fields
        'shop_order',         // WooCommerce orders
        'shop_coupon',        // WooCommerce coupons
        'product_variation',  // WooCommerce variations
        'mirallmopt_txt',     // Our own placeholder
    ];

    /**
     * URL slug fragments that indicate high-value content.
     *
     * @var array
     */
    private $priority_slugs = [
        'about', 'about-us', 'services', 'service', 'product', 'products',
        'pricing', 'price', 'faq', 'faqs', 'help', 'support', 'contact',
        'documentation', 'docs', 'knowledge', 'kb', 'guide', 'guides',
        'how-to', 'tutorial', 'tutorials', 'features', 'feature',
        'solutions', 'solution', 'portfolio', 'case-study', 'case-studies',
        'team', 'careers', 'blog', 'news', 'resources', 'resource',
    ];

    /**
     * URL slug fragments that indicate low-value or utility content.
     *
     * @var array
     */
    private $penalty_slugs = [
        'thank-you', 'thankyou', 'thanks', 'cart', 'checkout',
        'login', 'log-in', 'logout', 'log-out', 'register', 'registration',
        'password', 'reset-password', 'forgot-password',
        'search', 'results', 'author', 'archive', 'archives',
        'tag', 'tags', 'category', 'categories',
        'attachment', 'gallery', 'media', 'wp-content',
        'page-2', 'page-3', 'page-4', 'page-5',
        'cookie', 'cookies', 'privacy', 'legal', 'terms', 'sitemap',
        'unsubscribe', 'confirmation', 'error', '404',
        'template', 'elementor', 'builder', 'landing',
    ];

    /**
     * Post types that are considered high-priority for AI indexing.
     *
     * @var array
     */
    private $priority_post_types = [
        'page', 'post', 'product', 'docs', 'doc', 'documentation',
        'kb_article', 'knowledgebase', 'faq_item', 'faq',
        'portfolio', 'project', 'service', 'resource',
    ];

    /**
     * Mode score thresholds.
     *
     * @var array
     */
    private $mode_thresholds = [
        'high_signal'   => 65,
        'balanced'      => 40,
        'comprehensive' => 20,
    ];

    /**
     * Check whether a post type is permanently blocked from indexing.
     * This is a hard gate — no user setting can override it.
     *
     * @param string $post_type Post type slug.
     * @return bool True if the type should always be excluded.
     */
    public function is_blocked_post_type( $post_type ) {
        $blocked = (array) apply_filters( 'mirallmopt_blocked_post_types', $this->blocked_post_types );
        return in_array( $post_type, $blocked, true );
    }

    /**
     * Compute a relevance score (0–100) for a post.
     *
     * @param int     $post_id   WordPress post ID.
     * @param WP_Post $post      Post object.
     * @param string  $content   Cleaned plain-text content of the post.
     * @param string  $meta_desc SEO meta description (already resolved).
     * @return int Score between 0 and 100.
     */
    public function calculate_score( $post_id, $post, $content = '', $meta_desc = '' ) {
        $score = 50; // Neutral baseline

        // ---- Hard block: builder/utility types always score 0 ----
        if ( $this->is_blocked_post_type( $post->post_type ) ) {
            return 0;
        }

        // ---- Post type bonus ----
        if ( in_array( $post->post_type, $this->get_priority_post_types(), true ) ) {
            $score += 20;
        }

        // ---- Slug analysis ----
        $permalink = get_permalink( $post_id );
        $slug      = $permalink ? strtolower( wp_parse_url( $permalink, PHP_URL_PATH ) ) : '';

        foreach ( $this->get_priority_slugs() as $fragment ) {
            if ( false !== strpos( $slug, $fragment ) ) {
                $score += 15;
                break; // Only one priority bonus per post
            }
        }

        foreach ( $this->get_penalty_slugs() as $fragment ) {
            if ( false !== strpos( $slug, $fragment ) ) {
                $score -= 15;
                break; // Only one penalty per post
            }
        }

        // ---- Pagination shadow detection ----
        if ( preg_match( '#/page/\d+/?$#i', $slug ) ) {
            $score -= 20;
        }

        // ---- Content quality ----
        $word_count = $content ? str_word_count( $content ) : 0;

        if ( $word_count >= 500 ) {
            $score += 10;
        } elseif ( $word_count >= 200 ) {
            $score += 5;
        } elseif ( $word_count < 50 ) {
            $score -= 15; // Thin content
        }

        // ---- Description quality signal ----
        // A real SEO description is a strong editorial intent signal
        if ( ! empty( $meta_desc ) ) {
            $meta_len = strlen( $meta_desc );
            if ( $meta_len >= 80 ) {
                $score += 10; // Full, well-written description
            } else {
                $score += 5; // Short but present
            }
        }

        // ---- Visual richness ----
        if ( has_post_thumbnail( $post_id ) ) {
            $score += 5;
        }

        // ---- Internal links (rough signal via content link count) ----
        if ( ! empty( $content ) ) {
            $link_count = substr_count( $content, 'http' );
            if ( $link_count >= 3 ) {
                $score += 5; // Content hub — linked to by others
            }
        }

        // ---- Freshness ----
        $modified = get_post_modified_time( 'U', true, $post );
        if ( $modified && ( time() - $modified ) < ( 90 * DAY_IN_SECONDS ) ) {
            $score += 5;
        } elseif ( $modified && ( time() - $modified ) > ( 730 * DAY_IN_SECONDS ) ) {
            $score -= 5; // Stale content (2+ years old)
        }

        // ---- Custom LLM override note ----
        if ( get_post_meta( $post_id, '_mirallmopt_custom_note', true ) ) {
            $score += 5;
        }

        // ---- Homepage ----
        if ( (int) get_option( 'page_on_front' ) === $post_id ) {
            $score = max( $score, 90 );
        }

        // ---- Clamp to 0–100 ----
        $score = max( 0, min( 100, $score ) );

        /**
         * Filter: adjust the final score for any post.
         *
         * @param int    $score     Computed score (0–100).
         * @param int    $post_id   Post ID.
         * @param string $post_type Post type slug.
         */
        return (int) apply_filters( 'mirallmopt_post_score', $score, $post_id, $post->post_type );
    }

    /**
     * Get the minimum score threshold for the given optimization mode.
     *
     * @param string $mode One of: high_signal, balanced, comprehensive.
     * @return int Score threshold.
     */
    public function get_threshold( $mode ) {
        $thresholds = $this->get_mode_thresholds();
        $threshold  = isset( $thresholds[ $mode ] ) ? $thresholds[ $mode ] : $thresholds['balanced'];

        /**
         * Filter: adjust the score threshold for a given mode.
         *
         * @param int    $threshold Default threshold.
         * @param string $mode      Mode slug.
         */
        return (int) apply_filters( 'mirallmopt_mode_threshold', $threshold, $mode );
    }

    /**
     * Classify a scored post into a section bucket.
     *
     * @param object $row   Cache row with score and type fields.
     * @param int    $front_id Homepage post ID.
     * @return string 'homepage' | 'important' | 'featured' | 'additional'
     */
    public function classify_section( $row, $front_id ) {
        if ( (int) $row->post_id === (int) $front_id ) {
            return 'homepage';
        }

        $score = (int) $row->score;
        $slug  = strtolower( wp_parse_url( $row->link, PHP_URL_PATH ) );

        // Important Pages: high-intent, foundational pages
        $important_slugs = [
            'about', 'about-us', 'services', 'service', 'contact',
            'pricing', 'price', 'faq', 'faqs', 'features', 'feature',
            'solutions', 'solution', 'team', 'portfolio',
            'documentation', 'docs', 'knowledge', 'kb', 'guide',
            'help', 'support', 'how-to', 'tutorials', 'products',
        ];

        foreach ( $important_slugs as $fragment ) {
            if ( false !== strpos( $slug, $fragment ) ) {
                return 'important';
            }
        }

        // Important Pages: high-scoring pages
        if ( $row->type === 'page' && $score >= 70 ) {
            return 'important';
        }

        // Featured Content: strong posts/products
        if ( $score >= 65 ) {
            return 'featured';
        }

        // Everything else
        return 'additional';
    }

    /**
     * Determine whether a post should be included given score and mode.
     *
     * @param int    $score Computed post score.
     * @param string $mode  Active optimization mode.
     * @return bool
     */
    public function should_include( $score, $mode ) {
        return $score >= $this->get_threshold( $mode );
    }

    public function get_priority_slugs() {
        return (array) apply_filters( 'mirallmopt_priority_slugs', $this->priority_slugs );
    }

    public function get_penalty_slugs() {
        return (array) apply_filters( 'mirallmopt_penalty_slugs', $this->penalty_slugs );
    }

    public function get_priority_post_types() {
        return (array) apply_filters( 'mirallmopt_priority_post_types', $this->priority_post_types );
    }

    public function get_mode_thresholds() {
        return $this->mode_thresholds;
    }

    public function get_mode_label( $mode_slug ) {
        $labels = [
            'high_signal'   => __( 'High Signal', 'mira-llm-optimizer' ),
            'balanced'      => __( 'Balanced', 'mira-llm-optimizer' ),
            'comprehensive' => __( 'Comprehensive', 'mira-llm-optimizer' ),
        ];
        return isset( $labels[ $mode_slug ] ) ? $labels[ $mode_slug ] : $labels['balanced'];
    }
}
