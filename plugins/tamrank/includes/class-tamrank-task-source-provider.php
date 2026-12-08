<?php
/**
 * Neutral, paginated source provider for FREE's own SEO tasks.
 *
 * FREE's dashboard is the first consumer. PRO may consume the same public seam
 * without copying detection queries or requiring an admin page to be rendered.
 * This class deliberately knows nothing about PRO Actions.
 *
 * @package TamRank
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Task_Source_Provider
{
    const VERSION = 1;
    /** Existing modal/card supports optional provider-owned task context. */
    const TASK_CONTEXT_VERSION = 1;
    /**
     * Pure ordering used by the existing renderer and workflow projections.
     * This does not rank, synchronise, complete, or persist tasks.
     */
    public static function layout(array $tasks, array $priority = array())
    {
        $singletons = $tasks['singletons'] ?? array();
        $excluded = $priority['excluded_group_ids'] ?? array();
        $impacts = $priority['remaining_impacts'] ?? array();
        $active_singletons = array_values(array_filter($singletons, function ($s) { return !$s['completed']; }));
        $done_singletons = array_values(array_filter($singletons, function ($s) { return $s['completed']; }));
        $order = array('hoog' => 0, 'middel' => 1, 'laag' => 2);
        usort($active_singletons, function ($a, $b) use ($order) {
            return ($order[$a['priority']] ?? 1) - ($order[$b['priority']] ?? 1);
        });
        $other = array_filter($tasks['grouped'] ?? array(), function ($g) use ($excluded) {
            return !in_array($g['group_id'], $excluded, true);
        });
        $active_grouped = array_values(array_filter($other, function ($g) { return !$g['all_completed']; }));
        $done_grouped = array_values(array_filter($other, function ($g) { return $g['all_completed']; }));
        if ($impacts) usort($active_grouped, function ($a, $b) use ($impacts) {
            return ($impacts[$b['group_id']] ?? 0) <=> ($impacts[$a['group_id']] ?? 0);
        });
        // Key order is the renderer's section order, including completed work.
        return array('cards' => $priority['cards'] ?? array(), 'active_grouped' => $active_grouped,
            'active_singletons' => $active_singletons, 'done_grouped' => $done_grouped,
            'done_singletons' => $done_singletons);
    }

    /**
     * Before changing the front page, bind any still-unscoped legacy checkmarks
     * to the previous page. Otherwise a retired homepage ID would silently mark
     * the new homepage complete. This runs on a settings write, never a read.
     *
     * A store that cannot rebind them leaves a stale checkmark behind, which is
     * the lesser harm: this filter never answers a homepage change with the old
     * page, because that would report "saved" while silently keeping the site on
     * its previous front page.
     *
     * @param mixed $new_value Proposed front-page ID.
     * @param mixed $old_value Previous front-page ID.
     * @return mixed The proposed value, always unchanged.
     */
    public static function preserve_homepage_completions($new_value, $old_value)
    {
        if ((int) $old_value < 1 || (int) $new_value === (int) $old_value) {
            return $new_value;
        }
        // pre_update_option still sees the old front page.
        TamRank_Manual_Task_Source::preserve_homepage();
        return $new_value;
    }

    /**
     * Return one page from every FREE grouped task source.
     *
     * @param array      $args           page + per_page.
     * @param array|null $dashboard_data Optional already-computed counters.
     * @return array{grouped:array,singletons:array,page:int,per_page:int}
     */
    public static function get_page(array $args = array(), $dashboard_data = null)
    {
        if (!class_exists('TamRank_Dashboard')) {
            require_once TAM_RANK_PLUGIN_PATH . 'admin/dashboard.php';
        }

        $page = TamRank_Dashboard::get_task_source_page($args, $dashboard_data);
        if ($page instanceof WP_Error) return $page;
        $page['source_version'] = self::VERSION;
        return $page;
    }
}

require_once __DIR__ . '/class-tamrank-manual-task-source.php';
add_filter('pre_update_option_page_on_front', array('TamRank_Task_Source_Provider', 'preserve_homepage_completions'), 10, 2);
