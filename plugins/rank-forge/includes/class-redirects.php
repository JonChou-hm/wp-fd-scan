<?php
if (!defined('ABSPATH')) exit;

class RANKFORGE_Redirects {
    private static $instance = null;
    private $table;

    // #18: redirect lookups used to fire a DB query on EVERY front-end request
    // (find_redirect via template_redirect). The full rule set is small and
    // changes rarely, so cache it as a source_url => row map in the object
    // cache + a transient fallback, invalidated whenever a rule changes.
    const MAP_CACHE_KEY = 'rankforge_redirect_map';
    const CACHE_GROUP   = 'rankforge';

    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }

    private function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'rankforge_redirects';
        $this->init_hooks();
    }

    private function init_hooks() {
        // Schema creation moved to RANKFORGE_Schema_Manager (priority 1 on
        // plugins_loaded). This hook stays as a backstop in case the
        // manager hasn't run yet (e.g. plugin loaded out of order in a
        // mu-plugin context). It's a no-op once the manager has succeeded.
        add_action('plugins_loaded', [$this, 'maybe_create_table'], 20);

        // Handle redirects on frontend (early priority)
        add_action('template_redirect', [$this, 'handle_redirect'], 1);

        // Auto-redirect when a post slug changes.
        add_action('post_updated', [$this, 'auto_redirect_on_slug_change'], 10, 3);

        // Track 404s for suggestions
        add_action('template_redirect', [$this, 'track_404'], 99);

        // AJAX — always registered; license check is inside the handler
        add_action('wp_ajax_rankforge_save_redirect', [$this, 'ajax_save']);
        add_action('wp_ajax_rankforge_delete_redirect', [$this, 'ajax_delete']);
    }

    /**
 * Backstop wrapper — defers to the central schema manager, which is
 * the only place that owns the actual DDL.
 */
    public function maybe_create_table() {
        if ( ! class_exists( 'RANKFORGE_Schema_Manager' ) ) {
            require_once RANKFORGE_DIR . 'includes/class-schema-manager.php';
        }
        RANKFORGE_Schema_Manager::maybe_upgrade();
    }

    /**
 * @deprecated 1.0.1 Schema lives in RANKFORGE_Schema_Manager. This
 * shim stays so any external caller keeps working.
 */
    public static function create_table() {
        if ( ! class_exists( 'RANKFORGE_Schema_Manager' ) ) {
            require_once RANKFORGE_DIR . 'includes/class-schema-manager.php';
        }
        RANKFORGE_Schema_Manager::create_redirects();
    }

    /**
 * Handle redirect on frontend
 */
    public function handle_redirect() {
        if (is_admin()) return;
        if (empty($this->table)) return;
        $request = $this->get_current_path();
        $map = $this->get_redirect_map();
        $key = trim((string) $request, '/');
        // No DB query on the hot path — the lookup is an in-memory array hit.
        $redirect = $map[$key] ?? null;

        if ($redirect) {
            $type = self::effective_redirect_type($redirect->redirect_type ?? 301);

            // A "gone" rule has no destination, so the off-site check below does not apply to it.
            if ($type !== 410) {
                $kind = self::target_kind($redirect->target_url);
                // A broken address is never followed (a browser would read it as another site); an address on another
                // host only when the rule was saved with "Allow external".
                if ($kind === 'malformed' || ($kind === 'external' && empty($redirect->allow_external))) {
                    return;
                }
            }

            // Increment hit count
            global $wpdb;
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; one-time/admin read
            $wpdb->query($wpdb->prepare(
                "UPDATE {$this->table} SET hits = hits + 1, last_hit = %s WHERE id = %d",
                current_time('mysql'), $redirect->id
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

            if ($type === 410) {
                $this->serve_gone();
                exit;
            }

            wp_redirect(self::destination($redirect->target_url), $type); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- external checkout URL by design
            exit;
        }
    }

    /**
 * The status a stored rule is answered with. wp_redirect takes only redirect statuses (for any other it ends the
 * request with a WordPress error page), so 410 is the one non-redirect type, answered by serve_gone, and every type
 * that is not a redirect status at all is treated as a 301.
 */
    public static function effective_redirect_type($stored): int {
        $type = (int) $stored;
        if ($type === 410) return 410;
        return in_array($type, [301, 302, 303, 307, 308], true) ? $type : 301;
    }

    /**
 * Answer "410 Gone" with the active theme's 404 template (what WordPress does for a missing page, with the status of a
 * removed one). The caller ends the request.
 */
    private function serve_gone() {
        global $wp_query;
        if (is_object($wp_query) && method_exists($wp_query, 'set_404')) {
            $wp_query->set_404();
        }
        status_header(410);
        nocache_headers();
        $template = get_404_template();
        if (!$template) {
            // A theme without a 404 template: WordPress shows a missing page with index.php, so does this.
            $template = get_index_template();
        }
        if ($template) {
            load_template($template, false);
        }
    }

    /**
 * Auto-create 301 redirect when a post slug changes
 */
    public function auto_redirect_on_slug_change($post_id, $post_after, $post_before) {
        if (wp_is_post_revision($post_id)) return;
        if ($post_before->post_status !== 'publish') return;
        if ($post_before->post_name === $post_after->post_name) return;
        if (empty($post_before->post_name)) return;

        // WordPress builds a permalink from the post object it is given, and $post_before is the post as it was before
        // this save, so this is the address the post had. It is used as it is: rewriting the new slug back to the old one
        // inside it (as this once did) corrupts the address whenever the new slug is a part of the old one, or of the path.
        $old_url = get_permalink($post_before);
        $new_url = get_permalink($post_id);

        // An address that did not change (plain permalinks, ?p=ID) needs no rule.
        if (!$old_url || !$new_url || $old_url === $new_url) return;

        // Rules are kept relative to the site address, the way handle_redirect looks them up.
        $home     = home_url();
        $old_path = ($home !== '' && strpos($old_url, $home) === 0) ? substr($old_url, strlen($home)) : $old_url;

        if (trim($old_path, '/') !== '') {
            $this->add(trim($old_path, '/'), $new_url, 301, true);
        }
    }

    /**
 * Track 404 URLs for redirect suggestions
 */
    public function track_404() {
        if (!is_404()) return;

        $path = $this->get_current_path();
        if (empty($path)) return;

        $ip_hash = md5(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? 'unknown')));
        $rl_key  = 'rankforge_404_rl_' . $ip_hash;
        $hits    = (int) get_transient($rl_key);
        if ($hits >= 20) return;
        set_transient($rl_key, $hits + 1, MINUTE_IN_SECONDS);

        $path = substr($path, 0, 500);

        // Store in transient for admin display
        $not_found = get_transient('rankforge_404_log');
        $not_found = self::count_404(is_array($not_found) ? $not_found : [], $path, self::LOG_404_CAP);

        set_transient('rankforge_404_log', $not_found, WEEK_IN_SECONDS);
    }

    /** The log keeps this many addresses. */
    const LOG_404_CAP = 50;

    /**
 * One more request for $path in the log ([path => requests], kept in the order the addresses came in).
 *
 * A new address used to be counted from 1, sorted last and cut in the same request once the log was full, so it could
 * never get in however often it was asked for. Now it takes the place of the least requested address (the oldest of
 * them on a tie), which makes it count from the second request on and lets it climb past the quiet ones.
 */
    public static function count_404(array $log, string $path, int $cap = self::LOG_404_CAP): array {
        if (isset($log[$path])) {
            $log[$path] = (int) $log[$path] + 1;
            return $log;
        }
        while ($log && count($log) >= $cap) {
            $least = null;
            foreach ($log as $logged_path => $requests) {
                if ($least === null || $requests < $log[$least]) $least = $logged_path;
            }
            unset($log[$least]);
        }
        $log[$path] = 1;
        return $log;
    }

    /**
 * The id of the rule that has this source, or 0. The one lookup add uses to decide between updating a rule and
 * inserting one, so that whatever asks "is there a rule for this source?" gets the table's own answer: the column
 * compares without regard to case ("Old-Page" is "old-page"), and the answer does not stop at the 5000 rules the
 * cached redirect map holds.
 */
    public function rule_id_for_source($source): int {
        global $wpdb;

        $source = trim((string) $source, '/');

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; one-time/admin read
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$this->table} WHERE source_url = %s", $source
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
 * Add a redirect
 */
    public function add($source, $target, $type = 301, $auto = false, $allow_external = false) {
        global $wpdb;

        $source = trim($source, '/');

        $existing = $this->rule_id_for_source($source);

        if ($existing) {
            $wpdb->update($this->table, [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; direct query is intended.
                'target_url'     => esc_url_raw($target),
                'redirect_type'  => (int) $type,
                'allow_external' => $allow_external ? 1 : 0,
            ], ['id' => $existing]);
            $this->flush_redirect_map();
            return (int) $existing;
        }

        $wpdb->insert($this->table, [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; direct query is intended.
            'source_url'     => sanitize_text_field($source),
            'target_url'     => esc_url_raw($target),
            'redirect_type'  => (int) $type,
            'auto_created'   => $auto ? 1 : 0,
            'allow_external' => $allow_external ? 1 : 0,
        ]);
        $this->flush_redirect_map();
        return $wpdb->insert_id;
    }

    /**
 * Cached source_url => row map for the front-end redirect lookup (#18).
 * Order: object cache → transient → one DB read (then warm both caches).
 * Invalidated by flush_redirect_map whenever a rule is added/updated/deleted.
 */
    public function get_redirect_map() {
        $cached = wp_cache_get(self::MAP_CACHE_KEY, self::CACHE_GROUP);
        if (is_array($cached)) return $cached;

        $cached = get_transient(self::MAP_CACHE_KEY);
        if (is_array($cached)) {
            wp_cache_set(self::MAP_CACHE_KEY, $cached, self::CACHE_GROUP);
            return $cached;
        }

        global $wpdb;
        // Only the columns the front-end redirect needs; bounded for safety.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; one-time/admin read
        $rows = $wpdb->get_results(
            "SELECT id, source_url, target_url, redirect_type, allow_external
             FROM {$this->table} LIMIT 5000"
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $map = self::build_redirect_map(is_array($rows) ? $rows : []);

        wp_cache_set(self::MAP_CACHE_KEY, $map, self::CACHE_GROUP);
        set_transient(self::MAP_CACHE_KEY, $map, DAY_IN_SECONDS);
        return $map;
    }

    /**
 * Pure builder: rows → [trimmed source_url => row]. Kept static + pure so
 * the keying contract is unit-testable without WordPress.
 */
    public static function build_redirect_map(array $rows): array {
        $map = [];
        foreach ($rows as $r) {
            if (!is_object($r) || !isset($r->source_url)) continue;
            $map[trim((string) $r->source_url, '/')] = $r;
        }
        return $map;
    }

    /** Drop the cached redirect map after any rule change. */
    private function flush_redirect_map() {
        wp_cache_delete(self::MAP_CACHE_KEY, self::CACHE_GROUP);
        delete_transient(self::MAP_CACHE_KEY);
    }

    /**
 * Get all redirects
 */
    public function get_all() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; one-time/admin read
        return $wpdb->get_results("SELECT * FROM {$this->table} ORDER BY hits DESC, created_at DESC LIMIT 500");
    }

    /**
 * Get 404 log
 */
    public function get_404_log() {
        $log = get_transient('rankforge_404_log');
        if (!is_array($log)) return [];

        // Stored in the order the addresses came in; listed with the most requested first (the older of two equal ones first).
        $order = array_flip(array_keys($log));
        uksort($log, static function ($a, $b) use ($log, $order) {
            return ($log[$b] <=> $log[$a]) ?: ($order[$a] <=> $order[$b]);
        });
        return $log;
    }

    private function get_current_path() {
        $request = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
        // wp_parse_url answers null for a part the address lacks (`//`, an empty REQUEST_URI, a site at the root):
        // trim takes a string, and PHP 8.1+ logs a deprecation for the null on every such request.
        return self::under_site_path(trim((string) wp_parse_url($request, PHP_URL_PATH), '/'));
    }

    /**
 * A path (slashes trimmed) without the path of the site address, when the site lives in a folder ("/blog"). Only a whole
 * segment is taken off: on a site at /blog the path "blog-post" is a page of its own, not "-post" under the site.
 */
    private static function under_site_path(string $path): string {
        $home_path = trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
        if ($home_path !== '') {
            if ($path === $home_path) {
                return '';
            }
            if (strpos($path, $home_path . '/') === 0) {
                return trim(substr($path, strlen($home_path)), '/');
            }
        }
        return $path;
    }

    /**
 * The path of an address inside this site: without the site's own path, the query string and the slashes at both
 * ends. An address of another host is returned as it is (its path alone would say nothing about this site).
 */
    public static function site_path($url): string {
        $p = wp_parse_url((string) $url, PHP_URL_PATH);
        $p = is_string($p) ? $p : (string) $url;
        return self::under_site_path(trim($p, '/'));
    }

    /**
 * Where a browser takes a redirect target: 'own' (a path of this site, or an http(s) address of this site's host,
 * in any case), 'external' (an http(s) address of another host) or 'malformed'.
 *
 * `//host/path` (no scheme) is an address of that host: a browser takes it to the page's own scheme, and the rule runs it
 * as `https://host/path` (destination). So it is 'external' unless the host is this site's.
 *
 * 'malformed' is the answer for every shape that wp_parse_url reads as "no host" and a browser reads as another site:
 * `http:/evil.example`, `http:evil.example`, `//` with no host after it, `/\evil.example`, an address with a tab or a line
 * break inside (a browser drops them, so `/<tab>/evil.example` is `//evil.example`), and any scheme not followed by `//`
 * and a host (`mailto:`, `tel:`). Looking only at the host of such an address makes it look like a path of this site.
 * An empty target is 'own' (a Gone rule has none).
 *
 * @param mixed $target
 */
    public static function target_kind($target): string {
        $target = trim((string) $target);
        if ($target === '') {
            return 'own';
        }
        if (preg_match('/[\x00-\x1f\x7f\\\\]/', $target)) {
            return 'malformed';
        }
        if ($target[0] === '/') {
            if (($target[1] ?? '') !== '/') {
                return 'own';
            }
            // No scheme: the host follows the two slashes, and the address is read with the scheme the rule will use.
            $target = 'https:' . $target;
        }
        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $target)) {
            if (!preg_match('#^https?://[^/?\\#]#i', $target)) {
                return 'malformed';
            }
            $host = wp_parse_url($target, PHP_URL_HOST);
            if (!is_string($host) || $host === '') {
                return 'malformed';
            }
            return strcasecmp($host, (string) wp_parse_url(home_url(), PHP_URL_HOST)) === 0 ? 'own' : 'external';
        }
        // No scheme and no leading slash ("page", "#top", "?page=2"): relative to the current address, so on this site.
        return 'own';
    }

    /**
 * The address a rule sends the visitor to: the stored target, except that `//host/path` (no scheme) goes out with the
 * scheme of an https page, so that what is followed is the address target_kind judged. wp_redirect would otherwise
 * be given a bare `//host`.
 *
 * @param mixed $target
 */
    public static function destination($target): string {
        $trimmed = trim((string) $target);
        return strncmp($trimmed, '//', 2) === 0 ? 'https:' . $trimmed : (string) $target;
    }

    /**
 * Why a new rule must not be stored, or null when it may be. The checks of the Redirects screen's save call, in its
 * order, kept in one place so that anything else that creates rules (the tools for AI agents) refuses the same things.
 *
 * @param string $source As cleaned for storing (sanitize_text_field).
 * @param string $target As cleaned for storing (esc_url_raw).
 * @param int $type The status the rule answers with.
 * @param bool $allow_external Whether an address on another host is allowed as the target.
 * @return array{code:string,message:string}|null code: type, malformed, external or loop.
 */
    public static function rule_problem($source, $target, $type, $allow_external) {
        // The screen offers 301, 302 and 307. A type the front end would not answer as typed (it sends those as a 301) is
        // refused here instead of being stored under a number the list then shows but the visitor never gets.
        if (self::effective_redirect_type($type) !== $type) {
            return ['code' => 'type', 'message' => __('Unsupported redirect type. Choose 301, 302 or 307.', 'rank-forge')];
        }

        $kind = self::target_kind($target);
        if ($kind === 'malformed') {
            return ['code' => 'malformed', 'message' => __('The target must be a path starting with / or a web address starting with http:// or https://.', 'rank-forge')];
        }
        if ($kind === 'external' && !$allow_external) {
            return ['code' => 'external', 'message' => __('External redirect targets are not allowed. Enable "Allow external" to redirect off-site.', 'rank-forge')];
        }

        // Reject a redirect whose target resolves to the same on-site path as the
        // source — it would loop forever (source matches, redirect fires, repeat).
        // A relative target ("/path") has no host, so wp_parse_url returns null;
        // such a target is on this site.
        if ($kind === 'own') {
            $src_norm = self::site_path($source);
            $tgt_norm = self::site_path($target);
            if ($src_norm !== '' && $src_norm === $tgt_norm) {
                return ['code' => 'loop', 'message' => __('Source and target are the same URL — this would create a redirect loop.', 'rank-forge')];
            }
        }
        return null;
    }

    // AJAX handlers
    public function ajax_save() {
        check_ajax_referer('rankforge_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error();

        $source = sanitize_text_field(wp_unslash($_POST['source_url'] ?? ''));
        $target = esc_url_raw(wp_unslash($_POST['target_url'] ?? ''));
        $type = intval($_POST['redirect_type'] ?? 301);
        $allow_external = !empty($_POST['allow_external']) && current_user_can('manage_options');

        if (empty($source)) wp_send_json_error(['message' => 'Source URL required']);

        $problem = self::rule_problem($source, $target, $type, $allow_external);
        if ($problem) {
            wp_send_json_error(['message' => $problem['message']]);
        }

        $id = $this->add($source, $target, $type, false, $allow_external);
        wp_send_json_success(['id' => $id]);
    }

    public function ajax_delete() {
        check_ajax_referer('rankforge_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error();

        global $wpdb;
        $wpdb->delete($this->table, ['id' => intval($_POST['redirect_id'] ?? 0)]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; direct query is intended.
        $this->flush_redirect_map();
        wp_send_json_success();
    }

    /**
 * Render admin page
 */
    public function render_page() {
        $redirects = $this->get_all();
        $log_404 = $this->get_404_log();
        ?>
        <div class="wrap">
            <?php RANKFORGE_Admin_Tabs::render('rankforge-redirects'); ?>
            <h1><?php esc_html_e('Redirect Manager', 'rank-forge'); ?><?php Forge_Docs_Link::render('rankforge', 'redirect-manager-pro', __('Redirects', 'rank-forge'), __('301/302/307 rules with exact-path matching, auto-redirect on slug change.', 'rank-forge')); ?></h1>

            <!-- Add redirect form -->
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin:16px 0;max-width:700px;">
                <h3 style="margin-top:0;"><?php esc_html_e('Add Redirect', 'rank-forge'); ?></h3>
                <div style="display:flex;gap:8px;align-items:end;flex-wrap:wrap;">
                    <div>
                        <label style="display:block;font-size:14px;font-weight:600;margin-bottom:4px;"><?php esc_html_e('From URL', 'rank-forge'); ?></label>
                        <input type="text" id="sf-redirect-source" placeholder="/old-page" style="width:220px;">
                    </div>
                    <div>
                        <label style="display:block;font-size:14px;font-weight:600;margin-bottom:4px;"><?php esc_html_e('To URL', 'rank-forge'); ?></label>
                        <input type="text" id="sf-redirect-target" placeholder="<?php echo esc_attr(home_url('/new-page')); ?>" style="width:250px;">
                    </div>
                    <div>
                        <label style="display:block;font-size:14px;font-weight:600;margin-bottom:4px;"><?php esc_html_e('Type', 'rank-forge'); ?></label>
                        <select id="sf-redirect-type">
                            <option value="301"><?php esc_html_e('301 Permanent', 'rank-forge'); ?></option>
                            <option value="302"><?php esc_html_e('302 Temporary', 'rank-forge'); ?></option>
                            <option value="307"><?php esc_html_e('307 Temporary', 'rank-forge'); ?></option>
                        </select>
                    </div>
                    <button type="button" class="button button-primary" id="sf-add-redirect"><?php esc_html_e('Add', 'rank-forge'); ?></button>
                </div>
                <div style="margin-top:10px;">
                    <label style="font-size:14px;color:#475569;">
                        <input type="checkbox" id="sf-redirect-allow-external" style="vertical-align:middle;">
                        <?php esc_html_e('Allow redirect to external domain (off-site)', 'rank-forge'); ?>
                    </label>
                </div>
            </div>

            <!-- Redirects list -->
            <h2><?php esc_html_e('Active Redirects', 'rank-forge'); ?> (<?php echo count($redirects); ?>)</h2>
            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e('From', 'rank-forge'); ?></th><th><?php esc_html_e('To', 'rank-forge'); ?></th><th><?php esc_html_e('Type', 'rank-forge'); ?></th><th><?php esc_html_e('Hits', 'rank-forge'); ?></th><th><?php esc_html_e('Auto', 'rank-forge'); ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($redirects as $r): ?>
                <tr>
                    <td><code><?php echo esc_html($r->source_url); ?></code></td>
                    <td><a href="<?php echo esc_url($r->target_url); ?>" target="_blank"><?php echo esc_html(mb_substr($r->target_url, 0, 60)); ?></a>
                        <?php if (self::effective_redirect_type($r->redirect_type) !== 410 && self::target_kind($r->target_url) === 'malformed'): ?>
                        <br><small style="color:#b32d2e;"><?php esc_html_e('Not a web address — this rule does not fire.', 'rank-forge'); ?></small>
                        <?php endif; ?></td>
                    <td><?php echo (int) $r->redirect_type; ?></td>
                    <td><?php echo (int) $r->hits; ?></td>
                    <td><?php echo $r->auto_created ? esc_html__('Auto', 'rank-forge') : esc_html__('Manual', 'rank-forge'); ?></td>
                    <td><button class="button button-small sf-delete-redirect" data-id="<?php echo esc_attr( $r->id ); ?>" style="color:#dc2626;"><?php esc_html_e('Delete', 'rank-forge'); ?></button></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($redirects)): ?><tr><td colspan="6"><?php esc_html_e('No redirects yet.', 'rank-forge'); ?></td></tr><?php endif; ?>
                </tbody>
            </table>

            <?php if (!empty($log_404)): ?>
            <h2 style="margin-top:24px;"><?php esc_html_e('Recent 404 URLs', 'rank-forge'); ?></h2>
            <p class="description"><?php esc_html_e('Pages visitors tried to access but got 404. Consider adding redirects.', 'rank-forge'); ?></p>
            <table class="widefat striped" style="max-width:600px;">
                <thead><tr><th><?php esc_html_e('URL', 'rank-forge'); ?></th><th><?php esc_html_e('Hits', 'rank-forge'); ?></th></tr></thead>
                <tbody>
                <?php foreach (array_slice($log_404, 0, 20, true) as $url => $hits): ?>
                <tr><td><code><?php echo esc_html($url); ?></code></td><td><?php echo (int) $hits; ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <?php RANKFORGE_Inline_Assets::script('rankforge-redirects-script-1',
            <<<'JS'
        jQuery(function($) {
 // fall back to native alert/confirm if sfModal failed to load.
            function sfa(msg, opts){ return (window.sfModal && window.sfModal.alert) ? window.sfModal.alert(msg, opts) : (alert(msg), Promise.resolve(true)); }
            function sfc(msg, opts){ return (window.sfModal && window.sfModal.confirm) ? window.sfModal.confirm(msg, opts) : Promise.resolve(confirm(msg)); }
            $('#sf-add-redirect').on('click', function() {
                $.post(rankforgeAdmin.ajaxUrl, {
                    action: 'rankforge_save_redirect', nonce: rankforgeAdmin.nonce,
                    source_url: $('#sf-redirect-source').val(),
                    target_url: $('#sf-redirect-target').val(),
                    redirect_type: $('#sf-redirect-type').val(),
                    allow_external: $('#sf-redirect-allow-external').is(':checked') ? 1 : 0
                }, function(r) {
                    if (r.success) {
                        location.reload();
                    } else {
                        sfa((r.data && r.data.message) || '
JS
            . esc_js(__('Could not save redirect.', 'rank-forge'))
            . <<<'JS'
', { title: '
JS
            . esc_js(__('Could not save redirect', 'rank-forge'))
            . <<<'JS'
', variant: 'danger' });
                    }
                });
            });
            $('.sf-delete-redirect').on('click', function() {
                var id = $(this).data('id');
                sfc('
JS
            . esc_js(__('Delete this redirect?', 'rank-forge'))
            . <<<'JS'
', { title: '
JS
            . esc_js(__('Delete redirect?', 'rank-forge'))
            . <<<'JS'
', okText: '
JS
            . esc_js(__('Delete', 'rank-forge'))
            . <<<'JS'
', variant: 'danger' }).then(function(ok){
                    if (!ok) return;
                    $.post(rankforgeAdmin.ajaxUrl, {
                        action: 'rankforge_delete_redirect', nonce: rankforgeAdmin.nonce,
                        redirect_id: id
                    }, function(r) { if (r.success) location.reload(); });
                });
            });
        });
JS
        ); ?>
        <?php
    }
}
