<?php
if (!defined('ABSPATH')) exit;

/**
 * The posts list behind the Dashboard's "missing" cards.
 *
 * "Add missing meta descriptions" and "Set focus keywords" count the published posts of every type the analyzer works on that
 * have no value under a meta key. Their button opens `edit.php?post_type=<type>&rankforge_missing=<what>`, and this class makes
 * that list hold exactly the posts that were counted, no more and no fewer:
 *
 * - missing_tail is the one definition of "missing" (published, one of these types, no row under the key or an empty one).
 * The counters, the per-type counts of the cards and the clause the list adds are all that text, so the number on the
 * overview and the rows of the list cannot drift apart;
 * - the list is the main query of the posts screen, narrowed to published posts, with that clause added; the line above the
 * list says what it shows and offers the whole list back (without it a short list looks like a site with few posts).
 *
 * The argument is a read-only narrowing of a list the person may already open, taken from a fixed list of values, so it needs
 * no nonce.
 */
class RANKFORGE_List_Filter {

    /** The query argument of edit.php that asks for the narrowed list. */
    const PARAM = 'rankforge_missing';

    /** What the argument may ask for => the meta key whose absence (no row, or an empty value) it means. */
    const CRITERIA = [
        'meta_description' => '_rankforge_meta_description',
        'focus_keyword'    => '_rankforge_focus_keyword',
    ];

    /** @var object|null The main query this request narrowed. */
    private $query = null;

    /** @var array{type:string,criterion:string}|null What was narrowed; null when the request is an ordinary list. */
    private $applied = null;

    public function register() {
        add_action('pre_get_posts', [$this, 'filter_main_query']);
        add_action('admin_notices', [$this, 'render_notice']);
        add_action('restrict_manage_posts', [$this, 'render_form_field'], 10, 2);
    }

    /** @return string the post types the analyzer works on (the list every "Analyzed" and "missing" number counts over) */
    private static function analyzable_types() {
        if (!class_exists('RANKFORGE_Analyzer')) {
            require_once __DIR__ . '/class-analyzer.php';
        }
        return RANKFORGE_Analyzer::analyzable_post_types();
    }

    /**
 * The one definition of "missing": a published post of one of these types with no row under the meta key, or an empty one.
 * Returns the tail of a query, prepared: `FROM … WHERE …`, over the posts table as `p` and the meta table as `pm`. The
 * counters put `SELECT COUNT(DISTINCT p.ID)` in front of it, the per-type counts `SELECT p.post_type, COUNT(DISTINCT p.ID)`
 * and `GROUP BY`, the posts list `wp_posts.ID IN (SELECT p.ID …)`.
 *
 * @param string $meta_key
 * @param string $types Not empty (an empty IN list is not SQL).
 * @return string
 */
    public static function missing_tail($meta_key, array $types) {
        global $wpdb;
        $in = implode(', ', array_fill(0, count($types), '%s'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- core tables from $wpdb; $in is a list of %s placeholders built from the registered post types, the meta key and the types are passed as values
        return $wpdb->prepare(
            "FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s
            WHERE p.post_status = 'publish' AND p.post_type IN ({$in})
            AND (pm.meta_value IS NULL OR pm.meta_value = '')",
            ...array_merge([$meta_key], $types)
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
 * How many of those posts each type has, the biggest type first; a tie keeps the order of $types (posts, pages, then the
 * custom types as registered). Types with none are left out. Empty when the database did not answer.
 *
 * @param string $meta_key
 * @param string $types
 * @return array<string,int>
 */
    public static function count_by_type($meta_key, array $types) {
        global $wpdb;
        if (!$types) return [];
        $tail = self::missing_tail($meta_key, $types);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $tail is prepared above; admin read
        $rows   = $wpdb->get_results("SELECT p.post_type AS post_type, COUNT(DISTINCT p.ID) AS n {$tail} GROUP BY p.post_type");
        $counts = [];
        foreach ((array) $rows as $row) {
            if (!is_object($row) || !isset($row->post_type, $row->n)) continue;
            $n = (int) $row->n;
            if ($n > 0) $counts[(string) $row->post_type] = $n;
        }
        $order = array_flip(array_values($types));
        uksort($counts, function ($a, $b) use ($counts, $order) {
            if ($counts[$a] !== $counts[$b]) return $counts[$b] <=> $counts[$a];
            return ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX);
        });
        return $counts;
    }

    /**
 * The address of the list of one type, narrowed to what a card counted.
 *
 * @param string $type A post type.
 * @param string $criterion A key of CRITERIA.
 * @return string
 */
    public static function url($type, $criterion) {
        return admin_url('edit.php?post_type=' . rawurlencode($type) . '&' . self::PARAM . '=' . rawurlencode($criterion));
    }

    /** @return string a key of CRITERIA, or '' when the request does not ask for a narrowed list (or asks for something else) */
    private static function requested() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a read-only narrowing of a list the person may already open; the value is compared with a fixed list and nothing else is done with it
        if (!isset($_GET[self::PARAM])) return '';
        $raw = wp_unslash($_GET[self::PARAM]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        return (is_string($raw) && isset(self::CRITERIA[$raw])) ? $raw : '';
    }

    /**
 * pre_get_posts: narrow the main query of the posts screen. Only the admin's posts list, only a type the analyzer works on,
 * only for a person who may edit that type, only for a value from the list; anything else is the ordinary list.
 *
 * @param object $query A WP_Query.
 */
    public function filter_main_query($query) {
        global $pagenow;
        if (!is_admin() || $pagenow !== 'edit.php' || !is_object($query) || !$query->is_main_query()) return;
        $criterion = self::requested();
        if ($criterion === '') return;
        $type = $query->get('post_type');
        if (!is_string($type) || !in_array($type, self::analyzable_types(), true)) return;
        $object = get_post_type_object($type);
        $cap    = ($object && isset($object->cap->edit_posts)) ? $object->cap->edit_posts : 'edit_posts';
        if (!current_user_can($cap)) return;

        // The counters count published posts, so the list shows those (the "All" view would add drafts and pending posts).
        $query->set('post_status', 'publish');
        $this->query   = $query;
        $this->applied = ['type' => $type, 'criterion' => $criterion];
        add_filter('posts_where', [$this, 'where_missing'], 10, 2);
    }

    /**
 * posts_where: add the counters' condition to the query that was narrowed, once. The type and the status the list was
 * already restricted to stay in the query; the clause says which of those posts lack the value.
 *
 * @param string $where
 * @param object|null $query The WP_Query being built.
 * @return string
 */
    public function where_missing($where, $query = null) {
        global $wpdb;
        if ($this->applied === null || $query !== $this->query) return $where;
        remove_filter('posts_where', [$this, 'where_missing'], 10);
        $tail = self::missing_tail(self::CRITERIA[$this->applied['criterion']], self::analyzable_types());
        return $where . " AND {$wpdb->posts}.ID IN (SELECT p.ID {$tail})";
    }

    /**
 * restrict_manage_posts: keep the narrowing when the list is searched or filtered. The paging and the sorting links of the
 * table start from the current address and keep the argument; the form above the table (the search box, the months
 * dropdown, the "Filter" button, method GET) is built from its own fields and would send the request back without it, so
 * one search would bring back the whole list. The hook fires inside that form, for the top of the table; the field goes
 * only into the form of the list that was narrowed, and its value is the key of CRITERIA the narrowing was made with,
 * never the raw request.
 *
 * @param string $post_type The type the list table shows.
 * @param string $which 'top' (the posts list asks once, for the top; the media list asks with 'bar').
 */
    public function render_form_field($post_type = '', $which = 'top') {
        if ($this->applied === null || $which !== 'top' || $post_type !== $this->applied['type']) return;
        $criterion = $this->applied['criterion'];
        if (!isset(self::CRITERIA[$criterion])) return;
        echo '<input type="hidden" name="' . esc_attr(self::PARAM) . '" value="' . esc_attr($criterion) . '" />';
    }

    /** admin_notices: the line above a narrowed list. */
    public function render_notice() {
        if ($this->applied === null) return;
        $text = $this->applied['criterion'] === 'focus_keyword'
            ? __('Showing only published items without a focus keyword.', 'rank-forge')
            : __('Showing only published items without a meta description.', 'rank-forge');
        $all  = admin_url('edit.php?post_type=' . rawurlencode($this->applied['type']));
        ?>
        <div class="notice notice-info inline rankforge-list-filter-notice"><p><?php echo esc_html($text); ?> <a href="<?php echo esc_url($all); ?>"><?php echo esc_html__('Show all', 'rank-forge'); ?></a></p></div>
        <?php
    }
}
