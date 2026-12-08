<?php
/**
 * Core registration and routing class for Mira LLM Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Mirallmopt_Core {
    /** @var Mirallmopt_Generator */
    private $generator;

    public function __construct() {
        // Register activation hook
        register_activation_hook( MIRALLMOPT_PLUGIN_FILE, array( $this, 'activate' ) );

        // Rewrite rule flush on new site created in multisite
        add_action( 'wp_initialize_site', array( $this, 'on_new_site' ), 10, 1 );

        // Core initialization
        add_action( 'init', array( $this, 'init' ), 0 );

        // Add options page to Tools menu
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( MIRALLMOPT_PLUGIN_FILE ), array( $this, 'add_settings_link' ) );

        // Initialize SEO integrations
        add_action( 'init', array( $this, 'init_seo_integrations' ), -1 );

        // Register settings
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_init', array( $this, 'maybe_trigger_initial_generation' ), 20 );

        // Remove third-party notices on settings page
        add_action( 'admin_init', array( $this, 'remove_third_party_notices' ) );

        // Admin scripts and styles
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

        // Output sitemap meta tag in head
        add_action( 'wp_head', array( $this, 'wp_head' ) );

        // Canonical redirect filter override
        add_filter( 'redirect_canonical', array( $this, 'redirect_canonical' ), 10, 2 );

        // Always add llms.txt to robots.txt (no opt-in gate)
        add_filter( 'robots_txt', array( $this, 'add_llms_to_robots_txt' ), 10, 2 );

        // Run v2 migration if needed
        add_action( 'init', array( $this, 'maybe_migrate_v2' ), 5 );
    }

    public function redirect_canonical( $redirect_url, $requested_url ) {
        $redirect = wp_parse_url( $redirect_url );
        if ( isset( $redirect['path'] ) ) {
            $path = strtolower( $redirect['path'] );
            if ( strpos( $path, 'llms' ) !== false ) {
                return false; // Prevent trailing slash redirects for llms.txt & llms-full.txt
            }
        }
        return $redirect_url;
    }

    public function wp_head() {
        echo '<link rel="llms-sitemap" data-mira-optimizer="true" href="' . esc_url( home_url( '/llms.txt' ) ) . '" />' . "\n";
    }

    /**
     * Get the placeholder post to track modification timestamps
     */
    public function get_llms_post() {
        $posts = get_posts( array(
            'post_type'      => 'mirallmopt_txt',
            'posts_per_page' => 1,
            'post_status'    => 'publish',
        ) );
        return ! empty( $posts ) ? $posts[0] : null;
    }

    public function init() {
        // Register placeholder post type
        $this->create_post_type();

        // Load and instantiate generator
        require_once MIRALLMOPT_PLUGIN_DIR . 'includes/class-mira-llm-generator.php';
        $this->generator = new Mirallmopt_Generator();

        // Ensure rewrite rules are flushed if activation flag is set
        if ( get_option( 'mirallmopt_flush_rewrite_rules' ) ) {
            $this->add_rewrite_rules();
            flush_rewrite_rules();
            delete_option( 'mirallmopt_flush_rewrite_rules' );
        }

        // Clean up legacy crawler options if they exist
        if ( get_option( 'mirallmopt_local_log' ) ) {
            delete_option( 'mirallmopt_local_log' );
        }
        if ( get_option( 'mirallmopt_bot_hits_today' ) ) {
            delete_option( 'mirallmopt_bot_hits_today' );
        }

        // Routing rewrite rules
        $this->add_rewrite_rules();
        add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
        add_action( 'template_redirect', array( $this, 'handle_llms_request' ) );
    }

    public function create_post_type() {
        register_post_type( 'mirallmopt_txt', array(
            'public'               => false,
            'publicly_queryable'   => false,
            'show_ui'              => false,
            'show_in_menu'         => false,
            'show_in_admin_bar'    => false,
            'show_in_nav_menus'    => false,
            'show_in_rest'         => false,
            'rewrite'              => false,
            'capability_type'      => 'post',
            'has_archive'          => false,
            'hierarchical'         => false,
            'supports'             => array( 'title', 'editor' ),
            'exclude_from_sitemap' => true,
        ) );
    }

    public function init_seo_integrations() {
        if ( class_exists( 'RankMath' ) ) {
            require_once MIRALLMOPT_PLUGIN_DIR . 'includes/seo/rank-math.php';
        }
        if ( defined( 'WPSEO_VERSION' ) && class_exists( 'WPSEO_Sitemaps' ) ) {
            require_once MIRALLMOPT_PLUGIN_DIR . 'includes/seo/yoast.php';
        }
        if ( defined( 'SLIM_SEO_VER' ) ) {
            require_once MIRALLMOPT_PLUGIN_DIR . 'includes/seo/slim-seo.php';
        }
        if ( function_exists( 'aioseo' ) ) {
            require_once MIRALLMOPT_PLUGIN_DIR . 'includes/seo/aioseo.php';
        }
    }

    /**
     * One-time migration from v1 settings to v2 settings schema.
     * Maps removed settings to the new AI Optimization Mode.
     */
    public function maybe_migrate_v2() {
        if ( get_option( 'mirallmopt_schema_version' ) === '2.0' ) {
            return;
        }

        $old = get_option( 'mirallmopt_generator_settings', array() );

        // Only migrate if this looks like a v1 settings array
        if ( empty( $old ) || isset( $old['optimization_mode'] ) ) {
            update_option( 'mirallmopt_schema_version', '2.0', false );
            return;
        }

        // Infer AI mode from old v1 settings
        $mode = 'balanced'; // safe default
        if ( ! empty( $old['detailed_content'] ) && ! empty( $old['include_taxonomies'] ) ) {
            $mode = 'comprehensive';
        } elseif ( empty( $old['detailed_content'] ) && empty( $old['include_excerpts'] ) ) {
            $mode = 'high_signal';
        }

        // Build new clean settings — only the fields that survive v2
        $new = array(
            'post_types'        => isset( $old['post_types'] ) ? $old['post_types'] : array( 'page', 'post' ),
            'post_name'         => isset( $old['post_name'] ) ? $old['post_name'] : array(),
            'max_posts'         => isset( $old['max_posts'] ) ? max( (int) $old['max_posts'], 1 ) : 200,
            'max_words'         => isset( $old['max_words'] ) ? max( (int) $old['max_words'], 1 ) : 500,
            'update_frequency'  => isset( $old['update_frequency'] ) && in_array( $old['update_frequency'], array( 'immediate', 'daily', 'weekly' ), true )
                                   ? $old['update_frequency'] : 'immediate',
            'optimization_mode' => $mode,
        );

        update_option( 'mirallmopt_generator_settings', $new );
        update_option( 'mirallmopt_schema_version', '2.0', false );

        // Ensure robots.txt Sitemap directive is enabled (was opt-in in v1)
        update_option( 'mirallmopt_add_to_robots', '1' );
    }

    public function register_settings() {
        register_setting(
            'mirallmopt_generator_settings',
            'mirallmopt_generator_settings',
            array(
                'type'              => 'array',
                'sanitize_callback' => array( $this, 'sanitize_settings' ),
                'default'           => array(
                    'post_types'        => array( 'page', 'post' ),
                    'post_name'         => array(),
                    'max_posts'         => 200,
                    'max_words'         => 500,
                    'update_frequency'  => 'immediate',
                    'optimization_mode' => 'balanced',
                ),
            )
        );
    }

    public function sanitize_settings( $value ) {
        global $wpdb;
        if ( ! is_array( $value ) ) {
            return array();
        }
        $clean    = array();
        $settings = $this->generator ? $this->generator->get_generator_settings() : array();

        // 1. Post types
        $clean['post_types'] = array();
        if ( isset( $value['post_types'] ) && is_array( $value['post_types'] ) ) {
            $valid_types = get_post_types( array( 'public' => true ) );
            foreach ( $value['post_types'] as $type ) {
                if ( in_array( $type, $valid_types, true ) && $type !== 'attachment' && $type !== 'mirallmopt_txt' ) {
                    $clean['post_types'][] = sanitize_key( $type );
                }
            }
        }
        if ( empty( $clean['post_types'] ) ) {
            $clean['post_types'] = array( 'page', 'post' );
        }

        // 2. Custom post names (advanced panel — kept for developer escape hatch)
        $clean['post_name'] = array();
        if ( isset( $value['post_name'] ) && is_array( $value['post_name'] ) ) {
            foreach ( $value['post_name'] as $name => $custom_name ) {
                $clean['post_name'][ $name ] = sanitize_text_field( $custom_name );
            }
        }

        // 3. Limits
        $clean['max_posts'] = isset( $value['max_posts'] ) ? min( max( absint( $value['max_posts'] ), 1 ), 100000 ) : 200;
        $clean['max_words'] = isset( $value['max_words'] ) ? min( max( absint( $value['max_words'] ), 50 ), 100000 ) : 500;

        // 4. Update frequency
        $clean['update_frequency'] = isset( $value['update_frequency'] ) && in_array( $value['update_frequency'], array( 'immediate', 'daily', 'weekly' ), true )
            ? sanitize_key( $value['update_frequency'] )
            : 'immediate';

        // 5. AI optimization mode
        $clean['optimization_mode'] = isset( $value['optimization_mode'] ) && in_array( $value['optimization_mode'], array( 'high_signal', 'balanced', 'comprehensive' ), true )
            ? sanitize_key( $value['optimization_mode'] )
            : 'balanced';

        // Invalidate cache if mode or post types changed (forces re-index with new scoring)
        $old_mode       = isset( $settings['optimization_mode'] ) ? $settings['optimization_mode'] : 'balanced';
        $old_post_types = isset( $settings['post_types'] ) ? $settings['post_types'] : array();
        if ( $clean['optimization_mode'] !== $old_mode || $clean['post_types'] !== $old_post_types ) {
            $table_cache = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query( $wpdb->prepare( "DELETE FROM %i", $table_cache ) );
        }

        return $clean;
    }

    public function enqueue_admin_scripts( $hook ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing verification
        if ( isset( $_GET['page'] ) && $_GET['page'] === 'mirallmopt-optimizer' ) {
            wp_enqueue_script( 'jquery-ui-sortable' );

            wp_enqueue_style( 'mirallmopt-admin-styles', MIRALLMOPT_PLUGIN_URL . 'admin/admin-styles.css', array( 'dashicons' ), MIRALLMOPT_VERSION );
            wp_enqueue_script( 'mirallmopt-admin-script', MIRALLMOPT_PLUGIN_URL . 'admin/admin-script.js', array( 'jquery' ), MIRALLMOPT_VERSION, true );

            wp_localize_script( 'mirallmopt-admin-script', 'MIRALLMOPT_GEN', array(
                'nonce' => wp_create_nonce( 'mirallmopt_gen_nonce' ),
            ) );
            return;
        }

        // Metabox styles on post editing screens (always enabled — no setting gate)
        if ( $hook === 'post.php' || $hook === 'post-new.php' ) {
            $settings         = get_option( 'mirallmopt_generator_settings', array() );
            $enabled_types    = isset( $settings['post_types'] ) ? $settings['post_types'] : array( 'page', 'post' );
            $screen           = get_current_screen();
            $post_type        = $screen ? $screen->post_type : get_post_type();

            if ( in_array( $post_type, $enabled_types, true ) ) {
                wp_enqueue_style( 'mirallmopt-admin-styles', MIRALLMOPT_PLUGIN_URL . 'admin/admin-styles.css', array( 'dashicons' ), MIRALLMOPT_VERSION );
            }
        }
    }

    public function activate( $network_wide = false ) {
        if ( is_multisite() && $network_wide ) {
            foreach ( get_sites( array( 'fields' => 'ids' ) ) as $blog_id ) {
                switch_to_blog( $blog_id );
                $this->add_rewrite_rules();
                flush_rewrite_rules();
                restore_current_blog();
            }
        } else {
            $this->add_rewrite_rules();
            flush_rewrite_rules();
        }
    }

    public function on_new_site( $new_site ) {
        if ( ! is_plugin_active_for_network( plugin_basename( MIRALLMOPT_PLUGIN_FILE ) ) ) {
            return;
        }
        switch_to_blog( $new_site->blog_id );
        $this->add_rewrite_rules();
        flush_rewrite_rules();
        restore_current_blog();
    }

    public function add_admin_menu() {
        add_submenu_page(
            'tools.php',
            __( 'Mira LLM Optimizer', 'mira-llm-optimizer' ),
            __( 'LLM Optimizer', 'mira-llm-optimizer' ),
            'manage_options',
            'mirallmopt-optimizer',
            array( $this, 'render_admin_page' )
        );
    }

    public function add_settings_link( $links ) {
        $settings_link = '<a href="tools.php?page=mirallmopt-optimizer">' . __( 'Settings', 'mira-llm-optimizer' ) . '</a>';
        $donate_link   = '<a href="https://buymeacoffee.com/miiiira" target="_blank" style="color: #D31238; font-weight: bold;">' . __( 'Donate', 'mira-llm-optimizer' ) . '</a>';
        array_unshift( $links, $settings_link );
        $links[] = $donate_link;
        return $links;
    }

    public function render_admin_page() {
        include MIRALLMOPT_PLUGIN_DIR . 'admin/admin-page.php';
    }

    public function add_rewrite_rules() {
        global $wp_rewrite;
        if ( $wp_rewrite ) {
            $wp_rewrite->add_rule( 'llms.txt$',      'index.php?mirallmopt_txt=1',  'top' );
            $wp_rewrite->add_rule( 'llms-full.txt$', 'index.php?mirallmopt_full=1', 'top' );
        }
    }

    public function add_query_vars( $vars ) {
        $vars[] = 'mirallmopt_txt';
        $vars[] = 'mirallmopt_full';
        return $vars;
    }

    public function handle_llms_request() {
        if ( get_query_var( 'mirallmopt_txt' ) ) {
            // Always serve noindex headers — llms.txt should never be search-indexed
            header( 'X-Robots-Tag: noindex, nofollow' );
            $content = apply_filters( 'mirallmopt_get_file_content', '', 'llms.txt' );
            header( 'Content-Type: text/plain; charset=utf-8' );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text file output
            echo $content;
            exit;
        }

        if ( get_query_var( 'mirallmopt_full' ) ) {
            header( 'X-Robots-Tag: noindex, nofollow' );
            $content = apply_filters( 'mirallmopt_get_file_content', '', 'llms-full.txt' );
            header( 'Content-Type: text/plain; charset=utf-8' );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text file output
            echo $content;
            exit;
        }
    }

    /**
     * Always append the llms.txt Sitemap directive to robots.txt.
     * No opt-in gate — this is always correct behavior.
     */
    public function add_llms_to_robots_txt( $output, $public ) {
        $llms_url = home_url( '/llms.txt' );
        // Avoid adding a duplicate line if somehow already present
        if ( strpos( $output, $llms_url ) === false ) {
            $output .= "\nSitemap: " . esc_url( $llms_url ) . "\n";
        }
        return $output;
    }

    public function maybe_trigger_initial_generation() {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( get_option( 'mirallmopt_pending_initial_generation' ) ) {
            $this->maybe_auto_generate_files( true );
        }
    }

    public function remove_third_party_notices() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['page'] ) && $_GET['page'] === 'mirallmopt-optimizer' ) {
            remove_all_actions( 'admin_notices' );
            remove_all_actions( 'all_admin_notices' );
            remove_all_actions( 'user_admin_notices' );
        }
    }

    public function maybe_auto_generate_files( $force = false ) {
        if ( ! $force && ! get_option( 'mirallmopt_pending_initial_generation' ) ) {
            return;
        }

        $upload_dir = wp_upload_dir();
        $siteurl    = get_option( 'siteurl' );
        $domain     = $siteurl ? wp_parse_url( $siteurl, PHP_URL_HOST ) : 'localhost';
        $file_txt   = $upload_dir['basedir'] . '/mirallmopt/' . $domain . '.llms.txt';

        if ( ! file_exists( $file_txt ) ) {
            if ( $this->generator ) {
                $this->generator->create_cache_table_if_not_exists();
                $this->generator->update_files();
            }
        }

        delete_option( 'mirallmopt_pending_initial_generation' );
    }
}
