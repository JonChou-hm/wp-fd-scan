<?php

/**
 * Plugin Name: Ferric Links - Non-Destructive Internal Linking
 * Plugin URI:  https://ferriclabs.com/ferric-links
 * Description: Intelligent, non-destructive internal linking for WordPress. Auto-link rules applied at render time (your content is never modified), smart phrase-based link suggestions (outbound + inbound), orphan finder with one-click inbound-link fixer, broken-link reports, internal-link click tracking, CSV import/export, an ignore list, self-healing links that never 404 on slug changes, multilingual-aware linking (WPML/Polylang), topical clusters, list-table columns and an editor sidebar. Built to stay fast: cached rules, a keyword pre-filter before any DOM work, cached reports, and a non-blocking click beacon.
 * Version:     1.29.2
 * Author:      Ferric Labs
 * Author URI:  https://ferriclabs.com
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ferric-links
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
define( 'LINKFORGE_VER', '1.29.2' );
define( 'LINKFORGE_OPT', 'linkforge_settings' );
define( 'LINKFORGE_CACHE', 'linkforge_scan' );
/* ---- Freemius: licensing, checkout, updates (merchant of record) ---- */
if ( !function_exists( 'linkforge_fs' ) ) {
    function linkforge_fs() {
        global $linkforge_fs;
        if ( !isset( $linkforge_fs ) && file_exists( dirname( __FILE__ ) . '/freemius/start.php' ) ) {
            require_once dirname( __FILE__ ) . '/freemius/start.php';
            try {
                $linkforge_fs = fs_dynamic_init( array(
                    'id'               => '34958',
                    'slug'             => 'ferric-links',
                    'premium_slug'     => 'ferric-links-premium',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_852691b93ee2fd4a6be7ce29a1f81',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'    => 'ferric-links',
                        'support' => false,
                    ),
                    'is_live'          => true,
                ) );
                do_action( 'linkforge_fs_loaded' );
            } catch ( Exception $e ) {
                $linkforge_fs = null;
                // SDK misconfig must never take the site down
            }
        }
        return ( isset( $linkforge_fs ) ? $linkforge_fs : null );
    }

    linkforge_fs();
    // Lets the SDK auto-deactivate the free version when Pro is activated over it.
    if ( linkforge_fs() ) {
        linkforge_fs()->set_basename( false, __FILE__ );
        linkforge_fs()->add_action( 'after_uninstall', 'linkforge_fs_uninstall_cleanup' );
    }
}
/**
 * Uninstall cleanup, run through Freemius' after_uninstall hook (wp.org-compliant:
 * no uninstall.php, so the SDK's own uninstall flow always runs first).
 * Because Ferric Links is non-destructive, post content was never modified - deleting
 * the plugin simply removes the render-time links. This tidies Ferric Links' own
 * tables, options and caches so no orphaned data is left behind.
 */
function linkforge_fs_uninstall_cleanup() {
    global $wpdb;
    // Drop Ferric Links' own tables (rules + click tracking + external links + keywords).
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}linkforge_rules" );
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}linkforge_clicks" );
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}linkforge_extlinks" );
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}linkforge_kw" );
    // Clear the exact-expiry cache-purge cron and the daily click-retention cron.
    wp_clear_scheduled_hook( 'linkforge_expire' );
    wp_clear_scheduled_hook( 'linkforge_prune' );
    // Remove options.
    delete_option( 'linkforge_settings' );
    delete_option( 'linkforge_db_ver' );
    // Remove all Ferric Links transients (scan, vectors, clusters, active-rules cache,
    // and the per-post signal/text caches).
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%linkforge%'" );
    // Remove per-post bookkeeping meta (AI embeddings, target keywords, commit markers
    // and content backups). Note: links that were COMMITTED to content stay in your
    // posts on purpose - that is the whole point of committing (owned SEO that survives
    // uninstall). We only drop Ferric Links' own bookkeeping, not your content.
    $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_linkforge_embed', '_linkforge_target_kw', '_linkforge_committed', '_linkforge_content_backup')" );
    // Per-admin tour flag (was left behind).
    delete_metadata(
        'user',
        0,
        'linkforge_tour_seen',
        '',
        true
    );
    // Transients also live in the object cache on Redis/Memcached hosts, where a
    // wp_options LIKE sweep finds nothing.
    foreach ( [
        'linkforge_clusters',
        'linkforge_scan',
        'linkforge_extscan',
        'linkforge_keymap',
        'linkforge_suggestions',
        'linkforge_vectors',
        'linkforge_rules_active',
        'linkforge_extlinks',
        'linkforge_rep_broken',
        'linkforge_rep_extdom',
        'linkforge_rep_extbroken'
    ] as $t ) {
        delete_transient( $t );
    }
    wp_cache_flush();
}

/**
 * Premium gate. Freemius (can_use_premium_code) is the source of truth; the
 * overrides below exist for development and free-tier previewing only.
 */
if ( !function_exists( 'linkforge_is_premium' ) ) {
    function linkforge_is_premium() {
        // Free-build / preview overrides (both force the FREE tier):
        //  - define('LINKFORGE_FORCE_FREE', true) in wp-config.php for a durable switch;
        //  - append &lf_preview=free to any Ferric Links admin URL to preview as an admin.
        if ( defined( 'LINKFORGE_FORCE_FREE' ) && LINKFORGE_FORCE_FREE ) {
            return false;
        }
        if ( isset( $_GET['lf_preview'] ) && $_GET['lf_preview'] === 'free' && function_exists( 'is_admin' ) && is_admin() && function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
            return false;
        }
        // Dev/demo installs (our own sites): stay fully unlocked without a license.
        if ( defined( 'LINKFORGE_DEV_PREMIUM' ) && LINKFORGE_DEV_PREMIUM ) {
            return true;
        }
        // Real license check.
        $fs = ( function_exists( 'linkforge_fs' ) ? linkforge_fs() : null );
        if ( $fs ) {
            return (bool) $fs->can_use_premium_code();
        }
        // SDK not present (bare development checkout): behave as before.
        return (bool) apply_filters( 'linkforge_is_premium', true );
    }

}
/**
 * Ferric Links - a non-destructive internal-linking engine.
 *
 * Design goal: NEVER rewrite post_content.
 * All auto-links are injected on the `the_content` filter at render time, so the
 * stored content stays byte-for-byte intact (no block/shortcode corruption) and
 * every link is instantly reversible by toggling a rule off.
 *
 * The reporting layer counts EFFECTIVE links - both the links physically present
 * in your content and the ones Ferric Links injects via active rules - so the orphan
 * finder reflects exactly what a visitor sees, not just what is stored.
 */
final class Linkforge_Core {
    private static $inst = null;

    private $table_rules;

    private $table_clicks;

    private $table_extlinks;

    private $table_kw;

    private $ai_error = '';

    private $llm_error = '';

    public static function instance() {
        if ( self::$inst === null ) {
            self::$inst = new self();
        }
        return self::$inst;
    }

    private function __construct() {
        global $wpdb;
        $this->table_rules = $wpdb->prefix . 'linkforge_rules';
        $this->table_clicks = $wpdb->prefix . 'linkforge_clicks';
        $this->table_extlinks = $wpdb->prefix . 'linkforge_extlinks';
        $this->table_kw = $wpdb->prefix . 'linkforge_kw';
        register_activation_hook( __FILE__, [$this, 'activate'] );
        add_action( 'admin_menu', [$this, 'admin_menu'] );
        add_action( 'admin_enqueue_scripts', [$this, 'admin_assets'] );
        add_action( 'admin_init', [$this, 'maybe_upgrade'] );
        // The non-destructive linker.
        add_filter( 'the_content', [$this, 'auto_link_content'], 25 );
        // Integrated list-table columns (the "woven into WordPress" feel).
        add_filter(
            'manage_posts_columns',
            [$this, 'add_column_posts'],
            10,
            2
        );
        add_action(
            'manage_posts_custom_column',
            [$this, 'render_column'],
            10,
            2
        );
        add_filter( 'manage_pages_columns', [$this, 'add_column_pages'] );
        add_action(
            'manage_pages_custom_column',
            [$this, 'render_column'],
            10,
            2
        );
        // Editor sidebar (inline link suggestions while writing).
        add_action( 'add_meta_boxes', [$this, 'add_meta_box'] );
        // Keep the cached scan fresh.
        add_action( 'save_post', [$this, 'invalidate_scan'] );
        add_action( 'deleted_post', [$this, 'invalidate_scan'] );
        // AJAX endpoints (admin only).
        add_action( 'wp_ajax_linkforge_scan', [$this, 'ajax_scan'] );
        add_action( 'wp_ajax_linkforge_addrule', [$this, 'ajax_add_rule'] );
        add_action( 'wp_ajax_linkforge_delrule', [$this, 'ajax_del_rule'] );
        add_action( 'wp_ajax_linkforge_toggle', [$this, 'ajax_toggle'] );
        add_action( 'wp_ajax_linkforge_broken', [$this, 'ajax_broken'] );
        add_action( 'wp_ajax_linkforge_report', [$this, 'ajax_report'] );
        add_action( 'wp_ajax_linkforge_recalc', [$this, 'ajax_recalc'] );
        add_action( 'wp_ajax_linkforge_inbound', [$this, 'ajax_inbound'] );
        add_action( 'wp_ajax_linkforge_page', [$this, 'ajax_page'] );
        add_action( 'linkforge_prune', [$this, 'cron_prune'] );
        // One-click full scan + best-practice setup (onboarding) + guided tour.
        add_action( 'wp_ajax_linkforge_setup', [$this, 'ajax_setup'] );
        add_action( 'wp_ajax_linkforge_tour_seen', [$this, 'ajax_tour_seen'] );
        // Whole-site suggestions + one-click bulk add (free).
        add_action( 'wp_ajax_linkforge_bulkadd', [$this, 'ajax_bulk_add'] );
        add_action( 'wp_ajax_linkforge_rescan_sug', [$this, 'ajax_rescan_sug'] );
    }

    /* ------------------------------------------------------------------ */
    /* Setup                                                               */
    /* ------------------------------------------------------------------ */
    public function activate() {
        $this->install_tables();
        if ( get_option( LINKFORGE_OPT ) === false ) {
            update_option( LINKFORGE_OPT, [
                'max_total'       => 8,
                'new_tab'         => 0,
                'post_types'      => ['post', 'page'],
                'target_map'      => [],
                'skip_headings'   => 1,
                'skip_first_para' => 1,
                'skip_title_bar'  => 1,
                'track_clicks'    => 1,
            ] );
        }
        update_option( 'linkforge_db_ver', LINKFORGE_VER );
    }

    /** Creates/updates both tables. Idempotent (dbDelta). */
    private function install_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "CREATE TABLE {$this->table_rules} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            keyword VARCHAR(255) NOT NULL,\n            target_url VARCHAR(500) NOT NULL,\n            target_id BIGINT UNSIGNED DEFAULT 0,\n            max_per_page SMALLINT NOT NULL DEFAULT 1,\n            case_sensitive TINYINT(1) NOT NULL DEFAULT 0,\n            active TINYINT(1) NOT NULL DEFAULT 1,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY active (active)\n        ) {$charset};" );
        dbDelta( "CREATE TABLE {$this->table_clicks} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            target_url VARCHAR(500) NOT NULL,\n            source_url VARCHAR(500) NOT NULL,\n            rule_id BIGINT UNSIGNED DEFAULT 0,\n            clicked_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY target_url (target_url(191)),\n            KEY source_url (source_url(191)),\n            KEY clicked_at (clicked_at)\n        ) {$charset};" );
        dbDelta( "CREATE TABLE {$this->table_extlinks} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            url VARCHAR(500) NOT NULL,\n            rel VARCHAR(80) NOT NULL DEFAULT '',\n            expires_at DATETIME NULL DEFAULT NULL,\n            note VARCHAR(255) NOT NULL DEFAULT '',\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY url (url(191))\n        ) {$charset};" );
        // Per-language keyword variants (Pro, multilingual): a rule can fire on the
        // right phrase in each translated language, not just the original.
        dbDelta( "CREATE TABLE {$this->table_kw} (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n            rule_id BIGINT UNSIGNED NOT NULL,\n            lang VARCHAR(12) NOT NULL DEFAULT '',\n            keyword VARCHAR(255) NOT NULL,\n            created_at DATETIME NOT NULL,\n            PRIMARY KEY (id),\n            KEY rule_id (rule_id),\n            KEY lang (lang)\n        ) {$charset};" );
    }

    /** Runs on admin_init: builds the clicks table on installs that predate it. */
    public function maybe_upgrade() {
        if ( wp_doing_ajax() ) {
            return;
        }
        // never run schema work on (public) ajax requests
        if ( !wp_next_scheduled( 'linkforge_prune' ) ) {
            wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'linkforge_prune' );
        }
        if ( get_option( 'linkforge_db_ver' ) === LINKFORGE_VER ) {
            return;
        }
        $this->install_tables();
        global $wpdb;
        // Only stamp the version if the tables really exist, so a failed install retries.
        $ok = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $this->table_rules ) ) === $this->table_rules;
        if ( !$ok ) {
            return;
        }
        update_option( 'linkforge_db_ver', LINKFORGE_VER );
    }

    private function settings() {
        $s = get_option( LINKFORGE_OPT, [] );
        return wp_parse_args( $s, [
            'max_total'       => 8,
            'new_tab'         => 0,
            'post_types'      => ['post', 'page'],
            'skip_headings'   => 1,
            'skip_first_para' => 1,
            'skip_title_bar'  => 1,
            'track_clicks'    => 1,
            'ignore_phrases'  => '',
            'ai_enabled'      => 0,
            'ai_provider'     => 'openai',
            'ai_key'          => '',
            'ai_model'        => '',
            'ml_enabled'      => 1,
            'ml_fallback'     => 0,
            'internal_rel'    => '',
            'external_rel'    => '',
            'llm_enabled'     => 0,
            'llm_key'         => '',
            'llm_model'       => '',
            'cache_purge'     => 1,
        ] );
    }

    /** Allowed rel presets shown in dropdowns. */
    private function rel_options() {
        return [
            ''                   => __( 'Follow (default)', 'ferric-links' ),
            'nofollow'           => __( 'Nofollow', 'ferric-links' ),
            'sponsored'          => __( 'Sponsored (paid)', 'ferric-links' ),
            'ugc'                => __( 'UGC', 'ferric-links' ),
            'nofollow sponsored' => __( 'Nofollow + Sponsored', 'ferric-links' ),
        ];
    }

    private function sanitize_rel( $rel ) {
        $allowed = [
            'nofollow',
            'sponsored',
            'ugc',
            'noopener',
            'noreferrer'
        ];
        $tokens = array_values( array_unique( array_filter( preg_split( '/\\s+/', strtolower( (string) $rel ) ) ) ) );
        $tokens = array_values( array_intersect( $tokens, $allowed ) );
        return implode( ' ', $tokens );
    }

    private function norm_url( $u ) {
        return untrailingslashit( strtok( (string) $u, '#' ) );
    }

    /* ------------------------------------------------------------------ */
    /* Exact cache purge on external-link expiry (WP-Cron)                  */
    /* ------------------------------------------------------------------ */
    /**
     * Fire a purge across the common cache plugins + object cache, so a newly
     * expired (or newly saved) external link takes effect immediately instead of
     * on the next natural cache refresh. Best-effort and fully guarded.
     */
    private $purged_this_request = false;

    private function purge_site_cache( $flush_object = true ) {
        if ( function_exists( 'rocket_clean_domain' ) ) {
            rocket_clean_domain();
        }
        // WP Rocket
        if ( function_exists( 'w3tc_flush_all' ) ) {
            w3tc_flush_all();
        }
        // W3 Total Cache
        if ( function_exists( 'wpfc_clear_all_cache' ) ) {
            wpfc_clear_all_cache( true );
        }
        // WP Fastest Cache
        if ( function_exists( 'wp_cache_clear_cache' ) ) {
            wp_cache_clear_cache();
        }
        // WP Super Cache
        if ( has_action( 'litespeed_purge_all' ) ) {
            do_action( 'litespeed_purge_all' );
        }
        if ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
            do_action( 'cache_enabler_clear_complete_cache' );
        }
        if ( is_callable( ['WpeCommon', 'purge_varnish_cache'] ) ) {
            WpeCommon::purge_varnish_cache();
        }
        // WP Engine
        if ( $flush_object && function_exists( 'wp_cache_flush' ) ) {
            wp_cache_flush();
        }
        // object cache
        do_action( 'linkforge_cache_purged' );
    }

    /** Page-cache purge, at most once per request (rule edits can arrive in bursts). */
    private function purge_page_cache_once() {
        if ( $this->purged_this_request ) {
            return;
        }
        $this->purged_this_request = true;
        $this->purge_site_cache( false );
    }

    /** WP-Cron daily: keep the clicks table bounded. Raw clicks older than the
     *  retention window (filterable, default 180 days) are pruned in chunks. */
    public function cron_prune() {
        global $wpdb;
        $days = max( 30, (int) apply_filters( 'linkforge_clicks_retention_days', 180 ) );
        $cut = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $days * DAY_IN_SECONDS );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table_clicks} WHERE clicked_at < %s LIMIT 20000", $cut ) );
    }

    /** Keywords to match for a rule on the current request: base + current-language
     *  variants (only when a translated page is being rendered). On the free tier
     *  this is just the base keyword - the multilingual variant layer is Pro. */
    private function rule_keywords( $rule_id, $base ) {
        $kws = [$base];
        return array_values( array_unique( $kws ) );
    }

    /**
     * One-click onboarding: apply best-practice settings (without clobbering anything
     * the user already set) and populate every on-demand report so the whole plugin is
     * ready without visiting each tab. Deliberately skips the two LIVE broken-link
     * network checks - those hit external servers and stay one-click on the Reports tab.
     */
    public function ajax_setup() {
        $this->guard();
        $s = get_option( LINKFORGE_OPT, [] );
        $best = [
            'max_total'       => 8,
            'new_tab'         => 0,
            'skip_headings'   => 1,
            'skip_first_para' => 1,
            'skip_title_bar'  => 1,
            'track_clicks'    => 1,
            'cache_purge'     => 1,
            'ml_enabled'      => 1,
        ];
        foreach ( $best as $k => $v ) {
            if ( !isset( $s[$k] ) ) {
                $s[$k] = $v;
            }
        }
        // fill missing only, never override
        if ( empty( $s['post_types'] ) ) {
            $s['post_types'] = ['post', 'page'];
        }
        update_option( LINKFORGE_OPT, $s );
        // Populate the fast, read-only scans/reports (Pro reports only when Pro).
        // The first call clears every cache; the client loop re-calls with resume=1 on a
        // partial, and stages that already completed are cached and skip instantly.
        if ( empty( $_POST['resume'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
            $this->invalidate_rules();
            $this->invalidate_scan();
            // also clears vectors, clusters and keymap
            delete_transient( 'linkforge_suggestions' );
            delete_transient( 'linkforge_extscan' );
        }
        $this->maybe_send_partial( $this->get_scan() );
        // Whole-site suggestions build with the scan (free).
        $this->maybe_send_partial( $this->get_suggestions() );
        $sug = $this->get_suggestions();
        $km = null;
        wp_send_json_success( [
            'stats'       => $this->stats(),
            'suggestions' => ( is_array( $sug ) ? count( $sug['items'] ) : 0 ),
            'cannibal'    => ( is_array( $km ) ? count( $km['cannibal'] ) : 0 ),
        ] );
    }

    /** Remember that this admin has seen (or skipped) the guided tour. */
    public function ajax_tour_seen() {
        $this->guard();
        update_user_meta( get_current_user_id(), 'linkforge_tour_seen', 1 );
        wp_send_json_success();
    }

    /* ------------------------------------------------------------------ */
    /* Render-time auto-linker (the core, non-destructive)                 */
    /* ------------------------------------------------------------------ */
    public function auto_link_content( $content ) {
        if ( is_admin() || is_feed() || !is_singular() || empty( $content ) ) {
            return $content;
        }
        // Theme-independent scoping: the_content also fires for title bars, widgets,
        // related-post blocks and secondary loops. Restricting to the main query in
        // the loop means we only ever touch the real article body, on any theme.
        // Filterable escape hatch for themes/builders that render the body outside
        // a classic loop (return true from the filter to link anyway).
        if ( empty( $this->direct_call ) && !apply_filters( 'linkforge_should_link', in_the_loop() && is_main_query(), $content ) ) {
            return $content;
        }
        $s = $this->settings();
        if ( !in_array( get_post_type(), (array) $s['post_types'], true ) ) {
            return $content;
        }
        // ---- Internal auto-link rules pipeline (may end up empty) ----
        // Committed posts already carry baked-in links in their content, so skip the
        // render-time internal linker for them (external management still runs below).
        $rules = ( get_post_meta( get_the_ID(), '_linkforge_committed', true ) ? [] : $this->get_active_rules() );
        $internalRel = $this->sanitize_rel( $s['internal_rel'] ?? '' );
        if ( !empty( $rules ) ) {
            // Attach each rule's effective keyword list (base + current-language
            // variants on a translated page), then cheap pre-filter: keep rules whose
            // any keyword literally appears in the content.
            foreach ( $rules as $r ) {
                $r->keywords = $this->rule_keywords( (int) $r->id, $r->keyword );
            }
            $self = $this;
            $rules = array_values( array_filter( $rules, function ( $r ) use($content, $self) {
                foreach ( $r->keywords as $kw ) {
                    if ( $self->kw_in( $content, $kw ) ) {
                        return true;
                    }
                }
                return false;
            } ) );
            // Self-healing + language-aware target resolution (see method notes): resolve
            // target_id to the LIVE permalink (slug changes never 404), drop unpublished
            // targets (no broken link), map to current-language translation, skip self.
            if ( !empty( $rules ) ) {
                $current = untrailingslashit( get_permalink() );
                // One query to warm the cache for every target, instead of one
                // SELECT per get_post_status/get_permalink call below.
                $tids = [];
                foreach ( $rules as $r ) {
                    if ( (int) $r->target_id > 0 ) {
                        $tids[] = (int) $r->target_id;
                    }
                }
                if ( $tids && function_exists( '_prime_post_caches' ) ) {
                    _prime_post_caches( array_unique( $tids ), false, false );
                }
                $resolved = [];
                foreach ( $rules as $r ) {
                    $tid = (int) $r->target_id;
                    $url = $r->target_url;
                    if ( $tid > 0 ) {
                        if ( $tid <= 0 ) {
                            continue;
                        }
                        if ( get_post_status( $tid ) !== 'publish' ) {
                            continue;
                        }
                        $url = get_permalink( $tid );
                    }
                    if ( untrailingslashit( $url ) === $current ) {
                        continue;
                    }
                    $rc = clone $r;
                    $rc->target_url = $url;
                    $resolved[] = $rc;
                }
                $rules = $resolved;
            }
            usort( $rules, function ( $a, $b ) {
                return strlen( $b->keyword ) - strlen( $a->keyword );
            } );
        }
        // ---- External-link management (Pro): rel attributes + hidden auto-expiry ----
        // In the PREMIUM build, enforcement deliberately runs regardless of license
        // state: if a Pro license lapses, silently dropping rel="sponsored" from paid
        // links or reviving expired affiliate links would be an SEO/compliance
        // regression for the site owner. Only the management UI is license-gated.
        // The free build ships without this pipeline entirely.
        $ext = [];
        $globalExtRel = '';
        $extNeeded = false;
        if ( empty( $rules ) && !$extNeeded ) {
            return $content;
        }
        $dom = $this->load_dom( $content );
        if ( !$dom ) {
            return $content;
        }
        $mutations = 0;
        // only re-serialize when we actually changed something
        if ( !empty( $rules ) ) {
            $xpath = new DOMXPath($dom);
            $skip = 'ancestor::a or ancestor::code or ancestor::script or ancestor::style or ancestor::pre';
            if ( !empty( $s['skip_headings'] ) ) {
                $skip .= ' or ancestor::h1 or ancestor::h2 or ancestor::h3 or ancestor::h4 or ancestor::h5 or ancestor::h6';
            }
            if ( !empty( $s['skip_first_para'] ) ) {
                $skip .= ' or ancestor::p[not(preceding::p)]';
            }
            if ( !empty( $s['skip_title_bar'] ) ) {
                $tb = apply_filters( 'linkforge_title_bar_classes', [
                    'page-title-bar',
                    'fusion-page-title',
                    'ast-single-entry-banner',
                    'et_pb_title_container',
                    'page-hero',
                    'entry-hero',
                    'kadence-title',
                    'wp-block-post-title',
                    'entry-header',
                    'page-header',
                    'archive-header'
                ] );
                $p2 = [];
                foreach ( (array) $tb as $c ) {
                    $c = trim( (string) $c );
                    if ( $c === '' || strpos( $c, '"' ) !== false ) {
                        continue;
                    }
                    $p2[] = 'contains(concat(" ", normalize-space(@class), " "), " ' . $c . ' ")';
                }
                if ( $p2 ) {
                    $skip .= ' or ancestor::*[' . implode( ' or ', $p2 ) . ']';
                }
            }
            $nodes = $xpath->query( '//text()[not(' . $skip . ')]' );
            $total = 0;
            $max_total = (int) $s['max_total'];
            $used = [];
            $new_tab = !empty( $s['new_tab'] );
            $baseRel = [];
            if ( $new_tab ) {
                $baseRel[] = 'noopener';
            }
            if ( $internalRel !== '' ) {
                foreach ( explode( ' ', $internalRel ) as $tk ) {
                    $baseRel[] = $tk;
                }
            }
            $baseRel = array_values( array_unique( $baseRel ) );
            $textnodes = [];
            foreach ( $nodes as $n ) {
                $textnodes[] = $n;
            }
            // Indexed loop (not foreach): the tail of a linked text node is pushed
            // back onto the queue so later rules can still match in the remainder.
            for ($ti = 0; $ti < count( $textnodes ); $ti++) {
                $node = $textnodes[$ti];
                if ( $total >= $max_total ) {
                    break;
                }
                if ( !$node->parentNode ) {
                    continue;
                }
                $text = $node->nodeValue;
                if ( trim( $text ) === '' ) {
                    continue;
                }
                foreach ( $rules as $r ) {
                    if ( $total >= $max_total ) {
                        break;
                    }
                    $cap = max( 1, (int) $r->max_per_page );
                    if ( ($used[$r->id] ?? 0) >= $cap ) {
                        continue;
                    }
                    $kwlist = ( isset( $r->keywords ) ? $r->keywords : [$r->keyword] );
                    $matched = null;
                    $offset = 0;
                    $len = 0;
                    foreach ( $kwlist as $kw ) {
                        $flags = ( $r->case_sensitive ? 'u' : 'iu' );
                        $pat = '/(?<![\\p{L}\\p{N}])(' . preg_quote( $kw, '/' ) . ')(?![\\p{L}\\p{N}])/' . $flags;
                        if ( preg_match(
                            $pat,
                            $text,
                            $mm,
                            PREG_OFFSET_CAPTURE
                        ) ) {
                            $offset = $mm[1][1];
                            $matched = $mm[1][0];
                            $len = strlen( $matched );
                            break;
                        }
                    }
                    if ( $matched === null ) {
                        continue;
                    }
                    $before = substr( $text, 0, $offset );
                    $after = substr( $text, $offset + $len );
                    $parent = $node->parentNode;
                    if ( $before !== '' ) {
                        $parent->insertBefore( $dom->createTextNode( $before ), $node );
                    }
                    $a = $dom->createElement( 'a' );
                    $a->setAttribute( 'href', esc_url( $r->target_url ) );
                    $a->setAttribute( 'class', 'linkforge-link' );
                    $a->setAttribute( 'data-lf', (string) (int) $r->id );
                    if ( $new_tab ) {
                        $a->setAttribute( 'target', '_blank' );
                    }
                    if ( $baseRel ) {
                        $a->setAttribute( 'rel', implode( ' ', $baseRel ) );
                    }
                    $a->appendChild( $dom->createTextNode( $matched ) );
                    $parent->insertBefore( $a, $node );
                    $afterNode = null;
                    if ( $after !== '' ) {
                        $afterNode = $dom->createTextNode( $after );
                        $parent->insertBefore( $afterNode, $node );
                    }
                    $parent->removeChild( $node );
                    $used[$r->id] = ($used[$r->id] ?? 0) + 1;
                    $total++;
                    $mutations++;
                    // The remainder of this text node may still contain other
                    // keywords - queue it so later rules get their chance.
                    if ( $afterNode ) {
                        $textnodes[] = $afterNode;
                    }
                    break;
                }
            }
        }
        // Untouched DOM: serve the original bytes. Avoids libxml re-serialization
        // quirks (attribute case, entity/quote normalization) on pages where
        // Ferric Links changed nothing - and skips the serialization cost entirely.
        if ( $mutations === 0 ) {
            return $content;
        }
        $out = $this->save_dom( $dom );
        return ( $out !== null && $out !== '' ? $out : $content );
        // never wipe content
    }

    private function load_dom( $content ) {
        if ( !class_exists( 'DOMDocument' ) ) {
            return false;
        }
        $dom = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors( true );
        // Force UTF-8 with a meta tag so no XML processing instruction leaks out.
        $html = '<div id="linkforge-root">' . $content . '</div>';
        $html = '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html;
        $ok = $dom->loadHTML( $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
        libxml_clear_errors();
        libxml_use_internal_errors( $prev );
        return ( $ok ? $dom : false );
    }

    private function save_dom( $dom ) {
        $xpath = new DOMXPath($dom);
        $root = $xpath->query( '//div[@id="linkforge-root"]' )->item( 0 );
        if ( !$root ) {
            return null;
        }
        // A stray closing tag in the content (common in raw-HTML/page-builder blocks)
        // closes our wrapper early and spills the rest of the page outside it -
        // serializing just the wrapper would then TRUNCATE the content. Bail instead.
        if ( $root->nextSibling !== null ) {
            return null;
        }
        $out = '';
        foreach ( $root->childNodes as $child ) {
            $out .= $dom->saveHTML( $child );
        }
        return $out;
    }

    /** Case-insensitive "does this keyword appear at all" pre-filter. stripos only
     *  case-folds ASCII, so non-ASCII keywords get an mb-aware check. */
    private function kw_in( $haystack, $kw ) {
        if ( $kw === '' ) {
            return false;
        }
        if ( !preg_match( '/[\\x80-\\xff]/', $kw ) ) {
            return stripos( $haystack, $kw ) !== false;
        }
        if ( function_exists( 'mb_stripos' ) ) {
            return mb_stripos( $haystack, $kw ) !== false;
        }
        return stripos( $haystack, $kw ) !== false || strpos( $haystack, $kw ) !== false;
    }

    /* ------------------------------------------------------------------ */
    /* Data helpers                                                        */
    /* ------------------------------------------------------------------ */
    private function get_active_rules() {
        $c = get_transient( 'linkforge_rules_active' );
        if ( is_array( $c ) ) {
            return $c;
        }
        global $wpdb;
        $rows = $wpdb->get_results( "SELECT id, keyword, target_url, target_id, max_per_page, case_sensitive FROM {$this->table_rules} WHERE active = 1" );
        if ( !is_array( $rows ) ) {
            $rows = [];
        }
        set_transient( 'linkforge_rules_active', $rows, 12 * HOUR_IN_SECONDS );
        return $rows;
    }

    public function invalidate_rules() {
        delete_transient( 'linkforge_rules_active' );
        $this->invalidate_scan();
        // Rule/settings changes alter what visitors see, but on page-cached sites the
        // old HTML would keep serving. Purge so toggling a rule off really removes
        // the link - the reversibility promise. (Honors the cache_purge setting.)
        if ( !empty( $this->settings()['cache_purge'] ) ) {
            $this->purge_page_cache_once();
        }
    }

    private function get_all_rules() {
        global $wpdb;
        return $wpdb->get_results( "SELECT * FROM {$this->table_rules} ORDER BY created_at DESC" );
    }

    private $direct_call = false;

    /** PUBLIC: run Ferric Links over HTML that never passes through the_content. */
    public function link_html( $html ) {
        if ( !is_string( $html ) || $html === '' ) {
            return $html;
        }
        $this->direct_call = true;
        $out = $this->auto_link_content( $html );
        $this->direct_call = false;
        return $out;
    }

    /** Index of link targets: published posts/pages (id,title,url). */
    private function targets( $source_type = '' ) {
        $s = $this->settings();
        if ( $source_type === '' ) {
            $source_type = ( get_post_type() ?: 'post' );
        }
        static $cache = [];
        if ( isset( $cache[$source_type] ) ) {
            return $cache[$source_type];
        }
        // Per-source link matrix is a Pro control; free stays unrestricted.
        $map = [];
        if ( !empty( $map[$source_type] ) ) {
            $types = (array) $map[$source_type];
        } else {
            $types = ( !empty( $s['post_types'] ) ? (array) $s['post_types'] : ['post', 'page'] );
        }
        $q = new WP_Query([
            'post_type'      => $types,
            'post_status'    => 'publish',
            'posts_per_page' => 1000,
            'no_found_rows'  => true,
            'fields'         => 'ids',
        ]);
        // fields=>'ids' caches nothing, so warm all posts in ONE query instead of
        // one SELECT per get_the_title/get_permalink call below.
        if ( $q->posts && function_exists( '_prime_post_caches' ) ) {
            _prime_post_caches( $q->posts, false, false );
        }
        $out = [];
        foreach ( $q->posts as $id ) {
            $out[] = [
                'id'    => (int) $id,
                'title' => wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES ),
                'url'   => get_permalink( $id ),
                'type'  => get_post_type( $id ),
            ];
        }
        $cache[$source_type] = $out;
        return $out;
    }

    /**
     * The expensive render, done ONCE per post and cached by modified-time:
     *   dests - internal destination URLs physically linked in the content
     *   ext   - count of external links
     *   text  - visible text (for phrase matching)
     * This is the key to admin speed: rebuilding the scan after a rule change re-uses
     * these cached signals and only re-runs cheap regex, never re-rendering the page builder.
     */
    private function post_signals( $id ) {
        $id = (int) $id;
        $key = 'linkforge_sig3_' . $id;
        $mod = (int) get_post_modified_time( 'U', true, $id );
        $c = get_transient( $key );
        if ( is_array( $c ) && ($c['m'] ?? -1) === $mod ) {
            return $c;
        }
        $rendered = apply_filters( 'the_content', get_post_field( 'post_content', $id ) );
        $home = untrailingslashit( home_url() );
        $dests = [];
        $ext = 0;
        $edom = [];
        $eurls = [];
        if ( preg_match_all( '/<a\\b[^>]*href=["\']([^"\']+)["\']/i', $rendered, $m ) ) {
            foreach ( $m[1] as $href ) {
                if ( $href === '' || $href[0] === '#' ) {
                    continue;
                }
                $internal = strpos( $href, $home ) === 0 || $href[0] === '/';
                if ( !$internal ) {
                    if ( stripos( $href, 'http' ) !== 0 ) {
                        continue;
                    }
                    // skip mailto:, tel:, etc.
                    $ext++;
                    $host = wp_parse_url( $href, PHP_URL_HOST );
                    if ( $host ) {
                        $host = preg_replace( '/^www\\./', '', strtolower( $host ) );
                        $edom[$host] = ($edom[$host] ?? 0) + 1;
                    }
                    $eurls[strtok( $href, '#' )] = true;
                    continue;
                }
                $abs = ( $href[0] === '/' ? $home . $href : $href );
                $dests[untrailingslashit( strtok( $abs, '#' ) )] = true;
            }
        }
        $sig = [
            'm'     => $mod,
            'dests' => array_keys( $dests ),
            'ext'   => $ext,
            'edom'  => $edom,
            'eurls' => array_keys( $eurls ),
            'text'  => wp_strip_all_tags( $rendered ),
        ];
        set_transient( $key, $sig, 7 * DAY_IN_SECONDS );
        return $sig;
    }

    /** Visible text of a post (cached). */
    private function rendered_text( $id ) {
        $sig = $this->post_signals( $id );
        return $sig['text'];
    }

    private function word_match( $needle, $haystack, $case_sensitive = false ) {
        $flags = ( $case_sensitive ? 'u' : 'iu' );
        $pat = '/(?<![\\p{L}\\p{N}])' . preg_quote( $needle, '/' ) . '(?![\\p{L}\\p{N}])/' . $flags;
        return (bool) preg_match( $pat, $haystack );
    }

    /** The sentence-ish snippet around the first occurrence of $kw (for editor previews). */
    private function context_snippet( $text, $kw ) {
        $pat = '/(?<![\\p{L}\\p{N}])' . preg_quote( $kw, '/' ) . '(?![\\p{L}\\p{N}])/iu';
        if ( !preg_match(
            $pat,
            $text,
            $m,
            PREG_OFFSET_CAPTURE
        ) ) {
            return '';
        }
        $pos = $m[0][1];
        $len = strlen( $m[0][0] );
        $start = max( 0, $pos - 70 );
        $end = min( strlen( $text ), $pos + $len + 70 );
        $snip = substr( $text, $start, $end - $start );
        if ( $start > 0 ) {
            $snip = '&hellip;' . ltrim( $snip );
        }
        if ( $end < strlen( $text ) ) {
            $snip = rtrim( $snip ) . '&hellip;';
        }
        // bold the matched phrase for the preview
        $safe = esc_html( trim( $snip ) );
        return preg_replace(
            '/(' . preg_quote( esc_html( $m[0][0] ), '/' ) . ')/i',
            '<b style="color:#16355f">$1</b>',
            $safe,
            1
        );
    }

    /* ------------------------------------------------------------------ */
    /* Big-site safety: time-budgeted resumable scans + rebuild locks      */
    /* ------------------------------------------------------------------ */
    private $scan_started = 0;

    private function budget_start() {
        $this->scan_started = microtime( true );
        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 120 );
        }
    }

    private function budget_exceeded() {
        $limit = (float) apply_filters( 'linkforge_scan_time_budget', 20 );
        return microtime( true ) - $this->scan_started > $limit;
    }

    /** True when a builder stopped early and returned the ['partial' => true, ...] sentinel. */
    private function is_partial( $x ) {
        return is_array( $x ) && !empty( $x['partial'] );
    }

    /** If a rebuild came back partial, hand progress to the client loop and end this request. */
    private function maybe_send_partial( $x ) {
        if ( $this->is_partial( $x ) ) {
            wp_send_json_success( [
                'partial' => true,
                'done'    => (int) ($x['done'] ?? 0),
                'total'   => (int) ($x['total'] ?? 0),
                'locked'  => !empty( $x['locked'] ),
            ] );
        }
    }

    /** One rebuild at a time per report: a second process gets a "locked" partial and re-polls. */
    private function lock( $key ) {
        if ( get_transient( 'linkforge_lock_' . $key ) ) {
            return false;
        }
        set_transient( 'linkforge_lock_' . $key, 1, 5 * MINUTE_IN_SECONDS );
        return true;
    }

    private function unlock( $key ) {
        delete_transient( 'linkforge_lock_' . $key );
    }

    /* ------------------------------------------------------------------ */
    /* Effective link scan (physical links + Ferric Links rule injections)    */
    /* ------------------------------------------------------------------ */
    /**
     * Single source of truth. One render pass over all posts/pages computing the
     * links a visitor actually gets: links stored in the content PLUS the links
     * Ferric Links injects through active rules. Cached in a transient; invalidated
     * on save/delete and whenever a rule changes.
     */
    private function scan_links() {
        $targets = $this->targets();
        $home = untrailingslashit( home_url() );
        $inbound = [];
        $outbound = [];
        $url_to_id = [];
        $tmap = [];
        foreach ( $targets as $t ) {
            $inbound[$t['id']] = 0;
            $outbound[$t['id']] = 0;
            $url_to_id[untrailingslashit( $t['url'] )] = $t['id'];
            $tmap[$t['id']] = $t;
        }
        $rules = $this->get_active_rules();
        $external_total = 0;
        $this->budget_start();
        $done = 0;
        foreach ( $targets as $src ) {
            $sig = $this->post_signals( $src['id'] );
            // cached; no re-render on rule-change rebuilds
            $external_total += (int) $sig['ext'];
            $dests = [];
            // distinct destination post IDs from this source
            // 1) Links physically present in the content.
            foreach ( $sig['dests'] as $abs ) {
                if ( $abs === untrailingslashit( $src['url'] ) ) {
                    continue;
                }
                if ( isset( $url_to_id[$abs] ) ) {
                    $dests[$url_to_id[$abs]] = true;
                }
            }
            // 2) Links Ferric Links injects at render time (keyword present in visible text).
            if ( $rules ) {
                foreach ( $rules as $r ) {
                    $tid = (int) $r->target_id;
                    if ( $tid === 0 || $tid === (int) $src['id'] || !isset( $tmap[$tid] ) || isset( $dests[$tid] ) ) {
                        continue;
                    }
                    if ( $this->word_match( $r->keyword, $sig['text'], $r->case_sensitive ) ) {
                        $dests[$tid] = true;
                    }
                }
            }
            $outbound[$src['id']] = count( $dests );
            foreach ( array_keys( $dests ) as $did ) {
                if ( isset( $inbound[$did] ) ) {
                    $inbound[$did]++;
                }
            }
            // Per-post signals persist in their own transients, so stopping early loses
            // nothing: the next call flies through already-rendered posts and resumes.
            $done++;
            if ( $this->budget_exceeded() ) {
                return [
                    'partial' => true,
                    'done'    => $done,
                    'total'   => count( $targets ),
                ];
            }
        }
        $rows = [];
        $by_id = [];
        $orphans = 0;
        $internal_total = 0;
        $linked = 0;
        foreach ( $targets as $t ) {
            $in = $inbound[$t['id']];
            $ou = $outbound[$t['id']];
            if ( $in == 0 ) {
                $orphans++;
            } else {
                $linked++;
            }
            $internal_total += $ou;
            $row = [
                'id'       => $t['id'],
                'title'    => $t['title'],
                'url'      => $t['url'],
                'type'     => $t['type'],
                'inbound'  => $in,
                'outbound' => $ou,
            ];
            $rows[] = $row;
            $by_id[$t['id']] = $row;
        }
        usort( $rows, function ( $a, $b ) {
            if ( $a['inbound'] === $b['inbound'] ) {
                return $a['outbound'] - $b['outbound'];
            }
            return $a['inbound'] - $b['inbound'];
        } );
        return [
            'rows'           => $rows,
            'by_id'          => $by_id,
            'posts'          => count( $targets ),
            'orphans'        => $orphans,
            'internal_links' => $internal_total,
            'linked_pages'   => $linked,
            'external_links' => $external_total,
        ];
    }

    /** Cached scan. May return a ['partial' => true, ...] sentinel; only complete results are cached. */
    private function get_scan( $force = false ) {
        if ( !$force ) {
            $c = get_transient( LINKFORGE_CACHE );
            if ( is_array( $c ) && isset( $c['by_id'] ) ) {
                return $c;
            }
        }
        if ( !$this->lock( 'scan' ) ) {
            return [
                'partial' => true,
                'locked'  => true,
                'done'    => 0,
                'total'   => 0,
            ];
        }
        try {
            $c = $this->scan_links();
            if ( $this->is_partial( $c ) ) {
                return $c;
            }
            $c['generated_at'] = current_time( 'timestamp' );
            set_transient( LINKFORGE_CACHE, $c, 6 * HOUR_IN_SECONDS );
            return $c;
        } finally {
            $this->unlock( 'scan' );
        }
    }

    /** Human "3 minutes ago" from a timestamp (site time). */
    private function ago( $ts ) {
        $ts = (int) $ts;
        if ( !$ts ) {
            return __( 'not yet', 'ferric-links' );
        }
        /* translators: %s = a human-readable time difference, e.g. "3 minutes" */
        return sprintf( __( '%s ago', 'ferric-links' ), human_time_diff( $ts, current_time( 'timestamp' ) ) );
    }

    public function invalidate_scan() {
        delete_transient( LINKFORGE_CACHE );
        delete_transient( 'linkforge_vectors' );
        delete_transient( 'linkforge_clusters' );
        delete_transient( 'linkforge_keymap' );
    }

    /** Fast per-request id -> row lookup for list-table columns. CACHED DATA ONLY:
     *  never triggers a whole-site rebuild from a list table or editor screen -
     *  on a big site that render loop belongs behind an explicit button. */
    private function scan_index() {
        static $idx = null;
        if ( $idx === null ) {
            $c = get_transient( LINKFORGE_CACHE );
            $idx = ( is_array( $c ) && isset( $c['by_id'] ) ? $c['by_id'] : [] );
        }
        return $idx;
    }

    private function stats() {
        global $wpdb;
        $scan = $this->get_scan();
        // may be a partial sentinel mid-scan; show zeros until complete
        return [
            'posts'          => (int) ($scan['posts'] ?? 0),
            'internal_links' => (int) ($scan['internal_links'] ?? 0),
            'linked_pages'   => (int) ($scan['linked_pages'] ?? 0),
            'orphans'        => (int) ($scan['orphans'] ?? 0),
            'external_links' => (int) ($scan['external_links'] ?? 0),
            'rules'          => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_rules}" ),
            'active_rules'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_rules} WHERE active=1" ),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Suggestions                                                         */
    /* ------------------------------------------------------------------ */
    /** Tokens too generic to be a useful anchor on their own. */
    private function generic_tokens() {
        // A phrase made ONLY of these words is too generic to be an anchor.
        // Filterable so site owners can add their industry's own filler words.
        return array_flip( (array) apply_filters( 'linkforge_generic_tokens', [
            'software',
            'platform',
            'system',
            'systems',
            'management',
            'program',
            'programs',
            'online',
            'tool',
            'tools',
            'app',
            'apps',
            'solution',
            'solutions',
            'services',
            'service',
            'the',
            'a',
            'an',
            'and',
            'or',
            'for',
            'of',
            'to',
            'in',
            'on',
            'with',
            'your',
            'our',
            'best',
            'top',
            'free',
            'why',
            'how',
            'guide',
            'guides',
            'page',
            'pages',
            'website'
        ] ) );
    }

    private function is_generic_phrase( $phrase ) {
        $gen = $this->generic_tokens();
        $toks = preg_split( '/\\s+/', mb_strtolower( trim( $phrase ) ) );
        foreach ( $toks as $t ) {
            if ( $t !== '' && !isset( $gen[$t] ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * The anchor dictionary: for every target page, the distinctive phrases that
     * could reasonably link to it - the full title, the slug, and the natural
     * phrase left after stripping generic suffixes ("Abstract Management Software"
     * -> "abstract management", which is what actually appears in body copy).
     * Ambiguous phrases (mapping to more than one page) and purely generic phrases
     * are dropped. Sorted longest-first so the most specific anchor wins.
     */
    private function anchor_dictionary( $source_type = '' ) {
        if ( $source_type === '' ) {
            $source_type = ( get_post_type() ?: 'post' );
        }
        static $dict = [];
        if ( isset( $dict[$source_type] ) ) {
            return $dict[$source_type];
        }
        $targets = $this->targets( $source_type );
        $suffixes = (array) apply_filters( 'linkforge_title_suffixes', [
            'software',
            'platform',
            'system',
            'systems',
            'plugin',
            'app',
            'tool'
        ] );
        $tails = (array) apply_filters( 'linkforge_title_tails', ['for wordpress', 'for small business', 'for business'] );
        $phrase_targets = [];
        $meta = [];
        foreach ( $targets as $t ) {
            $meta[$t['id']] = [
                'url'   => $t['url'],
                'title' => $t['title'],
            ];
            $title = html_entity_decode( trim( (string) $t['title'] ), ENT_QUOTES );
            $slug = trim( str_replace( ['-', '/'], ' ', (string) wp_parse_url( $t['url'], PHP_URL_PATH ) ), ' ' );
            // seed candidates, then strip known trailing tails ("... for Awards and Grants")
            $cands = [];
            foreach ( [$title, $slug] as $base ) {
                $b = trim( preg_replace( '/\\s+/', ' ', $base ) );
                if ( $b === '' ) {
                    continue;
                }
                $cands[] = $b;
                $lcb = mb_strtolower( $b );
                foreach ( $tails as $tail ) {
                    if ( substr( $lcb, -strlen( $tail ) - 1 ) === ' ' . $tail ) {
                        $cands[] = trim( substr( $b, 0, mb_strlen( $b ) - strlen( $tail ) ) );
                    }
                }
            }
            // strip trailing generic suffix words ("... Software" -> natural phrase)
            $more = [];
            foreach ( $cands as $c ) {
                $words = preg_split( '/\\s+/', trim( $c ) );
                while ( count( $words ) > 1 && in_array( mb_strtolower( end( $words ) ), $suffixes, true ) ) {
                    array_pop( $words );
                    $more[] = implode( ' ', $words );
                }
            }
            foreach ( array_merge( $cands, $more ) as $c ) {
                $c = trim( preg_replace( '/\\s+/', ' ', $c ) );
                if ( mb_strlen( $c ) < 6 ) {
                    continue;
                }
                if ( strpos( $c, ' ' ) === false ) {
                    continue;
                }
                // multi-word anchors only (safer, more relevant)
                if ( $this->is_generic_phrase( $c ) ) {
                    continue;
                }
                $phrase_targets[mb_strtolower( $c )][$t['id']] = $c;
            }
        }
        $ignore = [];
        $out = [];
        foreach ( $phrase_targets as $lc => $tids ) {
            if ( isset( $ignore[$lc] ) ) {
                continue;
            }
            // never suggest an ignored phrase (Pro)
            if ( count( $tids ) !== 1 ) {
                continue;
            }
            // ambiguous -> not a safe anchor
            $tid = 0;
            foreach ( $tids as $k => $v ) {
                $tid = $k;
            }
            $out[] = [
                'phrase'       => $tids[$tid],
                'lc'           => $lc,
                'target_id'    => $tid,
                'target_url'   => $meta[$tid]['url'],
                'target_title' => $meta[$tid]['title'],
                'len'          => mb_strlen( $lc ),
            ];
        }
        usort( $out, function ( $a, $b ) {
            return $b['len'] - $a['len'];
        } );
        $dict[$source_type] = $out;
        return $out;
    }

    /**
     * Outbound suggestions for one source post: dictionary phrases that appear in
     * this post's text, point elsewhere, are not already auto-linked or physically
     * linked. Each proposed as a reversible rule, never a content edit.
     */
    private function outbound_suggestions( $src_id, $limit = 20 ) {
        $dict = $this->anchor_dictionary();
        $activeLc = [];
        foreach ( $this->get_active_rules() as $r ) {
            $activeLc[mb_strtolower( $r->keyword )] = true;
        }
        $existing = [];
        foreach ( $this->get_all_rules() as $r ) {
            $existing[mb_strtolower( $r->keyword ) . '|' . (int) $r->target_id] = true;
        }
        $text = $this->rendered_text( $src_id );
        $out = [];
        $seen = [];
        foreach ( $dict as $d ) {
            if ( (int) $d['target_id'] === (int) $src_id || isset( $seen[$d['target_id']] ) ) {
                continue;
            }
            if ( isset( $activeLc[$d['lc']] ) ) {
                continue;
            }
            // already auto-linked
            if ( isset( $existing[$d['lc'] . '|' . $d['target_id']] ) ) {
                continue;
            }
            // already a rule
            if ( !$this->word_match( $d['phrase'], $text ) ) {
                continue;
            }
            $seen[$d['target_id']] = true;
            $out[] = [
                'keyword'      => $d['phrase'],
                'target_id'    => $d['target_id'],
                'target_url'   => $d['target_url'],
                'target_title' => $d['target_title'],
                'score'        => $d['len'],
            ];
            if ( count( $out ) >= $limit ) {
                break;
            }
        }
        return $out;
    }

    /** Site-wide title-mention suggestions (Suggestions tab). */
    private function build_suggestions( $limit = 200 ) {
        $targets = $this->targets();
        $sugs = [];
        $this->budget_start();
        $done = 0;
        foreach ( $targets as $src ) {
            foreach ( $this->outbound_suggestions( $src['id'], 50 ) as $s ) {
                $sugs[] = [
                    'src_id'     => $src['id'],
                    'src_title'  => $src['title'],
                    'keyword'    => $s['keyword'],
                    'target_id'  => $s['target_id'],
                    'target_url' => $s['target_url'],
                    'score'      => $s['score'],
                ];
                if ( count( $sugs ) >= $limit ) {
                    break 2;
                }
            }
            $done++;
            if ( $this->budget_exceeded() ) {
                return [
                    'partial' => true,
                    'done'    => $done,
                    'total'   => count( $targets ),
                ];
            }
        }
        usort( $sugs, function ( $a, $b ) {
            return $b['score'] - $a['score'];
        } );
        return $sugs;
    }

    /** Cached site-wide suggestions + scan timestamp. Rebuilt only on demand. */
    private function get_suggestions( $force = false ) {
        if ( !$force ) {
            $c = get_transient( 'linkforge_suggestions' );
            if ( is_array( $c ) ) {
                return $c;
            }
        }
        if ( !$this->lock( 'suggestions' ) ) {
            return [
                'partial' => true,
                'locked'  => true,
                'done'    => 0,
                'total'   => 0,
            ];
        }
        try {
            $items = $this->build_suggestions();
            if ( $this->is_partial( $items ) ) {
                return $items;
            }
            $c = [
                'items'      => $items,
                'scanned_at' => current_time( 'timestamp' ),
            ];
            set_transient( 'linkforge_suggestions', $c, 60 * DAY_IN_SECONDS );
            return $c;
        } finally {
            $this->unlock( 'suggestions' );
        }
    }

    public function ajax_rescan_sug() {
        $this->guard();
        if ( empty( $_POST['resume'] ) ) {
            delete_transient( 'linkforge_suggestions' );
        }
        $this->maybe_send_partial( $this->get_suggestions() );
        wp_send_json_success();
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
    /**
     * Inbound opportunities for an orphan: OTHER posts whose visible text contains
     * this page's title, so a single rule gives the orphan an inbound link.
     */
    private function inbound_suggestions( $target_id ) {
        $target_id = (int) $target_id;
        // Every distinctive phrase that could anchor a link to THIS page (dictionary
        // + the raw title as a fallback), so "abstract management" counts, not just
        // the full "Abstract Management Software" title.
        $phrases = [];
        foreach ( $this->anchor_dictionary() as $d ) {
            if ( (int) $d['target_id'] === $target_id ) {
                $phrases[$d['lc']] = $d['phrase'];
            }
        }
        $tmap = [];
        foreach ( $this->targets() as $t ) {
            $tmap[$t['id']] = $t;
        }
        if ( !isset( $tmap[$target_id] ) ) {
            return [];
        }
        $ttl = trim( html_entity_decode( (string) $tmap[$target_id]['title'], ENT_QUOTES ) );
        if ( mb_strlen( $ttl ) >= 6 ) {
            $phrases[mb_strtolower( $ttl )] = $ttl;
        }
        if ( !$phrases ) {
            return [];
        }
        $activeLc = [];
        foreach ( $this->get_active_rules() as $r ) {
            $activeLc[mb_strtolower( $r->keyword )] = true;
        }
        $existing = [];
        foreach ( $this->get_all_rules() as $r ) {
            $existing[mb_strtolower( $r->keyword ) . '|' . (int) $r->target_id] = true;
        }
        $out = [];
        foreach ( $this->targets() as $src ) {
            if ( (int) $src['id'] === $target_id ) {
                continue;
            }
            $text = $this->rendered_text( $src['id'] );
            $best = null;
            foreach ( $phrases as $lc => $ph ) {
                if ( isset( $activeLc[$lc] ) ) {
                    continue;
                }
                // already auto-linked everywhere
                if ( isset( $existing[$lc . '|' . $target_id] ) ) {
                    continue;
                }
                // already a rule for this target
                if ( $this->word_match( $ph, $text ) && ($best === null || mb_strlen( $ph ) > mb_strlen( $best )) ) {
                    $best = $ph;
                }
            }
            if ( $best !== null ) {
                $out[] = [
                    'src_id'    => $src['id'],
                    'src_title' => $src['title'],
                    'src_url'   => $src['url'],
                    'keyword'   => $best,
                ];
            }
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Local semantic engine (TF-IDF + cosine) - NO AI credits, no API     */
    /* ------------------------------------------------------------------ */
    private function stopwords() {
        static $s = null;
        if ( $s !== null ) {
            return $s;
        }
        $words = 'the a an and or but if then else for of to in on at by with from into over under about as is are was were be been being this that these those it its it\'s you your our we they he she his her their them us have has had do does did not no yes can will would should could may might must more most other some such only own same so than too very just also can\'t don\'t how what when where which who why all any both each few many out up down off out about above below get got make made use used using how new page pages site website content click here read more link links';
        $s = array_flip( explode( ' ', $words ) );
        return $s;
    }

    private function tokenize( $text ) {
        $text = mb_strtolower( (string) $text );
        $text = preg_replace( '/[^a-z0-9\\s]+/', ' ', $text );
        $out = [];
        $stop = $this->stopwords();
        foreach ( preg_split( '/\\s+/', trim( $text ) ) as $w ) {
            if ( $w === '' || mb_strlen( $w ) < 3 || isset( $stop[$w] ) || ctype_digit( $w ) ) {
                continue;
            }
            $out[] = $w;
        }
        return $out;
    }

    /**
     * Pages semantically related to $id (shared topic), even when no exact phrase
     * matches. Each comes with the best on-page anchor if one exists (one-click add),
     * else null (a "consider linking" nudge). Pure PHP, no external API, no credits.
     */
    /** Which engine related_pages last used: 'ai' or 'local'. */
    private $last_engine = 'local';

    public function last_engine() {
        return $this->last_engine;
    }

    /* ------------------------------------------------------------------ */
    /* AJAX                                                                */
    /* ------------------------------------------------------------------ */
    private function guard() {
        if ( !current_user_can( 'manage_options' ) || !check_ajax_referer( 'linkforge', 'nonce', false ) ) {
            wp_send_json_error( [
                'message' => __( 'Not allowed', 'ferric-links' ),
            ], 403 );
        }
    }

    public function ajax_scan() {
        $this->guard();
        $src = (int) ($_POST['src_id'] ?? 0);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        if ( $src > 0 ) {
            $out = [];
            foreach ( $this->outbound_suggestions( $src, 50 ) as $s ) {
                $out[] = [
                    'src_id'     => $src,
                    'src_title'  => get_the_title( $src ),
                    'keyword'    => $s['keyword'],
                    'target_id'  => $s['target_id'],
                    'target_url' => $s['target_url'],
                ];
            }
            wp_send_json_success( [
                'suggestions' => $out,
            ] );
            // per-page suggestions
        }
        // Whole-site scan (free).
        $sugs = $this->build_suggestions();
        $this->maybe_send_partial( $sugs );
        wp_send_json_success( [
            'suggestions' => $sugs,
        ] );
    }

    public function ajax_add_rule() {
        $this->guard();
        global $wpdb;
        $kw = sanitize_text_field( wp_unslash( $_POST['keyword'] ?? '' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        $url = esc_url_raw( wp_unslash( $_POST['target_url'] ?? '' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        $tid = (int) ($_POST['target_id'] ?? 0);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        $max = max( 1, (int) ($_POST['max_per_page'] ?? 1) );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        if ( $kw === '' || $url === '' ) {
            wp_send_json_error( [
                'message' => __( 'Keyword and target required', 'ferric-links' ),
            ] );
        }
        // Never create a duplicate rule (same keyword -> same target). Adding again
        // just returns the existing rule instead of piling up identical rows.
        $dupe = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->table_rules} WHERE LOWER(keyword) = LOWER(%s) AND target_url = %s LIMIT 1", $kw, $url ) );
        if ( $dupe ) {
            wp_send_json_success( [
                'id'        => $dupe,
                'duplicate' => true,
            ] );
        }
        $wpdb->insert( $this->table_rules, [
            'keyword'        => $kw,
            'target_url'     => $url,
            'target_id'      => $tid,
            'max_per_page'   => $max,
            'case_sensitive' => 0,
            'active'         => 1,
            'created_at'     => current_time( 'mysql' ),
        ] );
        $this->invalidate_rules();
        wp_send_json_success( [
            'id' => $wpdb->insert_id,
        ] );
    }

    public function ajax_del_rule() {
        $this->guard();
        global $wpdb;
        $wpdb->delete( $this->table_rules, [
            'id' => (int) ($_POST['id'] ?? 0),
        ] );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        $this->invalidate_rules();
        wp_send_json_success();
    }

    public function ajax_toggle() {
        $this->guard();
        global $wpdb;
        $id = (int) ($_POST['id'] ?? 0);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        $cur = (int) $wpdb->get_var( $wpdb->prepare( "SELECT active FROM {$this->table_rules} WHERE id=%d", $id ) );
        $wpdb->update( $this->table_rules, [
            'active' => ( $cur ? 0 : 1 ),
        ], [
            'id' => $id,
        ] );
        $this->invalidate_rules();
        wp_send_json_success( [
            'active' => ( $cur ? 0 : 1 ),
        ] );
    }

    public function ajax_report() {
        $this->guard();
        $scan = $this->get_scan();
        $this->maybe_send_partial( $scan );
        wp_send_json_success( [
            'rows'  => $scan['rows'],
            'stats' => $this->stats(),
        ] );
    }

    public function ajax_recalc() {
        $this->guard();
        // Only the first call invalidates (also clears vectors + clusters); a resume call
        // from the client loop must not wipe the progress it is resuming.
        if ( empty( $_POST['resume'] ) ) {
            $this->invalidate_scan();
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        $this->maybe_send_partial( $this->get_scan() );
        wp_send_json_success( [
            'stats' => $this->stats(),
        ] );
    }

    public function ajax_inbound() {
        $this->guard();
        $tid = (int) ($_POST['target_id'] ?? 0);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        wp_send_json_success( [
            'suggestions' => $this->inbound_suggestions( $tid ),
        ] );
    }

    /** Everything the on-page editor panel needs for one post: outbound + inbound opportunities. */
    public function ajax_page() {
        $this->guard();
        $pid = (int) ($_POST['post_id'] ?? 0);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        $text = $this->rendered_text( $pid );
        $out = $this->outbound_suggestions( $pid, 40 );
        foreach ( $out as &$o ) {
            $o['context'] = $this->context_snippet( $text, $o['keyword'] );
        }
        unset($o);
        // Outbound + inbound single-page suggestions are free; the semantic Related-pages
        // engine is Pro (and physically absent from the free build).
        $pro = linkforge_is_premium();
        $related = [];
        $engine = __( 'Local engine (no AI credits)', 'ferric-links' );
        wp_send_json_success( [
            'outbound'       => $out,
            'inbound'        => $this->inbound_suggestions( $pid ),
            'related'        => $related,
            'related_locked' => !$pro,
            'engine'         => $engine,
        ] );
    }

    public function ajax_broken() {
        $this->guard();
        $targets = $this->targets();
        // Destinations come from the CACHED per-post signals (already deduped per source),
        // never a fresh re-render of every post.
        $by_dest = [];
        $internal_total = 0;
        $this->budget_start();
        $done = 0;
        foreach ( $targets as $src ) {
            $sig = $this->post_signals( $src['id'] );
            foreach ( $sig['dests'] as $abs ) {
                if ( $abs === untrailingslashit( $src['url'] ) ) {
                    continue;
                }
                $internal_total++;
                $by_dest[$abs][] = $src;
            }
            $done++;
            if ( $this->budget_exceeded() ) {
                wp_send_json_success( [
                    'partial' => true,
                    'done'    => $done,
                    'total'   => count( $targets ),
                ] );
            }
        }
        // Resume across runs: previously checked URL -> code results live in the cached
        // report; each run checks up to 100 unchecked URLs, and once every URL has a
        // result the next run starts a fresh pass.
        $prev = get_transient( 'linkforge_rep_broken' );
        $codes = ( is_array( $prev ) && isset( $prev['codes'] ) && is_array( $prev['codes'] ) ? $prev['codes'] : [] );
        $codes = array_intersect_key( $codes, $by_dest );
        // drop URLs no longer linked anywhere
        $todo = array_diff_key( $by_dest, $codes );
        if ( !$todo ) {
            $codes = [];
            $todo = $by_dest;
        }
        // full coverage reached - recheck everything
        $cap = 100;
        $n = 0;
        foreach ( array_keys( $todo ) as $abs ) {
            if ( $n >= $cap ) {
                break;
            }
            $n++;
            $resp = wp_remote_head( $abs, [
                'timeout'     => 6,
                'redirection' => 2,
            ] );
            $code = ( is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp ) );
            if ( $code === 405 || $code === 0 ) {
                // some servers reject HEAD; retry with GET
                $resp = wp_remote_get( $abs, [
                    'timeout'     => 8,
                    'redirection' => 2,
                ] );
                $code = ( is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp ) );
            }
            $codes[$abs] = $code;
        }
        $remaining = count( $todo ) - $n;
        $broken = [];
        foreach ( $codes as $abs => $code ) {
            if ( $code < 400 ) {
                continue;
            }
            foreach ( $by_dest[$abs] ?? [] as $src ) {
                $broken[] = [
                    'source'     => $src['title'],
                    'source_url' => $src['url'],
                    'href'       => $abs,
                    'code'       => $code,
                ];
            }
        }
        $note = ( $remaining > 0 ? sprintf( __( 'Checked the first %1$d of %2$d unique internal links; run again to check more.', 'ferric-links' ), count( $codes ), count( $by_dest ) ) : '' );
        $data = [
            'broken'    => $broken,
            'links'     => $internal_total,
            'unique'    => count( $codes ),
            'codes'     => $codes,
            'checked'   => count( $codes ),
            'remaining' => $remaining,
            'note'      => $note,
            'at'        => current_time( 'timestamp' ),
        ];
        set_transient( 'linkforge_rep_broken', $data, 60 * DAY_IN_SECONDS );
        wp_send_json_success( $data );
    }

    /** Bulk-add many suggested rules at once (the "apply all" flagship). */
    public function ajax_bulk_add() {
        $this->guard();
        global $wpdb;
        $items = json_decode( (string) wp_unslash( $_POST['items'] ?? '[]' ), true );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard() at the top of this handler
        if ( !is_array( $items ) ) {
            $items = [];
        }
        $existing = [];
        foreach ( $wpdb->get_results( "SELECT keyword, target_url FROM {$this->table_rules}" ) as $r ) {
            $existing[mb_strtolower( $r->keyword ) . '|' . untrailingslashit( $r->target_url )] = true;
        }
        $added = 0;
        $dupes = 0;
        foreach ( $items as $it ) {
            $kw = sanitize_text_field( $it['keyword'] ?? '' );
            $url = esc_url_raw( $it['target_url'] ?? '' );
            $tid = (int) ($it['target_id'] ?? 0);
            if ( $kw === '' || $url === '' ) {
                continue;
            }
            $key = mb_strtolower( $kw ) . '|' . untrailingslashit( $url );
            if ( isset( $existing[$key] ) ) {
                $dupes++;
                continue;
            }
            $wpdb->insert( $this->table_rules, [
                'keyword'        => $kw,
                'target_url'     => $url,
                'target_id'      => $tid,
                'max_per_page'   => 1,
                'case_sensitive' => 0,
                'active'         => 1,
                'created_at'     => current_time( 'mysql' ),
            ] );
            $existing[$key] = true;
            $added++;
        }
        $this->invalidate_rules();
        wp_send_json_success( [
            'added'      => $added,
            'duplicates' => $dupes,
        ] );
    }

    /* ------------------------------------------------------------------ */
    /* List-table columns (integration)                                    */
    /* ------------------------------------------------------------------ */
    public function add_column_posts( $cols, $post_type ) {
        if ( $post_type === 'post' ) {
            $cols['linkforge'] = __( 'Internal Links', 'ferric-links' );
        }
        return $cols;
    }

    public function add_column_pages( $cols ) {
        $cols['linkforge'] = __( 'Internal Links', 'ferric-links' );
        return $cols;
    }

    public function render_column( $col, $post_id ) {
        if ( $col !== 'linkforge' ) {
            return;
        }
        $idx = $this->scan_index();
        if ( !isset( $idx[$post_id] ) ) {
            echo '<span style="color:#9aa1ab">&mdash;</span>';
            return;
        }
        $r = $idx[$post_id];
        $in = (int) $r['inbound'];
        $out = (int) $r['outbound'];
        echo '<span title="' . esc_attr__( 'Inbound internal links', 'ferric-links' ) . '" style="display:inline-block;min-width:34px;color:' . (( $in == 0 ? '#b02a2a' : '#1e7a3c' )) . ';font-weight:700">&#8592; ' . (int) $in . '</span>';
        echo '<span title="' . esc_attr__( 'Outbound internal links', 'ferric-links' ) . '" style="display:inline-block;min-width:34px;color:#16355f;font-weight:700">&#8594; ' . (int) $out . '</span>';
        if ( $in == 0 && current_user_can( 'manage_options' ) ) {
            echo '<br><a href="' . esc_url( admin_url( 'admin.php?page=ferric-links&tab=orphans' ) ) . '" style="color:#b02a2a;font-size:11px;text-decoration:none">' . esc_html__( 'Orphan · fix', 'ferric-links' ) . '</a>';
        }
    }

    /* ------------------------------------------------------------------ */
    /* Editor sidebar meta box (integration)                               */
    /* ------------------------------------------------------------------ */
    public function add_meta_box() {
        // Admin-only by design: every action in these boxes requires manage_options,
        // so showing them to editors/authors would only present buttons that 403.
        if ( !current_user_can( 'manage_options' ) ) {
            return;
        }
        $s = $this->settings();
        add_meta_box(
            'linkforge_box',
            __( 'Ferric Links &mdash; Internal Links', 'ferric-links' ),
            [$this, 'meta_box'],
            (array) $s['post_types'],
            'side',
            'default'
        );
        add_meta_box(
            'linkforge_panel',
            __( 'Ferric Links &mdash; Link Opportunities on This Page', 'ferric-links' ),
            [$this, 'meta_panel'],
            (array) $s['post_types'],
            'normal',
            'high'
        );
    }

    /**
     * The on-page opportunities panel: one click surfaces every internal link
     * you could add FROM this page (with the sentence it would sit in) and every
     * page that could link TO this one - each addable with a single click, and all
     * reversible because they become rules, not content edits.
     */
    public function meta_panel( $post ) {
        echo '<div id="lf-panel" data-post="' . (int) $post->ID . '">';
        echo '<p style="margin-top:0;color:#50596b">' . esc_html__( 'Scan this page for internal links. Nothing is written to your content - each link becomes a reversible Ferric Links rule.', 'ferric-links' ) . '</p>';
        echo '<button type="button" class="button button-primary" onclick="lfPanelScan()">' . esc_html__( 'Find link opportunities', 'ferric-links' ) . '</button> <span id="lf-panel-status" style="margin-left:8px;color:#6b7280"></span>';
        echo '<div id="lf-panel-tabs" style="display:none;margin-top:14px">';
        echo '<div class="lfp-tabbar">';
        echo '<button type="button" class="lfp-tab on" data-pane="out" onclick="lfPanelTab(this)">' . esc_html__( 'Add links FROM this page', 'ferric-links' ) . ' (<span id="lfp-c-out">0</span>)</button>';
        echo '<button type="button" class="lfp-tab" data-pane="in" onclick="lfPanelTab(this)">' . esc_html__( 'Links TO this page', 'ferric-links' ) . ' (<span id="lfp-c-in">0</span>)</button>';
        echo '<button type="button" class="lfp-tab" data-pane="rel" onclick="lfPanelTab(this)">' . esc_html__( 'Related pages', 'ferric-links' ) . ' ' . $this->pro_badge() . ' (<span id="lfp-c-rel">0</span>)</button>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_badge()
        echo '</div>';
        echo '<div id="lfp-pane-out" class="lfp-pane"></div>';
        echo '<div id="lfp-pane-in" class="lfp-pane" style="display:none"></div>';
        echo '<div id="lfp-pane-rel" class="lfp-pane" style="display:none"></div>';
        echo '</div></div>';
        // Styles + panel functions live in assets/admin.css / assets/admin.js (enqueued
        // on the editor screens by admin_assets); only the per-post URL is inlined.
        wp_add_inline_script( 'ferric-links-admin', 'var LINKFORGE_PANEL_URL=' . wp_json_encode( get_permalink( $post->ID ) ) . ';', 'before' );
    }

    public function meta_box( $post ) {
        $idx = $this->scan_index();
        $scanned = isset( $idx[$post->ID] );
        $r = ( $scanned ? $idx[$post->ID] : [
            'inbound'  => 0,
            'outbound' => 0,
        ] );
        echo '<div id="lf-mb" data-post="' . (int) $post->ID . '">';
        echo '<div style="display:flex;gap:8px;margin-bottom:10px">';
        echo '<div style="flex:1;text-align:center;background:#f4f7fb;border-radius:8px;padding:8px"><div style="font-size:20px;font-weight:800;color:' . (( !$scanned || (int) $r['inbound'] > 0 ? '#1e7a3c' : '#b02a2a' )) . '">' . (( $scanned ? (int) $r['inbound'] : '&ndash;' )) . '</div><div style="font-size:11px;color:#6b7280">' . esc_html__( 'Inbound', 'ferric-links' ) . '</div></div>';
        echo '<div style="flex:1;text-align:center;background:#f4f7fb;border-radius:8px;padding:8px"><div style="font-size:20px;font-weight:800;color:#16355f">' . (( $scanned ? (int) $r['outbound'] : '&ndash;' )) . '</div><div style="font-size:11px;color:#6b7280">' . esc_html__( 'Outbound', 'ferric-links' ) . '</div></div>';
        echo '</div>';
        if ( !$scanned ) {
            echo '<p style="color:#6b7280;font-size:12px;margin:0 0 8px">' . esc_html__( 'No site scan yet.', 'ferric-links' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=ferric-links' ) ) . '">' . esc_html__( 'Run one from the dashboard', 'ferric-links' ) . '</a> ' . esc_html__( 'to see link counts.', 'ferric-links' ) . '</p>';
        } elseif ( (int) $r['inbound'] == 0 ) {
            echo '<p style="color:#b02a2a;font-size:12px;margin:0 0 8px">' . esc_html__( 'This page has no inbound internal links.', 'ferric-links' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=ferric-links&tab=orphans' ) ) . '">' . esc_html__( 'Fix it', 'ferric-links' ) . ' &rarr;</a></p>';
        }
        echo '<button type="button" class="button" style="width:100%" onclick="lfMbScan()">' . esc_html__( 'Suggest links from this page', 'ferric-links' ) . '</button>';
        echo '<div id="lf-mb-sugs" style="margin-top:8px"></div>';
        echo '<p style="margin:10px 0 0"><a href="' . esc_url( admin_url( 'admin.php?page=ferric-links' ) ) . '">' . esc_html__( 'Open Ferric Links', 'ferric-links' ) . ' &rarr;</a></p>';
        echo '</div>';
        // Meta-box functions (lfMbScan/lfMbAdd/lfMbSaveKw) live in assets/admin.js.
    }

    /* ------------------------------------------------------------------ */
    /* Admin UI                                                            */
    /* ------------------------------------------------------------------ */
    public function admin_menu() {
        add_menu_page(
            __( 'Ferric Links', 'ferric-links' ),
            __( 'Ferric Links', 'ferric-links' ),
            'manage_options',
            'ferric-links',
            [$this, 'page'],
            'dashicons-admin-links',
            58
        );
    }

    public function admin_assets( $hook ) {
        $is_plugin = strpos( $hook, 'ferric-links' ) !== false;
        // The editor meta boxes need the shared assets too - but they only render for
        // manage_options admins (add_meta_box early-returns), so gate the enqueue the
        // same way rather than shipping admin CSS/JS to every editor/author.
        $is_editor = in_array( $hook, ['post.php', 'post-new.php'], true ) && current_user_can( 'manage_options' );
        if ( !$is_plugin && !$is_editor ) {
            return;
        }
        wp_enqueue_style(
            'ferric-links-admin',
            plugins_url( 'assets/admin.css', __FILE__ ),
            [],
            LINKFORGE_VER
        );
        wp_enqueue_script(
            'ferric-links-admin',
            plugins_url( 'assets/admin.js', __FILE__ ),
            [],
            LINKFORGE_VER,
            true
        );
        wp_localize_script( 'ferric-links-admin', 'linkforgeData', [
            'nonce' => wp_create_nonce( 'linkforge' ),
            'ajax'  => admin_url( 'admin-ajax.php' ),
        ] );
        if ( !$is_plugin ) {
            return;
        }
        if ( isset( $_POST['linkforge_save'] ) && current_user_can( 'manage_options' ) && check_admin_referer( 'linkforge_settings' ) ) {
            $prev = get_option( LINKFORGE_OPT, [] );
            // Free-tier settings, always read from the form.
            $opts = [
                'max_total'       => max( 1, (int) $_POST['max_total'] ),
                'new_tab'         => ( isset( $_POST['new_tab'] ) ? 1 : 0 ),
                'skip_headings'   => ( isset( $_POST['skip_headings'] ) ? 1 : 0 ),
                'skip_first_para' => ( isset( $_POST['skip_first_para'] ) ? 1 : 0 ),
                'skip_title_bar'  => ( isset( $_POST['skip_title_bar'] ) ? 1 : 0 ),
                'field_plugins'   => array_map( 'sanitize_key', (array) ($_POST['field_plugins'] ?? []) ),
                'cache_purge'     => ( isset( $_POST['cache_purge'] ) ? 1 : 0 ),
                'post_types'      => array_map( 'sanitize_key', (array) ($_POST['post_types'] ?? ['post', 'page']) ),
                'track_clicks'    => (int) ($prev['track_clicks'] ?? 1),
                'ignore_phrases'  => (string) ($prev['ignore_phrases'] ?? ''),
                'ai_enabled'      => (int) ($prev['ai_enabled'] ?? 0),
                'ai_provider'     => (string) ($prev['ai_provider'] ?? 'openai'),
                'ai_key'          => (string) ($prev['ai_key'] ?? ''),
                'ai_model'        => (string) ($prev['ai_model'] ?? ''),
                'ml_enabled'      => (int) ($prev['ml_enabled'] ?? 1),
                'ml_fallback'     => (int) ($prev['ml_fallback'] ?? 0),
                'internal_rel'    => (string) ($prev['internal_rel'] ?? ''),
                'external_rel'    => (string) ($prev['external_rel'] ?? ''),
                'llm_enabled'     => (int) ($prev['llm_enabled'] ?? 0),
                'llm_key'         => (string) ($prev['llm_key'] ?? ''),
                'llm_model'       => (string) ($prev['llm_model'] ?? ''),
                'target_map'      => (array) ($prev['target_map'] ?? []),
            ];
            update_option( LINKFORGE_OPT, $opts );
            $this->invalidate_rules();
        }
    }

    public function page() {
        $tab = sanitize_key( $_GET['tab'] ?? 'dashboard' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selection on a manage_options admin page, no state change
        $s = $this->settings();
        // All page styles live in assets/admin.css (enqueued by admin_assets).
        echo '<div class="wrap">';
        echo '<div class="lf-h">' . $this->logo_mark( 44 ) . '<div class="lf-wm"><div class="nm">Ferric <span class="fg">Links</span></div><div class="tl">' . esc_html__( 'Non-destructive internal linking', 'ferric-links' ) . '</div></div>' . '<span class="lf-ver">v' . esc_html( LINKFORGE_VER ) . '</span>' . '<span class="lf-by">by Ferric Labs</span></div>';
        $base = admin_url( 'admin.php?page=ferric-links' );
        $tabs = [
            'dashboard'   => __( 'Dashboard', 'ferric-links' ),
            'rules'       => __( 'Auto-Link Rules', 'ferric-links' ),
            'suggestions' => __( 'Suggestions', 'ferric-links' ),
            'keymap'      => __( 'Keyword Map', 'ferric-links' ),
            'orphans'     => __( 'Orphans', 'ferric-links' ),
            'clusters'    => __( 'Clusters', 'ferric-links' ),
            'reports'     => __( 'Reports', 'ferric-links' ),
            'external'    => __( 'External Links', 'ferric-links' ),
            'commit'      => __( 'Commit to Content', 'ferric-links' ),
            'clicks'      => __( 'Clicks', 'ferric-links' ),
            'settings'    => __( 'Settings', 'ferric-links' ),
        ];
        // Tabs whose whole feature is Pro - flagged in the nav for free users.
        $proTabs = [
            'keymap'   => 1,
            'clusters' => 1,
            'external' => 1,
            'commit'   => 1,
            'clicks'   => 1,
        ];
        $showProTags = !linkforge_is_premium();
        echo '<div class="lf-tabs">';
        foreach ( $tabs as $k => $label ) {
            $tag = ( $showProTags && isset( $proTabs[$k] ) ? ' <span style="background:#fff;color:#a8730f;border:1px solid #f0c375;font-size:8.5px;font-weight:700;letter-spacing:.04em;padding:0 4px;border-radius:3px;vertical-align:middle;position:relative;top:-1px">PRO</span>' : '' );
            echo '<a class="' . (( $tab === $k ? 'on' : '' )) . '" data-lf-tab="' . esc_attr( $k ) . '" href="' . esc_url( $base . '&tab=' . $k ) . '">' . esc_html( $label ) . $tag . '</a>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static PRO-tag HTML built above; dynamic parts escaped inline
        }
        echo '</div>';
        // Free-tier preview toggle: lets an unlocked admin see exactly what a free user
        // sees (PRO tags + upsell panels) without changing the real license state.
        $previewing = isset( $_GET['lf_preview'] ) && $_GET['lf_preview'] === 'free';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view toggle, admin-gated, no state change
        $tabUrl = $base . '&tab=' . $tab;
        if ( $previewing ) {
            echo '<div style="display:flex;align-items:center;gap:12px;background:#fdf7e9;border:1px solid #f6dfae;border-radius:6px;padding:9px 14px;margin:0 0 16px"><span style="font-size:12.5px;color:#5a4a1e"><b>' . esc_html__( 'Previewing the free tier.', 'ferric-links' ) . '</b> ' . esc_html__( 'Pro features are locked and marked with a PRO tag - this is exactly what a free user sees.', 'ferric-links' ) . '</span><a class="lf-btn sec sm" style="margin-left:auto" href="' . esc_url( $tabUrl ) . '">' . esc_html__( 'Exit free preview', 'ferric-links' ) . '</a></div>';
            // Keep the preview sticky: carry the flag onto every in-plugin link.
            wp_add_inline_script( 'ferric-links-admin', 'document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll(\'a[href*="page=ferric-links"]\').forEach(function(a){if(a.href.indexOf("lf_preview=")===-1&&a.href.indexOf("admin-post")===-1){a.href+=(a.href.indexOf("?")===-1?"?":"&")+"lf_preview=free";}});});', 'after' );
        } elseif ( linkforge_is_premium() && defined( 'LINKFORGE_DEV_PREMIUM' ) && LINKFORGE_DEV_PREMIUM ) {
            // Internal review tool: only on dev installs. Real Pro customers never see this.
            echo '<div style="text-align:right;margin:-4px 0 12px"><a href="' . esc_url( $tabUrl . '&lf_preview=free' ) . '" style="font-size:12px;color:#6b7280">' . esc_html__( 'See what free users get (preview free tier)', 'ferric-links' ) . ' &rarr;</a></div>';
        }
        if ( $tab === 'dashboard' ) {
            $this->ui_dashboard();
        } elseif ( $tab === 'rules' ) {
            $this->ui_rules();
        } elseif ( $tab === 'suggestions' ) {
            $this->ui_suggestions();
        } elseif ( $tab === 'keymap' ) {
            $this->ui_keymap();
        } elseif ( $tab === 'orphans' ) {
            $this->ui_orphans();
        } elseif ( $tab === 'clusters' ) {
            $this->ui_clusters();
        } elseif ( $tab === 'reports' ) {
            $this->ui_reports();
        } elseif ( $tab === 'external' ) {
            $this->ui_extlinks();
        } elseif ( $tab === 'commit' ) {
            $this->ui_commit();
        } elseif ( $tab === 'clicks' ) {
            $this->ui_clicks();
        } elseif ( $tab === 'settings' ) {
            $this->ui_settings( $s );
        }
        echo '<div style="margin-top:28px;padding-top:14px;border-top:1px solid #e2e6ee;display:flex;align-items:center;color:#9aa1ab;font-size:12px">' . $this->logo_mark( 20 ) . '<span>Ferric Links is a <b style="color:#6b7280">Ferric Labs</b> product &middot; <a href="https://ferriclabs.com" target="_blank" rel="noopener" style="color:#6b7280">ferriclabs.com</a></span></div>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in logo_mark()
        echo '</div>';
    }

    private function cards( $pairs ) {
        echo '<div class="lf-cards">';
        foreach ( $pairs as $c ) {
            echo '<div class="lf-card"><div class="n">' . esc_html( $c[1] ) . '</div><div class="l">' . esc_html( $c[0] ) . '</div></div>';
        }
        echo '</div>';
    }

    private function ui_dashboard() {
        global $wpdb;
        $scan = $this->get_scan();
        $st = $this->stats();
        $sug = get_transient( 'linkforge_suggestions' );
        $sugCount = ( is_array( $sug ) ? count( $sug['items'] ) : null );
        $ext = get_transient( 'linkforge_extscan' );
        $extCount = ( is_array( $ext ) ? count( $ext['urls'] ) : null );
        $km = get_transient( 'linkforge_keymap' );
        $cannib = ( is_array( $km ) ? count( $km['cannibal'] ) : null );
        $committed = ( method_exists( $this, 'committed_count__premium_only' ) ? (int) $this->committed_count__premium_only() : 0 );
        $clicks = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_clicks}" );
        $firstRun = $st['rules'] === 0;
        $base = admin_url( 'admin.php?page=ferric-links' );
        $tourSeen = (bool) get_user_meta( get_current_user_id(), 'linkforge_tour_seen', true );
        // ---- Setup bar (flat) ----
        echo '<div style="display:flex;align-items:center;gap:18px;flex-wrap:wrap;background:#fff;border:1px solid #dcdfe5;border-radius:4px;padding:15px 18px;margin:4px 0 20px">';
        echo '<div style="flex:1 1 340px">';
        if ( $firstRun ) {
            echo '<div style="font-size:14px;font-weight:700;color:#16355f;margin-bottom:3px">' . esc_html__( 'Set up your internal linking', 'ferric-links' ) . '</div>';
            echo '<div style="font-size:12.5px;color:#5a636f;line-height:1.5;max-width:600px">' . esc_html__( 'One scan finds link opportunities, maps your keywords, indexes external links, builds topical clusters, and applies best-practice settings, so every tab is ready without visiting each one.', 'ferric-links' ) . '</div>';
        } else {
            echo '<div style="font-size:14px;font-weight:700;color:#16355f;margin-bottom:2px">' . esc_html__( 'Refresh everything in one scan', 'ferric-links' ) . '</div>';
            echo '<div style="font-size:12.5px;color:#5a636f">' . esc_html__( 'Re-scans links, suggestions, keyword map, clusters and external links, and re-applies best-practice settings.', 'ferric-links' ) . '</div>';
        }
        echo '</div>';
        echo '<div style="flex-shrink:0"><button class="lf-btn" onclick="lfSetup(this)">' . (( $firstRun ? esc_html__( 'Scan my site & set up', 'ferric-links' ) : esc_html__( 'Run full scan', 'ferric-links' ) )) . '</button> <a href="#" onclick="lfTourOpen();return false;" style="color:#16355f;font-size:12.5px;margin-left:8px">' . esc_html__( 'Take a tour', 'ferric-links' ) . '</a><div id="lf-setup-status" style="font-size:12px;color:#6b7280;margin-top:6px"></div></div>';
        echo '</div>';
        // ---- Primary link-health stats ----
        $this->cards( [
            [__( 'Posts & pages', 'ferric-links' ), $st['posts']],
            [__( 'Internal links', 'ferric-links' ), $st['internal_links']],
            [__( 'Orphaned posts', 'ferric-links' ), $st['orphans']],
            [__( 'Active rules', 'ferric-links' ), $st['active_rules'] . ' / ' . $st['rules']]
        ] );
        echo '<p style="max-width:900px;color:#374151;margin:2px 0 14px">' . wp_kses( __( 'Ferric Links injects internal links <b>at render time</b> - your post content is never rewritten, so nothing can corrupt a page builder or Gutenberg block, and every link is reversible. These counts include Ferric Links&#39; auto-links, so they match what a visitor actually sees.', 'ferric-links' ), [
            'b' => [],
        ] ) . ' <span style="color:#6b7280">' . esc_html( sprintf( 
            /* translators: %s = a human-readable time, e.g. "3 minutes ago" */
            __( 'Last calculated %s.', 'ferric-links' ),
            $this->ago( $scan['generated_at'] ?? 0 )
         ) ) . '</span> <button class="lf-btn sec sm" onclick="lfRecalc()">' . esc_html__( 'Recalculate now', 'ferric-links' ) . '</button> <span id="lf-recalc" style="color:#6b7280"></span></p>';
        // ---- Secondary insight cards (link to their tabs) ----
        $insights = [
            [
                'v'     => $sugCount,
                'label' => __( 'Link suggestions', 'ferric-links' ),
                'sub'   => __( 'ready to add', 'ferric-links' ),
                'tab'   => 'suggestions',
            ],
            [
                'v'     => $extCount,
                'label' => __( 'External links', 'ferric-links' ),
                'sub'   => __( 'manage rel & expiry', 'ferric-links' ),
                'tab'   => 'external',
            ],
            [
                'v'     => $cannib,
                'label' => __( 'Cannibalization', 'ferric-links' ),
                'sub'   => __( 'keyword clashes', 'ferric-links' ),
                'tab'   => 'keymap',
                'warn'  => $cannib > 0,
            ],
            [
                'v'     => $committed,
                'label' => __( 'Committed posts', 'ferric-links' ),
                'sub'   => __( 'owned SEO', 'ferric-links' ),
                'tab'   => 'commit',
            ],
            [
                'v'     => $clicks,
                'label' => __( 'Link clicks', 'ferric-links' ),
                'sub'   => __( 'all-time', 'ferric-links' ),
                'tab'   => 'clicks',
            ]
        ];
        echo '<div style="display:flex;gap:12px;flex-wrap:wrap;margin:0 0 6px">';
        foreach ( $insights as $c ) {
            $val = ( $c['v'] === null ? '-' : (int) $c['v'] );
            $warn = !empty( $c['warn'] );
            echo '<a href="' . esc_url( $base . '&tab=' . $c['tab'] ) . '" style="text-decoration:none;flex:1 1 150px;min-width:150px;background:#fff;border:1px solid ' . (( $warn ? '#e6c9c9' : '#e3e6ec' )) . ';border-radius:6px;padding:13px 15px">';
            echo '<div style="font-size:22px;font-weight:700;color:' . (( $warn ? '#b02a2a' : '#16355f' )) . ';line-height:1.1">' . esc_html( $val ) . '</div>';
            echo '<div style="color:#1f2a3d;font-size:12.5px;font-weight:600;margin-top:6px">' . esc_html( $c['label'] ) . '</div>';
            echo '<div style="color:#9aa1ab;font-size:11.5px">' . esc_html( $c['sub'] ) . '</div></a>';
        }
        echo '</div>';
        if ( $sugCount === null ) {
            echo '<p style="color:#9aa1ab;font-size:12px;margin:2px 0 16px">' . esc_html__( 'Some cards read "-" until you run a full scan (button above).', 'ferric-links' ) . '</p>';
        } else {
            echo '<div style="height:12px"></div>';
        }
        // ---- Quick actions (contextual) ----
        $tiles = [];
        if ( $st['orphans'] > 0 ) {
            /* translators: %d = number of orphaned pages */
            $tiles[] = [
                'c'   => '#b02a2a',
                'bg'  => '#fff8f8',
                'bd'  => '#f1d4d4',
                't'   => sprintf( _n(
                    '%d orphaned page',
                    '%d orphaned pages',
                    $st['orphans'],
                    'ferric-links'
                ), $st['orphans'] ),
                'd'   => __( 'have no internal links pointing to them.', 'ferric-links' ),
                'cta' => __( 'Fix orphans', 'ferric-links' ),
                'tab' => 'orphans',
            ];
        }
        if ( $sugCount ) {
            /* translators: %d = number of link suggestions */
            $tiles[] = [
                'c'   => '#eda82c',
                'bg'  => '#fdf7e9',
                'bd'  => '#f6dfae',
                't'   => sprintf( _n(
                    '%d link suggestion',
                    '%d link suggestions',
                    $sugCount,
                    'ferric-links'
                ), $sugCount ),
                'd'   => __( 'internal links you are missing - add them in one click.', 'ferric-links' ),
                'cta' => __( 'Review suggestions', 'ferric-links' ),
                'tab' => 'suggestions',
            ];
        }
        if ( $cannib ) {
            /* translators: %d = number of keyword clashes */
            $tiles[] = [
                'c'   => '#b02a2a',
                'bg'  => '#fff8f8',
                'bd'  => '#f1d4d4',
                't'   => sprintf( _n(
                    '%d keyword clash',
                    '%d keyword clashes',
                    $cannib,
                    'ferric-links'
                ), $cannib ),
                'd'   => __( 'the same keyword targets 2+ pages (cannibalization).', 'ferric-links' ),
                'cta' => __( 'Open Keyword Map', 'ferric-links' ),
                'tab' => 'keymap',
            ];
        }
        if ( $committed === 0 && $st['active_rules'] > 0 ) {
            $tiles[] = [
                'c'   => '#1e7a3c',
                'bg'  => '#f0f9f2',
                'bd'  => '#cbe8d3',
                't'   => __( 'Own your SEO', 'ferric-links' ),
                'd'   => __( 'commit your auto-links into content so they survive even if Ferric Links is removed.', 'ferric-links' ),
                'cta' => __( 'Commit links', 'ferric-links' ),
                'tab' => 'commit',
            ];
        }
        if ( !$tiles ) {
            $tiles[] = [
                'c'   => '#1e7a3c',
                'bg'  => '#f0f9f2',
                'bd'  => '#cbe8d3',
                't'   => __( 'Your internal linking looks healthy', 'ferric-links' ),
                'd'   => __( 'no orphans or cannibalization detected. Explore the Keyword Map to plan content.', 'ferric-links' ),
                'cta' => __( 'Open Keyword Map', 'ferric-links' ),
                'tab' => 'keymap',
            ];
        }
        echo '<h3 style="margin:18px 0 10px;font-size:14px;color:#1f2a3d">' . esc_html__( 'Quick actions', 'ferric-links' ) . '</h3><div style="display:flex;gap:12px;flex-wrap:wrap">';
        foreach ( $tiles as $t ) {
            echo '<div style="flex:1 1 260px;min-width:240px;background:#fff;border:1px solid #dcdfe5;border-radius:4px;padding:14px 16px">';
            echo '<div style="font-weight:700;color:' . esc_attr( $t['c'] ) . ';font-size:13.5px;margin-bottom:4px">' . esc_html( $t['t'] ) . '</div>';
            echo '<div style="color:#4b5563;font-size:12.5px;line-height:1.5;margin-bottom:11px">' . esc_html( $t['d'] ) . '</div>';
            echo '<a class="lf-btn sm" href="' . esc_url( $base . '&tab=' . $t['tab'] ) . '">' . esc_html( $t['cta'] ) . ' &rarr;</a></div>';
        }
        echo '</div>';
        // ---- Capabilities band (inspire) ----
        $caps = [
            [__( 'Non-destructive linking', 'ferric-links' ), __( 'Links are added at render time - your content is never rewritten, so blocks never corrupt.', 'ferric-links' )],
            [__( 'Self-healing links', 'ferric-links' ), __( 'Links follow a page even when its slug changes, and drop cleanly if it is deleted - they never 404.', 'ferric-links' )],
            [__( 'Smart suggestions', 'ferric-links' ), __( 'A local semantic engine (no AI credits) finds internal links you are missing; bring your own key for AI matching.', 'ferric-links' )],
            [__( 'Keyword Map', 'ferric-links' ), __( 'Primary and secondary keywords per page, reading focus keywords from Yoast / Rank Math / AIOSEO / SEOPress, with cannibalization flags.', 'ferric-links' )],
            [__( 'Topical clusters', 'ferric-links' ), __( 'Groups your pages into silos and suggests the missing links between them.', 'ferric-links' )],
            [__( 'External-link control', 'ferric-links' ), __( 'Per-link rel (nofollow / sponsored / ugc) and a hidden auto-expiry that never leaks the date to search engines.', 'ferric-links' )],
            [__( 'Multilingual', 'ferric-links' ), __( 'Links always point to the current language\'s page (WPML / Polylang), with per-language keyword variants.', 'ferric-links' )],
            [__( 'Own your SEO', 'ferric-links' ), __( 'Commit auto-links into content, with a backup and one-click revert, so links survive even if the plugin is removed.', 'ferric-links' )],
            [__( 'Click tracking', 'ferric-links' ), __( 'A lightweight, cache-safe beacon shows which internal links your visitors actually click.', 'ferric-links' )],
            [__( 'Fast by design', 'ferric-links' ), __( 'Cached rules, a keyword pre-filter before any HTML work, and saved reports - never slows a visitor request.', 'ferric-links' )]
        ];
        echo '<h3 style="margin:26px 0 8px;font-size:14px;color:#1f2a3d">' . esc_html__( 'What Ferric Links handles for you', 'ferric-links' ) . '</h3>';
        echo '<div style="border:1px solid #e3e6ec;border-radius:6px;background:#fff;max-width:1040px;display:grid;grid-template-columns:repeat(auto-fill,minmax(330px,1fr))">';
        foreach ( $caps as $c ) {
            echo '<div style="padding:12px 16px">';
            echo '<div style="font-weight:600;color:#16355f;font-size:12.5px;margin-bottom:2px">' . esc_html( $c[0] ) . '</div>';
            echo '<div style="color:#6b7280;font-size:12px;line-height:1.5">' . esc_html( $c[1] ) . '</div></div>';
        }
        echo '</div>';
        echo '<div style="margin-top:20px;color:#9aa1ab;font-size:12px">' . esc_html__( 'New here?', 'ferric-links' ) . ' <a href="#" onclick="lfTourOpen();return false;" style="color:#6b7280">' . esc_html__( 'Take the tour', 'ferric-links' ) . '</a> ' . wp_kses( __( 'or press <b>Scan my site &amp; set up</b> to populate everything at once.', 'ferric-links' ), [
            'b' => [],
        ] ) . '</div>';
        $this->tour_coach();
        // lfRecalc/lfSetup and the tour functions live in assets/admin.js.
        if ( !$tourSeen ) {
            wp_add_inline_script( 'ferric-links-admin', 'window.addEventListener("load",function(){lfTourOpen();});', 'after' );
        }
    }

    /**
     * Skippable guided tour built as coach-marks: a spotlight ring moves from tab to tab
     * with a tooltip that points at each one and explains it. No external libraries.
     */
    private function tour_coach() {
        $base = admin_url( 'admin.php?page=ferric-links' );
        // [ tab-key ('' = centered, no target), title, body ]
        $steps = [
            ['', __( 'Welcome to Ferric Links', 'ferric-links' ), __( 'The internal-linking plugin that <b>never rewrites your content</b> - links are added at render time, so nothing can corrupt a block and every link is reversible. This quick tour points out each tab.', 'ferric-links' )],
            ['dashboard', __( 'Dashboard', 'ferric-links' ), __( 'Your link health at a glance, plus one-click <b>Scan my site &amp; set up</b> that populates every report and applies best-practice settings.', 'ferric-links' )],
            ['rules', __( 'Auto-Link Rules', 'ferric-links' ), __( 'The core: map a keyword to a page and Ferric Links links it automatically at render time. You can also ask Claude to suggest natural anchor text.', 'ferric-links' )],
            ['suggestions', __( 'Suggestions', 'ferric-links' ), __( 'A whole-site scan of internal links you are missing. Add them in one click; each becomes a reversible rule.', 'ferric-links' )],
            ['keymap', __( 'Keyword Map', 'ferric-links' ), __( 'Each page&#39;s primary keyword (read from Yoast / Rank Math / AIOSEO / SEOPress) and its inbound anchors, with <b>cannibalization</b> flags and CSV export.', 'ferric-links' )],
            ['orphans', __( 'Orphans', 'ferric-links' ), __( 'Pages with no internal links pointing to them, with a one-click inbound-link fixer.', 'ferric-links' )],
            ['clusters', __( 'Clusters', 'ferric-links' ), __( 'Groups your pages into topical silos by meaning and suggests the missing links between related pages.', 'ferric-links' )],
            ['reports', __( 'Reports', 'ferric-links' ), __( 'Internal-links report, broken internal links, external links by domain, and broken external links - each saved with its own date.', 'ferric-links' )],
            ['external', __( 'External Links', 'ferric-links' ), __( 'Set <b>rel</b> (nofollow / sponsored / ugc) per outbound link and an optional <b>auto-expiry</b> whose date never appears in your HTML.', 'ferric-links' )],
            ['commit', __( 'Commit to Content', 'ferric-links' ), __( 'Bake your auto-links into your posts (with backup and one-click revert) so your links and their SEO survive even if Ferric Links is removed.', 'ferric-links' )],
            ['clicks', __( 'Clicks', 'ferric-links' ), __( 'A lightweight, cache-safe beacon shows which internal links your visitors actually click.', 'ferric-links' )],
            ['settings', __( 'Settings', 'ferric-links' ), __( 'Best-practice defaults, plus optional bring-your-own-key AI: embeddings for semantic matching, and Claude for anchor text and translation.', 'ferric-links' )],
            ['', __( 'You are ready', 'ferric-links' ), __( 'Press <b>Scan my site &amp; set up</b> on the Dashboard to populate everything at once. You can reopen this tour anytime from the Dashboard.', 'ferric-links' )]
        ];
        $json = [];
        foreach ( $steps as $s ) {
            $json[] = [
                'tab' => $s[0],
                'url' => ( $s[0] !== '' ? $base . '&tab=' . $s[0] : '' ),
                't'   => $s[1],
                'd'   => $s[2],
            ];
        }
        echo '<div id="lf-coach" style="display:none">';
        echo '<div id="lf-coach-bd" style="position:fixed;inset:0;z-index:100000"></div>';
        echo '<div id="lf-coach-hl" style="position:fixed;z-index:100001;border:2px solid #eda82c;border-radius:5px;box-shadow:0 0 0 9999px rgba(15,25,45,.55);pointer-events:none;transition:top .18s,left .18s,width .18s,height .18s"></div>';
        echo '<div id="lf-coach-tip" style="position:fixed;z-index:100002;width:340px;max-width:calc(100vw - 24px);background:#fff;border:1px solid #d9dee7;border-radius:8px;box-shadow:0 12px 40px rgba(15,25,45,.25)">';
        echo '<div id="lf-coach-arrow" style="position:absolute;top:-8px;left:24px;width:14px;height:14px;background:#fff;border-left:1px solid #d9dee7;border-top:1px solid #d9dee7;transform:rotate(45deg)"></div>';
        echo '<div style="padding:15px 18px 4px">';
        echo '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px"><span id="lf-coach-step" style="font-size:11px;font-weight:700;color:#9aa1ab;text-transform:uppercase;letter-spacing:.05em"></span><a href="#" onclick="lfTourClose();return false;" style="font-size:12px;color:#6b7280">' . esc_html__( 'Skip', 'ferric-links' ) . '</a></div>';
        echo '<div id="lf-coach-title" style="font-size:15px;font-weight:700;color:#16355f;margin-bottom:5px"></div>';
        echo '<div id="lf-coach-body" style="color:#4b5563;font-size:12.5px;line-height:1.55"></div></div>';
        echo '<div style="display:flex;align-items:center;gap:8px;padding:12px 18px 14px">';
        echo '<a id="lf-coach-open" class="lf-btn sec sm" href="#" style="margin-right:auto;display:none">' . esc_html__( 'Open this tab', 'ferric-links' ) . '</a>';
        echo '<button class="lf-btn sec sm" id="lf-coach-prev" onclick="lfTourGo(-1)">' . esc_html__( 'Back', 'ferric-links' ) . '</button>';
        echo '<button class="lf-btn sm" id="lf-coach-next" onclick="lfTourGo(1)">' . esc_html__( 'Next', 'ferric-links' ) . '</button></div>';
        echo '</div></div>';
        // Coach-mark functions (lfCoach*/lfTour*) live in assets/admin.js; only the
        // step data is dynamic.
        wp_add_inline_script( 'ferric-links-admin', 'var LINKFORGE_TOUR=' . wp_json_encode( $json ) . ',LINKFORGE_TI=0;', 'before' );
    }

    private function ui_rules() {
        $rules = $this->get_all_rules();
        $pro = linkforge_is_premium();
        echo '<h3>' . esc_html__( 'Add a rule', 'ferric-links' ) . '</h3><div class="lf-form" style="background:#fff;border:1px solid #e2e6ee;border-radius:10px;padding:14px;max-width:920px">';
        echo '<input id="lf-kw" placeholder="' . esc_attr__( 'Keyword / anchor phrase', 'ferric-links' ) . '" style="flex:1 1 240px">';
        echo '<select id="lf-target" style="flex:1 1 300px"><option value="">' . esc_html__( 'Link to...', 'ferric-links' ) . '</option>';
        echo '<optgroup label="' . esc_attr__( 'Posts & pages', 'ferric-links' ) . '">';
        foreach ( $this->targets() as $t ) {
            echo '<option value="' . esc_attr( $t['url'] ) . '" data-id="' . (int) $t['id'] . '">' . esc_html( $t['title'] ) . '</option>';
        }
        echo '</optgroup>';
        // Category & tag archive targets: available on every tier. The rule engine
        // renders arbitrary target_url rules (target_id = 0) regardless of plan,
        // so these targets are part of the free feature set.
        foreach ( [
            'category' => __( 'Categories', 'ferric-links' ),
            'post_tag' => __( 'Tags', 'ferric-links' ),
        ] as $tax => $lbl ) {
            $terms = get_terms( [
                'taxonomy'   => $tax,
                'hide_empty' => false,
                'number'     => 200,
            ] );
            if ( is_wp_error( $terms ) || !$terms ) {
                continue;
            }
            echo '<optgroup label="' . esc_attr( $lbl ) . '">';
            foreach ( $terms as $term ) {
                echo '<option value="' . esc_attr( get_term_link( $term ) ) . '" data-id="0">' . esc_html( $term->name ) . '</option>';
            }
            echo '</optgroup>';
        }
        echo '</select>';
        echo '<input id="lf-max" type="number" value="1" min="1" style="width:70px" title="' . esc_attr__( 'Max links per page', 'ferric-links' ) . '">';
        echo '<button class="lf-btn" onclick="lfAddRule()">' . esc_html__( 'Add rule', 'ferric-links' ) . '</button>';
        echo '</div>';
        /* translators: %d = number of rules */
        echo '<h3 style="margin-top:20px">' . esc_html( sprintf( __( 'Rules (%d)', 'ferric-links' ), count( $rules ) ) ) . '</h3><table class="lf-tbl"><tr><th>' . esc_html__( 'Keyword', 'ferric-links' ) . '</th><th>' . esc_html__( 'Links to', 'ferric-links' ) . '</th><th>' . esc_html__( 'Max/page', 'ferric-links' ) . '</th><th>' . esc_html__( 'Status', 'ferric-links' ) . '</th><th></th></tr>';
        foreach ( $rules as $r ) {
            echo '<tr id="lf-r-' . (int) $r->id . '"><td><b>' . esc_html( $r->keyword ) . '</b></td><td><a href="' . esc_url( $r->target_url ) . '" target="_blank">' . esc_html( $r->target_url ) . '</a></td><td>' . (int) $r->max_per_page . '</td>';
            echo '<td><span class="lf-pill ' . (( $r->active ? 'lf-on' : 'lf-off' )) . '">' . (( $r->active ? esc_html__( 'Active', 'ferric-links' ) : esc_html__( 'Off', 'ferric-links' ) )) . '</span></td>';
            echo '<td><button class="lf-btn sec sm" onclick="lfToggle(' . (int) $r->id . ')">' . esc_html__( 'Toggle', 'ferric-links' ) . '</button> <button class="lf-btn sec sm" onclick="lfDel(' . (int) $r->id . ')">' . esc_html__( 'Delete', 'ferric-links' ) . '</button></td></tr>';
        }
        echo '</table>';
        // Import / export (Pro)
        echo '<h3 style="margin-top:22px">' . esc_html__( 'Import / Export', 'ferric-links' ) . ' ' . $this->pro_badge() . '</h3>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_badge()
        echo '<div style="background:#fff;border:1px solid #e2e6ee;border-radius:10px;padding:16px;max-width:920px">';
        $csvShown = false;
        if ( !$csvShown ) {
            echo '<p style="margin:0;color:#374151">' . esc_html__( 'Moving rules between sites or from another plugin?', 'ferric-links' ) . ' ' . $this->pro_badge() . ' ' . esc_html__( 'adds one-click CSV import and export of all your linking rules.', 'ferric-links' ) . '</p>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_badge()
        }
        echo '</div>';
    }

    private function pro_badge() {
        return '<span style="display:inline-block;background:#fff;color:#a8730f;border:1px solid #f0c375;font-size:10px;font-weight:700;letter-spacing:.06em;padding:1px 6px;border-radius:3px;vertical-align:middle">PRO</span>';
    }

    /**
     * "This is a Pro feature" panel. When a $mockKey is given, a blurred, theme-native
     * preview of the real feature is rendered behind the upgrade card - a teaser that
     * shows exactly what unlocking gets you (no image assets; pure HTML/CSS).
     */
    private function pro_upsell( $title, $body, $mockKey = '' ) {
        $url = apply_filters( 'linkforge_upgrade_url', 'https://ferriclabs.com/ferric-links' );
        if ( $mockKey === '' ) {
            return '<div style="max-width:760px;background:#fff;border:1px solid #dcdfe5;border-radius:4px;padding:18px 20px">' . '<div style="font-weight:700;color:#1d2733;font-size:14px;margin-bottom:6px">' . esc_html( $title ) . ' ' . $this->pro_badge() . '</div>' . '<div style="color:#4b5563;font-size:12.5px;line-height:1.55;margin-bottom:14px;max-width:560px">' . wp_kses( $body, [
                'b'  => [],
                'br' => [],
                'em' => [],
            ] ) . '</div>' . '<a class="lf-btn sm" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to Ferric Links Pro', 'ferric-links' ) . '</a></div>';
        }
        // Lightly-blurred teaser (still legible) with a compact centered call to action -
        // no floating card, no accent band, so the real feature shows through.
        // A real (truncated) list clipped to a fixed height, fading to white at the bottom
        // so it reads as "there is much more here" without padding fake rows.
        return '<div style="position:relative;border:1px solid #dcdfe5;border-radius:4px;overflow:hidden;background:#fff">' . '<div aria-hidden="true" style="filter:blur(1.8px);opacity:.92;pointer-events:none;user-select:none;padding:18px;height:320px;overflow:hidden">' . $this->pro_mock( $mockKey ) . '</div>' . '<div style="position:absolute;left:0;right:0;bottom:0;height:150px;background:linear-gradient(to bottom,rgba(255,255,255,0) 0%,rgba(255,255,255,.9) 65%,#fff 100%);pointer-events:none"></div>' . '<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;padding:20px">' . '<div style="background:#fff;border:1px solid #d3d8e0;border-radius:6px;padding:20px 24px;max-width:420px;text-align:center;box-shadow:0 6px 22px rgba(20,40,80,.12)">' . '<div style="font-weight:700;color:#1d2733;font-size:15px;margin-bottom:7px">' . esc_html( $title ) . ' ' . $this->pro_badge() . '</div>' . '<div style="color:#4b5563;font-size:12.5px;line-height:1.55;margin-bottom:14px">' . wp_kses( $body, [
            'b'  => [],
            'br' => [],
            'em' => [],
        ] ) . '</div>' . '<a class="lf-btn sm" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to Ferric Links Pro', 'ferric-links' ) . '</a>' . '</div>' . '</div></div>';
    }

    /**
     * A full-width render of a Pro feature for the blurred teaser. Uses the site's OWN
     * cached scan data when available (so a user sees their real pages behind the blur),
     * and falls back to representative sample data before any scan has run.
     */
    private function pro_mock( $key ) {
        switch ( $key ) {
            case 'keymap':
                $km = get_transient( 'linkforge_keymap' );
                if ( is_array( $km ) && !empty( $km['rows'] ) ) {
                    $cannib = $km['cannibal'];
                    /* translators: %d = number of cannibalized keywords */
                    $h = ( $cannib ? '<div style="background:#fff7f7;border:1px solid #f3d6d6;border-radius:6px;padding:11px 14px;margin-bottom:12px"><b style="color:#b02a2a">' . esc_html( sprintf( _n(
                        'Keyword cannibalization: %d keyword targets 2 or more pages',
                        'Keyword cannibalization: %d keywords target 2 or more pages',
                        count( $cannib ),
                        'ferric-links'
                    ), count( $cannib ) ) ) . '</b></div>' : '' );
                    $h .= '<table class="lf-tbl"><tr><th>' . esc_html__( 'Page', 'ferric-links' ) . '</th><th>' . esc_html__( 'Primary keyword', 'ferric-links' ) . '</th><th>' . esc_html__( 'Secondary keywords (links in)', 'ferric-links' ) . '</th></tr>';
                    foreach ( array_slice( $km["rows"], 0, 16 ) as $r ) {
                        $r = (array) $r;
                        $dup = $r['primary'] !== '' && isset( $cannib[mb_strtolower( trim( $r['primary'] ) )] );
                        $prim = ( $r['primary'] !== '' ? '<b>' . esc_html( $r['primary'] ) . '</b> <span class="lf-type">' . esc_html( $r['source'] ) . '</span>' . (( $dup ? ' <span class="lf-badge">' . esc_html__( 'cannibalized', 'ferric-links' ) . '</span>' : '' )) : '<span style="color:#b97f13">' . esc_html__( 'no focus keyword', 'ferric-links' ) . '</span>' );
                        $h .= '<tr><td>' . esc_html( $r['title'] ) . '</td><td>' . $prim . '</td><td>' . esc_html( implode( ', ', array_slice( $r['secondary'], 0, 4 ) ) ) . '</td></tr>';
                    }
                    return $h . '</table>';
                }
                return '<div style="background:#fff7f7;border:1px solid #f3d6d6;border-radius:6px;padding:11px 14px;margin-bottom:12px"><b style="color:#b02a2a">Keyword cannibalization: 2 keywords target 2 or more pages</b></div>' . '<table class="lf-tbl"><tr><th>Page</th><th>Primary keyword</th><th>Secondary keywords</th></tr>' . '<tr><td>Awards Software</td><td><b>awards management software</b> <span class="lf-type">Rank Math</span> <span class="lf-badge">cannibalized</span></td><td>awards platform, entry management</td></tr>' . '<tr><td>Best Awards Platform</td><td><b>awards management software</b> <span class="lf-type">Yoast</span> <span class="lf-badge">cannibalized</span></td><td>awards system</td></tr></table>';
            case 'clusters':
                $cl = get_transient( 'linkforge_clusters' );
                if ( is_array( $cl ) ) {
                    $cards = '';
                    foreach ( $cl['clusters'] ?? [] as $c ) {
                        if ( !is_array( $c ) || empty( $c['members'] ) ) {
                            continue;
                        }
                        $n = count( $c['members'] );
                        $poss = max( 1, (int) $c['possible'] );
                        $pct = (int) round( 100 * (int) $c['linked'] / $poss );
                        $name = ( $c['label'] !== '' ? ucwords( $c['label'] ) : __( 'Topic cluster', 'ferric-links' ) );
                        $cards .= $this->mock_cluster( $name, $n, $pct );
                        if ( substr_count( $cards, 'cluster' ) >= 4 ) {
                            break;
                        }
                    }
                    if ( $cards !== '' ) {
                        return '<div style="display:flex;gap:14px;flex-wrap:wrap">' . $cards . '</div>';
                    }
                }
                return '<div style="display:flex;gap:14px;flex-wrap:wrap">' . $this->mock_cluster( 'Grants', 23, 68 ) . $this->mock_cluster( 'Sponsorship', 12, 41 ) . $this->mock_cluster( 'Judging', 10, 55 ) . '</div>';
            case 'external':
                $ext = get_transient( 'linkforge_extscan' );
                if ( is_array( $ext ) && !empty( $ext['urls'] ) ) {
                    $h = '<table class="lf-tbl"><tr><th>' . esc_html__( 'External link', 'ferric-links' ) . '</th><th>' . esc_html__( 'Pages', 'ferric-links' ) . '</th><th>rel</th><th>' . esc_html__( 'Auto-disable on', 'ferric-links' ) . '</th><th></th></tr>';
                    $i = 0;
                    foreach ( $ext['urls'] as $u => $cnt ) {
                        $h .= '<tr><td style="word-break:break-all">' . esc_html( $u ) . '</td><td>' . (int) $cnt . '</td><td>[ Follow ]</td><td>[  ]</td><td><span class="lf-btn sec sm">' . esc_html__( 'Save', 'ferric-links' ) . '</span></td></tr>';
                        if ( ++$i >= 16 ) {
                            break;
                        }
                    }
                    return $h . '</table>';
                }
                return '<table class="lf-tbl"><tr><th>' . esc_html__( 'External link', 'ferric-links' ) . '</th><th>' . esc_html__( 'Pages', 'ferric-links' ) . '</th><th>rel</th><th>' . esc_html__( 'Auto-disable on', 'ferric-links' ) . '</th><th></th></tr>' . '<tr><td>https://partner-site.com/offer</td><td>4</td><td>[ Sponsored ]</td><td>[ 2026-09-30 ]</td><td><span class="lf-btn sec sm">Save</span></td></tr>' . '<tr><td>https://affiliate.example.com/x</td><td>2</td><td>[ Nofollow + Sponsored ]</td><td>[ 2026-12-31 ]</td><td><span class="lf-btn sec sm">Save</span></td></tr>' . '<tr><td>https://resource.org/guide</td><td>7</td><td>[ Follow ]</td><td>[  ]</td><td><span class="lf-btn sec sm">Save</span></td></tr></table>';
            case 'extdom':
                $ext = get_transient( 'linkforge_extscan' );
                if ( is_array( $ext ) && !empty( $ext['urls'] ) ) {
                    $dom = [];
                    foreach ( $ext['urls'] as $u => $cnt ) {
                        $host = wp_parse_url( $u, PHP_URL_HOST );
                        if ( $host ) {
                            $dom[$host] = ($dom[$host] ?? 0) + (int) $cnt;
                        }
                    }
                    arsort( $dom );
                    $h = '<table class="lf-tbl"><tr><th>' . esc_html__( 'Domain', 'ferric-links' ) . '</th><th>' . esc_html__( 'Links', 'ferric-links' ) . '</th></tr>';
                    $i = 0;
                    foreach ( $dom as $host => $c ) {
                        $h .= '<tr><td><b>' . esc_html( $host ) . '</b></td><td>' . (int) $c . '</td></tr>';
                        if ( ++$i >= 16 ) {
                            break;
                        }
                    }
                    return $h . '</table>';
                }
                return '<table class="lf-tbl"><tr><th>' . esc_html__( 'Domain', 'ferric-links' ) . '</th><th>' . esc_html__( 'Links', 'ferric-links' ) . '</th><th>' . esc_html__( 'On pages', 'ferric-links' ) . '</th></tr><tr><td><b>partner-site.com</b></td><td>9</td><td>6</td></tr><tr><td><b>wikipedia.org</b></td><td>7</td><td>5</td></tr><tr><td><b>gov.uk</b></td><td>4</td><td>3</td></tr></table>';
            case 'commit':
                $cc = ( method_exists( $this, 'committed_count__premium_only' ) ? (int) $this->committed_count__premium_only() : 0 );
                $n = ( $cc > 0 ? $cc : (int) $this->stats()['active_rules'] );
                return '<div class="lf-cards"><div class="lf-card"><div class="n">' . (int) $n . '</div><div class="l">' . esc_html__( 'Posts with committed links', 'ferric-links' ) . '</div></div></div>' . '<div style="margin-top:12px"><span class="lf-btn">' . esc_html__( 'Commit links to content now', 'ferric-links' ) . '</span> <span class="lf-btn sec">' . esc_html__( 'Revert all committed links', 'ferric-links' ) . '</span></div>';
            case 'clicks':
                return '<div class="lf-cards"><div class="lf-card"><div class="n">1,248</div><div class="l">' . esc_html__( 'Clicks (all time)', 'ferric-links' ) . '</div></div><div class="lf-card"><div class="n">312</div><div class="l">' . esc_html__( 'Last 30 days', 'ferric-links' ) . '</div></div><div class="lf-card"><div class="n">27</div><div class="l">' . esc_html__( 'Links clicked', 'ferric-links' ) . '</div></div></div>' . '<table class="lf-tbl" style="margin-top:12px"><tr><th>' . esc_html__( 'Destination', 'ferric-links' ) . '</th><th>' . esc_html__( 'Clicks (30d)', 'ferric-links' ) . '</th><th>' . esc_html__( 'Clicks (all)', 'ferric-links' ) . '</th></tr>' . '<tr><td>Abstract Management Software</td><td>84</td><td><b>301</b></td></tr>' . '<tr><td>Judging &amp; Scoring</td><td>52</td><td><b>197</b></td></tr>' . '<tr><td>Grants Software</td><td>39</td><td><b>146</b></td></tr></table>';
            case 'extbroken':
                return '<table class="lf-tbl"><tr><th>' . esc_html__( 'External URL', 'ferric-links' ) . '</th><th>' . esc_html__( 'Status', 'ferric-links' ) . '</th><th>' . esc_html__( 'On pages', 'ferric-links' ) . '</th></tr><tr><td>https://oldpartner.com/gone</td><td class="lf-warn">404</td><td>Sponsors</td></tr><tr><td>https://dead-domain.example</td><td class="lf-warn">' . esc_html__( 'no response', 'ferric-links' ) . '</td><td>Resources</td></tr></table>';
        }
        return '';
    }

    private function mock_cluster( $name, $n, $pct ) {
        /* translators: %s = the cluster topic name */
        return '<div style="flex:1 1 180px;background:#fff;border:1px solid #e3e6ec;border-radius:6px;padding:14px"><div style="font-weight:700;color:#16355f">' . esc_html( sprintf( __( '%s cluster', 'ferric-links' ), $name ) ) . '</div><div style="color:#6b7280;font-size:12px;margin:4px 0 8px">' . esc_html( sprintf( 
            /* translators: %d = number of pages in the cluster */
            _n(
                '%d page',
                '%d pages',
                (int) $n,
                'ferric-links'
            ),
            (int) $n
         ) ) . '</div><div style="height:6px;background:#eef1f6;border-radius:3px;overflow:hidden"><div style="height:6px;width:' . (int) $pct . '%;background:#eda82c"></div></div><div style="color:#9aa1ab;font-size:11px;margin-top:4px">' . esc_html( sprintf( 
            /* translators: %d = percentage of possible internal links that exist */
            __( '%d%% interlinked', 'ferric-links' ),
            (int) $pct
         ) ) . '</div></div>';
    }

    /** The Ferric Labs "Fe" element-tile mark, inline SVG (no external asset). */
    private function logo_mark( $size = 28 ) {
        $s = (int) $size;
        // The official Ferric Labs coin mark, served from the plugin's own directory
        // (256px source scales crisply at every UI size; no external requests).
        $src = esc_url( plugins_url( 'img/ferric-labs-logo-256.png', __FILE__ ) );
        return '<span style="display:inline-flex;vertical-align:middle;line-height:0;margin-right:8px">' . '<img src="' . $src . '" width="' . $s . '" height="' . $s . '" alt="Ferric Labs" style="display:block"/>' . '</span>';
    }

    /** The Suggestions tab: whole-site scan + bulk add (free). */
    private function ui_suggestions() {
        echo '<p style="color:#374151;max-width:820px">' . esc_html__( 'Internal links you are missing - places where a page mentions a phrase that maps to another page. Select the ones you want and add them all at once; each becomes a reversible rule.', 'ferric-links' ) . '</p>';
        $cache = get_transient( 'linkforge_suggestions' );
        $have = is_array( $cache );
        echo '<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:6px">';
        echo '<button class="lf-btn" onclick="lfRescanSug(this)">' . (( $have ? esc_html__( 'Rescan whole site', 'ferric-links' ) : esc_html__( 'Scan whole site', 'ferric-links' ) )) . '</button>';
        /* translators: %1$s = a human-readable time, e.g. "3 minutes ago"; %2$d = number of suggestions */
        if ( $have ) {
            echo '<span style="color:#6b7280;font-size:12.5px">' . esc_html( sprintf( __( 'Last scanned %1$s · %2$d suggestions', 'ferric-links' ), $this->ago( $cache['scanned_at'] ?? 0 ), count( $cache['items'] ) ) ) . '</span>';
        }
        echo '<span id="lf-scan-status" style="color:#6b7280"></span></div>';
        echo '<div id="lf-sugs-bar" style="display:none;align-items:center;gap:14px;margin:14px 0 6px;flex-wrap:wrap">';
        echo '<label style="font-weight:600"><input type="checkbox" id="lf-selall" onclick="lfSelAll(this)"> ' . esc_html__( 'Select all', 'ferric-links' ) . '</label>';
        echo '<button class="lf-btn sm" onclick="lfAddSelected()">' . esc_html__( 'Add selected', 'ferric-links' ) . '</button>';
        echo '<button class="lf-btn sec sm" onclick="lfAddAll()">' . esc_html__( 'Add all', 'ferric-links' ) . '</button>';
        echo '<span id="lf-bulk-status" style="color:#6b7280"></span></div>';
        echo '<div id="lf-sugs" style="margin-top:8px"></div>';
        wp_add_inline_script( 'ferric-links-admin', 'var LINKFORGE_SUG_CACHE=' . wp_json_encode( ( $have ? array_values( $cache['items'] ) : [] ) ) . ';', 'before' );
    }

    private function ui_keymap() {
        if ( linkforge_is_premium() && method_exists( $this, 'ui_keymap__premium_only' ) ) {
            $this->ui_keymap__premium_only();
            return;
        }
        echo $this->pro_upsell( __( 'Keyword Map', 'ferric-links' ), __( 'See each page&#39;s primary and secondary keywords in one place, read from Yoast / Rank Math / AIOSEO / SEOPress, and flag <b>cannibalization</b> (the same keyword targeting two or more pages), with CSV export - the cross-page view no single-page SEO score gives you.', 'ferric-links' ), 'keymap' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_upsell()
    }

    private function ui_orphans() {
        $scan = $this->get_scan();
        // may be a partial sentinel mid-scan
        $orphans = array_values( array_filter( $scan['rows'] ?? [], function ( $r ) {
            return $r['inbound'] == 0;
        } ) );
        $this->cards( [[__( 'Orphaned pages', 'ferric-links' ), count( $orphans )], [__( 'Total pages', 'ferric-links' ), $scan['posts'] ?? 0], [__( 'Internal links', 'ferric-links' ), $scan['internal_links'] ?? 0]] );
        echo '<p style="color:#374151;max-width:820px">' . wp_kses( __( 'These pages receive <b>zero</b> inbound internal links (counting both links in your content and Ferric Links auto-links). Give each one an inbound link so search engines and readers can find it.', 'ferric-links' ), [
            'b' => [],
        ] ) . ' <span style="color:#6b7280">' . esc_html( sprintf( 
            /* translators: %s = a human-readable time, e.g. "3 minutes ago" */
            __( 'Last calculated %s.', 'ferric-links' ),
            $this->ago( $scan['generated_at'] ?? 0 )
         ) ) . '</span> <button class="lf-btn sec sm" onclick="lfRecalc()">' . esc_html__( 'Recalculate', 'ferric-links' ) . '</button> <span id="lf-recalc" style="color:#6b7280"></span></p>';
        if ( !$orphans ) {
            echo '<p style="color:#1e7a3c;font-weight:600">' . esc_html__( 'No orphaned pages. Every page has at least one inbound internal link.', 'ferric-links' ) . '</p>';
            return;
        }
        echo '<table class="lf-tbl"><tr><th>' . esc_html__( 'Orphaned page', 'ferric-links' ) . '</th><th>' . esc_html__( 'Outbound', 'ferric-links' ) . '</th><th>' . esc_html__( 'Fix: add an inbound link', 'ferric-links' ) . '</th></tr>';
        foreach ( $orphans as $o ) {
            $oid = (int) $o['id'];
            echo '<tr>';
            echo '<td style="max-width:280px"><a href="' . esc_url( $o['url'] ) . '" target="_blank"><b>' . esc_html( $o['title'] ) . '</b></a><span class="lf-type">' . esc_html( $o['type'] ) . '</span><br><a href="' . esc_url( get_edit_post_link( $oid ) ) . '" style="font-size:12px">' . esc_html__( 'Edit', 'ferric-links' ) . '</a></td>';
            echo '<td>' . (int) $o['outbound'] . '</td>';
            echo '<td><button class="lf-btn sec sm" onclick="lfInbound(' . (int) $oid . ',this)">' . esc_html__( 'Find pages that mention it', 'ferric-links' ) . '</button>';
            echo '<div class="lf-inb" id="lf-inb-' . (int) $oid . '" style="margin-top:8px"></div>';
            echo '<div style="margin-top:8px" class="lf-form">';
            echo '<input id="lf-mkw-' . (int) $oid . '" placeholder="' . esc_attr__( 'or type an anchor phrase', 'ferric-links' ) . '" style="flex:1 1 200px;height:34px!important">';
            echo '<button class="lf-btn sm" onclick="lfManualInbound(' . (int) $oid . ',\'' . esc_js( $o['url'] ) . '\',this)">' . esc_html__( 'Create rule', 'ferric-links' ) . '</button>';
            echo '</div></td>';
            echo '</tr>';
        }
        echo '</table>';
        $this->js_orphans();
    }

    private function ui_clusters() {
        if ( linkforge_is_premium() && method_exists( $this, 'ui_clusters__premium_only' ) ) {
            $this->ui_clusters__premium_only();
            return;
        }
        echo $this->pro_upsell( __( 'Topical clusters', 'ferric-links' ), __( 'Group your pages into subject "silos" by meaning and see whether each silo is properly interlinked, then build the missing links - the biggest internal-linking win after fixing orphans.', 'ferric-links' ), 'clusters' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_upsell()
    }

    private function ui_reports() {
        $st = $this->stats();
        $scan = $this->get_scan();
        $this->cards( [
            [__( 'Posts & pages', 'ferric-links' ), $st['posts']],
            [__( 'Internal links', 'ferric-links' ), $st['internal_links']],
            [__( 'Linked pages', 'ferric-links' ), $st['linked_pages']],
            [__( 'Orphaned pages', 'ferric-links' ), $st['orphans']]
        ] );
        echo '<p style="color:#6b7280;max-width:880px;margin:4px 0 6px">' . wp_kses( __( '"Internal links" counts every effective internal link between your pages (content links plus Ferric Links auto-links, deduped per page). "Linked pages" is how many pages receive at least one inbound link; the rest are orphans. Every report below is <b>saved</b> - reopening this tab shows your last result instead of re-running, so nothing loads the server on each visit. Each report has its own date and its own button.', 'ferric-links' ), [
            'b' => [],
        ] ) . '</p>';
        echo '<p style="color:#9aa1ab;font-size:12px;margin:0 0 12px">' . esc_html__( 'The two "live check" reports fetch each link over the network, so they only run when you click - and stay saved until you re-check.', 'ferric-links' ) . ' <span id="lf-rep-status" style="color:#6b7280"></span></p>';
        // Sub-tab strip: one report visible at a time (instead of stacked).
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;border-bottom:2px solid #e2e6ee;padding-bottom:12px">';
        echo '<button class="lf-btn sec sm lf-rt on" data-p="internal" onclick="lfRepTab(this,\'internal\')">' . esc_html__( 'Internal links', 'ferric-links' ) . '</button>';
        echo '<button class="lf-btn sec sm lf-rt" data-p="broken" onclick="lfRepTab(this,\'broken\')">' . esc_html__( 'Broken internal', 'ferric-links' ) . '</button>';
        echo '<button class="lf-btn sec sm lf-rt" data-p="extdom" onclick="lfRepTab(this,\'extdom\')">' . esc_html__( 'External by domain', 'ferric-links' ) . ' ' . $this->pro_badge() . '</button>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_badge()
        echo '<button class="lf-btn sec sm lf-rt" data-p="extbroken" onclick="lfRepTab(this,\'extbroken\')">' . esc_html__( 'Broken external', 'ferric-links' ) . ' ' . $this->pro_badge() . '</button>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_badge()
        echo '</div>';
        // Panel 1: Internal links report (from the cached site scan; Recalculate rebuilds it).
        echo '<div class="lf-rp" id="lf-rp-internal">';
        $this->report_head(
            __( 'Internal links report', 'ferric-links' ),
            $scan['generated_at'] ?? 0,
            'lfReport',
            __( 'Build report', 'ferric-links' ),
            __( 'Recalculate', 'ferric-links' ),
            __( 'Inbound and outbound internal links for every page.', 'ferric-links' )
        );
        $this->render_internal_report( $scan['rows'] ?? [] );
        echo '</div>';
        // Panel 2: Broken internal links (live network check, saved).
        echo '<div class="lf-rp" id="lf-rp-broken" style="display:none">';
        $bi = get_transient( 'linkforge_rep_broken' );
        $this->report_head(
            __( 'Broken internal links', 'ferric-links' ),
            ( is_array( $bi ) ? $bi['at'] ?? 0 : 0 ),
            'lfBroken',
            __( 'Check now (live)', 'ferric-links' ),
            __( 'Recheck (live)', 'ferric-links' ),
            __( 'A live check of your internal links; a "no response" can mean the destination blocks bots rather than a truly dead link.', 'ferric-links' )
        );
        if ( is_array( $bi ) ) {
            $this->render_broken( $bi );
        } else {
            echo '<p style="color:#9aa1ab;font-size:12.5px">' . esc_html__( 'Not checked yet - click "Check now".', 'ferric-links' ) . '</p>';
        }
        echo '</div>';
        // Panel 3: External links by domain (Pro).
        echo '<div class="lf-rp" id="lf-rp-extdom" style="display:none">';
        echo '<h3 style="margin:0 0 8px">' . esc_html__( 'External links by domain', 'ferric-links' ) . ' ' . $this->pro_badge() . '</h3>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_badge()
        $edShown = false;
        if ( !$edShown ) {
            echo $this->pro_upsell( __( 'External links by domain', 'ferric-links' ), __( 'See every outbound domain you link to and how often, across your whole site.', 'ferric-links' ), 'extdom' );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_upsell()
        }
        echo '</div>';
        // Panel 4: Broken external links (Pro, live network check, saved).
        echo '<div class="lf-rp" id="lf-rp-extbroken" style="display:none">';
        echo '<h3 style="margin:0 0 8px">' . esc_html__( 'Broken external links', 'ferric-links' ) . ' ' . $this->pro_badge() . '</h3>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_badge()
        $ebShown = false;
        if ( !$ebShown ) {
            echo $this->pro_upsell( __( 'Broken external links', 'ferric-links' ), __( 'Check every outbound link for 404s and dead domains, so your external links never rot.', 'ferric-links' ), 'extbroken' );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_upsell()
        }
        echo '</div>';
    }

    /** Report section header: title + its own Generate/Recalculate button + last-generated date. */
    private function report_head(
        $title,
        $ts,
        $fn,
        $btnLabel,
        $recalcLabel,
        $note = ''
    ) {
        $has = $ts > 0;
        echo '<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:' . (( $title !== '' ? '22px' : '10px' )) . ' 0 6px">';
        if ( $title !== '' ) {
            echo '<h3 style="margin:0">' . esc_html( $title ) . '</h3>';
        }
        echo '<button class="lf-btn sec sm" onclick="' . esc_attr( $fn ) . '(this)">' . esc_html( ( $has ? $recalcLabel : $btnLabel ) ) . '</button>';
        /* translators: %s = a human-readable time, e.g. "3 minutes ago" */
        if ( $has ) {
            echo '<span style="color:#6b7280;font-size:12.5px">' . esc_html( sprintf( __( 'Last generated %s', 'ferric-links' ), $this->ago( $ts ) ) ) . '</span>';
        }
        echo '</div>';
        if ( $note !== '' ) {
            echo '<p style="margin:0 0 8px;color:#6b7280;font-size:12.5px;max-width:880px">' . esc_html( $note ) . '</p>';
        }
    }

    private function render_internal_report( $rows ) {
        if ( !$rows ) {
            echo '<p style="color:#6b7280">' . esc_html__( 'No pages found yet - click Recalculate.', 'ferric-links' ) . '</p>';
            return;
        }
        echo '<table class="lf-tbl"><tr><th>' . esc_html__( 'Post', 'ferric-links' ) . '</th><th>' . esc_html__( 'Inbound', 'ferric-links' ) . '</th><th>' . esc_html__( 'Outbound', 'ferric-links' ) . '</th></tr>';
        foreach ( $rows as $x ) {
            $x = (array) $x;
            $in = (int) ($x['inbound'] ?? 0);
            echo '<tr><td><a href="' . esc_url( $x['url'] ?? '' ) . '" target="_blank">' . esc_html( $x['title'] ?? '' ) . '</a></td><td' . (( $in === 0 ? ' class="lf-warn"' : '' )) . '>' . (int) $in . (( $in === 0 ? ' ' . esc_html__( '(orphan)', 'ferric-links' ) : '' )) . '</td><td>' . (int) ($x['outbound'] ?? 0) . '</td></tr>';
        }
        echo '</table>';
    }

    private function render_broken( $d ) {
        if ( !empty( $d['note'] ) ) {
            echo '<p style="color:#b97f13;font-size:12.5px;margin:0 0 8px">' . esc_html( $d['note'] ) . '</p>';
        }
        $b = $d['broken'] ?? [];
        /* translators: %1$d = number of unique destinations checked, %2$d = total internal links */
        if ( !$b ) {
            echo '<p style="color:#22503a">' . esc_html( sprintf( __( 'None found. Checked %1$d unique destinations across %2$d internal links.', 'ferric-links' ), (int) ($d['unique'] ?? 0), (int) ($d['links'] ?? 0) ) ) . '</p>';
            return;
        }
        echo '<table class="lf-tbl"><tr><th>' . esc_html__( 'On', 'ferric-links' ) . '</th><th>' . esc_html__( 'Broken link', 'ferric-links' ) . '</th><th>' . esc_html__( 'Code', 'ferric-links' ) . '</th></tr>';
        foreach ( $b as $x ) {
            $x = (array) $x;
            echo '<tr><td><a href="' . esc_url( $x['source_url'] ?? '' ) . '" target="_blank">' . esc_html( $x['source'] ?? '' ) . '</a></td><td style="word-break:break-all">' . esc_html( $x['href'] ?? '' ) . '</td><td class="lf-warn">' . esc_html( ( $x['code'] ?? 0 ?: __( 'no response', 'ferric-links' ) ) ) . '</td></tr>';
        }
        echo '</table>';
    }

    private function ui_extlinks() {
        if ( linkforge_is_premium() && method_exists( $this, 'ui_extlinks__premium_only' ) ) {
            $this->ui_extlinks__premium_only();
            return;
        }
        echo $this->pro_upsell( __( 'External link management', 'ferric-links' ), __( 'Manage every outbound link: set a <b>rel</b> attribute (nofollow / sponsored / ugc) per link, and an optional <b>auto-disable date</b> (auto-expiry) that turns a link into plain text after a set date - with the date kept out of your HTML so search engines never see it, plus an exact cache purge on expiry.', 'ferric-links' ), 'external' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_upsell()
    }

    private function ui_commit() {
        if ( linkforge_is_premium() && method_exists( $this, 'ui_commit__premium_only' ) ) {
            $this->ui_commit__premium_only();
            return;
        }
        echo $this->pro_upsell( __( 'Commit to Content', 'ferric-links' ), __( 'Bake your auto-links into your posts (with a backup and one-click revert) so your links - and their SEO - survive even if Ferric Links is removed.', 'ferric-links' ), 'commit' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_upsell()
    }

    private function ui_clicks() {
        if ( linkforge_is_premium() && method_exists( $this, 'ui_clicks__premium_only' ) ) {
            $this->ui_clicks__premium_only();
            return;
        }
        echo $this->pro_upsell( __( 'Click tracking', 'ferric-links' ), __( 'See which internal links your visitors actually click, powered by a lightweight, cache-safe beacon that never slows your site. Measure what your internal linking is really doing.', 'ferric-links' ), 'clicks' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_upsell()
    }

    private function ui_settings( $s ) {
        $toggle = function ( $name, $on ) {
            return '<label class="lf-toggle"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $on, 1, false ) . '><span class="sl"></span></label>';
        };
        echo '<form method="post">';
        wp_nonce_field( 'linkforge_settings' );
        /* ---------- Card 1: core linking (free) ---------- */
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px">' . '<button type="button" class="lf-btn sec sm lf-st on" data-p="link" onclick="lfSetTab(this,&quot;link&quot;)">' . esc_html__( 'Linking & display', 'ferric-links' ) . '</button>' . '<button type="button" class="lf-btn sec sm lf-st" data-p="ai" onclick="lfSetTab(this,&quot;ai&quot;)">' . esc_html__( 'AI suggestions', 'ferric-links' ) . '</button>' . '<button type="button" class="lf-btn sec sm lf-st" data-p="anchor" onclick="lfSetTab(this,&quot;anchor&quot;)">' . esc_html__( 'AI anchors', 'ferric-links' ) . '</button>' . '</div>';
        echo '<div class="lf-sp" id="lf-sp-link">';
        echo '<div class="lf-set">';
        echo '<div class="head"><div class="ht"><b>' . esc_html__( 'Linking & display', 'ferric-links' ) . '</b><em>' . esc_html__( 'How Ferric Links builds and reports internal links. Runs entirely on this server - no AI, no cost.', 'ferric-links' ) . '</em></div><span class="lf-badge-off">' . esc_html__( 'Free · local', 'ferric-links' ) . '</span></div>';
        echo '<div class="row"><div class="lbl"><b>' . esc_html__( 'Max auto-links per page', 'ferric-links' ) . '</b><span>' . esc_html__( 'The most internal links Ferric Links will inject into any single page at render time.', 'ferric-links' ) . '</span></div>';
        echo '<div class="ctl"><input class="lf-num" type="number" name="max_total" value="' . (int) $s['max_total'] . '" min="1"></div></div>';
        $all_ints = linkforge_field_integrations();
        $ints = array_filter( $all_ints, function ( $i ) {
            return $i['active'];
        } );
        $fon = (array) ($s['field_plugins'] ?? []);
        echo '<div class="row" style="display:block"><div class="lbl" style="margin-bottom:10px"><b>' . esc_html__( 'Link custom fields', 'ferric-links' ) . '</b><span>' . esc_html__( 'Content in custom fields never passes through the normal content filter, so it gets no links by default. Tick a plugin and Ferric Links links its fields too, with no template edits.', 'ferric-links' ) . '</span></div><div class="ctl" style="width:100%">';
        if ( $ints ) {
            foreach ( $ints as $k => $i ) {
                echo '<label class="lf-chip"><input type="checkbox" name="field_plugins[]" value="' . esc_attr( $k ) . '" ' . (( in_array( $k, $fon, true ) ? 'checked' : '' )) . '> ' . esc_html( $i['label'] ) . '</label>';
            }
        } else {
            // Show what IS supported rather than hiding the feature entirely.
            foreach ( $all_ints as $k => $i ) {
                echo '<label class="lf-chip" style="opacity:.45;cursor:not-allowed"><input type="checkbox" disabled> ' . esc_html( $i['label'] ) . '</label>';
            }
            echo '<p style="margin:10px 0 0;font-size:12.5px;color:#6b7280;line-height:1.55;max-width:900px">' . wp_kses( __( 'None of these are installed on this site, so there are no custom fields to link. Install one and it becomes selectable here automatically. For anything else, call <code>linkforge_links($html)</code> in your template.', 'ferric-links' ), [
                'code' => [],
            ] ) . '</p>';
        }
        echo '</div></div>';
        echo '<div class="row"><div class="lbl"><b>' . esc_html__( 'Skip first paragraph', 'ferric-links' ) . '</b><span>' . esc_html__( 'Never place auto-links in the opening paragraph.', 'ferric-links' ) . '</span></div><div class="ctl">' . $toggle( 'skip_first_para', $s['skip_first_para'] ?? 1 ) . '</div></div>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in the $toggle closure
        echo '<div class="row"><div class="lbl"><b>' . esc_html__( 'Skip page title bar', 'ferric-links' ) . '</b><span>' . esc_html__( 'Never place auto-links in a theme title bar or hero area.', 'ferric-links' ) . '</span></div><div class="ctl">' . $toggle( 'skip_title_bar', $s['skip_title_bar'] ?? 1 ) . '</div></div>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in the $toggle closure
        echo '<div class="row"><div class="lbl"><b>' . esc_html__( 'Skip headings', 'ferric-links' ) . '</b><span>' . esc_html__( 'Never place auto-links inside H1-H6 headings.', 'ferric-links' ) . '</span></div><div class="ctl">' . $toggle( 'skip_headings', $s['skip_headings'] ) . '</div></div>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in the $toggle closure
        echo '<div class="row"><div class="lbl"><b>' . esc_html__( 'Open links in a new tab', 'ferric-links' ) . '</b><span>' . esc_html__( 'Add target="_blank" to injected internal links.', 'ferric-links' ) . '</span></div><div class="ctl">' . $toggle( 'new_tab', $s['new_tab'] ) . '</div></div>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in the $toggle closure
        $relSelect = function ( $name, $val ) {
            $h = '<select name="' . esc_attr( $name ) . '" style="height:36px;border:1px solid #cbd2dc;border-radius:7px;padding:0 8px;min-width:180px">';
            foreach ( $this->rel_options() as $v => $l ) {
                $h .= '<option value="' . esc_attr( $v ) . '" ' . selected( $val, $v, false ) . '>' . esc_html( $l ) . '</option>';
            }
            return $h . '</select>';
        };
        echo '<div class="row"><div class="lbl"><b>' . esc_html__( 'Purge cache on link expiry', 'ferric-links' ) . '</b><span>' . esc_html__( 'When an external link reaches its auto-disable date, schedule a cache purge (WP Rocket, W3TC, LiteSpeed, WP Fastest Cache, WP Engine and more) so it disables to the minute instead of on the next cache refresh. The expiry date itself is never exposed to visitors or search engines.', 'ferric-links' ) . '</span></div><div class="ctl">' . $toggle( 'cache_purge', $s['cache_purge'] ) . '</div></div>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in the $toggle closure
        $all_pt = [];
        foreach ( get_post_types( [
            'public' => true,
        ], 'objects' ) as $ptk => $pto ) {
            if ( in_array( $ptk, ['attachment', 'revision', 'nav_menu_item'], true ) ) {
                continue;
            }
            $all_pt[$ptk] = $pto->labels->name ?? $ptk;
            // escaped at each output point below
        }
        $all_pt = apply_filters( 'linkforge_supported_post_types', $all_pt );
        echo '<div class="row"><div class="lbl"><b>' . esc_html__( 'Add links on', 'ferric-links' ) . '</b><span>' . esc_html__( 'Where Ferric Links writes links. Tick Pages and your pages get links added to them.', 'ferric-links' ) . '</span></div><div class="ctl">';
        foreach ( $all_pt as $pt => $lbl ) {
            echo '<label class="lf-chip"><input type="checkbox" name="post_types[]" value="' . esc_attr( $pt ) . '" ' . (( in_array( $pt, (array) $s['post_types'], true ) ? 'checked' : '' )) . '> ' . esc_html( $lbl ) . '</label>';
        }
        echo '</div></div>';
        echo '</div>';
        // end card 1
        /* ---------- Card 2: AI embeddings, bring your own key (Pro) ---------- */
        echo '</div>';
        // end pane 1
        echo '<div class="lf-sp" id="lf-sp-ai" style="display:none">';
        if ( method_exists( $this, 'ui_settings_ai__premium_only' ) ) {
            $this->ui_settings_ai__premium_only( $s, $toggle );
        } else {
            echo $this->pro_upsell( __( 'AI semantic suggestions', 'ferric-links' ), __( 'Bring your own OpenAI, Google or Voyage key for higher-quality, meaning-based related-page matching, billed to your own account. The free local engine keeps working either way - no AI, no credits.', 'ferric-links' ) );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_upsell()
        }
        echo '</div>';
        /* ---------- Card 3: Claude (Anthropic) - anchors + translation (Pro) ---------- */
        echo '<div class="lf-sp" id="lf-sp-anchor" style="display:none">';
        if ( method_exists( $this, 'ui_settings_llm__premium_only' ) ) {
            $this->ui_settings_llm__premium_only( $s, $toggle );
        } else {
            echo $this->pro_upsell( __( 'AI anchor & translation - Claude', 'ferric-links' ), __( 'Bring your own Anthropic (Claude) key to write natural anchor text for your rules and translate rule keywords into each site language, billed to your own account.', 'ferric-links' ) );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in pro_upsell()
        }
        echo '</div>';
        // lfSetTab (and its sessionStorage restore) lives in assets/admin.js.
        echo '<div style="margin:18px 0;max-width:1180px"><button class="lf-btn" name="linkforge_save" value="1">' . esc_html__( 'Save settings', 'ferric-links' ) . '</button></div>';
        echo '</form>';
        // lfAiTest/lfLlmTest live in assets/admin.js (nonce/ajax from the localized LF object).
    }

    /* All static admin JS lives in assets/admin.js; only per-page data is inlined. */
    private function js_orphans() {
        // map of orphan id -> url for the one-click inbound buttons
        $scan = $this->get_scan();
        $map = [];
        foreach ( $scan['rows'] ?? [] as $r ) {
            if ( $r['inbound'] == 0 ) {
                $map[$r['id']] = $r['url'];
            }
        }
        wp_add_inline_script( 'ferric-links-admin', 'var LINKFORGE_ORPHAN_URL=' . wp_json_encode( $map ) . ';', 'before' );
    }

}

Linkforge_Core::instance();
/** Field plugins we can link inside. Detected, never assumed. */
function linkforge_field_integrations() {
    return [
        'acf'       => [
            'label'  => 'Advanced Custom Fields',
            'active' => class_exists( 'ACF' ) || function_exists( 'acf_get_setting' ),
        ],
        'metabox'   => [
            'label'  => 'Meta Box',
            'active' => defined( 'RWMB_VER' ) || class_exists( 'RWMB_Loader' ),
        ],
        'pods'      => [
            'label'  => 'Pods',
            'active' => function_exists( 'pods' ) || class_exists( 'PodsInit' ),
        ],
        'toolset'   => [
            'label'  => 'Toolset Types',
            'active' => defined( 'TYPES_VERSION' ),
        ],
        'jetengine' => [
            'label'  => 'JetEngine',
            'active' => class_exists( 'Jet_Engine' ),
        ],
    ];
}

/** Link arbitrary HTML that never passes through the_content (ACF fields, builder modules). */
function linkforge_links(  $html  ) {
    if ( !class_exists( 'Linkforge_Core' ) || !is_string( $html ) || $html === '' ) {
        return $html;
    }
    $lf = Linkforge_Core::instance();
    return ( method_exists( $lf, 'link_html' ) ? $lf->link_html( $html ) : $html );
}

add_action( 'init', function () {
    if ( !class_exists( 'Linkforge_Core' ) ) {
        return;
    }
    $s = get_option( LINKFORGE_OPT, [] );
    $on = (array) ($s['field_plugins'] ?? []);
    if ( empty( $on ) ) {
        return;
    }
    $w = function ( $v ) {
        return ( is_string( $v ) ? linkforge_links( $v ) : $v );
    };
    // Note: plain `text` fields are deliberately NOT linked - they are routinely
    // printed into HTML attributes (alt, placeholder, meta), where an injected
    // anchor would corrupt the markup. Only block-level field types are safe.
    if ( in_array( 'acf', $on, true ) ) {
        add_filter( 'acf/format_value/type=wysiwyg', $w, 20 );
        add_filter( 'acf/format_value/type=textarea', $w, 20 );
    }
    if ( in_array( 'metabox', $on, true ) ) {
        add_filter( 'rwmb_the_value', $w, 20 );
    }
    if ( in_array( 'pods', $on, true ) ) {
        add_filter( 'pods_field_display_value', $w, 20 );
    }
    if ( in_array( 'toolset', $on, true ) ) {
        add_filter( 'types_field_value', $w, 20 );
    }
    if ( in_array( 'jetengine', $on, true ) ) {
        add_filter( 'jet-engine/listings/dynamic-field/field-value', $w, 20 );
    }
}, 20 );
/** Neutralise spreadsheet formula injection in exported CSV cells. */
function linkforge_csv_safe(  $v  ) {
    $v = (string) $v;
    return ( $v !== '' && strpbrk( $v[0], "=+-@\t\r" ) !== false ? "'" . $v : $v );
}

register_deactivation_hook( __FILE__, function () {
    wp_clear_scheduled_hook( 'linkforge_expire' );
    wp_clear_scheduled_hook( 'linkforge_prune' );
} );