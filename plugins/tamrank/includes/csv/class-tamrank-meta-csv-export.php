<?php
/**
 * CSV export of SEO meta.
 *
 * Streams straight to php://output in blocks, modelled on the 404 exporter
 * (includes/redirect-manager.php:1400) — but without its hard stop at 5000
 * rows. A webshop with 8000 products may not silently receive a short file;
 * that is exactly the flaw the audit export (LIMIT 200) still has.
 *
 * Rows are written with tamrank_csv_row() (RFC 4180, inner quotes doubled) and
 * CRLF, so the file matches the audit export byte-for-byte in shape and opens
 * clean in Excel.
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Meta_CSV_Export
{
    /** Objects fetched per query while streaming. */
    const CHUNK = 200;

    /** Taxonomies WordPress uses internally; never SEO surfaces. */
    const INTERNAL_TAXONOMIES = array('post_format', 'nav_menu', 'link_category', 'wp_theme', 'wp_template_part_area');

    /**
     * Post types and taxonomies the user can export, each with its row count.
     *
     * The counts are what make the export honest before the click: the UI adds
     * them up so the number of rows is on screen before the file is built.
     *
     * @return array{post_types:array,taxonomies:array}
     */
    public static function available_sources()
    {
        $out = array('post_types' => array(), 'taxonomies' => array());

        foreach (get_post_types(array('public' => true), 'objects') as $slug => $pt) {
            if ($slug === 'attachment') {
                continue;
            }
            // Core registers 'page' with publicly_queryable = false while pages
            // are very much public content — the same exception the content-type
            // config makes (class-tamrank-content-type-config.php:59).
            if ($pt->publicly_queryable === false && $slug !== 'page') {
                continue;
            }
            $counts = wp_count_posts($slug);
            $total  = 0;
            foreach (TamRank_Meta_CSV::STATUSES as $status) {
                $total += isset($counts->$status) ? (int) $counts->$status : 0;
            }
            $out['post_types'][$slug] = array(
                'label' => isset($pt->labels->name) ? $pt->labels->name : $slug,
                'count' => $total,
            );
        }

        foreach (get_taxonomies(array('public' => true), 'objects') as $slug => $tax) {
            if (in_array($slug, self::INTERNAL_TAXONOMIES, true) || $tax->publicly_queryable === false) {
                continue;
            }
            $count = wp_count_terms(array('taxonomy' => $slug, 'hide_empty' => false));
            $out['taxonomies'][$slug] = array(
                'label' => isset($tax->labels->name) ? $tax->labels->name : $slug,
                'count' => is_wp_error($count) ? 0 : (int) $count,
            );
        }

        // Two taxonomies with the same name (post_tag and WooCommerce's
        // product_tag can both read "Tags") get the post type they belong
        // to after the name, so the export list can tell them apart.
        if (!empty($out['taxonomies'])) {
            $names = array_count_values(array_map(function ($t) { return $t['label']; }, $out['taxonomies']));
            foreach ($out['taxonomies'] as $slug => $t) {
                if ($names[$t['label']] < 2) {
                    continue;
                }
                $tax   = get_taxonomy($slug);
                $owner = ($tax && !empty($tax->object_type)) ? get_post_type_object(reset($tax->object_type)) : null;
                $out['taxonomies'][$slug]['label'] = $t['label'] . ' (' . ($owner && isset($owner->labels->name) ? $owner->labels->name : $slug) . ')';
            }
        }

        return $out;
    }

    /**
     * Send the download headers and stream the file.
     *
     * @param string[] $post_types Selected post type slugs.
     * @param string[] $taxonomies Selected taxonomy slugs.
     * @param string   $set        'all' or 'basic'.
     * @return void
     */
    public static function stream(array $post_types, array $taxonomies, $set = 'all')
    {
        $columns = TamRank_Meta_Fields::export_columns($set);

        self::send_headers('tamrank-seo-meta-' . gmdate('Y-m-d') . '.csv');
        echo "\xEF\xBB\xBF";
        self::notes();
        self::line($columns);

        foreach ($post_types as $post_type) {
            self::stream_posts($post_type, $columns);
        }
        foreach ($taxonomies as $taxonomy) {
            self::stream_terms($taxonomy, $columns);
        }
    }

    /**
     * Stream a one-row example file so the shape is visible before anyone
     * exports anything.
     *
     * @param string $set 'all' or 'basic'.
     * @return void
     */
    public static function template($set = 'all')
    {
        $columns = TamRank_Meta_Fields::export_columns($set);

        self::send_headers('tamrank-seo-meta-template.csv');
        echo "\xEF\xBB\xBF";
        self::notes();
        self::line($columns);

        $example = array(
            'object_type'        => 'post',
            'id'                 => '12',
            'type'               => 'page',
            'url'                => home_url('/example/'),
            'title'              => 'Example page',
            'seo_score'          => '72',
            'meta_title'         => 'Example page | Your site',
            'meta_description'   => 'One sentence that describes the page.',
            'focus_keyword'      => 'example',
            'secondary_keywords' => 'sample|demo',
            'canonical_url'      => '',
            'social_title'       => '',
            'social_description' => '',
            'social_image'       => '',
            'noindex'            => '0',
            'nofollow'           => '0',
            'noarchive'          => '0',
            'nosnippet'          => '0',
            'noimageindex'       => '0',
            'notranslate'        => '0',
            'max_snippet'        => '',
            'max_image_preview'  => 'large',
            'max_video_preview'  => '',
        );

        $row = array();
        foreach ($columns as $column) {
            $row[] = isset($example[$column]) ? $example[$column] : '';
        }
        self::line($row);
    }

    /* ---------------------------------------------------------------- */

    /**
     * The instruction lines at the top of every export and of the example
     * file, so a person or an AI agent who only gets the file knows what to
     * do with it. Always English, whatever the admin language (Sam, 19
     * October): every reader of the file can follow English, and the column
     * names are English too. The (i) panel on the screen stays translated.
     * Each is a one-cell row starting with '#'; the import skips them
     * (TamRank_Meta_CSV_Import::drop_comment_rows()). No semicolons in these
     * texts: tamrank_csv_row() only quotes on a comma, and a semicolon would
     * split the line in a Dutch or German Excel.
     *
     * @return string[]
     */
    public static function note_lines()
    {
        return array(
            '# TamRank SEO meta. Lines that start with # are instructions. TamRank skips them on import.',
            '# Do not change object_type, id or type: TamRank uses them to find the page. url, title and seo_score are only for reference.',
            '# Edit the other columns. An empty cell leaves the field as it is. To clear a field, write [empty].',
            '# Save as CSV UTF-8 and keep the same columns.',
            '# Upload it under TamRank > Settings > Import / Export and check the plan before you apply. You can roll the import back.',
        );
    }

    /**
     * @return void
     */
    private static function notes()
    {
        foreach (self::note_lines() as $note) {
            self::line(array($note));
        }
    }

    /**
     * @param string $filename Download filename.
     * @return void
     */
    private static function send_headers($filename)
    {
        // A stray notice or a theme's whitespace would end up inside the CSV.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
    }

    /**
     * Write one CSV line, guard applied per cell.
     *
     * @param array $fields Cell values.
     * @return void
     */
    private static function line(array $fields)
    {
        $safe = array();
        foreach ($fields as $field) {
            $safe[] = TamRank_Meta_CSV::escape_formula_guard($field);
        }
        echo tamrank_csv_row($safe) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV body, not HTML; every cell went through the formula guard and RFC 4180 quoting above.
        if (function_exists('flush')) {
            flush();
        }
    }

    /**
     * @param string   $post_type Post type slug.
     * @param string[] $columns   Export columns.
     * @return void
     */
    private static function stream_posts($post_type, array $columns)
    {
        global $wpdb;

        $statuses     = TamRank_Meta_CSV::STATUSES;
        $placeholders = implode(',', array_fill(0, count($statuses), '%s'));
        $last_id      = 0;

        while (true) {
            // Keyset pagination on ID: an OFFSET walk gets slower on every page
            // and would re-read rows if anything is written mid-export.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- core posts table; only a runtime-built %s placeholder string is interpolated (one per status, so the replacement count is only known at runtime), all values are prepare() placeholders; streaming export, caching not applicable.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT ID, post_type, post_title FROM {$wpdb->posts}
                     WHERE post_type = %s AND post_status IN ({$placeholders}) AND ID > %d
                     ORDER BY ID ASC LIMIT %d",
                    array_merge(array($post_type), $statuses, array($last_id, self::CHUNK))
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

            if (empty($rows)) {
                return;
            }

            $ids = wp_list_pluck($rows, 'ID');
            // One priming call instead of a get_post() + get_post_meta() storm.
            _prime_post_caches($ids, false, true);

            foreach ($rows as $post) {
                $last_id = (int) $post->ID;

                // An export of every meta field on the site is a data dump; only
                // rows this user may edit belong in it. It also keeps the round
                // trip honest — you never export what you could not import back.
                if (!current_user_can('edit_post', $last_id)) {
                    continue;
                }

                self::line(self::build_row('post', $last_id, $post->post_type, get_permalink($last_id), $post->post_title, $columns));
            }

            // Hand the primed caches back. Without this, an export of 50.000
            // posts keeps every post object and every meta row of the whole site
            // in memory at once — the streaming would be for nothing.
            self::release_post_caches($ids);
        }
    }

    /**
     * @param int[] $ids Post ids primed for one chunk.
     * @return void
     */
    private static function release_post_caches(array $ids)
    {
        foreach ($ids as $id) {
            wp_cache_delete((int) $id, 'posts');
            wp_cache_delete((int) $id, 'post_meta');
        }
    }

    /**
     * @param string   $taxonomy Taxonomy slug.
     * @param string[] $columns  Export columns.
     * @return void
     */
    private static function stream_terms($taxonomy, array $columns)
    {
        global $wpdb;
        $last_id = 0;

        while (true) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- core terms tables; only table identifiers are interpolated, values use prepare() placeholders; streaming export, caching not applicable.
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT t.term_id, t.name, tt.taxonomy
                 FROM {$wpdb->terms} t
                 INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
                 WHERE tt.taxonomy = %s AND t.term_id > %d
                 ORDER BY t.term_id ASC LIMIT %d",
                $taxonomy,
                $last_id,
                self::CHUNK
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

            if (empty($rows)) {
                return;
            }

            $term_ids = wp_list_pluck($rows, 'term_id');
            update_termmeta_cache($term_ids);

            foreach ($rows as $term) {
                $last_id = (int) $term->term_id;
                if (!current_user_can('edit_term', $last_id)) {
                    continue;
                }
                $link = get_term_link($last_id, $term->taxonomy);
                self::line(self::build_row('term', $last_id, $term->taxonomy, is_wp_error($link) ? '' : $link, $term->name, $columns));
            }

            foreach ($term_ids as $id) {
                wp_cache_delete((int) $id, 'term_meta');
            }
        }
    }

    /**
     * @param string   $object_type 'post' or 'term'.
     * @param int      $id          Object id.
     * @param string   $type        Post type or taxonomy slug.
     * @param string   $url         Permalink.
     * @param string   $title       Post title or term name.
     * @param string[] $columns     Export columns.
     * @return array
     */
    private static function build_row($object_type, $id, $type, $url, $title, array $columns)
    {
        $readonly = array(
            'object_type' => $object_type,
            'id'          => (string) $id,
            'type'        => $type,
            'url'         => (string) $url,
            'title'       => (string) $title,
            // Empty without a focus keyword: no score is shown for those pages
            // (tam_rank_post_has_focus_keyword()). Read-only, import ignores it.
            'seo_score'   => ($object_type === 'post' && tam_rank_post_has_focus_keyword((int) $id)) ? (string) get_post_meta($id, '_tam_rank_audit_score', true) : '',
        );

        $row = array();
        foreach ($columns as $column) {
            if (array_key_exists($column, $readonly)) {
                $row[] = $readonly[$column];
                continue;
            }
            $row[] = TamRank_Meta_CSV::read_cell($object_type, $id, $column);
        }
        return $row;
    }
}
