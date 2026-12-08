<?php
/**
 * Tam Rank — Auto-redirect on delete
 *
 * Asks the admin what should happen to the URL of a post/page that is trashed
 * or permanently deleted: forward it to a real successor, or mark it as gone
 * (410). The homepage is never offered as a target: Google treats a redirect
 * to an unrelated page, the homepage above all, as a soft 404. Supports:
 *  - Individual notices for small (≤ BULK_THRESHOLD) delete actions
 *  - Bulk notice for large (> BULK_THRESHOLD) delete actions, with a per-URL
 *    plan (successor where one exists, 410 for the rest)
 *  - Cumulative cap (> CUMULATIVE_CAP pending items → auto-promote to bulk)
 *  - Chain-repair (incoming redirects to trashed URL are re-targeted)
 *
 * Successors come from the 404 suggestion engine
 * (TamRank_Redirect_Suggestions::find_replacement), looked up when the notice
 * renders, not when the post is trashed. See resolve_replacements().
 *
 * Storage: user-scoped transient `tamrank_pending_redirects_{user_id}`, 24h TTL.
 * See Obsidian plan: Plugin/Features/Auto-redirect bij delete.md (PLAN v3).
 *
 * @package TamRank
 */

if (! defined('ABSPATH')) {
    exit;
}

class TamRank_Auto_Redirect_On_Delete
{
    const TRANSIENT_PREFIX = 'tamrank_pending_redirects_';
    const BULK_THRESHOLD   = 10;
    const CUMULATIVE_CAP   = 25;
    const TRANSIENT_TTL    = HOUR_IN_SECONDS;
    const NONCE_ACTION     = 'tamrank_auto_redirect_on_delete';

    /**
     * Post meta on a trashed post: the rules the delete prompt created for it.
     * See remember_prompt_redirect() and release_on_republish().
     */
    const PROMPT_RULES_META = '_tamrank_delete_prompt_rules';

    /** Post meta, one row per remembered rule id: finds the record from a rule. */
    const PROMPT_RULE_ID_META = '_tamrank_delete_prompt_rule_id';

    /** @var array Post ids whose release waits for shutdown (an ancestor was still in the trash). */
    private static $deferred_release = array();

    /**
     * Largest bulk for which a successor is looked up per URL. Each lookup is
     * one query plus scoring, and it runs while an admin page renders; above
     * this the bulk notice offers "all 410" or "all to one URL" instead.
     */
    const MATCH_LOOKUP_CAP = 50;

    /** @var array In-request capture buffer, flushed on shutdown */
    private static $captures_this_request = array();

    public function __construct()
    {
        // Toggle-gate (decision #27): early-return prevents hook binding when
        // feature is off. Toggle changes require a page refresh to take effect.
        // Note: tamrank_can_use() lives in \TamRank\ namespace; from global scope
        // we use the global helper tam_rank_can_use_feature() from license-helpers.
        if (! function_exists('tam_rank_can_use_feature') || ! tam_rank_can_use_feature('auto_redirect_on_delete')) {
            return;
        }

        // User opt-out via Settings → Features toggle (default on).
        $general = tam_rank_cached_option('tam_rank_general_settings', array());
        $enabled = isset($general['enable_auto_redirect_on_delete']) ? (int) $general['enable_auto_redirect_on_delete'] : 1;
        if (! $enabled) {
            return;
        }

        add_action('wp_trash_post',      array($this, 'capture_on_trash'));
        add_action('before_delete_post', array($this, 'capture_on_delete'));
        add_action('untrashed_post',     array($this, 'cancel_on_untrash'));
        add_action('transition_post_status', array($this, 'release_on_republish'), 10, 3);
        // A rule someone touched by hand is never removed, even when its values
        // end up as they were (edited and changed back, switched off and on).
        add_action('tamrank_redirect_saved', array($this, 'mark_rule_touched'));
        add_action('wp_ajax_tam_rank_toggle_redirect', array($this, 'observe_rule_toggle'), 1);
        add_action('shutdown',          array($this, 'flush_captures'));
        add_action('admin_notices',      array($this, 'render_notice'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));

        add_action('wp_ajax_tamrank_create_delete_redirect',       array($this, 'ajax_create_redirect'));
        add_action('wp_ajax_tamrank_create_bulk_delete_redirects', array($this, 'ajax_create_bulk_redirects'));
        add_action('wp_ajax_tamrank_dismiss_delete_redirect',      array($this, 'ajax_dismiss'));
    }

    /* ---------------------------------------------------------------------
     * Capture phase (hooks → static buffer)
     * --------------------------------------------------------------------- */

    public function capture_on_trash($post_id)
    {
        $this->buffer((int) $post_id, 'trash');
    }

    public function capture_on_delete($post_id)
    {
        $this->buffer((int) $post_id, 'delete');
    }

    /**
     * Cancel a pending prompt when a post is restored from trash.
     * The URL is live again, so no redirect is needed.
     */
    public function cancel_on_untrash($post_id)
    {
        $post_id = (int) $post_id;
        if (! $post_id) {
            return;
        }

        // Also drop from in-request buffer if a trash + untrash race somehow lands here.
        if (isset(self::$captures_this_request[$post_id])) {
            unset(self::$captures_this_request[$post_id]);
        }

        $user_id = get_current_user_id();
        if (! $user_id) {
            return;
        }

        $key = self::TRANSIENT_PREFIX . $user_id;
        $pending = get_transient($key);
        if (! is_array($pending) || empty($pending['items'][$post_id])) {
            return;
        }

        unset($pending['items'][$post_id]);
        set_transient($key, $pending, self::TRANSIENT_TTL);
    }

    /* ---------------------------------------------------------------------
     * Restore: the prompt's own rule goes when the page is public again
     * --------------------------------------------------------------------- */

    /**
     * Remember a rule the delete prompt just created for a trashed post.
     *
     * The link between rule and page is post meta on the trashed post itself:
     * the rule's id plus a fingerprint of every column a person can change
     * (source, target, status code, match type, on/off) and its created_at.
     * release_on_republish() only removes the rule while all of those are still
     * exactly as stored, so a rule someone edited, switched off, or deleted and
     * typed again (a new row, even if MySQL reused the id) is never touched.
     * A permanent delete leaves nothing to restore, so nothing is stored then.
     *
     * @param int   $post_id     The trashed post the prompt was for.
     * @param int   $redirect_id Row id create_redirect() returned.
     * @param array $incoming    Incoming rules this answer re-targeted:
     *                           id => array('from' => old target, 'to' => new target).
     */
    private function remember_prompt_redirect($post_id, $redirect_id, array $incoming = array())
    {
        global $wpdb;
        $post_id     = (int) $post_id;
        $redirect_id = (int) $redirect_id;
        if ($post_id <= 0 || $redirect_id <= 0 || get_post_status($post_id) !== 'trash') {
            return;
        }
        $table = $wpdb->prefix . 'tam_rank_redirects';
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier is interpolated; the id binds via $wpdb->prepare(); direct read on custom plugin table tam_rank_redirects (no caching applicable).
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, source_url, target_url, redirect_type, match_type, active, auto_generated, created_at FROM {$table} WHERE id = %d",
            $redirect_id
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if (! is_array($row) || empty($row['auto_generated'])) {
            return;
        }

        // Each incoming rule gets the same kind of fingerprint as the prompt's
        // own rule (as it is now, after the re-target), and its id goes into
        // the lookup index, so an edit or a switch by hand is seen and Undo
        // leaves that rule alone (Greptile #49 P1).
        if ($incoming) {
            $in_ids = array_map('intval', array_keys($incoming));
            // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier and a runtime-built %d placeholder list are interpolated; the ids bind via $wpdb->prepare(); direct read on custom plugin table tam_rank_redirects (no caching applicable).
            $in_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, source_url, target_url, redirect_type, match_type, active FROM {$table} WHERE id IN (" . implode(',', array_fill(0, count($in_ids), '%d')) . ')',
                $in_ids
            ), ARRAY_A);
            // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $by_id = array();
            foreach ((array) $in_rows as $in_row) {
                $by_id[(int) $in_row['id']] = $in_row;
            }
            foreach ($incoming as $in_id => $change) {
                $in_row = isset($by_id[(int) $in_id]) ? $by_id[(int) $in_id] : null;
                if (! $in_row || ! is_array($change) || ! isset($change['from'], $change['to']) || (string) $in_row['target_url'] !== (string) $change['to']) {
                    // Gone, or changed in between: nothing of ours to put back.
                    unset($incoming[$in_id]);
                    continue;
                }
                $incoming[$in_id] = array(
                    'from'          => (string) $change['from'],
                    'to'            => (string) $change['to'],
                    'source_url'    => (string) $in_row['source_url'],
                    'redirect_type' => (string) $in_row['redirect_type'],
                    'match_type'    => (string) $in_row['match_type'],
                    'active'        => (int) $in_row['active'],
                );
            }
        }

        $records   = get_post_meta($post_id, self::PROMPT_RULES_META, true);
        $records   = is_array($records) ? $records : array();
        $records[] = array(
            'rule'     => $row,
            'incoming' => $incoming,
        );
        update_post_meta($post_id, self::PROMPT_RULES_META, $records);
        $indexed = array_map('intval', (array) get_post_meta($post_id, self::PROMPT_RULE_ID_META, false));
        foreach (array_merge(array($redirect_id), array_map('intval', array_keys($incoming))) as $index_id) {
            if (! in_array($index_id, $indexed, true)) {
                add_post_meta($post_id, self::PROMPT_RULE_ID_META, $index_id);
                $indexed[] = $index_id;
            }
        }
    }

    /**
     * Posts that hold a prompt record mentioning this rule, as their own rule
     * or as an incoming rule they re-targeted. Straight from postmeta: every
     * post type and status (the trash is the usual case here), and no query
     * filters such as a language filter.
     *
     * @param int $redirect_id Rule id.
     * @return int[]
     */
    private function posts_with_prompt_rule($redirect_id)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- runs only when a redirect rule is saved or re-targeted by the prompt; looks up the post that holds a private delete-prompt record.
        $posts = (array) $wpdb->get_col($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
            self::PROMPT_RULE_ID_META,
            (string) (int) $redirect_id
        ));
        return array_values(array_unique(array_map('intval', $posts)));
    }

    /**
     * An automatic target change (the chain repair of a later prompt, or an
     * Undo putting that back) on a rule that is another trashed page's own
     * prompt rule: that page's fingerprint follows, so its own Undo still
     * sees the rule as untouched and removes it (Greptile #49 P2: trash A and
     * send it to B, trash B and send it to C, then Undo in either order).
     * Only a record that still holds the old target follows; a record of a
     * rule someone touched stays as it is.
     *
     * The same goes for a rule an older prompt re-targeted as an incoming
     * rule (a hand-made /old/ -> A: trash A to B, trash B to C). Only records
     * older than the prompt that changes the rule follow there: the chain
     * repair of B moves A's saved change on to C, B's Undo moves it back to
     * B, but A's Undo (the rule goes back to A) leaves B's change as it is,
     * so B's Undo later finds the rule elsewhere and leaves it at A
     * (Greptile #44 P1). Prompt rules are new rows, so a higher id is a
     * younger prompt.
     *
     * @param int    $redirect_id Rule id.
     * @param string $from        Target before the automatic change.
     * @param string $to          Target after it.
     * @param int    $by_rule_id  Own rule id of the prompt behind the change
     *                            (its chain repair or its Undo).
     */
    private function follow_prompt_rule_target($redirect_id, $from, $to, $by_rule_id = 0)
    {
        $redirect_id = (int) $redirect_id;
        $by_rule_id  = (int) $by_rule_id;
        if ($redirect_id <= 0) {
            return;
        }
        foreach ($this->posts_with_prompt_rule($redirect_id) as $post_id) {
            $records = get_post_meta($post_id, self::PROMPT_RULES_META, true);
            if (! is_array($records)) {
                continue;
            }
            $changed = false;
            foreach ($records as $i => $record) {
                if (is_array($record) && empty($record['touched']) && isset($record['rule']['id'], $record['rule']['target_url'])
                    && (int) $record['rule']['id'] === $redirect_id && (string) $record['rule']['target_url'] === (string) $from) {
                    $records[$i]['rule']['target_url'] = (string) $to;
                    $changed = true;
                }
                if ($by_rule_id > 0 && is_array($record) && isset($record['rule']['id']) && (int) $record['rule']['id'] < $by_rule_id
                    && isset($record['incoming'][$redirect_id]) && is_array($record['incoming'][$redirect_id])
                    && isset($record['incoming'][$redirect_id]['to']) && empty($record['incoming'][$redirect_id]['touched'])
                    && (string) $record['incoming'][$redirect_id]['to'] === (string) $from) {
                    $records[$i]['incoming'][$redirect_id]['to'] = (string) $to;
                    $changed = true;
                }
            }
            if ($changed) {
                update_post_meta($post_id, self::PROMPT_RULES_META, $records);
            }
        }
    }

    /**
     * A rule was saved through update_redirect() (any caller: the redirect
     * list, an add-on, a rollback): its record no longer belongs to the prompt.
     * create_redirect() fires the same action, before any record exists.
     *
     * @param int $redirect_id Rule id.
     */
    public function mark_rule_touched($redirect_id)
    {
        $redirect_id = (int) $redirect_id;
        if ($redirect_id <= 0) {
            return;
        }
        foreach ($this->posts_with_prompt_rule($redirect_id) as $post_id) {
            $records = get_post_meta($post_id, self::PROMPT_RULES_META, true);
            if (! is_array($records)) {
                continue;
            }
            foreach ($records as $i => $record) {
                if (is_array($record) && isset($record['rule']['id']) && (int) $record['rule']['id'] === $redirect_id) {
                    $records[$i]['touched'] = true;
                }
                // An incoming rule the prompt re-targeted: Undo leaves it alone.
                if (is_array($record) && isset($record['incoming'][$redirect_id]) && is_array($record['incoming'][$redirect_id])) {
                    $records[$i]['incoming'][$redirect_id]['touched'] = true;
                }
            }
            update_post_meta($post_id, self::PROMPT_RULES_META, $records);
        }
    }

    /**
     * The redirect list's on/off switch writes only the active column and
     * fires no action, so the request is observed before its handler runs.
     * Only marks a record as touched (never removes anything), and only for a
     * request that passes the same nonce and capability check as the handler.
     */
    public function observe_rule_toggle()
    {
        if (! check_ajax_referer('tam_rank_nonce', 'nonce', false) || ! current_user_can('manage_options')) {
            return;
        }
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id > 0) {
            $this->mark_rule_touched($id);
        }
    }

    /**
     * Remove the prompt's rule once its page is public again at the same URL.
     *
     * "Undo" after trashing puts the old status back (publish), "Restore" makes
     * the page a draft. A draft still lets the rule fire, which is what a
     * visitor needs, so nothing happens until the page is public again. Then
     * the rule only yields to the live page (should_yield_to_live_content() in
     * the redirect manager) and stays behind as clutter, and would fire again
     * the day the page goes private or back to draft.
     *
     * The rule goes only when the page's address is the rule's source again
     * (a page restored under another slug leaves its old URL to the rule) and
     * the row is still exactly as the prompt created it. Incoming rules that
     * the prompt re-targeted get their old target back, each only while it
     * still points where the prompt sent it. The record is dropped either way:
     * the page is live, the decision is made.
     *
     * @param string  $new_status New post status.
     * @param string  $old_status Old post status.
     * @param WP_Post $post       Post.
     */
    public function release_on_republish($new_status, $old_status, $post)
    {
        if ($new_status === $old_status || ! $post instanceof WP_Post) {
            return;
        }
        $status = get_post_status_object($new_status);
        if (! $status || empty($status->public)) {
            return;
        }
        if ('' === get_post_meta($post->ID, self::PROMPT_RULES_META, true)) {
            return;
        }
        // A child page under a parent that is still in the trash lives at
        // /parent__trashed/child/ for now. In a bulk Undo the parent usually
        // comes back later in the same request, so decide at shutdown.
        if ($this->has_trashed_ancestor($post)) {
            if (empty(self::$deferred_release)) {
                add_action('shutdown', array($this, 'release_deferred'), 5);
            }
            self::$deferred_release[(int) $post->ID] = true;
            return;
        }
        $this->release_records((int) $post->ID);
    }

    /**
     * Shutdown: the deferred pages, now that a bulk Undo is complete. A page
     * whose parent is still in the trash keeps its record: its old address is
     * not live, so the rule there is still needed.
     */
    public function release_deferred()
    {
        $ids = array_keys(self::$deferred_release);
        self::$deferred_release = array();
        foreach ($ids as $post_id) {
            $post = get_post($post_id);
            if (! $post instanceof WP_Post || $this->has_trashed_ancestor($post)) {
                continue;
            }
            $status = get_post_status_object(get_post_status($post));
            if ($status && ! empty($status->public)) {
                $this->release_records((int) $post_id);
            }
        }
    }

    /** Is any ancestor of this post in the trash? */
    private function has_trashed_ancestor($post)
    {
        foreach (get_post_ancestors($post) as $ancestor_id) {
            if (get_post_status($ancestor_id) === 'trash') {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove the prompt rules recorded on a post that is public again.
     *
     * @param int $post_id Post ID.
     */
    private function release_records($post_id)
    {
        $records = get_post_meta($post_id, self::PROMPT_RULES_META, true);
        delete_post_meta($post_id, self::PROMPT_RULES_META);
        delete_post_meta($post_id, self::PROMPT_RULE_ID_META);
        if (! is_array($records) || empty($records)) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'tam_rank_redirects';
        // The address core serves now, not the one the prompt reconstructs.
        $current = self::path_key((string) get_permalink($post_id));
        $removed = false;

        foreach ($records as $record) {
            $rule = (is_array($record) && isset($record['rule']) && is_array($record['rule'])) ? $record['rule'] : null;
            if (! $rule || empty($rule['id']) || ! isset($rule['source_url'], $rule['target_url'], $rule['redirect_type'], $rule['match_type'], $rule['active'], $rule['created_at'])) {
                continue;
            }
            if (! empty($record['touched']) || self::path_key($rule['source_url']) !== $current) {
                continue;
            }

            // One conditional DELETE: the row goes only if nothing about it
            // changed since the prompt created it.
            // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier is interpolated; values bind via $wpdb->prepare(); direct write on custom plugin table tam_rank_redirects (no caching applicable).
            $deleted = $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table} WHERE id = %d AND auto_generated = 1 AND BINARY source_url = %s AND BINARY target_url = %s AND redirect_type = %s AND match_type = %s AND active = %d AND created_at = %s",
                (int) $rule['id'],
                (string) $rule['source_url'],
                (string) $rule['target_url'],
                (string) $rule['redirect_type'],
                (string) $rule['match_type'],
                (int) $rule['active'],
                (string) $rule['created_at']
            ));
            // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
            if ((int) $deleted !== 1) {
                continue;
            }
            $removed = true;

            $incoming = (isset($record['incoming']) && is_array($record['incoming'])) ? $record['incoming'] : array();
            foreach ($incoming as $incoming_id => $change) {
                if (! is_array($change) || ! isset($change['from'], $change['to']) || ! empty($change['touched'])) {
                    continue;
                }
                // Only while the whole row is as the prompt left it: an edit
                // by hand that kept the target (another source or status
                // code, switched off) leaves it alone, as for the own rule.
                if (isset($change['source_url'], $change['redirect_type'], $change['match_type'], $change['active'])) {
                    // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier is interpolated; values bind via $wpdb->prepare(); direct write on custom plugin table tam_rank_redirects (no caching applicable).
                    $put_back = $wpdb->query($wpdb->prepare(
                        "UPDATE {$table} SET target_url = %s WHERE id = %d AND BINARY target_url = %s AND BINARY source_url = %s AND redirect_type = %s AND match_type = %s AND active = %d",
                        (string) $change['from'],
                        (int) $incoming_id,
                        (string) $change['to'],
                        (string) $change['source_url'],
                        (string) $change['redirect_type'],
                        (string) $change['match_type'],
                        (int) $change['active']
                    ));
                    // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
                } else {
                    // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier is interpolated; values bind via $wpdb->prepare(); direct write on custom plugin table tam_rank_redirects (no caching applicable).
                    $put_back = $wpdb->query($wpdb->prepare(
                        "UPDATE {$table} SET target_url = %s WHERE id = %d AND BINARY target_url = %s",
                        (string) $change['from'],
                        (int) $incoming_id,
                        (string) $change['to']
                    ));
                    // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
                }
                if (1 === (int) $put_back) {
                    $this->follow_prompt_rule_target((int) $incoming_id, (string) $change['to'], (string) $change['from'], (int) $rule['id']);
                }
            }
        }

        if ($removed && class_exists('TamRank_Redirect_Manager')) {
            TamRank_Redirect_Manager::flush_regex_cache();
        }
    }

    /**
     * Incoming rules that retarget_incoming_redirects() is about to change.
     *
     * @param string[] $old_forms URL forms of the removed post.
     * @return array id => current target
     */
    private function incoming_targets($old_forms)
    {
        global $wpdb;
        if (empty($old_forms)) {
            return array();
        }
        $table = $wpdb->prefix . 'tam_rank_redirects';
        $placeholders = implode(',', array_fill(0, count($old_forms), '%s'));
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier and a runtime-built %s placeholder list are interpolated; user values bind via $wpdb->prepare(); direct read on custom plugin table tam_rank_redirects (no caching applicable).
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, target_url FROM {$table} WHERE target_url IN ({$placeholders})",
            $old_forms
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $out = array();
        foreach ((array) $rows as $row) {
            $out[(int) $row['id']] = (string) $row['target_url'];
        }
        return $out;
    }

    /**
     * Which of these rules point at exactly this target now.
     *
     * @param int[]  $ids    Rule ids.
     * @param string $target Target URL.
     * @return int[]
     */
    private function ids_at_target(array $ids, $target)
    {
        global $wpdb;
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (empty($ids)) {
            return array();
        }
        $table = $wpdb->prefix . 'tam_rank_redirects';
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier and a runtime-built %d placeholder list are interpolated; values bind via $wpdb->prepare(); direct read on custom plugin table tam_rank_redirects (no caching applicable).
        $found = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$table} WHERE BINARY target_url = %s AND id IN (" . implode(',', array_fill(0, count($ids), '%d')) . ')',
            array_merge(array((string) $target), $ids)
        ));
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return array_map('intval', (array) $found);
    }

    private function buffer($post_id, $reason)
    {
        if (! $this->is_eligible($post_id)) {
            return;
        }

        self::$captures_this_request[$post_id] = array(
            'post_id'            => $post_id,
            'url'                => $this->get_post_url_before_delete($post_id),
            'relative'           => $this->get_relative_path($post_id),
            'post_title'         => get_the_title($post_id),
            'post_type'          => get_post_type($post_id),
            'suggestions'        => $this->get_target_suggestions($post_id),
            'incoming_redirects' => $this->find_redirects_pointing_to($post_id),
            'reason'             => $reason,
            'timestamp'          => time(),
        );
    }

    /* ---------------------------------------------------------------------
     * Eligibility
     * --------------------------------------------------------------------- */

    private function is_eligible($post_id)
    {
        if (! $post_id) {
            return false;
        }
        $post = get_post($post_id);
        if (! $post) {
            return false;
        }

        // Only publicly viewable post types (posts, pages, CPTs with public=true).
        if (! is_post_type_viewable($post->post_type)) {
            return false;
        }
        // Attachments use a separate URL system; 301 is risky.
        if ($post->post_type === 'attachment') {
            return false;
        }
        // Skip internal placeholder statuses that never had a live URL.
        $skip_statuses = array('auto-draft', 'inherit');
        if (in_array($post->post_status, $skip_statuses, true)) {
            return false;
        }
        // A concept that was never published had no live URL either: no slug
        // yet, so its address was ?page_id=N (1.3.13). In the trash the status
        // and slug from before trashing count (core suffixes the slug there).
        $in_trash = $post->post_status === 'trash';
        $status   = $in_trash ? (string) get_post_meta($post_id, '_wp_trash_meta_status', true) : $post->post_status;
        $slug     = $in_trash ? (string) get_post_meta($post_id, '_wp_desired_post_slug', true) : $post->post_name;
        if (in_array($status, array('draft', 'pending', 'future'), true) && $slug === '') {
            return false;
        }

        // Skip homepage.
        $relative = $this->get_relative_path($post_id);
        if ($relative === '/' || $relative === '') {
            return false;
        }

        // With pretty permalinks nobody knows a ?p=N / ?page_id=N address: a
        // redirect from it catches no visitor. When the published address
        // cannot be rebuilt (a post that was never live), no prompt (1.3.13).
        if (self::is_plain_post_link($relative)) {
            return false;
        }

        // Skip if redirect already exists with this URL as source.
        if ($this->source_redirect_exists($relative)) {
            return false;
        }

        // Capture unconditionally; the redirect itself is created and validated
        // server-side in ajax_create_redirect / ajax_create_bulk_redirects.
        return true;
    }

    /* ---------------------------------------------------------------------
     * URL helpers (4-variant matching — decision #22)
     * --------------------------------------------------------------------- */

    private function get_post_url_before_delete($post_id)
    {
        return $this->get_published_permalink($post_id);
    }

    /**
     * The address a post had while it was live.
     *
     * In the trash core suffixes the slug (<slug>__trashed, the old one kept in
     * _wp_desired_post_slug) and get_permalink() falls back to ?page_id=N, so a
     * permanent delete from the trash used to offer that as the redirect source
     * (1.3.13). For a trashed post the permalink is built from a copy with the
     * status and slug from before trashing. A parent page in the trash counts
     * with its old slug too, also for a child that is still live: nobody knows
     * the /parent__trashed/child/ path.
     *
     * @param int $post_id Post ID.
     * @return string|false
     */
    private function get_published_permalink($post_id)
    {
        $post = get_post($post_id);
        if (! $post) {
            return get_permalink($post_id);
        }

        $copy = clone $post;
        if ($post->post_status === 'trash') {
            $status = (string) get_post_meta($post->ID, '_wp_trash_meta_status', true);
            $copy->post_status = $status !== '' ? $status : 'publish';
            $copy->post_name   = self::untrashed_slug($post);
        }
        // A draft or pending post with a slug was live once (see is_eligible());
        // its address then was the pretty one, not the ?page_id=N core gives a
        // draft. A scheduled post gets a slug without ever being live: it keeps
        // the plain link, and is_plain_post_link() drops the prompt.
        if (in_array($copy->post_status, array('draft', 'pending'), true) && $copy->post_name !== '') {
            $copy->post_status = 'publish';
        }

        $fix_uri = static function ($uri, $page) use ($copy) {
            if (! $page instanceof WP_Post || (int) $page->ID !== (int) $copy->ID) {
                return $uri;
            }
            $uri = $copy->post_name;
            foreach ($page->ancestors as $parent_id) {
                $parent = get_post($parent_id);
                $slug   = $parent ? self::untrashed_slug($parent) : '';
                if ($slug !== '') {
                    $uri = $slug . '/' . $uri;
                }
            }
            return $uri;
        };
        add_filter('get_page_uri', $fix_uri, 10, 2);
        $url = get_permalink($copy);
        remove_filter('get_page_uri', $fix_uri, 10);

        return $url;
    }

    /**
     * A post's slug without the trash suffix core adds.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    private static function untrashed_slug($post)
    {
        if ($post->post_status !== 'trash') {
            return (string) $post->post_name;
        }
        $desired = (string) get_post_meta($post->ID, '_wp_desired_post_slug', true);
        if ($desired !== '') {
            return $desired;
        }
        return (string) preg_replace('/__trashed$/', '', (string) $post->post_name);
    }

    /**
     * Is this a plain post link (?p=N, ?page_id=N) on a site that uses pretty
     * permalinks? Such an address was never the one visitors or search engines
     * used. On a site with plain permalinks it is the real address and stays.
     *
     * @param string $url Relative or absolute URL.
     * @return bool
     */
    private static function is_plain_post_link($url)
    {
        if ((string) get_option('permalink_structure') === '') {
            return false;
        }
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        if ($query === '') {
            return false;
        }
        parse_str($query, $vars);
        return isset($vars['p']) || isset($vars['page_id']) || isset($vars['attachment_id']);
    }

    private function get_relative_path($post_id)
    {
        $absolute = $this->get_published_permalink($post_id);
        if (! $absolute) {
            return '';
        }
        $parsed = wp_parse_url($absolute);
        $path   = isset($parsed['path']) ? $parsed['path'] : '/';
        $query  = ! empty($parsed['query']) ? ('?' . $parsed['query']) : '';
        return $path . $query;
    }

    /**
     * Returns up to 4 url variants for a post: [abs_trail, abs_no, rel_trail, rel_no].
     * De-duplicated via array_unique.
     */
    private function get_url_forms($post_id)
    {
        $absolute = $this->get_published_permalink($post_id);
        if (! $absolute) {
            return array();
        }
        $parsed = wp_parse_url($absolute);
        $path   = isset($parsed['path']) ? $parsed['path'] : '/';
        $query  = ! empty($parsed['query']) ? ('?' . $parsed['query']) : '';

        $abs_base = isset($parsed['scheme']) ? ($parsed['scheme'] . '://' . $parsed['host']) : '';
        if (! empty($parsed['port'])) {
            $abs_base .= ':' . $parsed['port'];
        }

        $forms = array(
            user_trailingslashit($abs_base . $path) . $query,
            untrailingslashit($abs_base . $path) . $query,
            user_trailingslashit($path) . $query,
            untrailingslashit($path) . $query,
        );
        return array_values(array_unique(array_filter($forms)));
    }

    private function find_redirects_pointing_to($post_id)
    {
        global $wpdb;
        $forms = $this->get_url_forms($post_id);
        if (empty($forms)) {
            return array();
        }
        $table = $wpdb->prefix . 'tam_rank_redirects';
        $placeholders = implode(',', array_fill(0, count($forms), '%s'));
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier and a runtime-built %s placeholder list are interpolated; user values bind via $wpdb->prepare(); direct read on custom plugin table tam_rank_redirects (no caching applicable).
        $sql = $wpdb->prepare(
            "SELECT id FROM {$table} WHERE target_url IN ({$placeholders})",
            $forms
        );
        return array_map('intval', (array) $wpdb->get_col($sql));
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    private function retarget_incoming_redirects($old_forms, $new_target)
    {
        global $wpdb;
        if (empty($old_forms)) {
            return 0;
        }
        $table = $wpdb->prefix . 'tam_rank_redirects';
        $placeholders = implode(',', array_fill(0, count($old_forms), '%s'));
        $args = array_merge(array($new_target), $old_forms);
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier and a runtime-built %s placeholder list are interpolated; user values bind via $wpdb->prepare(); direct write on custom plugin table tam_rank_redirects (no caching applicable).
        $sql = $wpdb->prepare(
            "UPDATE {$table} SET target_url = %s WHERE target_url IN ({$placeholders})",
            $args
        );
        $result = $wpdb->query($sql);
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $result === false ? 0 : (int) $result;
    }

    private function source_redirect_exists($relative)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'tam_rank_redirects';
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier is interpolated; user value binds via $wpdb->prepare(); direct read on custom plugin table tam_rank_redirects (no caching applicable).
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE source_url = %s",
            $relative
        ));
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (int) $count > 0;
    }

    /**
     * Check a typed ("Other URL") redirect target before it is stored.
     *
     * The suggested choices come from the stored item and are safe by
     * construction; a typed target only went through esc_url_raw(). Refused:
     * a target on another host (or port), a target that is one of the URLs
     * being redirected (a loop), and a target that is itself the source of an
     * active redirect (a chain that may end in a loop). A relative path and an
     * absolute URL on this site pass.
     *
     * @param string   $target  Typed target, after esc_url_raw().
     * @param string[] $sources Relative source paths this request redirects.
     * @return true|WP_Error
     */
    private function check_custom_target($target, array $sources)
    {
        $target   = trim((string) $target);
        $external = new WP_Error(
            'target_external',
            tamrank__('auto_redirect_target_external', 'The target must be a page on this site.')
        );

        // A backslash or whitespace is read as a slash or dropped by browsers ("/\evil.example").
        if ($target === '' || preg_match('/[\\\\\s]/', $target)) {
            return $external;
        }

        $is_path = substr($target, 0, 1) === '/' && substr($target, 1, 1) !== '/';
        if (! $is_path) {
            $absolute = (substr($target, 0, 2) === '//')
                ? wp_parse_url(home_url('/'), PHP_URL_SCHEME) . ':' . $target
                : $target;
            if (! tam_rank_url_is_own_host($absolute, tam_rank_self_fetch_host())) {
                return $external;
            }
        }

        $key = self::path_key($target);
        foreach ($sources as $source) {
            if ($source !== '' && self::path_key($source) === $key) {
                return new WP_Error(
                    'target_is_source',
                    tamrank__('auto_redirect_target_loop', 'The target is the deleted URL itself, so the redirect would point to itself.')
                );
            }
        }

        $path  = (string) wp_parse_url($target, PHP_URL_PATH);
        $query = (string) wp_parse_url($target, PHP_URL_QUERY);
        $query = $query !== '' ? '?' . $query : '';
        $path  = $path !== '' ? $path : '/';
        $forms = array_values(array_unique(array(
            $path . $query,
            user_trailingslashit($path) . $query,
            untrailingslashit($path) . $query,
            trailingslashit($path) . $query,
        )));
        $forms = array_values(array_filter($forms));

        global $wpdb;
        $table        = $wpdb->prefix . 'tam_rank_redirects';
        $placeholders = implode(',', array_fill(0, count($forms), '%s'));
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier and a runtime-built %s placeholder list are interpolated; user values bind via $wpdb->prepare(); direct read on custom plugin table tam_rank_redirects (no caching applicable).
        $hit = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE active = 1 AND match_type = 'exact' AND source_url IN ({$placeholders}) LIMIT 1",
            $forms
        ));
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // A regex rule redirects too: ^/old/.*$ -> /deleted/ plus a new
        // /deleted/ -> /old/item/ is a loop the exact lookup above never sees.
        global $tam_rank_redirect_manager;
        if (! $hit && isset($tam_rank_redirect_manager) && method_exists($tam_rank_redirect_manager, 'regex_rule_catches')) {
            foreach ($forms as $form) {
                if ($tam_rank_redirect_manager->regex_rule_catches($form)) {
                    $hit = true;
                    break;
                }
            }
        }

        if ($hit) {
            return new WP_Error(
                'target_is_redirected',
                tamrank__('auto_redirect_target_redirected', 'The target already redirects somewhere else. Enter its final destination instead.')
            );
        }

        return true;
    }

    /**
     * Remove every pending item whose old URL is $relative. render_notice()
     * shows one notice per URL, so answering it answers them all.
     *
     * @param array  $pending  Pending transient, changed in place.
     * @param string $relative Relative URL of the item that was answered.
     */
    private function drop_items_for_url(&$pending, $relative)
    {
        if ($relative === '' || empty($pending['items']) || ! is_array($pending['items'])) {
            return;
        }
        $url_key = self::path_key($relative);
        foreach ($pending['items'] as $id => $item) {
            if (self::path_key(isset($item['relative']) ? $item['relative'] : '') === $url_key) {
                unset($pending['items'][$id]);
            }
        }
    }

    /** Path plus query of a URL or path, without a trailing slash, for comparison. */
    private static function path_key($url)
    {
        $path  = (string) wp_parse_url((string) $url, PHP_URL_PATH);
        $query = (string) wp_parse_url((string) $url, PHP_URL_QUERY);
        $path  = untrailingslashit($path);
        return ($path === '' ? '/' : $path) . ($query !== '' ? '?' . $query : '');
    }

    /* ---------------------------------------------------------------------
     * Target suggestions
     * --------------------------------------------------------------------- */

    private function get_target_suggestions($post_id)
    {
        $post = get_post($post_id);
        $suggestions = array();

        // Parent page (hierarchical). Not when the parent IS the homepage: a
        // page nested under the front page would otherwise bring back exactly
        // the homepage redirect this prompt no longer offers.
        if ($post && $post->post_parent && is_post_type_hierarchical($post->post_type)
            && (int) $post->post_parent !== (int) get_option('page_on_front')) {
            $parent = get_post($post->post_parent);
            if ($parent && $parent->post_status === 'publish') {
                $suggestions['parent'] = array(
                    'url'   => get_permalink($parent),
                    'label' => get_the_title($parent),
                );
            }
        }

        // Primary category archive (if the post type has the 'category' taxonomy
        // attached). The default category ("Uncategorized") is skipped: it holds
        // whatever nobody sorted, so its archive is no more a successor than the
        // homepage.
        if ($post && in_array('category', get_object_taxonomies($post->post_type), true)) {
            $default_cat = (int) get_option('default_category');
            foreach (get_the_category($post_id) as $cat) {
                if ((int) $cat->term_id === $default_cat) {
                    continue;
                }
                $suggestions['category'] = array(
                    'url'   => get_category_link($cat->term_id),
                    'label' => $cat->name,
                );
                break;
            }
        }

        // No homepage entry: see the class docblock. A similar page is added at
        // render time (resolve_replacements), and 410 is always on offer.
        return $suggestions;
    }

    /* ---------------------------------------------------------------------
     * Flush (shutdown → transient write)
     * --------------------------------------------------------------------- */

    public function flush_captures()
    {
        if (empty(self::$captures_this_request)) {
            return;
        }
        $user_id = get_current_user_id();
        if (! $user_id) {
            // CLI / cron / unauthenticated → no one to notice
            return;
        }

        $count = count(self::$captures_this_request);
        $key   = self::TRANSIENT_PREFIX . $user_id;
        $pending = get_transient($key);
        if (! is_array($pending)) {
            $pending = array('items' => array(), 'bulk_flag' => false, 'bulk_count' => 0, 'bulk_urls' => array());
        }

        $existing_individual = is_array($pending['items']) ? count($pending['items']) : 0;
        $existing_bulk       = ! empty($pending['bulk_flag']) ? (int) $pending['bulk_count'] : 0;
        $existing_total      = $existing_individual + $existing_bulk;

        // Filter for cumulative cap
        $cap = (int) apply_filters('tamrank_auto_redirect_cumulative_cap', self::CUMULATIVE_CAP);

        $goes_bulk = ($count > self::BULK_THRESHOLD)
                  || (($existing_total + $count) > $cap);

        if ($goes_bulk) {
            $cumulative = $existing_total + $count;
            $merged_urls = array_merge(
                $this->strip_urls_from_items($pending['items']),
                ! empty($pending['bulk_urls']) ? (array) $pending['bulk_urls'] : array(),
                $this->strip_urls_from_captures(self::$captures_this_request)
            );

            $pending['bulk_flag']   = true;
            $pending['bulk_count']  = $cumulative;
            $pending['bulk_reason'] = $this->dominant_reason();
            $pending['bulk_urls']   = $merged_urls;
            $pending['items']       = array(); // clear to avoid duplicate UI
            // The URL list changed, so a plan made for the old list is void.
            unset($pending['bulk_plan']);
        } else {
            // Use union operator to preserve integer post_id keys (array_merge reindexes).
            $pending['items'] = self::$captures_this_request + (is_array($pending['items']) ? $pending['items'] : array());
        }

        set_transient($key, $pending, self::TRANSIENT_TTL);

        // Reset static buffer (shutdown runs once, but be defensive)
        self::$captures_this_request = array();
    }

    private function dominant_reason()
    {
        $counts = array('trash' => 0, 'delete' => 0);
        foreach (self::$captures_this_request as $entry) {
            if (isset($entry['reason']) && isset($counts[$entry['reason']])) {
                $counts[$entry['reason']]++;
            }
        }
        return $counts['delete'] > $counts['trash'] ? 'delete' : 'trash';
    }

    private function strip_urls_from_items($items)
    {
        $out = array();
        if (! is_array($items)) {
            return $out;
        }
        foreach ($items as $item) {
            $out[] = array(
                'id'       => isset($item['post_id']) ? (int) $item['post_id'] : 0,
                'url'      => isset($item['url']) ? (string) $item['url'] : '',
                'relative' => isset($item['relative']) ? (string) $item['relative'] : '',
            );
        }
        return $out;
    }

    private function strip_urls_from_captures($captures)
    {
        return $this->strip_urls_from_items($captures);
    }

    /* ---------------------------------------------------------------------
     * Rendering (admin_notices → HTML branches)
     * --------------------------------------------------------------------- */

    public function render_notice()
    {
        $user_id = get_current_user_id();
        if (! $user_id) {
            return;
        }
        $key = self::TRANSIENT_PREFIX . $user_id;
        $pending = get_transient($key);
        if (! is_array($pending) || (empty($pending['items']) && empty($pending['bulk_flag']))) {
            return;
        }

        if ($this->resolve_replacements($pending)) {
            set_transient($key, $pending, self::TRANSIENT_TTL);
        }

        if (! empty($pending['bulk_flag'])) {
            $this->render_bulk_notice($pending);
        } elseif (! empty($pending['items'])) {
            $cleaned = false;
            $shown   = array();
            foreach ($pending['items'] as $post_id => $item) {
                $pid = (int) $post_id;
                // Skip / clean up stale entries with invalid post_id (pre-fix legacy).
                if ($pid <= 0) {
                    unset($pending['items'][$post_id]);
                    $cleaned = true;
                    continue;
                }
                // Two removed posts can share one old URL (B took the slug A
                // left behind in the trash). One URL, one question: the answer
                // settles every item with that URL (drop_items_for_url()).
                $relative = isset($item['relative']) ? (string) $item['relative'] : '';
                if ($relative !== '') {
                    $url_key = self::path_key($relative);
                    if (isset($shown[$url_key])) {
                        continue;
                    }
                    $shown[$url_key] = true;
                }
                $this->render_individual_notice($pid, $item);
            }
            if ($cleaned) {
                set_transient(self::TRANSIENT_PREFIX . $user_id, $pending, self::TRANSIENT_TTL);
            }
        }
    }

    /**
     * Look up a real successor for every pending URL that has none yet.
     *
     * Runs when the notice renders, not when the post is trashed. By then every
     * post removed in the same action has left 'publish', so one removed post is
     * never offered as the replacement of another (find_matching_content() only
     * reads published posts, and the pending IDs are excluded on top of that).
     * The result is stored in the transient: the engine runs once per URL, and
     * the AJAX handlers act on exactly what the notice showed.
     *
     * A stored match is re-checked on every render. If its page was trashed in
     * the meantime, the item is looked up again.
     *
     * @param array $pending Transient payload, updated in place.
     * @return bool True when $pending changed and must be written back.
     */
    private function resolve_replacements(&$pending)
    {
        global $tam_rank_redirect_suggestions;
        $engine = (isset($tam_rank_redirect_suggestions) && method_exists($tam_rank_redirect_suggestions, 'find_replacement'))
            ? $tam_rank_redirect_suggestions
            : null;

        $exclude = array();
        if (! empty($pending['items']) && is_array($pending['items'])) {
            $exclude = array_map('intval', array_keys($pending['items']));
        }
        if (! empty($pending['bulk_urls'])) {
            foreach ((array) $pending['bulk_urls'] as $entry) {
                if (! empty($entry['id'])) {
                    $exclude[] = (int) $entry['id'];
                }
            }
        }

        $changed = false;

        if (! empty($pending['items']) && is_array($pending['items'])) {
            foreach ($pending['items'] as $post_id => $item) {
                $stale = ! empty($item['match']['post_id'])
                    && get_post_status((int) $item['match']['post_id']) !== 'publish';
                if (! empty($item['match_checked']) && ! $stale) {
                    continue;
                }
                $relative = isset($item['relative']) ? (string) $item['relative'] : '';
                $match    = ($engine && $relative !== '') ? $engine->find_replacement($relative, $exclude) : null;

                $pending['items'][$post_id]['match']         = $match;
                $pending['items'][$post_id]['match_checked'] = true;
                $changed = true;

                if ($match) {
                    $engine->record_decision($match['score'], 'suggested');
                }
            }
        }

        if (! empty($pending['bulk_flag']) && ! isset($pending['bulk_plan'])) {
            $urls = ! empty($pending['bulk_urls']) ? (array) $pending['bulk_urls'] : array();
            $plan = false; // false = too many to look up: the notice offers "all 410" / "all to one URL".
            if ($engine && count($urls) <= self::MATCH_LOOKUP_CAP) {
                $plan = array();
                foreach ($urls as $entry) {
                    $relative = isset($entry['relative']) ? (string) $entry['relative'] : '';
                    if ($relative === '') {
                        continue;
                    }
                    $plan[] = array(
                        'id'       => isset($entry['id']) ? (int) $entry['id'] : 0,
                        'relative' => $relative,
                        'match'    => $engine->find_replacement($relative, $exclude),
                    );
                }
            }
            $pending['bulk_plan'] = $plan;
            $changed = true;
        }

        return $changed;
    }

    /**
     * The target choices for one item, in the order the select shows them.
     * The first one is preselected: a similar page, then the parent page, then
     * the category archive, and 410 when none of those exists.
     *
     * @param array $item Pending item.
     * @return array choice => array('label' => string, 'url' => string)
     */
    private function individual_choices($item)
    {
        $suggestions = isset($item['suggestions']) ? (array) $item['suggestions'] : array();
        $choices     = array();

        if (! empty($item['match']['url'])) {
            $choices['match'] = array(
                'label' => sprintf(tamrank__('auto_redirect_target_match', 'Similar page: %s'), $item['match']['title']),
                'url'   => $item['match']['url'],
            );
        }
        if (isset($suggestions['parent'])) {
            $choices['parent'] = array(
                'label' => sprintf(tamrank__('auto_redirect_target_parent', 'Parent page: %s'), $suggestions['parent']['label']),
                'url'   => $suggestions['parent']['url'],
            );
        }
        if (isset($suggestions['category'])) {
            $choices['category'] = array(
                'label' => sprintf(tamrank__('auto_redirect_target_category', 'Category archive: %s'), $suggestions['category']['label']),
                'url'   => $suggestions['category']['url'],
            );
        }
        // A transient written before 1.3.11 may still carry a 'home' entry. It
        // is ignored on purpose.
        $choices['gone'] = array(
            'label' => tamrank__('auto_redirect_target_gone', 'Gone, no replacement (410)'),
            'url'   => '',
        );
        $choices['custom'] = array(
            'label' => tamrank__('auto_redirect_target_custom', 'Other URL...'),
            'url'   => '',
        );

        return $choices;
    }

    private function render_individual_notice($post_id, $item)
    {
        $nonce = wp_create_nonce(self::NONCE_ACTION);
        $title = isset($item['post_title']) ? $item['post_title'] : '';
        $incoming_count = isset($item['incoming_redirects']) ? count((array) $item['incoming_redirects']) : 0;

        // De melding zei "Post" bij alles, ook bij een pagina of een custom post
        // type. Het type staat al in het item (capture_redirect_data schrijft het
        // sinds het begin mee), dus de zin kan het gewoon noemen. Post en pagina
        // krijgen een eigen zin in plaats van een ingevulde %s: een naamwoord dat
        // een zin begint moet in elke taal zijn eigen hoofdletter kunnen houden,
        // en de losse 'content_type_*'-woorden zijn kleine letters. Voor een custom
        // post type valt het terug op singular_name, die WP zelf al met hoofdletter
        // levert. Zelfde volgorde als de slug-botsingsmelding in admin/meta-boxes.php.
        $post_type = isset($item['post_type']) ? (string) $item['post_type'] : '';
        // A permanent delete is not a move to the trash: there is nothing left
        // to restore, so the line says so and says why the redirect matters.
        // The trash lines below stay exactly as they were.
        if (isset($item['reason']) && 'delete' === $item['reason']) {
            $title_line = tamrank__('auto_redirect_on_delete_prompt_title_deleted', 'This page was permanently deleted. Add a redirect so visitors and search engines don\'t land on a 404.');
        } elseif ('page' === $post_type) {
            $title_line = sprintf(tamrank__('auto_redirect_on_delete_prompt_title_page', 'Page "%s" moved to trash.'), $title);
        } elseif ('post' === $post_type || '' === $post_type) {
            $title_line = sprintf(tamrank__('auto_redirect_on_delete_prompt_title', 'Post "%s" moved to trash.'), $title);
        } else {
            $type_object = get_post_type_object($post_type);
            $type_label  = ($type_object && !empty($type_object->labels->singular_name))
                ? $type_object->labels->singular_name
                : $post_type;
            $title_line = sprintf(
                tamrank__('auto_redirect_on_delete_prompt_title_generic', '%1$s "%2$s" moved to trash.'),
                $type_label,
                $title
            );
        }

        $choices  = $this->individual_choices($item);
        $selected = key($choices);
        $hints    = array(
            'match' => tamrank__('auto_redirect_hint_match', 'Found from the title and URL of the removed page.'),
            'gone'  => tamrank__('auto_redirect_hint_gone', 'Search engines then drop the URL from their index quickly. Publish the page again later and it simply works again.'),
        );
        $label_redirect = tamrank__('auto_redirect_create_btn', 'Create redirect');
        $label_gone     = tamrank__('auto_redirect_gone_btn', 'Mark as gone (410)');
        $relative       = isset($item['relative']) ? (string) $item['relative'] : '';

        ?>
        <div class="notice notice-info is-dismissible tr-redirect-prompt" data-post-id="<?php echo (int) $post_id; ?>" data-incoming-count="<?php echo (int) $incoming_count; ?>" data-home-url="<?php echo esc_url(home_url('/')); ?>">
            <p><strong><?php echo esc_html($title_line); ?></strong></p>
            <p>
                <?php
                $question = tamrank__('auto_redirect_on_delete_prompt_question', 'What should happen to %s?');
                $parts = explode('%s', $question, 2);
                echo esc_html($parts[0]);
                ?><code><?php echo esc_html($relative); ?></code><?php if (isset($parts[1])) echo esc_html($parts[1]); ?>
            </p>
            <div class="tr-redirect-prompt-form">
                <select class="tr-redirect-target-select">
                    <?php foreach ($choices as $choice => $opt) : ?>
                        <option value="<?php echo esc_attr($choice); ?>"<?php if ($opt['url'] !== '') : ?> data-url="<?php echo esc_url($opt['url']); ?>"<?php endif; ?><?php selected($choice, $selected); ?>><?php echo esc_html($opt['label']); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="url" class="tr-redirect-custom-url" placeholder="https://..." style="display:none" />
                <button class="tr-btn tr-btn--primary tr-redirect-create-btn" data-post-id="<?php echo (int) $post_id; ?>" data-nonce="<?php echo esc_attr($nonce); ?>" data-label-redirect="<?php echo esc_attr($label_redirect); ?>" data-label-gone="<?php echo esc_attr($label_gone); ?>">
                    <?php echo esc_html('gone' === $selected ? $label_gone : $label_redirect); ?>
                </button>
                <button class="tr-redirect-dismiss-btn" data-post-id="<?php echo (int) $post_id; ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
                    <?php echo esc_html(tamrank__('auto_redirect_dismiss_btn', 'Dismiss')); ?>
                </button>
            </div>
            <p class="tr-redirect-prompt-hint" data-hint-match="<?php echo esc_attr($hints['match']); ?>" data-hint-gone="<?php echo esc_attr($hints['gone']); ?>"<?php if (! isset($hints[$selected])) echo ' hidden'; ?>><?php echo esc_html(isset($hints[$selected]) ? $hints[$selected] : ''); ?></p>
            <?php $this->render_home_warning(); ?>
        </div>
        <?php
    }

    /**
     * The warning shown when a typed target is the homepage. Rendered hidden;
     * the script shows it. Not a block: sometimes the homepage really is the
     * successor, for example when a site was merged into one page.
     */
    private function render_home_warning()
    {
        ?>
        <div class="tr-redirect-prompt-warning" hidden>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
            <span><?php echo esc_html(tamrank__('auto_redirect_home_warning', 'Google usually treats a redirect to the homepage as a soft 404. The old URL still drops out of the index and links to it no longer count. No real replacement? Choose 410.')); ?></span>
        </div>
        <?php
    }

    private function render_bulk_notice($pending)
    {
        $nonce      = wp_create_nonce(self::NONCE_ACTION);
        $bulk_count = (int) $pending['bulk_count'];
        $plan       = isset($pending['bulk_plan']) ? $pending['bulk_plan'] : false;

        ?>
        <div class="notice notice-info is-dismissible tr-redirect-prompt tr-redirect-prompt--bulk" data-bulk-count="<?php echo (int) $bulk_count; ?>" data-home-url="<?php echo esc_url(home_url('/')); ?>">
            <p><strong><?php echo esc_html(sprintf(tamrank__('auto_redirect_bulk_title', '%d posts moved to trash.'), $bulk_count)); ?></strong></p>
            <?php
            if (is_array($plan) && ! empty($plan)) {
                $this->render_bulk_plan($plan, $nonce);
            } else {
                $this->render_bulk_choice($bulk_count, $nonce);
            }
            ?>
        </div>
        <?php
    }

    /**
     * Bulk with a per-URL plan: a similar page where one was found, 410 for
     * the rest. The plan is shown folded; the buttons apply it or mark
     * everything as gone.
     */
    private function render_bulk_plan($plan, $nonce)
    {
        $total   = count($plan);
        $matched = 0;
        foreach ($plan as $entry) {
            if (! empty($entry['match'])) {
                $matched++;
            }
        }
        $rest = $total - $matched;

        if ($matched === 0) {
            $summary = sprintf(tamrank__('auto_redirect_bulk_found_none', 'None of the %d URLs has a similar page. We mark them as gone (410).'), $total);
        } elseif ($rest === 0) {
            $summary = sprintf(tamrank__('auto_redirect_bulk_found_all', 'For all %d URLs we found a similar page. We forward them.'), $total);
        } else {
            $summary = sprintf(tamrank__('auto_redirect_bulk_found_some', 'For %1$d of the %2$d URLs we found a similar page. We forward those.'), $matched, $total)
                . ' '
                . (1 === $rest
                    ? tamrank__('auto_redirect_bulk_rest_one', 'The remaining URL has no replacement. We mark it as gone (410).')
                    : sprintf(tamrank__('auto_redirect_bulk_rest_many', 'The other %d have no replacement. We mark those as gone (410).'), $rest));
        }
        ?>
        <p><?php echo esc_html($summary); ?></p>
        <details class="tr-redirect-bulk-split">
            <summary><?php echo esc_html(tamrank__('auto_redirect_bulk_view', 'View per URL')); ?></summary>
            <div class="tr-redirect-bulk-rows">
                <?php foreach ($plan as $entry) : ?>
                    <div class="tr-redirect-bulk-row">
                        <code tabindex="0" data-tr-tooltip="<?php echo esc_attr($entry['relative']); ?>"><?php echo esc_html($entry['relative']); ?></code>
                        <span class="tr-redirect-bulk-arrow" aria-hidden="true">&rarr;</span>
                        <span>
                            <?php if (! empty($entry['match'])) : ?>
                                <?php echo esc_html($entry['match']['title']); ?>
                                <span class="tr-redirect-match"><?php echo esc_html(tamrank__('auto_redirect_match_badge', 'strong match')); ?></span>
                            <?php else : ?>
                                <span class="tr-redirect-gone"><?php echo esc_html(tamrank__('auto_redirect_gone_badge', '410 gone')); ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
        <div class="tr-redirect-prompt-form">
            <?php if ($matched > 0) : ?>
                <button class="tr-btn tr-btn--primary tr-redirect-bulk-create-btn" data-mode="plan" data-nonce="<?php echo esc_attr($nonce); ?>">
                    <?php
                    echo esc_html($rest > 0
                        ? sprintf(tamrank__('auto_redirect_bulk_apply_btn', 'Forward %1$d, mark %2$d as gone'), $matched, $rest)
                        : sprintf(tamrank__('auto_redirect_bulk_forward_btn', 'Forward %d'), $matched));
                    ?>
                </button>
            <?php endif; ?>
            <button class="tr-btn <?php echo $matched > 0 ? 'tr-btn--tertiary' : 'tr-btn--primary'; ?> tr-redirect-bulk-create-btn" data-mode="gone" data-nonce="<?php echo esc_attr($nonce); ?>">
                <?php echo esc_html(sprintf(tamrank__('auto_redirect_bulk_all_gone_btn', 'Mark all %d as gone'), $total)); ?>
            </button>
            <button class="tr-redirect-dismiss-btn" data-bulk="1" data-nonce="<?php echo esc_attr($nonce); ?>">
                <?php echo esc_html(tamrank__('auto_redirect_dismiss_btn', 'Dismiss')); ?>
            </button>
        </div>
        <p class="tr-redirect-prompt-hint"><?php echo esc_html(tamrank__('auto_redirect_bulk_hint_after', 'You can change a single URL afterwards under Redirects.')); ?></p>
        <?php
    }

    /**
     * Bulk without a plan (more URLs than MATCH_LOOKUP_CAP): one answer for all
     * of them. 410 is preselected; the homepage is not on offer.
     */
    private function render_bulk_choice($bulk_count, $nonce)
    {
        $label_gone     = sprintf(tamrank__('auto_redirect_bulk_all_gone_btn', 'Mark all %d as gone'), $bulk_count);
        $label_redirect = sprintf(tamrank__('auto_redirect_bulk_create_btn', 'Create %d redirects'), $bulk_count);
        ?>
        <p><?php echo esc_html(sprintf(tamrank__('auto_redirect_bulk_question', 'What should happen to these %d URLs?'), $bulk_count)); ?></p>
        <div class="tr-redirect-prompt-form">
            <select class="tr-redirect-bulk-target-select">
                <option value="gone" selected><?php echo esc_html(tamrank__('auto_redirect_bulk_target_gone', 'All gone, no replacement (410)')); ?></option>
                <option value="custom"><?php echo esc_html(tamrank__('auto_redirect_bulk_target_custom', 'All to one other URL...')); ?></option>
            </select>
            <input type="url" class="tr-redirect-custom-url" placeholder="https://..." style="display:none" />
            <button class="tr-btn tr-btn--primary tr-redirect-bulk-create-btn" data-mode="select" data-nonce="<?php echo esc_attr($nonce); ?>" data-label-redirect="<?php echo esc_attr($label_redirect); ?>" data-label-gone="<?php echo esc_attr($label_gone); ?>">
                <?php echo esc_html($label_gone); ?>
            </button>
            <button class="tr-redirect-dismiss-btn" data-bulk="1" data-nonce="<?php echo esc_attr($nonce); ?>">
                <?php echo esc_html(tamrank__('auto_redirect_dismiss_btn', 'Dismiss')); ?>
            </button>
        </div>
        <p class="tr-redirect-prompt-hint"><?php echo esc_html(sprintf(tamrank__('auto_redirect_bulk_hint_cap', 'TamRank looks for a similar page per URL for up to %d URLs at a time. You can change a single URL afterwards under Redirects.'), self::MATCH_LOOKUP_CAP)); ?></p>
        <?php $this->render_home_warning(); ?>
        <?php
    }

    /* ---------------------------------------------------------------------
     * Assets
     * --------------------------------------------------------------------- */

    public function enqueue_assets($hook)
    {
        // The redirect prompt renders via admin_notices on whatever screen the
        // user lands on after a delete, including core screens (Dashboard, Posts
        // list) that do not load the TamRank global stylesheet. Only load the
        // notice assets when a prompt is actually pending for this user (the same
        // transient render_notice() checks), so every other admin page stays
        // asset-free and the prompt is styled wherever it appears.
        $user_id = get_current_user_id();
        if (! $user_id) {
            return;
        }
        $pending = get_transient(self::TRANSIENT_PREFIX . $user_id);
        if (! is_array($pending) || (empty($pending['items']) && empty($pending['bulk_flag']))) {
            return;
        }

        // Depend on the registered common/ handles instead of @import-ing them
        // from the stylesheet: an @import fetches the sub-file without the
        // ?ver= query string, so a plugin update never busts its cache and the
        // user keeps the old tokens. These handles are registered on
        // admin_enqueue_scripts prio 1 (TamRank::register_common_styles), so
        // they exist on every admin screen the prompt can render on, and each
        // carries TAM_RANK_VERSION.
        wp_enqueue_style(
            'tamrank-auto-redirect-on-delete',
            plugins_url('assets/css/auto-redirect-on-delete.css', dirname(__FILE__)),
            array('tamrank-variables', 'tamrank-buttons', 'tamrank-redirect-prompt', 'tamrank-tooltip-css'),
            defined('TAM_RANK_VERSION') ? TAM_RANK_VERSION : '1.3.0'
        );

        // The truncated URLs in the bulk list carry data-tr-tooltip. The common
        // tooltip script is otherwise only loaded on TamRank screens, and this
        // prompt also shows on core screens (Posts list); same handle and file
        // as tam-rank.php, so it loads once.
        wp_enqueue_script(
            'tamrank-tooltip',
            plugins_url('assets/js/tr-tooltip.js', dirname(__FILE__)),
            array(),
            defined('TAM_RANK_VERSION') ? TAM_RANK_VERSION : '1.3.0',
            true
        );

        wp_enqueue_script(
            'tamrank-auto-redirect-on-delete',
            plugins_url('assets/js/auto-redirect-on-delete.js', dirname(__FILE__)),
            array('jquery'),
            defined('TAM_RANK_VERSION') ? TAM_RANK_VERSION : '1.3.0',
            true
        );
        wp_localize_script('tamrank-auto-redirect-on-delete', 'tamrankAutoRedirect', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'i18n'    => array(
                'success'             => tamrank__('auto_redirect_success', 'Redirect created.'),
                'successWithChain'    => tamrank__('auto_redirect_success_with_chain', 'Redirect created. %d incoming redirects updated.'),
                'error'               => tamrank__('auto_redirect_error', 'Could not create redirect: %s'),
                'bulkSuccess'         => tamrank__('auto_redirect_bulk_success', '%d redirects created.'),
                'bulkPartialSuccess'  => tamrank__('auto_redirect_bulk_partial_success', '%d created, %d skipped.'),
                'bulkErrors'          => tamrank__('auto_redirect_bulk_errors', '%d redirects created, %d failed. See error log.'),
                'customUrlRequired'   => tamrank__('auto_redirect_custom_url_required', 'Please enter a URL.'),
                'goneSuccess'         => tamrank__('auto_redirect_gone_success', 'Marked as gone (410).'),
                'bulkPlanSuccess'     => tamrank__('auto_redirect_bulk_plan_success', '%1$d forwarded, %2$d marked as gone.'),
                'bulkGoneSuccess'     => tamrank__('auto_redirect_bulk_gone_success', '%d URLs marked as gone.'),
            ),
        ));
    }

    /* ---------------------------------------------------------------------
     * AJAX endpoints
     * --------------------------------------------------------------------- */

    public function ajax_create_redirect()
    {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');
        // Creating a 301 mutates site-wide redirect state, so require the same
        // capability as the redirect manager (manage_options), not edit_posts.
        if (! current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'insufficient_permissions'), 403);
        }

        $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        $choice  = isset($_POST['choice']) ? sanitize_key(wp_unslash($_POST['choice'])) : '';
        $typed   = isset($_POST['target_url']) ? esc_url_raw(wp_unslash($_POST['target_url'])) : '';

        // A page rendered before 1.3.11 posts only target_url. Treat that as a
        // typed URL, which is what it always was on the server side.
        if ($choice === '' && $typed !== '') {
            $choice = 'custom';
        }

        if (! $post_id || $choice === '') {
            wp_send_json_error(array('message' => 'missing_parameters'), 400);
        }

        $user_id = get_current_user_id();
        $key = self::TRANSIENT_PREFIX . $user_id;
        $pending = get_transient($key);
        if (! is_array($pending) || empty($pending['items'][$post_id])) {
            wp_send_json_error(array('message' => 'pending_not_found'), 404);
        }

        $item = $pending['items'][$post_id];
        $relative = isset($item['relative']) ? $item['relative'] : '';

        // The target of a suggested choice comes from the stored item, never
        // from the request: the notice offered exactly these, and nothing else.
        $choices = $this->individual_choices($item);
        if (! isset($choices[$choice])) {
            wp_send_json_error(array('message' => 'invalid_choice'), 400);
        }
        if ($choice === 'match' && get_post_status((int) $item['match']['post_id']) !== 'publish') {
            wp_send_json_error(array('message' => 'replacement_not_published'), 409);
        }

        $type   = ($choice === 'gone') ? '410' : '301';
        $target = ($choice === 'custom') ? $typed : $choices[$choice]['url'];
        if ($type === '301' && $target === '') {
            wp_send_json_error(array('message' => 'missing_target'), 400);
        }
        if ($choice === 'custom') {
            $check = $this->check_custom_target($target, array($relative));
            if (is_wp_error($check)) {
                wp_send_json_error(array('message' => $check->get_error_code(), 'i18n' => $check->get_error_message()), 400);
            }
        }

        global $tam_rank_redirect_manager;
        if (! isset($tam_rank_redirect_manager) || ! method_exists($tam_rank_redirect_manager, 'create_redirect')) {
            wp_send_json_error(array('message' => 'redirect_manager_unavailable'), 500);
        }

        $result = $tam_rank_redirect_manager->create_redirect($relative, $target, $type, true);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_code(), 'detail' => $result->get_error_message()), 400);
        }

        // Feed the learning: taking the offered page accepts that match, any
        // other answer dismisses it. Dismissing the notice itself says nothing
        // about the match, so ajax_dismiss() records nothing.
        global $tam_rank_redirect_suggestions;
        if (! empty($item['match']['score']) && isset($tam_rank_redirect_suggestions)
            && method_exists($tam_rank_redirect_suggestions, 'record_decision')) {
            $tam_rank_redirect_suggestions->record_decision(
                $item['match']['score'],
                $choice === 'match' ? 'accepted' : 'dismissed'
            );
        }

        // Chain-repair: re-target any redirects that pointed to the deleted URL.
        // Not for a 410: the incoming rules then end in a Gone, which is the
        // right final answer, and they stay pointed at the old URL so they work
        // again the moment the page is published again.
        $incoming_count = 0;
        $retargeted     = array();
        if ($type !== '410' && ! empty($item['incoming_redirects'])) {
            $forms = array();
            // Build forms from stored url + relative (post may no longer exist on permanent delete)
            $abs = isset($item['url']) ? $item['url'] : '';
            $rel = $relative;
            if ($abs) {
                $forms[] = user_trailingslashit($abs);
                $forms[] = untrailingslashit($abs);
            }
            if ($rel) {
                $forms[] = user_trailingslashit($rel);
                $forms[] = untrailingslashit($rel);
            }
            $forms = array_values(array_unique(array_filter($forms)));
            foreach ($this->incoming_targets($forms) as $incoming_id => $old_target) {
                if ($incoming_id !== (int) $result) {
                    $retargeted[$incoming_id] = array('from' => $old_target, 'to' => $target);
                }
            }
            $incoming_count = $this->retarget_incoming_redirects($forms, $target);
            // Only rows that really reached the new target count as changed:
            // a failed UPDATE (lock timeout) must not move a saved record
            // ahead of its row, or Undo no longer recognises that row.
            $retargeted = array_intersect_key($retargeted, array_flip($this->ids_at_target(array_keys($retargeted), $target)));
            // A re-targeted rule may be another trashed page's own prompt
            // rule (A -> this page): its record follows the new target.
            foreach ($retargeted as $incoming_id => $change) {
                $this->follow_prompt_rule_target($incoming_id, $change['from'], $change['to'], (int) $result);
            }
        }

        // Undo or a later publish takes this rule away again (1.3.17).
        $this->remember_prompt_redirect($post_id, (int) $result, $retargeted);

        // Remove from pending, with any other removed post that had this URL.
        unset($pending['items'][$post_id]);
        $this->drop_items_for_url($pending, $relative);
        set_transient($key, $pending, self::TRANSIENT_TTL);

        wp_send_json_success(array(
            'created'        => 1,
            'type'           => $type,
            'incoming_count' => (int) $incoming_count,
        ));
    }

    public function ajax_create_bulk_redirects()
    {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');
        // Bulk redirect creation mutates site-wide state — require manage_options.
        if (! current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'insufficient_permissions'), 403);
        }

        $mode   = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : '';
        $target = isset($_POST['target_url']) ? esc_url_raw(wp_unslash($_POST['target_url'])) : '';

        // A page rendered before 1.3.11 posts only target_url: one URL for all.
        if ($mode === '' && $target !== '') {
            $mode = 'custom';
        }
        if (! in_array($mode, array('plan', 'gone', 'custom'), true)) {
            wp_send_json_error(array('message' => 'invalid_mode'), 400);
        }
        if ($mode === 'custom' && ! $target) {
            wp_send_json_error(array('message' => 'missing_target'), 400);
        }

        $user_id = get_current_user_id();
        $key = self::TRANSIENT_PREFIX . $user_id;
        $pending = get_transient($key);
        if (! is_array($pending) || empty($pending['bulk_flag']) || empty($pending['bulk_urls'])) {
            wp_send_json_error(array('message' => 'bulk_pending_not_found'), 404);
        }
        // The plan is the one the notice showed, stored server-side. Without it
        // (the URL list changed after the notice rendered) there is nothing to
        // apply; a reload shows the new plan.
        if ($mode === 'plan' && (empty($pending['bulk_plan']) || ! is_array($pending['bulk_plan']))) {
            wp_send_json_error(array('message' => 'bulk_plan_not_found'), 409);
        }

        if ($mode === 'custom') {
            $bulk_sources = array();
            foreach ((array) $pending['bulk_urls'] as $entry) {
                $bulk_sources[] = isset($entry['relative']) ? (string) $entry['relative'] : '';
            }
            $check = $this->check_custom_target($target, $bulk_sources);
            if (is_wp_error($check)) {
                wp_send_json_error(array('message' => $check->get_error_code(), 'i18n' => $check->get_error_message()), 400);
            }
        }

        global $tam_rank_redirect_manager;
        if (! isset($tam_rank_redirect_manager) || ! method_exists($tam_rank_redirect_manager, 'create_redirect')) {
            wp_send_json_error(array('message' => 'redirect_manager_unavailable'), 500);
        }

        $urls = ($mode === 'plan') ? $pending['bulk_plan'] : (array) $pending['bulk_urls'];
        $total = count((array) $pending['bulk_urls']);
        $to_process = $urls;

        $created   = 0;
        $skipped   = 0;
        $failed    = 0;
        $forwarded = 0;
        $gone      = 0;

        foreach ($to_process as $entry) {
            $rel = isset($entry['relative']) ? $entry['relative'] : '';
            if (! $rel) {
                $skipped++;
                continue;
            }

            if ($mode === 'custom') {
                $row_type   = '301';
                $row_target = $target;
            } elseif ($mode === 'plan' && ! empty($entry['match']['url'])
                && get_post_status((int) $entry['match']['post_id']) === 'publish') {
                $row_type   = '301';
                $row_target = $entry['match']['url'];
            } else {
                // 'gone', or a planned successor that was unpublished since.
                $row_type   = '410';
                $row_target = '';
            }

            $result = $tam_rank_redirect_manager->create_redirect($rel, $row_target, $row_type, true);
            if (is_wp_error($result)) {
                if ($result->get_error_code() === 'redirect_exists') {
                    $skipped++;
                } else {
                    $failed++;
                }
            } else {
                $created++;
                $this->remember_prompt_redirect(isset($entry['id']) ? (int) $entry['id'] : 0, (int) $result);
                if ($row_type === '410') {
                    $gone++;
                } else {
                    $forwarded++;
                }
            }
        }

        $overflow_skipped = max(0, $total - count($to_process));

        // Clear bulk state
        $pending['bulk_flag']   = false;
        $pending['bulk_count']  = 0;
        $pending['bulk_urls']   = array();
        $pending['bulk_reason'] = '';
        unset($pending['bulk_plan']);
        set_transient($key, $pending, self::TRANSIENT_TTL);

        wp_send_json_success(array(
            'created'          => $created,
            'forwarded'        => $forwarded,
            'gone'             => $gone,
            'skipped'          => $skipped,
            'failed'           => $failed,
            'overflow_skipped' => $overflow_skipped,
        ));
    }

    public function ajax_dismiss()
    {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');
        if (! current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'insufficient_permissions'), 403);
        }

        $user_id = get_current_user_id();
        $key = self::TRANSIENT_PREFIX . $user_id;
        $pending = get_transient($key);
        if (! is_array($pending)) {
            wp_send_json_success(array('dismissed' => false));
        }

        $is_bulk = ! empty($_POST['bulk']);
        if ($is_bulk) {
            $pending['bulk_flag']   = false;
            $pending['bulk_count']  = 0;
            $pending['bulk_urls']   = array();
            $pending['bulk_reason'] = '';
            unset($pending['bulk_plan']);
        } else {
            $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
            if ($post_id && isset($pending['items'][$post_id])) {
                $relative = isset($pending['items'][$post_id]['relative']) ? (string) $pending['items'][$post_id]['relative'] : '';
                unset($pending['items'][$post_id]);
                $this->drop_items_for_url($pending, $relative);
            }
        }
        set_transient($key, $pending, self::TRANSIENT_TTL);

        wp_send_json_success(array('dismissed' => true));
    }
}
