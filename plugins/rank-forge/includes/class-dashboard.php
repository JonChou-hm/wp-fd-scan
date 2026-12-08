<?php
if (!defined('ABSPATH')) exit;

class RANKFORGE_Dashboard {
    private static $instance = null;
    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }

    /** @var object|null The $wpdb the answers in $seen_tables were read from. */
    private $seen_db = null;

    /** @var array<string,bool> Plugin tables found to exist during this request. */
    private $seen_tables = [];

    private function __construct() {
        add_action('wp_dashboard_setup', [$this, 'add_widget']);
    }

    /** How many of the weakest posts the card may look through for one it can link to (see get_focus_post). */
    const FOCUS_CANDIDATES = 25;

    /**
 * Does this plugin table exist? The dashboard asked the database up to three
 * times per open (stats, weakest post, list of posts needing attention) and
 * once more for the redirects; now it asks once per table and request. Only
 * "yes" is remembered, so a table created later in the same request (an
 * activation) is found on the next question. The analysis queue asks it too
 * ("posts without an analysis" needs the table to exist).
 */
    public function table_exists($table) {
        global $wpdb;
        if ($this->seen_db !== $wpdb) {
            $this->seen_db     = $wpdb;
            $this->seen_tables = [];
        }
        if (isset($this->seen_tables[$table])) return true;
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) !== $table) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; direct query is intended.
            return false;
        }
        $this->seen_tables[$table] = true;
        return true;
    }

    /** @return string the post types the analyzer works on (the list the site-wide run walks) */
    private function analyzable_types() {
        if (!class_exists('RANKFORGE_Analyzer')) {
            require_once __DIR__ . '/class-analyzer.php';
        }
        return RANKFORGE_Analyzer::analyzable_post_types();
    }

    /**
 * Those of them whose posts have an editor screen. post.php refuses a public type registered without show_ui
 * ("not allowed to edit posts in this post type"), so a link to such a post, or a "Fix" button for it, goes nowhere.
 *
 * @return string
 */
    private function editable_post_types() {
        $with_ui = (array) get_post_types(['show_ui' => true], 'names');
        return array_values(array_intersect($this->analyzable_types(), $with_ui));
    }

    /** @param string $types @return string the `%s, %s, …` list for an IN (...) over these types */
    private static function placeholders(array $types) {
        return implode(', ', array_fill(0, count($types), '%s'));
    }

    /**
 * How many published posts of these types have no value under a meta key (no row, or an empty one). The two "missing"
 * counters (meta description, focus keyword) are this query. The types are the analyzer's list, the one "Analyzed" and
 * "N of M analyzed" count over, so on a shop the products are in all three numbers or in none.
 *
 * @param string $meta_key
 * @param string $types The post types to count over; not empty (an empty IN list is not SQL).
 * @return int
 */
    private function count_published_without_meta($meta_key, array $types) {
        global $wpdb;
        self::load_list_filter();
        // The condition is the one the posts list adds when a card opens it (RANKFORGE_List_Filter::missing_tail), so the number
        // here and the rows there are the same posts. A post is counted once however many rows it has under the key.
        $tail = RANKFORGE_List_Filter::missing_tail($meta_key, $types);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $tail is prepared by missing_tail; admin read
        $count = $wpdb->get_var('SELECT COUNT(DISTINCT p.ID) ' . $tail);
        return (int) $count;
    }

    /** The class that holds the one definition of "missing" (a test that loads only this file gets it here, as with the analyzer). */
    private static function load_list_filter() {
        if (!class_exists('RANKFORGE_List_Filter')) {
            require_once __DIR__ . '/class-list-filter.php';
        }
    }

    /**
 * The way from a "missing" card to the posts it counted. The button opens the list of the type that has the most of them,
 * narrowed to exactly those posts (RANKFORGE_List_Filter), and says which type that is; the other types that have some follow
 * as `others`, each with its count and, when there is a list to open, its own link. A type with no editor screen, or one this
 * person may not edit, is named without a link. With no type to open, or when the per-type counts could not be read, there is
 * no button: a link to a list nobody checked is what this replaces.
 *
 * @param string $criterion A key of RANKFORGE_List_Filter::CRITERIA.
 * @param string $types The post types the card counted over.
 * @return array{cta?:string,url?:string,others?:array<int,array{label:string,url:?string}>}
 */
    private function missing_list_links($criterion, array $types) {
        self::load_list_filter();
        if (!$types || !isset(RANKFORGE_List_Filter::CRITERIA[$criterion])) return [];
        $by_type  = RANKFORGE_List_Filter::count_by_type(RANKFORGE_List_Filter::CRITERIA[$criterion], $types);
        $editable = $this->editable_post_types();
        $main     = [];
        $others   = [];
        foreach ($by_type as $type => $n) {
            $object = get_post_type_object($type);
            $label  = ($object && !empty($object->labels->name)) ? (string) $object->labels->name : (string) $type;
            $cap    = ($object && isset($object->cap->edit_posts)) ? $object->cap->edit_posts : 'edit_posts';
            $url    = ($object && in_array($type, $editable, true) && current_user_can($cap)) ? RANKFORGE_List_Filter::url($type, $criterion) : null;
            if ($url !== null && !$main) {
                $main = ['cta' => self::list_cta($type, $label), 'url' => $url];
                continue;
            }
            $others[] = ['label' => sprintf('%1$s (%2$d)', $label, $n), 'url' => $url];
        }
        if ($main && $others) {
            $main['others'] = $others;
        }
        return $main;
    }

    /** The button's label: it names the list it opens (posts and pages in words of their own, any other type by its plural name). */
    private static function list_cta($type, $label) {
        if ($type === 'post') return __('Open posts list', 'rank-forge');
        if ($type === 'page') return __('Open pages list', 'rank-forge');
        /* translators: %s: plural name of a post type, e.g. Products */
        return sprintf(__('Open %s list', 'rank-forge'), $label);
    }

    /**
 * The link to a post's editor, or null when there is none to give: its type has no editor screen, or WordPress
 * gives this user no edit link for it. Shared by the cards here and the analysis queue.
 *
 * @return string|null
 */
    public static function edit_link($post_id) {
        $post_id = (int) $post_id;
        $type    = get_post_type($post_id);
        $object  = $type ? get_post_type_object($type) : null;
        if (!$object || empty($object->show_ui)) return null;
        $url = get_edit_post_link($post_id, 'raw');
        return $url ? (string) $url : null;
    }

    public function add_widget() {
        wp_add_dashboard_widget('rankforge_dashboard', __('SEO Overview', 'rank-forge'), [$this, 'render_widget']);
    }

    public function get_stats() {
        global $wpdb;
        $table = $wpdb->prefix . 'rankforge_analysis';

        // Review-2 N2/Review-2 N9 (2026-04-28): table-exists guard. RankForge can be
        // active without `wp_rankforge_analysis` if activation hook didn't
        // run (manual file copy, drift between hosting + plugin code,
        // table dropped during dev). Without this guard `get_stats`
        // throws two MySQL "Table doesn't exist" errors on every wp-admin
        // load — prod logs filled, MySQL load gets a free hit. Return
        // zeroed defaults instead so the dashboard renders cleanly and
        // the upgrade path (Settings → re-run activation) is the user's
        // surface, not a broken page.
        $defaults = [
            'total_analyzed'      => 0,
            'avg_score'           => 0,
            'good'                => 0,
            'medium'              => 0,
            'bad'                 => 0,
            'no_meta_description' => 0,
            'top_issues'          => [],
        ];
        // Every number here is about the same posts as the first card's "N of M analyzed": published posts of the types the
        // analyzer works on. "At a glance → Analyzed" is that N, and the posts without a description are counted over the
        // same list, so the numbers can never disagree (an analysis row left behind by a type that is no longer public, or
        // by an attachment, is not counted by any of them; a product is counted by all).
        $types = $this->analyzable_types();
        if (!$types) return $defaults;

        if (!$this->table_exists($table)) {
            // Still surface the missing-meta count — that query is on
            // wp_posts/wp_postmeta which always exist.
            $defaults['no_meta_description'] = $this->count_published_without_meta('_rankforge_meta_description', $types);
            return $defaults;
        }

        $in = self::placeholders($types);

        // Single query for all score stats — only for existing published posts
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; $in is a list of %s placeholders built from the registered post types; admin read
        $stats_row = $wpdb->get_row($wpdb->prepare("SELECT
            COUNT(*) AS total,
            COALESCE(AVG(a.score), 0) AS avg_score,
            SUM(CASE WHEN a.score >= 80 THEN 1 ELSE 0 END) AS good,
            SUM(CASE WHEN a.score >= 50 AND a.score < 80 THEN 1 ELSE 0 END) AS medium,
            SUM(CASE WHEN a.score < 50 THEN 1 ELSE 0 END) AS bad
            FROM $table a
            INNER JOIN {$wpdb->posts} p ON a.post_id = p.ID
            WHERE p.post_status = 'publish' AND p.post_type IN ({$in})", ...$types));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        // A failed read is zeros, not a PHP warning; the card then offers the run instead of a verdict.
        if (!$stats_row) return $defaults;
        $total = (int) $stats_row->total;
        $avg = (float) $stats_row->avg_score;
        $good = (int) $stats_row->good;
        $medium = (int) $stats_row->medium;
        $bad = (int) $stats_row->bad;

        // Posts without meta description
        $no_meta = $this->count_published_without_meta('_rankforge_meta_description', $types);

        // Top issues: the issues of the 50 latest analyses. `a.id DESC` settles which of the analyses stamped with the same second
        // (a bulk run stamps hundreds) make the 50: without it MySQL may return a different 50 for the same question.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; $in is a list of %s placeholders built from the registered post types; admin read
        $all_issues = $wpdb->get_col($wpdb->prepare("SELECT a.issues FROM $table a INNER JOIN {$wpdb->posts} p ON a.post_id = p.ID WHERE p.post_status = 'publish' AND p.post_type IN ({$in}) AND a.issues != '' AND a.issues != '[]' ORDER BY a.analyzed_at DESC, a.id DESC LIMIT 50", ...$types));

        return [
            'total_analyzed' => $total,
            'avg_score' => round($avg),
            'good' => $good,
            'medium' => $medium,
            'bad' => $bad,
            'no_meta_description' => $no_meta,
            'top_issues' => self::rank_issues((array) $all_issues),
        ];
    }

    /**
 * The most common issues among stored analyses: one row per CHECK, not per sentence.
 *
 * An analysis stores each issue with the machine `code` of the check that raised it and a `message`, the sentence in the
 * language of whoever ran the analysis, some of them with the numbers of that one post in them. Counting by sentence made one
 * check two rows when two locales analysed (a person in Russian, a cron run in English) and a row per number for a check
 * like keyword density. So the key is the code; the row is named by the caption of that check in the language of the person
 * looking (RANKFORGE_Scorer::issue_label), never by the stored text. Two exceptions, both from the data and not from here:
 *
 * - a code this version does not know (a later version, an add-on) is named by the text saved last for it, which is the
 * first one met since the rows come newest first;
 * - a record without a code (saved before the codes existed) is counted by its text, as it always was.
 *
 * Rows that end up with the same words are one row, so two lines never read alike. The order is the count, the biggest first,
 * then the code ascending (a record without a code: its text, after the coded ones; byte order, `strcmp`, no locale): the
 * same issues give the same rows on PHP 7.4 (unstable sort) and 8.x (stable, input order), in whatever order they come, and
 * for a person reading in any language: the five at the edge of a tie are not a matter of which analysis was met first.
 *
 * @param array<int,mixed> $issue_rows The `issues` column of the analyses (JSON), newest analysis first.
 * @param int $limit How many rows to return.
 * @return array<string,int> Caption => how many issues, the most common first.
 */
    public static function rank_issues(array $issue_rows, $limit = 5) {
        if (!class_exists('RANKFORGE_Scorer')) {
            require_once __DIR__ . '/class-seo-scorer.php';
        }
        $captions = RANKFORGE_Scorer::issue_labels();

        // One bucket per check: the code, or for a record that has none its text. The prefix keeps the two apart.
        $buckets = [];
        foreach ($issue_rows as $json) {
            $issues = is_string($json) ? json_decode($json, true) : null;
            if (!is_array($issues)) continue;
            foreach ($issues as $issue) {
                if (!is_array($issue)) continue;
                $code = (isset($issue['code']) && is_string($issue['code'])) ? trim($issue['code']) : '';
                $text = (isset($issue['message']) && is_string($issue['message'])) ? trim($issue['message']) : '';
                if ($code === '' && $text === '') continue;
                $key = $code !== '' ? 'c:' . $code : 't:' . $text;
                if (!isset($buckets[$key])) {
                    $buckets[$key] = ['code' => $code, 'text' => $text, 'n' => 0];
                }
                $buckets[$key]['n']++;
                if ($buckets[$key]['text'] === '') $buckets[$key]['text'] = $text; // the first text met is the newest one
            }
        }

        // One row per caption (buckets that read alike are one row; it sorts by the smallest of their keys).
        $rows = [];
        foreach ($buckets as $key => $bucket) {
            $caption = ($bucket['code'] !== '' && isset($captions[$bucket['code']])) ? $captions[$bucket['code']] : $bucket['text'];
            if ($caption === '') continue; // an unknown code that never saved a text has no words to show
            if (!isset($rows[$caption])) {
                $rows[$caption] = ['caption' => (string) $caption, 'n' => 0, 'key' => (string) $key];
            }
            $rows[$caption]['n'] += $bucket['n'];
            if (strcmp((string) $key, $rows[$caption]['key']) < 0) $rows[$caption]['key'] = (string) $key;
        }

        usort($rows, function ($a, $b) {
            if ($a['n'] !== $b['n']) return $b['n'] <=> $a['n'];
            return strcmp($a['key'], $b['key']);
        });

        $top = [];
        foreach (array_slice($rows, 0, max(0, (int) $limit)) as $row) {
            $top[$row['caption']] = $row['n'];
        }
        return $top;
    }

    public function render_widget() {
        $stats = $this->get_stats();
        $color = $stats['avg_score'] >= 80 ? '#059669' : ($stats['avg_score'] >= 50 ? '#D97706' : '#DC2626');
        ?>
        <div style="text-align:center;margin-bottom:12px;">
            <div style="font-size:36px;font-weight:700;color:<?php echo esc_attr( $color ); ?>;"><?php echo esc_html( $stats['avg_score'] ); ?></div>
            <div style="color:#64748b;font-size:14px;"><?php esc_html_e('Average SEO Score', 'rank-forge'); ?></div>
        </div>
        <div style="display:flex;gap:8px;text-align:center;margin-bottom:12px;">
            <div style="flex:1;padding:8px;background:#ECFDF5;border-radius:4px;"><strong style="color:#059669;"><?php echo esc_html( $stats['good'] ); ?></strong><br><small><?php esc_html_e('Good', 'rank-forge'); ?></small></div>
            <div style="flex:1;padding:8px;background:#FFFBEB;border-radius:4px;"><strong style="color:#D97706;"><?php echo esc_html( $stats['medium'] ); ?></strong><br><small><?php esc_html_e('Needs Work', 'rank-forge'); ?></small></div>
            <div style="flex:1;padding:8px;background:#FEF2F2;border-radius:4px;"><strong style="color:#DC2626;"><?php echo esc_html( $stats['bad'] ); ?></strong><br><small><?php esc_html_e('Poor', 'rank-forge'); ?></small></div>
        </div>
        <?php if ($stats['no_meta_description'] > 0): ?>
            <?php /* translators: %d: number of posts missing a meta description */ ?>
            <p style="color:#D97706;font-size:14px;"><?php echo esc_html( sprintf( _n('%d post missing meta description', '%d posts missing meta description', (int) $stats['no_meta_description'], 'rank-forge'), (int) $stats['no_meta_description'] ) ); ?></p>
        <?php endif; ?>
        <p><a href="<?php echo esc_url( admin_url('admin.php?page=rankforge') ); ?>" class="button"><?php esc_html_e('Full Dashboard', 'rank-forge'); ?></a></p>
        <?php
    }

    /**
 * The issue worth the most points among a post's stored issues: the single
 * fix that moves its score the most. `points` is what passing that check is
 * worth (see RANKFORGE_Scorer); on a tie the more severe issue wins, then the
 * one stored first. Returns '' for empty, malformed or message-less input.
 *
 * @param string|null $issues_json The `issues` column of wp_rankforge_analysis.
 */
    public static function main_issue($issues_json) {
        $issues = is_string($issues_json) ? json_decode($issues_json, true) : null;
        if (!is_array($issues)) return '';

        $severity_rank = ['error' => 3, 'warning' => 2, 'info' => 1];
        $best = null;
        $best_points = 0.0;
        $best_severity = 0;
        foreach ($issues as $issue) {
            if (!is_array($issue)) continue;
            $message = (isset($issue['message']) && is_string($issue['message'])) ? trim($issue['message']) : '';
            if ($message === '') continue;
            $points = (isset($issue['points']) && is_numeric($issue['points'])) ? (float) $issue['points'] : 0.0;
            $severity = (isset($issue['severity']) && is_string($issue['severity'])) ? ($severity_rank[$issue['severity']] ?? 0) : 0;
            if ($best === null || $points > $best_points || ($points === $best_points && $severity > $best_severity)) {
                $best = $message;
                $best_points = $points;
                $best_severity = $severity;
            }
        }
        return $best === null ? '' : $best;
    }

    /**
 * The weakest analysed post: the published one with the lowest score below
 * 50, with its main issue and the link to its editor. Only posts of the types
 * that have an editor are considered, and a post WordPress gives this user no
 * edit link for (a user who may not edit it, a type without an editor) is
 * passed over for the next weakest one, up to FOCUS_CANDIDATES of them. Null
 * when there is none (nothing below 50, the analysis table is missing, no
 * candidate has a link).
 *
 * @return array{id:int,title:string,score:int,issue:string,edit_url:string}|null
 */
    public function get_focus_post() {
        global $wpdb;
        $table = $wpdb->prefix . 'rankforge_analysis';
        if (!$this->table_exists($table)) {
            return null;
        }
        $types = $this->editable_post_types();
        if (!$types) return null;
        $in = self::placeholders($types);
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; $in is a list of %s placeholders built from the registered post types; constant threshold, no user input; admin read
        $rows = $wpdb->get_results($wpdb->prepare("
            SELECT a.post_id, a.score, a.issues, p.post_title
            FROM {$table} a
            INNER JOIN {$wpdb->posts} p ON a.post_id = p.ID
            WHERE a.score < 50
              AND p.post_status = 'publish'
              AND TRIM(COALESCE(p.post_title, '')) <> ''
              AND p.post_type IN ({$in})
            ORDER BY a.score ASC, a.post_id ASC
            LIMIT %d
        ", ...array_merge($types, [self::FOCUS_CANDIDATES])));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

        foreach ((array) $rows as $row) {
            $post_id = (int) $row->post_id;
            $edit    = get_edit_post_link($post_id, 'raw');
            // No link: this user may not edit the post. A made-up post.php URL would only lead to "you are not allowed
            // to edit this item", so the card names the next weakest post it can really send them to.
            if (!$edit) continue;
            return [
                'id'       => $post_id,
                'title'    => (string) $row->post_title,
                'score'    => (int) $row->score,
                'issue'    => self::main_issue($row->issues),
                'edit_url' => $edit,
            ];
        }
        return null;
    }

    /**
 * How much of the site the analysis covers: `total` published posts of the
 * types the analyzer works on (the very list the site-wide run walks) and,
 * of those, `analyzed` with a stored analysis. The card says "No urgent
 * fixes" only when the two match; until then it says "N of M analyzed".
 *
 * Null when the database did not answer (an error, or a row without the
 * counts): that is not "0 of 0", and nothing may be concluded from it.
 *
 * @return array{total:int,analyzed:int}|null
 */
    public function get_coverage() {
        global $wpdb;
        $types = $this->analyzable_types();
        if (!$types) return ['total' => 0, 'analyzed' => 0];

        $table = $wpdb->prefix . 'rankforge_analysis';
        $in    = self::placeholders($types);
        // post_id is unique in the analysis table, so the join gives one row per post. Without the table nothing is analysed.
        $join     = $this->table_exists($table) ? "LEFT JOIN {$table} a ON a.post_id = p.ID" : '';
        $analyzed = $join !== '' ? 'COUNT(a.post_id)' : '0';
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; $in is a list of %s placeholders built from the registered post types; admin read
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS total, {$analyzed} AS analyzed FROM {$wpdb->posts} p {$join} WHERE p.post_status = 'publish' AND p.post_type IN ({$in})",
            ...$types
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if (!$row || !isset($row->total, $row->analyzed)) return null;
        return ['total' => (int) $row->total, 'analyzed' => (int) $row->analyzed];
    }

    /**
 * Collect prioritised action items for the "today" dashboard. Only
 * items with a non-zero count are returned, sorted high → low priority.
 *
 * The first card walks the user through their first result: something left
 * to analyse (nothing yet, or only part of the site) → "N of M analyzed" and
 * the button that runs the analysis on the card ("Analyze the remaining" once
 * part of the site has a score: it runs only the posts without one); posts
 * below 50 → the weakest post, its main issue and the link to its editor;
 * everything analysed with nothing below 50 → "No urgent fixes", and only then,
 * since a verdict on one analysed post says nothing about the rest. When the
 * coverage could not be read there is no verdict and no "N of M" line.
 */
    public function get_action_items($stats) {
        global $wpdb;

        // No focus keyword on a published post of the types the analyzer works on: the list behind "Analyzed" and
        // "N of M analyzed", so a product without a keyword is counted too. No such type, nothing to count.
        $types      = $this->analyzable_types();
        $no_keyword = $types ? $this->count_published_without_meta('_rankforge_focus_keyword', $types) : 0;

        // The Google connection belongs to the add-on, not to WP options.
        // RANKFORGE_GSC::is_connected caches its answer in a
        // 5-minute transient so the dashboard-render cost stays flat.
        $gsc_connected = class_exists('RANKFORGE_GSC')
            ? RANKFORGE_GSC::instance()->is_connected()
            : false;
        // Review-2 N2 (2026-04-28): same table-existence guard idea for redirects.
        $redirects_table = $wpdb->prefix . 'rankforge_redirects';
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; one-time/admin read
        $redirects = $this->table_exists($redirects_table)
            ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$redirects_table}")
            : 0;
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Everything the analysis can cover has been analysed (a site with nothing to analyse counts as covered).
        // A coverage the database did not give is not "covered": the card offers the run and says nothing about the rest.
        $coverage = $this->get_coverage();
        $known    = $coverage !== null;
        $done     = $known ? $coverage['analyzed'] : 0;
        $all      = $known ? $coverage['total'] : 0;
        $complete = $known && $done >= $all;

        $items = [];

        if ($stats['total_analyzed'] === 0 || !$complete) {
            if ($known && $all > 0) {
                /* translators: 1: posts analyzed so far, 2: posts the analysis can cover */
                $metric = sprintf(__('%1$d of %2$d analyzed', 'rank-forge'), $done, $all);
            } elseif ($known) {
                $metric = __('0 posts analyzed', 'rank-forge');
            } else {
                $metric = '';
            }
            // Part of the site has a score: the button runs only the posts that have none (the queue's `missing=1`).
            $partial = $known && $done > 0 && $done < $all;
            $card    = [
                'tone'   => 'primary',
                'icon'   => 'chart-bar',
                'title'  => __('Analyze your content', 'rank-forge'),
                'metric' => $metric,
                'desc'   => $done > 0
                    ? __('Only some of your posts have a score yet. Run the analysis to cover the rest.', 'rank-forge')
                    : __('Run bulk analysis once to surface every opportunity Rank Forge can find.', 'rank-forge'),
                'cta'    => $partial
                    /* translators: %d: number of posts that have no analysis yet */
                    ? sprintf(__('Analyze the remaining (%d)', 'rank-forge'), $all - $done)
                    : __('Run bulk analysis', 'rank-forge'),
                // A button, not a link: the analysis starts on the card (see
                // render_action_card and rankforgeBulkAnalyze in admin.js).
                'action' => 'bulk-analyze',
            ];
            if ($partial) {
                $card['remaining'] = ['analyzed' => $done, 'total' => $all];
            }
            $items[] = $card;
        }
        if ($stats['bad'] > 0) {
            $card = [
                'tone'   => 'danger',
                'icon'   => 'warning',
                'title'  => __('Fix under-performing posts', 'rank-forge'),
                /* translators: %d: number of posts scoring below 50 */
                'metric' => sprintf(_n('%d post scoring below 50', '%d posts scoring below 50', $stats['bad'], 'rank-forge'), $stats['bad']),
                'desc'   => __('These rank poorly in our analyzer. Each has specific issues listed in its editor.', 'rank-forge'),
                'cta'    => __('See posts', 'rank-forge'),
                'url'    => '#sf-posts-attention',
            ];
            $focus = $this->get_focus_post();
            if ($focus) {
                // One task on one real page: the weakest post, the issue that
                // costs it the most, and the way into its editor.
                $card['desc'] = $focus['issue'] !== ''
                    /* translators: 1: post title, 2: its SEO score (0-100), 3: its main issue */
                    ? sprintf(__('Start with “%1$s” (score %2$d). Main issue: %3$s', 'rank-forge'), $focus['title'], $focus['score'], $focus['issue'])
                    /* translators: 1: post title, 2: its SEO score (0-100) */
                    : sprintf(__('Start with “%1$s” (score %2$d). Open it to see what to fix.', 'rank-forge'), $focus['title'], $focus['score']);
                $card['cta'] = __('Edit this post', 'rank-forge');
                $card['url'] = $focus['edit_url'];
                if ($stats['bad'] > 1) {
                    $card['more'] = ['label' => __('See posts', 'rank-forge'), 'url' => '#sf-posts-attention'];
                }
            }
            $items[] = $card;
        } elseif ($stats['total_analyzed'] > 0 && $complete) {
            $items[] = [
                'tone'   => 'ok',
                'icon'   => 'yes-alt',
                'title'  => __('No urgent fixes', 'rank-forge'),
                'metric' => '',
                'desc'   => __('Every analyzed post scores 50 or higher.', 'rank-forge'),
            ];
        }
        if ($stats['no_meta_description'] > 0) {
            // The button opens the filtered list of the type with the most such posts (missing_list_links), not every post.
            $items[] = array_merge([
                'tone'   => 'warn',
                'icon'   => 'text',
                'title'  => __('Add missing meta descriptions', 'rank-forge'),
                /* translators: %d: number of posts without a meta description */
                'metric' => sprintf(_n('%d post without description', '%d posts without description', $stats['no_meta_description'], 'rank-forge'), $stats['no_meta_description']),
                'desc'   => RANKFORGE_Pro_Bridge::instance()->is_enabled('ai_features')
                    ? __('AI can draft descriptions for all of them in one batch.', 'rank-forge')
                    : __('Edit each post to add one.', 'rank-forge'),
            ], $this->missing_list_links('meta_description', $types));
        }
        if ($no_keyword > 0) {
            $items[] = array_merge([
                'tone'   => 'warn',
                'icon'   => 'tag',
                'title'  => __('Set focus keywords', 'rank-forge'),
                /* translators: %d: number of posts without a focus keyword */
                'metric' => sprintf(_n('%d post without keyword', '%d posts without keyword', $no_keyword, 'rank-forge'), $no_keyword),
                'desc'   => __('The analyzer scores keyword usage. Without one, we can only judge structure.', 'rank-forge'),
            ], $this->missing_list_links('focus_keyword', $types));
        }
        $google_item = $this->connect_google_item((bool) $gsc_connected);
        if ($google_item) {
            $items[] = $google_item;
        }

        return $items;
    }

    /**
 * The "Connect Google Search Console" card, only where Google can be connected.
 *
 * The connection belongs to the add-on: without it no screen has a Connect
 * button, so the card would send the administrator nowhere. With it, the card
 * opens the screen that has the button in this build.
 *
 * @param bool $gsc_connected Whether Google is already connected.
 * @return array<string, string>|null Null when there is nothing to connect, or no way to.
 */
    public function connect_google_item(bool $gsc_connected): ?array {
        if ($gsc_connected || !class_exists('RANKFORGE_GSC')) {
            return null;
        }
        $place = RANKFORGE_Google_Connect_Place::get();
        return [
            'tone'   => 'info',
            'icon'   => 'chart-line',
            'title'  => __('Connect Google Search Console', 'rank-forge'),
            'metric' => __('Not connected', 'rank-forge'),
            'desc'   => __('See real impressions, clicks and rankings right inside Rank Forge.', 'rank-forge'),
            'cta'    => __('Connect', 'rank-forge'),
            'url'    => $place['url'],
        ];
    }

    /**
 * One card of "Today's focus". A card with `action` = 'bulk-analyze' is a
 * button that runs the site-wide analysis right here, with its progress bar
 * and status inside the card; any other card is a link to `url`. `cta`, `url`
 * and `metric` are optional (the "No urgent fixes" card has none), and `more`
 * adds a small secondary link, `others` ({label, url|null}) names the other post types a "missing" card counted, with a
 * link where there is a list to open. `remaining` ({analyzed, total}) turns the run
 * into "the remaining posts only" and gives the script what it needs to speak
 * of the whole site.
 *
 * @param array $a One item from get_action_items.
 */
    public function render_action_card($a) {
        $tone_bg = [
            'primary' => ['bg' => '#FFF7ED', 'border' => '#FED7AA', 'icon' => '#C2410C'],
            'danger'  => ['bg' => '#FEF2F2', 'border' => '#FCA5A5', 'icon' => '#B91C1C'],
            'warn'    => ['bg' => '#FFFBEB', 'border' => '#FCD34D', 'icon' => '#B45309'],
            'info'    => ['bg' => '#EFF6FF', 'border' => '#BFDBFE', 'icon' => '#1D4ED8'],
            'ok'      => ['bg' => '#ECFDF5', 'border' => '#6EE7B7', 'icon' => '#047857'],
        ];
        $t = $tone_bg[$a['tone']] ?? $tone_bg['info'];
        ?>
        <div class="sf-action-card" style="background:<?php echo esc_attr($t['bg']); ?>;border:1px solid <?php echo esc_attr($t['border']); ?>;">
            <div class="sf-action-card__head">
                <span class="dashicons dashicons-<?php echo esc_attr($a['icon']); ?>" style="color:<?php echo esc_attr($t['icon']); ?>;"></span>
                <?php if (!empty($a['metric'])): ?>
                <span class="sf-action-card__metric"><?php echo esc_html($a['metric']); ?></span>
                <?php endif; ?>
            </div>
            <h3 class="sf-action-card__title"><?php echo esc_html($a['title']); ?></h3>
            <p class="sf-action-card__desc"><?php echo esc_html($a['desc']); ?></p>
            <?php if (($a['action'] ?? '') === 'bulk-analyze'): ?>
                <?php $remaining = (isset($a['remaining']) && is_array($a['remaining'])) ? $a['remaining'] : null; ?>
                <button type="button" class="button button-primary sf-action-card__cta" data-rankforge-bulk-analyze<?php if ($remaining): ?> data-rankforge-bulk-missing data-rankforge-bulk-done="<?php echo (int) $remaining['analyzed']; ?>" data-rankforge-bulk-total="<?php echo (int) $remaining['total']; ?>"<?php endif; ?>><?php echo esc_html($a['cta']); ?></button>
                <div class="sf-action-card__progress" data-rankforge-bulk-progress hidden>
                    <div class="sf-action-card__bar"><span data-rankforge-bulk-bar></span></div>
                    <p class="sf-action-card__status" data-rankforge-bulk-status role="status" aria-live="polite"></p>
                    <?php /* Filled by admin.js when a retry or the remaining-posts run leaves posts that still fail: how many, and a link to the first. */ ?>
                    <p class="sf-action-card__stuck" data-rankforge-bulk-stuck role="status" aria-live="polite" hidden></p>
                    <?php /* Shown by admin.js when some requests of a run failed; it re-runs only those posts. */ ?>
                    <button type="button" class="button sf-action-card__retry" data-rankforge-bulk-retry hidden><?php echo esc_html__('Try again', 'rank-forge'); ?></button>
                </div>
            <?php elseif (!empty($a['cta']) && !empty($a['url'])): ?>
                <a class="button button-primary sf-action-card__cta" href="<?php echo esc_url($a['url']); ?>"><?php echo esc_html($a['cta']); ?></a>
            <?php endif; ?>
            <?php if (!empty($a['others']) && is_array($a['others'])): ?>
                <p class="sf-action-card__desc"><?php echo esc_html__('Also missing in:', 'rank-forge'); ?><?php foreach (array_values($a['others']) as $i => $other): ?><?php echo $i ? ', ' : ' '; ?><?php if (!empty($other['url'])): ?><a href="<?php echo esc_url($other['url']); ?>"><?php echo esc_html($other['label']); ?></a><?php else: ?><?php echo esc_html($other['label']); ?><?php endif; ?><?php endforeach; ?></p>
            <?php endif; ?>
            <?php if (!empty($a['more']['url']) && !empty($a['more']['label'])): ?>
                <a class="sf-action-card__more" href="<?php echo esc_url($a['more']['url']); ?>"><?php echo esc_html($a['more']['label']); ?></a>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
 * The posts under "Posts needing attention": the lowest scores below 50 (at most 20), one row per post.
 * group by post_id to avoid duplicate rows from multiple analysis runs; unpublished and empty-title rows are
 * skipped. Review-2 N2 (2026-04-28): a missing wp_rankforge_analysis (fresh activation drift, manual install without
 * the hook) is an empty list, not a SQL error in the PHP log. Only the types that have an editor are listed, and a
 * post without an edit link stays in the list with `edit_url` null (it still needs attention; it just cannot be
 * linked or "fixed" from here).
 *
 * @return array<int, array{id:int,title:string,score:int,edit_url:?string}>
 */
    public function get_posts_needing_attention() {
        global $wpdb;
        $table = $wpdb->prefix . 'rankforge_analysis';
        if (!$this->table_exists($table)) return [];
        $types = $this->editable_post_types();
        if (!$types) return [];
        $in = self::placeholders($types);
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; $in is a list of %s placeholders built from the registered post types; admin read
        $rows = $wpdb->get_results($wpdb->prepare("
            SELECT a.post_id, MIN(a.score) AS score, p.post_title
            FROM {$table} a
            INNER JOIN {$wpdb->posts} p ON a.post_id = p.ID
            WHERE a.score < 50
              AND p.post_status = 'publish'
              AND TRIM(COALESCE(p.post_title, '')) <> ''
              AND p.post_type IN ({$in})
            GROUP BY a.post_id, p.post_title
            ORDER BY score ASC
            LIMIT 20
        ", ...$types));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $out = [];
        foreach ((array) $rows as $r) {
            $edit  = get_edit_post_link((int) $r->post_id, 'raw');
            $out[] = [
                'id'       => (int) $r->post_id,
                'title'    => (string) $r->post_title,
                'score'    => (int) $r->score,
                'edit_url' => $edit ? (string) $edit : null,
            ];
        }
        return $out;
    }

    /**
 * The "Posts needing attention" table. A row without an edit link shows the title only: no link, no "Fix".
 *
 * @param array<int, array{id:int,title:string,score:int,edit_url:?string}> $rows From get_posts_needing_attention.
 */
    public function render_attention_list(array $rows) {
        ?>
            <details id="sf-posts-attention" class="sf-dash-details">
                <?php /* translators: %d: number of posts needing attention */ ?>
                <summary><?php printf( esc_html__('Posts needing attention (%d)', 'rank-forge'), count($rows)); ?></summary>
                <table class="widefat striped">
                    <thead><tr><th><?php esc_html_e('Post', 'rank-forge'); ?></th><th style="width:80px;text-align:right;"><?php esc_html_e('Score', 'rank-forge'); ?></th><th style="width:80px;"></th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <?php if (!empty($r['edit_url'])): ?>
                            <td><a href="<?php echo esc_url($r['edit_url']); ?>"><?php echo esc_html($r['title']); ?></a></td>
                            <?php else: ?>
                            <td><?php echo esc_html($r['title']); ?></td>
                            <?php endif; ?>
                            <td style="text-align:right;"><strong style="color:#DC2626;"><?php echo (int) $r['score']; ?></strong></td>
                            <td><?php if (!empty($r['edit_url'])): ?><a href="<?php echo esc_url($r['edit_url']); ?>" class="button button-small"><?php esc_html_e('Fix', 'rank-forge'); ?></a><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
        <?php
    }

    public function render() {
        $stats        = $this->get_stats();
        $action_items = $this->get_action_items($stats);
        $score_color  = $stats['avg_score'] >= 80 ? '#059669' : ($stats['avg_score'] >= 50 ? '#D97706' : '#DC2626');
        // "No urgent fixes" is good news, not a task: it must not count as an action.
        $action_count = count(array_filter($action_items, function ($a) { return ($a['tone'] ?? '') !== 'ok'; }));
        ?>
        <div class="wrap sf-admin">
            <?php RANKFORGE_Admin_Tabs::render('rankforge'); ?>
            <h1><?php esc_html_e('Rank Forge — Dashboard', 'rank-forge'); ?><?php Forge_Docs_Link::render('rankforge', 'understanding-your-seo-score', __('Dashboard overview', 'rank-forge'), __('What the numbers mean and which actions to do first.', 'rank-forge')); ?></h1>

            <?php if (!empty($action_items)): ?>
            <section class="sf-dash-today">
                <div class="sf-dash-today__head">
                    <h2 style="margin:0;font-size:18px;font-weight:700;"><?php esc_html_e('Today\'s focus', 'rank-forge'); ?></h2>
                    <?php /* translators: %d: number of action items */ ?>
                    <span style="color:#64748b;font-size:14px;"><?php printf( esc_html( _n('%d action', '%d actions', $action_count, 'rank-forge') ), (int) $action_count); ?></span>
                </div>
                <div class="sf-dash-today__grid">
                    <?php foreach (array_slice($action_items, 0, 5) as $a) { $this->render_action_card($a); } ?>
                </div>
            </section>
            <?php endif; ?>

            <?php if ($stats['total_analyzed'] > 0): ?>
            <details class="sf-dash-details" open>
                <summary><?php esc_html_e('At a glance', 'rank-forge'); ?></summary>
                <div class="sf-dash-stats">
                    <div class="sf-stat-mini">
                        <div class="sf-stat-mini__val" style="color:<?php echo esc_attr($score_color); ?>;"><?php echo (int) $stats['avg_score']; ?></div>
                        <div class="sf-stat-mini__label"><?php esc_html_e('Avg score', 'rank-forge'); ?></div>
                    </div>
                    <div class="sf-stat-mini"><div class="sf-stat-mini__val"><?php echo (int) $stats['total_analyzed']; ?></div><div class="sf-stat-mini__label"><?php esc_html_e('Analyzed', 'rank-forge'); ?></div></div>
                    <div class="sf-stat-mini"><div class="sf-stat-mini__val" style="color:#059669;"><?php echo (int) $stats['good']; ?></div><div class="sf-stat-mini__label"><?php esc_html_e('Good (80+)', 'rank-forge'); ?></div></div>
                    <div class="sf-stat-mini"><div class="sf-stat-mini__val" style="color:#D97706;"><?php echo (int) $stats['medium']; ?></div><div class="sf-stat-mini__label"><?php esc_html_e('Needs work', 'rank-forge'); ?></div></div>
                    <div class="sf-stat-mini"><div class="sf-stat-mini__val" style="color:#DC2626;"><?php echo (int) $stats['bad']; ?></div><div class="sf-stat-mini__label"><?php esc_html_e('Poor (<50)', 'rank-forge'); ?></div></div>
                    <div class="sf-stat-mini"><div class="sf-stat-mini__val" style="color:#64748B;"><?php echo (int) $stats['no_meta_description']; ?></div><div class="sf-stat-mini__label"><?php esc_html_e('Missing meta', 'rank-forge'); ?></div></div>
                </div>
            </details>
            <?php endif; ?>

            <?php if (!empty($stats['top_issues'])): ?>
            <details class="sf-dash-details">
                <summary><?php esc_html_e('Most common issues', 'rank-forge'); ?></summary>
                <table class="widefat striped" style="max-width:680px;">
                    <thead><tr><th><?php esc_html_e('Issue', 'rank-forge'); ?></th><th style="width:80px;text-align:right;"><?php esc_html_e('Count', 'rank-forge'); ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($stats['top_issues'] as $msg => $cnt): ?>
                        <tr><td><?php echo esc_html($msg); ?></td><td style="text-align:right;"><strong><?php echo (int) $cnt; ?></strong></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
            <?php endif; ?>

            <?php
            // / Review-2 N2: one row per post, unpublished and empty-title rows skipped, a missing analysis table is
            // not a SQL error; see get_posts_needing_attention.
            $low = $this->get_posts_needing_attention();
            if ($low) { $this->render_attention_list($low); }
            ?>

            <?php RANKFORGE_Inline_Assets::style('rankforge-dashboard-style-1',
                <<<'CSS'
                .sf-dash-today { margin: 20px 0 28px; }
                .sf-dash-today__head { display:flex; align-items:baseline; justify-content:space-between; margin-bottom: 12px; }
                .sf-dash-today__grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(270px,1fr)); gap:14px; }
                .sf-action-card { border-radius: 12px; padding: 16px 18px; display:flex; flex-direction:column; gap:8px; }
                .sf-action-card__head { display:flex; align-items:center; justify-content:space-between; }
                .sf-action-card__head .dashicons { font-size: 22px; width:22px; height:22px; }
                .sf-action-card__metric { font-size: 14px; font-weight: 600; color: #1f2937; background:rgba(255,255,255,0.65); padding:2px 8px; border-radius:999px; }
                .sf-action-card__title { margin: 2px 0 0; font-size: 15px; font-weight: 700; color: #0f172a; line-height:1.35; }
                .sf-action-card__desc  { margin: 0; font-size: 14px; line-height: 1.5; color: #475569; }
                .sf-action-card__cta   { align-self: flex-start; margin-top: 4px; }
                .sf-action-card__more  { align-self: flex-start; font-size: 14px; }
                .sf-action-card__progress { margin-top: 4px; }
                .sf-action-card__bar { height: 6px; max-width: 400px; background: rgba(15,23,42,0.12); border-radius: 3px; overflow: hidden; }
                .sf-action-card__bar > span { display:block; height:100%; width:0; background:#C2410C; border-radius:3px; transition: width .3s; }
                .sf-action-card__status { margin: 6px 0 0; font-size: 14px; color: #475569; }
                .sf-action-card__retry { margin-top: 8px; }
                .sf-action-card .sf-action-card__retry[hidden], .sf-action-card .sf-action-card__stuck[hidden] { display: none !important; }
                .sf-action-card__stuck { margin: 6px 0 0; font-size: 14px; color: #92400e; }
                .sf-dash-details { margin: 18px 0; border:1px solid #e5e7eb; border-radius: 10px; background:#fff; }
                .sf-dash-details > summary { list-style:none; cursor:pointer; padding: 12px 18px; font-weight: 600; font-size: 14px; color:#111827; display:flex; align-items:center; gap:8px; }
                .sf-dash-details > summary::-webkit-details-marker { display:none; }
                .sf-dash-details > summary::before { content:'▸'; color:#94a3b8; font-size:14px; transition: transform .15s ease; display:inline-block; }
                .sf-dash-details[open] > summary::before { transform: rotate(90deg); }
                .sf-dash-details > summary + * { padding: 4px 18px 18px; }
                .sf-dash-details table.widefat { margin: 0; }
                .sf-dash-stats { display:grid; grid-template-columns:repeat(auto-fill,minmax(130px,1fr)); gap:10px; }
                .sf-stat-mini { text-align:center; padding: 10px 12px; border:1px solid #e5e7eb; border-radius: 8px; background: #fafbfc; }
                .sf-stat-mini__val { font-size: 24px; font-weight: 800; line-height: 1.1; }
                .sf-stat-mini__label { font-size: 14px; color: #64748b; margin-top: 4px; text-transform: uppercase; letter-spacing: .04em; }
CSS
            ); ?>
        </div>
        <?php
    }
}
