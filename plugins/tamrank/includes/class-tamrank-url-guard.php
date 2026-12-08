<?php
/**
 * URL guard (1.3.15): what a takeover or a change of the URL switches would do
 * to the addresses of this site, worked out before anything is stored.
 *
 * No HTTP and no switch written. Per portion each address is built as the site
 * serves it now, then with the new switches in place through pre_option
 * filters: with the source plugin's link filters still on (both plugins
 * active) and with them off (TamRank alone). A site of any size is walked in
 * portions, one per request, with the position kept in one option.
 *
 * This measures links, not routing. What a request really gets is measured by
 * tests/url-pariteit-harness.py, which is the release gate.
 *
 * @package TamRank
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Url_Guard
{
    /** One run: position, the switches under test and what changed. Not autoloaded. */
    const OPTION = 'tamrank_url_guard';

    /** Addresses per request. */
    const PORTION = 500;

    /** Changed addresses kept for the list; the count goes on past this. */
    const MAX_LISTED = 200;

    /** A finished run says nothing about a site an hour later. */
    const MAX_AGE = 3600;

    const PHASES = array('post', 'term', 'author', 'archive', 'done');

    const LINK_HOOKS = array(
        'term_link', 'category_link', 'tag_link', 'post_link', 'page_link',
        'post_type_link', 'attachment_link', 'author_link', 'post_type_archive_link',
    );

    /** Class name prefixes of the link filters that leave with a source plugin. */
    const SOURCE_CLASSES = array(
        'rankmath' => array('RankMath\\'),
        'yoast'    => array('WPSEO_', 'Yoast\\'),
        'aioseo'   => array('AIOSEO\\'),
    );

    /**
     * Start a run. Replaces a run that was there.
     *
     * @param array  $settings Switches under test, as get_settings() returns them.
     * @param string $source   Source plugin ('rankmath', 'yoast', 'aioseo') or ''.
     * @param array  $bases    Its read_url_bases(): stands in for the source's
     *                         link filters when the plugin is no longer active.
     * @return array progress()
     */
    public static function begin(array $settings, $source = '', array $bases = array())
    {
        $run = array(
            'settings' => $settings,
            'source'   => (string) $source,
            'bases'    => $bases,
            'state'    => self::state_for($settings),
            'phase'    => self::PHASES[0],
            'cursor'   => 0,
            'total'    => self::count_items(),
            'checked'  => 0,
            'changed'  => 0,
            'list'     => array(),
            'started'  => time(),
            'finished' => 0,
            // Whose run this is: a settings screen only reads the run it
            // started itself, never one a wizard or another tab put there.
            'token'    => wp_generate_password(20, false),
        );
        update_option(self::OPTION, $run, false);
        return self::progress($run) + array('token' => $run['token']);
    }

    /**
     * Check the next portion.
     *
     * @param int $limit Addresses; 0 is PORTION.
     * @return array progress()
     */
    public static function step($limit = 0, $token = null)
    {
        $run = self::get_run();
        if (!$run) {
            return self::progress(array());
        }
        // A screen steps only the run it began: checked on the run read here,
        // so a run begun by someone else in between is never stepped or read.
        if (null !== $token && (!isset($run['token']) || '' === (string) $token || !hash_equals((string) $run['token'], (string) $token))) {
            return array('lost' => true) + self::progress(array());
        }
        if ('done' !== $run['phase']) {
            $items = self::next_items($run, $limit > 0 ? (int) $limit : self::PORTION);
            if ($items) {
                self::compare($run, $items);
            }
            if ('done' === $run['phase'] && empty($run['finished'])) {
                $run['finished'] = time();
            }
            update_option(self::OPTION, $run, false);
        }
        $progress = self::progress($run);
        if ($progress['done']) {
            // The outcome of this very run, not a fresh read of the option.
            $progress['result'] = array_intersect_key($run, array_flip(array('checked', 'changed', 'list')));
        }
        return $progress;
    }

    /**
     * The finished run for exactly these switches and this source.
     *
     * @param array  $settings
     * @param string $source
     * @return array|null checked, changed, list; null without such a run.
     */
    public static function verdict(array $settings, $source = '')
    {
        $run = self::get_run();
        if (!$run || 'done' !== $run['phase'] || (string) $source !== $run['source'] || $settings != $run['settings']) {
            return null;
        }
        // Age from the end of the measurement: a run that took longer than
        // MAX_AGE on a big site is still fresh the moment it finishes.
        $at = !empty($run['finished']) ? (int) $run['finished'] : (int) $run['started'];
        if (time() - $at > self::MAX_AGE) {
            return null;
        }
        return array_intersect_key($run, array_flip(array('checked', 'changed', 'list')));
    }

    /**
     * The finished run as it stands, whatever it measured: for the screen
     * that started it.
     *
     * @return array|null checked, changed, list; null while running or without a run.
     */
    public static function result()
    {
        $run = self::get_run();
        if (!$run || 'done' !== $run['phase']) {
            return null;
        }
        return array_intersect_key($run, array_flip(array('checked', 'changed', 'list')));
    }

    /**
     * Admin ajax: the measurement behind the settings screen, one portion per
     * request. op=begin starts it (mode=settings with the switches on the form,
     * mode=adopt for "Take over from Rank Math"), op=step measures the next
     * portion. The reply carries the result once the run is done.
     */
    public static function ajax()
    {
        check_ajax_referer('tamrank_url_guard', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.')), 403);
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above
        $op = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';
        if ('begin' === $op) {
            $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : '';
            if ('adopt' === $mode) {
                if (!class_exists('TamRank_Settings_Migrator')) {
                    require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-settings-migrator.php';
                }
                $migrator = new TamRank_Settings_Migrator('rankmath');
                $progress = self::begin($migrator->url_bases_target(), 'rankmath', $migrator->source_url_bases());
            } else {
                // Only the switches; what the form leaves out keeps its stored value.
                // Each switch is a '0'/'1' flag (assets/js/tamrank-url-guard.js); sanitize_key keeps that, and since WP 6.1 turns a non-scalar value into ''.
                $posted   = isset($_POST['switches']) && is_array($_POST['switches']) ? array_map('sanitize_key', wp_unslash($_POST['switches'])) : array();
                $settings = TamRank_Url_Bases::get_settings();
                foreach (TamRank_Url_Bases::SWITCHES as $key) {
                    if (array_key_exists($key, $posted)) {
                        $settings[$key] = !empty($posted[$key]) && '0' !== (string) $posted[$key];
                    }
                }
                $progress = self::begin($settings, self::active_source());
            }
        } elseif ('step' === $op) {
            // Only the run this screen started: another tab or the wizard may
            // have replaced or cleared it, and its outcome is not ours.
            $token    = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
            $progress = self::step(0, $token);
            if (!empty($progress['lost'])) {
                wp_send_json_error(array('message' => 'run_lost'), 409);
            }
        } else {
            wp_send_json_error(array('message' => 'unknown op'), 400);
        }
        // phpcs:enable
        wp_send_json_success($progress);
    }

    /** Forget the run, so the next takeover measures again. */
    public static function clear()
    {
        delete_option(self::OPTION);
    }

    /**
     * The first source plugin that is running, for a change on the settings
     * screen while it is still active.
     *
     * @return string
     */
    public static function active_source()
    {
        foreach (array_keys(self::SOURCE_CLASSES) as $source) {
            if (self::source_is_active($source)) {
                return $source;
            }
        }
        return '';
    }

    /**
     * @return array|null
     */
    private static function get_run()
    {
        $run = get_option(self::OPTION);
        return is_array($run) && isset($run['phase']) ? $run : null;
    }

    /**
     * @param array $run
     * @return array done, checked, total, changed
     */
    private static function progress(array $run)
    {
        return array(
            'done'    => !$run || 'done' === $run['phase'],
            'checked' => $run ? (int) $run['checked'] : 0,
            'total'   => $run ? (int) $run['total'] : 0,
            'changed' => $run ? (int) $run['changed'] : 0,
        );
    }

    /**
     * The rules state these switches would give, without storing it.
     *
     * @param array $settings
     * @return array
     */
    private static function state_for(array $settings)
    {
        $switches = function () use ($settings) {
            return $settings;
        };
        add_filter('pre_option_' . TamRank_Url_Bases::OPTION, $switches);
        $preview = TamRank_Url_Bases::preview();
        remove_filter('pre_option_' . TamRank_Url_Bases::OPTION, $switches);
        return array_intersect_key($preview, array_flip(array('signature', 'built', 'collisions', 'shadowed', 'ever')));
    }

    /**
     * @param string $source
     * @return bool
     */
    private static function source_is_active($source)
    {
        switch ($source) {
            case 'rankmath':
                return class_exists('RankMath', false);
            case 'yoast':
                return defined('WPSEO_VERSION');
            case 'aioseo':
                return defined('AIOSEO_VERSION');
        }
        return false;
    }

    /* ---------------------------------------------------------------------
     * The addresses
     * ------------------------------------------------------------------ */

    /**
     * @return string[]
     */
    private static function post_types()
    {
        return array_values(array_diff(get_post_types(array('public' => true)), array('attachment')));
    }

    /**
     * @return string[]
     */
    private static function taxonomies()
    {
        return array_values(get_taxonomies(array('public' => true)));
    }

    /**
     * @param string[] $values
     * @return string Quoted list for an IN clause; the values are registered names.
     */
    private static function in_list(array $values)
    {
        return "'" . implode("','", array_map('esc_sql', $values)) . "'";
    }

    /**
     * @return int
     */
    private static function count_items()
    {
        global $wpdb;
        $types = self::in_list(self::post_types());
        $taxes = self::in_list(self::taxonomies());
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one count per run, the lists are escaped above (in_list() runs esc_sql on each registered name)
        $posts   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types)");
        $terms   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ($taxes)");
        $authors = (int) $wpdb->get_var("SELECT COUNT(DISTINCT post_author) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) AND post_author > 0");
        // phpcs:enable
        return $posts + $terms + $authors + count(self::archive_types());
    }

    /**
     * @return string[]
     */
    private static function archive_types()
    {
        return array_values(get_post_types(array('public' => true, 'has_archive' => true)));
    }

    /**
     * The next addresses of the run, moving its position on.
     *
     * @param array $run
     * @param int   $limit
     * @return array[] kind, object
     */
    private static function next_items(array &$run, $limit)
    {
        while ('done' !== $run['phase']) {
            $items = self::fetch($run, $limit);
            if ($items) {
                return $items;
            }
            // Rows came back but none gave an address (orphaned rows): the
            // cursor moved on, so read further in this phase instead of
            // ending it and skipping what comes after.
            if (!empty($run['more'])) {
                continue;
            }
            $next          = array_search($run['phase'], self::PHASES, true) + 1;
            $run['phase']  = self::PHASES[$next];
            $run['cursor'] = 0;
        }
        return array();
    }

    /**
     * @param array $run
     * @param int   $limit
     * @return array[]
     */
    private static function fetch(array &$run, $limit)
    {
        global $wpdb;
        $cursor      = (int) $run['cursor'];
        $items       = array();
        $run['more'] = false;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- portions of a one-off walk, the lists are escaped in in_list() (esc_sql on each registered name)
        switch ($run['phase']) {
            case 'post':
                $types = self::in_list(self::post_types());
                $ids   = array_map('intval', $wpdb->get_col($wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) AND ID > %d ORDER BY ID ASC LIMIT %d",
                    $cursor,
                    $limit
                )));
                if ($ids) {
                    _prime_post_caches($ids, true, false);
                    $run['cursor'] = end($ids);
                    $run['more']   = true;
                }
                foreach ($ids as $id) {
                    $post = get_post($id);
                    if ($post) {
                        $items[] = array('kind' => 'post', 'object' => $post);
                    }
                }
                break;
            case 'term':
                $taxes = self::in_list(self::taxonomies());
                $rows  = $wpdb->get_results($wpdb->prepare(
                    "SELECT term_taxonomy_id, term_id, taxonomy FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ($taxes) AND term_taxonomy_id > %d ORDER BY term_taxonomy_id ASC LIMIT %d",
                    $cursor,
                    $limit
                ));
                $run['more'] = !empty($rows);
                foreach ($rows as $row) {
                    $run['cursor'] = (int) $row->term_taxonomy_id;
                    $term          = get_term((int) $row->term_id, $row->taxonomy);
                    if ($term instanceof WP_Term) {
                        $items[] = array('kind' => 'term', 'object' => $term);
                    }
                }
                break;
            case 'author':
                $types = self::in_list(self::post_types());
                $ids   = array_map('intval', $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT post_author FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) AND post_author > %d ORDER BY post_author ASC LIMIT %d",
                    $cursor,
                    $limit
                )));
                foreach ($ids as $id) {
                    $run['cursor'] = $id;
                    $items[]       = array('kind' => 'author', 'object' => $id);
                }
                break;
            case 'archive':
                if (0 === $cursor) {
                    $run['cursor'] = 1;
                    foreach (self::archive_types() as $type) {
                        $items[] = array('kind' => 'archive', 'object' => $type);
                    }
                }
                break;
        }
        // phpcs:enable
        return $items;
    }

    /**
     * @param array $item
     * @return string
     */
    private static function link(array $item)
    {
        switch ($item['kind']) {
            case 'post':
                $link = get_permalink($item['object']);
                break;
            case 'term':
                $link = get_term_link($item['object']);
                break;
            case 'author':
                $link = get_author_posts_url($item['object']);
                break;
            default:
                $link = get_post_type_archive_link($item['object']);
        }
        return is_string($link) ? $link : '';
    }

    /**
     * The address a source plugin that has gone gave this item: the plain
     * WordPress link with what its switches took out, the way its own filters
     * did that (Rank Math: class-permalink-watcher.php, class-rewrite.php).
     * A site that switched it off still has these addresses in Google.
     *
     * @param array $item
     * @param array $bases read_url_bases() of the source.
     * @return string
     */
    private static function source_link(array $item, array $bases)
    {
        $link = TamRank_Url_Bases::unfiltered(function () use ($item) {
            return self::link($item);
        });
        $object = $item['object'];
        if ('term' === $item['kind'] && 'category' === $object->taxonomy && !empty($bases['category'])) {
            $base = TamRank_Url_Bases::base('category');
            return '' === $base ? $link : (string) preg_replace('`' . preg_quote($base . '/', '`') . '`u', '', $link, 1);
        }
        if ('term' === $item['kind'] && 'product_cat' === $object->taxonomy) {
            $base = TamRank_Url_Bases::base('product_cat');
            $base = '' === $base ? '' : $base . '/';
            if (!empty($bases['product_cat']) && '' !== $base) {
                $link = str_replace($base, '', $link);
                $base = '';
            }
            return empty($bases['product_cat_parents']) ? $link : home_url(user_trailingslashit($base . $object->slug));
        }
        if ('post' === $item['kind'] && 'product' === $object->post_type && !empty($bases['product']) && function_exists('wc_get_permalink_structure')) {
            $structure = wc_get_permalink_structure();
            $base      = trim(str_replace('%product_cat%', '', $structure['product_rewrite_slug']), '/');
            return '' === $base ? $link : str_replace('/' . $base . '/', '/', $link);
        }
        return $link;
    }

    /* ---------------------------------------------------------------------
     * The comparison
     * ------------------------------------------------------------------ */

    /**
     * @param array   $run
     * @param array[] $items
     */
    private static function compare(array &$run, array $items)
    {
        $source_on = self::source_is_active($run['source']);
        $now       = array();
        foreach ($items as $i => $item) {
            $now[$i] = ('' === $run['source'] || $source_on) ? self::link($item) : self::source_link($item, (array) $run['bases']);
        }

        $settings = function () use ($run) {
            return $run['settings'];
        };
        $state = function () use ($run) {
            return $run['state'];
        };
        add_filter('pre_option_' . TamRank_Url_Bases::OPTION, $settings);
        add_filter('pre_option_' . TamRank_Url_Bases::STATE_OPTION, $state);

        $both = $source_on ? array_map(array(__CLASS__, 'link'), $items) : array();

        $hidden = self::hide_source_filters($run['source']);
        $alone  = array_map(array(__CLASS__, 'link'), $items);
        self::show_source_filters($hidden);

        remove_filter('pre_option_' . TamRank_Url_Bases::OPTION, $settings);
        remove_filter('pre_option_' . TamRank_Url_Bases::STATE_OPTION, $state);

        foreach ($items as $i => $item) {
            $run['checked']++;
            $old = self::normalize($now[$i]);
            $new = self::normalize(($source_on && $both[$i] !== $now[$i]) ? $both[$i] : $alone[$i]);
            if ('' === $old || $new === $old || self::was_shared($run, $item)) {
                continue;
            }
            $run['changed']++;
            if (count($run['list']) < self::MAX_LISTED) {
                $run['list'][] = array('kind' => $item['kind'], 'old' => $old, 'new' => $new);
            }
        }
    }

    /**
     * The address as a browser or crawler reads it. Rank Math with a product
     * base of only %product_cat% links to "http:/host/..." (one slash); every
     * browser resolves that to "http://host/...", so it is the same address.
     *
     * @param string $url
     * @return string
     */
    private static function normalize($url)
    {
        return (string) preg_replace('`^(https?):/(?!/)`i', '$1://', (string) $url);
    }

    /**
     * An item that lost a shared address, the way Rank Math settles it.
     * Under Rank Math a blog category and a product category (or a product)
     * with the same slug both linked to /slug/, and that address showed only
     * one of them. With rank_math_order the address keeps showing that one;
     * the other gets its base back, which is the first address of its own it
     * ever had. No address shows something else, so this is no change.
     *
     * @param array $run
     * @param array $item
     * @return bool
     */
    private static function was_shared(array $run, array $item)
    {
        if ('rankmath' !== $run['source'] || empty($run['settings']['rank_math_order'])) {
            return false;
        }
        $collisions = (array) ($run['state']['collisions'] ?? array());
        $object     = $item['object'];
        if ('term' === $item['kind'] && $object instanceof WP_Term) {
            $list = (array) ($collisions[$object->taxonomy] ?? array());
            return in_array((int) $object->term_id, array_map('intval', $list), true);
        }
        if ('post' === $item['kind'] && $object instanceof WP_Post && 'product' === $object->post_type) {
            return in_array((int) $object->ID, array_map('intval', (array) ($collisions['product'] ?? array())), true);
        }
        return false;
    }

    /**
     * Take the source plugin's link filters off, for the addresses TamRank
     * gives on its own. Rank Math's author base lives on $wp_rewrite, not in a
     * filter, so it goes the same way.
     *
     * @param string $source
     * @return array What show_source_filters() puts back.
     */
    private static function hide_source_filters($source)
    {
        global $wp_filter, $wp_rewrite;
        $hidden = array(
            'filters' => array(),
            'author'  => array($wp_rewrite->author_base, isset($wp_rewrite->author_structure) ? $wp_rewrite->author_structure : null),
        );
        if (!isset(self::SOURCE_CLASSES[$source])) {
            return $hidden;
        }
        foreach (self::LINK_HOOKS as $hook) {
            if (empty($wp_filter[$hook])) {
                continue;
            }
            foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    if (self::is_from($callback['function'], self::SOURCE_CLASSES[$source])) {
                        $hidden['filters'][] = array($hook, $callback['function'], $priority, $callback['accepted_args']);
                    }
                }
            }
        }
        foreach ($hidden['filters'] as $filter) {
            remove_filter($filter[0], $filter[1], $filter[2]);
        }
        if ('rankmath' === $source) {
            $wp_rewrite->author_base      = 'author';
            $wp_rewrite->author_structure = null;
        }
        return $hidden;
    }

    /**
     * @param array $hidden
     */
    private static function show_source_filters(array $hidden)
    {
        global $wp_rewrite;
        foreach ($hidden['filters'] as $filter) {
            add_filter($filter[0], $filter[1], $filter[2], $filter[3]);
        }
        list($wp_rewrite->author_base, $wp_rewrite->author_structure) = $hidden['author'];
    }

    /**
     * @param mixed    $callback
     * @param string[] $prefixes
     * @return bool
     */
    private static function is_from($callback, array $prefixes)
    {
        $class = '';
        if (is_array($callback)) {
            $class = is_object($callback[0]) ? get_class($callback[0]) : (string) $callback[0];
        } elseif (is_string($callback)) {
            $class = $callback;
        }
        foreach ($prefixes as $prefix) {
            if (0 === strpos($class, $prefix)) {
                return true;
            }
        }
        return false;
    }
}

// The admin-ajax hook (wp_ajax_tamrank_url_guard) is registered in
// tam-rank.php, which loads this class on first use.
