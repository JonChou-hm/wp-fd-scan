<?php
/**
 * Tam Rank™ — which 404s are scanner noise?
 *
 * On a public site most logged 404s are not broken links but probes: scanners
 * asking for /.env, /.git/config, /wp-config.php.bak or a random token. On
 * tamrank.com that was 97% of the log, and because the log keeps at most 5,000
 * rows the probes pushed the real 404s out. This class sorts every 404 into one
 * of three buckets before anything is written:
 *
 *   hard:<class>     A probe that never points at a real page. No row is
 *                    written; one counter per class per day goes up instead
 *                    (count_hard(), shown on the 404 Monitor as "N scanner
 *                    probes blocked").
 *   twijfel:<class>  Probably noise, but on some site it could be real (an app
 *                    route, a guessed /careers/ page, a PWA file). Logged with
 *                    the class in the `noise` column, kept 7 days under its own
 *                    cap, hidden by default and left out of every count.
 *   echt             A real 404. Logged exactly as before.
 *
 * Plus 'own': TamRank's own internal fetches (tamrank_skip_schema and friends).
 * Those are never logged and never counted.
 *
 * Order: own traffic, then things that really exist (an active redirect source,
 * an existing author), then hard, then twijfel, then echt. The rules live in
 * assets/data/404-noise-classes.json and are filterable as a whole through
 * tamrank_404_noise_rules; the final verdict through tamrank_404_classify.
 *
 * The flag only ever *hides*: a twijfel row stays in the table and the monitor
 * can show it again ("Show noise"). Only hard probes leave no row, which is the
 * one deliberate departure from "a heuristic must not make work disappear".
 *
 * @package TamRank
 * @since 1.3.13
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_404_Noise
{
    /** Option holding the hard-probe counters: array( 'Y-m-d' => array( class => n ) ). */
    const COUNTS_OPTION = 'tam_rank_404_probe_counts';

    /** Days of counters kept in COUNTS_OPTION. */
    const COUNTS_DAYS = 30;

    /** Migration state of rows logged before 1.3.13. */
    const MIGRATION_OPTION = 'tam_rank_404_noise_migration';

    /** Rows handled per migration batch (one batch per request). */
    const MIGRATION_BATCH = 500;

    /** Query parameters that mark a request as TamRank's own fetch. */
    const OWN_PARAMS = array('tamrank_skip_schema', 'tamrank_capture', 'tamrank_proef', 'tamrank_htaccess_selfcheck', 'tamrank_lb_output');

    /** @var array|null Rules cache for this request. */
    private static $rules = null;

    /**
     * Classify one request URI.
     *
     * @param string $uri        REQUEST_URI as logged (path plus query string).
     * @param bool   $known_real The caller already knows the URL exists as a
     *                           redirect source; skips the hard/twijfel rules.
     * @param string $raw        Set to the verdict of the rules alone, before
     *                           the tamrank_404_classify filter.
     * @return string 'own', 'echt', 'hard:<class>' or 'twijfel:<class>'.
     */
    public static function classify($uri, $known_real = false, &$raw = null)
    {
        $uri = (string) $uri;
        $verdict = self::classify_raw($uri, $known_real);
        $raw = $verdict;

        /**
         * Final say over the noise verdict of one 404.
         *
         * Return 'echt' to keep a URL in the log as a normal 404, or
         * 'hard:<class>' / 'twijfel:<class>' to move it. Anything else counts
         * as 'echt'. The older ignore lists (tam_rank_404_ignore_patterns,
         * tam_rank_404_ignore_extensions, tam_rank_404_noise_regexes) only
         * apply to a URL that both the rules and this filter call 'echt'.
         *
         * @since 1.3.13
         * @param string $verdict 'own', 'echt', 'hard:<class>' or 'twijfel:<class>'.
         * @param string $uri     The request URI.
         */
        $filtered = apply_filters('tamrank_404_classify', $verdict, $uri);

        if (!is_string($filtered) || !preg_match('/^(?:own|echt|(?:hard|twijfel):[a-z0-9_]{1,30})$/', $filtered)) {
            return 'echt';
        }

        return $filtered;
    }

    /**
     * The rule walk itself, without the verdict filter.
     *
     * @param string $uri
     * @param bool   $known_real
     * @return string
     */
    private static function classify_raw($uri, $known_real)
    {
        $parts = self::split($uri);

        // 1. Our own fetches never belong in the log, whatever else the URL says.
        if ('' !== $parts['query_raw']) {
            parse_str($parts['query_raw'], $params);
            foreach (self::OWN_PARAMS as $param) {
                if (isset($params[$param])) {
                    return 'own';
                }
            }
        }

        // The server-rules editor's preflight canary (TamRank_Server_Rules_Editor).
        if (0 === strpos($parts['path'], '/wp-content/uploads/tamrank-preflight-')) {
            return 'own';
        }

        // 2. Things that really exist on this site.
        if ($known_real) {
            return 'echt';
        }

        $rules = self::rules();

        // An author enumeration probe for a user that does not exist is a pure
        // scan; one for an existing user is still enumeration, so twijfel.
        if ('/' === $parts['path'] && preg_match('/(?:^|&)author=(\d+)/', $parts['query'], $m)) {
            return (function_exists('get_userdata') && get_userdata((int) $m[1])) ? 'twijfel:wp_enum' : 'hard:author_probe';
        }

        // 3. Hard, 4. twijfel.
        foreach (array('hard', 'twijfel') as $tier) {
            if (empty($rules[$tier]) || !is_array($rules[$tier])) {
                continue;
            }
            foreach ($rules[$tier] as $class => $rule) {
                if (self::rule_matches($rule, $parts)) {
                    return $tier . ':' . sanitize_key($class);
                }
            }
        }

        return 'echt';
    }

    /**
     * Split and normalise a URI: decoded, lowercased path and query.
     *
     * Decoded twice, because probes double-encode (%252e%252e) to get past
     * filters that decode once.
     *
     * @param string $uri
     * @return array{path:string,query:string,query_raw:string}
     */
    private static function split($uri)
    {
        $q = strpos($uri, '?');
        $path_raw  = (false === $q) ? $uri : substr($uri, 0, $q);
        $query_raw = (false === $q) ? '' : substr($uri, $q + 1);

        $decode = function ($s) {
            return strtolower(rawurldecode(rawurldecode($s)));
        };

        $path = $decode($path_raw);
        if ('' === $path || '/' !== $path[0]) {
            $path = '/' . $path;
        }

        // The rules are anchored at the site root. On a site served from a
        // subfolder (home_url() = https://example.com/blog) /blog/dashboard
        // must be matched as /dashboard; the stored URL keeps the full path.
        $home = self::home_path();
        if ('' !== $home && ($path === $home || 0 === strpos($path, $home . '/'))) {
            $path = (string) substr($path, strlen($home));
            if ('' === $path) {
                $path = '/';
            }
        }

        return array(
            'path'      => $path,
            'query'     => $decode(str_replace('+', ' ', $query_raw)),
            'query_raw' => $query_raw,
        );
    }

    /**
     * Lowercased path of home_url() without the trailing slash; '' for a site
     * at the domain root.
     *
     * @return string
     */
    private static function home_path()
    {
        if (!function_exists('home_url')) {
            return '';
        }
        $path = wp_parse_url(home_url('/'), PHP_URL_PATH);
        return is_string($path) ? rtrim(strtolower($path), '/') : '';
    }

    /**
     * @param mixed $rule  array( 'path' => regex[], 'query' => regex[] ).
     * @param array $parts From split().
     * @return bool
     */
    private static function rule_matches($rule, $parts)
    {
        if (!is_array($rule)) {
            return false;
        }
        foreach (array('path', 'query') as $field) {
            if (empty($rule[$field]) || !is_array($rule[$field]) || '' === $parts[$field]) {
                continue;
            }
            foreach ($rule[$field] as $regex) {
                // A broken regex from a filter must not take the 404 page down.
                if (is_string($regex) && '' !== $regex && @preg_match($regex, $parts[$field])) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- user-filterable patterns; an invalid one simply does not match
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * The rule set: bundled JSON, then the tamrank_404_noise_rules filter.
     *
     * @return array
     */
    public static function rules()
    {
        if (null === self::$rules) {
            $rules = array();
            $json_path = TAM_RANK_PLUGIN_PATH . 'assets/data/404-noise-classes.json';
            if (file_exists($json_path)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a bundled local JSON asset, not a remote resource.
                $decoded = json_decode((string) file_get_contents($json_path), true);
                if (is_array($decoded)) {
                    $rules = array(
                        'hard'    => isset($decoded['hard']) && is_array($decoded['hard']) ? $decoded['hard'] : array(),
                        'twijfel' => isset($decoded['twijfel']) && is_array($decoded['twijfel']) ? $decoded['twijfel'] : array(),
                    );
                }
            }

            /**
             * The 404 noise rules.
             *
             * array( 'hard' => array( class => array( 'path' => regex[], 'query' => regex[] ) ),
             *        'twijfel' => array( ... ) ). Path regexes see the decoded,
             * lowercased path; query regexes the decoded, lowercased query
             * string. Remove a class to stop treating it as noise.
             *
             * @since 1.3.13
             * @param array $rules
             */
            $filtered = apply_filters('tamrank_404_noise_rules', $rules);
            self::$rules = is_array($filtered) ? $filtered : $rules;
        }
        return self::$rules;
    }

    /**
     * Drop the per-request rules cache (tests and filter changes).
     */
    public static function reset_rules()
    {
        self::$rules = null;
    }

    /**
     * Tier of a verdict: 'own', 'echt', 'hard' or 'twijfel'.
     *
     * @param string $verdict
     * @return string
     */
    public static function tier($verdict)
    {
        $pos = strpos((string) $verdict, ':');
        return false === $pos ? (string) $verdict : substr($verdict, 0, $pos);
    }

    /**
     * Class of a verdict ('dotfile' for 'hard:dotfile'), '' without one.
     *
     * @param string $verdict
     * @return string
     */
    public static function class_of($verdict)
    {
        $pos = strpos((string) $verdict, ':');
        return false === $pos ? '' : substr($verdict, $pos + 1);
    }

    /**
     * Human label of a noise class, for the 404 Monitor.
     *
     * @param string $class
     * @return string The class key itself for a class added through a filter.
     */
    public static function label($class)
    {
        $labels = array(
            'dotfile' => tamrank__('404_noise_cls_dotfile', 'Hidden files (.env, .git, …)'),
            'credentials' => tamrank__('404_noise_cls_credentials', 'Keys and credentials'),
            'traversal' => tamrank__('404_noise_cls_traversal', 'Path traversal'),
            'framework' => tamrank__('404_noise_cls_framework', 'Framework, config and debug files'),
            'php_exploit' => tamrank__('404_noise_cls_php_exploit', 'PHP exploits'),
            'random_token' => tamrank__('404_noise_cls_random_token', 'Random test URLs'),
            'other_software' => tamrank__('404_noise_cls_other_software', 'Other software (Magento, Exchange, Docker, …)'),
            'plugin_exploit' => tamrank__('404_noise_cls_plugin_exploit', 'Known plugin exploits'),
            'author_probe' => tamrank__('404_noise_cls_author_probe', 'Author enumeration (user does not exist)'),
            'app_route' => tamrank__('404_noise_cls_app_route', 'Guessed app route'),
            'wp_enum' => tamrank__('404_noise_cls_wp_enum', 'WordPress enumeration'),
            'dir_guess' => tamrank__('404_noise_cls_dir_guess', 'Guessed folder'),
            'company_guess' => tamrank__('404_noise_cls_company_guess', 'Guessed company page'),
            'pwa' => tamrank__('404_noise_cls_pwa', 'PWA file'),
            'file_probe' => tamrank__('404_noise_cls_file_probe', 'Guessed file'),
            'scanner' => tamrank__('404_noise_cls_scanner', 'Other scanner requests'),
        );
        return isset($labels[$class]) ? $labels[$class] : (string) $class;
    }

    // ── Hard-probe counter ──────────────────────────────────────────────────

    /**
     * Add hard probes to the per-day counter.
     *
     * One option, autoload off, trimmed to the newest COUNTS_DAYS days on
     * every write, so it cannot grow. Read-modify-write: two simultaneous
     * probes can lose one increment, which is fine for a "roughly how many"
     * line and not worth a lock on a public path.
     *
     * @param string   $class Hard class.
     * @param int      $n     How many.
     * @param int|null $time  Site-local unix time of the hit; null = now.
     */
    public static function count_hard($class, $n = 1, $time = null)
    {
        self::count_hard_many(array(array($class, $n, $time)));
    }

    /**
     * Batched form of count_hard(): one option write for many hits.
     *
     * @param array $items array( array( class, n, time|null ), ... ).
     */
    public static function count_hard_many($items)
    {
        if (empty($items)) {
            return;
        }

        $counts = self::read_counts();
        $now = current_time('timestamp');
        $oldest = gmdate('Y-m-d', $now - (self::COUNTS_DAYS - 1) * DAY_IN_SECONDS);

        foreach ($items as $item) {
            $class = sanitize_key((string) $item[0]);
            $n     = max(0, (int) $item[1]);
            $day   = gmdate('Y-m-d', null === $item[2] ? $now : (int) $item[2]);
            if ('' === $class || 0 === $n || $day < $oldest) {
                continue;
            }
            if (!isset($counts[$day][$class])) {
                $counts[$day][$class] = 0;
            }
            $counts[$day][$class] += $n;
        }

        foreach (array_keys($counts) as $day) {
            if ($day < $oldest) {
                unset($counts[$day]);
            }
        }
        krsort($counts);

        update_option(self::COUNTS_OPTION, $counts, false);
    }

    /**
     * @return array
     */
    private static function read_counts()
    {
        $counts = get_option(self::COUNTS_OPTION, array());
        if (!is_array($counts)) {
            return array();
        }
        $clean = array();
        foreach ($counts as $day => $classes) {
            if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || !is_array($classes)) {
                continue;
            }
            foreach ($classes as $class => $n) {
                $clean[$day][(string) $class] = (int) $n;
            }
        }
        return $clean;
    }

    /**
     * Hard probes in the last $days days, per class, highest first.
     *
     * @param int $days
     * @return array class => n
     */
    public static function hard_totals($days = 7)
    {
        $from = gmdate('Y-m-d', current_time('timestamp') - (max(1, (int) $days) - 1) * DAY_IN_SECONDS);
        $totals = array();
        foreach (self::read_counts() as $day => $classes) {
            if ($day < $from) {
                continue;
            }
            foreach ($classes as $class => $n) {
                $totals[$class] = (isset($totals[$class]) ? $totals[$class] : 0) + $n;
            }
        }
        arsort($totals);
        return $totals;
    }

    // ── SQL ─────────────────────────────────────────────────────────────────

    /**
     * Does the 404 log carry the noise column yet?
     *
     * Set by the schema upgrade once SHOW COLUMNS confirms it. Without it the
     * predicates below are empty, so a half-upgraded site keeps working as
     * 1.3.12 did instead of throwing "unknown column" on every screen.
     *
     * @return bool
     */
    public static function schema_ready()
    {
        return '1' === (string) get_option('tam_rank_404_noise_schema', '');
    }

    /**
     * SQL predicate: this row is a real 404 (not flagged as noise).
     *
     * @param string $col Column expression, e.g. 'noise' or 'l.noise'.
     * @return string Fragment safe to put in a WHERE; '1=1' before the upgrade.
     */
    public static function real_sql($col = 'noise')
    {
        return self::schema_ready() ? "{$col} = ''" : '1=1';
    }

    /**
     * SQL predicate: this row is flagged noise.
     *
     * @param string $col
     * @return string '1=0' before the upgrade.
     */
    public static function noise_sql($col = 'noise')
    {
        return self::schema_ready() ? "{$col} <> ''" : '1=0';
    }

    /**
     * Confirm the column after dbDelta and record it.
     */
    public static function verify_schema()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'tam_rank_404_log';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- schema check on a custom plugin table; only the prefix-built identifier is interpolated
        $has = $wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'noise'");
        update_option('tam_rank_404_noise_schema', $has ? '1' : '0', true);
        if ($has && false === get_option(self::MIGRATION_OPTION, false)) {
            // Freeze the id range the migration has to walk: everything newer is
            // classified at insert time already.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read on a custom plugin table; only the prefix-built identifier is interpolated
            $max = (int) $wpdb->get_var("SELECT COALESCE(MAX(id), 0) FROM {$table}");
            add_option(self::MIGRATION_OPTION, '0:' . $max, '', false);
        }
    }

    // ── Migration of rows logged before 1.3.13 ──────────────────────────────

    /**
     * Hook entry point: one migration batch at the default size.
     *
     * admin_init hands every callback an empty string as its first argument,
     * so migrate_batch() itself must never be the callback.
     */
    public static function run_migration()
    {
        self::migrate_batch(self::MIGRATION_BATCH);
    }

    /**
     * Classify one batch of pre-1.3.13 rows.
     *
     * State is "cursor:target" in MIGRATION_OPTION: every id up to cursor is
     * done, the walk stops at target (the highest id when the column arrived).
     * The batch is handled first and the cursor moves only afterwards, so a
     * request that dies halfway (timeout) or sees a write fail leaves its
     * rows for the next one instead of skipping them. Every step is idempotent: hard
     * rows and own traffic are deleted, and a hard row is counted only when
     * this request's DELETE actually removed it, so two requests on the same
     * batch, or a batch that is run again, never count a probe twice.
     * Twijfel rows get their class, real rows are left alone. The cursor
     * moves with a compare-and-swap UPDATE: a request that lost the race to
     * another one has done harmless repeat work and leaves the cursor alone.
     * A finished migration is a no-op.
     *
     * @param int $batch Max rows this call.
     * @return array{done:bool,deleted:int,flagged:int,scanned:int}
     */
    public static function migrate_batch($batch = self::MIGRATION_BATCH)
    {
        global $wpdb;

        $result = array('done' => true, 'deleted' => 0, 'flagged' => 0, 'scanned' => 0);
        if (!self::schema_ready()) {
            return $result;
        }

        $table = $wpdb->prefix . 'tam_rank_404_log';
        // Read past the options cache: the cursor is written behind it.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the CAS needs the stored value, not a cached one
        $state = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::MIGRATION_OPTION));
        if (null === $state || !preg_match('/^(\d+):(\d+)$/', (string) $state, $m)) {
            return $result;
        }
        $cursor = (int) $m[1];
        $target = (int) $m[2];
        if ($cursor >= $target) {
            return $result;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table; only the prefix-built identifier is interpolated, values bind via prepare()
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT id, url, timestamp FROM {$table} WHERE id > %d AND id <= %d ORDER BY id ASC LIMIT %d",
            $cursor,
            $target,
            max(1, (int) $batch)
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $new_cursor = empty($rows) ? $target : (int) end($rows)->id;
        if (count($rows) < (int) $batch) {
            $new_cursor = $target;
        }

        // One verdict per distinct URL; exact/regex redirect sources stay real.
        $urls = array_values(array_unique(array_map(function ($r) { return (string) $r->url; }, $rows)));
        $resolved = class_exists('TamRank_404_Resolution') ? TamRank_404_Resolution::resolved_map($urls) : array();
        $verdicts = array();
        foreach ($urls as $url) {
            $verdicts[$url] = self::classify($url, !empty($resolved[$url]));
        }

        $own_ids = array();
        $hard = array(); // "class|day" => array( class, time|null, ids )
        $flag = array(); // class => ids
        foreach ($rows as $row) {
            $v = $verdicts[(string) $row->url];
            $tier = self::tier($v);
            if ('own' === $tier) {
                $own_ids[] = (int) $row->id;
            } elseif ('hard' === $tier) {
                $ts = $row->timestamp ? strtotime((string) $row->timestamp . ' UTC') : false;
                $ts = false === $ts ? null : $ts;
                $key = self::class_of($v) . '|' . (null === $ts ? '' : gmdate('Y-m-d', $ts));
                if (!isset($hard[$key])) {
                    $hard[$key] = array(self::class_of($v), $ts, array());
                }
                $hard[$key][2][] = (int) $row->id;
            } elseif ('twijfel' === $tier) {
                $flag[self::class_of($v)][] = (int) $row->id;
            }
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom plugin table; the id lists are integers cast above, the class binds via prepare()
        // $wpdb->query() reports a failed write as false, not as an error:
        // any false keeps the cursor where it is, so the batch is retried.
        $failed = false;
        if (!empty($own_ids)) {
            $gone = $wpdb->query("DELETE FROM {$table} WHERE id IN (" . implode(',', $own_ids) . ')');
            $failed = $failed || false === $gone;
            $result['deleted'] += (int) $gone;
        }
        foreach ($hard as $group) {
            // Count what this DELETE removed, not what was selected: a row a
            // parallel or earlier request already deleted is not counted again.
            // Counted per group right away, so a request that dies later in
            // the batch has already booked the rows it removed.
            $gone = $wpdb->query("DELETE FROM {$table} WHERE id IN (" . implode(',', $group[2]) . ')');
            if (false === $gone) {
                $failed = true;
            } elseif ($gone > 0) {
                self::count_hard_many(array(array($group[0], (int) $gone, $group[1])));
                $result['deleted'] += (int) $gone;
            }
        }
        foreach ($flag as $class => $ids) {
            if (false === $wpdb->query($wpdb->prepare("UPDATE {$table} SET noise = %s WHERE id IN (" . implode(',', $ids) . ')', 'twijfel:' . $class))) {
                $failed = true;
                continue;
            }
            $result['flagged'] += count($ids);
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $result['scanned'] = count($rows);
        if ($failed) {
            $result['done'] = false;
            return $result;
        }

        // Only now is the batch done: move the cursor past it.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compare-and-swap on the stored state
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            $new_cursor . ':' . $target,
            self::MIGRATION_OPTION,
            $state
        ));
        wp_cache_delete(self::MIGRATION_OPTION, 'options');
        wp_cache_delete('notoptions', 'options');

        $result['done'] = ($new_cursor >= $target);
        return $result;
    }
}
