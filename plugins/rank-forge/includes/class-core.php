<?php
if (!defined('ABSPATH')) exit;

class RANKFORGE_Core {
    private static $instance = null;

    /** @var array|null Snapshot of $submenu['rankforge'] taken after our pages
 * register, restored late if another plugin's licensing-SDK menu integration wipes it. */
    private $submenu_snapshot = null;

    public static function instance() {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', [$this, 'admin_menu']);
        // The Indexing tab's page belongs to the add-on, which registers it at 20
        // and only on a site whose licence lets its Indexing class start. The core
        // looks at what is registered after that, so no tab opens a page nobody
        // registered (after 20, before the badge pass at 99 and the snapshot at 100).
        add_action('admin_menu', [$this, 'register_indexing_fallback'], 90);
        add_action('admin_menu', [$this, 'add_addon_badges_to_menu'], 99);
        // Late hook to reorder sidebar AFTER other plugins' SDKs add License /
        // Contact Us / Account / Affiliation items. Their hooks run with
        // an internal priority that's still ahead of PHP_INT_MAX, but
        // it lives in their SDK so we can't pin it. Use the largest
        // possible int and a fallback hook on admin_head to catch any
        // late-added items.
        add_action('admin_menu', [$this, 'reorder_submenu'], PHP_INT_MAX);
        // SF: a licensing-SDK menu integration (once loaded by rankforge-pro, now
        // possible from any other plugin on the site) wipes $submenu['rankforge'] at its own high admin_menu
        // priority. On multi-Forge-plugin sites this left every Rank Forge
        // sub-page (Settings / Analytics / Content / Tools hubs) returning
        // "Sorry, you are not allowed to access this page" — get_admin_page_parent
        // could no longer resolve the parent once the submenu array was gone.
        // The pages are still in $_registered_pages, so we snapshot the submenu
        // right after our own pages register (core/migration/license all hook
        // admin_menu at <= 99) and restore it late if it was wiped.
        add_action('admin_menu', [$this, 'snapshot_submenu'], 100);
        add_action('admin_menu', [$this, 'restore_submenu'], PHP_INT_MAX - 1);
        add_action('admin_head', [$this, 'reorder_submenu'], 1);
        // CSS-hide the Performance / Content sub-pages from the sidebar.
        // They're registered with a real parent_slug so
        // get_admin_page_parent can resolve them to rankforge — that's
        // what keeps the sidebar open + parent highlighted on every
        // sub-page. parent_file filter approach was a dead end:
        // get_admin_page_parent runs *after* the filter and unconditionally
        // overwrites the global with its own scan of $submenu, which
        // doesn't include parent_slug=null pages.
        add_action('admin_enqueue_scripts', [$this, 'hide_grouped_sidebar_items']);
        add_filter('submenu_file', [$this, 'highlight_group_parent']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('enqueue_block_editor_assets', [$this, 'enqueue_gutenberg']);
        add_filter('admin_body_class', [$this, 'add_body_class']);
        add_action('admin_notices', [$this, 'pro_addon_outdated_notice']);
        // branded header (logo + brand gradient) at the top of every
        // Rank Forge admin screen.
        add_action('in_admin_header', [$this, 'render_branded_header']);
        add_action('wp_ajax_rankforge_scan_broken_links', [$this, 'ajax_start_scan']);
        add_action(self::LINK_SCAN_HOOK, [$this, 'cron_scan_broken_links']);
        // The nightly scan: scheduled on the first request after activation, put back if the event is gone, taken off on deactivation.
        add_action('init', [__CLASS__, 'ensure_link_scan_scheduled']);
        if (defined('RANKFORGE_BASENAME')) {
            add_action('deactivate_' . RANKFORGE_BASENAME, [__CLASS__, 'on_deactivate']);
        }

        // clear any stale broken-links cache that contains doubled paths
        // (results stored before the URL-resolution bug was fixed).
        $this->maybe_clear_doubled_url_cache();
    }

    /**
 * Say so when the installed Pro add-on predates this core.
 *
 * The visible half of the decision taken in
 * RANKFORGE_Pro_Bridge::pro_addon_is_too_old: an add-on too old to honour
 * this core's contract is reported as absent rather than left running
 * against a contract it cannot read, because warning and carrying on
 * leaves a feature that is present and lies. So this is not a warning
 * about a degraded state the operator has to reason about — it is the
 * explanation for a state they can already see.
 *
 * It names both versions and what stopped, because "update Pro" on its own
 * does not tell them which of their screens changed. Only somebody who can
 * install the update is told; for anybody else it is a sentence they
 * cannot act on.
 */
    public function pro_addon_outdated_notice() {
        if (!RANKFORGE_Pro_Bridge::pro_addon_is_too_old()) {
            return;
        }
        if (!current_user_can('update_plugins')) {
            return;
        }
        $installed = defined('RANKFORGE_PRO_VERSION') ? RANKFORGE_PRO_VERSION : '';
        $required  = defined('RANKFORGE_MIN_PRO') ? RANKFORGE_MIN_PRO : '';
        echo '<div class="notice notice-error"><p>';
        echo esc_html(sprintf(
            /* translators: 1: installed Pro version, 2: required Pro version */
            __('Rank Forge Pro %1$s is too old for this version of Rank Forge, so it is switched off rather than left running. Install Rank Forge Pro %2$s or newer.', 'rank-forge'),
            $installed,
            $required
        ));
        // The second line carries no placeholder, because the machine translator drops %1$s and %2$s when it rewrites a sentence this long.
        echo '</p><p>';
        echo esc_html(__('Until then AI meta generation, the Content Optimizer, Site Audit, Google Search Console, A/B testing and Auto Internal Links are unavailable. Nothing already published is rewritten and your settings are kept.', 'rank-forge'));
        // An add-on older than 1.2.5 registers its update client inside the boot
        // that is kept from running, so Dashboard → Updates cannot list the new
        // version for it; the operator is told where the package is instead.
        echo '</p><p>';
        echo esc_html(__('If Dashboard → Updates lists no update for it, download the add-on from your Avakode dashboard and upload it over this copy in Plugins → Add New Plugin → Upload Plugin.', 'rank-forge'));
        echo ' <a href="https://avakode.com/dashboard/downloads/" target="_blank" rel="noopener">' . esc_html(__('Open Downloads', 'rank-forge')) . '</a>';
        echo '</p></div>';
    }

    /**
 * Delete the broken-links transient if it contains any URLs with a doubled home path.
 * Runs once on each admin page load until the cache is clean or re-scanned.
 */
    private function maybe_clear_doubled_url_cache() {
        $home_path = wp_parse_url(home_url(), PHP_URL_PATH);
        if (!$home_path || $home_path === '/') {
            return; // no sub-directory install, doubling cannot occur
        }
        $cached = get_transient('rankforge_broken_links_cache');
        if (!is_array($cached) || empty($cached)) {
            return;
        }
        $doubled = $home_path . $home_path; // e.g. '/subdir/subdir' for subdirectory installs
        foreach ($cached as $entry) {
            if (!empty($entry['url']) && strpos($entry['url'], $doubled) !== false) {
                delete_transient('rankforge_broken_links_cache');
                return;
            }
        }
    }

    // ── Broken Links scan ────────────────────────────────────────────────

    // A scan is a chain of Forge Queue jobs, one after another: each reads the next published posts (by ID, from where the
    // last one stopped), checks a bounded number of their links and queues the next job with what is left. So every published
    // post is scanned whatever their number, no job runs long enough to time out, and the requests to other sites are spread
    // over the queue's runs instead of leaving at once.

    const LINK_SCAN_JOB             = 'scan_links_batch';
    const LINK_SCAN_HOOK            = 'rankforge_cron_scan_links';
    /** Posts read from the database in one query (their text is held only until the links are taken out of it). */
    const LINK_SCAN_POSTS_PER_FETCH = 10;
    /**
 * Posts one job reads at most, whether or not they hold links: a site with thousands of posts and no links in them would
 * otherwise be read by a single job. Measured: the link search over 150 posts of 200 KB takes 29 ms on PHP 8 and 0.64 s on
 * PHP 7.4, the 15 queries of 10 posts a fraction of a second, so a job that reads this many stays far inside
 * LINK_SCAN_JOB_SECONDS even on slow hosting; the rest of the posts follows in the next job.
 */
    const LINK_SCAN_POSTS_PER_JOB   = 150;
    /**
 * Addresses a scan remembers having checked (rankforge_broken_links_seen): one link in many posts is asked for once.
 * Past this the set stops growing and a later repeat of a newer address is asked for again, which costs a request, not a
 * result; the bound keeps the option (read and written by every job) to under a megabyte.
 */
    const LINK_SCAN_SEEN_MAX        = 20000;
    /** A scan marked as running is taken for one that is starting (its first job is being queued) for this many seconds. */
    const LINK_SCAN_START_GRACE     = 60;
    /** Links checked (DNS lookup and request) by one job. */
    const LINK_SCAN_URLS_PER_JOB    = 40;
    /** A job starts no new check after this many seconds (one check takes a few seconds at most). */
    const LINK_SCAN_JOB_SECONDS     = 20;
    /** The next job of a scan waits this long once a job has checked links: the queue takes it on its next run. */
    const LINK_SCAN_PAUSE           = 5;

    /**
 * AJAX: Start background broken links scan via Forge Queue
 */
    public function ajax_start_scan() {
        check_ajax_referer('rankforge_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error();

        if (!self::start_link_scan()) {
            if (self::link_scan_running()) {
                wp_send_json_success(['message' => __('A scan is already running. You can leave this page.', 'rank-forge')]);
            }
            wp_send_json_error(['message' => __('Could not start the scan.', 'rank-forge')]);
        }

        wp_send_json_success(['message' => __('Scan started in background. You can leave this page.', 'rank-forge')]);
    }

    /**
 * Scheduled scan (WP-Cron, once a night): the same flow as the button.
 */
    public function cron_scan_broken_links() {
        self::start_link_scan();
    }

    /**
 * Start a scan: mark it as running, clear the old result and queue the first job.
 * Returns false when a scan is already running or the job could not be queued.
 */
    public static function start_link_scan() {
        if (self::link_scan_running()) {
            return false;
        }

        $started = time();
        // The lock first, before anything of the scan is touched: of two starts at the same moment only one gets it. The mark
        // is also what the queue may need the moment the first job is queued.
        if (!self::take_scan_lock($started)) {
            return false;
        }
        $total = self::count_scan_posts();

        delete_transient('rankforge_broken_links_cache');
        delete_option('rankforge_broken_links_seen');   // what a chain that died left behind is not this scan's
        // "Jobs known so far" and "jobs done": the chain is one job long when it starts and grows by one per job.
        update_option('rankforge_broken_links_batch_total', 1);
        update_option('rankforge_broken_links_batch_done', 0);
        update_option('rankforge_broken_links_scope', self::scan_scope(0, $total, 0, [], 0), false);

        $job = Forge_Queue::dispatch(self::LINK_SCAN_JOB, [
            'scan'        => $started,
            'after'       => 0,
            'pending'     => [],
            'posts_total' => $total,
            'posts_done'  => 0,
            'checked'     => 0,
            'skipped'     => [],
        ], 'rankforge');
        if (!$job) {
            // The queue would not take the first job: no scan is going, and the screen is told so rather than shown an old result.
            self::stop_scan(0, $total, 0, [], 'queue');
            return false;
        }
        return true;
    }

    /**
 * The lock of a scan: its mark ("scanning", the start time) written by one statement the database runs atomically. It
 * inserts the mark when there is none and takes over a dead scan's mark only if it is still exactly the one this start
 * saw, so of two starts at the same moment one changes a row and the other none. (add_option cannot be the lock: it
 * checks first and writes after, and a second start in between overwrites the first one's mark and also reports success.)
 */
    private static function take_scan_lock($started) {
        global $wpdb;
        $name  = 'rankforge_broken_links_scanning';
        $stale = (string) get_option($name, '');   // what a dead scan left (the older version stored true, as 1), '' when there is no mark
        $rows  = $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the options table, one atomic statement for the lock (as core does for its upgrade lock)
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')
             ON DUPLICATE KEY UPDATE option_value = IF(option_value = %s, VALUES(option_value), option_value)",
            $name,
            (string) $started,
            $stale
        ));
        if (!$rows) {
            return false;   // 0: another start holds the lock; false: the statement failed
        }
        // Core's copy of the option (object cache) follows the table.
        update_option($name, $started, false);
        return true;
    }

    /**
 * Whether a scan is going: it is marked as running and either the queue still holds a job of it or it was started a
 * moment ago (its first job is being queued). A chain that died (its job failed for good, the plugin was switched off)
 * does not keep the screen at "scanning" for ever.
 */
    public static function link_scan_running() {
        $started = (int) get_option('rankforge_broken_links_scanning', 0);
        if ($started <= 0) {
            return false;
        }
        if (time() - $started < self::LINK_SCAN_START_GRACE) {
            return true;
        }
        global $wpdb;
        $live = (int) $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the shared queue table, own job type
            "SELECT COUNT(*) FROM {$wpdb->prefix}forge_queue WHERE plugin = %s AND job_type = %s AND status IN ('pending', 'processing')",
            'rankforge',
            self::LINK_SCAN_JOB
        ));
        return $live > 0;
    }

    /**
 * The nightly scan: scheduled when the plugin is switched on (the first request after activation) and put back whenever
 * the event is gone (a cron clean-up, a restored backup). Taken off by on_deactivate and by uninstall.php.
 */
    public static function ensure_link_scan_scheduled() {
        if (wp_next_scheduled(self::LINK_SCAN_HOOK)) {
            return;
        }
        wp_schedule_event(self::next_scan_time(), 'daily', self::LINK_SCAN_HOOK);
    }

    /** The coming 03:00 of the site's time zone (tomorrow's when it is less than an hour away). */
    private static function next_scan_time() {
        $at   = new DateTimeImmutable('today 03:00', wp_timezone());
        $time = $at->getTimestamp();
        if ($time < time() + HOUR_IN_SECONDS) {
            $time = $at->modify('+1 day')->getTimestamp();
        }
        return $time;
    }

    /** Switching the plugin off: no nightly event is left to fire on code that is not loaded, and a running scan stops. */
    public static function on_deactivate() {
        wp_clear_scheduled_hook(self::LINK_SCAN_HOOK);
        self::clear_scan_flags();
    }

    /** The marks of a running scan. */
    private static function clear_scan_flags() {
        delete_option('rankforge_broken_links_scanning');
        delete_option('rankforge_broken_links_batch_total');
        delete_option('rankforge_broken_links_batch_done');
        delete_option('rankforge_broken_links_seen');
    }

    /** The key of an address in the set of checked ones (a short hash: the set holds thousands). */
    private static function link_key($url) {
        return substr(md5($url), 0, 16);
    }

    /** Remember the verdict of a checked address for this scan: 0 when it was fine or could not be checked, else its status. */
    private static function remember_checked(array &$seen, $url, array $verdict) {
        if (count($seen) >= static::LINK_SCAN_SEEN_MAX) return;
        $seen[self::link_key($url)] = $verdict['verdict'] === 'broken' ? $verdict['status'] : 0;
    }

    /** Published posts of the types a search can find (what get_posts( 'post_type' => 'any' ) reads). */
    private static function scan_post_types() {
        return array_values((array) get_post_types(['exclude_from_search' => false]));
    }

    private static function count_scan_posts() {
        global $wpdb;
        $types = self::scan_post_types();
        if (!$types) {
            return 0;
        }
        $in = implode(', ', array_fill(0, count($types), '%s'));
        return (int) $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- core posts table; the placeholders are built from the count of the types
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a list of %s placeholders, one for each type in $types
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in)",
            $types
        ));
    }

    /**
 * The next published posts after $after, oldest ID first, as rows of ID, title and text. Read straight from the table, not
 * with get_post: that puts every post it reads into the object cache, and a scan reads them all.
 *
 * @return object
 */
    private static function next_scan_posts($after, $limit) {
        global $wpdb;
        $types = self::scan_post_types();
        if (!$types) {
            return [];
        }
        $in   = implode(', ', array_fill(0, count($types), '%s'));
        $args = array_merge($types, [(int) $after, (int) $limit]);
        return (array) $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- core posts table, read without filling the object cache; the placeholders are built from the count of the types
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is a list of %s placeholders, one for each type in $types
            "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND ID > %d ORDER BY ID ASC LIMIT %d",
            $args
        ));
    }

    /** What the screen is told about a scan (kept in rankforge_broken_links_scope). */
    private static function scan_scope($posts_done, $posts_total, $checked, array $skipped, $finished_at, $stopped = '') {
        return [
            'posts_total'   => (int) $posts_total,
            'posts_done'    => (int) $posts_done,
            'links_checked' => (int) $checked,
            'skipped'       => array_merge(['private' => 0, 'dns' => 0, 'network' => 0, 'unsupported' => 0, 'unpinnable' => 0], $skipped),
            'finished_at'   => (int) $finished_at,
            // Why the scan ended before its last post, when it did ('queue': the queue would not take the next job).
            'stopped'       => (string) $stopped,
        ];
    }

    /**
 * A scan that cannot go on: it is not "running" any more, it did not finish (finished_at stays 0, so it is no "last scan"
 * and the screen does not call the result clean) and the scope keeps how far it got and why it stopped.
 */
    private static function stop_scan($posts_done, $posts_total, $checked, array $skipped, $reason) {
        update_option('rankforge_broken_links_scope', self::scan_scope($posts_done, $posts_total, $checked, $skipped, 0, $reason), false);
        self::clear_scan_flags();
    }

    /**
 * The sentences under the "Last scan" line: how far the scan got and which links it could not check, and why.
 * A reason that did not occur is not listed.
 *
 * @return string
 */
    public static function scan_scope_lines(array $scope, $running) {
        $done    = max(0, (int) ($scope['posts_done'] ?? 0));
        $total   = max(0, (int) ($scope['posts_total'] ?? 0));
        $lines   = [];

        if ($running) {
            if ($total > 0) {
                /* translators: 1: number of posts scanned so far, 2: number of published posts (the sentence takes the form of this number) */
                $lines[] = sprintf(_n('%1$d of %2$d published post scanned so far.', '%1$d of %2$d published posts scanned so far.', $total, 'rank-forge'), min($done, $total), $total);
            }
            return $lines;
        }

        // A scan that did not finish (its chain died, or the queue stopped it) has not scanned "all" posts: say how far it got.
        if (empty($scope['finished_at'])) {
            $lines[] = __('The last scan did not finish.', 'rank-forge');
            if ($total > 0) {
                /* translators: 1: number of posts the scan got through, 2: number of published posts (the sentence takes the form of this number) */
                $lines[] = sprintf(_n('It stopped after %1$d of %2$d published post.', 'It stopped after %1$d of %2$d published posts.', $total, 'rank-forge'), min($done, $total), $total);
            }
            $checked = max(0, (int) ($scope['links_checked'] ?? 0));
            if ($checked > 0) {
                /* translators: %d: number of links checked */
                $lines[] = sprintf(_n('%d link was checked before it stopped.', '%d links were checked before it stopped.', $checked, 'rank-forge'), $checked);
            }
            if (($scope['stopped'] ?? '') === 'queue') {
                $lines[] = __('The background queue did not take the next step of the scan.', 'rank-forge');
            }
            return $lines;
        }

        if ($done > 0) {
            /* translators: %d: number of published posts */
            $lines[] = sprintf(_n('All %d published post was scanned.', 'All %d published posts were scanned.', $done, 'rank-forge'), $done);
        }
        $skipped = (array) ($scope['skipped'] ?? []);
        if (!empty($skipped['private'])) {
            $n = (int) $skipped['private'];
            /* translators: %d: number of links */
            $lines[] = sprintf(_n('%d link points to a private or local address and was not checked.', '%d links point to private or local addresses and were not checked.', $n, 'rank-forge'), $n);
        }
        if (!empty($skipped['dns'])) {
            $n = (int) $skipped['dns'];
            /* translators: %d: number of links */
            $lines[] = sprintf(_n('%d link could not be checked because its host name could not be looked up right now; the next scan tries it again.', '%d links could not be checked because their host names could not be looked up right now; the next scan tries them again.', $n, 'rank-forge'), $n);
        }
        if (!empty($skipped['network'])) {
            $n = (int) $skipped['network'];
            /* translators: %d: number of links */
            $lines[] = sprintf(_n('%d link could not be checked: this server has no route to its address (often an IPv6-only host on a server without IPv6). The next scan tries it again.', '%d links could not be checked: this server has no route to their addresses (often IPv6-only hosts on a server without IPv6). The next scan tries them again.', $n, 'rank-forge'), $n);
        }
        if (!empty($skipped['unsupported'])) {
            $n = (int) $skipped['unsupported'];
            /* translators: %d: number of links */
            $lines[] = sprintf(_n('%d link was not checked: its address is not a valid web address.', '%d links were not checked: their addresses are not valid web addresses.', $n, 'rank-forge'), $n);
        }
        if (!empty($skipped['unpinnable'])) {
            $n = (int) $skipped['unpinnable'];
            /* translators: %d: number of links */
            $lines[] = sprintf(_n('%d link was not checked: this site cannot check web addresses safely. That needs the PHP cURL extension and no proxy server.', '%d links were not checked: this site cannot check web addresses safely. That needs the PHP cURL extension and no proxy server.', $n, 'rank-forge'), $n);
        }
        return $lines;
    }

    /** The clock the scan keeps a job's time by (seconds, with fractions). */
    protected static function scan_clock() {
        return microtime(true);
    }

    /**
 * SSRF-hardened HEAD request used by the broken-link scanner (and Pro's
 * link check), sent through Forge_Net::safe_remote_head, the suite's
 * wrapper: it looks the name up once, refuses a name with any non-public
 * address (IPv4 or IPv6) and pins the connection to the addresses it
 * checked with CURLOPT_RESOLVE, so the HTTP layer does not look the name
 * up a second time. A name it cannot pin (no cURL transport, or a proxy
 * would do the lookup) is not sent. Redirects are not followed: the scan
 * reports the status the link itself answers with.
 *
 * The scan has to say why a link was not asked for, and Forge_Net says it:
 * the reason in the data of its refusal. The scanner has no lookup of its
 * own, so a name is looked up once per link. The refusals are told apart:
 * - no such name (nxdomain): 'rankforge_host_not_found', a broken link,
 * nothing sent;
 * - the lookup got no answer (dns_unavailable): 'rankforge_dns_unavailable',
 * not known to be broken, skipped as 'dns';
 * - a private or blocked address: 'rankforge_ssrf_blocked', reason 'private';
 * - not a valid web address: 'rankforge_ssrf_blocked', reason 'unsupported';
 * - cannot be pinned (forge_net_unpinnable: no cURL transport, or a proxy
 * would look the name up; or the shared layer loaded first is a copy
 * from before safe_remote_head): 'rankforge_ssrf_blocked', reason
 * 'unpinnable'. The address may be fine: this site cannot check it.
 * A host with only IPv6 addresses is checked like any other: Forge_Net
 * pins IPv6 as it pins IPv4. On a server with no route to the network of
 * the addresses (most often: an IPv6-only host, and no IPv6 connection on
 * this server) the connection fails with "Network is unreachable":
 * 'rankforge_network_unreachable', reason 'network', not known to be
 * broken, skipped; the next scan tries it again.
 *
 * sslverify stays false, as it was when the request went to the IP: the
 * verdict is whether the page answers, not whether its certificate is
 * valid. We surface a status code, never return body content to the user,
 * so a MITM can at worst lie about whether a link is alive. We do NOT use
 * this helper for any security-sensitive fetch (license validation, OAuth,
 * etc.).
 *
 * @param string $url The original URL the user's content references.
 * @param array $extra wp_remote_head args merged on top of defaults.
 * @return array|WP_Error wp_remote_head return value (or WP_Error
 * if the host fails the SSRF gate).
 */
    public static function fetch_safe_remote_head($url, $extra = []) {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return self::not_asked_for('unsupported');
        }
        if (empty($parts['scheme'])) {
            return new WP_Error('rankforge_ssrf_invalid_url', __('Malformed URL.', 'rank-forge'));
        }
        // A space or a letter outside ASCII in the path or the query is sent as a browser sends it, percent-encoded:
        // Forge_Net takes only an address that passes FILTER_VALIDATE_URL. What still does not pass (an underscore or a
        // letter outside ASCII in the name) is not checked, rather than counted as a private address.
        $url = preg_replace_callback('/[^\x21-\x7e]+/', static function ($m) { return rawurlencode($m[0]); }, (string) $url);
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return self::not_asked_for('unsupported');
        }

        // The shared layer may come from an older copy another Forge plugin loaded first: without the wrapper there
        // is nothing to pin the request with, and it is not sent.
        $net = static::net_helper();
        if (!class_exists($net) || !method_exists($net, 'safe_remote_head')) {
            return self::not_asked_for('unpinnable');
        }

        $response = $net::safe_remote_head($url, array_merge([
            'timeout'   => 2,
            'sslverify' => false, // see docblock
        ], $extra));
        if (is_wp_error($response)) {
            switch ($response->get_error_code()) {
                case 'forge_net_ssrf':
                    $data = $response->get_error_data();
                    switch (is_array($data) ? (string) ($data['reason'] ?? '') : '') {
                        case 'nxdomain':
                            // The name does not exist: the link is broken, nothing was sent anywhere.
                            return new WP_Error('rankforge_host_not_found', __('The host name does not exist.', 'rank-forge'), ['reason' => 'nxdomain']);
                        case 'dns_unavailable':
                            return new WP_Error('rankforge_dns_unavailable', __('The host name could not be looked up right now.', 'rank-forge'), ['reason' => 'dns_unavailable']);
                        case 'invalid_url':
                            return self::not_asked_for('unsupported');
                        default:
                            // 'private', 'blocked_host', and the refusal of a copy of the layer that gives no reason: its
                            // text says "a non-public URL". Not asked for, and not reported as broken.
                            return self::not_asked_for('private');
                    }
                case 'forge_net_unpinnable':
                    // No cURL transport, or a proxy would look the name up itself: not asked for, and not broken.
                    return new WP_Error('rankforge_ssrf_blocked', $response->get_error_message(), ['reason' => 'unpinnable']);
                case 'http_request_failed':
                    // ENETUNREACH: this server has no route to the network of any address the name has. The link may
                    // well work for every visitor; what fails is this server's connection.
                    if (stripos($response->get_error_message(), 'Network is unreachable') !== false) {
                        return new WP_Error('rankforge_network_unreachable', $response->get_error_message(), ['reason' => 'network']);
                    }
                    break;
            }
        }
        return $response;
    }

    /** A link the scan does not ask for, with the reason it is counted under ('private', 'unsupported' or 'unpinnable'). */
    private static function not_asked_for($reason) {
        return new WP_Error('rankforge_ssrf_blocked', __('Refused to fetch a non-public host.', 'rank-forge'), ['reason' => $reason]);
    }

    /** The class the link check sends its request through: Forge_Net, the suite's SSRF-safe wrapper. */
    protected static function net_helper() {
        return 'Forge_Net';
    }

    /**
 * The absolute links of one post (a row of next_scan_posts), each once: ['id' => int, 'title' => string, 'urls' => string],
 * null for a post that has no content or no links.
 */
    private static function scan_post_links($post) {
        if (!$post || empty($post->post_content)) return null;

        preg_match_all('/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>/i', $post->post_content, $matches);
        if (empty($matches[1])) return null;

        $urls = [];
        foreach (array_unique($matches[1]) as $url) {
            if (strpos($url, '#') === 0 || strpos($url, 'mailto:') === 0 || strpos($url, 'tel:') === 0) continue;
            if (strpos($url, 'http') !== 0) {
                // Resolve relative URL to absolute, avoiding path doubling on subdirectory installs.
                $home_path = wp_parse_url(home_url(), PHP_URL_PATH);
                $url = '/' . ltrim($url, '/');
                if ($home_path && $home_path !== '/' && strpos($url, $home_path) === 0) {
                    $url = home_url(substr($url, strlen($home_path)));
                } else {
                    $url = home_url($url);
                }
            }
            $urls[$url] = $url;
        }
        return ['id' => (int) $post->ID, 'title' => $post->post_title, 'urls' => array_values($urls)];
    }

    /**
 * Check one link. fetch_safe_remote_head sends it through Forge_Net, pinned to the addresses Forge_Net checked, so DNS
 * rebinding can't steer us at an internal host between the SSRF gate and the request.
 *
 * @return array{verdict: string, status?: int|string, reason?: string} verdict 'ok', 'broken' (with the status to show)
 * or 'skipped' (not checked, with the reason: 'private', 'dns', 'network', 'unsupported' or 'unpinnable').
 */
    private static function check_scan_link($url) {
        $response = self::fetch_safe_remote_head($url);
        if (is_wp_error($response)) {
            switch ($response->get_error_code()) {
                case 'rankforge_ssrf_blocked':
                    $data = $response->get_error_data();
                    $reason = is_array($data) ? (string) ($data['reason'] ?? '') : '';
                    return ['verdict' => 'skipped', 'reason' => in_array($reason, ['private', 'unpinnable'], true) ? $reason : 'unsupported'];
                case 'rankforge_dns_unavailable':
                    return ['verdict' => 'skipped', 'reason' => 'dns'];
                case 'rankforge_network_unreachable':
                    return ['verdict' => 'skipped', 'reason' => 'network'];
                default:
                    // A name that does not exist, a refused or timed-out connection: the link does not work.
                    return ['verdict' => 'broken', 'status' => 'Error'];
            }
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        return ($code === 0 || $code >= 400) ? ['verdict' => 'broken', 'status' => $code ?: 'Error'] : ['verdict' => 'ok'];
    }

    /**
 * Forge Queue handler: one job of a scan. Reads the next published posts until there are enough links to check, checks
 * up to LINK_SCAN_URLS_PER_JOB of them (and no new one once LINK_SCAN_JOB_SECONDS are used), then queues the next job
 * with what is left, or ends the scan.
 *
 * @param array $payload {scan: int (the start time, the scan's id), after: int (last post read), pending: [url => [{id, title}]],
 * posts_total, posts_done, checked: int, skipped: [reason => int]}
 * @return true
 */
    public static function process_scan_batch($payload) {
        // A job queued by an older version (a list of post IDs) belongs to a scan that no longer exists.
        if (!is_array($payload) || !isset($payload['scan'])) return true;

        // Switched off (plugin deactivated) or replaced by a newer scan: not continued.
        $scan = (int) $payload['scan'];
        if ((int) get_option('rankforge_broken_links_scanning', 0) !== $scan) return true;

        $deadline    = static::scan_clock() + self::LINK_SCAN_JOB_SECONDS;
        $after       = (int) ($payload['after'] ?? 0);
        $pending     = is_array($payload['pending'] ?? null) ? $payload['pending'] : [];
        $posts_total = (int) ($payload['posts_total'] ?? 0);
        $posts_done  = (int) ($payload['posts_done'] ?? 0);
        $checked     = (int) ($payload['checked'] ?? 0);
        $skipped     = array_merge(['private' => 0, 'dns' => 0, 'network' => 0, 'unsupported' => 0, 'unpinnable' => 0], (array) ($payload['skipped'] ?? []));
        $cap         = self::LINK_SCAN_URLS_PER_JOB;
        // The addresses this scan has checked, and the broken ones among them (kept for the posts that hold them and are read later).
        $seen        = get_option('rankforge_broken_links_seen', []);
        $seen        = is_array($seen) ? $seen : [];
        $broken      = [];

        // Read posts until there are links enough for this job, or the job has read its share of posts (at least one post,
        // whatever the clock says). The ceiling is on posts: a site whose posts hold no links never fills a job with links.
        $exhausted = false;
        $read      = 0;
        $post_cap  = self::LINK_SCAN_POSTS_PER_JOB;
        while (!$exhausted && $read < $post_cap && count($pending) < $cap && ($read === 0 || static::scan_clock() < $deadline)) {
            $posts = self::next_scan_posts($after, min(self::LINK_SCAN_POSTS_PER_FETCH, $post_cap - $read));
            if (!$posts) {
                $exhausted = true;
                break;
            }
            foreach ($posts as $post) {
                $after = (int) $post->ID;
                $posts_done++;
                $read++;
                $found = self::scan_post_links($post);
                if ($found) {
                    foreach ($found['urls'] as $url) {
                        $key = self::link_key($url);
                        if (array_key_exists($key, $seen)) {
                            // Checked before in this scan: no second request, the verdict is the same for this post.
                            if ($seen[$key] !== 0) {
                                $broken[] = ['post' => $found['title'], 'post_id' => $found['id'], 'url' => $url, 'status' => $seen[$key]];
                            }
                            continue;
                        }
                        $pending[$url][] = ['id' => $found['id'], 'title' => $found['title']];
                    }
                }
                if (count($pending) >= $cap || $read >= $post_cap || static::scan_clock() >= $deadline) break;
            }
        }

        // Check the links of this job (at least one, whatever the clock says).
        $requests = 0;
        foreach (array_slice($pending, 0, $cap, true) as $url => $post_entries) {
            if ($requests > 0 && static::scan_clock() >= $deadline) break;
            unset($pending[$url]);
            $requests++;

            $verdict = self::check_scan_link($url);
            self::remember_checked($seen, $url, $verdict);
            if ($verdict['verdict'] === 'skipped') {
                $skipped[$verdict['reason']] = (int) ($skipped[$verdict['reason']] ?? 0) + 1;
                continue;
            }
            $checked++;
            if ($verdict['verdict'] === 'broken') {
                $listed = [];
                foreach ($post_entries as $entry) {
                    if (isset($listed[$entry['id']])) continue;
                    $listed[$entry['id']] = true;
                    $broken[] = ['post' => $entry['title'], 'post_id' => $entry['id'], 'url' => $url, 'status' => $verdict['status']];
                }
            }
        }

        // Merge this job's results into the transient (one job runs at a time, so nothing races).
        $existing = get_transient('rankforge_broken_links_cache');
        if (!is_array($existing)) $existing = [];
        set_transient('rankforge_broken_links_cache', array_merge($existing, $broken), WEEK_IN_SECONDS);

        $done = (int) get_option('rankforge_broken_links_batch_done', 0) + 1;

        if ($exhausted && !$pending) {
            // The last post is read and the last link checked: the scan is over.
            update_option('rankforge_broken_links_last_scan', time());
            update_option('rankforge_broken_links_total_checked', $checked);
            update_option('rankforge_broken_links_scope', self::scan_scope($posts_done, $posts_total, $checked, $skipped, time()), false);
            self::clear_scan_flags();
            return true;
        }

        update_option('rankforge_broken_links_seen', $seen, false);
        update_option('rankforge_broken_links_batch_done', $done);
        update_option('rankforge_broken_links_batch_total', $done + 1);
        update_option('rankforge_broken_links_scope', self::scan_scope($posts_done, $posts_total, $checked, $skipped, 0), false);
        $next = Forge_Queue::dispatch(self::LINK_SCAN_JOB, [
            'scan'        => $scan,
            'after'       => $after,
            'pending'     => $pending,
            'posts_total' => $posts_total,
            'posts_done'  => $posts_done,
            'checked'     => $checked,
            'skipped'     => $skipped,
        ], 'rankforge', $requests > 0 ? ['delay' => self::LINK_SCAN_PAUSE] : []);
        if (!$next) {
            // Nothing is left to carry the scan on. Not a retry of this job (it would check the same links again): the scan
            // ends here as one that did not finish, and the screen says so.
            self::stop_scan($posts_done, $posts_total, $checked, $skipped, 'queue');
        }

        return true;
    }

    /**
 * Render the branded Rank Forge header strip on every plugin admin
 * screen. Uses the real Forge brand mark from assets/logo.svg.
 */
    public function render_branded_header() {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'rankforge') === false) return;

        $version = defined('RANKFORGE_VERSION') ? RANKFORGE_VERSION : '';
        $logo    = RANKFORGE_URL . 'assets/logo.svg';
        ?>
        <div class="sf-brand-header">
            <div class="sf-brand-header__inner">
                <img class="sf-brand-header__logo" src="<?php echo esc_url($logo); ?>" alt="Rank Forge" width="40" height="40">
                <div class="sf-brand-header__text">
                    <div class="sf-brand-header__title">Rank Forge</div>
                    <div class="sf-brand-header__tagline"><?php esc_html_e('SEO that works out of the box.', 'rank-forge'); ?></div>
                </div>
                <?php if ($version): ?>
                <div class="sf-brand-header__version">v<?php echo esc_html($version); ?></div>
                <?php endif; ?>
                <?php if (class_exists('Forge_Wporg_Disabled_Credits')) { Forge_Wporg_Disabled_Credits::render_chip_in_header(); } ?>
            </div>
        </div>
        <?php
    }

    public function add_body_class($classes) {
        $screen = get_current_screen();
        if ($screen && (strpos($screen->id, 'rankforge') !== false)) {
            $classes .= ' forge-admin sf-admin';
        }
        if ($screen && strpos($screen->id, 'forge-suite') !== false) {
            $classes .= ' forge-admin';
        }
        return $classes;
    }

    public function admin_menu() {
        // Forge Suite: unified dashboard
        if (class_exists('Forge_Suite_Dashboard')) {
            Forge_Suite_Dashboard::maybe_register_menu();
        }

        add_menu_page(__('Rank Forge', 'rank-forge'), __('Rank Forge', 'rank-forge'), 'manage_options', 'rankforge', [RANKFORGE_Dashboard::instance(), 'render'], 'dashicons-chart-line', 29);
        // Screens implemented in the separate add-on (RANKFORGE_GSC,
        // RANKFORGE_Analytics, RANKFORGE_Site_Audit, RANKFORGE_AI_Client) are
        // registered through $addon_page: the callback runs when the class that
        // renders the screen is loaded, otherwise the page says which add-on
        // carries it. Callbacks are closures so no instance call fires during
        // admin_menu on a site without the add-on. The test is the class, never
        // the licence: a licence check reads as a lock over shipped code even
        // where the call can only ever return true (wp.org review, Rank Forge
        // T5), and screens that ship here (Redirects, Broken Links, Local SEO)
        // are registered directly.
        $addon_page = function ($impl_class, $feature, $callback) {
            return function () use ($impl_class, $feature, $callback) {
                if (class_exists($impl_class)) {
                    call_user_func($callback);
                } else {
                    $this->render_addon_screen($feature);
                }
            };
        };

        // sidebar restructure (2026-05-05). Replaces the previous
        // 4 visible parents (Dashboard / Performance / Content /
        // Redirects) with the hub model the tester requested:

        // 1 Dashboard — standalone
        // 2 Analytics — hub (sub-tabs: Performance · Analytics & Traffic · Indexing)
        // 3 Content — hub (sub-tabs: Optimizer · Content Brief · Content Decay)
        // 4 Tools — hub (sub-tabs: Redirects · Broken Links · Local SEO)
        // 5 Migration — standalone (registered in class-migration.php)
        // 6 Settings — standalone
        // 7 License — added by another plugin's SDK, if any
        // 8 Contact Us — added by another plugin's SDK, if any

        // Hub parents are NEW slugs (`rankforge-analytics-hub`,
        // `rankforge-content-hub`, `rankforge-tools-hub`) that route to
        // the first sub-tab via render_hub. Existing slugs
        // (`rankforge-rankings`, `rankforge-audit`, `rankforge-decay`,
        // `rankforge-analytics`, `rankforge-brief`, `rankforge-broken`,
        // `rankforge-local`, `rankforge-redirects`) stay registered so
        // deep links keep working — they're hidden from the sidebar
        // by `hide_grouped_sidebar_items` and reached only through
        // the in-page hub tab strip.
        // the Analytics and Content hubs are 100% Pro features, so
        // flag them in the sidebar with a PRO chip for Free users (no chip once
        // the gating capability is available). Tools is mixed (Redirects/Local
        // SEO are Free) so it stays unbadged. The chip is appended to the
        // MENU title only — the page title stays clean.
        $pro_chip = ' <span style="display:inline-block;background:#fff4e5;color:#b45309;border:1px solid #fcd9a8;border-radius:3px;font-size:9px;font-weight:700;letter-spacing:.4px;line-height:1.5;padding:0 4px;vertical-align:middle;text-transform:uppercase;">PRO</span>';
        // The chip marks a hub whose Pro screens are not installed, so it follows
        // the implementing classes (both live in the separate Pro add-on) rather
        // than a licence call — a badge driven by a licence would be advertising a
        // lock over code, and the code simply is not here.
        $analytics_menu = __('Analytics', 'rank-forge') . (class_exists('RANKFORGE_GSC')        ? '' : $pro_chip);
        $content_menu   = __('Content', 'rank-forge')   . (class_exists('RANKFORGE_Site_Audit') ? '' : $pro_chip);
        add_submenu_page('rankforge', __('Dashboard', 'rank-forge'),  __('Dashboard', 'rank-forge'),  'manage_options', 'rankforge',                  [RANKFORGE_Dashboard::instance(), 'render'], 1);
        add_submenu_page('rankforge', __('Analytics', 'rank-forge'),  $analytics_menu,              'manage_options', 'rankforge-analytics-hub',    $addon_page('RANKFORGE_GSC', 'gsc', [$this, 'render_hub_analytics']), 2);
        add_submenu_page('rankforge', __('Content', 'rank-forge'),    $content_menu,                'manage_options', 'rankforge-content-hub',      $addon_page('RANKFORGE_Site_Audit', 'site_audit', [$this, 'render_hub_content']),   3);
        add_submenu_page('rankforge', __('Tools', 'rank-forge'),      __('Tools', 'rank-forge'),      'manage_options', 'rankforge-tools-hub',        [$this, 'render_hub_tools'],     4);
        add_submenu_page('rankforge', __('Settings', 'rank-forge'),   __('Settings', 'rank-forge'),   'manage_options', 'rankforge-settings',         [RANKFORGE_Admin::instance(), 'render_settings'], 99);

        // Support — external link to the Avakode support desk (opens in a new tab).
        if (class_exists('Forge_Support_Link')) {
            Forge_Support_Link::add_menu('rankforge');
        }

        // Sub-tab pages — registered with a real parent_slug so
        // get_admin_page_parent finds them in $submenu['rankforge'] and
        // the Rank Forge top-level stays highlighted on every page.
        // Visibility is hidden via `hide_grouped_sidebar_items` below.
        add_submenu_page('rankforge', __('Performance', 'rank-forge'),         __('Performance', 'rank-forge'),         'manage_options', 'rankforge-rankings',  $addon_page('RANKFORGE_GSC', 'gsc', [$this, 'render_rankings_page']));
        add_submenu_page('rankforge', __('Optimizer', 'rank-forge'),           __('Optimizer', 'rank-forge'),           'manage_options', 'rankforge-audit',     $addon_page('RANKFORGE_Site_Audit', 'site_audit', [$this, 'render_audit_page']));
        add_submenu_page('rankforge', __('Redirects', 'rank-forge'),           __('Redirects', 'rank-forge'),           'manage_options', 'rankforge-redirects', function () { RANKFORGE_Redirects::instance()->render_page(); });
        add_submenu_page('rankforge', __('Content Decay', 'rank-forge'),       __('Content Decay', 'rank-forge'),       'manage_options', 'rankforge-decay',     $addon_page('RANKFORGE_GSC', 'gsc', [$this, 'render_decay_page']));
        add_submenu_page('rankforge', __('Analytics & Traffic', 'rank-forge'), __('Analytics & Traffic', 'rank-forge'), 'manage_options', 'rankforge-analytics', $addon_page('RANKFORGE_Analytics', 'gsc', function () { if (class_exists('RANKFORGE_Analytics')) { RANKFORGE_Analytics::instance()->render_page(); } }));
        // Gated on RANKFORGE_AI_Client because that is the class render_brief_page
        // actually needs — /brief/generate calls its generate_content_brief.
        add_submenu_page('rankforge', __('Content Brief', 'rank-forge'),       __('Content Brief', 'rank-forge'),       'manage_options', 'rankforge-brief',     $addon_page('RANKFORGE_AI_Client', 'content_brief', [$this, 'render_brief_page']));
        add_submenu_page('rankforge', __('Broken Links', 'rank-forge'),        __('Broken Links', 'rank-forge'),        'manage_options', 'rankforge-broken',    [$this, 'render_broken_links_page']);
        add_submenu_page('rankforge', __('Local SEO', 'rank-forge'),           __('Local SEO', 'rank-forge'),           'manage_options', 'rankforge-local',     [$this, 'render_local_page']);

        // Indexing (Google Indexing API) is the add-on's: its page is registered
        // by RANKFORGE_Indexing (in rankforge-pro) at admin_menu priority 20 —
        // not here, and not by asking whether that class is loaded (see
        // register_indexing_fallback).
    }

    /**
 * Give the Indexing tab of the Analytics hub a page when nobody registered one.
 *
 * The page is the add-on's, registered by RANKFORGE_Indexing at admin_menu
 * priority 20. That class is loaded whenever the add-on is, but its
 * constructor returns before hooking anything on a site whose licence does
 * not let it start (never entered, expired, revoked), so "the class exists"
 * never meant "the page exists": the tab stayed and opened WordPress's "Sorry,
 * you are not allowed to access this page." (2026-05-29: Free-only sites;
 * 2026-10-06: the add-on without a licence.) What decides here is the
 * submenu itself, after the add-on has had its turn: when the page is
 * registered the core adds nothing (a second one would draw twice), when it
 * is not the core registers the screen that says which add-on carries it —
 * the same screen every other add-on page shows on a site without the
 * add-on, and no word about licences.
 */
    public function register_indexing_fallback() {
        if ($this->submenu_has_page('rankforge-indexing')) {
            return;
        }
        add_submenu_page('rankforge', __('Indexing', 'rank-forge'), __('Indexing', 'rank-forge'), 'manage_options', 'rankforge-indexing', function () {
            $this->render_addon_screen('gsc');
        });
    }

    /**
 * Whether a page with this slug is registered under the Rank Forge menu.
 *
 * @param string $slug Submenu slug.
 * @return bool
 */
    private function submenu_has_page($slug) {
        global $submenu;
        foreach ((array) ($submenu['rankforge'] ?? []) as $item) {
            if (isset($item[2]) && $item[2] === $slug) {
                return true;
            }
        }
        return false;
    }

    /**
 * hub-parent pages dispatch to the first sub-tab's
 * renderer so the user lands on a real page (not an empty hub)
 * when they click "Analytics" / "Content" / "Tools" in the WP
 * sidebar. The tab strip across the top still shows ONLY this
 * hub's siblings (rendered by render_*_page via the existing
 * `RANKFORGE_Admin_Tabs::render` call).
 */
    public function render_hub_analytics() {
        // Performance is the canonical landing for the Analytics hub.
        $this->render_rankings_page();
    }
    public function render_hub_content() {
        // Optimizer (formerly the standalone "Content" page / audit).
        $this->render_audit_page();
    }
    public function render_hub_tools() {
        // Redirects is the canonical landing for the Tools hub; the manager
        // ships in this plugin, so the fallback is only for a broken install.
        if (class_exists('RANKFORGE_Redirects')) {
            RANKFORGE_Redirects::instance()->render_page();
        } else {
            $this->render_addon_screen('redirects');
        }
    }

    /**
 * Hide the Performance / Content sub-pages from the WP sidebar via
 * CSS. They stay registered in $submenu so get_admin_page_parent
 * resolves their parent to "rankforge" and the entire Rank Forge
 * submenu stays expanded with the parent highlighted across every
 * page in the two groups. Indexing's own registration uses the same
 * pattern.
 */
    public function hide_grouped_sidebar_items() {
        // hide every sub-tab slug from the sidebar. They stay
        // registered (so deep links + parent highlighting work) and are
        // reached only through the hub's top-tab strip.
        $hidden = [
            // Sub-tabs (each routed through one of the 3 hubs).
            'rankforge-rankings',  'rankforge-analytics',                       // Analytics hub
            'rankforge-audit',     'rankforge-brief',     'rankforge-decay',     // Content hub
            'rankforge-redirects', 'rankforge-broken',    'rankforge-local',     // Tools hub
            // Indexing is an Analytics tab; its own submenu entry is hidden
            // and reached through the Analytics tab strip.
            'rankforge-indexing',
        ];
        $selectors = [];
        foreach ($hidden as $slug) {
            // Hide the wrapping <li> via :has — supported by all
            // current evergreen browsers + Safari 15.4+. WP admin runs
            // on the user's browser, so this is safe.
            $selectors[] = '#toplevel_page_rankforge .wp-submenu li:has(> a[href$="page=' . $slug . '"])';
        }
        RANKFORGE_Inline_Assets::style(
            'rankforge-hide-grouped-submenus',
            implode(',', $selectors) . '{display:none !important;}'
        );
    }

    /**
 * Final pass over the sidebar after other plugins' SDKs have added their
 * own pages. Brings them into canonical order:
 *
 * 1 Dashboard · 2 Performance · 3 Content · 4 Redirects ·
 * 5 Migration · 6 Contact Us · 7 License · 8 Settings (always last)
 *
 * Slug-based mapping covers items we register; SDK items are
 * matched by visible label (License / Contact Us / Pricing / Account /
 * Affiliation) since their slugs are version-dependent.
 */
    /**
 * Snapshot $submenu['rankforge'] after every Rank Forge page has registered
 * (core admin_menu @10, migration @20, license @99) but before the
 * licensing-SDK menu hook of another plugin runs at its much higher internal
 * priority. Used by restore_submenu to undo that SDK wiping the array.
 */
    public function snapshot_submenu() {
        global $submenu;
        if (!empty($submenu['rankforge'])) {
            $this->submenu_snapshot = $submenu['rankforge'];
        }
    }

    /**
 * Restore the submenu if a later admin_menu hook (a licensing-SDK menu
 * integration of another plugin) emptied $submenu['rankforge']. Without this, every Rank Forge
 * sub-page 403s on multi-Forge-plugin sites because get_admin_page_parent
 * can't resolve the parent. The pages themselves are still registered in
 * $_registered_pages, so restoring the array is sufficient. Runs just
 * before reorder_submenu (PHP_INT_MAX) so the restored items get sorted.
 */
    public function restore_submenu() {
        global $submenu;
        if (empty($submenu['rankforge']) && !empty($this->submenu_snapshot)) {
            $submenu['rankforge'] = $this->submenu_snapshot;
        }
    }

    /**
 * A screen the separate Rank Forge Pro plugin implements, on a site
 * without it: what the screen is and where it comes from — no locked
 * controls, no plan, no price (wp.org Guideline 5 allows naming a feature
 * of a separate plugin, not shipping a disabled one).
 *
 * @param string $feature Add-on feature slug the screen belongs to.
 */
    public function render_addon_screen($feature) {
        $titles = [
            'gsc'           => __('Google Search Console', 'rank-forge'),
            'site_audit'    => __('Site Audit', 'rank-forge'),
            'content_brief' => __('Content Brief', 'rank-forge'),
            'redirects'     => __('Redirects', 'rank-forge'),
        ];
        $title = $titles[$feature] ?? __('Rank Forge Pro', 'rank-forge');
        ?>
        <div class="wrap rankforge-wrap">
            <?php if (class_exists('RANKFORGE_Admin_Tabs')) { RANKFORGE_Admin_Tabs::render(); } ?>
            <div class="sf-card sf-addon-screen" style="max-width:580px;margin:40px auto;padding:40px 24px;text-align:center;">
                <h2 style="margin:0 0 8px;font-size:22px;font-weight:700;"><?php echo esc_html($title); ?></h2>
                <p style="margin:0 0 20px;color:#64748b;font-size:15px;line-height:1.6;"><?php esc_html_e('This screen is part of Rank Forge Pro, a separate plugin. Everything else on this site keeps working without it.', 'rank-forge'); ?></p>
                <a href="https://rankforgewp.com/" target="_blank" rel="noopener" class="button"><?php esc_html_e('About Rank Forge Pro', 'rank-forge'); ?></a>
            </div>
        </div>
        <?php
    }

    /**
 * PRO chips on the sidebar entries whose screens the add-on renders, when
 * its class is not loaded — presence of the add-on, never a licence (it
 * lived in the License screen class until 1.1.12, which moved to Rank Forge
 * Pro; the chips stay here so a site without the add-on still sees them).
 */
    public function add_addon_badges_to_menu() {
        global $submenu;

        if (empty($submenu['rankforge'])) {
            return;
        }

        // The same test the tab strip (RANKFORGE_Admin_Tabs::render) and the
        // screens themselves use: a page is chipped only when the add-on class
        // that renders it is not loaded. A free-core page (Redirects, Broken
        // Links, Local SEO — shipped in this download, open with no gate) names
        // no class and can never drift back into a hand-kept "these are Pro"
        // list, and the menu never asks the licence.
        $addon_classes = [
            'rankforge-rankings' => 'RANKFORGE_GSC',
            'rankforge-decay'    => 'RANKFORGE_GSC',
            'rankforge-brief'    => 'RANKFORGE_AI_Client',
            'rankforge-audit'    => 'RANKFORGE_Site_Audit',
        ];

        // Canonical Forge Suite sidebar PRO badge — thin orange chip.
        // Same shape across all 4 plugins (FieldForge / FormForge /
        // LangForge / RankForge) so the visual language stays consistent.
        $badge = ' <span style="display:inline-block;background:#fff4e5;color:#b45309;border:1px solid #fcd9a8;border-radius:3px;font-size:10px;font-weight:700;padding:1px 5px;letter-spacing:.4px;text-transform:uppercase;line-height:1;vertical-align:middle;margin-left:4px;">PRO</span>';

        foreach ($submenu['rankforge'] as &$item) {
            $addon_class = isset($item[2]) ? ($addon_classes[$item[2]] ?? '') : '';
            if ($addon_class !== '' && !class_exists($addon_class)) {
                $item[0] .= $badge;
            }
        }
    }

    public function reorder_submenu() {
        global $submenu;
        if (empty($submenu['rankforge'])) return;

        // canonical sidebar order:
        // 10 Dashboard · 20 Analytics · 30 Content · 40 Tools ·
        // 50 Migration · 60 Contact Us · 70 the add-on's own screens · 80 Settings

        // Sub-tab slugs (rankings/audit/decay/analytics/brief/broken/
        // local/redirects) get pos=999 so they sort last among visible
        // items — but they're already hidden via CSS in
        // hide_grouped_sidebar_items, so the sort just keeps the
        // submenu array tidy.
        $sorted = [];
        foreach ($submenu['rankforge'] as $idx => $item) {
            $slug  = isset($item[2]) ? (string) $item[2] : '';
            $title = isset($item[0]) ? strtolower(wp_strip_all_tags((string) $item[0])) : '';
            $pos   = 500 + $idx; // unknowns float to the bottom in registration order.

            if ($slug === 'rankforge')                                                               $pos = 10;
            elseif ($slug === 'rankforge-analytics-hub')                                             $pos = 20;
            elseif ($slug === 'rankforge-content-hub')                                               $pos = 30;
            elseif ($slug === 'rankforge-tools-hub')                                                 $pos = 40;
            elseif (strpos($slug, 'migration') !== false || strpos($title, 'migrat') !== false)     $pos = 50;
            elseif (strpos($title, 'contact') !== false || strpos($title, 'support') !== false)    $pos = 60;
            // Screens the add-on adds after Contact Us name themselves.
            elseif (in_array($slug, (array) apply_filters('rankforge/submenu_tail_slugs', []), true)) $pos = 70;
            elseif ($slug === 'rankforge-settings')                                                  $pos = 80;
            // Sub-tabs (still registered for deep links; hidden via CSS).
            elseif (in_array($slug, ['rankforge-rankings','rankforge-audit','rankforge-redirects',
                                      'rankforge-decay','rankforge-analytics','rankforge-brief',
                                      'rankforge-broken','rankforge-local','rankforge-indexing'], true)) $pos = 900;

            $sorted[] = ['pos' => $pos, 'idx' => $idx, 'item' => $item];
        }
        usort($sorted, function ($a, $b) {
            if ($a['pos'] !== $b['pos']) return $a['pos'] - $b['pos'];
            return $a['idx'] - $b['idx'];
        });
        $submenu['rankforge'] = array_map(function ($s) { return $s['item']; }, $sorted);
    }

    /**
 * Keep the consolidated sidebar item highlighted when the user is on
 * a hidden sub-page reached through the in-page tabs. Without this
 * filter, navigating from "Performance" → Content Decay tab would
 * un-highlight everything in the Rank Forge sidebar block.
 */
    public function highlight_group_parent($submenu_file) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin UI state, no data mutation.
        $current = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

        // highlight the right hub parent in the sidebar when
        // the user is on a sub-tab page. The hub parent slug is the
        // canonical "current" item for every sub-tab in that hub.
        if (class_exists('RANKFORGE_Admin_Tabs')) {
            $hubs = RANKFORGE_Admin_Tabs::hubs();
            foreach ($hubs as $hub) {
                foreach ($hub['tabs'] as $tab) {
                    if ($tab['slug'] === $current) {
                        return $hub['parent'];
                    }
                }
            }
        }

        return $submenu_file;
    }

    /**
 * Rank Tracking page
 */
    public function render_rankings_page() {
        // RANKFORGE_GSC ships in the separate add-on, not in this package: the
        // screen asks for it itself rather than trusting whoever routed here.
        if (!class_exists('RANKFORGE_GSC')) {
            $this->render_addon_screen('gsc');
            return;
        }
        $gsc = RANKFORGE_GSC::instance();
        $connected = $gsc->is_connected();
        $rankings = get_option('rankforge_gsc_rankings_cache', []);
        $last_sync = get_option('rankforge_gsc_last_sync', 0);
        // Where the add-on's background load stands (null: an add-on that does not say).
        // A table loaded for another property is not this property's data.
        $gsc_sync = RANKFORGE_Gsc_Sync_Notice::view_for_screen($gsc, $connected);
        if (!RANKFORGE_Gsc_Sync_Notice::has_data($gsc_sync)) {
            $rankings  = [];
            $last_sync = 0;
        }
        // Big Four + Striking Distance + Smart Insights — cached on Rankings page load.
        $totals        = $connected ? $gsc->get_site_totals(28, true) : null;
        $striking      = $connected ? $gsc->get_striking_distance_keywords(28, 20) : [];
        $cannibalized  = $connected ? $gsc->detect_cannibalization(28, 10) : [];
        $ctr_anomalies = $connected ? $gsc->detect_ctr_anomalies(28, 10) : [];
        $winners_losers= $connected ? $gsc->get_winners_losers(7, 5) : ['winners' => [], 'losers' => []];
        // Intent classification opt-in — AI-backed, cached 6h. Toggle via `?intent=1` so
        // the first Rankings visit after connect doesn't burn credits unexpectedly.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin UI state, no data mutation.
        $intent_on     = !empty($_GET['intent']);
        $by_intent     = ($connected && $intent_on) ? $gsc->classify_queries_by_intent(28, 30) : [];
        ?>
        <div class="wrap sf-admin">
            <?php RANKFORGE_Admin_Tabs::render('rankforge-rankings'); ?>
            <?php do_action('rankforge/admin_screen_top', 'rankforge-rankings'); ?>
            <h1><?php esc_html_e('Keyword Rank Tracking', 'rank-forge'); ?><?php Forge_Docs_Link::render('rankforge', 'google-search-console-integration-pro', __('Rankings via GSC', 'rank-forge'), __('How rank data is pulled from Google Search Console and updated daily.', 'rank-forge')); ?></h1>

            <?php if (!$connected && ($gsc_sync['status'] ?? '') === 'unavailable'): ?>
            <?php // The licence does not include the data: connecting Google would lead nowhere, so the reason and the licence page stand in for the Connect card. ?>
            <?php RANKFORGE_Gsc_Sync_Notice::render($gsc_sync); ?>
            <?php elseif (!$connected): ?>
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:32px;text-align:center;margin:20px 0;max-width:600px;">
                <span class="dashicons dashicons-chart-line" style="font-size:48px;width:48px;height:48px;color:#e2e8f0;margin-bottom:12px;display:block;"></span>
                <h2 style="margin:0 0 8px;"><?php esc_html_e('Connect Google Search Console', 'rank-forge'); ?></h2>
                <p style="color:#64748b;margin:0 0 16px;"><?php esc_html_e('Track your keyword rankings, clicks, and positions — free via Google Search Console API.', 'rank-forge'); ?></p>
                <?php
                // The hint names the screen that has the Connect Google button in this build
                // (deep-linked the Integrations tab; the wordpress.org build has no button there).
                $google_place = RANKFORGE_Google_Connect_Place::get();
                ?>
                <p style="color:#94a3b8;font-size:14px;"><?php echo esc_html($google_place['hint']); ?></p>
                <a href="<?php echo esc_url($google_place['url']); ?>" class="button button-primary"><?php echo esc_html($google_place['button']); ?></a>
            </div>
            <?php else: ?>

            <div style="display:flex;gap:12px;align-items:center;margin:16px 0;flex-wrap:wrap;">
                <span style="font-size:14px;color:#059669;">&#10003;
                    <?php
                    $gsc_email = RANKFORGE_GSC::get_connected_email();
                    if ($gsc_email !== '') {
                        printf(
                            /* translators: %s = Google account email used to connect */
                            esc_html__('Connected as %s', 'rank-forge'),
                            esc_html($gsc_email)
                        );
                    } else {
                        esc_html_e('Connected to Google Search Console', 'rank-forge');
                    }
                    ?>
                </span>
                <?php if ($last_sync): ?>
                <?php /* translators: %s: last sync date/time */ ?>
                <span style="font-size:14px;color:#94a3b8;"><?php printf(esc_html__('Last synced: %s', 'rank-forge'), esc_html( date_i18n('M j, H:i', $last_sync) )); ?></span>
                <?php endif; ?>
                <?php // Where the add-on loads nothing, Refresh would start nothing: the notice below says why instead. ?>
                <?php if (($gsc_sync['status'] ?? '') !== 'unavailable'): ?>
                <button type="button" class="button" id="sf-gsc-refresh" style="font-size:14px;padding:4px 12px;">
                    <span class="dashicons dashicons-update" style="font-size:14px;width:14px;height:14px;vertical-align:text-bottom;"></span>
                    <?php esc_html_e('Refresh', 'rank-forge'); ?>
                </button>
                <?php endif; ?>
            </div>

            <?php RANKFORGE_Gsc_Sync_Notice::render($gsc_sync); ?>

            <?php if ($totals && isset($totals['current'])):
                $cur = $totals['current'];
                $prv = $totals['previous'] ?? null;
                $d   = $totals['delta'] ?? null;
                $arrow = function($val, $inverse = false) {
                    if ($val === null) return ['', '#94a3b8'];
                    $good = $inverse ? $val < 0 : $val > 0;
                    if ($val == 0) return ['→', '#94a3b8'];
                    return [($good ? '↑' : '↓'), ($good ? '#059669' : '#dc2626')];
                };
            ?>
            <div class="sf-gsc-kpi-grid" aria-label="Big Four metrics vs. previous 28 days">
                <?php
                $cards = [
                    ['label' => __('Total clicks',      'rank-forge'), 'value' => number_format_i18n((int)$cur['clicks']),       'delta' => $d['clicks']      ?? null, 'suffix' => '%',  'inverse' => false],
                    ['label' => __('Total impressions', 'rank-forge'), 'value' => number_format_i18n((int)$cur['impressions']),  'delta' => $d['impressions'] ?? null, 'suffix' => '%',  'inverse' => false],
                    ['label' => __('Average CTR',       'rank-forge'), 'value' => ((float)$cur['ctr']) . '%',                     'delta' => $d['ctr']         ?? null, 'suffix' => '%',  'inverse' => false],
                    // Position: lower is better. delta here is positions gained (prev - cur).
                    ['label' => __('Average position',  'rank-forge'), 'value' => number_format((float)$cur['position'], 1),     'delta' => $d['position']    ?? null, 'suffix' => '',   'inverse' => false],
                ];
                foreach ($cards as $i => $card):
                    list($arrow_char, $arrow_color) = $arrow($card['delta'], $card['inverse']);
                ?>
                <div class="sf-gsc-kpi">
                    <div class="sf-gsc-kpi-label"><?php echo esc_html($card['label']); ?></div>
                    <div class="sf-gsc-kpi-value"><?php echo esc_html($card['value']); ?></div>
                    <?php if ($card['delta'] !== null): ?>
                    <div class="sf-gsc-kpi-delta" style="color:<?php echo esc_attr($arrow_color); ?>;">
                        <?php echo esc_html($arrow_char . ' ' . ($card['delta'] >= 0 ? '+' : '') . $card['delta'] . $card['suffix']); ?>
                        <span class="sf-gsc-kpi-vs"><?php esc_html_e('vs. prev 28d', 'rank-forge'); ?></span>
                    </div>
                    <?php else: ?>
                    <div class="sf-gsc-kpi-delta" style="color:#94a3b8;"><?php esc_html_e('No prior data', 'rank-forge'); ?></div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($striking)): ?>
            <div class="sf-gsc-card sf-gsc-striking">
                <div class="sf-gsc-card-head">
                    <h2 style="margin:0;font-size:16px;"><span class="dashicons dashicons-performance" style="color:#FF6B35;"></span> <?php esc_html_e('Striking distance keywords', 'rank-forge'); ?></h2>
                    <span class="sf-gsc-card-hint"><?php esc_html_e('Positions 11–15. Small on-page tweaks can push these into the top 10.', 'rank-forge'); ?></span>
                </div>
                <table class="widefat striped sf-gsc-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Keyword', 'rank-forge'); ?></th>
                            <th><?php esc_html_e('Landing page', 'rank-forge'); ?></th>
                            <th style="width:80px;text-align:center;"><?php esc_html_e('Position', 'rank-forge'); ?></th>
                            <th style="width:100px;text-align:center;"><?php esc_html_e('Impressions', 'rank-forge'); ?></th>
                            <th style="width:80px;text-align:center;"><?php esc_html_e('Clicks', 'rank-forge'); ?></th>
                            <th style="width:70px;text-align:center;"><?php esc_html_e('CTR', 'rank-forge'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($striking as $row): $short = preg_replace('#^https?://[^/]+#', '', $row['page'] ?: ''); ?>
                        <tr>
                            <td><strong><?php echo esc_html($row['keyword']); ?></strong></td>
                            <td><a href="<?php echo esc_url($row['page']); ?>" target="_blank" style="font-size:13px;color:#334155;"><?php echo esc_html($short ?: $row['page']); ?></a></td>
                            <td style="text-align:center;"><span style="font-weight:700;color:#d97706;"><?php echo esc_html( $row['position'] ); ?></span></td>
                            <td style="text-align:center;"><?php echo esc_html( number_format_i18n($row['impressions']) ); ?></td>
                            <td style="text-align:center;"><?php echo esc_html( $row['clicks'] ); ?></td>
                            <td style="text-align:center;"><?php echo esc_html( $row['ctr'] ); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <?php if (!empty($cannibalized)): ?>
            <div class="sf-gsc-card">
                <div class="sf-gsc-card-head">
                    <h2 style="margin:0;font-size:16px;"><span class="dashicons dashicons-groups" style="color:#DC2626;"></span> <?php esc_html_e('Keyword cannibalization', 'rank-forge'); ?></h2>
                    <span class="sf-gsc-card-hint"><?php esc_html_e('Queries where two or more of your pages compete against each other.', 'rank-forge'); ?></span>
                </div>
                <?php foreach ($cannibalized as $c): ?>
                <div style="padding:10px 0;border-bottom:1px solid #f1f5f9;">
                    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:10px;flex-wrap:wrap;">
                        <strong style="font-size:14px;"><?php echo esc_html($c['query']); ?></strong>
                        <?php // Each count is a phrase in the form of its own number; the separator is not a word. ?>
                        <span style="font-size:12px;color:#64748b;"><?php echo esc_html(implode(' · ', [
                            /* translators: %d: number of pages of this site that compete for one search query */
                            sprintf(_n('%d page', '%d pages', count($c['pages']), 'rank-forge'), count($c['pages'])),
                            /* translators: %s: number of search impressions (Google Search Console), already formatted */
                            sprintf(_n('%s impression', '%s impressions', (int) $c['total_impressions'], 'rank-forge'), number_format_i18n($c['total_impressions'])),
                            /* translators: %s: number of clicks from search results (Google Search Console), already formatted */
                            sprintf(_n('%s click', '%s clicks', (int) $c['total_clicks'], 'rank-forge'), number_format_i18n($c['total_clicks'])),
                        ])); ?></span>
                    </div>
                    <ul style="margin:6px 0 0 20px;padding:0;font-size:13px;color:#334155;">
                        <?php foreach ($c['pages'] as $p): $short = preg_replace('#^https?://[^/]+#', '', $p['page']); ?>
                        <li style="padding:2px 0;">
                            <a href="<?php echo esc_url($p['page']); ?>" target="_blank" style="color:#334155;text-decoration:none;"><?php echo esc_html($short); ?></a>
                            — <span style="color:#94a3b8;"><?php echo esc_html(implode(' · ', [
                                /* translators: %s: position number */
                                sprintf(__('pos %s', 'rank-forge'), $p['position']),
                                /* translators: %s: number of search impressions, already formatted. "imp" is short for impressions, as narrow as this list needs: the English abbreviation does not change, give it the form of the number in your language. */
                                sprintf(_n('%s imp', '%s imp', (int) $p['impressions'], 'rank-forge'), number_format_i18n($p['impressions'])),
                                /* translators: %s: number of clicks from search results (Google Search Console), already formatted */
                                sprintf(_n('%s click', '%s clicks', (int) $p['clicks'], 'rank-forge'), $p['clicks']),
                            ])); ?></span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($ctr_anomalies)): ?>
            <div class="sf-gsc-card">
                <div class="sf-gsc-card-head">
                    <h2 style="margin:0;font-size:16px;"><span class="dashicons dashicons-visibility" style="color:#D97706;"></span> <?php esc_html_e('CTR anomalies (Top-3 with low CTR)', 'rank-forge'); ?></h2>
                    <span class="sf-gsc-card-hint"><?php esc_html_e('Great ranking, weak snippet. Rewrite titles / descriptions on these pages.', 'rank-forge'); ?></span>
                </div>
                <table class="widefat striped sf-gsc-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Keyword', 'rank-forge'); ?></th>
                            <th><?php esc_html_e('Landing page', 'rank-forge'); ?></th>
                            <th style="width:70px;text-align:center;"><?php esc_html_e('Position', 'rank-forge'); ?></th>
                            <th style="width:80px;text-align:center;"><?php esc_html_e('CTR', 'rank-forge'); ?></th>
                            <th style="width:100px;text-align:center;"><?php esc_html_e('Benchmark', 'rank-forge'); ?></th>
                            <th style="width:100px;text-align:center;"><?php esc_html_e('Impressions', 'rank-forge'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($ctr_anomalies as $row): $short = preg_replace('#^https?://[^/]+#', '', $row['page']); ?>
                        <tr>
                            <td><strong><?php echo esc_html($row['query']); ?></strong></td>
                            <td><a href="<?php echo esc_url($row['page']); ?>" target="_blank" style="font-size:13px;color:#334155;"><?php echo esc_html($short); ?></a></td>
                            <td style="text-align:center;color:#059669;font-weight:700;"><?php echo esc_html( $row['position'] ); ?></td>
                            <td style="text-align:center;color:#dc2626;font-weight:700;"><?php echo esc_html( $row['ctr'] ); ?>%</td>
                            <td style="text-align:center;color:#94a3b8;"><?php echo esc_html( $row['benchmark'] ); ?>%<br><small>(-<?php echo esc_html( $row['gap_percent'] ); ?>%)</small></td>
                            <td style="text-align:center;"><?php echo esc_html( number_format_i18n($row['impressions']) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <?php if (!empty($winners_losers['winners']) || !empty($winners_losers['losers'])): ?>
            <div class="sf-gsc-wl-grid">
                <div class="sf-gsc-card">
                    <div class="sf-gsc-card-head">
                        <h2 style="margin:0;font-size:16px;color:#059669;"><span class="dashicons dashicons-chart-line" style="color:#059669;"></span> <?php esc_html_e('Winners (last 7 days vs prior 7)', 'rank-forge'); ?></h2>
                    </div>
                    <?php if (empty($winners_losers['winners'])): ?>
                    <p style="color:#94a3b8;font-size:13px;margin:8px 0 0;"><?php esc_html_e('No notable gainers this week.', 'rank-forge'); ?></p>
                    <?php else: foreach ($winners_losers['winners'] as $w): ?>
                    <div style="padding:8px 0;border-bottom:1px solid #f1f5f9;font-size:13px;">
                        <?php if ($w['post_id']): ?>
                        <a href="<?php echo esc_url(get_edit_post_link($w['post_id'])); ?>" style="color:#0f172a;font-weight:500;text-decoration:none;"><?php echo esc_html($w['title']); ?></a>
                        <?php else: ?>
                        <span style="color:#0f172a;font-weight:500;"><?php echo esc_html($w['title']); ?></span>
                        <?php endif; ?>
                        <div style="color:#059669;margin-top:2px;">
                            +<?php echo esc_html( number_format_i18n($w['click_change']) ); ?> <?php esc_html_e('clicks', 'rank-forge'); ?>
                            <?php if ($w['click_pct'] !== null): ?>(<?php echo esc_html( ($w['click_pct'] >= 0 ? '+' : '') . $w['click_pct'] ); ?>%)<?php else: ?>(<?php esc_html_e('new', 'rank-forge'); ?>)<?php endif; ?>
                            <span style="color:#94a3b8;"> · <?php printf( /* translators: %s: position number */ esc_html__('pos %s', 'rank-forge'), esc_html( $w['position_now'] ) ); ?></span>
                        </div>
                    </div>
                    <?php endforeach; endif; ?>
                </div>
                <div class="sf-gsc-card">
                    <div class="sf-gsc-card-head">
                        <h2 style="margin:0;font-size:16px;color:#dc2626;"><span class="dashicons dashicons-chart-bar" style="color:#dc2626;transform:scaleY(-1);"></span> <?php esc_html_e('Losers (last 7 days vs prior 7)', 'rank-forge'); ?></h2>
                    </div>
                    <?php if (empty($winners_losers['losers'])): ?>
                    <p style="color:#94a3b8;font-size:13px;margin:8px 0 0;"><?php esc_html_e('No notable drops this week.', 'rank-forge'); ?></p>
                    <?php else: foreach ($winners_losers['losers'] as $l): ?>
                    <div style="padding:8px 0;border-bottom:1px solid #f1f5f9;font-size:13px;">
                        <?php if ($l['post_id']): ?>
                        <a href="<?php echo esc_url(get_edit_post_link($l['post_id'])); ?>" style="color:#0f172a;font-weight:500;text-decoration:none;"><?php echo esc_html($l['title']); ?></a>
                        <?php else: ?>
                        <span style="color:#0f172a;font-weight:500;"><?php echo esc_html($l['title']); ?></span>
                        <?php endif; ?>
                        <div style="color:#dc2626;margin-top:2px;">
                            <?php echo esc_html( number_format_i18n($l['click_change']) ); ?> <?php esc_html_e('clicks', 'rank-forge'); ?>
                            <?php if ($l['click_pct'] !== null): ?>(<?php echo esc_html( $l['click_pct'] ); ?>%)<?php endif; ?>
                            <span style="color:#94a3b8;"> · <?php printf( /* translators: %s: position number */ esc_html__('pos %s', 'rank-forge'), esc_html( $l['position_now'] ) ); ?></span>
                        </div>
                    </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php
            // Queries by intent — opt-in AI classification. Show the button if not loaded,
            // the grouped table once we have results.
            ?>
            <div class="sf-gsc-card">
                <div class="sf-gsc-card-head">
                    <h2 style="margin:0;font-size:16px;display:inline-flex;align-items:center;gap:6px;">
                        <span class="dashicons dashicons-category" style="color:#FF6B35;"></span>
                        <?php esc_html_e('Queries by intent', 'rank-forge'); ?>
                        <?php if (class_exists('Forge_Docs_Link')) Forge_Docs_Link::render(
                            'rankforge',
                            'google-search-console-integration-pro',
                            __('Queries by intent', 'rank-forge'),
                            __('AI groups your top 30 GSC queries into informational / commercial / transactional / navigational so you can see where in the funnel your traffic lives. 1 credit per batch, cached 6h.', 'rank-forge')
                        ); ?>
                    </h2>
                    <span class="sf-gsc-card-hint"><?php esc_html_e('AI-classified into informational / commercial / transactional / navigational.', 'rank-forge'); ?></span>
                </div>
                <?php if (!$intent_on): ?>
                    <p style="color:#64748b;font-size:13px;margin:0 0 10px;"><?php esc_html_e('Classification uses a single batched AI call (1 credit) covering your top 30 queries over the last 28 days. Results are cached for 6 hours.', 'rank-forge'); ?></p>
                    <a href="<?php echo esc_url(add_query_arg('intent', '1')); ?>" class="button button-primary" data-forge-ai-action="classify_query_intent"><?php esc_html_e('Classify my top queries', 'rank-forge'); ?></a>
                <?php elseif (empty($by_intent)): ?>
                    <p style="color:#94a3b8;font-size:13px;margin:0;"><?php esc_html_e('No query data to classify yet. Come back after GSC has collected a few days of traffic.', 'rank-forge'); ?></p>
                <?php else:
                    $groups = ['informational' => [], 'commercial' => [], 'transactional' => [], 'navigational' => []];
                    foreach ($by_intent as $q) {
                        $i = $q['intent'] ?? 'informational';
                        if (!isset($groups[$i])) $groups[$i] = [];
                        $groups[$i][] = $q;
                    }
                    $colors = [
                        'informational' => '#2563eb',
                        'commercial'    => '#D97706',
                        'transactional' => '#059669',
                        'navigational'  => '#7c3aed',
                    ];
                ?>
                <div class="sf-gsc-intent-grid">
                    <?php foreach ($groups as $intent => $rows): if (empty($rows)) continue; ?>
                    <div>
                        <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.4px;color:<?php echo esc_attr($colors[$intent]); ?>;margin-bottom:6px;"><?php echo esc_html($intent); ?> (<?php echo count($rows); ?>)</div>
                        <?php foreach ($rows as $q): ?>
                        <div style="padding:4px 0;font-size:13px;border-bottom:1px solid #f1f5f9;">
                            <span><?php echo esc_html($q['query']); ?></span>
                            <span style="color:#94a3b8;font-size:12px;"> · <?php printf( /* translators: 1: clicks count, 2: position number */ esc_html__('%1$sclk · pos %2$s', 'rank-forge'), esc_html( $q['clicks'] ), esc_html( $q['position'] ) ); ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p style="margin-top:10px;font-size:12px;color:#94a3b8;"><?php esc_html_e('Re-classify will re-run the AI call after cache expires (6h). Intent rarely changes, so this is usually enough.', 'rank-forge'); ?></p>
                <?php endif; ?>
            </div>

            <?php if (!empty($rankings)): ?>
            <h2 style="margin-top:28px;font-size:16px;"><?php esc_html_e('Top tracked keywords', 'rank-forge'); ?></h2>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Keyword', 'rank-forge'); ?></th>
                        <th style="width:80px;text-align:center;"><?php esc_html_e('Position', 'rank-forge'); ?></th>
                        <th style="width:80px;text-align:center;"><?php esc_html_e('Clicks', 'rank-forge'); ?></th>
                        <th style="width:100px;text-align:center;"><?php esc_html_e('Impressions', 'rank-forge'); ?></th>
                        <th style="width:70px;text-align:center;"><?php esc_html_e('CTR', 'rank-forge'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rankings as $r): ?>
                    <tr>
                        <td><strong><?php echo esc_html($r['keyword']); ?></strong></td>
                        <td style="text-align:center;">
                            <span style="font-weight:700;color:<?php echo esc_attr( $r['position'] <= 3 ? '#059669' : ($r['position'] <= 10 ? '#d97706' : '#dc2626') ); ?>;">
                                <?php echo esc_html( $r['position'] ); ?>
                            </span>
                        </td>
                        <td style="text-align:center;"><?php echo esc_html( $r['clicks'] ); ?></td>
                        <td style="text-align:center;"><?php echo esc_html( number_format($r['impressions']) ); ?></td>
                        <td style="text-align:center;"><?php echo esc_html( $r['ctr'] ); ?>%</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php elseif (!RANKFORGE_Gsc_Sync_Notice::explains_empty($gsc_sync)): ?>
                <?php
                // SF-empty-state-1: differentiate "no sync yet" from "synced but
                // GSC returned no rows". Without this, an empty $rankings
                // looked identical in both cases and the user couldn't tell
                // whether to wait or to click Refresh.
                $never_synced = empty($last_sync);
                ?>
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:28px;text-align:center;margin:20px 0;max-width:640px;">
                    <span class="dashicons dashicons-chart-line" style="font-size:36px;width:36px;height:36px;color:#cbd5e1;margin-bottom:8px;display:block;"></span>
                    <?php if ($never_synced): ?>
                        <h2 style="margin:6px 0 8px;color:#0f172a;"><?php esc_html_e('No data yet — first sync hasn\'t run', 'rank-forge'); ?></h2>
                        <p style="color:#64748b;margin:0 0 6px;"><?php esc_html_e('Click Refresh above to pull rankings from Google Search Console for the first time. After that the daily cron keeps it fresh.', 'rank-forge'); ?></p>
                        <p style="color:#94a3b8;font-size:13px;margin:0;"><?php esc_html_e('Note: GSC may need 24–72 hours after Connect to start populating Search Analytics, so an initial sync can legitimately return zero rows.', 'rank-forge'); ?></p>
                    <?php else: ?>
                        <h2 style="margin:6px 0 8px;color:#0f172a;"><?php esc_html_e('Sync ran, but Google returned no keywords', 'rank-forge'); ?></h2>
                        <p style="color:#64748b;margin:0 0 6px;"><?php
                            printf(
                                /* translators: %s = date and time of last sync */
                                esc_html__('Last sync: %s. GSC needs accumulated impressions before keywords appear — give it a few days, or check that the right property is selected in Settings.', 'rank-forge'),
                                esc_html(date_i18n('M j, H:i', (int) $last_sync))
                            );
                        ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php RANKFORGE_Inline_Assets::script('rankforge-core-script-1',
                <<<'JS'
            jQuery('#sf-gsc-refresh').on('click', function(){
                var $b = jQuery(this);
                $b.prop('disabled',true).find('.dashicons').css('animation','spin 1s linear infinite');
                jQuery.post(rankforgeAdmin.ajaxUrl, {action:'rankforge_gsc_fetch',nonce:rankforgeAdmin.nonce}, function(r){
                    location.reload();
                });
            });
JS
            ); ?>
            <?php endif; ?>
        </div>
        <?php RANKFORGE_Inline_Assets::style('rankforge-core-style-1',
            <<<'CSS'
        .sf-gsc-kpi-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin:8px 0 24px;}
        @media(max-width:780px){.sf-gsc-kpi-grid{grid-template-columns:repeat(2,1fr);}}
        .sf-gsc-kpi{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;box-shadow:0 1px 3px rgba(0,0,0,0.04);}
        .sf-gsc-kpi-label{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.4px;color:#64748b;margin-bottom:6px;}
        .sf-gsc-kpi-value{font-size:26px;font-weight:800;color:#0f172a;line-height:1;}
        .sf-gsc-kpi-delta{font-size:13px;font-weight:600;margin-top:6px;display:flex;align-items:center;gap:6px;}
        .sf-gsc-kpi-vs{color:#94a3b8;font-weight:500;font-size:12px;}
        .sf-gsc-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px 20px;margin-bottom:18px;box-shadow:0 1px 3px rgba(0,0,0,0.04);}
        .sf-gsc-card-head{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;gap:8px;margin-bottom:10px;}
        .sf-gsc-card-hint{font-size:13px;color:#94a3b8;}
        .sf-gsc-table{border:0;}
        .sf-gsc-table td a{text-decoration:none;}
        .sf-gsc-table td a:hover{color:#FF6B35;text-decoration:underline;}
        .sf-gsc-wl-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:18px;}
        .sf-gsc-wl-grid > .sf-gsc-card{margin-bottom:0;}
        .sf-gsc-intent-grid{display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:16px;}
        @media(max-width:780px){.sf-gsc-wl-grid{grid-template-columns:1fr;}}
CSS
        ); ?>
        <?php
    }

    /**
 * Content Decay page
 */
    public function render_decay_page() {
        // RANKFORGE_GSC ships in the separate add-on, not in this package: the
        // screen asks for it itself rather than trusting whoever routed here.
        if (!class_exists('RANKFORGE_GSC')) {
            $this->render_addon_screen('gsc');
            return;
        }
        $gsc = RANKFORGE_GSC::instance();
        $connected = $gsc->is_connected();
        $decay = get_option('rankforge_gsc_decay_cache', []);
        // SF-empty-state-2: distinguish "decay analysis hasn't run yet" from
        // "analysis ran and found nothing". Without rankforge_gsc_last_sync
        // both states render identically and the user is left guessing
        // whether the green "all good" message is real or fake.
        $last_sync = (int) get_option('rankforge_gsc_last_sync', 0);
        // Where the add-on's background load stands (null: an add-on that does not say).
        // A table loaded for another property is not this property's data.
        $gsc_sync = RANKFORGE_Gsc_Sync_Notice::view_for_screen($gsc, $connected);
        if (!RANKFORGE_Gsc_Sync_Notice::has_data($gsc_sync)) {
            $decay     = [];
            $last_sync = 0;
        }
        ?>
        <div class="wrap">
            <?php RANKFORGE_Admin_Tabs::render('rankforge-decay'); ?>
            <?php do_action('rankforge/admin_screen_top', 'rankforge-decay'); ?>
            <h1><?php esc_html_e('Content Decay Detection', 'rank-forge'); ?><?php Forge_Docs_Link::render('rankforge', 'content-decay-detection-pro', __('Content decay', 'rank-forge'), __('Posts with declining impressions/clicks — what to refresh first.', 'rank-forge')); ?></h1>

            <?php RANKFORGE_Gsc_Sync_Notice::render($gsc_sync); ?>

            <?php if (!$connected && ($gsc_sync['status'] ?? '') === 'unavailable'): ?>
                <?php // The notice above gives the reason and the licence page; connecting Google would lead nowhere without the licence. ?>
            <?php elseif (!$connected): ?>
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:32px;text-align:center;margin:20px 0;max-width:600px;">
                <h2 style="margin:0 0 8px;"><?php esc_html_e('Connect Google Search Console', 'rank-forge'); ?></h2>
                <p style="color:#64748b;"><?php esc_html_e('Content decay detection compares last 28 days vs previous 28 days to find pages losing traffic.', 'rank-forge'); ?></p>
                <?php // The link opens the screen that has the Connect Google button in this build. ?>
                <?php $google_place = RANKFORGE_Google_Connect_Place::get(); ?>
                <a href="<?php echo esc_url($google_place['url']); ?>" class="button button-primary"><?php echo esc_html($google_place['button']); ?></a>
            </div>
            <?php elseif (empty($decay) && empty($last_sync) && RANKFORGE_Gsc_Sync_Notice::explains_empty($gsc_sync)): ?>
                <?php // The notice above already says why the screen is empty. ?>
            <?php elseif (empty($decay) && empty($last_sync)): ?>
                <?php
                // Here the add-on loads nothing and nothing is queued (a load that runs, failed, waits for a property or is not
                // licensed has its notice above). An add-on that reports its state also loads on request, so the load starts from
                // this card: the request is Refresh's own. An older add-on reports nothing; only Performance has its Refresh.
                $load_here = $gsc_sync !== null;
                ?>
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:28px;text-align:center;margin:20px 0;max-width:640px;">
                    <span class="dashicons dashicons-clock" style="font-size:36px;width:36px;height:36px;color:#cbd5e1;margin-bottom:8px;display:block;"></span>
                    <h2 style="margin:6px 0 8px;color:#0f172a;"><?php esc_html_e('No data yet — analysis hasn\'t run', 'rank-forge'); ?></h2>
                    <?php if ($load_here): ?>
                    <p style="color:#64748b;margin:0 0 12px;"><?php esc_html_e('Content decay is worked out when Search Console data is loaded, by comparing the last 28 days with the 28 days before. Nothing has been loaded for this property yet.', 'rank-forge'); ?></p>
                    <button type="button" class="button button-primary" id="sf-gsc-decay-load"><?php esc_html_e('Load Search Console data now', 'rank-forge'); ?></button>
                    <?php
                    RANKFORGE_Inline_Assets::script('rankforge-gsc-decay-load',
                        <<<'JS'
            jQuery(document).on('click', '#sf-gsc-decay-load', function(){
                if (!window.rankforgeAdmin) { return; }
                jQuery(this).prop('disabled', true);
                jQuery.post(rankforgeAdmin.ajaxUrl, {action:'rankforge_gsc_fetch',nonce:rankforgeAdmin.nonce})
                    .always(function(){ location.reload(); });
            });
JS
                    );
                    ?>
                    <?php else: ?>
                    <p style="color:#64748b;margin:0 0 12px;"><?php esc_html_e('Content decay compares the last 28 days vs the previous 28 days. The first comparison runs after the GSC sync — open Performance and click Refresh, or wait for the daily cron.', 'rank-forge'); ?></p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=rankforge-rankings')); ?>" class="button button-primary"><?php esc_html_e('Open Performance to sync now', 'rank-forge'); ?></a>
                    <?php endif; ?>
                </div>
            <?php elseif (empty($decay)): ?>
                <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:20px;margin:20px 0;max-width:600px;">
                    <p style="color:#059669;font-weight:600;margin:0 0 4px;">&#10003; <?php esc_html_e('No content decay detected', 'rank-forge'); ?></p>
                    <p style="color:#065f46;font-size:13px;margin:0;"><?php
                        printf(
                            /* translators: %s = date and time of last sync */
                            esc_html__('Last sync: %s. None of your pages dropped significantly in clicks or position vs the previous 28-day window.', 'rank-forge'),
                            esc_html(date_i18n('M j, H:i', $last_sync))
                        );
                    ?></p>
                </div>
            <?php else: ?>

            <p style="color:#64748b;font-size:14px;margin:16px 0;"><?php esc_html_e('Pages with significant drop in clicks or positions compared to the previous 28-day period.', 'rank-forge'); ?></p>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Page', 'rank-forge'); ?></th>
                        <th style="width:100px;text-align:center;"><?php esc_html_e('Clicks Change', 'rank-forge'); ?></th>
                        <th style="width:100px;text-align:center;"><?php esc_html_e('Position Change', 'rank-forge'); ?></th>
                        <th style="width:80px;"></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($decay as $d): ?>
                    <tr>
                        <td>
                            <?php if ($d['post_id']): ?>
                                <a href="<?php echo esc_url( get_edit_post_link($d['post_id']) ); ?>"><?php echo esc_html($d['title']); ?></a>
                            <?php else: ?>
                                <span><?php echo esc_html($d['title']); ?></span>
                            <?php endif; ?>
                            <div style="font-size:14px;color:#94a3b8;"><?php echo esc_html($d['url']); ?></div>
                        </td>
                        <td style="text-align:center;">
                            <span style="color:#dc2626;font-weight:700;"><?php echo esc_html( $d['click_change'] ); ?>%</span>
                            <div style="font-size:14px;color:#94a3b8;"><?php echo esc_html( $d['clicks_prev'] ); ?> → <?php echo esc_html( $d['clicks_now'] ); ?></div>
                        </td>
                        <td style="text-align:center;">
                            <span style="color:<?php echo esc_attr( $d['position_change'] > 0 ? '#dc2626' : '#059669' ); ?>;font-weight:700;">
                                <?php echo $d['position_change'] > 0 ? '+' : ''; ?><?php echo esc_html( $d['position_change'] ); ?>
                            </span>
                            <div style="font-size:14px;color:#94a3b8;"><?php echo esc_html( $d['position_prev'] ); ?> → <?php echo esc_html( $d['position_now'] ); ?></div>
                        </td>
                        <td>
                            <?php if ($d['post_id']): ?>
                            <a href="<?php echo esc_url( get_edit_post_link($d['post_id']) ); ?>" class="button button-small"><?php esc_html_e('Fix', 'rank-forge'); ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
 * Local SEO page
 */
    public function render_local_page() {
        if (isset($_POST['rankforge_save_local']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_local_nonce'] ?? '')), 'rankforge_save_local')) {
            $settings = RANKFORGE_Local_Seo::settings_from_post($_POST);
            update_option('rankforge_local_seo', $settings);
            echo '<div class="notice notice-success"><p>' . esc_html__('Local SEO settings saved.', 'rank-forge') . '</p></div>';
        }

        $s = RANKFORGE_Local_Seo::get_settings();
        $types = RANKFORGE_Local_Seo::get_business_types();
        ?>
        <div class="wrap" style="max-width:860px;">
            <?php RANKFORGE_Admin_Tabs::render('rankforge-local'); ?>
            <?php do_action('rankforge/admin_screen_top', 'rankforge-local'); ?>
            <h1><?php esc_html_e('Local SEO', 'rank-forge'); ?><?php Forge_Docs_Link::render('rankforge', 'local-seo-for-physical-businesses-pro', __('Local business schema', 'rank-forge'), __('Business NAP + hours injected as LocalBusiness JSON-LD for Google.', 'rank-forge')); ?></h1>

            <form method="post">
                <?php wp_nonce_field('rankforge_save_local', '_local_nonce'); ?>

                <?php
                // Local SEO moved to Free (2026-05-29 rebalance) so this
                // page now renders without the Pro add-on. RANKFORGE_AI_Client
                // lives in rankforge-pro — calling it unguarded fataled the whole
                // page ("critical error") on Free-only sites. Guard with
                // class_exists like every other AI entry point; the AI Auto-Fill
                // block simply stays hidden in Free (AI is Pro). It also stays hidden
                // while the add-on reports its AI features not running (trial over, Pro
                // not bought, account connected): is_configured is then true, and the
                // press would only end in the 403 "Pro add-on is not running". Same test
                // as the metabox's $ai_pro; with no bridge class there is no button.
                $ai_pro = class_exists('RANKFORGE_AI_Client')
                    && class_exists('RANKFORGE_Pro_Bridge')
                    && RANKFORGE_Pro_Bridge::instance()->is_enabled('ai_features')
                    && RANKFORGE_AI_Client::instance()->is_configured();
                ?>
                <?php if ($ai_pro): ?>
                <div style="margin-top:16px;background:linear-gradient(135deg,#FF6B35,#E05520);border-radius:10px;padding:16px 20px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
                        <div style="color:#fff;">
                            <strong style="font-size:14px;"><?php esc_html_e('AI Auto-Fill', 'rank-forge'); ?></strong>
                            <div style="font-size:14px;opacity:0.8;margin-top:2px;"><?php esc_html_e('Tell us the basics, AI fills the rest', 'rank-forge'); ?></div>
                        </div>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                        <input type="text" id="sf-ai-biz-name" placeholder="<?php esc_attr_e('Business name *', 'rank-forge'); ?>" style="padding:9px 12px;border:none;border-radius:6px;font-size:14px;" value="<?php echo esc_attr(get_bloginfo('name')); ?>">
                        <input type="text" id="sf-ai-biz-city" placeholder="<?php esc_attr_e('City *', 'rank-forge'); ?>" style="padding:9px 12px;border:none;border-radius:6px;font-size:14px;">
                        <input type="text" id="sf-ai-biz-type" placeholder="<?php esc_attr_e('What do you do? (e.g. dental clinic, restaurant)', 'rank-forge'); ?>" style="padding:9px 12px;border:none;border-radius:6px;font-size:14px;grid-column:span 2;">
                    </div>
                    <div style="margin-top:10px;text-align:right;">
                        <button type="button" id="sf-local-ai-fill" style="background:#fff;color:#FF6B35;border:none;border-radius:8px;padding:10px 20px;font-size:14px;font-weight:700;cursor:pointer;">
                            <span class="dashicons dashicons-superhero-alt" style="font-size:14px;width:14px;height:14px;vertical-align:text-bottom;margin-right:4px;"></span>
                            <?php esc_html_e('Generate All Fields', 'rank-forge'); ?>
                        </button>
                    </div>
                </div>
                <?php RANKFORGE_Inline_Assets::script('rankforge-core-script-2',
                    <<<'JS'
 // sfa wraps sfModal.alert with a native fallback.
                function sfLocalAlert(msg, opts){ return (window.sfModal && window.sfModal.alert) ? window.sfModal.alert(msg, opts) : (alert(msg), Promise.resolve(true)); }
                jQuery('#sf-local-ai-fill').on('click', function(){
                    var name = jQuery('#sf-ai-biz-name').val().trim();
                    var city = jQuery('#sf-ai-biz-city').val().trim();
                    var type = jQuery('#sf-ai-biz-type').val().trim();

                    if(!name || !city) {
                        sfLocalAlert('
JS
                    . esc_js(__('Please enter business name and city.', 'rank-forge'))
                    . <<<'JS'
', { title: '
JS
                    . esc_js(__('Missing info', 'rank-forge'))
                    . <<<'JS'
', variant: 'warning' });
                        return;
                    }

                    var $btn = jQuery(this);
                    var originalHtml = '<span class="dashicons dashicons-superhero-alt" style="font-size:14px;width:14px;height:14px;vertical-align:text-bottom;margin-right:4px;"></span> Generate All Fields';
                    var resetBtn = function(){ $btn.prop('disabled',false).html(originalHtml); };
                    $btn.prop('disabled',true).html('<span class="dashicons dashicons-update" style="animation:spin 1s linear infinite;font-size:14px;width:14px;height:14px;vertical-align:text-bottom;margin-right:4px;"></span> Generating...');
                    // The shared helper of admin.js: an answer the server kept for a lost one is offered with "Generate again".
                    var _lgi = (window.rankforgeAdmin && rankforgeAdmin.i18n) || {};
                    window.rankforgeAiRequest({
                        url: rankforgeAdmin.restUrl + '/local/generate',
                        body: {business_name: name, city: city, business_desc: type},
                        cost: null, // the screen does not know the price: the offer says a new attempt spends credits
                        title: '
JS
                    . esc_js(__('Generate All Fields', 'rank-forge'))
                    . <<<'JS'
',
                        againLabel: _lgi.generateAgain || 'Generate again',
                        timeout: 90000,
                        success: function(r) {
                            resetBtn();
                            if (r && !r.error) {
                                var map = {
                                    'business_name':'[name="business_name"]', 'phone':'[name="phone"]',
                                    'email':'[name="email"]', 'street':'[name="street"]',
                                    'city':'[name="city"]', 'state':'[name="state"]',
                                    'zip':'[name="zip"]', 'country':'[name="country"]',
                                    'price_range':'[name="price_range"]',
                                    'opening_hours':'[name="opening_hours"]',
                                    'social_urls':'[name="social_urls"]'
                                };
                                for(var k in map) { if(r[k]) jQuery(map[k]).val(r[k]); }
                                if(r.business_type) jQuery('[name="business_type"]').val(r.business_type);
                            } else {
                                sfLocalAlert(r && r.error ? r.error : 'AI generation failed.', { title: 'AI generation failed', variant: 'danger' });
                            }
                        },
 // without error/timeout handlers the button was stuck on
                        // "Generating..." when the backend crashed or timed out.
                        error: function(xhr, status){
                            resetBtn();
                            var msg = 'AI generation failed.';
                            if (status === 'timeout') msg = 'AI request timed out. Please try again.';
                            else if (xhr && xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                            else if (xhr && xhr.status) msg += ' (HTTP ' + xhr.status + ')';
                            sfLocalAlert(msg, { title: 'AI generation failed', variant: 'danger' });
                        }
                    });
                });
JS
                ); ?>
                <?php endif; ?>

                <div style="display:flex;flex-direction:column;gap:20px;margin-top:16px;">

                <!-- Enable -->
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;box-shadow:0 1px 3px rgba(0,0,0,0.04);">
                    <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                        <input type="checkbox" name="local_enabled" value="1" <?php checked($s['enabled']); ?>>
                        <span><strong><?php esc_html_e('Enable Local Business Schema', 'rank-forge'); ?></strong>
                        <br><span style="font-size:14px;color:#64748b;"><?php esc_html_e('Outputs LocalBusiness JSON-LD on your homepage and pages', 'rank-forge'); ?></span></span>
                    </label>
                </div>

                <!-- Business Info -->
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;box-shadow:0 1px 3px rgba(0,0,0,0.04);">
                    <h2 style="margin:0 0 16px;font-size:16px;"><?php esc_html_e('Business Information', 'rank-forge'); ?></h2>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Business Name', 'rank-forge'); ?></label>
                            <input type="text" name="business_name" value="<?php echo esc_attr($s['business_name']); ?>" class="widefat">
                        </div>
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Business Type', 'rank-forge'); ?></label>
                            <select name="business_type" class="widefat">
                                <?php foreach ($types as $val => $label): ?>
                                <option value="<?php echo esc_attr($val); ?>" <?php selected($s['business_type'], $val); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Phone', 'rank-forge'); ?></label>
                            <input type="text" name="phone" value="<?php echo esc_attr($s['phone']); ?>" class="widefat" placeholder="+1 (555) 123-4567">
                        </div>
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Email', 'rank-forge'); ?></label>
                            <input type="email" name="email" value="<?php echo esc_attr($s['email']); ?>" class="widefat">
                        </div>
                    </div>
                </div>

                <!-- Address -->
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;box-shadow:0 1px 3px rgba(0,0,0,0.04);">
                    <h2 style="margin:0 0 16px;font-size:16px;"><?php esc_html_e('Address', 'rank-forge'); ?></h2>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
                        <div style="grid-column:span 2;">
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Street Address', 'rank-forge'); ?></label>
                            <input type="text" name="street" value="<?php echo esc_attr($s['street']); ?>" class="widefat">
                        </div>
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('City', 'rank-forge'); ?></label>
                            <input type="text" name="city" value="<?php echo esc_attr($s['city']); ?>" class="widefat">
                        </div>
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('State / Region', 'rank-forge'); ?></label>
                            <input type="text" name="state" value="<?php echo esc_attr($s['state']); ?>" class="widefat">
                        </div>
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('ZIP / Postal Code', 'rank-forge'); ?></label>
                            <input type="text" name="zip" value="<?php echo esc_attr($s['zip']); ?>" class="widefat">
                        </div>
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Country', 'rank-forge'); ?></label>
                            <input type="text" name="country" value="<?php echo esc_attr($s['country']); ?>" class="widefat" placeholder="US">
                        </div>
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Latitude', 'rank-forge'); ?></label>
                            <input type="text" name="lat" value="<?php echo esc_attr($s['lat']); ?>" class="widefat" placeholder="40.7128">
                        </div>
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Longitude', 'rank-forge'); ?></label>
                            <input type="text" name="lng" value="<?php echo esc_attr($s['lng']); ?>" class="widefat" placeholder="-74.0060">
                        </div>
                    </div>
                </div>

                <!-- Additional -->
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;box-shadow:0 1px 3px rgba(0,0,0,0.04);">
                    <h2 style="margin:0 0 16px;font-size:16px;"><?php esc_html_e('Additional', 'rank-forge'); ?></h2>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Price Range', 'rank-forge'); ?></label>
                            <input type="text" name="price_range" value="<?php echo esc_attr($s['price_range']); ?>" class="widefat" placeholder="$$">
                        </div>
                        <div>
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Logo URL', 'rank-forge'); ?></label>
                            <input type="url" name="logo_url" value="<?php echo esc_attr($s['logo_url']); ?>" class="widefat">
                        </div>
                        <div style="grid-column:span 2;">
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Opening Hours', 'rank-forge'); ?></label>
                            <textarea name="opening_hours" rows="3" class="widefat" placeholder="Mo-Fr 09:00-17:00&#10;Sa 10:00-14:00"><?php echo esc_textarea($s['opening_hours']); ?></textarea>
                            <span style="font-size:14px;color:#94a3b8;"><?php esc_html_e('One per line. Format: Mo-Fr 09:00-17:00', 'rank-forge'); ?></span>
                        </div>
                        <div style="grid-column:span 2;">
                            <label style="font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;display:block;margin-bottom:4px;"><?php esc_html_e('Social Profile URLs', 'rank-forge'); ?></label>
                            <textarea name="social_urls" rows="3" class="widefat" placeholder="https://facebook.com/yourbiz&#10;https://twitter.com/yourbiz"><?php echo esc_textarea($s['social_urls']); ?></textarea>
                            <span style="font-size:14px;color:#94a3b8;"><?php esc_html_e('One URL per line', 'rank-forge'); ?></span>
                        </div>
                    </div>
                </div>

                </div>

                <div style="margin-top:16px;">
                    <button type="submit" name="rankforge_save_local" style="background:#FF6B35;color:#fff;border:none;border-radius:10px;padding:12px 32px;font-size:14px;font-weight:600;cursor:pointer;box-shadow:0 2px 8px rgba(255,107,53,0.2);"><?php esc_html_e('Save Local SEO', 'rank-forge'); ?></button>
                </div>
            </form>
        </div>
        <?php
    }

    /**
 * Site Audit page
 */
    public function render_audit_page() {
        // defence-in-depth for direct-URL or route misuse. What decides is
        // whether the implementation is loaded — RANKFORGE_Site_Audit ships in the
        // separate Pro add-on, not in this package — rather than which plan the
        // site is on. A plan check here would read as a gate over shipped code.
        if (!class_exists('RANKFORGE_Site_Audit')) {
            $this->render_addon_screen('site_audit');
            return;
        }
        $audit = RANKFORGE_Site_Audit::instance();
        $cached = $audit->get_cached_audit();
        ?>
        <div class="wrap sf-admin" style="max-width:1000px;">
            <?php RANKFORGE_Admin_Tabs::render('rankforge-audit'); ?>
            <?php do_action('rankforge/admin_screen_top', 'rankforge-audit'); ?>
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px;padding-bottom:14px;border-bottom:2px solid #FF6B35;">
                <span class="dashicons dashicons-search" style="color:#FF6B35;font-size:24px;width:24px;height:24px;"></span>
                <h1 style="margin:0;font-size:22px;font-weight:700;"><?php esc_html_e('Site Audit', 'rank-forge'); ?><?php Forge_Docs_Link::render('rankforge', 'ai-site-audit-pro', __('Running the Site Audit', 'rank-forge'), __('What the audit checks, how it scores, how to re-run.', 'rank-forge')); ?></h1>
            </div>

            <!-- compact hero — run audit is ghost-style when we already
 have a result (the user's not here to run it, they're here to
 fix things). The three severity counters become clickable
 anchor-buttons that scroll to the issue list and activate the
 matching filter. -->
            <div class="sf-audit-hero<?php echo $cached ? '' : ' sf-audit-hero--empty'; ?>" id="sf-audit-hero">
                <div class="sf-audit-hero-meta">
                    <button type="button"
                            id="sf-run-audit"
                            class="<?php echo $cached ? 'button sf-audit-run-ghost' : 'button button-primary'; ?>"
                            data-forge-ai-action="audit_summary">
                        <span class="dashicons dashicons-superhero-alt" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span>
                        <?php echo $cached ? esc_html__('Re-run Audit', 'rank-forge') : esc_html__('Run Audit', 'rank-forge'); ?>
                    </button>
                    <span id="sf-audit-date" class="sf-audit-date">
                        <?php if ($cached): ?>
                            <?php /* translators: %s: date/time of the last audit */ ?>
                            <?php printf(esc_html__('Last audit: %s', 'rank-forge'), esc_html(date_i18n('j M Y, H:i', $cached['timestamp']))); ?>
                        <?php else: ?>
                            <?php esc_html_e('No audit has been run yet.', 'rank-forge'); ?>
                        <?php endif; ?>
                    </span>
                </div>
            </div>

            <!-- Loading state -->
            <div id="sf-audit-loading" style="display:none;text-align:center;padding:60px 20px;">
                <div class="sf-audit-spinner"></div>
                <p style="color:#64748b;font-size:14px;margin-top:16px;"><?php
                    if (self::audit_covers_products()) {
                        esc_html_e('Analyzing your most recent posts, pages and products...', 'rank-forge');
                    } else {
                        esc_html_e('Analyzing your most recent posts and pages...', 'rank-forge');
                    }
                ?></p>
                <p style="color:#94a3b8;font-size:14px;"><?php esc_html_e('This may take 10–20 seconds per batch.', 'rank-forge'); ?></p>
            </div>

            <!-- Results container -->
            <div id="sf-audit-results" style="<?php echo $cached ? '' : 'display:none;'; ?>">
                <?php if ($cached) $this->render_audit_results($cached); ?>
            </div>

            <!-- story 4: sticky bulk-fix bar for selected posts -->
            <div id="sf-audit-bulk-bar" class="sf-audit-bulk-bar" hidden role="region" aria-live="polite">
                <span class="sf-audit-bulk-bar-count" id="sf-audit-bulk-count">0</span>
                <span class="sf-audit-bulk-bar-label"><?php esc_html_e('pages selected', 'rank-forge'); ?></span>
                <button type="button" id="sf-audit-bulk-clear" class="button button-link"><?php esc_html_e('Clear', 'rank-forge'); ?></button>
                <button type="button" id="sf-audit-bulk-fix" class="button button-primary" data-forge-ai-action="fix_issue">
                    <span class="dashicons dashicons-superhero" style="font-size:14px;width:14px;height:14px;line-height:14px;margin-right:4px;"></span>
                    <?php esc_html_e('Fix selected with AI', 'rank-forge'); ?>
                </button>
            </div>
        </div>

        <?php RANKFORGE_Inline_Assets::style('rankforge-core-style-2',
            <<<'CSS'
        .sf-audit-spinner{width:40px;height:40px;border:4px solid #e2e8f0;border-top-color:#FF6B35;border-radius:50%;animation:sf-spin 0.8s linear infinite;margin:0 auto;}
        @keyframes sf-spin{to{transform:rotate(360deg);}}
        /* compact hero strip (health + counters + meta, one row) */
        .sf-audit-hero{display:flex;align-items:center;gap:14px;margin-bottom:14px;}
        .sf-audit-hero-meta{display:flex;align-items:center;gap:14px;}
        .sf-audit-date{font-size:14px;color:#94a3b8;}
        .sf-audit-run-ghost{background:#fff !important;color:#FF6B35 !important;border:1px solid #FFBA96 !important;box-shadow:none !important;}
        .sf-audit-run-ghost:hover{background:#FFF7ED !important;border-color:#FF6B35 !important;}
        .sf-audit-summary{display:flex;align-items:center;gap:16px;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px 20px;margin-bottom:20px;box-shadow:0 1px 3px rgba(0,0,0,0.06);flex-wrap:wrap;}
        .sf-audit-summary-score{width:56px;height:56px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:800;color:#fff;flex-shrink:0;}
        .sf-audit-summary-text{flex:1;min-width:200px;}
        .sf-audit-summary-title{font-size:15px;font-weight:700;color:#1e293b;margin-bottom:2px;}
        .sf-audit-summary-sub{font-size:13px;color:#64748b;line-height:1.4;}
        .sf-audit-summary-counters{display:flex;gap:8px;margin-left:auto;}
        .sf-audit-summary-counter{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:10px 14px;display:flex;flex-direction:column;align-items:center;justify-content:center;min-width:80px;cursor:pointer;transition:all 0.15s;font-family:inherit;}
        .sf-audit-summary-counter:hover{transform:translateY(-1px);box-shadow:0 3px 10px rgba(0,0,0,0.06);}
        .sf-audit-summary-counter:focus{outline:2px solid rgba(255,107,53,0.4);outline-offset:2px;}
        .sf-audit-summary-num{font-size:22px;font-weight:800;line-height:1;}
        .sf-audit-summary-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.4px;margin-top:4px;}
        .sf-audit-summary-counter--critical{border-top:3px solid #DC2626;}
        .sf-audit-summary-counter--critical .sf-audit-summary-num,
        .sf-audit-summary-counter--critical .sf-audit-summary-label{color:#DC2626;}
        .sf-audit-summary-counter--warning{border-top:3px solid #D97706;}
        .sf-audit-summary-counter--warning .sf-audit-summary-num,
        .sf-audit-summary-counter--warning .sf-audit-summary-label{color:#D97706;}
        .sf-audit-summary-counter--info{border-top:3px solid #FF6B35;}
        .sf-audit-summary-counter--info .sf-audit-summary-num,
        .sf-audit-summary-counter--info .sf-audit-summary-label{color:#FF6B35;}
        /* Priority Action Plan — clickable buttons */
        .sf-audit-ai-notice{margin:-8px 0 20px;padding:10px 14px;background:#fffbeb;border:1px solid #fde68a;border-radius:10px;font-size:13px;line-height:1.5;color:#92400e;}
        .sf-audit-ai-notice a{color:#b45309;font-weight:600;margin-left:4px;}
        .sf-audit-priorities{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px 24px;margin-bottom:24px;box-shadow:0 1px 3px rgba(0,0,0,0.06);}
        .sf-audit-priorities h3{margin:0 0 12px;font-size:15px;font-weight:700;color:#1e293b;}
        .sf-audit-priority{display:flex;align-items:flex-start;gap:10px;padding:10px 0;border:none;border-bottom:1px solid #f1f5f9;background:none;text-align:left;width:100%;cursor:pointer;font-family:inherit;transition:background 0.15s;}
        .sf-audit-priority:hover{background:#FFF7ED;border-radius:8px;}
        .sf-audit-priority:last-child{border-bottom:none;}
        .sf-audit-priority-num{width:24px;height:24px;border-radius:50%;background:#FF6B35;color:#fff;font-size:14px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;}
        .sf-audit-priority-text{font-size:14px;color:#1e293b;flex:1;}
        .sf-audit-priority-impact{font-size:14px;font-weight:600;text-transform:uppercase;padding:2px 8px;border-radius:4px;flex-shrink:0;}
        .sf-audit-priority-impact--high{background:#fef2f2;color:#dc2626;}
        .sf-audit-priority-impact--medium{background:#fffbeb;color:#d97706;}
        .sf-audit-priority-impact--low{background:#FFF7ED;color:#FF6B35;}
        /* Issue card */
        .sf-audit-issue{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px 20px;margin-bottom:12px;box-shadow:0 1px 2px rgba(0,0,0,0.04);transition:border-color 0.2s, box-shadow 0.2s;}
        .sf-audit-issue--highlight{border-color:#FF6B35;box-shadow:0 0 0 3px rgba(255,107,53,0.18);}
        .sf-audit-issue-header{display:flex;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap;}
        .sf-audit-issue-badge{font-size:14px;font-weight:700;text-transform:uppercase;padding:2px 8px;border-radius:4px;letter-spacing:0.3px;}
        .sf-audit-issue-badge--critical{background:#fef2f2;color:#dc2626;}
        .sf-audit-issue-badge--warning{background:#fffbeb;color:#d97706;}
        .sf-audit-issue-badge--info{background:#FFF7ED;color:#FF6B35;}
        .sf-audit-issue-title{font-size:14px;font-weight:600;color:#1e293b;}
        .sf-audit-issue-desc{font-size:14px;color:#64748b;margin-bottom:8px;}
        .sf-audit-issue-rec{font-size:14px;color:#059669;background:#f0fdf4;border-radius:6px;padding:8px 12px;margin-bottom:8px;}
        .sf-audit-issue-rec strong{font-weight:600;}
        .sf-audit-issue-count{font-size:13px;background:#ef4444;color:#fff;padding:1px 7px;border-radius:10px;font-weight:600;margin-left:6px;}
        .sf-audit-bulk-fix{font-size:13px;color:#fff;background:linear-gradient(135deg,#FF6B35,#E05520);border:none;border-radius:6px;padding:5px 12px;font-weight:700;display:inline-flex;align-items:center;gap:4px;margin-left:auto;cursor:pointer;}
        .sf-audit-qw{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;}
        .sf-audit-qw-item{font-size:14px;background:#f0fdf4;color:#059669;border-radius:6px;padding:6px 12px;font-weight:500;}
        /* Accordion + table */
        .sf-audit-acc-toggle{display:inline-flex;align-items:center;gap:6px;background:none;border:0;color:#475569;font-size:13px;font-weight:600;padding:4px 6px;border-radius:6px;cursor:pointer;font-family:inherit;}
        .sf-audit-acc-toggle:hover{background:#f1f5f9;color:#0f172a;}
        .sf-audit-acc-toggle .dashicons{transition:transform 0.18s;font-size:16px;width:16px;height:16px;}
        .sf-audit-acc-toggle.is-open .dashicons{transform:rotate(90deg);}
        .sf-audit-acc{margin-top:8px;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;}
        .sf-audit-posts-table{width:100%;border-collapse:collapse;background:#fff;}
        .sf-audit-posts-table thead th{background:#f8fafc;font-size:12px;font-weight:600;text-transform:uppercase;color:#64748b;letter-spacing:0.4px;padding:8px 12px;text-align:left;}
        .sf-audit-posts-table td{padding:8px 12px;border-top:1px solid #f1f5f9;vertical-align:middle;}
        .sf-audit-posts-table tbody tr:hover{background:#fff7ed;}
        .sf-audit-col-check{width:36px;text-align:center;}
        .sf-audit-col-actions{width:200px;text-align:right;}
        .sf-audit-row-link{font-size:14px;color:#0f172a;text-decoration:none;font-weight:500;}
        .sf-audit-row-link:hover{color:#FF6B35;text-decoration:underline;}
        .sf-audit-type-pill{display:inline-block;margin-left:8px;padding:1px 8px;border-radius:999px;background:#f1f5f9;color:#475569;font-size:11px;font-weight:600;line-height:1.6;vertical-align:middle;}
        .sf-audit-row-edit,.sf-audit-row-fix{opacity:0;transition:opacity 0.12s;background:none;border:0;color:#64748b;cursor:pointer;padding:4px 8px;border-radius:6px;font-family:inherit;font-size:13px;display:inline-flex;align-items:center;gap:4px;}
        .sf-audit-row-edit:hover,.sf-audit-row-fix:hover{background:#fff;color:#FF6B35;}
        .sf-audit-row-fix{color:#E05520;font-weight:600;}
        .sf-audit-posts-table tbody tr:hover .sf-audit-row-edit,
        .sf-audit-posts-table tbody tr:hover .sf-audit-row-fix,
        .sf-audit-posts-table tbody tr:focus-within .sf-audit-row-edit,
        .sf-audit-posts-table tbody tr:focus-within .sf-audit-row-fix{opacity:1;}
        .sf-audit-row-fix .dashicons{font-size:14px;width:14px;height:14px;}
        .sf-audit-row-fix.loading{opacity:1 !important;cursor:wait;}
        /* "Fix manually" link — shown for issue types that are
 intentionally not AI-fixable. Unlike the hover-only Edit/Fix
 actions this stays visible at rest (muted) so the missing
 "Fix with AI" button reads as a deliberate choice, not a bug. */
        .sf-audit-row-manual{opacity:0.75;transition:opacity 0.12s,color 0.12s;text-decoration:none;color:#64748b;padding:4px 8px;border-radius:6px;font-family:inherit;font-size:13px;display:inline-flex;align-items:center;gap:4px;}
        .sf-audit-row-manual:hover,.sf-audit-row-manual:focus{opacity:1;background:#fff;color:#FF6B35;}
        .sf-audit-row-manual .dashicons{font-size:14px;width:14px;height:14px;}
        /* Sticky bulk-fix bar (story 4) */
        .sf-audit-bulk-bar{position:fixed;bottom:20px;left:50%;transform:translateX(-50%);background:#0f172a;color:#fff;border-radius:14px;padding:12px 20px;display:inline-flex;align-items:center;gap:14px;box-shadow:0 12px 32px rgba(0,0,0,0.25);z-index:1500;font-size:14px;}
        .sf-audit-bulk-bar-count{background:#FF6B35;color:#fff;border-radius:999px;font-weight:800;padding:2px 9px;font-size:13px;}
        .sf-audit-bulk-bar-label{color:#cbd5e1;}
        /* Clear button on the dark sticky bulk-fix bar. The `.button` base
 class wants a white-ish background, which made the light-grey
 text + underline almost invisible on the dark bar (the button
 looked like a white pill); on hover the text turned full white,
 disappearing entirely. Repaint as a transparent outlined pill
 with readable text in both states, no underline. */
        #sf-audit-bulk-clear {
            color: #cbd5e1 !important;
            background: transparent !important;
            border: 1px solid rgba(255,255,255,0.18) !important;
            border-radius: 8px !important;
            padding: 6px 14px !important;
            text-decoration: none !important;
            box-shadow: none !important;
            font-weight: 600;
        }
        #sf-audit-bulk-clear:hover,
        #sf-audit-bulk-clear:focus {
            color: #fff !important;
            background: rgba(255,255,255,0.1) !important;
            border-color: rgba(255,255,255,0.35) !important;
            text-decoration: none !important;
        }
        #sf-audit-bulk-fix{background:#FF6B35 !important;color:#fff !important;border:none !important;padding:6px 18px !important;border-radius:10px !important;font-weight:700 !important;box-shadow:0 4px 10px rgba(255,107,53,0.4);}
        #sf-audit-bulk-fix:hover{background:#E05520 !important;}
        /* follow-up: filter bar + pagination for audit issues */
        .sf-audit-issues-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin:24px 0 12px;}
        .sf-audit-issues-title{font-size:15px;font-weight:700;margin:0;}
        .sf-audit-filters{display:flex;gap:4px;background:#f1f5f9;padding:3px;border-radius:8px;}
        .sf-audit-filter{background:transparent;border:none;color:#475569;font-size:14px;font-weight:600;padding:6px 12px;border-radius:6px;cursor:pointer;transition:all 0.12s;}
        .sf-audit-filter:hover{color:#1e293b;background:rgba(255,255,255,0.6);}
        .sf-audit-filter.is-active{background:#fff;color:#E05520;box-shadow:0 1px 3px rgba(0,0,0,0.08);}
        .sf-audit-pagination{display:flex;flex-wrap:wrap;align-items:center;gap:4px;justify-content:center;margin:18px 0 8px;}
        .sf-audit-page{background:#fff;border:1px solid #e2e8f0;color:#475569;padding:6px 11px;border-radius:6px;font-size:14px;font-weight:600;cursor:pointer;transition:all 0.12s;min-width:32px;}
        .sf-audit-page:hover:not(:disabled){border-color:#FF6B35;color:#FF6B35;}
        .sf-audit-page.is-active{background:#FF6B35;color:#fff;border-color:#FF6B35;cursor:default;}
        .sf-audit-page:disabled{opacity:0.4;cursor:not-allowed;}
        .sf-audit-page--nav{padding:6px 14px;}
        .sf-audit-page-gap{color:#94a3b8;padding:0 4px;}
        .sf-audit-perpage{margin-left:auto;font-size:14px;color:#64748b;display:inline-flex;align-items:center;gap:6px;}
        .sf-audit-perpage select{padding:4px 8px;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;}
        @media(max-width:782px){.sf-audit-cards{grid-template-columns:1fr;}.sf-audit-perpage{margin-left:0;width:100%;}}
CSS
        ); ?>

        <?php RANKFORGE_Inline_Assets::script('rankforge-core-script-3',
            <<<'JS'
        jQuery(function($){
            var $btn = $('#sf-run-audit'),
                $loading = $('#sf-audit-loading'),
                $results = $('#sf-audit-results'),
                $date = $('#sf-audit-date');

            // i18n strings passed from PHP
            var sfAuditI18n = {
                critical:        '
JS
            . esc_js(__('Critical', 'rank-forge'))
            . <<<'JS'
',
                warnings:        '
JS
            . esc_js(__('Warnings', 'rank-forge'))
            . <<<'JS'
',
                info:            '
JS
            . esc_js(__('Info', 'rank-forge'))
            . <<<'JS'
',
                health:          '
JS
            . esc_js(__('SEO Health', 'rank-forge'))
            . <<<'JS'
',
                priorityPlan:    '
JS
            . esc_js(__('AI: Priority Action Plan', 'rank-forge'))
            . <<<'JS'
',
                quickWins:       '
JS
            . esc_js(__('Quick Wins', 'rank-forge'))
            . <<<'JS'
',
                allIssues:       '
JS
            . esc_js(__('All issues found', 'rank-forge'))
            . <<<'JS'
',
                recommendation:  '
JS
            . esc_js(__('Recommendation', 'rank-forge'))
            . <<<'JS'
',
                fixWithAI:       '
JS
            . esc_js(__('Fix with AI', 'rank-forge'))
            . <<<'JS'
',
                fixAllAi:        '
JS
            /* translators: %d: number of posts to fix */
            . esc_js(__('Fix all %d with AI', 'rank-forge'))
            . <<<'JS'
',
                fixInPlace:      '
JS
            . esc_js(__('Apply AI fix in place (uses credits)', 'rank-forge'))
            . <<<'JS'
',
                showPages:
JS
            // The count is the script's (the pages of an audit group): a plural table, read by plural below.
            . wp_json_encode(RANKFORGE_JS_Plural::table(static function ($n) {
                /* translators: %d: number of pages to show/hide */
                return _n('Show %d page', 'Show %d pages', $n, 'rank-forge');
            }), JSON_HEX_TAG | JSON_HEX_AMP)
            . <<<'JS'
,
                hidePages:       '
JS
            . esc_js(__('Hide pages', 'rank-forge'))
            . <<<'JS'
',
                selectAll:       '
JS
            . esc_js(__('Select all pages', 'rank-forge'))
            . <<<'JS'
',
                pageCol:         '
JS
            . esc_js(__('Page', 'rank-forge'))
            . <<<'JS'
',
                edit:            '
JS
            . esc_js(__('Edit', 'rank-forge'))
            . <<<'JS'
',
                more:            '
JS
            . esc_js(__('more', 'rank-forge'))
            . <<<'JS'
',
                noIssuesTitle:   '
JS
            . esc_js(__('Great! No issues found.', 'rank-forge'))
            . <<<'JS'
',
                noIssuesDesc:    '
JS
            . esc_js(__('Your site is well optimised.', 'rank-forge'))
            . <<<'JS'
',
                lastAudit:       '
JS
            . esc_js(__('Last audit:', 'rank-forge'))
            . <<<'JS'
',
                auditError:      '
JS
            . esc_js(__('Audit error:', 'rank-forge'))
            . <<<'JS'
',
                connectionError: '
JS
            . esc_js(__('Connection error. Please try again.', 'rank-forge'))
            . <<<'JS'
',
                aiNoAnswer:      '
JS
            . esc_js(__('The AI did not answer, so this audit has no AI summary. Run it again in a moment to get one.', 'rank-forge'))
            . <<<'JS'
',
                aiNoSummary:     '
JS
            . esc_js(__('This audit has no AI summary.', 'rank-forge'))
            . <<<'JS'
',
                buyCredits:      '
JS
            . esc_js(__('Buy credits', 'rank-forge'))
            . <<<'JS'
',
                connectAccount:  '
JS
            . esc_js(__('Connect Avakode account', 'rank-forge'))
            . <<<'JS'
',
                analyzing:       '
JS
            /* translators: 1: current item number, 2: total item count */
            . esc_js(__('Analyzing… %1$d / %2$d', 'rank-forge'))
            . <<<'JS'
',
                editBaseUrl:     '
JS
            . esc_js(admin_url('post.php?action=edit&post='))
            . <<<'JS'
',
                filterAll:       '
JS
            . esc_js(__('All', 'rank-forge'))
            . <<<'JS'
',
                prevPage:        '
JS
            . esc_js(__('Previous', 'rank-forge'))
            . <<<'JS'
',
                nextPage:        '
JS
            . esc_js(__('Next', 'rank-forge'))
            . <<<'JS'
',
                pageOf:          '
JS
            /* translators: 1: current page number, 2: total number of pages */
            . esc_js(__('Page %1$d of %2$d', 'rank-forge'))
            . <<<'JS'
',
                perPage:         '
JS
            . esc_js(__('Per page', 'rank-forge'))
            . <<<'JS'
',
 // "Fix manually" affordance for issue types that are
                // intentionally not AI-fixable. `manualHints` is keyed by
                // issue type code; the catch-all lives under '' .
                fixManually:     '
JS
            . esc_js(__('Fix manually', 'rank-forge'))
            . <<<'JS'
',
                manualHints: {
                    '':                  '
JS
            . esc_js(RANKFORGE_Site_Audit::manual_fix_hint(''))
            . <<<'JS'
',
                    'missing_keyword':   '
JS
            . esc_js(RANKFORGE_Site_Audit::manual_fix_hint('missing_keyword'))
            . <<<'JS'
',
                    'long_title':        '
JS
            . esc_js(RANKFORGE_Site_Audit::manual_fix_hint('long_title'))
            . <<<'JS'
',
                    'short_description': '
JS
            . esc_js(RANKFORGE_Site_Audit::manual_fix_hint('short_description'))
            . <<<'JS'
',
                    'long_description':  '
JS
            . esc_js(RANKFORGE_Site_Audit::manual_fix_hint('long_description'))
            . <<<'JS'
',
                    'missing_h1':        '
JS
            . esc_js(RANKFORGE_Site_Audit::manual_fix_hint('missing_h1'))
            . <<<'JS'
',
                    'duplicate_titles':  '
JS
            . esc_js(RANKFORGE_Site_Audit::manual_fix_hint('duplicate_titles'))
            . <<<'JS'
'
                },
                // The names of the post types the audit lists besides posts and pages (a WooCommerce product):
                // {post type: singular name}, shown next to a row of that type.
                typeLabels:
JS
            . ' ' . wp_json_encode((object) self::audit_type_labels(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
            . <<<'JS'

            };

 // slug helper for generating data-issue-key attributes
            function slugify(s) {
                return String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '').slice(0, 80) || 'x';
            }

            $btn.on('click', function(){
                $btn.prop('disabled', true).css('opacity', '0.6');
                $loading.show();
                $results.hide();

                runAuditChunked(0, [], {}, null);
            });

            /**
 * Chunked audit runner — calls the AJAX endpoint repeatedly until complete.
 */
            function runAuditChunked(offset, issuesSoFar, statsSoFar, titleMapRaw) {
                var payload = {
                    action:     'rankforge_run_audit',
                    nonce:      rankforgeAdmin.nonce,
                    offset:     offset,
                    batch_size: 10
                };
                if (titleMapRaw) payload.title_map_raw = titleMapRaw;
                if (issuesSoFar.length) payload.issues_raw = JSON.stringify(issuesSoFar);
                if (Object.keys(statsSoFar).length) payload.stats_raw = JSON.stringify(statsSoFar);

                $.ajax({
                    url:      rankforgeAdmin.ajaxUrl,
                    type:     'POST',
                    data:     payload,
                    dataType: 'json'
                }).done(function(resp){
                    if (!resp || !resp.success) {
                        // Stop recursion — show error or upgrade prompt in the UI
                        $loading.hide();
                        $btn.prop('disabled', false).css('opacity', '1');
                        var msg = (resp && resp.data && resp.data.message) ? resp.data.message : sfAuditI18n.connectionError;
                        if (resp && resp.data && resp.data.upgrade) {
                            $results.html('<div class="notice notice-warning inline"><p>' + msg + '</p></div>').show();
                        } else {
                            $results.html('<div class="notice notice-error inline"><p>' + msg + '</p></div>').show();
                        }
                        return; // DO NOT recurse
                    }
                    var data = resp.data;

                    if (!data.complete) {
                        // Update progress text
                        var pct = data.total > 0 ? Math.round(data.processed / data.total * 100) : 0;
                        $loading.find('p:first').text(
                            sfAuditI18n.analyzing
                                .replace('%d', data.processed)
                                .replace('%d', data.total)
                            + ' (' + pct + '%)'
                        );
                        // Continue with next batch (recurse only on success)
                        runAuditChunked(
                            data.processed,
                            data.results_so_far || [],
                            data.stats || {},
                            data.title_map_raw || null
                        );
                    } else {
                        $loading.hide();
                        $btn.prop('disabled', false).css('opacity', '1');
                        renderAuditResults(data);
                        $results.show();
                    }
                }).fail(function(){
                    // Network/HTTP error — stop, do not recurse
                    $loading.hide();
                    $btn.prop('disabled', false).css('opacity', '1');
                    $results.html('<div class="notice notice-error inline"><p>' + sfAuditI18n.connectionError + '</p></div>').show();
                });
            }

            /* BUG-RANK-SEOAUD-01: the one line that says why an audit has no AI summary; the same line as audit_summary_notice_html in PHP */
            function auditSummaryNotice(n) {
                if (!n || typeof n !== 'object') { return ''; }
                var msg = (typeof n.message === 'string') ? n.message.trim() : '';
                var connect = (n.code === 'not_connected' || n.code === 'credits_connection_invalid');
                var credits = (n.code === 'credits_account_exhausted' || n.code === 'credits_exhausted' || n.code === 'ai_connection_lost' || n.code === 'ai_in_progress' || n.code === 'ai_key_reused');
                if ((!connect && !credits) || msg === '') {
                    return '<p class="sf-audit-ai-notice" role="status">' + esc(sfAuditI18n.aiNoAnswer) + '</p>';
                }
                var line = '<p class="sf-audit-ai-notice" role="status">' + esc(sfAuditI18n.aiNoSummary) + ' ' + esc(msg);
                if (typeof n.link === 'string' && /^https?:\/\//i.test(n.link)) {
                    line += ' <a href="' + esc(n.link).replace(/"/g, '&quot;') + '" rel="noopener noreferrer">' + esc(connect ? sfAuditI18n.connectAccount : sfAuditI18n.buyCredits) + '</a>';
                }
                return line + '</p>';
            }

            function renderAuditResults(data) {
                var h = '';

                /* compact hero: health + counters in one strip */
                var c = data.counts || {};
                var aiSum = data.ai_summary || {};
                var score = (typeof aiSum.health_score === 'number') ? aiSum.health_score : null;
                var bg = score === null ? '#94a3b8' : (score >= 70 ? '#059669' : (score >= 40 ? '#D97706' : '#DC2626'));
                h += '<div class="sf-audit-summary">';
                if (score !== null) {
                    h += '<div class="sf-audit-summary-score" style="background:'+bg+';">'+score+'</div>';
                }
                h += '<div class="sf-audit-summary-text">';
                h += '<div class="sf-audit-summary-title">'+sfAuditI18n.health+'</div>';
                h += '<div class="sf-audit-summary-sub">'+esc(aiSum.summary || '')+'</div>';
                h += '</div>';
                h += '<div class="sf-audit-summary-counters" role="group">';
                h += '<button type="button" class="sf-audit-summary-counter sf-audit-summary-counter--critical" data-sev="critical"><span class="sf-audit-summary-num">'+(c.critical||0)+'</span><span class="sf-audit-summary-label">'+sfAuditI18n.critical+'</span></button>';
                h += '<button type="button" class="sf-audit-summary-counter sf-audit-summary-counter--warning" data-sev="warning"><span class="sf-audit-summary-num">'+(c.warning||0)+'</span><span class="sf-audit-summary-label">'+sfAuditI18n.warnings+'</span></button>';
                h += '<button type="button" class="sf-audit-summary-counter sf-audit-summary-counter--info" data-sev="info"><span class="sf-audit-summary-num">'+(c.info||0)+'</span><span class="sf-audit-summary-label">'+sfAuditI18n.info+'</span></button>';
                h += '</div></div>';

                /* no AI summary: one line saying why (the AI did not answer / no credits / not connected) */
                if (!data.ai_summary && data.ai_summary_notice) {
                    h += auditSummaryNotice(data.ai_summary_notice);
                }

                /* AI Priorities — clickable to scroll/highlight matching issue */
                if (data.ai_summary && data.ai_summary.top_priorities && data.ai_summary.top_priorities.length) {
                    h += '<div class="sf-audit-priorities"><h3><span class="dashicons dashicons-superhero-alt" style="color:#FF6B35;font-size:16px;vertical-align:text-bottom;margin-right:4px;"></span> '+sfAuditI18n.priorityPlan+'</h3>';
                    data.ai_summary.top_priorities.forEach(function(p, i){
                        var impCls = 'sf-audit-priority-impact--'+(p.impact||'medium');
                        h += '<button type="button" class="sf-audit-priority" data-priority-idx="'+i+'" data-priority-text="'+esc(p.action||'')+'">';
                        h += '<span class="sf-audit-priority-num">'+(i+1)+'</span>';
                        h += '<span class="sf-audit-priority-text">'+esc(p.action)+'</span>';
                        h += '<span class="sf-audit-priority-impact '+impCls+'">'+(p.impact||'')+'</span>';
                        h += '</button>';
                    });
                    /* Quick wins */
                    if (data.ai_summary.quick_wins && data.ai_summary.quick_wins.length) {
                        h += '<h3 style="margin-top:16px;font-size:14px;">&#9889; '+sfAuditI18n.quickWins+'</h3>';
                        h += '<div class="sf-audit-qw">';
                        data.ai_summary.quick_wins.forEach(function(w){
                            h += '<div class="sf-audit-qw-item">'+esc(w)+'</div>';
                        });
                        h += '</div>';
                    }
                    h += '</div>';
                }

                /* Issues list — wrapped so the filter bar + pagination JS picks it up */
                if (data.issues && data.issues.length) {
                    var counts = {critical:0, warning:0, info:0};
                    data.issues.forEach(function(i){ if (counts[i.severity] !== undefined) counts[i.severity]++; });
                    h += '<div id="sf-audit-issues-wrap" data-total="'+data.issues.length+'">';
                    h += '<div class="sf-audit-issues-bar">';
                    h += '<h3 class="sf-audit-issues-title">'+sfAuditI18n.allIssues+' (<span data-visible-count>'+data.issues.length+'</span>)</h3>';
                    h += '<div class="sf-audit-filters" role="group" aria-label="Severity filter">';
                    h += '<button type="button" class="sf-audit-filter is-active" data-sev="all">'+sfAuditI18n.filterAll+' ('+data.issues.length+')</button>';
                    h += '<button type="button" class="sf-audit-filter" data-sev="critical">'+sfAuditI18n.critical+' ('+counts.critical+')</button>';
                    h += '<button type="button" class="sf-audit-filter" data-sev="warning">'+sfAuditI18n.warnings+' ('+counts.warning+')</button>';
                    h += '<button type="button" class="sf-audit-filter" data-sev="info">'+sfAuditI18n.info+' ('+counts.info+')</button>';
                    h += '</div></div>';
                    h += '<div id="sf-audit-issues-list">';
                    data.issues.forEach(function(issue, issueIdx){
                        var postCount = (issue.posts && issue.posts.length) || 0;
                        var key = slugify(issue.title || ('issue-' + issueIdx));
                        var combinedIssue = (issue.title||'') + ': ' + (issue.recommendation||'');
                        h += '<div class="sf-audit-issue" data-sev="'+issue.severity+'" data-issue-key="'+esc(key)+'">';
                        h += '<div class="sf-audit-issue-header">';
                        h += '<span class="sf-audit-issue-badge sf-audit-issue-badge--'+issue.severity+'">'+issue.severity+'</span>';
                        h += '<span class="sf-audit-issue-title">'+esc(issue.title)+'</span>';
                        if (postCount > 0) {
                            h += '<span class="sf-audit-issue-count">×'+postCount+'</span>';
                        }
                        if (issue.fixable && postCount > 1) {
                            var bulkIds = issue.posts.map(function(p){ return p.id; }).join(',');
                            h += '<button type="button" class="sf-audit-bulk-fix" '
                              + 'data-ids="'+esc(bulkIds)+'" '
                              + 'data-issue-type="'+esc(issue.type || '')+'" '
                              + 'data-issue="'+esc(combinedIssue)+'">'
                              + '<span class="dashicons dashicons-superhero" style="font-size:14px;width:12px;height:12px;"></span>'
                              + (sfAuditI18n.fixAllAi ? sfAuditI18n.fixAllAi.replace('%d', postCount) : ('Fix all ' + postCount + ' with AI'))
                              + '</button>';
                        }
                        h += '</div>';
                        h += '<div class="sf-audit-issue-desc">'+esc(issue.description)+'</div>';
                        h += '<div class="sf-audit-issue-rec"><strong>'+sfAuditI18n.recommendation+':</strong> '+esc(issue.recommendation)+'</div>';
                        if (postCount) {
 // story 3: accordion — show-N-pages toggle, table inside.
                            var accId = 'sf-audit-acc-' + key;
                            var showLabel = plural(sfAuditI18n.showPages, postCount, 'Show %d pages').replace('%d', postCount);
                            var hideLabel = (sfAuditI18n.hidePages || 'Hide pages');
                            h += '<button type="button" class="sf-audit-acc-toggle" aria-expanded="false" aria-controls="'+accId+'">';
                            h += '<span class="dashicons dashicons-arrow-right" aria-hidden="true"></span>';
                            h += '<span class="sf-audit-acc-toggle-label" data-open="'+esc(hideLabel)+'" data-closed="'+esc(showLabel)+'">'+esc(showLabel)+'</span>';
                            h += '</button>';
                            h += '<div id="'+accId+'" class="sf-audit-acc" hidden>';
                            h += '<table class="sf-audit-posts-table" data-issue="'+esc(combinedIssue)+'" data-issue-type="'+esc(issue.type || '')+'">';
                            h += '<thead><tr>';
                            h += '<th class="sf-audit-col-check"><input type="checkbox" class="sf-audit-checkall" aria-label="'+esc(sfAuditI18n.selectAll || 'Select all')+'"></th>';
                            h += '<th class="sf-audit-col-title">'+esc(sfAuditI18n.pageCol || 'Page')+'</th>';
                            h += '<th class="sf-audit-col-actions"></th>';
                            h += '</tr></thead><tbody>';
                            issue.posts.forEach(function(p){
                                var editUrl = sfAuditI18n.editBaseUrl + p.id;
                                h += '<tr data-post-id="'+p.id+'">';
                                h += '<td class="sf-audit-col-check"><input type="checkbox" class="sf-audit-post-check" value="'+p.id+'" aria-label="'+esc(p.title||'')+'"></td>';
                                h += '<td class="sf-audit-col-title"><a href="'+editUrl+'" target="_blank" class="sf-audit-row-link">'+esc(p.title||'')+'</a>'
                                    + (typeof p.type === 'string' && Object.prototype.hasOwnProperty.call(sfAuditI18n.typeLabels || {}, p.type) ? '<span class="sf-audit-type-pill">'+esc(sfAuditI18n.typeLabels[p.type])+'</span>' : '')
                                    + '</td>';
                                h += '<td class="sf-audit-col-actions">';
                                h += '<a href="'+editUrl+'" target="_blank" class="sf-audit-row-edit" title="'+esc(sfAuditI18n.edit || 'Edit')+'"><span class="dashicons dashicons-edit" aria-hidden="true"></span></a>';
                                if (issue.fixable) {
                                    h += '<button type="button" class="sf-audit-row-fix sf-fix-btn" '
                                      + 'data-post="'+p.id+'" '
                                      + 'data-issue="'+esc(combinedIssue)+'" '
                                      + 'data-issue-type="'+esc(issue.type || '')+'" '
                                      + 'title="'+esc(sfAuditI18n.fixWithAI)+'">'
                                      + '<span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>'
                                      + '<span class="sf-audit-row-fix-label">'+esc(sfAuditI18n.fixWithAI)+'</span>'
                                      + '</button>';
                                } else {
 // issue type intentionally not AI-fixable —
                                    // render a "Fix manually" link to the editor with a
                                    // type-specific tooltip so it looks deliberate.
                                    var manualHints = sfAuditI18n.manualHints || {};
                                    var manualHint = manualHints[issue.type || ''] || manualHints[''] || '';
                                    h += '<a href="'+editUrl+'" target="_blank" class="sf-audit-row-manual" '
                                      + 'title="'+esc(manualHint)+'">'
                                      + '<span class="dashicons dashicons-admin-tools" aria-hidden="true"></span>'
                                      + '<span class="sf-audit-row-manual-label">'+esc(sfAuditI18n.fixManually || 'Fix manually')+'</span>'
                                      + '</a>';
                                }
                                h += '</td></tr>';
                            });
                            h += '</tbody></table></div>';
                        }
                        h += '</div>';
                    });
                    h += '</div>';// /#sf-audit-issues-list
                    h += '<nav class="sf-audit-pagination" aria-label="Issues pagination"></nav>';
                    h += '</div>';// /#sf-audit-issues-wrap
                }

                if (!data.issues || data.issues.length === 0) {
                    h += '<div style="text-align:center;padding:40px;background:#f0fdf4;border-radius:12px;margin-top:16px;">';
                    h += '<span class="dashicons dashicons-yes-alt" style="font-size:48px;width:48px;height:48px;color:#059669;"></span>';
                    h += '<h3 style="color:#059669;margin:12px 0 4px;">'+sfAuditI18n.noIssuesTitle+'</h3>';
                    h += '<p style="color:#64748b;font-size:14px;">'+sfAuditI18n.noIssuesDesc+'</p></div>';
                }

                $results.html(h);
                initIssuesPager();
                /* Update date */
                if (data.date) {
                    $date.text(sfAuditI18n.lastAudit + ' ' + data.date);
                }
            }

 // follow-up: client-side filter + pagination so 1000+ issues
            // are not dumped as a single 50-screen scroll. Default 25 / page;
            // user can change via the page-size <select>. Filter buttons cap
            // by severity (Critical / Warnings / Info / All). Pagination
            // recalculates whenever the filter changes.
            function initIssuesPager(){
                var $wrap = jQuery('#sf-audit-issues-wrap');
                if (!$wrap.length) return;
                var $list  = $wrap.find('#sf-audit-issues-list');
                var $items = $list.find('.sf-audit-issue');
                var $pager = $wrap.find('.sf-audit-pagination');
                var $count = $wrap.find('[data-visible-count]');
                var state = { sev: 'all', page: 1, perPage: 25 };

                function render(){
                    var visible = $items.filter(function(){
                        return state.sev === 'all' || jQuery(this).data('sev') === state.sev;
                    });
                    var total   = visible.length;
                    var pages   = Math.max(1, Math.ceil(total / state.perPage));
                    if (state.page > pages) state.page = pages;
                    var start = (state.page - 1) * state.perPage;
                    var end   = start + state.perPage;
                    $items.hide();
                    visible.slice(start, end).show();
                    $count.text(total);
                    // Build pager
                    if (total <= state.perPage) {
                        $pager.empty();
                        return;
                    }
                    var html = '';
                    html += '<button type="button" class="sf-audit-page sf-audit-page--nav" data-act="prev" '+(state.page<=1?'disabled':'')+'>&lsaquo; '+sfAuditI18n.prevPage+'</button>';
                    // Numbered buttons (compact: first, last, current ±2)
                    var shown = {};
                    function add(p){ if(p<1||p>pages||shown[p]) return; shown[p]=1;
                        html += '<button type="button" class="sf-audit-page'+(p===state.page?' is-active':'')+'" data-page="'+p+'">'+p+'</button>';
                    }
                    add(1);
                    if (state.page > 4) html += '<span class="sf-audit-page-gap">&hellip;</span>';
                    for (var p = state.page - 2; p <= state.page + 2; p++) add(p);
                    if (state.page < pages - 3) html += '<span class="sf-audit-page-gap">&hellip;</span>';
                    add(pages);
                    html += '<button type="button" class="sf-audit-page sf-audit-page--nav" data-act="next" '+(state.page>=pages?'disabled':'')+'>'+sfAuditI18n.nextPage+' &rsaquo;</button>';
                    html += '<label class="sf-audit-perpage">'+sfAuditI18n.perPage+': <select>';
                    [10,25,50,100].forEach(function(n){
                        html += '<option value="'+n+'"'+(state.perPage===n?' selected':'')+'>'+n+'</option>';
                    });
                    html += '</select></label>';
                    $pager.html(html);
                }

                $wrap.on('click', '.sf-audit-filter', function(){
                    $wrap.find('.sf-audit-filter').removeClass('is-active');
                    jQuery(this).addClass('is-active');
                    state.sev  = jQuery(this).data('sev');
                    state.page = 1;
                    render();
                });
                $wrap.on('click', '.sf-audit-page[data-page]', function(){ state.page = parseInt(jQuery(this).data('page'),10); render(); jQuery('html,body').animate({scrollTop:$wrap.offset().top-60},200); });
                $wrap.on('click', '.sf-audit-page[data-act="prev"]', function(){ if(state.page>1){state.page--;render();jQuery('html,body').animate({scrollTop:$wrap.offset().top-60},200);} });
                $wrap.on('click', '.sf-audit-page[data-act="next"]', function(){ state.page++; render(); jQuery('html,body').animate({scrollTop:$wrap.offset().top-60},200); });
                $wrap.on('change', '.sf-audit-perpage select', function(){ state.perPage = parseInt(jQuery(this).val(),10); state.page = 1; render(); });
                render();
            }
            // Initialise on first paint (server-rendered cached audit).
            jQuery(initIssuesPager);

 // ─── Site Audit redesign interactivity ──────────────────
            function initSiteAuditRedesign() {
                var $wrap = jQuery('#sf-audit-issues-wrap');
                if (!$wrap.length) return;

                // Story 1: clickable counters — scroll to issue block + apply severity filter
                jQuery(document).off('click.sfAuditCounter').on('click.sfAuditCounter', '.sf-audit-summary-counter', function(){
                    var sev = jQuery(this).data('sev');
                    var $btn = jQuery('.sf-audit-filter[data-sev="'+sev+'"]');
                    if ($btn.length) $btn.trigger('click');
                    jQuery('html,body').animate({ scrollTop: jQuery('#sf-audit-issues-wrap').offset().top - 40 }, 280);
                });

                // Story 2: priority item click — find matching issue by substring and scroll/highlight
                jQuery(document).off('click.sfAuditPriority').on('click.sfAuditPriority', '.sf-audit-priority', function(){
                    var action = String(jQuery(this).data('priority-text') || '').toLowerCase();
                    if (!action) return;
                    var best = null, bestScore = 0;
                    jQuery('.sf-audit-issue').each(function(){
                        var title = (jQuery(this).find('.sf-audit-issue-title').text() || '').toLowerCase();
                        var score = 0;
                        action.split(/\s+/).forEach(function(word){
                            if (word.length > 3 && title.indexOf(word) !== -1) score++;
                        });
                        if (score > bestScore) { bestScore = score; best = this; }
                    });
                    if (!best) return;
                    var $target = jQuery(best);
                    // Expand accordion if collapsed
                    var $acc = $target.find('.sf-audit-acc-toggle');
                    if ($acc.length && $acc.attr('aria-expanded') === 'false') $acc.trigger('click');
                    // Flash highlight
                    $target.addClass('sf-audit-issue--highlight');
                    setTimeout(function(){ $target.removeClass('sf-audit-issue--highlight'); }, 1800);
                    jQuery('html,body').animate({ scrollTop: $target.offset().top - 40 }, 280);
                });

                // Story 3: accordion toggle
                jQuery(document).off('click.sfAuditAcc').on('click.sfAuditAcc', '.sf-audit-acc-toggle', function(){
                    var $btn = jQuery(this);
                    var accId = $btn.attr('aria-controls') || '';
 // v3: server-rendered IDs use sanitize_title
                    // which percent-encodes Cyrillic UTF-8 (e.g.
                    // "sf-audit-acc-%d0%be%d1%82..."). jQuery's selector
                    // engine throws "Syntax error, unrecognized expression"
                    // on `%` inside `#…`, which silently kills the
                    // delegated handler — clicking Show pages did
                    // nothing on prod. document.getElementById accepts
                    // any literal ID (it doesn't run CSS-selector
                    // tokenisation), so wrap that in jQuery to keep the
                    // rest of the .prop('hidden', …) flow intact.
                    var accNode = accId ? document.getElementById(accId) : null;
                    if (!accNode) return;
                    var $acc = jQuery(accNode);
                    var open = $btn.attr('aria-expanded') === 'true';
                    $btn.attr('aria-expanded', open ? 'false' : 'true').toggleClass('is-open', !open);
                    $acc.prop('hidden', open);
                    var $lbl = $btn.find('.sf-audit-acc-toggle-label');
                    $lbl.text(open ? $lbl.attr('data-closed') : $lbl.attr('data-open'));
                });

                // Story 4: select-all + sticky bulk-fix bar
                var $bar   = jQuery('#sf-audit-bulk-bar');
                var $barN  = jQuery('#sf-audit-bulk-count');
                function updateBulkBar(){
                    var $all = jQuery('.sf-audit-post-check:checked');
                    var n = $all.length;
                    if (n === 0) { $bar.prop('hidden', true); return; }
                    $barN.text(n);
                    $bar.prop('hidden', false);
                    // Aggregate selected post IDs + associated issue (per selected table)
                    var data = [];
                    jQuery('.sf-audit-posts-table').each(function(){
                        var $t = jQuery(this);
                        var checked = $t.find('.sf-audit-post-check:checked').map(function(){ return parseInt(this.value, 10); }).get();
                        if (!checked.length) return;
                        data.push({ issue: $t.data('issue') || '', code: $t.data('issue-type') || '', ids: checked });
                    });
                    jQuery('#sf-audit-bulk-fix').data('selection', data);
                }
                jQuery(document).off('change.sfAuditCheck').on('change.sfAuditCheck', '.sf-audit-post-check, .sf-audit-checkall', function(){
                    if (jQuery(this).hasClass('sf-audit-checkall')) {
                        var on = this.checked;
                        jQuery(this).closest('table').find('.sf-audit-post-check').prop('checked', on).trigger('change');
                        return;
                    }
                    var $t = jQuery(this).closest('table');
                    var total = $t.find('.sf-audit-post-check').length;
                    var sel   = $t.find('.sf-audit-post-check:checked').length;
                    $t.find('.sf-audit-checkall').prop('checked', sel > 0 && sel === total).prop('indeterminate', sel > 0 && sel < total);
                    updateBulkBar();
                });
                jQuery('#sf-audit-bulk-clear').off('click.sfAuditClear').on('click.sfAuditClear', function(){
                    jQuery('.sf-audit-post-check,.sf-audit-checkall').prop('checked', false).prop('indeterminate', false);
                    updateBulkBar();
                });
                jQuery('#sf-audit-bulk-fix').off('click.sfAuditBulkFix').on('click.sfAuditBulkFix', function(){
                    var data = jQuery(this).data('selection') || [];
                    if (!data.length) return;
 // story 5: route text-issue groups through the drawer's
                    // bulk-review mode (one accordion per page, single Apply All).
                    // Non-text issue groups keep the legacy chunked chain-of-fixes.
                    var textGroups = [], otherGroups = [];
                    data.forEach(function(g){
 // v2: match on canonical code first, fall back
                        // to language-neutral text match (RU+EN).
                        var textCodes = ['missing_meta_title','long_title','short_title','missing_meta_desc','long_description','short_description','missing_keyword'];
                        if (g.code && textCodes.indexOf(g.code) !== -1) { textGroups.push(g); return; }
                        var lower = String(g.issue || '').toLowerCase();
                        if (/focus keyword|ключев(ое|ых) слов|meta description|meta-description|мета.?описан|meta title|seo.?title|seo.?заголов|мета.?заголов|\btitle\b/.test(lower)) textGroups.push(g);
                        else otherGroups.push(g);
                    });
                    var opened = false;
                    if (textGroups.length && typeof window.sfDrawerOpenBulk === 'function') {
                        opened = window.sfDrawerOpenBulk(textGroups);
                    }
                    // Anything drawer-incompatible still runs chunked in place.
                    otherGroups.forEach(function(group){
                        var $temp = jQuery('<button>').attr({
                            'data-ids': group.ids.join(','),
                            'data-issue': group.issue,
                        }).addClass('sf-audit-bulk-fix').css({display:'none'});
                        jQuery('body').append($temp);
                        $temp.trigger('click');
                        setTimeout(function(){ $temp.remove(); }, 0);
                    });
                    // If nothing got routed — e.g. the selection was entirely empty
                    // after filtering — fall back to the old behaviour so the user
                    // doesn't get a silent no-op.
                    if (!opened && !otherGroups.length) {
                        data.forEach(function(group){
                            var $temp = jQuery('<button>').attr({
                                'data-ids': group.ids.join(','),
                                'data-issue': group.issue,
                            }).addClass('sf-audit-bulk-fix').css({display:'none'});
                            jQuery('body').append($temp);
                            $temp.trigger('click');
                            setTimeout(function(){ $temp.remove(); }, 0);
                        });
                    }
                });

                updateBulkBar();
            }
            jQuery(initSiteAuditRedesign);
            // Re-init after a fresh render
            jQuery(document).ajaxComplete(function(_e, _x, settings){
                if (settings && settings.data && /action=rankforge_run_audit/.test(String(settings.data))) {
                    setTimeout(initSiteAuditRedesign, 20);
                }
            });

            function esc(s) {
                if (!s) return '';
                var d = document.createElement('div');
                d.appendChild(document.createTextNode(s));
                return d.innerHTML;
            }

            // The form of a count message for n, from a plural table (RANKFORGE_JS_Plural::table()); 200 and more take
            // the form of 100 + n % 100. The English template when the table is missing.
            function plural(entry, n, fallback) {
                var k = Math.abs(Math.floor(Number(n))) || 0;
                var form = entry && entry.forms && entry.index
                    ? entry.forms[entry.index[k < 200 ? k : 100 + (k % 100)]]
                    : undefined;
                return typeof form === 'string' ? form : fallback;
            }
        });
JS
        ); ?>
        <?php
    }

    /**
 * Does the audit walk WooCommerce products too? It asks the Pro add-on which post types it walks (the shop
 * can take products out with `rankforge/audit_post_types`), so the words on the screen are about what the
 * audit really reads. Without the add-on, or with one from before products, the answer is no and every
 * sentence stays what it was.
 */
    public static function audit_covers_products(): bool {
        if (class_exists('RANKFORGE_Site_Audit') && method_exists('RANKFORGE_Site_Audit', 'audit_post_types')) {
            return in_array('product', (array) RANKFORGE_Site_Audit::audit_post_types(), true);
        }
        return false;
    }

    /**
 * The two sentences of the confirm dialog of a bulk fix. It says "posts" as long as the audit reads posts
 * and pages; once products are in the audit, the rows picked may be products, so it says "items".
 *
 * The number is the script's (the rows picked, admin.js), so each sentence is a plural table
 * (RANKFORGE_JS_Plural::table) that sfPlural picks the form of that number from.
 *
 * @return array{msg:array{forms:string,index:int},title:array{forms:string,index:int}}
 */
    public static function audit_bulk_confirm_texts(): array {
        if (self::audit_covers_products()) {
            return [
                'msg'   => RANKFORGE_JS_Plural::table(static function ($n) {
                    /* translators: 1: number of items (the sentence takes the form of this number), 2: batch size */
                    return _n('Apply AI fix to %1$d item? This spends credits per item. Processing in batches of %2$d to avoid timeouts.', 'Apply AI fix to %1$d items? This spends credits per item. Processing in batches of %2$d to avoid timeouts.', $n, 'rank-forge');
                }),
                'title' => RANKFORGE_JS_Plural::table(static function ($n) {
                    /* translators: %d: number of items */
                    return _n('Apply AI fix to %d item?', 'Apply AI fix to %d items?', $n, 'rank-forge');
                }),
            ];
        }
        return [
            'msg'   => RANKFORGE_JS_Plural::table(static function ($n) {
                /* translators: 1: number of posts (the sentence takes the form of this number), 2: batch size */
                return _n('Apply AI fix to %1$d post? This spends credits per post. Processing in batches of %2$d to avoid timeouts.', 'Apply AI fix to %1$d posts? This spends credits per post. Processing in batches of %2$d to avoid timeouts.', $n, 'rank-forge');
            }),
            'title' => RANKFORGE_JS_Plural::table(static function ($n) {
                /* translators: %d: number of posts */
                return _n('Apply AI fix to %d post?', 'Apply AI fix to %d posts?', $n, 'rank-forge');
            }),
        ];
    }

    /**
 * The names the audit screen puts next to a row that is neither a post nor a page (a WooCommerce product,
 * a post type a developer added to the audit), as [post type => singular name].
 *
 * The name is the one the post type registers itself, already in the site language, so there is nothing
 * new to translate. Posts and pages get no label: a site without such content looks exactly as before.
 *
 * @return array<string,string>
 */
    public static function audit_type_labels(): array {
        $labels = [];
        foreach (get_post_types(['public' => true], 'objects') as $type => $object) {
            if (in_array($type, ['post', 'page', 'attachment'], true) || !is_object($object)) {
                continue;
            }
            $name = isset($object->labels->singular_name) ? (string) $object->labels->singular_name : '';
            if ($name === '' && isset($object->label)) {
                $name = (string) $object->label;
            }
            if ($name !== '') {
                $labels[(string) $type] = $name;
            }
        }
        return $labels;
    }

    /**
 * The one line under the health strip that says why a Site Audit has no AI summary (BUG-RANK-SEOAUD-01).
 *
 * The Pro audit is saved with or without the AI summary; when the AI was asked and gave none it carries
 * `ai_summary_notice` {code, message, link}. A refusal the person acts on (not connected, the connection is no longer
 * valid, no credits) is shown in the gateway's words with a link to connect or to buy credits; anything else is the AI
 * not answering. The words and the link come from the gateway: the text is escaped and the link is drawn only when it is
 * an http(s) address. The same line is drawn by `auditSummaryNotice` in the page script after a run.
 *
 * @param mixed $notice The `ai_summary_notice` of the stored audit.
 * @return string HTML, empty when there is no notice.
 */
    public static function audit_summary_notice_html($notice): string {
        if (!is_array($notice) || !$notice) {
            return '';
        }
        $code    = isset($notice['code']) && is_scalar($notice['code']) ? (string) $notice['code'] : '';
        $message = isset($notice['message']) && is_scalar($notice['message']) ? trim((string) $notice['message']) : '';
        $link    = isset($notice['link']) && is_scalar($notice['link']) ? trim((string) $notice['link']) : '';

        $connect = in_array($code, ['not_connected', 'credits_connection_invalid'], true);
        $credits = in_array($code, ['credits_account_exhausted', 'credits_exhausted', 'ai_connection_lost', 'ai_in_progress', 'ai_key_reused'], true);
        if ((!$connect && !$credits) || $message === '') {
            return '<p class="sf-audit-ai-notice" role="status">'
                . esc_html__('The AI did not answer, so this audit has no AI summary. Run it again in a moment to get one.', 'rank-forge')
                . '</p>';
        }

        $html = '<p class="sf-audit-ai-notice" role="status">'
            . esc_html__('This audit has no AI summary.', 'rank-forge') . ' ' . esc_html($message);
        $href = preg_match('#^https?://#i', $link) ? esc_url($link) : '';
        if ($href !== '') {
            $label = $connect ? __('Connect Avakode account', 'rank-forge') : __('Buy credits', 'rank-forge');
            $html .= ' <a href="' . $href . '" rel="noopener noreferrer">' . esc_html($label) . '</a>';
        }
        return $html . '</p>';
    }

    /**
 * Render server-side cached audit results (used on initial page load).
 */
    private function render_audit_results($data) {
        $counts = $data['counts'] ?? [];
        $ai = $data['ai_summary'] ?? null;
        $type_labels = self::audit_type_labels();
        ?>

        <?php
            // compact hero strip combines health score + 3 severity
            // counters into one row. Counters are anchor-buttons — clicking
            // smooth-scrolls to the issue list and activates the matching filter.
            $score = isset($ai['health_score']) ? (int)$ai['health_score'] : null;
            $bg    = $score === null ? '#94a3b8' : ($score >= 70 ? '#059669' : ($score >= 40 ? '#D97706' : '#DC2626'));
        ?>
        <div class="sf-audit-summary">
            <?php if ($score !== null): ?>
            <div class="sf-audit-summary-score" style="background:<?php echo esc_attr($bg); ?>;"><?php echo (int) $score; ?></div>
            <?php endif; ?>
            <div class="sf-audit-summary-text">
                <div class="sf-audit-summary-title"><?php esc_html_e('SEO Health', 'rank-forge'); ?></div>
                <div class="sf-audit-summary-sub"><?php echo esc_html($ai['summary'] ?? ''); ?></div>
            </div>
            <div class="sf-audit-summary-counters" role="group" aria-label="Severity counters">
                <button type="button" class="sf-audit-summary-counter sf-audit-summary-counter--critical" data-sev="critical">
                    <span class="sf-audit-summary-num"><?php echo (int)($counts['critical'] ?? 0); ?></span>
                    <span class="sf-audit-summary-label"><?php esc_html_e('Critical', 'rank-forge'); ?></span>
                </button>
                <button type="button" class="sf-audit-summary-counter sf-audit-summary-counter--warning" data-sev="warning">
                    <span class="sf-audit-summary-num"><?php echo (int)($counts['warning'] ?? 0); ?></span>
                    <span class="sf-audit-summary-label"><?php esc_html_e('Warnings', 'rank-forge'); ?></span>
                </button>
                <button type="button" class="sf-audit-summary-counter sf-audit-summary-counter--info" data-sev="info">
                    <span class="sf-audit-summary-num"><?php echo (int)($counts['info'] ?? 0); ?></span>
                    <span class="sf-audit-summary-label"><?php esc_html_e('Info', 'rank-forge'); ?></span>
                </button>
            </div>
        </div>
        <?php
            // BUG-RANK-SEOAUD-01: no AI summary → one line saying why (the AI did not answer / no credits / not connected).
            if (empty($ai) && !empty($data['ai_summary_notice'])) {
                echo self::audit_summary_notice_html($data['ai_summary_notice']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped inside (esc_html, esc_url)
            }
        ?>

        <?php if ($ai && !empty($ai['top_priorities'])): ?>
        <div class="sf-audit-priorities">
            <h3><span class="dashicons dashicons-superhero-alt" style="color:#FF6B35;font-size:16px;vertical-align:text-bottom;margin-right:4px;"></span> <?php esc_html_e('AI: Priority Action Plan', 'rank-forge'); ?></h3>
            <?php foreach ($ai['top_priorities'] as $i => $p): ?>
            <button type="button"
                    class="sf-audit-priority"
                    data-priority-idx="<?php echo (int) $i; ?>"
                    data-priority-text="<?php echo esc_attr($p['action'] ?? ''); ?>"
                    <?php /* translators: %s: the SEO issue action text */ ?>
                    aria-label="<?php echo esc_attr(sprintf(__('Jump to the matching issue — %s', 'rank-forge'), $p['action'] ?? '')); ?>">
                <span class="sf-audit-priority-num"><?php echo esc_html( $i + 1 ); ?></span>
                <span class="sf-audit-priority-text"><?php echo esc_html($p['action'] ?? ''); ?></span>
                <span class="sf-audit-priority-impact sf-audit-priority-impact--<?php echo esc_attr($p['impact'] ?? 'medium'); ?>"><?php echo esc_html($p['impact'] ?? ''); ?></span>
            </button>
            <?php endforeach; ?>

            <?php if (!empty($ai['quick_wins'])): ?>
            <h3 style="margin-top:16px;font-size:14px;">&#9889; <?php esc_html_e('Quick Wins', 'rank-forge'); ?></h3>
            <div class="sf-audit-qw">
                <?php foreach ($ai['quick_wins'] as $w): ?>
                <div class="sf-audit-qw-item"><?php echo esc_html($w); ?></div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($data['issues'])):
            $sev_counts = ['critical'=>0,'warning'=>0,'info'=>0];
            foreach ($data['issues'] as $i) { if (isset($sev_counts[$i['severity']])) $sev_counts[$i['severity']]++; }
        ?>
        <div id="sf-audit-issues-wrap" data-total="<?php echo esc_attr( count($data['issues']) ); ?>">
            <div class="sf-audit-issues-bar">
                <h3 class="sf-audit-issues-title"><?php printf(esc_html__('All issues found', 'rank-forge')); ?> (<span data-visible-count><?php echo esc_html( count($data['issues']) ); ?></span>)</h3>
                <div class="sf-audit-filters" role="group" aria-label="Severity filter">
                    <button type="button" class="sf-audit-filter is-active" data-sev="all"><?php esc_html_e('All', 'rank-forge'); ?> (<?php echo esc_html( count($data['issues']) ); ?>)</button>
                    <button type="button" class="sf-audit-filter" data-sev="critical"><?php esc_html_e('Critical', 'rank-forge'); ?> (<?php echo esc_html( $sev_counts['critical'] ); ?>)</button>
                    <button type="button" class="sf-audit-filter" data-sev="warning"><?php esc_html_e('Warnings', 'rank-forge'); ?> (<?php echo esc_html( $sev_counts['warning'] ); ?>)</button>
                    <button type="button" class="sf-audit-filter" data-sev="info"><?php esc_html_e('Info', 'rank-forge'); ?> (<?php echo esc_html( $sev_counts['info'] ); ?>)</button>
                </div>
            </div>
            <div id="sf-audit-issues-list">
        <?php foreach ($data['issues'] as $issue):
            $post_count = count($issue['posts'] ?? []);
            $all_post_ids = array_map(function($p){ return (int)$p['id']; }, $issue['posts'] ?? []);
        ?>
        <?php
            $issue_key = sanitize_title($issue['title']) ?: md5($issue['title']);
            $combined_issue = ($issue['title'] ?? '') . ': ' . ($issue['recommendation'] ?? '');
        ?>
        <div class="sf-audit-issue" data-sev="<?php echo esc_attr($issue['severity']); ?>" data-issue-key="<?php echo esc_attr($issue_key); ?>">
            <div class="sf-audit-issue-header">
                <span class="sf-audit-issue-badge sf-audit-issue-badge--<?php echo esc_attr($issue['severity']); ?>"><?php echo esc_html($issue['severity']); ?></span>
                <span class="sf-audit-issue-title"><?php echo esc_html($issue['title']); ?></span>
                <?php if ($post_count > 0): ?>
                <?php /* translators: %d: number of posts affected by the issue */ ?>
                <span class="sf-audit-issue-count" title="<?php echo esc_attr(sprintf(_n('%d post affected', '%d posts affected', $post_count, 'rank-forge'), $post_count)); ?>">×<?php echo esc_html( $post_count ); ?></span>
                <?php endif; ?>
                <?php if (!empty($issue['fixable']) && $post_count > 1): ?>
                <button type="button"
                        class="sf-audit-bulk-fix"
                        data-ids="<?php echo esc_attr(implode(',', $all_post_ids)); ?>"
                        data-issue="<?php echo esc_attr($combined_issue); ?>"
                        data-issue-type="<?php echo esc_attr($issue['type'] ?? ''); ?>"
                        title="<?php esc_attr_e('Apply AI fix to all affected posts', 'rank-forge'); ?>">
                    <span class="dashicons dashicons-superhero" style="font-size:14px;width:12px;height:12px;"></span>
                    <?php /* translators: %d: number of posts to fix */ ?>
                    <?php printf(esc_html__('Fix all %d with AI', 'rank-forge'), esc_html($post_count)); ?>
                </button>
                <?php endif; ?>
            </div>
            <div class="sf-audit-issue-desc"><?php echo esc_html($issue['description']); ?></div>
            <div class="sf-audit-issue-rec"><strong><?php esc_html_e('Recommendation', 'rank-forge'); ?>:</strong> <?php echo esc_html($issue['recommendation']); ?></div>
            <?php if (!empty($issue['posts'])): ?>
            <?php
                // story 3: hide the post list behind an accordion — click
                // "Show N pages" to reveal the table. Table has checkboxes for
                // bulk-select and actions that appear on row hover.
                $acc_id = 'sf-audit-acc-' . $issue_key;
            ?>
            <button type="button" class="sf-audit-acc-toggle" aria-expanded="false" aria-controls="<?php echo esc_attr($acc_id); ?>">
                <span class="dashicons dashicons-arrow-right" aria-hidden="true"></span>
                <?php /* translators: %d: number of pages to show/hide */ ?>
                <span class="sf-audit-acc-toggle-label" data-open="<?php esc_attr_e('Hide pages', 'rank-forge'); ?>" data-closed="<?php echo esc_attr(sprintf(_n('Show %d page', 'Show %d pages', $post_count, 'rank-forge'), $post_count)); ?>"><?php echo esc_html(sprintf(_n('Show %d page', 'Show %d pages', $post_count, 'rank-forge'), $post_count)); ?></span>
            </button>
            <div id="<?php echo esc_attr($acc_id); ?>" class="sf-audit-acc" hidden>
                <table class="sf-audit-posts-table" data-issue="<?php echo esc_attr($combined_issue); ?>" data-issue-type="<?php echo esc_attr($issue['type'] ?? ''); ?>">
                    <thead>
                        <tr>
                            <th class="sf-audit-col-check"><input type="checkbox" class="sf-audit-checkall" aria-label="<?php esc_attr_e('Select all pages', 'rank-forge'); ?>"></th>
                            <th class="sf-audit-col-title"><?php esc_html_e('Page', 'rank-forge'); ?></th>
                            <th class="sf-audit-col-actions"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($issue['posts'] as $p): ?>
                        <tr data-post-id="<?php echo (int) $p['id']; ?>">
                            <td class="sf-audit-col-check"><input type="checkbox" class="sf-audit-post-check" value="<?php echo (int) $p['id']; ?>" aria-label="<?php echo esc_attr($p['title']); ?>"></td>
                            <td class="sf-audit-col-title">
                                <a href="<?php echo esc_url( admin_url('post.php?action=edit&post=' . (int)$p['id']) ); ?>" target="_blank" class="sf-audit-row-link">
                                    <?php echo esc_html($p['title']); ?>
                                </a>
                                <?php if (isset($p['type']) && is_string($p['type']) && isset($type_labels[$p['type']])): ?>
                                <span class="sf-audit-type-pill"><?php echo esc_html($type_labels[$p['type']]); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="sf-audit-col-actions">
                                <a href="<?php echo esc_url( admin_url('post.php?action=edit&post=' . (int)$p['id']) ); ?>" target="_blank" class="sf-audit-row-edit" title="<?php esc_attr_e('Edit', 'rank-forge'); ?>">
                                    <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                                </a>
                                <?php if (!empty($issue['fixable'])): ?>
                                <button type="button"
                                        class="sf-audit-row-fix sf-fix-btn"
                                        data-post="<?php echo (int) $p['id']; ?>"
                                        data-issue="<?php echo esc_attr($combined_issue); ?>"
                                        data-issue-type="<?php echo esc_attr($issue['type'] ?? ''); ?>"
                                        title="<?php esc_attr_e('Fix with AI', 'rank-forge'); ?>">
                                    <span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>
                                    <span class="sf-audit-row-fix-label"><?php esc_html_e('Fix with AI', 'rank-forge'); ?></span>
                                </button>
                                <?php else:
                                    // this issue type is intentionally NOT AI-fixable
                                    // (e.g. "focus keyword not set" needs a human editorial
                                    // decision). Show a "Fix manually" link to the post editor
                                    // with a tooltip explaining what to do, so the absent AI
                                    // button reads as a deliberate choice, not a broken UI.
                                    $manual_hint = class_exists('RANKFORGE_Site_Audit') ? RANKFORGE_Site_Audit::manual_fix_hint($issue['type'] ?? '') : '';
                                ?>
                                <a href="<?php echo esc_url( admin_url('post.php?action=edit&post=' . (int)$p['id']) ); ?>"
                                   target="_blank"
                                   class="sf-audit-row-manual"
                                   title="<?php echo esc_attr($manual_hint); ?>">
                                    <span class="dashicons dashicons-admin-tools" aria-hidden="true"></span>
                                    <span class="sf-audit-row-manual-label"><?php esc_html_e('Fix manually', 'rank-forge'); ?></span>
                                </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
            </div><!-- /#sf-audit-issues-list -->
            <nav class="sf-audit-pagination" aria-label="Issues pagination"></nav>
        </div><!-- /#sf-audit-issues-wrap -->
        <?php else: ?>
        <div style="text-align:center;padding:40px;background:#f0fdf4;border-radius:12px;margin-top:16px;">
            <span class="dashicons dashicons-yes-alt" style="font-size:48px;width:48px;height:48px;color:#059669;"></span>
            <h3 style="color:#059669;margin:12px 0 4px;"><?php esc_html_e('Great! No issues found.', 'rank-forge'); ?></h3>
            <p style="color:#64748b;font-size:14px;"><?php esc_html_e('Your site is well optimised.', 'rank-forge'); ?></p>
        </div>
        <?php endif; ?>
        <?php
    }

    public function enqueue_assets($hook) {
        $v = RANKFORGE_VERSION . '.' . filemtime(RANKFORGE_DIR . 'assets/js/admin.js');
        wp_enqueue_style('rankforge-admin', RANKFORGE_URL . 'assets/css/admin.css', [], $v);
        // media uploader for the per-post Social Media Image picker in
        // the SEO metabox.
        if (in_array($hook, ['post.php', 'post-new.php'], true)) {
            wp_enqueue_media();
        }
        // shared modal dialog utility (window.sfModal) — loaded as a
        // dependency so every admin.js handler + inline page script can use it.
        wp_enqueue_script('rankforge-modal', RANKFORGE_URL . 'assets/js/sf-modal.js', [], $v, true);
        wp_enqueue_script('rankforge-admin', RANKFORGE_URL . 'assets/js/admin.js', ['jquery', 'rankforge-modal'], $v, true);
        $bulk_confirm = self::audit_bulk_confirm_texts();
        // The Fix all dialog of the SEO metabox counts the issues the live list shows, so its title and its sentence
        // are one plural table (sfPlural in admin.js), handed under both of their keys.
        $fix_n_issues = RANKFORGE_JS_Plural::table(static function ($n) {
            /* translators: %d: number of issues */
            return _n('Apply AI fix to %d issue?', 'Apply AI fix to %d issues?', $n, 'rank-forge');
        });
        // The repeat button of the bulk fix: the number of posts still to do picks the form (sfPlural in admin.js).
        $retry_count_left = RANKFORGE_JS_Plural::table(static function ($n) {
            /* translators: %d: number of posts still to fix */
            return _n('Retry (%d left)', 'Retry (%d left)', $n, 'rank-forge');
        });
        wp_localize_script('rankforge-admin', 'rankforgeAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'restUrl' => rest_url('rankforge/v1'),
            'nonce' => wp_create_nonce('rankforge_nonce'),
            'restNonce' => wp_create_nonce('wp_rest'),
            // Per-issue help (code → {url, summary, cta}) for the "?" tooltip
            // that renderIssuesList draws next to each issue.
            'issueHelp' => class_exists('RANKFORGE_Analyzer') ? RANKFORGE_Analyzer::issue_help_localized() : [],
            // User-visible strings that get rendered from JS into the DOM.
            // Centralized here so translators only see them in the .pot
            // file once. Reference from JS as `rankforgeAdmin.i18n.<key>`.
            'i18n' => [
                'analyzingContent' => __('Analyzing content…', 'rank-forge'),
                'optimizationFailed' => __('Optimization failed', 'rank-forge'),
                'example'          => __('Example', 'rank-forge'),
                'hide'             => __('Hide', 'rank-forge'),
                'apply'            => __('Apply', 'rank-forge'),
                'applying'         => __('Applying…', 'rank-forge'),
                'applied'          => __('Applied!', 'rank-forge'),
                'close'            => __('Close', 'rank-forge'),
                'cancel'           => __('Cancel', 'rank-forge'),
                'regenerate'       => __('Regenerate', 'rank-forge'),
                'applyAndSave'     => __('Apply & Save', 'rank-forge'),
                'saved'            => __('Saved', 'rank-forge'),
                'saveFailed'       => __('Save failed', 'rank-forge'),
                'requestFailed'    => __('Request failed — please try again.', 'rank-forge'),
                'fixing'           => __('Fixing…', 'rank-forge'),
                'linking'          => __('Linking…', 'rank-forge'),
                'autoLinkFailed'   => __('Auto-link failed', 'rank-forge'),
                'aiSuggestion'     => __('AI suggestion', 'rank-forge'),
                'currentLabel'     => __('Current', 'rank-forge'),
                'noValueYet'       => __('No value set yet', 'rank-forge'),
                'unsavedChanges'   => __('Unsaved changes', 'rank-forge'),
                'keepEditing'      => __('Keep editing', 'rank-forge'),
                'unsavedAiHint'    => __('You have unsaved changes in the AI suggestion. Discard them?', 'rank-forge'),
                'analysingPage'    => __('Analysing page content…', 'rank-forge'),
                'couldNotGenerate' => __('Could not generate suggestion.', 'rank-forge'),
                'words'            => __('words', 'rank-forge'),
                'keywordLabel'     => __('keyword', 'rank-forge'),
                'seoStrength'      => __('SEO Content Strength', 'rank-forge'),
                'genTitleFailed'   => __('AI title/description generation failed.', 'rank-forge'),
                'genKeywordFailed' => __('AI keyword generation failed.', 'rank-forge'),
                'genTitleEmpty'    => __('Could not generate title.', 'rank-forge'),
                'genDescEmpty'     => __('Could not generate description.', 'rank-forge'),
                'genKeywordEmpty'  => __('Could not generate keyword.', 'rank-forge'),
                'insertLinksFailed' => __('Could not insert links.', 'rank-forge'),
                'bulkFixFailed'    => __('Bulk fix failed', 'rank-forge'),
                'bulkFixStopped'   => __('Bulk fix stopped', 'rank-forge'),
                'noIssuesFound'    => __('No issues found!', 'rank-forge'),
                'fix'              => __('Fix', 'rank-forge'),
                'spendsAiCredits'  => __('Spends AI credits', 'rank-forge'),
                // Drawer / bulk-review UI strings.
                'applyAndSave'     => __('Apply & Save', 'rank-forge'),
                'reviewAiFixes'    => __('Review AI fixes', 'rank-forge'),
                'editEachSuggestion' => __('Edit each suggestion, then Apply All to save them together.', 'rank-forge'),
                'applyAll'         => __('Apply All', 'rank-forge'),
                'noValueSetYet'    => __('No value set yet', 'rank-forge'),
                'currentValue'     => __('Current value', 'rank-forge'),
                'aiSuggestionEdit' => __('AI suggestion — edit to taste', 'rank-forge'),
                'current'          => __('Current', 'rank-forge'),
                'characters'       => __('characters', 'rank-forge'),
                'generateSeoTitle' => __('Generate SEO title', 'rank-forge'),
                'generateMetaDesc' => __('Generate meta description', 'rank-forge'),
                'generateKeyword'  => __('Generate focus keyword', 'rank-forge'),
                'aiRewrite'        => __('AI rewrite', 'rank-forge'),
                'forPost'          => __('for', 'rank-forge'),
                // Status strings for bulk/single fix flows.
                'fixed'            => __('Fixed', 'rank-forge'),
                'fixing'           => __('Fixing…', 'rank-forge'),
                'error'            => __('Error', 'rank-forge'),
                'creditsExhausted' => __('Your Avakode account has no credits left.', 'rank-forge'),
                'outOfCredits'     => __('Out of credits', 'rank-forge'),
                'resetsOn'         => __('Resets on', 'rank-forge'),
                // The bulk fix waits at a step still running and offers a repeat after a lost answer (admin.js runBatch).
                'aiWaiting'        => __('Waiting for the AI…', 'rank-forge'),
                'retryCountLeft'   => $retry_count_left,
                // A request answered as given before (its answer lost on the way, nothing charged): a new attempt is
                // offered at its price (admin.js sfOfferAgain).
                'fixAgain'         => __('Fix again', 'rank-forge'),
                'generateAgain'    => __('Generate again', 'rank-forge'),
                'againCosts'       => RANKFORGE_JS_Plural::table(static function ($n) {
                    /* translators: %d: number of AI credits a new attempt spends */
                    return _n('A new attempt spends %d credit.', 'A new attempt spends %d credits.', $n, 'rank-forge');
                }),
                'partialSuccess'   => __('Partial success', 'rank-forge'),
                // Content fix / expand / ToC / external links buttons.
                'expandWithAI'     => __('Expand with AI', 'rank-forge'),
                'insertToc'        => __('Insert ToC', 'rank-forge'),
                'suggestLinks'     => __('Suggest links', 'rank-forge'),
                'addToSubheading'  => __('Add to subheading', 'rank-forge'),
                // Confirm dialogs for bulk-fix flows (the bulk ones are applyAiBulkMsg / applyAiBulkTitle below).
                'applyAiFixSingleTitle' => $fix_n_issues,
                /* translators: %d: number of remaining fixes */
                'fixCountOf'       => __('Fix %d', 'rank-forge'),
                // Inline metabox / audit JS strings.
                'selectSocialImage'    => __('Select Social Media Image', 'rank-forge'),
                'useThisImage'         => __('Use this image', 'rank-forge'),
                'changeImage'          => __('Change image', 'rank-forge'),
                'aiGenerationFailed'   => __('AI generation failed', 'rank-forge'),
                'aiRequestFailed'      => __('AI request failed', 'rank-forge'),
                'requestFailed2'       => __('Request failed', 'rank-forge'),
                'closeDrawer'          => __('Close', 'rank-forge'),
                'unsavedChangesClose'  => __('You have unsaved changes in the AI suggestion. Close anyway?', 'rank-forge'),
                'couldNotSave'         => __('Could not save.', 'rank-forge'),
                'mediaUnavailable'     => __('Media uploader unavailable.', 'rank-forge'),
                'uploadUnavailable'    => __('Upload unavailable', 'rank-forge'),
                'contentOptFailed'     => __('Content optimization failed. Check API key in Rank Forge Settings.', 'rank-forge'),
                'aiGenFailed'          => __('AI generation failed. Check API key in Rank Forge → Settings.', 'rank-forge'),
                'aiGenKeywordFailed'   => __('AI keyword generation failed. Check API key in Rank Forge → Settings.', 'rank-forge'),
                'keywordLoading'       => __('Keyword…', 'rank-forge'),
                'titleDescLoading'     => __('Title + Description…', 'rank-forge'),
                'autoLinkBtn'          => __('Auto-Link', 'rank-forge'),
                'linkedSuccess'        => __('Linked!', 'rank-forge'),
                'autoLinkFailedMsg'    => __('Auto-link failed', 'rank-forge'),
                'seoContentStrength'   => __('SEO Content Strength', 'rank-forge'),
                'noVariablesMatch'     => __('No variables match', 'rank-forge'),
                // Site-wide analysis: the card on the Dashboard and Settings → Automation read the same strings (rankforgeBulkSummary in admin.js).
                'bulkDoneStatus'       => __('Done!', 'rank-forge'),
                'bulkPostsAnalyzed'    => __('posts analyzed.', 'rank-forge'),
                /* translators: 1: posts analyzed, 2: posts in the run, 3: posts whose analysis request failed */
                'bulkPartial'          => __('%1$d of %2$d analyzed. %3$d failed.', 'rank-forge'),
                /* translators: %d: number of posts the analysis keeps failing on */
                'bulkStuck'            => __('Posts that could not be analyzed: %d', 'rank-forge'),
                'bulkStuckOpen'        => __('Open the first one', 'rank-forge'),
                // Drawer / bulk-preview inline strings not yet in bag.
                'creditsExhaustedShort' => __('Credits exhausted.', 'rank-forge'),
                'previewFailed'        => __('Preview failed.', 'rank-forge'),
                'requestFailedShort'   => __('Request failed.', 'rank-forge'),
                // Bulk apply summary.
                /* translators: 1: applied count, 2: total count, 3: failed count */
                'appliedNofM'          => __('Applied %1$d of %2$d. %3$d failed — see individual items for details.', 'rank-forge'),
                // Fix-btn button text & titles.
                'fixingEllipsis'       => __('Fixing...', 'rank-forge'),
                'fixedExcl'            => __('Fixed!', 'rank-forge'),
                'noLinksAdded'         => __('No links were added.', 'rank-forge'),
                /* translators: 1: fixed count, 2: total count */
                'fixedCount'           => __('Fixed %1$d/%2$d', 'rank-forge'),
                // Fix all: the issues the server answered as done before (nothing charged now), apart from the fixed count.
                'fixedEarlierCount'    => RANKFORGE_JS_Plural::table(static function ($n) {
                    /* translators: %d: number of issues of the post that were fixed before this run (nothing was charged for them now) */
                    return _n('%d was already fixed earlier', '%d were already fixed earlier', $n, 'rank-forge');
                }),
                /* translators: %d: number of SEO fixes that could not be applied */
                // _x, not __: the shared Suite dashboard already translates
                // '%d failed' as a plural, for failed flow runs. One English
                // string, two meanings, one compiled catalogue — the context
                // is what keeps them apart and tells a translator which is which.
                /* translators: %d is how many fixes failed in this run. */
                'fixCountFailed'       => _x('%d failed', 'inline fix counter', 'rank-forge'),
                /* translators: 1: current item number, 2: total count */
                'fixingCountOf'        => __('Fixing %1$d/%2$d…', 'rank-forge'),
                /* translators: 1: fixed count, 2: total count */
                'fixedCountTotal'      => __('Fixed %1$d/%2$d', 'rank-forge'),
                // renderIssuesList button titles.
                'previewBeforeApplying' => __('Preview the change before applying', 'rank-forge'),
                'expandWithAITitle'    => __('Preview an AI expansion before applying', 'rank-forge'),
                'insertTocTitle'       => __('Build a table of contents from your headings', 'rank-forge'),
                'suggestLinksTitle'    => __('Preview AI external-link suggestions before applying', 'rank-forge'),
                'addToSubheadingTitle' => __('Rewrite one subheading to include the focus keyword', 'rank-forge'),
                // Bulk-fix confirm dialog strings ("posts", or "items" once products are in the audit).
                'applyAiBulkMsg'       => $bulk_confirm['msg'],
                'applyAiBulkTitle'     => $bulk_confirm['title'],
                // Fix-all confirm dialog strings. Single %d forms, like the bulk
                // strings above: the old '%1$d issue%2$s' shape had JS glue an
                // English 's' into the translated sentence, so every non-English
                // locale rendered a word with a stray Latin s on it. Each is a
                // plural table now: the form is the one the language gives n.
                'applyFixNIssues'      => $fix_n_issues,
                'spendsTotalCredits'   => RANKFORGE_JS_Plural::table(static function ($n) {
                    /* translators: %d: number of credits */
                    return _n('This spends about %d credit in total.', 'This spends about %d credits in total.', $n, 'rank-forge');
                }),
                'spendsAiCreditsMsg'   => __('This spends AI credits.', 'rank-forge'),
                'fixAll'               => __('Fix all', 'rank-forge'),
                // The Fix-all button's label (sfFixAllButton), the same words the metabox prints.
                /* translators: %d: number of fixable SEO issues */
                'fixAllCount'          => __('Fix all %d', 'rank-forge'),
                // Fix-all running labels.
                /* translators: %d: number of items being fixed */
                'fixingCount'          => __('Fixing %d…', 'rank-forge'),
                'fixFailed'            => __('Fix failed', 'rank-forge'),
                /* translators: %d: number of SEO fixes that could not be applied */
                'fixFailedCount'       => _x('%d failed', 'inline fix counter', 'rank-forge'),
                // Auto-link inline labels.
                'linkingEllipsis'      => __('Linking...', 'rank-forge'),
                'autoLinkLabel'        => __('Auto-Link', 'rank-forge'),
                'linkedExcl'           => __('Linked!', 'rank-forge'),
                // Content optimizer inline labels.
                'optimizationFailed2'  => __('Optimization failed', 'rank-forge'),
                'contentOptFailed2'    => __('Content optimization failed. Check API key in Rank Forge Settings.', 'rank-forge'),
                'applyFailed'          => __('Apply failed', 'rank-forge'),
                // AI readiness inline labels.
                'aiSearchReadiness'    => __('AI Search Readiness', 'rank-forge'),
                'aiSearchReadinessSub' => __('How well your content performs in AI search engines', 'rank-forge'),
                'strengths'            => __('Strengths:', 'rank-forge'),
                'suggestions'          => __('Suggestions:', 'rank-forge'),
                // sfRunBulkFix running progress labels.
                /* translators: 1: batch number, 2: total batches */
                'bulkFixBatch'         => __('Batch %1$d/%2$d failed', 'rank-forge'),
                'creditsExhaustedNote' => __('credits exhausted', 'rank-forge'),
                // Gutenberg sidebar strings.
                'seoScore'             => __('SEO Score', 'rank-forge'),
                'outOf100'             => __('out of 100', 'rank-forge'),
                'issuesPanelTitle'     => __('Issues', 'rank-forge'),
                'noIssuesFound'        => __('No issues found!', 'rank-forge'),
                'schemaMarkup'         => __('Schema Markup', 'rank-forge'),
                'detectedTypes'        => __('Detected types', 'rank-forge'),
                'noSchemaYet'          => __('No schema generated yet. Click "Update Schema" to detect and generate schema markup for this post.', 'rank-forge'),
                'contentChangedSchema' => __('Content changed — schema may be outdated', 'rank-forge'),
                'detectingSchema'      => __('Detecting schema...', 'rank-forge'),
                'updateSchema'         => __('Update Schema', 'rank-forge'),
                'regenerateSchema'     => __('Regenerate Schema', 'rank-forge'),
                'aiSeoSidebar'         => __('AI SEO', 'rank-forge'),
            ],
        ]);
    }

    public function enqueue_gutenberg() {
        wp_enqueue_script('rankforge-gutenberg', RANKFORGE_URL . 'assets/js/gutenberg-sidebar.js', ['wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data'], RANKFORGE_VERSION, true);
    }

    public static function get_option($key, $default = '') {
        $options = get_option('rankforge_settings', []);
        return $options[$key] ?? $default;
    }

    /**
 * @deprecated 1.0.1 Use RANKFORGE_Schema_Manager::maybe_upgrade — this
 * shim stays as a no-op delegate so external callers keep working.
 */
    public static function activate() {
        if ( ! class_exists( 'RANKFORGE_Schema_Manager' ) ) {
            require_once RANKFORGE_DIR . 'includes/class-schema-manager.php';
        }
        RANKFORGE_Schema_Manager::maybe_upgrade();
    }

    /**
 * Content Brief Generator page (disabled-until-keyword + history).
 */
    public function render_brief_page() {
        // Raw translated strings — each is escaped with esc_js at its
        // individual echo site inside the script body below, which is
        // buffered and enqueued (escape late; never double-escape).
        $gen_label  = __('Generate Brief', 'rank-forge');
        $hist_label = __('Recent briefs', 'rank-forge');
        $empty_msg  = __('No saved briefs yet. Your generated briefs will appear here so you can revisit them for free.', 'rank-forge');
        $view_label = __('View', 'rank-forge');
        $del_label  = __('Delete', 'rank-forge');
        $show_more  = __('Show older briefs', 'rank-forge');
        $view_from_history_badge = __('Opened from history — free to reopen anytime.', 'rank-forge');
        $dupe_open_label = __('Open saved version', 'rank-forge');
        $req_failed  = __('Request failed — check your connection and try again.', 'rank-forge');
        ?>
        <div class="wrap sf-admin" style="max-width:860px;">
            <?php RANKFORGE_Admin_Tabs::render('rankforge-brief'); ?>
            <?php do_action('rankforge/admin_screen_top', 'rankforge-brief'); ?>
            <h1><?php esc_html_e('AI Content Brief Generator', 'rank-forge'); ?><?php Forge_Docs_Link::render('rankforge', 'ai-content-brief-pro', __('AI content briefs', 'rank-forge'), __('Generate outlines, questions, competitor angles for a topic.', 'rank-forge')); ?></h1>
            <p style="color:#64748b;"><?php esc_html_e('Enter a target keyword — AI creates a comprehensive content brief with title suggestions, headings structure, questions to answer, and more.', 'rank-forge'); ?></p>

            <div style="display:flex;gap:10px;margin:20px 0 6px;align-items:center;">
                <input type="text" id="sf-brief-keyword" class="regular-text" placeholder="<?php esc_attr_e('Enter target keyword...', 'rank-forge'); ?>" style="flex:1;max-width:400px;">
                <button type="button" id="sf-generate-brief" class="button button-primary" data-forge-ai-action="generate_brief" disabled aria-disabled="true" title="<?php esc_attr_e('Enter a target keyword first', 'rank-forge'); ?>"><?php esc_html_e('Generate Brief', 'rank-forge'); ?></button>
            </div>
            <div id="sf-brief-dupe-hint" hidden style="margin:0 0 16px;font-size:14px;color:#b45309;background:#fff7ed;border:1px solid #fdba74;padding:8px 12px;border-radius:8px;max-width:560px;"></div>

            <div id="sf-brief-result" style="display:none;margin-top:20px;"></div>

            <!-- Recent briefs -->
            <section id="sf-brief-history" style="margin-top:32px;" aria-labelledby="sf-brief-history-heading">
                <h2 id="sf-brief-history-heading" style="margin:0 0 12px;font-size:18px;"><?php esc_html_e('Recent briefs', 'rank-forge'); ?></h2>
                <div id="sf-brief-history-list"></div>
                <button type="button" id="sf-brief-history-more" class="button" hidden style="margin-top:12px;"><?php esc_html_e('Show older briefs', 'rank-forge'); ?></button>
            </section>
        </div>

        <?php RANKFORGE_Inline_Assets::script('rankforge-core-script-4',
            <<<'JS'
        (function(){
            var $ = jQuery;
            var $input   = $('#sf-brief-keyword');
            var $btn     = $('#sf-generate-brief');
            var $result  = $('#sf-brief-result');
            var $list    = $('#sf-brief-history-list');
            var $more    = $('#sf-brief-history-more');
            var $dupe    = $('#sf-brief-dupe-hint');

            var PAGE = 10;
            var historyCache = [];   // summary list, newest first
            var visibleCount = PAGE;

 // disable Generate button until keyword non-empty.
            function syncBtn(){
                var has = $input.val().trim().length > 0;
                $btn.prop('disabled', !has).attr('aria-disabled', has ? 'false' : 'true');
            }
            window.sfBriefSync = syncBtn;
            $input.on('input change paste keyup', function(){ syncBtn(); refreshDupeHint(); });
            syncBtn();

            // ── escaping helper so AI values never touch raw HTML ────────
            function esc(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
            }
            function fmtDate(ts) {
                if (!ts) return '';
                var d = new Date(ts * 1000);
                try { return d.toLocaleString(); } catch (e) { return d.toString(); }
            }

            // ── Render brief body (reused for fresh + reopened briefs) ───
            function renderBrief(r, meta) {
                var html = '<div style="display:flex;flex-direction:column;gap:16px;">';
                if (meta && meta.fromHistory) {
                    html += '<div style="background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;border-radius:8px;padding:10px 12px;font-size:14px;display:flex;align-items:center;justify-content:space-between;gap:10px;">';
                    html += '<span><strong>' + esc(meta.keyword || '') + '</strong> · ' + esc(fmtDate(meta.created_at)) + ' · 
JS
            . esc_js( $view_from_history_badge )
            . <<<'JS'
</span>';
                    html += '<button type="button" class="button" data-sf-brief-close>&times;</button>';
                    html += '</div>';
                }
                if (Array.isArray(r.title_suggestions) && r.title_suggestions.length) {
                    html += '<div class="sf-brief-card"><h3>Title Suggestions</h3>';
                    r.title_suggestions.forEach(function(t){
                        html += '<div class="sf-brief-title">' + esc(t) + '</div>';
                    });
                    html += '</div>';
                }
                html += '<div class="sf-brief-grid">';
                if (Array.isArray(r.headings) && r.headings.length) {
                    html += '<div class="sf-brief-card"><h3>Content Structure</h3>';
                    r.headings.forEach(function(h){
                        var sub = String(h).indexOf('H3') > -1;
                        html += '<div class="sf-brief-h' + (sub ? '3' : '2') + '">' + esc(h) + '</div>';
                    });
                    if (r.target_word_count) html += '<div class="sf-brief-target">Target: ~' + esc(r.target_word_count) + ' words</div>';
                    html += '</div>';
                }
                if (Array.isArray(r.questions_to_answer) && r.questions_to_answer.length) {
                    html += '<div class="sf-brief-card"><h3>Questions to Answer</h3>';
                    r.questions_to_answer.forEach(function(q){
                        html += '<div class="sf-brief-q">&#x2753; ' + esc(q) + '</div>';
                    });
                    html += '</div>';
                }
                html += '</div>';
                if (Array.isArray(r.key_points) && r.key_points.length) {
                    html += '<div class="sf-brief-card"><h3>Key Points to Cover</h3><div class="sf-brief-chips">';
                    r.key_points.forEach(function(p){
                        html += '<span class="sf-brief-chip">' + esc(p) + '</span>';
                    });
                    html += '</div></div>';
                }
                if (r.competitor_angle || r.tone || r.target_audience) {
                    html += '<div class="sf-brief-card sf-brief-meta-row">';
                    if (r.tone)             html += '<div><div class="sf-brief-cap">Tone</div><div>' + esc(r.tone) + '</div></div>';
                    if (r.target_audience)  html += '<div><div class="sf-brief-cap">Audience</div><div>' + esc(r.target_audience) + '</div></div>';
                    if (r.competitor_angle) html += '<div><div class="sf-brief-cap">Angle</div><div>' + esc(r.competitor_angle) + '</div></div>';
                    html += '</div>';
                }
                html += '</div>';
                $result.html(html).show();
 // v2: track which brief is currently shown so deleteBrief
                // can clear the viewer when this brief is the one being deleted.
                if (meta && meta.id) {
                    $result.data('briefId', String(meta.id));
                } else {
                    $result.removeData('briefId');
                }
                $result[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            // Close "opened from history" preview
            $result.on('click', '[data-sf-brief-close]', function(){
                $result.hide().empty().removeData('briefId');
            });

            // ── History list ────────────────────────────────────────────
 // fix: suppress the "already exists" warning for the keyword
            // we JUST generated — the tester was confused seeing the hint pop up
            // right after they paid for a fresh brief. Stays suppressed until the
            // user changes the keyword (or opens one from history).
            var suppressDupeFor = null; // lower-cased keyword
            function refreshDupeHint() {
                var kw = ($input.val() || '').trim().toLowerCase();
                if (!kw) { $dupe.hide().empty(); return; }
                if (suppressDupeFor && kw === suppressDupeFor) { $dupe.hide().empty(); return; }
                var match = historyCache.find(function(b){ return String(b.keyword || '').toLowerCase() === kw; });
                if (!match) { $dupe.hide().empty(); return; }
                var link = '<a href="#" data-sf-open-brief="' + esc(match.id) + '" style="font-weight:600;color:#b45309;">' + '
JS
            . esc_js( $dupe_open_label )
            . <<<'JS'
' + '</a>';
                $dupe.html('
JS
            . esc_js(__('A brief with this keyword already exists. ', 'rank-forge'))
            . <<<'JS'
' + link + ' 
JS
            . esc_js(__('(free to reopen)', 'rank-forge'))
            . <<<'JS'
').show();
            }

            function renderHistoryList() {
                $list.empty();
                if (!historyCache.length) {
                    $list.html('<div style="padding:18px;text-align:center;color:#94a3b8;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:10px;">
JS
            . esc_js( $empty_msg )
            . <<<'JS'
</div>');
                    $more.attr('hidden', true);
                    return;
                }
                var show = Math.min(visibleCount, historyCache.length);
                var table = $('<div class="sf-brief-history-table" role="list"></div>');
                for (var i = 0; i < show; i++) {
                    var b = historyCache[i];
                    var row = $('<div class="sf-brief-history-row" role="listitem"></div>');
                    row.append($('<div class="sf-brief-history-kw"></div>').text(b.keyword || ''));
                    row.append($('<div class="sf-brief-history-date"></div>').text(fmtDate(b.created_at)));
                    var actions = $('<div class="sf-brief-history-actions"></div>');
                    actions.append($('<button type="button" class="button button-small" data-sf-view-brief></button>').text('
JS
            . esc_js( $view_label )
            . <<<'JS'
').attr('data-id', b.id));
                    actions.append($('<button type="button" class="button button-small button-link-delete" data-sf-delete-brief></button>').text('
JS
            . esc_js( $del_label )
            . <<<'JS'
').attr('data-id', b.id));
                    row.append(actions);
                    table.append(row);
                }
                $list.append(table);
                if (historyCache.length > show) {
                    $more.removeAttr('hidden').text('
JS
            . esc_js( $show_more )
            . <<<'JS'
' + ' (' + (historyCache.length - show) + ')');
                } else {
                    $more.attr('hidden', true);
                }
            }

            function loadHistory() {
                $.ajax({
                    url: rankforgeAdmin.restUrl + '/brief/history',
                    method: 'GET',
                    headers: {'X-WP-Nonce': rankforgeAdmin.restNonce},
                    success: function(r){
                        historyCache = (r && r.briefs) ? r.briefs : [];
                        visibleCount = PAGE;
                        renderHistoryList();
                        refreshDupeHint();
                    },
                });
            }

            $more.on('click', function(){
                visibleCount += PAGE;
                renderHistoryList();
            });

            // Delegate view / delete / dupe-link
            $(document).on('click', '[data-sf-view-brief]', function(e){ e.preventDefault(); openBrief(jQuery(this).attr('data-id')); });
            $(document).on('click', '[data-sf-open-brief]', function(e){ e.preventDefault(); openBrief(jQuery(this).attr('data-sf-open-brief')); });
            $(document).on('click', '[data-sf-delete-brief]', function(e){
                e.preventDefault();
                var id = jQuery(this).attr('data-id');
                var match = historyCache.find(function(b){ return b.id === id; });
                var msg  = '
JS
            . esc_js(__('Delete this brief? The paid-for result will be lost.', 'rank-forge'))
            . <<<'JS'
';
                if (match) msg = '
JS
            . esc_js(__('Delete brief for', 'rank-forge'))
            . <<<'JS'
 "' + (match.keyword || '') + '"? ' + '
JS
            . esc_js(__('The paid-for result will be lost.', 'rank-forge'))
            . <<<'JS'
';
                var opts = { title: '
JS
            . esc_js(__('Delete brief?', 'rank-forge'))
            . <<<'JS'
', okText: '
JS
            . esc_js(__('Delete', 'rank-forge'))
            . <<<'JS'
', cancelText: '
JS
            . esc_js(__('Keep', 'rank-forge'))
            . <<<'JS'
', variant: 'danger' };
                var go = function(ok){ if (!ok) return; deleteBrief(id); };
                if (window.sfModal && window.sfModal.confirm) window.sfModal.confirm(msg, opts).then(go);
                else go(confirm(msg));
            });

            function openBrief(id) {
                $.ajax({
                    url: rankforgeAdmin.restUrl + '/brief/history/' + encodeURIComponent(id),
                    method: 'GET',
                    headers: {'X-WP-Nonce': rankforgeAdmin.restNonce},
                    success: function(r){
                        if (!r || !r.result) return;
                        renderBrief(r.result, { fromHistory: true, id: id, keyword: r.keyword, created_at: r.created_at });
                    },
                });
            }

            function deleteBrief(id) {
                $.ajax({
                    url: rankforgeAdmin.restUrl + '/brief/history/' + encodeURIComponent(id),
                    method: 'DELETE',
                    headers: {'X-WP-Nonce': rankforgeAdmin.restNonce},
                    success: function(){
 // v2: when the deleted brief is the one currently
                        // expanded above the history list, clear the viewer so
                        // the user doesn't keep staring at a brief that's gone.
                        if ($result.data('briefId') === id) {
                            $result.hide().empty().removeData('briefId');
                            // Free up the dupe-suppression so the duplicate hint
                            // can re-appear if the keyword is re-typed.
                            suppressDupeFor = '';
                        }
                        loadHistory();
                    },
                });
            }

            // ── Generate ────────────────────────────────────────────────
            $btn.on('click', function(){
                var kw = $input.val().trim();
                if (!kw) { $input.focus(); return; }
                $btn.prop('disabled', true).text('Generating...');
                $result.hide().empty();
                $.ajax({
                    url: rankforgeAdmin.restUrl + '/brief/generate',
                    method: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify({keyword: kw}),
                    headers: {'X-WP-Nonce': rankforgeAdmin.restNonce},
                    success: function(r){
                        $btn.text('
JS
            . esc_js( $gen_label )
            . <<<'JS'
');
                        syncBtn();
                        if (r && r.error) {
                            var msg = r.message || r.error;
                            if (window.sfModal && window.sfModal.alert) window.sfModal.alert(msg, { title: '
JS
            . esc_js(__('Brief generation failed', 'rank-forge'))
            . <<<'JS'
', variant: 'danger' });
                            else alert(msg);
                            return;
                        }
                        suppressDupeFor = ($input.val() || '').trim().toLowerCase();
 // v2: server returns history_id with the freshly
                        // saved brief — pass it so the viewer is delete-aware.
                        renderBrief(r, { fromHistory: false, id: r.history_id || '' });
                        loadHistory();
                        $dupe.hide().empty();
                    },
                    error: function(){
                        $btn.text('
JS
            . esc_js( $gen_label )
            . <<<'JS'
');
                        syncBtn();
                        var msg = '
JS
            . esc_js( $req_failed )
            . <<<'JS'
';
                        if (window.sfModal && window.sfModal.alert) window.sfModal.alert(msg, { title: '
JS
            . esc_js(__('Request failed', 'rank-forge'))
            . <<<'JS'
', variant: 'danger' });
                        else alert(msg);
                    }
                });
            });

            // rankforgeAdmin is defined by wp_localize_script in the admin footer,
            // which runs AFTER this inline IIFE. Defer the initial fetch to
            // DOM-ready so the global is in scope by the time loadHistory runs.
            jQuery(function(){ loadHistory(); });
        })();
JS
        ); ?>
        <?php
    }

    /**
 * Broken Links Checker page
 */
    public function render_broken_links_page() {
        $cached = get_transient('rankforge_broken_links_cache');
        $last_scan = get_option('rankforge_broken_links_last_scan', 0);
        $scanning = self::link_scan_running();
        // The scope is written by the scan itself: a result from before it existed carries no honest number of links checked.
        $scope = get_option('rankforge_broken_links_scope', null);
        $scope_lines = is_array($scope) ? self::scan_scope_lines($scope, $scanning) : [];
        // The last scan began and did not end (its chain died, the queue stopped it): its result, if any, is partial.
        $unfinished  = !$scanning && is_array($scope) && empty($scope['finished_at']);
        $next_scan = wp_next_scheduled(self::LINK_SCAN_HOOK);
        ?>
        <div class="wrap">
            <?php RANKFORGE_Admin_Tabs::render('rankforge-broken'); ?>
            <?php do_action('rankforge/admin_screen_top', 'rankforge-broken'); ?>
            <h1><?php esc_html_e('Broken Links Checker', 'rank-forge'); ?><?php Forge_Docs_Link::render('rankforge', 'broken-links-scanner-pro', __('Broken links scanner', 'rank-forge'), __('Scans internal + external links. How scheduling + fixing work.', 'rank-forge')); ?></h1>
            <p style="color:#64748b;"><?php esc_html_e('Scan your posts for broken links (404, timeout, connection errors). Runs in background — safe to leave the page.', 'rank-forge'); ?>
                <?php esc_html_e('Every published post is scanned, a portion at a time, so a large site takes a while.', 'rank-forge'); ?></p>

            <div style="margin:20px 0;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                <?php if ($scanning): ?>
                    <span style="display:inline-flex;align-items:center;gap:6px;background:#FFF7ED;border:1px solid #FED7AA;border-radius:8px;padding:8px 16px;font-size:14px;color:#FF6B35;font-weight:600;">
                        <span class="dashicons dashicons-update" style="animation:spin 1s linear infinite;font-size:14px;width:14px;height:14px;"></span>
                        <?php esc_html_e('Scanning in background... You can leave this page.', 'rank-forge'); ?>
                    </span>
                <?php else: ?>
                    <button type="button" id="sf-scan-links" class="button button-primary"><?php echo $unfinished ? esc_html__('Scan again', 'rank-forge') : esc_html__('Scan Now', 'rank-forge'); ?></button>
                <?php endif; ?>
                <?php if ($last_scan): ?>
                    <span style="font-size:14px;color:#94a3b8;">
                        <?php esc_html_e('Last scan:', 'rank-forge'); ?> <span class="sf-local-time" data-ts="<?php echo esc_attr( $last_scan ); ?>"></span>
                        <?php if (is_array($scope) && !$scanning && !empty($scope['finished_at'])) {
                            // Only the scan that ended: the count of one that is going, or that stopped, does not belong to this date.
                            $links_checked = (int) ($scope['links_checked'] ?? 0);
                            /* translators: %d: number of links the scan checked */
                            echo esc_html(' ' . sprintf(_n('(%d link checked)', '(%d links checked)', $links_checked, 'rank-forge'), $links_checked));
                        } ?>
                    </span>
                <?php endif; ?>
            </div>
            <?php if ($unfinished): ?>
                <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px 16px;margin-bottom:12px;font-size:14px;color:#92400e;max-width:500px;">
                    <?php foreach ($scope_lines as $i => $scope_line): ?>
                        <p style="margin:0 0 6px;<?php echo $i === 0 ? 'font-weight:600;' : ''; ?>"><?php echo esc_html($scope_line); ?></p>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <?php foreach ($scope_lines as $scope_line): ?>
                    <p style="margin:0 0 6px;font-size:14px;color:#64748b;"><?php echo esc_html($scope_line); ?></p>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if ($next_scan): ?>
                <p style="margin:0 0 6px;font-size:14px;color:#64748b;"><?php esc_html_e('Automatic scan: every night.', 'rank-forge'); ?> <?php esc_html_e('Next run:', 'rank-forge'); ?> <span class="sf-local-time" data-ts="<?php echo esc_attr($next_scan); ?>"></span></p>
            <?php endif; ?>

            <?php if ($scanning): ?>
                <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px 16px;font-size:14px;color:#92400e;max-width:500px;">
                    <?php esc_html_e('Scan is running in background. Refresh this page to see results when complete.', 'rank-forge'); ?>
                </div>
            <?php elseif (is_array($cached)): ?>
                <?php if (empty($cached) && $unfinished): ?>
                    <?php /* No green banner: the posts the scan did not reach were not checked. The notice above says so. */ ?>
                <?php elseif (empty($cached)): ?>
                    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:16px;color:#059669;font-weight:600;">&#10003; <?php esc_html_e('No broken links found!', 'rank-forge'); ?></div>
                <?php else: ?>
                    <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:12px 16px;margin-bottom:16px;">
                        <?php /* translators: %d: number of broken links found */ ?>
                        <strong style="color:#dc2626;"><?php echo esc_html(sprintf(_n('%d broken link found', '%d broken links found', count($cached), 'rank-forge'), count($cached))); ?></strong>
                    </div>
                    <table class="widefat striped">
                        <thead><tr><th><?php esc_html_e('Post', 'rank-forge'); ?></th><th><?php esc_html_e('Broken URL', 'rank-forge'); ?></th><th style="width:80px;"><?php esc_html_e('Status', 'rank-forge'); ?></th><th style="width:60px;"></th></tr></thead>
                        <tbody>
                        <?php foreach ($cached as $b): ?>
                            <tr>
                                <td>
                                    <?php if (!empty($b['post_id'])): ?>
                                        <a href="<?php echo esc_url( get_edit_post_link($b['post_id']) ); ?>"><strong><?php echo esc_html($b['post']); ?></strong></a>
                                    <?php else: ?>
                                        <strong><?php echo esc_html($b['post']); ?></strong>
                                    <?php endif; ?>
                                </td>
                                <td style="word-break:break-all;font-size:14px;"><?php echo esc_html($b['url']); ?></td>
                                <td><span style="color:#dc2626;font-weight:700;"><?php echo esc_html($b['status'] ?: 'Error'); ?></span></td>
                                <td>
                                    <?php if (!empty($b['post_id'])): ?>
                                        <a href="<?php echo esc_url( get_edit_post_link($b['post_id']) ); ?>" class="button button-small"><?php esc_html_e('Edit', 'rank-forge'); ?></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php RANKFORGE_Inline_Assets::script('rankforge-core-script-5',
            <<<'JS'
        // Show timestamps in user's local timezone
        document.querySelectorAll('.sf-local-time').forEach(function(el){
            var ts = parseInt(el.dataset.ts);
            if(ts){ var d=new Date(ts*1000); el.textContent=d.toLocaleDateString('en-GB',{day:'2-digit',month:'short'})+', '+d.toLocaleTimeString([],{hour:'2-digit',minute:'2-digit',hour12:false}); }
        });

        jQuery('#sf-scan-links').on('click', function(){
            var $btn = jQuery(this);
            $btn.prop('disabled',true).html('<span class="dashicons dashicons-update" style="animation:spin 1s linear infinite;font-size:14px;width:14px;height:14px;vertical-align:text-bottom;margin-right:4px;"></span> Starting...');

            jQuery.post(rankforgeAdmin.ajaxUrl, {
                action: 'rankforge_scan_broken_links',
                nonce: rankforgeAdmin.nonce
            }, function(r){
                if(r.success) location.reload();
            });
        });
JS
        ); ?>
        <?php
    }
}
