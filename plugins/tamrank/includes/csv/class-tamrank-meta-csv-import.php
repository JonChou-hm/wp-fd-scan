<?php
/**
 * CSV import of SEO meta: plan, execute, roll back.
 *
 * The plan is not an estimate. Parsing resolves every row to the exact set of
 * field => value writes it will perform, stores that resolved plan, and the
 * execution replays it verbatim — so the number on screen and the number of
 * writes cannot drift apart. That is the CSV translation of PRO's change_token
 * (tam-rank-pro/includes/mcp/class-rest-meta.php:232).
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Meta_CSV_Import
{
    /** Header names that identify a row but are never written. */
    const READONLY_HEADERS = array(
        'object_type' => 'object_type',
        'id'          => 'id',
        'post_id'     => 'post_id',
        'term_id'     => 'term_id',
        'type'        => 'type',
        'post_type'   => 'post_type',
        'taxonomy'    => 'taxonomy',
        'url'         => 'url',
        'permalink'   => 'url',
        'link'        => 'url',
        'title'       => 'title',
        'post_title'  => 'title',
        'name'        => 'title',
        'seo_score'   => 'seo_score',
        'score'       => 'seo_score',
    );

    /** Header roles that can carry the object id, in order of preference. */
    const ID_ROLES = array('id', 'post_id', 'term_id');

    /**
     * Header roles whose values can never start with '#': an object type, a
     * numeric id or a type slug. When the first column of the header is one of
     * them, a '#' row between the data rows is an instruction line and is
     * skipped. A file whose first column is free text (a title from another
     * plugin's export) keeps such a row as data, so "#1 tips" stays a title.
     */
    const COMMENT_SAFE_ROLES = array('object_type', 'id', 'post_id', 'term_id', 'type', 'post_type', 'taxonomy');

    /* =====================================================================
     * Plan
     * ================================================================== */

    /**
     * Read a CSV document and resolve it into a plan.
     *
     * @param string $content  Raw file bytes.
     * @param string $filename Original filename, for display only.
     * @return array|WP_Error
     */
    public static function build_plan($content, $filename)
    {
        // Excel writes a BOM; every parser downstream would read it as part of
        // the first header cell.
        if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
            $content = substr($content, 3);
        }

        if ($content === '' || trim($content) === '') {
            return new WP_Error('empty', tamrank__('csv_err_empty', 'This file is empty.'));
        }

        // A file saved as ANSI/Latin-1 has to be named, not guessed at: silently
        // converting turns one wrong byte into a wrong meta description on
        // hundreds of pages.
        if (!self::is_utf8($content)) {
            return new WP_Error('encoding', tamrank__('csv_err_encoding', 'This file is not saved as UTF-8, so accented characters would arrive damaged. Save it again from your spreadsheet as "CSV UTF-8" and try once more.'));
        }

        // The export opens with '#' instruction lines (export_notes()); the
        // header is the first line that is not one of them, and it decides
        // the delimiter.
        $delimiter = TamRank_Meta_CSV::sniff_delimiter(self::header_line($content));

        $rows = TamRank_Meta_CSV::parse_rows($content, $delimiter);
        $rows = array_values(array_filter($rows, array(__CLASS__, 'row_has_content')));
        $rows = self::drop_comment_rows($rows);

        if (count($rows) < 2) {
            return new WP_Error('no_rows', tamrank__('csv_err_no_rows', 'This file has a header but no rows underneath it.'));
        }

        $header = array_shift($rows);
        $map    = self::map_header($header);

        if (empty($map['columns']) && !self::has_id_column($map)) {
            return new WP_Error('no_header', tamrank__('csv_err_no_header', 'The first line of this file does not look like a header: no column matches a field TamRank knows. Download the example file to see the expected columns.'));
        }
        if (!self::has_id_column($map)) {
            return new WP_Error('no_id_column', tamrank__('csv_err_no_id_column', 'This file has no "id" column. TamRank matches rows on the WordPress id, because a slug or a URL is not unique and changes.'));
        }
        if (empty($map['columns'])) {
            return new WP_Error('no_fields', tamrank__('csv_err_no_fields', 'This file has an id column but no field TamRank can write. Nothing would happen.'));
        }

        $plan = array(
            'filename'          => $filename,
            'created'           => time(),
            'delimiter'         => $delimiter,
            'total_rows'        => count($rows),
            'identical'         => 0,
            'skipped'           => array('no_id' => 0, 'not_found' => 0, 'type_mismatch' => 0, 'no_permission' => 0),
            'field_counts'      => array(),
            'invalid_cells'     => array(),
            'not_applicable'    => array(),
            'unknown_columns'   => $map['unknown'],
            'alias_columns'     => $map['aliases'],
            'readonly_columns'  => array_values(array_unique($map['readonly_seen'])),
            'rows'              => array(),
            'preview'           => array(),
        );

        foreach ($rows as $row) {
            $resolved = self::resolve_object($row, $map);
            if (isset($resolved['skip'])) {
                $plan['skipped'][$resolved['skip']]++;
                continue;
            }

            $object_type = $resolved['object_type'];
            $id          = $resolved['id'];
            $changes     = array();
            $before      = array();

            foreach ($map['columns'] as $index => $column) {
                $cell = isset($row[$index]) ? $row[$index] : '';

                if (!self::column_applies($column, $object_type)) {
                    if (trim(TamRank_Meta_CSV::unescape_formula_guard($cell)) !== '') {
                        self::bump($plan['not_applicable'], $column);
                    }
                    continue;
                }

                $parsed = TamRank_Meta_CSV::parse_cell($column, $cell);
                if ($parsed['status'] === 'skip') {
                    continue;
                }
                if ($parsed['status'] === 'invalid') {
                    self::bump($plan['invalid_cells'], $column);
                    continue;
                }

                $current = TamRank_Meta_CSV::read_cell($object_type, $id, $column);
                if ($current === TamRank_Meta_CSV::value_to_cell($column, $parsed['value'])) {
                    continue;
                }

                $changes[$column] = $parsed['value'];
                $before[$column]  = $current;
            }

            if (empty($changes)) {
                $plan['identical']++;
                self::release_caches($object_type, $id);
                continue;
            }

            foreach (array_keys($changes) as $column) {
                self::bump($plan['field_counts'], $column);
            }

            $plan['rows'][] = array(
                't' => $object_type,
                'i' => $id,
                'f' => $changes,
            );

            // Reading a row primes WordPress' object cache with that post or term
            // and all of its meta. Over thousands of rows that cache, not the
            // plan, is what grows — so hand it back once the row is resolved.
            self::release_caches($object_type, $id);

            if (count($plan['preview']) < TamRank_Meta_CSV::PREVIEW_ROWS) {
                $plan['preview'][] = array(
                    'label'  => $resolved['label'],
                    'type'   => $resolved['type'],
                    'id'     => $id,
                    'fields' => self::preview_fields($changes, $before),
                );
            }
        }

        $plan['changed_rows'] = count($plan['rows']);
        $plan['token']        = wp_hash(wp_json_encode($plan['rows']) . $plan['created']);

        return $plan;
    }

    /**
     * Whether a cell or a raw line is an instruction line: it starts with '#',
     * also when a spreadsheet wrapped it in quotes or put spaces before it.
     *
     * @param string $text First cell, or a raw line.
     * @return bool
     */
    public static function is_comment($text)
    {
        $text = ltrim((string) $text);
        if (isset($text[0]) && $text[0] === '"') {
            $text = ltrim(substr($text, 1));
        }
        return isset($text[0]) && $text[0] === '#';
    }

    /**
     * The first non-empty line that is not an instruction line.
     *
     * @param string $content File content, BOM stripped.
     * @return string
     */
    private static function header_line($content)
    {
        foreach (preg_split('/\r\n|\r|\n/', $content) as $line) {
            if (trim($line) === '' || self::is_comment($line)) {
                continue;
            }
            return $line;
        }
        return '';
    }

    /**
     * Drop the '#' instruction rows: every one before the header, and the
     * ones between data rows when the header's first column can never hold a
     * '#' value (COMMENT_SAFE_ROLES). A '#' in any other column is data.
     *
     * @param array $rows Parsed rows without empty ones.
     * @return array
     */
    public static function drop_comment_rows(array $rows)
    {
        while (!empty($rows) && self::is_comment(isset($rows[0][0]) ? $rows[0][0] : '')) {
            array_shift($rows);
        }
        if (empty($rows)) {
            return $rows;
        }

        $first = TamRank_Meta_CSV::normalize_header(isset($rows[0][0]) ? $rows[0][0] : '');
        $role  = isset(self::READONLY_HEADERS[$first]) ? self::READONLY_HEADERS[$first] : '';
        if (!in_array($role, self::COMMENT_SAFE_ROLES, true)) {
            return $rows;
        }

        $header = array_shift($rows);
        $data   = array();
        foreach ($rows as $row) {
            if (!self::is_comment(isset($row[0]) ? $row[0] : '')) {
                $data[] = $row;
            }
        }
        array_unshift($data, $header);
        return $data;
    }

    /**
     * @param array $row Parsed row.
     * @return bool
     */
    public static function row_has_content(array $row)
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Work out what every header cell means.
     *
     * @param array $header Header row.
     * @return array{columns:array<int,string>,readonly:array<string,int>,unknown:string[],aliases:array<string,string>,readonly_seen:string[]}
     */
    private static function map_header(array $header)
    {
        $editable = TamRank_Meta_Fields::editable();

        // Alias keys go through the same normalisation as the header cells:
        // normalize_header() trims the leading underscore of _yoast_wpseo_title,
        // so the raw key would never match.
        $aliases = array();
        foreach (TamRank_Meta_Fields::aliases() as $foreign => $target) {
            $aliases[TamRank_Meta_CSV::normalize_header($foreign)] = $target;
        }

        $map = array(
            'columns'       => array(),
            'readonly'      => array(),
            'unknown'       => array(),
            'aliases'       => array(),
            'readonly_seen' => array(),
        );

        foreach ($header as $index => $raw) {
            $name = TamRank_Meta_CSV::normalize_header($raw);
            if ($name === '') {
                continue;
            }

            if (isset(self::READONLY_HEADERS[$name])) {
                $role = self::READONLY_HEADERS[$name];
                // First column wins: a file with both `id` and `post_id` uses the
                // leftmost, so a duplicate cannot silently change the matching.
                if (!isset($map['readonly'][$role])) {
                    $map['readonly'][$role] = $index;
                }
                $map['readonly_seen'][] = $name;
                continue;
            }

            if (isset($editable[$name])) {
                $map['columns'][$index] = $name;
                continue;
            }

            if (isset($aliases[$name])) {
                $target = $aliases[$name];
                // A file carrying both `meta_title` and `rank_math_title` keeps the
                // native column; the alias is reported, not applied twice.
                if (!in_array($target, $map['columns'], true)) {
                    $map['columns'][$index]   = $target;
                    $map['aliases'][$raw]     = $target;
                    continue;
                }
            }

            $map['unknown'][] = (string) $raw;
        }

        $map['unknown'] = array_values(array_unique($map['unknown']));
        return $map;
    }

    /**
     * Decide which object a row points at, or why it cannot be used.
     *
     * Never creates anything: a meta import that can create posts is a content
     * importer, and a typo in an id column would then litter the site.
     *
     * @param array $row Parsed row.
     * @param array $map Header map.
     * @return array
     */
    private static function resolve_object(array $row, array $map)
    {
        $cell = static function ($role) use ($row, $map) {
            if (!isset($map['readonly'][$role])) {
                return '';
            }
            $index = $map['readonly'][$role];
            return isset($row[$index]) ? trim((string) $row[$index]) : '';
        };

        // SEOPress-shaped files carry id, post_type AND taxonomy, with the
        // irrelevant one empty per row. So the id is the first role that has a
        // value on THIS row, not the first column in the header.
        $id       = '';
        $id_role  = '';
        foreach (self::ID_ROLES as $role) {
            $value = $cell($role);
            if ($value !== '') {
                $id      = $value;
                $id_role = $role;
                break;
            }
        }

        if ($id === '' || !ctype_digit($id) || (int) $id <= 0) {
            return array('skip' => 'no_id');
        }
        $id = (int) $id;

        $post_type_cell = $cell('post_type');
        $taxonomy_cell  = $cell('taxonomy');
        $type_cell      = $cell('type');
        $declared_type  = $type_cell !== '' ? $type_cell : ($post_type_cell !== '' ? $post_type_cell : $taxonomy_cell);

        $object_type = strtolower($cell('object_type'));
        if ($object_type !== 'post' && $object_type !== 'term') {
            if ($taxonomy_cell !== '' || $id_role === 'term_id') {
                $object_type = 'term';
            } elseif ($post_type_cell !== '') {
                $object_type = 'post';
            } elseif ($declared_type !== '' && taxonomy_exists($declared_type) && !post_type_exists($declared_type)) {
                $object_type = 'term';
            } else {
                $object_type = 'post';
            }
        }

        if ($object_type === 'term') {
            $term = get_term($id);
            if (!$term || is_wp_error($term)) {
                return array('skip' => 'not_found');
            }
            if ($declared_type !== '' && $declared_type !== $term->taxonomy) {
                return array('skip' => 'type_mismatch');
            }
            if (!current_user_can('edit_term', $id)) {
                return array('skip' => 'no_permission');
            }
            return array('object_type' => 'term', 'id' => $id, 'type' => $term->taxonomy, 'label' => $term->name);
        }

        $post = get_post($id);
        if (!$post || $post->post_status === 'trash' || $post->post_status === 'auto-draft') {
            return array('skip' => 'not_found');
        }
        if ($declared_type !== '' && $declared_type !== $post->post_type) {
            return array('skip' => 'type_mismatch');
        }
        if (!current_user_can('edit_post', $id)) {
            return array('skip' => 'no_permission');
        }
        return array('object_type' => 'post', 'id' => $id, 'type' => $post->post_type, 'label' => $post->post_title);
    }

    /**
     * Drop the object caches one row primed.
     *
     * @param string $object_type 'post' or 'term'.
     * @param int    $id          Object id.
     * @return void
     */
    private static function release_caches($object_type, $id)
    {
        if ($object_type === 'term') {
            wp_cache_delete($id, 'term_meta');
            return;
        }
        wp_cache_delete($id, 'posts');
        wp_cache_delete($id, 'post_meta');
    }

    /**
     * @param array $map Header map.
     * @return bool
     */
    private static function has_id_column(array $map)
    {
        foreach (self::ID_ROLES as $role) {
            if (isset($map['readonly'][$role])) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string $column      Column name.
     * @param string $object_type 'post' or 'term'.
     * @return bool
     */
    private static function column_applies($column, $object_type)
    {
        $fields = TamRank_Meta_Fields::editable();
        return isset($fields[$column]) && in_array($object_type, $fields[$column]['objects'], true);
    }

    /**
     * @param array $counts Counter map, modified in place.
     * @param string $key   Key.
     * @return void
     */
    private static function bump(array &$counts, $key)
    {
        $counts[$key] = isset($counts[$key]) ? $counts[$key] + 1 : 1;
    }

    /**
     * @param array $changes field => new value.
     * @param array $before  field => current CSV text.
     * @return array
     */
    private static function preview_fields(array $changes, array $before)
    {
        $labels = TamRank_Meta_Fields::labels();
        $out    = array();
        foreach ($changes as $column => $value) {
            $out[] = array(
                'label' => isset($labels[$column]) ? $labels[$column] : $column,
                'from'  => isset($before[$column]) ? $before[$column] : '',
                'to'    => TamRank_Meta_CSV::value_to_cell($column, $value),
            );
        }
        return $out;
    }

    /* =====================================================================
     * Plan storage
     * ================================================================== */

    /**
     * @param array $plan Plan.
     * @return void
     */
    public static function store_plan(array $plan)
    {
        set_transient(TamRank_Meta_CSV::PLAN_TRANSIENT . get_current_user_id(), $plan, TamRank_Meta_CSV::PLAN_TTL);
        delete_transient(TamRank_Meta_CSV::RUN_TRANSIENT . get_current_user_id());
    }

    /**
     * @return array|false
     */
    public static function get_plan()
    {
        return get_transient(TamRank_Meta_CSV::PLAN_TRANSIENT . get_current_user_id());
    }

    /**
     * @return void
     */
    public static function forget_plan()
    {
        delete_transient(TamRank_Meta_CSV::PLAN_TRANSIENT . get_current_user_id());
        delete_transient(TamRank_Meta_CSV::RUN_TRANSIENT . get_current_user_id());
    }

    /* =====================================================================
     * Execution
     * ================================================================== */

    /**
     * Execute one batch of the stored plan.
     *
     * @param string $token  Token the client was shown.
     * @param int    $offset Row offset into the plan.
     * @return array|WP_Error
     */
    public static function run_batch($token, $offset)
    {
        $plan = self::get_plan();
        if (!is_array($plan) || empty($plan['rows'])) {
            return new WP_Error('no_plan', tamrank__('csv_err_no_plan', 'The plan has expired. Choose the file again so you can see what will change.'));
        }
        if (!hash_equals((string) $plan['token'], (string) $token)) {
            return new WP_Error('stale_plan', tamrank__('csv_err_stale_plan', 'This plan is no longer the one on screen. Choose the file again.'));
        }

        $user_key = TamRank_Meta_CSV::RUN_TRANSIENT . get_current_user_id();
        $run      = get_transient($user_key);
        if (!is_array($run)) {
            $run = array('rows' => 0, 'fields' => array(), 'failed' => array());
        }

        $slice    = array_slice($plan['rows'], (int) $offset, TamRank_Meta_CSV::BATCH_SIZE);
        $rescore  = array();
        $keywords = array();

        foreach ($slice as $entry) {
            $object_type = $entry['t'];
            $id          = (int) $entry['i'];

            // The capability was checked while planning; a role can change in
            // between, and the plan may not become a way around that.
            $allowed = ($object_type === 'term')
                ? current_user_can('edit_term', $id)
                : current_user_can('edit_post', $id);
            if (!$allowed) {
                self::bump($run['failed'], 'no_permission');
                continue;
            }

            // Backup first, and only write when it really landed: a request
            // that stops halfway through the row, or a backup write that
            // fails, must never leave a change the rollback cannot undo.
            $backup = TamRank_Meta_CSV::backup_for($object_type, $id, array_keys($entry['f']));
            if (!empty($backup) && !self::store_backup($object_type, $id, $backup)) {
                foreach (array_keys($entry['f']) as $column) {
                    self::bump($run['failed'], $column);
                }
                continue;
            }

            $before = array_keys($backup);
            foreach ($entry['f'] as $column => $value) {
                if (TamRank_Meta_CSV::write_cell($object_type, $id, $column, $value, $backup)) {
                    self::bump($run['fields'], $column);
                } else {
                    self::bump($run['failed'], $column);
                }
            }

            // write_cell() remembers what it touches too; anything it found
            // that backup_for() did not foresee is stored as well.
            if (array_diff(array_keys($backup), $before)) {
                self::store_backup($object_type, $id, $backup);
            }

            $run['rows']++;
            if ($object_type === 'post') {
                $rescore[] = $id;
                if (self::touches_keywords(array_keys($backup))) {
                    $keywords[] = $id;
                }
            }
        }

        self::rescore($rescore, $keywords);

        $next = (int) $offset + count($slice);
        $done = $next >= count($plan['rows']) || empty($slice);

        set_transient($user_key, $run, TamRank_Meta_CSV::PLAN_TTL);

        if ($done && empty($run['recorded'])) {
            $run['recorded'] = 1;
            set_transient($user_key, $run, TamRank_Meta_CSV::PLAN_TTL);
            self::record_backup_info($plan, $run);

            /**
             * Fires once after a CSV import has finished its last batch.
             *
             * The import writes meta directly (no save_post), so this is the
             * one moment a listener can record the import as a whole. Fires
             * once per import: the 'recorded' flag above guards a repeated
             * last batch.
             *
             * @since 1.3.12
             *
             * @param array $summary {
             *     @type int    $rows     Rows written.
             *     @type array  $fields   Changed cells per column, e.g. array('meta_title' => 35).
             *     @type string $filename Name of the imported file.
             *     @type int    $time     Unix timestamp of the end of the import.
             * }
             */
            do_action('tamrank_meta_csv_import_done', array(
                'rows'     => (int) $run['rows'],
                'fields'   => $run['fields'],
                'filename' => (string) $plan['filename'],
                'time'     => time(),
            ));
        }

        return array(
            'processed'   => count($slice),
            'next_offset' => $next,
            'total'       => count($plan['rows']),
            'done'        => $done,
            'rows'        => $run['rows'],
            'fields'      => $run['fields'],
            'failed'      => $run['failed'],
        );
    }

    /**
     * Merge this row's pre-import values into the object's backup.
     *
     * Same merge rule as the migrators: an existing entry wins, so a second
     * import cannot erase what the first recorded.
     *
     * @param string $object_type 'post' or 'term'.
     * @param int    $id          Object id.
     * @param array  $backup      meta key => {e,v}.
     * @return bool True when every key of $backup is in the stored backup.
     */
    private static function store_backup($object_type, $id, array $backup)
    {
        $meta_type = ($object_type === 'term') ? 'term' : 'post';
        $existing  = get_metadata($meta_type, $id, TamRank_Meta_CSV::BACKUP_KEY, true);
        $keys      = array_keys($backup);
        if (is_array($existing)) {
            $backup = array_merge($backup, $existing);
        }
        // Slashed because update_metadata() unslashes: a backed-up C:\Tools must
        // come back as C:\Tools.
        update_metadata($meta_type, $id, TamRank_Meta_CSV::BACKUP_KEY, wp_slash($backup));

        // Read back instead of trusting the return value: update_metadata()
        // also returns false when the stored backup already was this one.
        wp_cache_delete($id, $meta_type . '_meta');
        $stored = get_metadata($meta_type, $id, TamRank_Meta_CSV::BACKUP_KEY, true);
        return is_array($stored) && !array_diff($keys, array_keys($stored));
    }

    /**
     * Recalculate the derived scores of the posts that were touched.
     *
     * update_meta_score() also refreshes the total (class-tamrank-score-service.php:104).
     * The content score reads the focus and secondary keywords, so a post where
     * one of those changed is queued for the full refresh; the analyzer itself
     * never runs inside the import request, and the queue runs in bounded steps.
     *
     * @param int[] $post_ids    Post ids.
     * @param int[] $keyword_ids Post ids whose keywords changed.
     * @return void
     */
    private static function rescore(array $post_ids, array $keyword_ids = array())
    {
        if (empty($post_ids) || !class_exists('TamRank_Score_Service')) {
            return;
        }
        $service = TamRank_Score_Service::get_instance();
        foreach (array_unique($post_ids) as $post_id) {
            $service->update_meta_score((int) $post_id);
        }
        $service->queue_refresh($keyword_ids);
    }

    /**
     * Whether a set of meta keys includes a keyword the content score reads.
     *
     * @param string[] $meta_keys Meta keys.
     * @return bool
     */
    private static function touches_keywords(array $meta_keys)
    {
        $fields = TamRank_Meta_Fields::editable();
        return (bool) array_intersect($meta_keys, array($fields['focus_keyword']['key'], $fields['secondary_keywords']['key']));
    }

    /**
     * @param array $plan Plan.
     * @param array $run  Run counters.
     * @return void
     */
    private static function record_backup_info(array $plan, array $run)
    {
        $info = get_option(TamRank_Meta_CSV::BACKUP_OPTION, array());
        if (!is_array($info) || empty($info['created'])) {
            $info = array(
                'created'  => time(),
                'filename' => $plan['filename'],
                'rows'     => 0,
                'imports'  => 0,
            );
        }
        $info['rows']    = (int) $info['rows'] + (int) $run['rows'];
        $info['imports'] = (int) $info['imports'] + 1;
        $info['last']    = time();
        $info['last_filename'] = $plan['filename'];
        update_option(TamRank_Meta_CSV::BACKUP_OPTION, $info, false);
    }

    /* =====================================================================
     * Backup and rollback
     * ================================================================== */

    /**
     * How much there is to roll back.
     *
     * @return array{posts:int,terms:int,total:int,info:array}
     */
    public static function backup_info()
    {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- core meta tables; only the table identifiers are interpolated, the meta key uses a prepare() placeholder; admin-context count, caching not applicable.
        $posts = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s",
            TamRank_Meta_CSV::BACKUP_KEY
        ));
        $terms = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT term_id) FROM {$wpdb->termmeta} WHERE meta_key = %s",
            TamRank_Meta_CSV::BACKUP_KEY
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $info = get_option(TamRank_Meta_CSV::BACKUP_OPTION, array());

        return array(
            'posts' => $posts,
            'terms' => $terms,
            'total' => $posts + $terms,
            'info'  => is_array($info) ? $info : array(),
        );
    }

    /**
     * Restore one batch and drop its backup rows.
     *
     * Drains from the start, like TamRank_Rollback::run_batch() does: each pass
     * removes the marker it just restored, so the set shrinks under the query
     * and an advancing offset would skip half of what is left.
     *
     * @param bool $restore False to throw the backup away without restoring.
     * @return array
     */
    public static function rollback_batch($restore = true)
    {
        global $wpdb;

        $rescore  = array();
        $keywords = array();
        $done_n   = 0;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- core meta tables; only table identifiers are interpolated, values use prepare() placeholders; admin-context batch, caching not applicable.
        $post_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id ASC LIMIT %d",
            TamRank_Meta_CSV::BACKUP_KEY,
            TamRank_Meta_CSV::BATCH_SIZE
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        foreach ($post_ids as $post_id) {
            $post_id = (int) $post_id;
            if ($restore) {
                $backup = get_post_meta($post_id, TamRank_Meta_CSV::BACKUP_KEY, true);
                if (is_array($backup) && self::touches_keywords(array_keys($backup))) {
                    $keywords[] = $post_id;
                }
                self::restore_object('post', $post_id);
                $rescore[] = $post_id;
            }
            delete_post_meta($post_id, TamRank_Meta_CSV::BACKUP_KEY);
            $done_n++;
        }

        if (empty($post_ids)) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- core meta tables; only table identifiers are interpolated, values use prepare() placeholders; admin-context batch, caching not applicable.
            $term_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s ORDER BY term_id ASC LIMIT %d",
                TamRank_Meta_CSV::BACKUP_KEY,
                TamRank_Meta_CSV::BATCH_SIZE
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

            foreach ($term_ids as $term_id) {
                $term_id = (int) $term_id;
                if ($restore) {
                    self::restore_object('term', $term_id);
                }
                delete_term_meta($term_id, TamRank_Meta_CSV::BACKUP_KEY);
                $done_n++;
            }

            if (empty($term_ids)) {
                delete_option(TamRank_Meta_CSV::BACKUP_OPTION);
                if ($restore) {
                    /**
                     * Fires once after a CSV import has been rolled back.
                     *
                     * Like the import, the rollback writes meta directly (no
                     * save_post), so this is the moment a listener such as the
                     * sitemap cache learns that noindex and canonical may differ.
                     *
                     * @since 1.3.12
                     */
                    do_action('tamrank_meta_csv_rollback_done');
                }
                return array('processed' => 0, 'done' => true);
            }
        }

        self::rescore($rescore, $keywords);

        return array('processed' => $done_n, 'done' => false);
    }

    /**
     * Put every remembered meta key of one object back exactly as it was.
     *
     * Writes the stored bytes directly instead of going through the field
     * writers: a restore must reproduce the original row, not a re-sanitized
     * version of it. A key that had no row is deleted again, so "absent" and
     * "present but empty" stay apart.
     *
     * @param string $object_type 'post' or 'term'.
     * @param int    $id          Object id.
     * @return void
     */
    private static function restore_object($object_type, $id)
    {
        $meta_type = ($object_type === 'term') ? 'term' : 'post';
        $backup    = get_metadata($meta_type, $id, TamRank_Meta_CSV::BACKUP_KEY, true);
        if (!is_array($backup)) {
            return;
        }

        foreach ($backup as $meta_key => $entry) {
            if ($meta_key === TamRank_Meta_CSV::BACKUP_KEY) {
                continue;
            }
            if (!is_array($entry) || !array_key_exists('e', $entry)) {
                continue;
            }
            if (empty($entry['e'])) {
                delete_metadata($meta_type, $id, $meta_key);
            } else {
                update_metadata($meta_type, $id, $meta_key, wp_slash($entry['v']));
            }
        }
    }

    /* =====================================================================
     * Helpers
     * ================================================================== */

    /**
     * @param string $content File bytes.
     * @return bool
     */
    private static function is_utf8($content)
    {
        if (function_exists('mb_check_encoding')) {
            return mb_check_encoding($content, 'UTF-8');
        }
        // preg with /u fails on invalid UTF-8, which is exactly the test.
        return (bool) preg_match('//u', $content);
    }
}
