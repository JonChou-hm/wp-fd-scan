<?php
/**
 * Tam Rank™ Internal Link Graph — orphan page detection (F14)
 *
 * Builds a site-wide inbound-internal-link map over the audit post types and
 * flags orphan pages (0 inbound internal links) and weak pages (< WEAK_THRESHOLD).
 * FREE tier: detection only. The AI fix (link suggestions) is the PRO
 * NIELS-01 feature and lives outside this class.
 *
 * Scope: links are read from post_content (Gutenberg/classic store plain
 * <a href> markup there) plus the items of every registered nav menu — a page
 * a menu points at is reachable and linked, so calling it an orphan was a
 * false positive.
 *
 * Since 1.3.13 (scan_version 4) a page that builds its content outside
 * post_content (page builder, template) contributes the links of its stored
 * rendered copy (tamrank_read_stored_rendered_source()), so a page linked only from
 * page-builder content is no longer an orphan. The scan never fetches a page
 * itself: a builder page without a usable copy is counted in
 * rendered_coverage instead. Links in the header, footer, sidebar and widgets
 * of those copies, in active widgets and in a block theme's template parts are
 * "sitewide": they do not count as inbound links, but they move a page from
 * kind "unlinked" to "navigation_only" (lower urgency) in link_profiles.
 *
 * The stored copies carry only the content area, so on a classic theme the
 * scan reads the site's header and footer once from the front page (one
 * request per scan, never one per page; the last read stands in when it
 * fails). On a block theme only the template parts and navigation menus the
 * theme's templates actually use count, not every one in the database.
 *
 * @package TamRank
 * @since 1.3.7
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TamRank_Link_Graph {

    /**
     * Option holding the latest scan snapshot (autoload=no; ~100KB on large sites).
     */
    const OPTION_KEY = 'tam_rank_link_graph';

    /**
     * Post IDs the user chose to keep out of the orphan list (autoload=no).
     *
     * Deliberately NOT tam_rank_audit_excluded_posts: excluding a page from the
     * whole audit is far too blunt for "I know /privacy/ has no contextual
     * links" — that page still deserves its meta and content score.
     */
    const IGNORED_OPTION_KEY = 'tam_rank_link_graph_ignored';

    /**
     * Recurring cron hook (weekly). Cleared on deactivation + uninstall.
     */
    const CRON_HOOK = 'tamrank_link_graph_scan';

    /**
     * Transient lock against overlapping runs (cron + "Scan now" racing).
     */
    const LOCK_TRANSIENT = 'tam_rank_link_graph_lock';

    /**
     * Pages with fewer inbound links than this are "weak"; 0 inbound = orphan.
     */
    const WEAK_THRESHOLD = 2;

    /**
     * Posts fetched per query while enumerating (memory bound, not a result cap).
     */
    const BATCH_SIZE = 200;

    /**
     * What url_to_postid() left in the object cache is let go of after this
     * many lookups (forget_lookups()).
     */
    const LOOKUP_FORGET_EVERY = 200;

    /**
     * The cap on scanned posts before 1.3.14. A scan now reads every published
     * post and never sets truncated; the audit page still reads this for a
     * snapshot an older version left that was capped.
     */
    const MAX_POSTS = 5000;

    /**
     * Builder pages without a usable rendered copy, waiting for the backfill:
     * { ids: int[], tried: { id: time } }.
     */
    const BACKFILL_OPTION_KEY = 'tam_rank_link_graph_backfill';

    /**
     * Copies the backfill fetches per cron run, and its time budget (seconds).
     */
    const BACKFILL_MAX     = 10;
    const BACKFILL_SECONDS = 20;

    /**
     * A page whose fetch did not give a usable copy is not queued again for
     * this long.
     */
    const BACKFILL_RETRY_AFTER = 604800; // a week

    /**
     * Column key for the posts-list link counter.
     */
    const COLUMN_KEY = 'tam_rank_links';

    /**
     * Option holding the header/footer links last read from the front page
     * (autoload=no): { at: Unix time, hrefs: normalized internal hrefs }.
     */
    const CHROME_OPTION_KEY = 'tam_rank_link_graph_chrome';

    /**
     * Snapshot memo for the posts-list column: read once per request, never
     * once per row (a per-row read would be an N+1 on every list load).
     *
     * @var array|null
     */
    private $column_snapshot = null;

    /**
     * Whether $column_snapshot has been resolved (null is a valid value).
     *
     * @var bool
     */
    private $column_snapshot_loaded = false;

    /**
     * Exact redirects for the running scan (get_redirect_map()); null = not read.
     *
     * @var array|null
     */
    private $redirect_map = null;

    /**
     * Taxonomies of the scanned post types, for forget_batch(); null = not read.
     *
     * @var string[]|null
     */
    private $batch_taxonomies = null;

    /**
     * url_to_postid() lookups in this request, for forget_lookups().
     *
     * @var int
     */
    private $lookups = 0;

    /**
     * Posts and terms the lookups since the last forget_lookups() read, as
     * ID => true, for forget_lookups().
     *
     * @var array { posts: array<int,true>, terms: array<int,true> }
     */
    private $lookup_read = array(
        'posts' => array(),
        'terms' => array(),
    );

    /**
     * Constructor: cron + AJAX wiring, self-healing weekly schedule
     * (same pattern as TamRank_Redirect_Suggestions).
     */
    public function __construct() {
        add_action( self::CRON_HOOK, array( $this, 'run_cron' ) );
        add_action( 'wp_ajax_tam_rank_link_graph_scan', array( $this, 'ajax_run_scan' ) );
        add_action( 'wp_ajax_tam_rank_link_graph_ignore', array( $this, 'ajax_toggle_ignore' ) );
        add_action( 'load-edit.php', array( $this, 'register_list_columns' ) );

        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time(), 'weekly', self::CRON_HOOK );
        }
    }

    /* ---------------------------------------------------------------------
     * Posts-list "Links" column
     * ------------------------------------------------------------------- */

    /**
     * Register the column on the audit post types only. Runs on the posts-list
     * screen, so nothing is hooked on any other admin page.
     */
    public function register_list_columns() {
        $screen = get_current_screen();
        if ( ! $screen || empty( $screen->post_type ) ) {
            return;
        }

        $slugs = class_exists( 'TamRank_Content_Type_Config' )
            ? TamRank_Content_Type_Config::get_enabled_audit_slugs()
            : array( 'post', 'page' );
        if ( ! in_array( $screen->post_type, $slugs, true ) ) {
            return;
        }

        add_filter( "manage_{$screen->post_type}_posts_columns", array( $this, 'add_list_column' ) );
        add_action( "manage_{$screen->post_type}_posts_custom_column", array( $this, 'render_list_column' ), 10, 2 );
    }

    /**
     * Add "Links" just before the Date column (appended when there is none).
     *
     * @param array $columns Column key => label.
     * @return array
     */
    public function add_list_column( $columns ) {
        $label = tamrank__( 'links_column', 'Links' );
        if ( ! isset( $columns['date'] ) ) {
            $columns[ self::COLUMN_KEY ] = $label;
            return $columns;
        }

        $reordered = array();
        foreach ( $columns as $key => $value ) {
            if ( 'date' === $key ) {
                $reordered[ self::COLUMN_KEY ] = $label;
            }
            $reordered[ $key ] = $value;
        }
        return $reordered;
    }

    /**
     * Render one cell straight from the snapshot — no scanning, no query.
     * A post outside the last snapshot (never scanned, added since, or an
     * audit exclusion) gets a dash rather than a misleading zero.
     *
     * @param string $column  Column key being rendered.
     * @param int    $post_id Post ID for this row.
     */
    public function render_list_column( $column, $post_id ) {
        if ( self::COLUMN_KEY !== $column ) {
            return;
        }

        $snapshot = $this->get_column_snapshot();
        $post_id  = (int) $post_id;
        $inbound  = ( $snapshot && isset( $snapshot['inbound_counts'][ $post_id ] ) ) ? (int) $snapshot['inbound_counts'][ $post_id ] : null;
        $outbound = ( $snapshot && isset( $snapshot['outbound_counts'][ $post_id ] ) ) ? (int) $snapshot['outbound_counts'][ $post_id ] : null;

        if ( null === $inbound || null === $outbound ) {
            printf(
                '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">%s</span>',
                esc_html( tamrank__( 'links_column_no_data', 'Not scanned yet' ) )
            );
            return;
        }

        printf(
            '<span class="tr-link-counter" title="%1$s">&darr; %2$s / &uarr; %3$s</span>',
            esc_attr(
                sprintf(
                    /* translators: 1: incoming internal links, 2: outgoing internal links */
                    tamrank__( 'links_column_hint', '%1$d incoming, %2$d outgoing internal links' ),
                    $inbound,
                    $outbound
                )
            ),
            esc_html( number_format_i18n( $inbound ) ),
            esc_html( number_format_i18n( $outbound ) )
        );
    }

    /**
     * Snapshot for the column, resolved at most once per request.
     *
     * @return array|null
     */
    private function get_column_snapshot() {
        if ( ! $this->column_snapshot_loaded ) {
            $this->column_snapshot        = self::get_snapshot();
            $this->column_snapshot_loaded = true;
        }
        return $this->column_snapshot;
    }

    /* ---------------------------------------------------------------------
     * Read API (static: dashboard / score provider read without an instance)
     * ------------------------------------------------------------------- */

    /**
     * Latest scan snapshot, or null when never scanned.
     *
     * Shape: { generated_at, total_posts, orphans[], weak[],
     *          inbound_counts{id:n}, outbound_counts{id:n}, scan_version,
     *          truncated, link_profiles{id:profile}, rendered_coverage }
     *
     * link_profiles and rendered_coverage exist from scan_version 4 on; see
     * get_link_profile() for the profile shape.
     *
     * @return array|null
     */
    public static function get_snapshot() {
        $data = get_option( self::OPTION_KEY );
        if ( ! is_array( $data ) || empty( $data['generated_at'] ) ) {
            return null;
        }
        return $data;
    }

    /**
     * Post IDs with 0 inbound internal links, minus the ones the user ignored.
     *
     * Callers that need the unfiltered list (the audit table, which renders the
     * ignored rows hidden so they can be restored) read the snapshot directly.
     *
     * @return int[]
     */
    public static function get_orphans() {
        $data = self::get_snapshot();
        $ids  = ( $data && isset( $data['orphans'] ) && is_array( $data['orphans'] ) ) ? $data['orphans'] : array();
        return self::strip_ignored( $ids );
    }

    /**
     * Post IDs with 1..WEAK_THRESHOLD-1 inbound internal links, minus ignored.
     *
     * @return int[]
     */
    public static function get_weak() {
        $data = self::get_snapshot();
        $ids  = ( $data && isset( $data['weak'] ) && is_array( $data['weak'] ) ) ? $data['weak'] : array();
        return self::strip_ignored( $ids );
    }

    /**
     * Why one listed page (orphan or weak) is on the list, or null when it is
     * not listed or the snapshot predates scan_version 4.
     *
     * Shape: { kind: unlinked|uncertain|navigation_only|weak, urgency: high|low|medium,
     *          sources: { content:n, rendered:n, menu:n, sitewide:bool } }
     * content = pages linking from their saved text, rendered = pages linking
     * only from their stored rendered copy, menu = nav menus, sitewide =
     * header/footer/sidebar/widget/template links (not counted as inbound).
     *
     * @param int $post_id Post ID.
     * @return array|null
     */
    public static function get_link_profile( $post_id ) {
        $data    = self::get_snapshot();
        $post_id = (int) $post_id;
        if ( ! $data || ! isset( $data['link_profiles'][ $post_id ] ) || ! is_array( $data['link_profiles'][ $post_id ] ) ) {
            return null;
        }
        return $data['link_profiles'][ $post_id ];
    }

    /**
     * Orphans the dashboard task counts: get_orphans() minus the uncertain
     * ones (unread builder pages may link there).
     *
     * @return int[]
     */
    public static function get_certain_orphans() {
        // One read of the snapshot: get_option() unserializes the whole graph
        // on every call, so a lookup per orphan cost one full unpack each.
        $data     = self::get_snapshot();
        $orphans  = ( $data && isset( $data['orphans'] ) && is_array( $data['orphans'] ) ) ? self::strip_ignored( $data['orphans'] ) : array();
        $profiles = ( $data && isset( $data['link_profiles'] ) && is_array( $data['link_profiles'] ) ) ? $data['link_profiles'] : array();
        $ids      = array();
        foreach ( $orphans as $id ) {
            $profile = isset( $profiles[ (int) $id ] ) ? $profiles[ (int) $id ] : null;
            if ( ! is_array( $profile ) || 'uncertain' !== ( $profile['kind'] ?? '' ) ) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    /**
     * Plain-language reason a listed page is on the list, for the audit table
     * and the dashboard task rows.
     *
     * @param array|null $profile get_link_profile() result.
     * @return string
     */
    public static function describe_profile( $profile ) {
        $kind = is_array( $profile ) && isset( $profile['kind'] ) ? $profile['kind'] : '';
        switch ( $kind ) {
            case 'unlinked':
                return tamrank__( 'orphans_reason_unlinked', 'No page links here: not from its text, not from a menu, footer or sidebar.' );
            case 'navigation_only':
                return tamrank__( 'orphans_reason_navigation', 'Only reachable via the menu, footer or sidebar. No other page links here from its text.' );
            case 'weak':
                return tamrank__( 'orphans_reason_weak', 'Only one other page links here.' );
            case 'uncertain':
                $unread = isset( $profile['unread'] ) ? (int) $profile['unread'] : 0;
                return sprintf(
                    1 === $unread
                        ? tamrank__( 'orphans_reason_uncertain_one', 'Possibly linked from %d page that has not been read yet.' )
                        : tamrank__( 'orphans_reason_uncertain', 'Possibly linked from %d pages that have not been read yet.' ),
                    $unread
                );
        }
        return tamrank__( 'orphans_reason_rescan', 'Scan again to see why this page is listed.' );
    }

    /**
     * Post IDs the user parked out of the orphan list.
     *
     * Stored separately from the scan snapshot, so a rescan never loses them
     * and ignoring never needs one.
     *
     * @return int[]
     */
    public static function get_ignored() {
        $ids = get_option( self::IGNORED_OPTION_KEY, array() );
        if ( ! is_array( $ids ) ) {
            return array();
        }
        return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
    }

    /**
     * Drop ignored IDs from a list of flagged posts.
     *
     * @param int[] $ids Flagged post IDs.
     * @return int[]
     */
    private static function strip_ignored( $ids ) {
        $ignored = self::get_ignored();
        if ( empty( $ignored ) || empty( $ids ) ) {
            return $ids;
        }
        return array_values( array_diff( $ids, $ignored ) );
    }

    /**
     * Inbound count for one post, or null when the post was not in the scan.
     *
     * @param int $post_id Post ID.
     * @return int|null
     */
    public static function get_inbound_count( $post_id ) {
        $data = self::get_snapshot();
        if ( ! $data || ! isset( $data['inbound_counts'] ) || ! is_array( $data['inbound_counts'] ) ) {
            return null;
        }
        $post_id = (int) $post_id;
        return isset( $data['inbound_counts'][ $post_id ] ) ? (int) $data['inbound_counts'][ $post_id ] : null;
    }

    /**
     * Outbound count for one post, or null when the post was not in the scan.
     *
     * Counts unique internal link targets in the post's own content — the same
     * deduped href set the graph resolves from, so three links to one page
     * count once. For a page that builds its content outside post_content this
     * includes the content links of its stored rendered copy (scan_version 4).
     * External, menu and sitewide links are not included.
     *
     * @param int $post_id Post ID.
     * @return int|null
     */
    public static function get_outbound_count( $post_id ) {
        $data = self::get_snapshot();
        if ( ! $data || ! isset( $data['outbound_counts'] ) || ! is_array( $data['outbound_counts'] ) ) {
            return null;
        }
        $post_id = (int) $post_id;
        return isset( $data['outbound_counts'][ $post_id ] ) ? (int) $data['outbound_counts'][ $post_id ] : null;
    }

    /* ---------------------------------------------------------------------
     * Scan
     * ------------------------------------------------------------------- */

    /**
     * Run a full scan and persist the snapshot.
     *
     * @return array|false Snapshot on success, false when another run holds the lock.
     */
    public function run_scan() {
        // A fatal (memory or time limit) skips the finally below, and neither a
        // shutdown function nor the shutdown action runs after WordPress' fatal
        // handler has died. The transient then stood for its full 10 minutes and
        // every scan in between got "already running". A database lock goes with
        // the connection of the run that held it, so where there is one, it
        // decides and a transient without it is a leftover. Without one (a
        // database that has no GET_LOCK) the transient decides, as before.
        $db_lock = $this->take_lock();
        if ( false === $db_lock ) {
            return false;
        }

        try {
            $snapshot = $this->build_graph();
            update_option( self::OPTION_KEY, $snapshot, false );
        } finally {
            $this->release_lock( $db_lock );
        }

        return $snapshot;
    }

    /**
     * Take the scan lock: the database lock where there is one, else the
     * transient (see run_scan()).
     *
     * @return string|null|false The database answer to pass to release_lock(), false when taken.
     */
    private function take_lock() {
        $db_lock = self::db_lock( false );
        if ( '0' === $db_lock ) {
            return false;
        }
        if ( '1' !== $db_lock && get_transient( self::LOCK_TRANSIENT ) ) {
            return false;
        }
        set_transient( self::LOCK_TRANSIENT, 1, 10 * 60 );
        return $db_lock;
    }

    /**
     * Release what take_lock() took.
     *
     * @param string|null $db_lock take_lock() result.
     */
    private function release_lock( $db_lock ) {
        delete_transient( self::LOCK_TRANSIENT );
        if ( '1' === $db_lock ) {
            self::db_lock( true );
        }
    }

    /**
     * Name of the scan's database lock, one per site (database and prefix).
     *
     * @return string
     */
    public static function db_lock_name() {
        global $wpdb;
        return 'tr_link_graph_' . substr( hash( 'sha256', ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . ':' . $wpdb->prefix ), 0, 40 );
    }

    /**
     * Take (GET_LOCK, no wait) or release the scan's database lock.
     *
     * @param bool $release True to release, false to take.
     * @return string|null '1' or '0' as the database answers, null when there is no lock to take.
     */
    private static function db_lock( $release ) {
        global $wpdb;
        if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
            return null;
        }
        $suppress = $wpdb->suppress_errors( true );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock call, not a data read
        $got = $release
            ? $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::db_lock_name() ) )
            : $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', self::db_lock_name() ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->suppress_errors( $suppress );
        return null === $got ? null : (string) $got;
    }

    /**
     * AJAX: on-demand scan from the audit page. Order: nonce → cap → work.
     */
    public function ajax_run_scan() {
        check_ajax_referer( 'tam_rank_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
        }

        $result = $this->run_scan();
        if ( false === $result ) {
            wp_send_json_error(
                array( 'message' => tamrank__( 'orphans_scan_locked', 'A scan is already running.' ) ),
                409
            );
        }

        wp_send_json_success(
            array(
                'orphans'   => count( $result['orphans'] ),
                'weak'      => count( $result['weak'] ),
                'total'     => (int) $result['total_posts'],
                'truncated' => ! empty( $result['truncated'] ),
            )
        );
    }

    /**
     * AJAX: park one page out of the orphan list, or put it back.
     *
     * Same gate as ajax_run_scan() and the audit exclusion handler: nonce
     * first, capability second, work third. Touches only
     * IGNORED_OPTION_KEY — the page keeps its place in every other part of
     * the audit, which is the whole reason this is not an audit exclusion.
     */
    public function ajax_toggle_ignore() {
        check_ajax_referer( 'tam_rank_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
        }

        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
        if ( $post_id < 1 || null === get_post( $post_id ) ) {
            wp_send_json_error(
                array( 'message' => tamrank__( 'orphans_ignore_failed', 'Could not save that. Try again.' ) ),
                400
            );
        }

        $ignore  = isset( $_POST['ignore'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['ignore'] ) );
        $ignored = self::get_ignored();

        if ( $ignore ) {
            $ignored[] = $post_id;
            $ignored   = array_values( array_unique( $ignored ) );
        } else {
            $ignored = array_values( array_diff( $ignored, array( $post_id ) ) );
        }

        update_option( self::IGNORED_OPTION_KEY, $ignored, false );

        wp_send_json_success(
            array(
                'post_id' => $post_id,
                'ignored' => $ignore,
                'total'   => count( $ignored ),
            )
        );
    }

    /**
     * Build the inbound-link snapshot.
     *
     * Two passes: (1) enumerate all published audit posts batched, collecting
     * each post's normalized permalink + its outbound internal hrefs;
     * (2) resolve hrefs to target post IDs against the completed permalink map
     * (O(1), no DB) with url_to_postid() as memoized fallback, and count unique
     * source posts per target. Two passes are required: pass 1 must finish
     * before links to later-enumerated posts can resolve.
     *
     * @return array Snapshot.
     */
    private function build_graph() {
        $this->redirect_map = null;
        $slugs = class_exists( 'TamRank_Content_Type_Config' )
            ? TamRank_Content_Type_Config::get_enabled_audit_slugs()
            : array();
        if ( empty( $slugs ) ) {
            $slugs = array( 'post', 'page' );
        }

        $site_host = $this->normalize_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

        // Memory (1.3.14): every published post is read, in batches, and only
        // what the graph needs stays. A post's content is let go after its
        // batch: the posts are not put in the object cache, and the term and
        // meta caches its permalink and copy filled are dropped per batch. A
        // link is kept as the number of its address in $href_index, so an
        // address linked from a thousand pages is stored once. Before 1.3.14
        // the content of every read post stayed in the object cache, and the
        // scan stopped at MAX_POSTS: links to the posts after it found no
        // target.
        $all_ids        = array();
        $permalink_map  = array(); // normalized URL => post ID
        $href_index     = array(); // normalized href => its number
        $out_saved      = array(); // source ID => packed numbers of the hrefs in post_content
        $out_rendered   = array(); // source ID => packed numbers of the hrefs only in its rendered copy
        $sitewide_hrefs = array(); // normalized href => true, header/footer/sidebar links of stored copies
        $coverage       = array( 'needed' => 0, 'read' => 0 );
        $unread_ids     = array(); // builder pages without a usable copy
        $truncated      = false;
        $offset         = 0;
        $elementor      = $this->get_elementor_ids();

        do {
            $posts = get_posts(
                array(
                    'post_type'              => $slugs,
                    'post_status'            => 'publish',
                    'posts_per_page'         => self::BATCH_SIZE,
                    'offset'                 => $offset,
                    'orderby'                => 'ID',
                    'order'                  => 'ASC',
                    'cache_results'          => false,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                )
            );

            foreach ( $posts as $post ) {
                $id             = (int) $post->ID;
                $all_ids[]      = $id;
                $permalink_key  = $this->normalize_url( get_permalink( $post ), $site_host );
                if ( '' !== $permalink_key ) {
                    $permalink_map[ $permalink_key ] = $id;
                }
                $saved = array();
                foreach ( $this->extract_internal_hrefs( $post->post_content, $site_host ) as $href ) {
                    if ( ! isset( $href_index[ $href ] ) ) {
                        $href_index[ $href ] = count( $href_index );
                    }
                    $saved[ $href_index[ $href ] ] = true;
                }
                $rendered = array();

                // A page that builds its content outside post_content links
                // from its rendered copy. Never fetched here: no usable copy
                // means the page is counted as not read, and the backfill
                // after the scan fetches it.
                if ( $this->content_lives_outside_post_content( $post, $elementor ) ) {
                    $coverage['needed']++;
                    $copy = $this->read_rendered_copy( $post );
                    if ( '' !== $copy ) {
                        $coverage['read']++;
                        $split = $this->split_rendered_links( $copy, $site_host );
                        foreach ( $split['content'] as $href ) {
                            if ( ! isset( $href_index[ $href ] ) ) {
                                $href_index[ $href ] = count( $href_index );
                            }
                            if ( ! isset( $saved[ $href_index[ $href ] ] ) ) {
                                $rendered[ $href_index[ $href ] ] = true;
                            }
                        }
                        foreach ( $split['sitewide'] as $href ) {
                            $sitewide_hrefs[ $href ] = true;
                        }
                    } else {
                        $unread_ids[] = $id;
                    }
                    unset( $copy, $split );
                }
                $out_saved[ $id ] = $saved ? pack( 'N*', ...array_keys( $saved ) ) : '';
                if ( $rendered ) {
                    $out_rendered[ $id ] = pack( 'N*', ...array_keys( $rendered ) );
                }
            }

            $this->forget_batch( $posts, $slugs );
            $offset += self::BATCH_SIZE;
            $count   = count( $posts );
            unset( $posts );
        } while ( self::BATCH_SIZE === $count );

        // Every address resolves once, to a post ID or 0.
        $resolve_cache = array();
        $href_target   = array();
        foreach ( $href_index as $href => $number ) {
            $href_target[ $number ] = (int) $this->resolve_target( $href, $site_host, $permalink_map, $resolve_cache );
        }
        unset( $href_index );
        $this->forget_lookups();

        // Pass 2: count unique inbound sources per target, split by where the
        // link sits (saved text or rendered copy).
        $inbound       = array_fill_keys( $all_ids, 0 );
        $from_saved    = array_fill_keys( $all_ids, 0 );
        $from_rendered = array_fill_keys( $all_ids, 0 );
        $outbound      = array(); // source ID => number of unique internal hrefs

        foreach ( $out_saved as $source_id => $packed ) {
            $saved_numbers    = '' === $packed ? array() : unpack( 'N*', $packed );
            $rendered_numbers = isset( $out_rendered[ $source_id ] ) ? unpack( 'N*', $out_rendered[ $source_id ] ) : array();
            $outbound[ $source_id ] = count( $saved_numbers ) + count( $rendered_numbers );
            $targets = array(); // target ID => true when a saved link points there
            foreach ( array( true => $saved_numbers, false => $rendered_numbers ) as $is_saved => $numbers ) {
                foreach ( $numbers as $number ) {
                    $target_id = $href_target[ $number ];
                    // Only audit-type targets count; a self-link is not an inbound link.
                    if ( $target_id && $target_id !== $source_id && isset( $inbound[ $target_id ] ) ) {
                        $targets[ $target_id ] = ! empty( $targets[ $target_id ] ) || (bool) $is_saved;
                    }
                }
            }
            foreach ( $targets as $target_id => $saved ) {
                $inbound[ $target_id ]++;
                if ( $saved ) {
                    $from_saved[ $target_id ]++;
                } else {
                    $from_rendered[ $target_id ]++;
                }
            }
        }

        // Nav menus are link sources too. Each menu counts once per target it
        // points at (a page in both the header and the footer menu gets two),
        // the same unique-source-per-target rule the content pass uses. Posts
        // outside the candidate set are skipped by the isset() guard.
        $menu_inbound = $this->collect_menu_inbound( $site_host, $permalink_map, $resolve_cache );
        foreach ( $menu_inbound as $target_id => $menu_hits ) {
            if ( isset( $inbound[ $target_id ] ) ) {
                $inbound[ $target_id ] += $menu_hits;
            }
        }

        // The copies above hold only the content area: on a classic theme the
        // header and footer come from one read of the front page.
        $site_chrome = 'template_parts';
        if ( ! ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ) {
            foreach ( $this->read_site_chrome_links( $site_host, $site_chrome ) as $href ) {
                $sitewide_hrefs[ $href ] = true;
            }
        }

        $sitewide = $this->collect_sitewide_targets( array_keys( $sitewide_hrefs ), $site_host, $permalink_map, $resolve_cache );

        // Candidates = scanned posts minus pages that are never an orphan
        // problem (front page, posts page) minus audit exclusions. Excluded
        // posts still COUNT as link sources above — they only stop being
        // flagged themselves.
        $excluded = $this->get_excluded_candidate_ids( $slugs );

        $orphans         = array();
        $weak            = array();
        $inbound_counts  = array();
        $outbound_counts = array();
        $profiles        = array();
        $total           = 0;
        $unread          = max( 0, $coverage['needed'] - $coverage['read'] );

        foreach ( $inbound as $id => $count ) {
            if ( isset( $excluded[ $id ] ) ) {
                continue;
            }
            $total++;
            $inbound_counts[ $id ]  = $count;
            $outbound_counts[ $id ] = isset( $outbound[ $id ] ) ? $outbound[ $id ] : 0;
            if ( 0 === $count ) {
                $orphans[] = $id;
            } elseif ( $count < self::WEAK_THRESHOLD ) {
                $weak[] = $id;
            } else {
                continue;
            }

            $menus     = isset( $menu_inbound[ $id ] ) ? (int) $menu_inbound[ $id ] : 0;
            $is_global = isset( $sitewide[ $id ] );
            if ( $from_saved[ $id ] + $from_rendered[ $id ] > 0 ) {
                $kind    = 'weak';
                $urgency = 'medium';
            } elseif ( $menus > 0 || $is_global ) {
                $kind    = 'navigation_only';
                $urgency = 'low';
            } elseif ( $unread > 0 ) {
                // Builder pages without a usable copy (none fetched yet, or
                // invalidated by a theme switch or update) were not read, so
                // one of them may link here. Not a certain orphan: low
                // urgency, and the dashboard task leaves it out.
                $kind    = 'uncertain';
                $urgency = 'low';
            } else {
                $kind    = 'unlinked';
                $urgency = 'high';
            }
            $profiles[ $id ] = array(
                'kind'    => $kind,
                'urgency' => $urgency,
                'sources' => array(
                    'content'  => $from_saved[ $id ],
                    'rendered' => $from_rendered[ $id ],
                    'menu'     => $menus,
                    'sitewide' => $is_global,
                ),
            );
            if ( 'uncertain' === $kind ) {
                $profiles[ $id ]['unread'] = $unread;
            }
        }

        $this->queue_backfill( $unread_ids );

        return array(
            'generated_at'      => time(),
            'total_posts'       => $total,
            'orphans'           => $orphans,
            'weak'              => $weak,
            'inbound_counts'    => $inbound_counts,
            'outbound_counts'   => $outbound_counts,
            'scan_version'      => 4,
            'truncated'         => $truncated,
            'link_profiles'     => $profiles,
            'rendered_coverage' => $coverage,
            'site_chrome'       => $site_chrome,
        );
    }

    /**
     * The header/footer links of a classic theme, read from the front page.
     *
     * Stored copies are cut down to the content area before they are saved,
     * so links a theme prints in its footer (privacy, terms, contact) are not
     * in them. Header and footer are the same on every page, so one fetch of
     * the front page per scan is enough. It respects the self-fetch backoff;
     * when it fails or is backed off, the last read is used if no theme
     * switch or theme/plugin update came after it and it is under 7 days old.
     *
     * @param string $site_host Normalized site host.
     * @param string $status    Set to fetched, stored or unread (by ref).
     * @return string[] Normalized hrefs inside the site chrome.
     */
    private function read_site_chrome_links( $site_host, &$status ) {
        $status = 'unread';
        $blocked = function_exists( 'tamrank_rendered_source_fetch_blocked' ) && tamrank_rendered_source_fetch_blocked( 0 );

        if ( ! $blocked && function_exists( 'tam_rank_self_fetch' ) ) {
            $response = tam_rank_self_fetch( add_query_arg( 'tamrank_skip_schema', '1', home_url( '/' ) ), array( 'timeout' => 15 ) );
            // A 200 login screen (private-site plugin, redirect followed) is not the home page (1.3.17).
            if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response )
                && ! ( function_exists( 'tam_rank_is_login_screen' ) && tam_rank_is_login_screen( (string) wp_remote_retrieve_body( $response ) ) ) ) {
                $split = $this->split_rendered_links( (string) wp_remote_retrieve_body( $response ), $site_host );
                update_option( self::CHROME_OPTION_KEY, array( 'at' => time(), 'hrefs' => $split['sitewide'] ), false );
                $status = 'fetched';
                return $split['sitewide'];
            }
            if ( function_exists( 'tamrank_mark_rendered_source_fetch_failed' ) ) {
                tamrank_mark_rendered_source_fetch_failed( 0 );
            }
        }

        $stored = get_option( self::CHROME_OPTION_KEY, array() );
        $at     = is_array( $stored ) && isset( $stored['at'] ) ? (int) $stored['at'] : 0;
        $since  = defined( 'TAMRANK_RENDERED_SOURCE_SINCE_OPTION' ) ? (int) get_option( TAMRANK_RENDERED_SOURCE_SINCE_OPTION, 0 ) : 0;
        if ( $at > 0 && $at >= $since && $at >= time() - 7 * DAY_IN_SECONDS && isset( $stored['hrefs'] ) && is_array( $stored['hrefs'] ) ) {
            $status = 'stored';
            return $stored['hrefs'];
        }
        return array();
    }

    /**
     * IDs of the published Elementor pages (_elementor_edit_mode = builder),
     * read once per scan.
     *
     * @return array<int,true>
     */
    private function get_elementor_ids() {
        global $wpdb;
        if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
            return array();
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed postmeta read per admin-started or cron scan.
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", '_elementor_edit_mode', 'builder' ) );
        return array_fill_keys( array_map( 'intval', (array) $ids ), true );
    }

    /**
     * Let go of what one batch put in the object cache: the meta a copy read
     * left, and the term relationships its permalinks loaded.
     *
     * @param WP_Post[] $posts Batch.
     * @param string[]  $slugs Scanned post types.
     */
    private function forget_batch( $posts, $slugs ) {
        if ( empty( $posts ) || ! function_exists( 'wp_cache_delete' ) ) {
            return;
        }
        if ( null === $this->batch_taxonomies ) {
            $this->batch_taxonomies = function_exists( 'get_object_taxonomies' ) ? (array) get_object_taxonomies( $slugs ) : array();
        }
        foreach ( $posts as $post ) {
            $id = (int) $post->ID;
            wp_cache_delete( $id, 'posts' );
            wp_cache_delete( $id, 'post_meta' );
            foreach ( $this->batch_taxonomies as $taxonomy ) {
                wp_cache_delete( $id, $taxonomy . '_relationships' );
            }
        }
    }

    /**
     * After a scan: put the builder pages without a usable copy in the
     * backfill queue, minus those tried within BACKFILL_RETRY_AFTER, and plan
     * the backfill. The scan itself never fetches a page; the backfill runs
     * from cron, a few pages per run, and scans again when the queue is empty.
     *
     * @param int[] $unread_ids Builder pages without a usable copy.
     */
    private function queue_backfill( $unread_ids ) {
        $queue = $this->get_backfill();
        if ( empty( $unread_ids ) && empty( $queue['ids'] ) && empty( $queue['tried'] ) ) {
            return;
        }
        $now = time();
        foreach ( $queue['tried'] as $id => $at ) {
            if ( (int) $at < $now - self::BACKFILL_RETRY_AFTER ) {
                unset( $queue['tried'][ $id ] );
            }
        }
        $queue['ids'] = array();
        foreach ( $unread_ids as $id ) {
            if ( ! isset( $queue['tried'][ (int) $id ] ) ) {
                $queue['ids'][] = (int) $id;
            }
        }
        update_option( self::BACKFILL_OPTION_KEY, $queue, false );
        if ( $queue['ids'] ) {
            $this->plan_backfill( 60 );
        }
    }

    /**
     * The backfill queue.
     *
     * @return array { ids: int[], tried: array<int,int> }
     */
    private function get_backfill() {
        $queue = get_option( self::BACKFILL_OPTION_KEY, array() );
        return array(
            'ids'   => is_array( $queue ) && isset( $queue['ids'] ) && is_array( $queue['ids'] ) ? array_map( 'intval', $queue['ids'] ) : array(),
            'tried' => is_array( $queue ) && isset( $queue['tried'] ) && is_array( $queue['tried'] ) ? $queue['tried'] : array(),
        );
    }

    /**
     * A run of the scan's own cron hook in $delay seconds, unless one comes
     * sooner. The same hook without arguments, so deactivating and
     * uninstalling clear it with the weekly scan.
     *
     * @param int $delay Seconds.
     */
    private function plan_backfill( $delay ) {
        $next = wp_next_scheduled( self::CRON_HOOK );
        if ( $next && $next <= time() + $delay ) {
            return;
        }
        wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
    }

    /**
     * Cron: the weekly scan, or, while the backfill queue holds pages, a
     * backfill run. The scan runs when the queue is empty.
     */
    public function run_cron() {
        $queue = $this->get_backfill();
        if ( ! empty( $queue['ids'] ) ) {
            $left = $this->run_backfill();
            if ( 0 !== $left ) {
                $this->plan_backfill( 300 );
                return;
            }
        }
        $this->run_scan();
    }

    /**
     * One backfill run: fetch and store the rendered copy of the queued pages,
     * at most BACKFILL_MAX and within BACKFILL_SECONDS, under the scan lock.
     *
     * @return int Pages left in the queue, -1 when another run holds the lock.
     */
    public function run_backfill() {
        if ( ! class_exists( 'TAMRANK_Schema_Detector' ) ) {
            delete_option( self::BACKFILL_OPTION_KEY );
            return 0;
        }
        $db_lock = $this->take_lock();
        if ( false === $db_lock ) {
            return -1;
        }
        try {
            $queue    = $this->get_backfill();
            $detector = new TAMRANK_Schema_Detector();
            $begin    = microtime( true );
            $done     = 0;
            $longest  = 0.0;
            while ( $queue['ids'] && $done < self::BACKFILL_MAX ) {
                $elapsed = microtime( true ) - $begin;
                if ( $elapsed >= self::BACKFILL_SECONDS || ( $done > 0 && $elapsed + $longest > self::BACKFILL_SECONDS ) ) {
                    break;
                }
                $id                    = (int) array_shift( $queue['ids'] );
                $queue['tried'][ $id ] = time();
                $post                  = get_post( $id );
                if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== $this->read_rendered_copy( $post ) ) {
                    continue;
                }
                $start = microtime( true );
                $detector->ververs_kopie( $post, true );
                $longest = max( $longest, microtime( true ) - $start );
                $done++;
            }
            update_option( self::BACKFILL_OPTION_KEY, $queue, false );
        } finally {
            $this->release_lock( $db_lock );
        }
        return count( $queue['ids'] );
    }

    /**
     * Does this post build its visible content outside post_content?
     *
     * Same test the schema detector uses before it stores a rendered copy:
     * page-builder shortcodes, an Elementor page, or fewer than 50 words of
     * saved text.
     *
     * @param WP_Post        $post      Post.
     * @param array<int,true> $elementor IDs of Elementor pages (get_elementor_ids()).
     * @return bool
     */
    private function content_lives_outside_post_content( $post, $elementor = array() ) {
        // Elementor keeps its content in _elementor_data; what it leaves in
        // post_content can be 50 words or more and still miss the links.
        if ( isset( $elementor[ (int) $post->ID ] ) ) {
            return true;
        }
        $content = (string) $post->post_content;
        if ( preg_match( '/\[(?:et_pb_|vc_|fusion_)/', $content ) ) {
            return true;
        }
        return str_word_count( wp_strip_all_tags( $content ) ) < 50;
    }

    /**
     * The stored rendered copy of a post, when it can be trusted for links.
     *
     * Usable when it was fetched after the post was last modified and after
     * the last theme switch or theme/plugin update. The schema's seven-day
     * maximum age does not apply: a copy newer than the post's own last edit
     * still holds the links that edit left. A copy without a fetch time
     * (stored before 1.3.13) is not used.
     *
     * The post's meta is dropped from the object cache afterwards, so a scan
     * of thousands of builder pages does not keep every copy in memory.
     *
     * @param WP_Post $post Post.
     * @return string Copy, or '' when there is none or it is too old.
     */
    private function read_rendered_copy( $post ) {
        if ( ! defined( 'TAMRANK_RENDERED_SOURCE_AT_META' ) || ! function_exists( 'tamrank_read_stored_rendered_source' ) ) {
            return '';
        }

        $id         = (int) $post->ID;
        $fetched_at = (int) get_post_meta( $id, TAMRANK_RENDERED_SOURCE_AT_META, true );
        $copy       = '';
        if ( $fetched_at > 0 ) {
            $modified = isset( $post->post_modified_gmt ) ? strtotime( $post->post_modified_gmt . ' UTC' ) : false;
            $since    = defined( 'TAMRANK_RENDERED_SOURCE_SINCE_OPTION' ) ? (int) get_option( TAMRANK_RENDERED_SOURCE_SINCE_OPTION, 0 ) : 0;
            if ( $fetched_at >= $since && ( false === $modified || $fetched_at >= $modified ) ) {
                $copy = (string) tamrank_read_stored_rendered_source( $id );
            }
        }
        wp_cache_delete( $id, 'post_meta' );

        return $copy;
    }

    /**
     * Split the internal links of a rendered copy into content links and
     * sitewide links (inside a header, footer, nav, sidebar or widget).
     *
     * @param string $html      Rendered copy.
     * @param string $site_host Normalized site host.
     * @return array{content: string[], sitewide: string[]} Normalized hrefs.
     */
    private function split_rendered_links( $html, $site_host ) {
        $out = array( 'content' => array(), 'sitewide' => array() );
        if ( '' === trim( (string) $html ) || ! class_exists( 'DOMDocument' ) ) {
            return $out;
        }

        $doc = new DOMDocument();
        if ( function_exists( 'tamrank_dom_load_html' ) ) {
            tamrank_dom_load_html( $doc, $html );
        } else {
            @$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- real-world HTML is never valid.
        }

        $content  = array();
        $sitewide = array();
        foreach ( $doc->getElementsByTagName( 'a' ) as $a ) {
            $normalized = $this->internal_href( $a->getAttribute( 'href' ), $site_host );
            if ( '' === $normalized ) {
                continue;
            }
            $in_chrome = false;
            for ( $node = $a->parentNode; $node instanceof DOMElement; $node = $node->parentNode ) {
                if ( $this->is_chrome_element( $node ) ) {
                    $in_chrome = true;
                    break;
                }
            }
            if ( $in_chrome ) {
                $sitewide[ $normalized ] = true;
            } else {
                $content[ $normalized ] = true;
            }
        }

        $out['content']  = array_keys( $content );
        $out['sitewide'] = array_keys( $sitewide );
        return $out;
    }

    /**
     * Is this element site chrome: header, footer, navigation, sidebar or a
     * widget? Decided on the tag, the ARIA landmark role and the class/id
     * tokens themes commonly use (Divi's main-header/main-footer/sidebar,
     * block and classic themes' site-header/site-footer/widget).
     *
     * @param DOMElement $el Element.
     * @return bool
     */
    private function is_chrome_element( $el ) {
        $tag = strtolower( $el->tagName );
        if ( in_array( $tag, array( 'header', 'footer', 'nav', 'aside' ), true ) ) {
            return true;
        }
        if ( in_array( strtolower( $el->getAttribute( 'role' ) ), array( 'banner', 'navigation', 'contentinfo', 'complementary' ), true ) ) {
            return true;
        }

        $tokens = preg_split( '/\s+/', strtolower( $el->getAttribute( 'class' ) . ' ' . $el->getAttribute( 'id' ) ), -1, PREG_SPLIT_NO_EMPTY );
        $chrome = array( 'site-header', 'site-footer', 'main-header', 'main-footer', 'top-header', 'header', 'footer', 'sidebar', 'secondary', 'widget', 'widget-area', 'widgets', 'menu', 'nav-menu', 'et-l--header', 'et-l--footer' );
        foreach ( $tokens as $token ) {
            if ( in_array( $token, $chrome, true ) || 0 === strpos( $token, 'widget_' ) || 0 === strpos( $token, 'widget-' ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Posts linked from somewhere sitewide: the header/footer/sidebar links
     * of stored copies, the active widgets and, on a block theme, its
     * template parts and navigation menus. Read from what is stored; nothing
     * is rendered or fetched.
     *
     * @param string[] $hrefs         Sitewide hrefs already found in copies.
     * @param string   $site_host     Normalized site host.
     * @param array    $permalink_map normalized URL => post ID.
     * @param array    $cache         Memo shared with the content pass (by ref).
     * @return array<int,true> Post ID => true.
     */
    private function collect_sitewide_targets( $hrefs, $site_host, $permalink_map, &$cache ) {
        $sources = array();

        // Active widgets: text, custom HTML and block widgets keep their links
        // in options. Widgets parked in wp_inactive_widgets are not shown.
        $sidebars = get_option( 'sidebars_widgets', array() );
        if ( is_array( $sidebars ) ) {
            $stores = array( 'text' => 'text', 'custom_html' => 'content', 'block' => 'content' );
            foreach ( $sidebars as $sidebar => $widget_ids ) {
                if ( 'wp_inactive_widgets' === $sidebar || ! is_array( $widget_ids ) ) {
                    continue;
                }
                foreach ( $widget_ids as $widget_id ) {
                    if ( ! preg_match( '/^(text|custom_html|block)-(\d+)$/', (string) $widget_id, $m ) ) {
                        continue;
                    }
                    $instances = get_option( 'widget_' . $m[1], array() );
                    $field     = $stores[ $m[1] ];
                    if ( isset( $instances[ (int) $m[2] ][ $field ] ) && is_string( $instances[ (int) $m[2] ][ $field ] ) ) {
                        $sources[] = $instances[ (int) $m[2] ][ $field ];
                    }
                }
            }
        }

        // A block theme prints its header and footer from template parts and
        // its menus from wp_navigation posts. A classic theme prints neither,
        // so they are left alone there.
        if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
            $sources = array_merge( $sources, $this->collect_block_theme_chrome() );
        }

        foreach ( $sources as $markup ) {
            $hrefs = array_merge( $hrefs, $this->extract_internal_hrefs( $markup, $site_host ) );
            // Navigation-link blocks keep their address in the block comment.
            if ( preg_match_all( '/"url"\s*:\s*"([^"]+)"/', $markup, $matches ) ) {
                foreach ( $matches[1] as $url ) {
                    $normalized = $this->internal_href( stripslashes( $url ), $site_host );
                    if ( '' !== $normalized ) {
                        $hrefs[] = $normalized;
                    }
                }
            }
        }

        $targets = array();
        foreach ( array_unique( $hrefs ) as $href ) {
            $target_id = $this->resolve_target( $href, $site_host, $permalink_map, $cache );
            if ( $target_id ) {
                $targets[ $target_id ] = true;
            }
        }
        return $targets;
    }

    /**
     * The markup a block theme actually prints around its content: its
     * templates, the template parts those use, and what the parts in turn
     * pull in (patterns, synced patterns, navigation menus). A template part
     * or wp_navigation post that no template reaches is never shown, so it is
     * not read. A navigation block without a menu of its own shows the most
     * recently published wp_navigation post, as WordPress does.
     *
     * @return string[] Block markup.
     */
    private function collect_block_theme_chrome() {
        if ( ! function_exists( 'get_block_templates' ) ) {
            return array();
        }

        $parts = array(); // slug => content
        foreach ( (array) get_block_templates( array(), 'wp_template_part' ) as $part ) {
            if ( isset( $part->slug, $part->content ) && is_string( $part->content ) ) {
                $parts[ (string) $part->slug ] = $part->content;
            }
        }

        $queue = array();
        foreach ( (array) get_block_templates( array(), 'wp_template' ) as $template ) {
            if ( isset( $template->content ) && is_string( $template->content ) ) {
                $queue[] = $template->content;
            }
        }

        $sources  = array();
        $seen     = array();
        $fallback = null;
        while ( $queue && count( $sources ) < 500 ) {
            $markup    = array_shift( $queue );
            $sources[] = $markup;
            if ( ! preg_match_all( '#<!--\s+wp:(template-part|pattern|block|navigation)(?:\s+(\{.*?\}))?\s+(/)?-->#s', $markup, $blocks, PREG_SET_ORDER ) ) {
                continue;
            }
            foreach ( $blocks as $block ) {
                $attrs = isset( $block[2] ) && '' !== $block[2] ? json_decode( $block[2], true ) : array();
                $attrs = is_array( $attrs ) ? $attrs : array();
                $next  = null;
                $key   = '';

                if ( 'template-part' === $block[1] && isset( $attrs['slug'] ) ) {
                    $key  = 'part:' . $attrs['slug'];
                    $next = isset( $parts[ $attrs['slug'] ] ) ? $parts[ $attrs['slug'] ] : null;
                } elseif ( 'pattern' === $block[1] && isset( $attrs['slug'] ) && class_exists( 'WP_Block_Patterns_Registry' ) ) {
                    $key     = 'pattern:' . $attrs['slug'];
                    $pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $attrs['slug'] );
                    $next    = isset( $pattern['content'] ) ? $pattern['content'] : null;
                } elseif ( 'block' === $block[1] && isset( $attrs['ref'] ) ) {
                    $key  = 'post:' . (int) $attrs['ref'];
                    $next = $this->published_content( (int) $attrs['ref'], 'wp_block' );
                } elseif ( 'navigation' === $block[1] && isset( $attrs['ref'] ) ) {
                    $key  = 'post:' . (int) $attrs['ref'];
                    $next = $this->published_content( (int) $attrs['ref'], 'wp_navigation' );
                } elseif ( 'navigation' === $block[1] && ! empty( $block[3] ) ) {
                    if ( null === $fallback ) {
                        $latest   = get_posts(
                            array(
                                'post_type'              => 'wp_navigation',
                                'post_status'            => 'publish',
                                'posts_per_page'         => 1,
                                'orderby'                => 'date',
                                'order'                  => 'DESC',
                                'update_post_meta_cache' => false,
                                'update_post_term_cache' => false,
                            )
                        );
                        $fallback = $latest ? (int) $latest[0]->ID : 0;
                    }
                    $key  = 'post:' . $fallback;
                    $next = $fallback ? $this->published_content( $fallback, 'wp_navigation' ) : null;
                }

                if ( '' !== $key && null !== $next && ! isset( $seen[ $key ] ) ) {
                    $seen[ $key ] = true;
                    $queue[]      = $next;
                }
            }
        }
        return $sources;
    }

    /**
     * Content of a published post of the given type.
     *
     * @param int    $id   Post ID.
     * @param string $type Post type.
     * @return string|null Null when there is no such published post.
     */
    private function published_content( $id, $type ) {
        $post = $id > 0 ? get_post( $id ) : null;
        if ( ! $post || $type !== $post->post_type || 'publish' !== $post->post_status ) {
            return null;
        }
        return (string) $post->post_content;
    }

    /**
     * IDs that must not be flagged orphan/weak: front page, posts page,
     * privacy policy page, manual audit exclusions, and (when the audit setting
     * says so) noindexed posts — mirrors
     * TamRank_Score_Provider::get_audit_exclusion_clauses().
     *
     * @param array $slugs Enabled audit post-type slugs.
     * @return array<int,true> Keyed by post ID.
     */
    private function get_excluded_candidate_ids( $slugs ) {
        $excluded = array();

        $front = (int) get_option( 'page_on_front' );
        if ( $front > 0 ) {
            $excluded[ $front ] = true;
        }
        $posts_page = (int) get_option( 'page_for_posts' );
        if ( $posts_page > 0 ) {
            $excluded[ $posts_page ] = true;
        }

        // WordPress itself knows which page is the privacy policy. Core links
        // it from the login and registration screens, not from content, so
        // flagging it as an orphan was always a false positive.
        $privacy_page = (int) get_option( 'wp_page_for_privacy_policy' );
        if ( $privacy_page > 0 ) {
            $excluded[ $privacy_page ] = true;
        }

        $manual = get_option( 'tam_rank_audit_excluded_posts', array() );
        if ( is_array( $manual ) ) {
            foreach ( $manual as $id ) {
                $excluded[ (int) $id ] = true;
            }
        }

        $general       = get_option( 'tam_rank_general_settings', array() );
        $excl_noindex  = isset( $general['audit_exclude_noindex'] ) ? (bool) $general['audit_exclude_noindex'] : true;
        if ( $excl_noindex ) {
            $noindex_ids = get_posts(
                array(
                    'post_type'              => $slugs,
                    'post_status'            => 'publish',
                    'posts_per_page'         => -1,
                    'fields'                 => 'ids',
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                    'meta_key'               => '_tam_rank_noindex', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded admin/cron scan, mirrors the score provider's noindex exclusion
                    'meta_value'             => '1',                 // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                )
            );
            foreach ( $noindex_ids as $id ) {
                $excluded[ (int) $id ] = true;
            }
        }

        return $excluded;
    }

    /**
     * Inbound links contributed by the site's nav menus.
     *
     * Every registered menu counts as one source, whether or not it is
     * currently assigned to a theme location: an unassigned menu is still
     * routinely rendered by a widget or a shortcode, and guessing wrong here
     * would reintroduce exactly the false orphan this method removes. Items of
     * type post_type resolve straight to their object_id; other items go
     * through the same normalizer as content links, so /page/ and
     * https://www.site.com/page land on one target. Taxonomy items are skipped
     * — the graph only scores posts.
     *
     * Not covered: a block theme's navigation block, which stores its links in
     * a wp_navigation post rather than a nav_menu term.
     *
     * @param string $site_host     Normalized site host.
     * @param array  $permalink_map normalized URL => post ID.
     * @param array  $cache         Memo shared with the content pass (by ref).
     * @return array<int,int> Post ID => number of menus linking to it.
     */
    private function collect_menu_inbound( $site_host, $permalink_map, &$cache ) {
        $counts = array();
        if ( ! function_exists( 'wp_get_nav_menus' ) || ! function_exists( 'wp_get_nav_menu_items' ) ) {
            return $counts;
        }

        $menus = wp_get_nav_menus();
        if ( is_wp_error( $menus ) || empty( $menus ) ) {
            return $counts;
        }

        foreach ( $menus as $menu ) {
            $items = wp_get_nav_menu_items( $menu, array( 'update_post_term_cache' => false ) );
            if ( is_wp_error( $items ) || empty( $items ) ) {
                continue;
            }

            $targets = array();
            foreach ( $items as $item ) {
                $type   = isset( $item->type ) ? $item->type : '';
                $target = 0;

                if ( 'post_type' === $type ) {
                    $target = isset( $item->object_id ) ? (int) $item->object_id : 0;
                } elseif ( 'taxonomy' !== $type && ! empty( $item->url ) ) {
                    $normalized = $this->normalize_url( $item->url, $site_host );
                    if ( '' !== $normalized ) {
                        $target = $this->resolve_target( $normalized, $site_host, $permalink_map, $cache );
                    }
                }

                if ( $target > 0 ) {
                    $targets[ $target ] = true; // dedupe within one menu
                }
            }

            foreach ( array_keys( $targets ) as $target_id ) {
                $counts[ $target_id ] = isset( $counts[ $target_id ] ) ? $counts[ $target_id ] + 1 : 1;
            }
        }

        return $counts;
    }

    /* ---------------------------------------------------------------------
     * URL handling
     * ------------------------------------------------------------------- */

    /**
     * Pull unique internal href values out of post HTML.
     *
     * Lighter sibling of TamRank_Content_Analyzer::extract_links(): hrefs only,
     * no anchors/spam scoring, same internal/external classification rules.
     *
     * @param string $content   Raw post_content.
     * @param string $site_host Normalized site host.
     * @return string[] Normalized internal URLs (deduped).
     */
    private function extract_internal_hrefs( $content, $site_host ) {
        if ( null === $content || '' === $content ) {
            return array();
        }

        preg_match_all( '/<a\s[^>]*href=["\']([^"\']+)["\']/i', (string) $content, $matches );
        if ( empty( $matches[1] ) ) {
            return array();
        }

        $internal = array();
        foreach ( $matches[1] as $url ) {
            $normalized = $this->internal_href( $url, $site_host );
            if ( '' !== $normalized ) {
                $internal[ $normalized ] = true; // dedupe per source
            }
        }

        return array_keys( $internal );
    }

    /**
     * One href as found, normalized when it points at this site; '' for
     * anchors, javascript:, mailto:, tel: and external URLs.
     *
     * @param string $url       Href as found.
     * @param string $site_host Normalized site host.
     * @return string
     */
    private function internal_href( $url, $site_host ) {
        $url = trim( (string) $url );
        if ( '' === $url
            || 0 === strpos( $url, '#' )
            || 0 === strpos( $url, 'javascript:' )
            || 0 === strpos( $url, 'mailto:' )
            || 0 === strpos( $url, 'tel:' ) ) {
            return '';
        }
        return $this->normalize_url( $url, $site_host );
    }

    /**
     * Normalize a URL to a comparable "host/path?query" key (scheme-, www-,
     * fragment- and trailing-slash-insensitive). Returns '' for external or
     * unusable URLs, so '' doubles as the "not internal" signal.
     *
     * @param string $url       Href as found (absolute, protocol- or root-relative).
     * @param string $site_host Normalized site host.
     * @return string
     */
    private function normalize_url( $url, $site_host ) {
        $url = trim( (string) $url );
        if ( '' === $url ) {
            return '';
        }

        $hash = strpos( $url, '#' );
        if ( false !== $hash ) {
            $url = substr( $url, 0, $hash );
            if ( '' === $url ) {
                return '';
            }
        }

        if ( 0 === strpos( $url, '//' ) ) {
            $url = 'https:' . $url;
        } elseif ( 0 === strpos( $url, '/' ) ) {
            // Root-relative → always this site.
            $path = $url;
            return $site_host . $this->normalize_path_query( $path );
        }

        $parts = wp_parse_url( $url );
        if ( empty( $parts['host'] ) ) {
            // Relative path without leading slash (rare in stored content):
            // base is ambiguous, skip rather than guess.
            return '';
        }

        $host = $this->normalize_host( $parts['host'] );
        if ( $host !== $site_host ) {
            return ''; // external
        }

        $path  = isset( $parts['path'] ) ? $parts['path'] : '';
        $query = isset( $parts['query'] ) ? '?' . $parts['query'] : '';

        return $host . $this->normalize_path_query( $path . $query );
    }

    /**
     * Trailing-slash-insensitive path+query (query untouched).
     *
     * @param string $path_query Path, optionally with ?query appended.
     * @return string
     */
    private function normalize_path_query( $path_query ) {
        $q     = '';
        $qmark = strpos( $path_query, '?' );
        if ( false !== $qmark ) {
            $q          = substr( $path_query, $qmark );
            $path_query = substr( $path_query, 0, $qmark );
        }
        $path_query = rtrim( $path_query, '/' );
        return $path_query . $q;
    }

    /**
     * Lowercase host without www. (same rules as the content analyzer).
     *
     * @param string $host Hostname.
     * @return string
     */
    private function normalize_host( $host ) {
        $host = strtolower( (string) $host );
        if ( 0 === strpos( $host, 'www.' ) ) {
            $host = substr( $host, 4 );
        }
        return $host;
    }

    /**
     * Resolve a normalized internal URL to a post ID. Permalink map first
     * (exact, covers CPTs, no DB); url_to_postid() as memoized fallback for
     * alternate URL forms (?p=123, attachment-style, etc.). 0 = no target.
     *
     * @param string $normalized    Normalized URL key.
     * @param string $site_host     Normalized site host.
     * @param array  $permalink_map normalized URL => post ID.
     * @param array  $cache         Memo for url_to_postid() lookups (by ref).
     * @return int
     */
    private function resolve_target( $normalized, $site_host, $permalink_map, &$cache ) {
        if ( isset( $permalink_map[ $normalized ] ) ) {
            return $permalink_map[ $normalized ];
        }

        if ( isset( $cache[ $normalized ] ) ) {
            return $cache[ $normalized ];
        }

        // Rebuild an absolute URL in the site's own scheme/host formatting —
        // url_to_postid() is strict about matching home_url().
        $path                  = substr( $normalized, strlen( $site_host ) );
        $absolute              = home_url( $path );
        $cache[ $normalized ]  = $this->lookup_post_id( $absolute );

        // A link to an address the page used to have still reaches it: the
        // visitor is sent on by a TamRank redirect or by WordPress' own old
        // slug redirect. Count it for the post it lands on (one hop).
        if ( 0 === $cache[ $normalized ] ) {
            $cache[ $normalized ] = $this->resolve_moved_target( $normalized, $site_host, $permalink_map );
        }

        return $cache[ $normalized ];
    }

    /**
     * url_to_postid() without filling the object cache.
     *
     * url_to_postid() runs one WP_Query per address. For a category or tag
     * archive that query read ten posts and put them, their terms and their
     * meta in the object cache, and nothing let them go before the scan
     * ended: with a few thousand linked archives the weekly scan ran out of
     * a 128M memory limit (1.3.15). The lookup now leaves the cache alone.
     * The answer stays the same: url_to_postid() only returns a post for a
     * single-post query, which still reads its post; a query for anything
     * else (an archive or its feed) reads at most one post and still answers
     * 0. The term queries on the way do not keep their result lists in the
     * cache. What still lands there, the post a lookup reads and the terms
     * a category or tag address resolves to (with all its child terms), is
     * noted and let go of every LOOKUP_FORGET_EVERY lookups.
     * Only url_to_postid()'s own query is made lean, recognised by its shape:
     * it passes public query vars only. A query another plugin runs on the
     * way (a get_posts(), or a WP_Query with posts_per_page or post_status)
     * keeps its own settings.
     *
     * @param string $url Absolute URL on this site.
     * @return int Post ID, 0 when the URL is not a single post.
     */
    private function lookup_post_id( $url ) {
        $done   = false;
        $public = ( isset( $GLOBALS['wp'] ) && $GLOBALS['wp'] instanceof WP ) ? array_flip( $GLOBALS['wp']->public_query_vars ) : array();
        $lean   = static function ( $query ) use ( &$done, $public ) {
            if ( $done || $query->get( 'suppress_filters' ) || array_diff_key( (array) $query->query, $public ) ) {
                return;
            }
            $done = true;
            $query->set( 'cache_results', false );
            $query->set( 'update_post_meta_cache', false );
            $query->set( 'update_post_term_cache', false );
            $query->set( 'no_found_rows', true );
            if ( ! $query->is_singular() ) {
                $query->set( 'posts_per_page', 1 );
                $query->set( 'posts_per_archive_page', 1 );
                $query->set( 'posts_per_rss', 1 );
                $query->set( 'ignore_sticky_posts', true );
            }
        };
        $no_term_lists = static function ( $args ) {
            $args['cache_results'] = false;
            return $args;
        };
        $note_posts    = function ( $posts ) {
            foreach ( (array) $posts as $post ) {
                if ( $post instanceof WP_Post ) {
                    $this->lookup_read['posts'][ (int) $post->ID ] = true;
                }
            }
            return $posts;
        };
        $note_term     = function ( $term ) {
            if ( $term instanceof WP_Term ) {
                $this->lookup_read['terms'][ (int) $term->term_id ] = true;
            }
            return $term;
        };
        add_action( 'pre_get_posts', $lean, PHP_INT_MAX );
        add_filter( 'get_terms_args', $no_term_lists, PHP_INT_MAX );
        add_filter( 'the_posts', $note_posts, PHP_INT_MAX );
        add_filter( 'get_term', $note_term, PHP_INT_MAX );
        try {
            $id = (int) url_to_postid( $url );
        } finally {
            remove_action( 'pre_get_posts', $lean, PHP_INT_MAX );
            remove_filter( 'get_terms_args', $no_term_lists, PHP_INT_MAX );
            remove_filter( 'the_posts', $note_posts, PHP_INT_MAX );
            remove_filter( 'get_term', $note_term, PHP_INT_MAX );
        }
        if ( $id ) {
            $this->lookup_read['posts'][ $id ] = true;
        }
        if ( 0 === ++$this->lookups % self::LOOKUP_FORGET_EVERY ) {
            $this->forget_lookups();
        }
        return $id;
    }

    /**
     * Let go of what the lookups left in the object cache: whole groups
     * in WordPress' own cache, per noted entry in a persistent one.
     */
    private function forget_lookups() {
        $read              = $this->lookup_read;
        $this->lookup_read = array(
            'posts' => array(),
            'terms' => array(),
        );
        if ( ! wp_using_ext_object_cache() && wp_cache_supports( 'flush_group' ) ) {
            array_map( 'wp_cache_flush_group', array( 'posts', 'post_meta', 'post-queries', 'terms', 'term-queries' ) );
            return;
        }
        foreach ( array_keys( $read['posts'] ) as $id ) {
            wp_cache_delete( $id, 'posts' );
            wp_cache_delete( $id, 'post_meta' );
        }
        foreach ( array_keys( $read['terms'] ) as $id ) {
            wp_cache_delete( $id, 'terms' );
        }
    }

    /**
     * Post an old address leads to: an active TamRank exact redirect first,
     * then _wp_old_slug on the last path segment (only when exactly one post
     * had that slug). 0 when neither applies.
     *
     * @param string $normalized    Normalized URL key.
     * @param string $site_host     Normalized site host.
     * @param array  $permalink_map normalized URL => post ID.
     * @return int
     */
    private function resolve_moved_target( $normalized, $site_host, $permalink_map ) {
        $redirects = $this->get_redirect_map( $site_host );
        if ( isset( $redirects[ $normalized ] ) ) {
            $target = $redirects[ $normalized ];
            if ( isset( $permalink_map[ $target ] ) ) {
                return $permalink_map[ $target ];
            }
            $id = $this->lookup_post_id( home_url( substr( $target, strlen( $site_host ) ) ) );
            if ( $id ) {
                return $id;
            }
        }

        $path = (string) wp_parse_url( substr( $normalized, strlen( $site_host ) ), PHP_URL_PATH );
        $slug = basename( '/' . trim( $path, '/' ) );
        if ( '' === $slug || '.' === $slug || '/' === $slug ) {
            return 0;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed postmeta read per unresolved link during an admin-started scan; memoized by the caller.
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_old_slug' AND meta_value = %s LIMIT 2", sanitize_title( rawurldecode( $slug ) ) ) );
        return 1 === count( $ids ) ? (int) $ids[0] : 0;
    }

    /**
     * Active exact TamRank redirects with a target, as normalized source =>
     * normalized internal target. Read once per scan.
     *
     * @param string $site_host Normalized site host.
     * @return array
     */
    private function get_redirect_map( $site_host ) {
        if ( null !== $this->redirect_map ) {
            return $this->redirect_map;
        }
        $this->redirect_map = array();

        global $wpdb;
        $table = $wpdb->prefix . 'tam_rank_redirects';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table, only the table identifier is interpolated; one read per admin-started scan.
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return $this->redirect_map;
        }
        $rows = $wpdb->get_results( "SELECT source_url, target_url FROM `{$table}` WHERE active = 1 AND match_type = 'exact' AND redirect_type IN ('301','302','307','308') AND target_url <> ''" );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        foreach ( (array) $rows as $row ) {
            $source = $this->normalize_url( (string) $row->source_url, $site_host );
            $target = $this->normalize_url( (string) $row->target_url, $site_host );
            if ( '' !== $source && '' !== $target && $source !== $target ) {
                $this->redirect_map[ $source ] = $target;
            }
        }
        return $this->redirect_map;
    }
}
