<?php
/**
 * CSV import/export of SEO meta — the engine.
 *
 * Four jobs, one class so they can never drift apart:
 *   1. read/write one field of one object (posts and terms share the meta keys)
 *   2. parse a CSV that Excel wrote (BOM, semicolons, CRLF inside a cell)
 *   3. turn a parsed file into a plan, and execute exactly that plan
 *   4. keep a per-object backup so the import can be rolled back
 *
 * Deliberately NOT shared with the migration wizard: TamRank_Rollback drains
 * every row with key `_tamrank_migration_backup`, so sharing that key would make
 * "Roll back migration" undo a CSV import as well (and vice versa). Same
 * pattern, own key.
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Meta_CSV
{
    /** Rows written per AJAX batch — the size the migration wizard has proven. */
    const BATCH_SIZE = 50;

    /** Own backup key. Never `_tamrank_migration_backup`. */
    const BACKUP_KEY = '_tamrank_csv_backup';

    /** Small option describing the backup, for the rollback card copy. */
    const BACKUP_OPTION = 'tamrank_csv_backup_info';

    /** Transient prefix for the parsed plan (per user). */
    const PLAN_TRANSIENT = 'tamrank_csv_plan_';

    /** Transient prefix for the running counters of an execution. */
    const RUN_TRANSIENT = 'tamrank_csv_run_';

    /** How long a parsed plan stays valid. */
    const PLAN_TTL = 3600;

    /** Hard ceiling on the uploaded file, independent of php.ini. */
    const MAX_BYTES = 8388608; // 8 MB

    /** Rows shown as a before/after diff in the plan. */
    const PREVIEW_ROWS = 20;

    /** Post statuses an export walks. Trash and auto-drafts stay out. */
    const STATUSES = array('publish', 'future', 'draft', 'pending', 'private');

    /* =====================================================================
     * 1. Reading and writing one field
     * ================================================================== */

    /**
     * Raw stored value plus whether the meta row exists at all.
     *
     * The existence flag is what makes a byte-identical rollback possible: an
     * absent row and a row holding '' both read back as '', but restoring the
     * wrong one leaves a difference in the database.
     *
     * @param string $object_type 'post' or 'term'.
     * @param int    $id          Object id.
     * @param string $meta_key    Meta key.
     * @return array{e:int,v:mixed}
     */
    public static function read_raw($object_type, $id, $meta_key)
    {
        $meta_type = ($object_type === 'term') ? 'term' : 'post';
        $exists    = metadata_exists($meta_type, $id, $meta_key);
        $value     = $exists ? get_metadata($meta_type, $id, $meta_key, true) : null;
        return array('e' => $exists ? 1 : 0, 'v' => $value);
    }

    /**
     * The canonical CSV text for one column of one object.
     *
     * This is the value the export writes AND the value the plan compares
     * against, so "export, import unchanged" can only ever mean zero changes.
     *
     * @param string $object_type 'post' or 'term'.
     * @param int    $id          Object id.
     * @param string $column      Column name.
     * @return string
     */
    public static function read_cell($object_type, $id, $column)
    {
        $fields = TamRank_Meta_Fields::editable();
        if (!isset($fields[$column])) {
            return '';
        }
        $def   = $fields[$column];
        if (!in_array($object_type, $def['objects'], true)) {
            return '';
        }
        $stored = self::read_raw($object_type, $id, $def['key']);
        $value  = $stored['v'];

        switch ($def['type']) {
            case 'bool':
                return !empty($value) ? '1' : '0';

            case 'list':
                if (!is_array($value)) {
                    return '';
                }
                return implode(TamRank_Meta_Fields::LIST_SEPARATOR, array_map('strval', $value));

            case 'robots_int':
            case 'robots_enum':
                // Re-sanitize on read, exactly like tamrank_get_robots_directive_values()
                // does, so the CSV shows what the robots tag would actually say.
                return tamrank_sanitize_robots_value($column, $value);

            default:
                return (string) $value;
        }
    }

    /**
     * Turn one CSV cell into a typed value for one column.
     *
     * @param string $column Column name.
     * @param string $raw    Raw cell text, straight from the parser.
     * @return array{status:string,value:mixed} status = skip | set | invalid
     */
    public static function parse_cell($column, $raw)
    {
        $fields = TamRank_Meta_Fields::editable();
        if (!isset($fields[$column])) {
            return array('status' => 'skip', 'value' => null);
        }
        $type = $fields[$column]['type'];

        $raw = self::unescape_formula_guard((string) $raw);

        // An empty cell means "leave this field alone" (§2.C rule 6).
        if (trim($raw) === '') {
            return array('status' => 'skip', 'value' => null);
        }

        // The sentinel is the only way to empty a field from a spreadsheet.
        if (in_array(strtolower(trim($raw)), TamRank_Meta_Fields::empty_sentinels(), true)) {
            switch ($type) {
                case 'bool':
                    return array('status' => 'set', 'value' => false);
                case 'list':
                    return array('status' => 'set', 'value' => array());
                default:
                    return array('status' => 'set', 'value' => '');
            }
        }

        switch ($type) {
            case 'bool':
                $t = strtolower(trim($raw));
                if (in_array($t, array('1', 'true', 'yes', 'y', 'ja', 'oui', 'on', 'x'), true)) {
                    return array('status' => 'set', 'value' => true);
                }
                if (in_array($t, array('0', 'false', 'no', 'n', 'nee', 'nein', 'non', 'off', '-'), true)) {
                    return array('status' => 'set', 'value' => false);
                }
                return array('status' => 'invalid', 'value' => null);

            case 'list':
                $parts = explode(TamRank_Meta_Fields::LIST_SEPARATOR, $raw);
                $parts = array_map('sanitize_text_field', $parts);
                $parts = array_values(array_filter(array_map('trim', $parts), 'strlen'));
                return array('status' => 'set', 'value' => array_slice($parts, 0, 4));

            case 'robots_int':
                $t = trim($raw);
                if (!preg_match('/^-?\d+$/', $t) || (int) $t < -1) {
                    return array('status' => 'invalid', 'value' => null);
                }
                return array('status' => 'set', 'value' => (string) (int) $t);

            case 'robots_enum':
                $t = sanitize_key(trim($raw));
                if (!in_array($t, tamrank_robots_image_preview_values(), true)) {
                    return array('status' => 'invalid', 'value' => null);
                }
                return array('status' => 'set', 'value' => $t);

            case 'textarea':
                // Own titles and descriptions may hold %date% / %category%.
                if ($column === 'meta_description') {
                    return array('status' => 'set', 'value' => tamrank_sanitize_meta_text($raw, true));
                }
                return array('status' => 'set', 'value' => sanitize_textarea_field($raw));

            case 'url':
                $url = esc_url_raw(trim($raw));
                if ($url === '') {
                    return array('status' => 'invalid', 'value' => null);
                }
                return array('status' => 'set', 'value' => $url);

            case 'text':
            default:
                if ($column === 'meta_title') {
                    return array('status' => 'set', 'value' => tamrank_sanitize_meta_text($raw, false));
                }
                return array('status' => 'set', 'value' => sanitize_text_field($raw));
        }
    }

    /**
     * The canonical CSV text a parsed value would produce once stored.
     *
     * Comparing this against read_cell() is what makes the plan honest: both
     * sides of the comparison are in the same representation.
     *
     * @param string $column Column name.
     * @param mixed  $value  Parsed value.
     * @return string
     */
    public static function value_to_cell($column, $value)
    {
        $fields = TamRank_Meta_Fields::editable();
        $type   = isset($fields[$column]) ? $fields[$column]['type'] : 'text';

        switch ($type) {
            case 'bool':
                return $value ? '1' : '0';
            case 'list':
                return implode(TamRank_Meta_Fields::LIST_SEPARATOR, (array) $value);
            default:
                return (string) $value;
        }
    }

    /**
     * Write one parsed value, recording what was there first.
     *
     * @param string $object_type 'post' or 'term'.
     * @param int    $id          Object id.
     * @param string $column      Column name.
     * @param mixed  $value       Parsed value.
     * @param array  $backup      Backup map, keyed by meta key, extended in place.
     * @return bool True when the stored value now reads back as intended.
     */
    public static function write_cell($object_type, $id, $column, $value, array &$backup)
    {
        // update_metadata() unslashes what it gets, as it expects slashed form
        // input. CSV values are already plain text, so every write below slashes
        // first; without that C:\Tools would be stored as C:Tools.
        $fields = TamRank_Meta_Fields::editable();
        if (!isset($fields[$column])) {
            return false;
        }
        $def       = $fields[$column];
        $meta_type = ($object_type === 'term') ? 'term' : 'post';

        self::remember($backup, $object_type, $id, $def['key']);

        switch ($def['type']) {
            case 'bool':
                if ($value) {
                    update_metadata($meta_type, $id, $def['key'], 1);
                } else {
                    delete_metadata($meta_type, $id, $def['key']);
                }
                break;

            case 'list':
                // The enabled flag is a side effect of writing this column, so it
                // is remembered too — otherwise a rollback would leave the meta box
                // showing the wrong state.
                if ($meta_type === 'post') {
                    self::remember($backup, $object_type, $id, '_tamrank_secondary_keywords_enabled');
                }
                if (empty($value)) {
                    delete_metadata($meta_type, $id, $def['key']);
                    if ($meta_type === 'post') {
                        update_metadata($meta_type, $id, '_tamrank_secondary_keywords_enabled', '0');
                    }
                } else {
                    update_metadata($meta_type, $id, $def['key'], wp_slash(array_values((array) $value)));
                    if ($meta_type === 'post') {
                        update_metadata($meta_type, $id, '_tamrank_secondary_keywords_enabled', '1');
                    }
                }
                break;

            default:
                // Clearing removes the row instead of storing an empty string: both
                // read back as '', and an empty row is a leftover nobody can see.
                if ((string) $value === '') {
                    delete_metadata($meta_type, $id, $def['key']);
                } else {
                    update_metadata($meta_type, $id, $def['key'], wp_slash($value));
                }
                break;
        }

        // Read back. The plan promised a number; only a value that really landed
        // is allowed to count towards it.
        return self::read_cell($object_type, $id, $column) === self::value_to_cell($column, $value);
    }

    /**
     * The backup of every meta key that write_cell() will touch for these
     * columns, read before anything is written.
     *
     * The importer stores this first, so a request that stops halfway through
     * a row never leaves a changed field without its original.
     *
     * @param string $object_type 'post' or 'term'.
     * @param int    $id          Object id.
     * @param array  $columns     Column names about to be written.
     * @return array Backup map, keyed by meta key.
     */
    public static function backup_for($object_type, $id, array $columns)
    {
        $fields = TamRank_Meta_Fields::editable();
        $backup = array();
        foreach ($columns as $column) {
            if (!isset($fields[$column])) {
                continue;
            }
            self::remember($backup, $object_type, $id, $fields[$column]['key']);
            // Same side effect as write_cell(): the list column flips the flag.
            if ($fields[$column]['type'] === 'list' && $object_type !== 'term') {
                self::remember($backup, $object_type, $id, '_tamrank_secondary_keywords_enabled');
            }
        }
        return $backup;
    }

    /**
     * Record the pre-import value of one meta key, once.
     *
     * First write wins, like the migrators (class-tamrank-yoast-migrator.php:228):
     * a second import must not overwrite the backup of the first, or the rollback
     * would only reach the state between the two.
     *
     * @param array  $backup      Backup map (by meta key), extended in place.
     * @param string $object_type 'post' or 'term'.
     * @param int    $id          Object id.
     * @param string $meta_key    Meta key.
     * @return void
     */
    private static function remember(array &$backup, $object_type, $id, $meta_key)
    {
        if (!array_key_exists($meta_key, $backup)) {
            $backup[$meta_key] = self::read_raw($object_type, $id, $meta_key);
        }
    }

    /* =====================================================================
     * 2. CSV text: escaping, delimiter, parsing
     * ================================================================== */

    /**
     * Escape one cell for writing.
     *
     * tamrank_csv_safe() prefixes a leading = + - @ tab or CR with an apostrophe
     * so Excel treats it as text. On top of that: a value that ALREADY starts
     * with an apostrophe followed by such a character gets a second one, because
     * the importer strips exactly one. Without the doubling, a title that really
     * is `'= five` would lose its apostrophe on every round trip.
     *
     * @param string $value Raw value.
     * @return string
     */
    public static function escape_formula_guard($value)
    {
        $value = (string) $value;
        if (isset($value[0], $value[1]) && $value[0] === "'" && self::is_formula_char($value[1])) {
            return "'" . $value;
        }
        return tamrank_csv_safe($value);
    }

    /**
     * Undo escape_formula_guard(): drop one leading apostrophe when it is there
     * to shield a formula character.
     *
     * @param string $value Cell text.
     * @return string
     */
    public static function unescape_formula_guard($value)
    {
        $value = (string) $value;
        if (isset($value[0], $value[1]) && $value[0] === "'" && self::is_formula_char($value[1])) {
            return substr($value, 1);
        }
        return $value;
    }

    /**
     * @param string $char Single character.
     * @return bool
     */
    private static function is_formula_char($char)
    {
        return in_array($char, array('=', '+', '-', '@', "\t", "\r", "'"), true);
    }

    /**
     * Guess the delimiter from the header line.
     *
     * A Dutch or German Excel writes semicolons; a French one too; some tools
     * write tabs. Counting outside quotes is enough — a header line with a
     * quoted cell containing a semicolon is not a thing anyone writes, but it
     * costs nothing to be right about it.
     *
     * @param string $header First line of the file.
     * @return string
     */
    public static function sniff_delimiter($header)
    {
        $counts = array(',' => 0, ';' => 0, "\t" => 0);
        $in_q   = false;
        $len    = strlen($header);
        for ($i = 0; $i < $len; $i++) {
            $c = $header[$i];
            if ($c === '"') {
                $in_q = !$in_q;
                continue;
            }
            if ($in_q) {
                continue;
            }
            if (isset($counts[$c])) {
                $counts[$c]++;
            }
        }
        arsort($counts);
        $best = key($counts);
        return $counts[$best] > 0 ? $best : ',';
    }

    /**
     * Parse a whole CSV document into rows.
     *
     * Hand-written rather than fgetcsv() for three reasons: no file handle (the
     * upload lives in a string), a delimiter that is decided at runtime, and
     * cells that legitimately contain CR/LF — a meta description written in
     * Excel does. Handles RFC 4180 quoting, doubled inner quotes, and CRLF, LF
     * and lone-CR line endings.
     *
     * @param string $content   File content, BOM already stripped.
     * @param string $delimiter One character.
     * @return array<int,string[]>
     */
    public static function parse_rows($content, $delimiter)
    {
        $rows  = array();
        $row   = array();
        $field = '';
        $in_q  = false;
        $len   = strlen($content);
        $i     = 0;

        while ($i < $len) {
            $c = $content[$i];

            if ($in_q) {
                if ($c === '"') {
                    if ($i + 1 < $len && $content[$i + 1] === '"') {
                        $field .= '"';
                        $i += 2;
                        continue;
                    }
                    $in_q = false;
                    $i++;
                    continue;
                }
                $field .= $c;
                $i++;
                continue;
            }

            if ($c === '"' && $field === '') {
                $in_q = true;
                $i++;
                continue;
            }

            if ($c === $delimiter) {
                $row[]  = $field;
                $field  = '';
                $i++;
                continue;
            }

            if ($c === "\r" || $c === "\n") {
                if ($c === "\r" && $i + 1 < $len && $content[$i + 1] === "\n") {
                    $i++;
                }
                $row[]  = $field;
                $field  = '';
                $rows[] = $row;
                $row    = array();
                $i++;
                continue;
            }

            $field .= $c;
            $i++;
        }

        if ($field !== '' || !empty($row)) {
            $row[]  = $field;
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Normalise a header cell so `Meta Title`, `meta-title` and `META_TITLE`
     * all land on the same column.
     *
     * @param string $name Raw header cell.
     * @return string
     */
    public static function normalize_header($name)
    {
        $name = strtolower(trim((string) $name));
        $name = str_replace(array(' ', '-', '.', ':'), '_', $name);
        $name = preg_replace('/_{2,}/', '_', $name);
        return trim((string) $name, '_');
    }
}
