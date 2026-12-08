<?php
/**
 * TamRank Score Service
 *
 * Centrale orchestrator voor SEO scores.
 * Beheert caching en aanroepen van calculators.
 *
 * @package TamRank
 * @since 8.2.0
 *
 * ARCHITECTURE GUARANTEE:
 * - This class is the ONLY class allowed to calculate scores and persist score meta.
 * - No other class may write to _tam_rank_meta_score, _tam_rank_content_score, or _tam_rank_audit_score.
 * - UI layers must be read-only consumers via this service.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Score_Service
{

    /**
     * Get singleton instance
     * @var TamRank_Score_Service|null
     */
    private static $instance = null;

    /** Cron hook: the full score of one post, shortly after a save. */
    const REFRESH_HOOK = 'tamrank_refresh_post_score';

    /** Seconds between a save and its score refresh. */
    const REFRESH_DELAY = 10;

    /** Refresh events one request plans; past that the next audit scan catches up. */
    const REFRESH_PLAN_MAX = 5;

    /** Refresh events planned in this request. */
    private static $planned = 0;

    /** Cron hook that works through the refresh queue (CSV import, rollback). */
    const QUEUE_HOOK = 'tamrank_score_refresh_queue';

    /** Option holding the queued post IDs. Not autoloaded. */
    const QUEUE_OPTION = 'tamrank_score_refresh_queue';

    /** Posts one queue run refreshes at most. */
    const QUEUE_BATCH = 5;

    /** Seconds one queue run may spend before it leaves the rest. */
    const QUEUE_BUDGET = 20;

    /** Seconds between two queue runs. */
    const QUEUE_GAP = 60;

    /**
     * Version of the content score calculation. Bump it when the formula
     * changes: stored scores are then recalculated in the background
     * (1.3.13: missing elements and secondary keywords).
     */
    const SCORE_FORMULA = '1.3.13';

    /** Autoloaded option: the formula the stored scores were made under. */
    const FORMULA_OPTION = 'tamrank_score_formula';

    /** Option: cursor (last post ID done) of the running recalculation. Not autoloaded. */
    const RECALC_OPTION = 'tamrank_score_recalc';

    /** Cron hook that works through the recalculation. */
    const RECALC_HOOK = 'tamrank_score_recalc';

    /** Posts one recalculation run reads at most. */
    const RECALC_BATCH = 500;

    /** Seconds one recalculation run may spend before it leaves the rest. */
    const RECALC_BUDGET = 10;

    /** Share of memory_limit after which a recalculation run stops. */
    const RECALC_MEMORY = 0.7;

    /**
     * Share of max_execution_time, counted from the start of the request,
     * after which a recalculation run stops: other cron events may have used
     * part of the same request before it.
     */
    const RECALC_REQUEST_SHARE = 0.66;

    /** Seconds until the first recalculation run; later runs follow the recurring schedule (TamRank_Cron::SCHEDULE_RECALC). */
    const RECALC_GAP = 20;

    private function __construct()
    {
        // Priority 20: after the meta box wrote the keyword, title and
        // description at 10. At 10 this read the values from before the save.
        add_action('save_post', array($this, 'on_save_post'), 20, 2);
        add_action(self::REFRESH_HOOK, array($this, 'refresh_from_cron'));
        add_action(self::QUEUE_HOOK, array($this, 'run_queue'));
        add_action(self::RECALC_HOOK, array($this, 'run_recalc'));
        // The instance is made inside 'init' (TamRank_Plugin::init, priority
        // 10), and WordPress never runs a callback added to the priority that
        // is running: hooked to 'init' this did not start on any request.
        if (did_action('init')) {
            $this->maybe_start_recalc();
        } else {
            add_action('init', array($this, 'maybe_start_recalc'));
        }
    }

    /**
     * The formula changed since the stored scores were made: recalculate them
     * in the background. One option write here; the posts follow in bounded
     * cron runs (see run_recalc()), so no request writes thousands of scores. Until a
     * post is reached it keeps its old score, and a save refreshes it at once.
     *
     * @return void
     */
    public function maybe_start_recalc()
    {
        if (self::SCORE_FORMULA === get_option(self::FORMULA_OPTION)) {
            // Self-repair: a recalculation that still has a cursor but no
            // planned run would stand still for good. Under load WP-Cron can
            // lose the event a run planned (two requests writing the cron
            // array at once, "could_not_set"). One read of a non-autoloaded
            // option, only on admin and cron requests.
            if ((is_admin() || wp_doing_cron()) && null !== get_option(self::RECALC_OPTION, null)) {
                $this->ensure_recalc_planned();
            }
            return;
        }
        update_option(self::FORMULA_OPTION, self::SCORE_FORMULA, true);
        update_option(self::RECALC_OPTION, 0, false);
        $this->ensure_recalc_planned();
    }

    /**
     * Cron: recalculate the next stored scores, in post ID order, until
     * RECALC_BATCH posts, RECALC_BUDGET seconds, RECALC_REQUEST_SHARE of the
     * request's time limit or RECALC_MEMORY of the memory limit are used; at
     * least one post per run, so a heavy site still moves.
     * Only posts that have a stored content score; refresh_from_cron() skips
     * what is no longer published or scored.
     *
     * @return void
     */
    public function run_recalc()
    {
        // One run at a time. WP-Cron can start the same event in several
        // requests at once under load; without a lock those runs read the
        // same cursor and race each other's writes. A database lock goes with
        // the connection, so a run that dies frees it. A run that finds it
        // taken leaves the work to the holder, but makes sure a next run is
        // planned: the holder may already have looked before this event left
        // the cron array. Without GET_LOCK (null) the run goes on as before.
        $lock = self::recalc_lock(false);
        if ('0' === $lock) {
            if (null !== get_option(self::RECALC_OPTION, null)) {
                $this->ensure_recalc_planned();
            }
            return;
        }
        try {
            $this->recalc_batch();
        } finally {
            if ('1' === $lock) {
                self::recalc_lock(true);
            }
        }
    }

    /**
     * Make sure the recalculation has its recurring event (1.3.14). One fixed
     * event a minute while a recalculation runs, instead of a single event
     * every run plans for the next: that replanning wrote the cron array on
     * every run, and under load concurrent WP-Cron requests raced on it
     * ("could_not_set" in debug.log, and now and then a lost next run). The
     * last run removes the event.
     *
     * @return void
     */
    private function ensure_recalc_planned()
    {
        TamRank_Cron::ensure_recurring(self::RECALC_HOOK, TamRank_Cron::SCHEDULE_RECALC, time() + self::RECALC_GAP);
    }

    /**
     * Take (GET_LOCK, no wait) or release the recalculation's database lock,
     * one per site (database and prefix).
     *
     * @param bool $release True to release, false to take.
     * @return string|null '1' or '0' as the database answers, null without GET_LOCK.
     */
    private static function recalc_lock($release)
    {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var') || !method_exists($wpdb, 'suppress_errors')) {
            return null;
        }
        $name = 'tr_score_recalc_' . substr(hash('sha256', (defined('DB_NAME') ? DB_NAME : '') . ':' . $wpdb->prefix), 0, 40);
        $suppress = $wpdb->suppress_errors(true);
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock call, not a data read
        $got = $release
            ? $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name))
            : $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->suppress_errors($suppress);

        return null === $got ? null : (string) $got;
    }

    /**
     * One recalculation run, under the lock of run_recalc().
     *
     * @return void
     */
    private function recalc_batch()
    {
        global $wpdb;

        // Read past the options cache: a run that held the lock before this
        // one may have moved the cursor after this request loaded it.
        wp_cache_delete(self::RECALC_OPTION, 'options');
        $cursor = get_option(self::RECALC_OPTION, null);
        if (null === $cursor) {
            wp_clear_scheduled_hook(self::RECALC_HOOK); // nothing running: no event either
            return;
        }
        $start     = microtime(true);
        $mem_limit = wp_convert_hr_to_bytes((string) ini_get('memory_limit'));
        $budget    = self::RECALC_BUDGET;
        $max_exec  = (int) ini_get('max_execution_time');
        if ($max_exec > 0) {
            $budget = min($budget, $max_exec * self::RECALC_REQUEST_SHARE - timer_float());
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one bounded page of IDs per cron run; meta_key is indexed
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id > %d ORDER BY post_id ASC LIMIT %d",
            '_tam_rank_content_score',
            (int) $cursor,
            self::RECALC_BATCH
        ));

        $done = 0;
        foreach ($ids as $post_id) {
            if ($done > 0 && ((microtime(true) - $start) >= $budget
                || ($mem_limit > 0 && memory_get_usage() >= $mem_limit * self::RECALC_MEMORY))) {
                break;
            }
            // Cursor first: a post whose analysis kills the run (a shortcode
            // that fatals outside the front end) is passed by the next run,
            // instead of stopping the recalculation for good. It keeps its
            // old score.
            $cursor = (int) $post_id;
            update_option(self::RECALC_OPTION, $cursor, false);
            $this->refresh_from_cron((int) $post_id);
            $done++;
            // The posts are not read again in this run; dropping them keeps
            // the memory of a run flat instead of growing with every post.
            wp_cache_delete((int) $post_id, 'posts');
            wp_cache_delete((int) $post_id, 'post_meta');
        }

        if (count($ids) < self::RECALC_BATCH && (empty($ids) || (int) end($ids) === (int) $cursor)) {
            delete_option(self::RECALC_OPTION);  // all done
            wp_clear_scheduled_hook(self::RECALC_HOOK);
            return;
        }
        $this->ensure_recalc_planned();
    }

    /**
     * Hook: a post was saved. The meta score at once (string checks only), the
     * content score 10 s later in WP-Cron: the analyzer may render the page,
     * and that never happens inside the save itself. Both write the same meta
     * the audit scan writes, so the editor, the audit and the dashboard read
     * one number after a save instead of the one cached at first render.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public function on_save_post($post_id, $post = null)
    {
        $post = $post instanceof WP_Post ? $post : get_post($post_id);
        if (!$post || !$this->is_scored_post($post)) {
            return;
        }

        $this->update_meta_score((int) $post_id);

        if (self::$planned >= self::REFRESH_PLAN_MAX) {
            return;
        }
        if ($this->schedule_refresh((int) $post_id)) {
            self::$planned++;
        }
    }

    /**
     * Plan the cron refresh (meta, content, total) of one published post.
     *
     * @param int $post_id Post ID.
     * @return bool True when an event was planned.
     */
    private function schedule_refresh(int $post_id): bool
    {
        $post = get_post($post_id);
        if (!$post || 'publish' !== $post->post_status || !$this->is_scored_post($post)
            || wp_next_scheduled(self::REFRESH_HOOK, array($post_id))) {
            return false;
        }
        return (bool) wp_schedule_single_event(time() + self::REFRESH_DELAY, self::REFRESH_HOOK, array($post_id));
    }

    /**
     * Queue the full refresh of posts written outside save_post, such as a CSV
     * import of the focus keyword: the content score reads the keyword, so
     * without this it would keep scoring the old one.
     *
     * One queue and one cron event instead of an event per post: a large import
     * would otherwise plan hundreds of analyses for the same moment, and each
     * may wait on a loopback fetch. run_queue() works through it in bounded runs.
     *
     * @param int[] $post_ids Post IDs.
     * @return void
     */
    public function queue_refresh(array $post_ids)
    {
        $post_ids = array_filter(array_map('intval', $post_ids));
        if (empty($post_ids)) {
            return;
        }
        $this->edit_queue(function ($queue) use ($post_ids) {
            return array_merge($queue, $post_ids);
        });

        if (!wp_next_scheduled(self::QUEUE_HOOK)) {
            wp_schedule_single_event(time() + self::REFRESH_DELAY, self::QUEUE_HOOK);
        }
    }

    /**
     * Cron: refresh queued posts until QUEUE_BATCH posts or QUEUE_BUDGET seconds
     * are used, then leave the rest for the next run.
     *
     * @return void
     */
    public function run_queue()
    {
        $start = microtime(true);
        $done  = 0;
        $queue = $this->edit_queue(null);

        while ($queue && $done < self::QUEUE_BATCH && (microtime(true) - $start) < self::QUEUE_BUDGET) {
            $post_id = (int) $queue[0];
            $this->refresh_from_cron($post_id);
            $done++;
            // Removes only this post from a fresh read, after every post: what
            // an import queued meanwhile stays, and a run that dies on its time
            // limit does not start over with the posts it already did.
            $queue = $this->edit_queue(function ($queue) use ($post_id) {
                return array_diff($queue, array($post_id));
            });
        }

        if (empty($queue)) {
            return;
        }
        if (!wp_next_scheduled(self::QUEUE_HOOK)) {
            wp_schedule_single_event(time() + self::QUEUE_GAP, self::QUEUE_HOOK);
        }
    }

    /**
     * Read, and optionally change, the queue under a short lock, so an import
     * request and the cron worker never write over each other's change.
     *
     * @param callable|null $change Gets the queue, returns the new one; null only reads.
     * @return int[] The queue after the change.
     */
    private function edit_queue($change)
    {
        $lock = self::QUEUE_OPTION . '_lock';
        for ($i = 0; $i < 20 && !add_option($lock, time(), '', false); $i++) {
            // A lock older than 30 s belongs to a request that died holding it.
            if ((int) get_option($lock) < time() - 30) {
                delete_option($lock);
                continue;
            }
            usleep(100000);
        }

        wp_cache_delete(self::QUEUE_OPTION, 'options');
        $queue = get_option(self::QUEUE_OPTION, array());
        $queue = is_array($queue) ? array_map('intval', $queue) : array();
        if ($change) {
            $queue = array_values(array_unique(array_map('intval', $change($queue))));
            if ($queue) {
                update_option(self::QUEUE_OPTION, $queue, false);
            } else {
                delete_option(self::QUEUE_OPTION);
            }
        }

        delete_option($lock);
        return $queue;
    }

    /**
     * Cron: meta, content and total of one post, as the audit scan does it.
     *
     * @param int $post_id Post ID.
     */
    public function refresh_from_cron($post_id)
    {
        $post = get_post((int) $post_id);
        if (!$post || 'publish' !== $post->post_status || !$this->is_scored_post($post)) {
            return;
        }
        $this->refresh_post_score((int) $post_id);
    }

    /**
     * Only the post types the audit scores. Menus, revisions, changesets and
     * other internal types get no score rows.
     *
     * @param WP_Post $post Post object.
     * @return bool
     */
    private function is_scored_post(WP_Post $post)
    {
        if (wp_is_post_autosave($post->ID) || wp_is_post_revision($post->ID) || 'auto-draft' === $post->post_status) {
            return false;
        }
        $slugs = class_exists('TamRank_Content_Type_Config') ? TamRank_Content_Type_Config::get_enabled_audit_slugs() : array();
        if (empty($slugs)) {
            $slugs = array('post', 'page'); // same fallback as tam_rank_get_average_seo_score()
        }
        return in_array($post->post_type, $slugs, true);
    }

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Haal Meta Score op (Realtime of Cache)
     * 
     * @param int $post_id
     * @return int Score 0-100
     */
    public function get_meta_score(int $post_id): int
    {
        // Probeer cache
        $cached = get_post_meta($post_id, '_tam_rank_meta_score', true);
        if ($cached !== '' && is_numeric($cached)) {
            return (int) $cached;
        }

        // Bereken live als cache ontbreekt
        return $this->update_meta_score($post_id);
    }

    /**
     * Herbereken en cache Meta Score
     *
     * @param int $post_id
     * @return int Nieuwe score
     */
    public function update_meta_score(int $post_id): int
    {
        // Guard: Autosaves en revisies negeren
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return 0;
        }

        if (!class_exists('TamRank_Meta_Calculator')) {
            require_once dirname(__FILE__) . '/class-tamrank-meta-calculator.php';
        }

        $post = get_post($post_id);
        if (!$post)
            return 0;

        // Verzamel data
        $focus_keyword = get_post_meta($post_id, '_tam_rank_focus_keyword', true);
        $meta_title = get_post_meta($post_id, '_tam_rank_meta_title', true) ?: $post->post_title;
        $meta_description = get_post_meta($post_id, '_tam_rank_meta_description', true);
        $custom_slug = get_post_meta($post_id, '_tam_rank_custom_slug', true);
        $slug = $custom_slug ?: $post->post_name;

        $data = [
            'title' => $meta_title,
            'description' => $meta_description,
            'focus_keyword' => $focus_keyword,
            'slug' => $slug
        ];

        // Bereken score
        $score = TamRank_Meta_Calculator::calculate($data);

        // An auto-draft (post-new.php before the first save) gets a live score
        // for the meta box, but nothing is stored: it is not a page yet.
        if ('auto-draft' === $post->post_status) {
            return $score;
        }

        // Update cache
        update_post_meta($post_id, '_tam_rank_meta_score', $score);

        // Update ook de 'total' audit score (voorlopig gelijk aan meta score + content score later)
        $this->update_total_score($post_id);

        return $score;
    }

    /**
     * Haal Content Score op (Lazy - rekent NIET zelf)
     *
     * @param int $post_id
     * @return int|null Score of null als nog niet berekend
     */
    public function get_content_score(int $post_id)
    {
        $score = get_post_meta($post_id, '_tam_rank_content_score', true);
        return is_numeric($score) ? (int) $score : null;
    }


    /**
     * Update Totaal Score (Meta + Content)
     * Wordt gebruikt door Dashboard en Lijstoverzichten
     */
    public function update_total_score(int $post_id): int
    {
        $meta_score = (int) get_post_meta($post_id, '_tam_rank_meta_score', true);
        $content_score = get_post_meta($post_id, '_tam_rank_content_score', true);

        // Als content score bestaat, gebruik weging: 30% Meta, 70% Content
        if (is_numeric($content_score) && $content_score !== '') {
            $total = round($meta_score * 0.30 + (int) $content_score * 0.70);
        } else {
            // Anders alleen meta score (100%)
            $total = $meta_score;
        }

        if ('auto-draft' !== get_post_status($post_id)) {
            update_post_meta($post_id, '_tam_rank_audit_score', $total);
        }
        return (int) $total;
    }

    /**
     * Update Content Score via Analyzer
     */
    public function update_content_score(int $post_id): int
    {
        if (!class_exists('TamRank_Content_Analyzer')) {
            // Check likely paths
            $paths = [
                dirname(dirname(__FILE__)) . '/admin/content/class-tamrank-content-analyzer.php',
                dirname(__FILE__) . '/class-tamrank-content-analyzer.php'
            ];
            foreach ($paths as $path) {
                if (file_exists($path)) {
                    require_once $path;
                    break;
                }
            }
        }

        if (class_exists('TamRank_Content_Analyzer')) {
            $analyzer = new TamRank_Content_Analyzer();
            $post = get_post($post_id);

            if (!$post)
                return 0;

            $focus_keyword = get_post_meta($post_id, '_tam_rank_focus_keyword', true);
            $content = $post->post_content;

            $result = $analyzer->analyze($content, $focus_keyword, $post_id);
            $score = isset($result['score']) ? (int) $result['score'] : 0;

            update_post_meta($post_id, '_tam_rank_content_score', $score);
            return $score;
        }

        return 0;
    }

    /**
     * Refresh ALL scores for a post (Meta + Content + Total)
     * Dit is de methode die de Bulk Audit moet gebruiken.
     */
    public function refresh_post_score(int $post_id): array
    {
        // 1. Update Meta Score
        $meta_score = $this->update_meta_score($post_id);

        // 2. Update Content Score
        $content_score = $this->update_content_score($post_id);

        // 3. Update Total Score (uses cached meta/content we just saved)
        $total_score = $this->update_total_score($post_id);

        return [
            'meta' => $meta_score,
            'content' => $content_score,
            'total' => $total_score
        ];
    }
}
