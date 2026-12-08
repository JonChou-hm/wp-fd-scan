<?php

namespace SoftminalCache\App\Database;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Read-mostly views of the database for the Database tab: where the space goes, which options are
 * loaded on every request, and which scheduled tasks are stuck. The only things it changes are one
 * option's autoload flag and running one scheduled task, both on request from an administrator.
 */
final class Insights
{
    /** Autoloaded options above this many bytes (in total) slow every page. */
    const AUTOLOAD_LIMIT = 1048576;

    /** A task this many seconds late counts as stuck. */
    const STUCK_AFTER = DAY_IN_SECONDS;

    const TOP_TABLES  = 5;
    const TOP_OPTIONS = 5;

    /** Values of the `autoload` column that mean "loaded on every request". */
    const AUTOLOAD_ON = ['yes', 'on', 'auto-on', 'auto'];

    /** Options WordPress itself needs on every request. They are never offered, and never changed. */
    const PROTECTED = [
        'siteurl', 'home', 'blogname', 'blogdescription', 'users_can_register', 'admin_email', 'active_plugins',
        'template', 'stylesheet', 'current_theme', 'permalink_structure', 'rewrite_rules', 'cron', 'WPLANG',
        'default_role', 'timezone_string', 'gmt_offset', 'date_format', 'time_format', 'show_on_front',
        'page_on_front', 'page_for_posts', 'blog_charset', 'db_version', 'initial_db_version', 'uploads_use_yearmonth_folders',
        'sidebars_widgets', 'recently_activated', 'fresh_site', 'widget_block',
    ];

    /** Option name patterns and who they belong to, for the "Elementor · 410 KB" line. */
    const SOURCES = [
        '~^_(?:site_)?transient_(?:timeout_)?feed_~'  => 'WordPress feeds',
        '~^_(?:site_)?transient_~'                    => 'Temporary data',
        '~^elementor~i'                                => 'Elementor',
        '~^rank_math~i'                                => 'Rank Math',
        '~^wpseo|^yoast~i'                             => 'Yoast SEO',
        '~^woocommerce_|^wc_|^_wc_~i'                  => 'WooCommerce',
        '~^jetpack~i'                                  => 'Jetpack',
        '~^fluent~i'                                   => 'Fluent',
        '~^wholesalex~i'                               => 'WholesaleX',
        '~^widget_~'                                   => 'Widgets',
    ];

    // ---------------------------------------------------------------------------------------
    // Plain helpers
    // ---------------------------------------------------------------------------------------

    /** Whether an option may be offered and changed. */
    public static function isProtected(string $name): bool
    {
        return in_array($name, self::PROTECTED, true) || strpos($name, 'softminal_cache_') === 0 || preg_match('/_user_roles$/', $name) === 1;
    }

    /** What an option belongs to, or an empty string when unknown. */
    public static function sourceOf(string $name): string
    {
        foreach (self::SOURCES as $pattern => $label) {
            if (preg_match($pattern, $name) === 1) {
                return $label;
            }
        }

        return '';
    }

    /**
     * Cached feed pieces come in dozens with random names; they are shown as one line.
     *
     * @return string The group's pattern name (`_transient_feed_*`) or the option name itself.
     */
    public static function groupOf(string $name): string
    {
        if (preg_match('~^(_(?:site_)?transient_(?:timeout_)?feed_)[0-9a-f]+$~', $name, $m) === 1) {
            return $m[1] . '*';
        }

        return $name;
    }

    /** How late a task is, in seconds, or 0 when it is not late. */
    public static function overdue(int $due, int $now): int
    {
        return max(0, $now - $due);
    }

    // ---------------------------------------------------------------------------------------
    // Size report
    // ---------------------------------------------------------------------------------------

    /**
     * Space used by this site's tables, largest first.
     *
     * @return array{total: int, tables: list<array{name: string, size: int}>}
     */
    public static function sizes(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SHOW TABLE STATUS has no WordPress API, and sizes must be live
        $rows = (array) $wpdb->get_results($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($wpdb->prefix) . '%'), ARRAY_A);

        $tables = [];
        $total  = 0;
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['Name']) || !Tables::visible((string) $row['Name'])) {
                continue;
            }
            $size   = (int) ($row['Data_length'] ?? 0) + (int) ($row['Index_length'] ?? 0);
            $total += $size;
            $tables[] = ['name' => (string) $row['Name'], 'size' => $size];
        }
        usort($tables, static fn(array $a, array $b): int => $b['size'] <=> $a['size']);

        return ['total' => $total, 'tables' => array_slice($tables, 0, self::TOP_TABLES)];
    }

    // ---------------------------------------------------------------------------------------
    // Autoloaded options
    // ---------------------------------------------------------------------------------------

    /**
     * What WordPress loads on every request: the total size and the heaviest entries.
     *
     * @return array{total: int, limit: int, heavy: list<array{name: string, source: string, size: int, count: int}>}
     */
    public static function autoload(): array
    {
        global $wpdb;

        // The list of "on" values is a fixed constant, never input.
        $on = "'" . implode("','", self::AUTOLOAD_ON) . "'";
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only core's table name and a fixed list of values are interpolated; sizes must be live
        $rows = (array) $wpdb->get_results("SELECT option_name, LENGTH(option_value) AS size FROM {$wpdb->options} WHERE autoload IN ($on) ORDER BY size DESC LIMIT 500", ARRAY_A);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- See above
        $total = (int) $wpdb->get_var("SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ($on)");

        $groups = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['option_name'])) {
                continue;
            }
            $name = (string) $row['option_name'];
            if (self::isProtected($name)) {
                continue;
            }
            $key = self::groupOf($name);
            $groups[$key] ??= ['name' => $key, 'source' => self::sourceOf($name), 'size' => 0, 'count' => 0];
            $groups[$key]['size'] += (int) ($row['size'] ?? 0);
            ++$groups[$key]['count'];
        }
        usort($groups, static fn(array $a, array $b): int => $b['size'] <=> $a['size']);

        return ['total' => $total, 'limit' => self::AUTOLOAD_LIMIT, 'heavy' => array_slice($groups, 0, self::TOP_OPTIONS)];
    }

    /**
     * Stop loading an option (or every option of a group such as `_transient_feed_*`) on every request.
     * The value is kept and WordPress still finds it when asked for.
     *
     * @param string $name One of the names `autoload()` offered.
     * @return int How many options were changed.
     */
    public static function stopAutoload(string $name): int
    {
        global $wpdb;

        if ($name === '' || strlen($name) > 191 || self::isProtected($name)) {
            return 0;
        }

        $names = [$name];
        if (substr($name, -1) === '*') {
            $prefix = substr($name, 0, -1);
            if (self::groupOf($prefix . '0') !== $name) {
                return 0;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A precise, prefix-limited lookup on core's options table; the list must be live
            $names = (array) $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 200", $wpdb->esc_like($prefix) . '%'));
        }

        $changed = 0;
        foreach ($names as $option) {
            $option = (string) $option;
            if (self::isProtected($option) || (self::groupOf($option) !== $name && $option !== $name)) {
                continue;
            }
            if (function_exists('wp_set_option_autoload')) {
                $changed += wp_set_option_autoload($option, false) ? 1 : 0;
            } else {
                $value = get_option($option);
                $changed += update_option($option, $value, false) ? 1 : 0;
            }
        }

        return $changed;
    }

    // ---------------------------------------------------------------------------------------
    // Scheduled tasks
    // ---------------------------------------------------------------------------------------

    /**
     * Tasks that missed their run by more than a day.
     *
     * @return list<array{hook: string, timestamp: int, sig: string, overdue: int}>
     */
    public static function stuckTasks(?int $now = null): array
    {
        $now   = $now ?? time();
        $stuck = [];
        foreach (self::events() as $timestamp => $hooks) {
            if (self::overdue((int) $timestamp, $now) < self::STUCK_AFTER) {
                continue;
            }
            foreach ($hooks as $hook => $signatures) {
                if (!is_array($signatures)) {
                    continue; // A damaged entry in the cron option must not take the whole list down.
                }
                foreach (array_keys($signatures) as $sig) {
                    $stuck[] = ['hook' => (string) $hook, 'timestamp' => (int) $timestamp, 'sig' => (string) $sig, 'overdue' => self::overdue((int) $timestamp, $now)];
                }
            }
        }
        usort($stuck, static fn(array $a, array $b): int => $b['overdue'] <=> $a['overdue']);

        return array_slice($stuck, 0, 20);
    }

    /**
     * Run one scheduled task now. It must be one that is really on the schedule and really stuck.
     *
     * @return array{status: 'ran'|'failed'|'refused', next: ?int} "refused" when the task is not found, not stuck,
     *         or has no one listening; "failed" when it ran but threw. `next` is its next turn when it repeats.
     */
    public static function runTask(string $hook, int $timestamp, string $sig): array
    {
        $refused = ['status' => 'refused', 'next' => null];
        if ($hook === '') {
            return $refused;
        }
        $crons = self::events();
        $event = $crons[$timestamp][$hook][$sig] ?? null;
        if (!is_array($event) || self::overdue($timestamp, time()) < self::STUCK_AFTER || !has_action($hook)) {
            return $refused;
        }

        // Take it off the schedule by its own signature, so arguments of any shape (named keys included)
        // match, and put a recurring one back for its next turn: what WordPress's cron runner does.
        $args = isset($event['args']) && is_array($event['args']) ? $event['args'] : [];
        unset($crons[$timestamp][$hook][$sig]);
        if ($crons[$timestamp][$hook] === []) {
            unset($crons[$timestamp][$hook]);
        }
        if ($crons[$timestamp] === []) {
            unset($crons[$timestamp]);
        }
        $next = null;
        if (!empty($event['schedule']) && !empty($event['interval'])) {
            $next = time() + (int) $event['interval'];
            $crons[$next][$hook][$sig] = ['schedule' => (string) $event['schedule'], 'args' => $args, 'interval' => (int) $event['interval']];
            ksort($crons, SORT_NUMERIC);
        }
        _set_cron_array($crons);

        // Cron callbacks expect no signed-in user; run it the way cron would, then give the administrator back.
        $user = get_current_user_id();
        wp_set_current_user(0);
        try {
            do_action_ref_array($hook, $args); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Running a task that is already on WordPress's own schedule
        } catch (\Throwable $error) {
            // The task itself failed; the schedule was already moved on, as cron would have.
            return ['status' => 'failed', 'next' => $next];
        } finally {
            wp_set_current_user($user);
        }

        return ['status' => 'ran', 'next' => $next];
    }

    /**
     * The schedule as WordPress keeps it: timestamp => hook => signature => event. The option can be
     * damaged by other code, so a hook's value is not trusted to be an array.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function events(): array
    {
        $out = [];
        foreach ((array) _get_cron_array() as $timestamp => $hooks) {
            $out[(int) $timestamp] = (array) $hooks;
        }

        return $out;
    }
}
