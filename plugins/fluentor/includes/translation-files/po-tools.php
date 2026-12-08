<?php

/**
 * Translation file editor — Po Tools
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// === fluentor_get_translation_catalog_from_request ===
function fluentor_get_translation_catalog_from_request()
{
    $catalog = [];

    // This helper is only invoked from nonce-verified callers (the editor form
    // save at editor.php and the fluentor_ajax_save_translations AJAX handler),
    // so it does not re-verify the nonce itself. Entries are unslashed and
    // sanitized at the boundary with map_deep() before being used.
    // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
    // The AJAX editor sends entries as one base64-encoded JSON field so large
    // catalogs stay under PHP's max_input_vars; the classic form posts them as
    // nested fields.
    $entries = [];
    if (isset($_POST['fluentor_translation_entries_json'])) {
        // base64 alphabet only, so sanitize_text_field() cannot alter it.
        $encoded = sanitize_text_field(wp_unslash($_POST['fluentor_translation_entries_json']));
        $decoded = json_decode((string) base64_decode($encoded, true), true);
        if (is_array($decoded)) {
            $entries = map_deep($decoded, 'sanitize_textarea_field');
        }
    } elseif (isset($_POST['fluentor_translation_entries']) && is_array($_POST['fluentor_translation_entries'])) {
        $entries = map_deep(wp_unslash($_POST['fluentor_translation_entries']), 'sanitize_textarea_field');
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing

    if (empty($entries)) {
        return $catalog;
    }
    foreach ($entries as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $msgid = isset($entry['msgid']) ? $entry['msgid'] : '';
        $msgid_plural = isset($entry['msgid_plural']) ? $entry['msgid_plural'] : '';
        $msgctxt = isset($entry['msgctxt']) ? $entry['msgctxt'] : '';
        $msgstr = isset($entry['msgstr']) ? $entry['msgstr'] : '';
        $msgstr_plural = isset($entry['msgstr_plural']) && is_array($entry['msgstr_plural']) ? $entry['msgstr_plural'] : [];
        $clear_fuzzy = !empty($entry['clear_fuzzy']);
        $comments_raw = isset($entry['comments']) ? $entry['comments'] : '';

        if ($msgid === '' && $msgctxt === '') {
            continue;
        }

        $item = [
            'msgctxt'       => $msgctxt,
            'msgid'         => $msgid,
            'msgid_plural'  => $msgid_plural,
            'msgstr'        => $msgstr,
            'msgstr_plural' => $msgstr_plural,
        ];

        // Preserve comments (except fuzzy if cleared)
        if ($comments_raw !== '') {
            $comments = explode("\n", $comments_raw);
            if ($clear_fuzzy) {
                $comments = array_values(array_filter($comments, function ($c) {
                    return strpos($c, '#, fuzzy') === false && strpos($c, '#,fuzzy') === false;
                }));
            }
            $item['comments'] = $comments;
        }

        $item['is_fuzzy'] = !$clear_fuzzy && !empty($comments) && (bool) preg_grep('/^#,.*fuzzy/', $comments);

        $catalog[] = $item;
    }
    return $catalog;
}

/**
 * Check if a file path is in the system translation directory (protected).
 * Paths inside the Fluentor override directory are never protected.
 *
 * @param string $path Absolute file path
 * @return bool
 */

// === fluentor_parse_po_content+fluentor_parse_po_line_value+fluentor_parse_po_headers ===
function fluentor_parse_po_content($content)
{
    if (!is_string($content) || $content === '') {
        return [];
    }
    $lines = preg_split('/\r\n|\r|\n/', $content);
    if (!is_array($lines)) {
        return [];
    }
    $entries = [];
    $current = [
        'comments'      => [],
        'msgctxt'       => '',
        'msgid'         => '',
        'msgid_plural'  => '',
        'msgstr'        => '',
        'msgstr_plural' => [],
        'is_fuzzy'      => false,
        '_line'         => 0,
    ];
    $current_field = '';
    $current_plural_idx = -1;
    $line_num = 0;

    $flush = function () use (&$entries, &$current, &$current_plural_idx, &$current_field) {
        $has = ($current['msgid'] !== '' || $current['msgstr'] !== '' || $current['msgctxt'] !== '');
        if ($has) {
            $entries[] = $current;
        }
        $current = [
            'comments'      => [],
            'msgctxt'       => '',
            'msgid'         => '',
            'msgid_plural'  => '',
            'msgstr'        => '',
            'msgstr_plural' => [],
            'is_fuzzy'      => false,
            '_line'         => 0,
        ];
        $current_plural_idx = -1;
        // A fresh entry has no field yet, so the comments and msgctxt that
        // follow attach to it instead of triggering another flush.
        $current_field = '';
    };

    // Whether $current already holds an entry's msgid or has reached its msgstr,
    // i.e. a new msgctxt/msgid line starts the NEXT entry.
    $entry_started = function () use (&$current, &$current_field) {
        return $current['msgid'] !== ''
            || $current_field === 'msgid'
            || $current_field === 'msgid_plural'
            || $current_field === 'msgstr'
            || $current_field === 'msgstr_plural';
    };

    foreach ($lines as $line) {
        $line_num++;
        $raw = rtrim($line, "\r\n");

        // Preserve comment lines
        if (strpos($raw, '#') === 0) {
            $current['comments'][] = $raw;
            if (preg_match('/^#,\s*fuzzy/', $raw)) {
                $current['is_fuzzy'] = true;
            }
            continue;
        }

        // Empty line = entry boundary → flush
        if ($raw === '') {
            // Only flush if we've accumulated msgid (not mid-entry continuation)
            if ($current_field === 'msgstr' || $current_field === 'msgstr_plural') {
                $flush();
            }
            continue;
        }

        // msgctxt line
        if (preg_match('/^msgctxt\s+(.*)$/', $raw, $m)) {
            if ($entry_started()) {
                $flush();
            }
            $current_field = 'msgctxt';
            $current_plural_idx = -1;
            $current['msgctxt'] = fluentor_parse_po_line_value($m[1]);
            continue;
        }

        // msgid_plural line
        if (preg_match('/^msgid_plural\s+(.*)$/', $raw, $m)) {
            $current_field = 'msgid_plural';
            $current_plural_idx = -1;
            $current['msgid_plural'] = fluentor_parse_po_line_value($m[1]);
            continue;
        }

        // msgid line
        if (preg_match('/^msgid\s+(.*)$/', $raw, $m)) {
            // A msgctxt (and comments) directly before msgid belong to this same
            // entry. Flushing unconditionally here used to split them off, so
            // every context string lost its context: compiled files then
            // missed _x()/_ex() translations and saving the catalog rewrote
            // the .po without its msgctxt lines.
            if ($entry_started()) {
                $flush();
            }
            $current_field = 'msgid';
            $current_plural_idx = -1;
            $current['msgid'] = fluentor_parse_po_line_value($m[1]);
            $current['_line'] = $line_num;
            continue;
        }

        // msgstr[N] line (plural)
        if (preg_match('/^msgstr\[(\d+)\]\s+(.*)$/', $raw, $m)) {
            $current_field = 'msgstr_plural';
            $current_plural_idx = (int) $m[1];
            if (!isset($current['msgstr_plural'][$current_plural_idx])) {
                $current['msgstr_plural'][$current_plural_idx] = '';
            }
            $current['msgstr_plural'][$current_plural_idx] = fluentor_parse_po_line_value($m[2]);
            // Also set singular msgstr from msgstr[0] for backward compat
            if ($current_plural_idx === 0) {
                $current['msgstr'] = $current['msgstr_plural'][0];
            }
            continue;
        }

        // msgstr line (singular)
        if (preg_match('/^msgstr\s+(.*)$/', $raw, $m)) {
            $current_field = 'msgstr';
            $current_plural_idx = -1;
            $current['msgstr'] = fluentor_parse_po_line_value($m[1]);
            continue;
        }

        // Continuation line (starts with ")
        if (preg_match('/^"(.*)"$/', $raw, $m)) {
            $v = stripcslashes($m[1]);
            if ($current_field === 'msgctxt') {
                $current['msgctxt'] .= $v;
            } elseif ($current_field === 'msgid') {
                $current['msgid'] .= $v;
            } elseif ($current_field === 'msgid_plural') {
                $current['msgid_plural'] .= $v;
            } elseif ($current_field === 'msgstr') {
                $current['msgstr'] .= $v;
            } elseif ($current_field === 'msgstr_plural' && $current_plural_idx >= 0) {
                $current['msgstr_plural'][$current_plural_idx] .= $v;
                if ($current_plural_idx === 0) {
                    $current['msgstr'] .= $v;
                }
            }
        }
    }
    $flush();

    // Strip header entry (msgid "")
    return array_values(array_filter($entries, function ($e) {
        return $e['msgid'] !== '';
    }));
}

function fluentor_parse_po_line_value($value)
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if ($value[0] === '"' && substr($value, -1) === '"') {
        $value = substr($value, 1, -1);
    }
    return stripcslashes($value);
}

/**
 * Parse PO headers from a raw PO file content.
 * Returns key-value pairs like ['Project-Id-Version' => '...', 'Plural-Forms' => '...'].
 */
function fluentor_parse_po_headers($content)
{
    $headers = [];
    if (!is_string($content) || $content === '') {
        return $headers;
    }
    if (preg_match('/msgid\s+""\s*\nmsgstr\s+""((?:\s*\n".*")*)/s', $content, $m)) {
        $block = $m[1];
        if (preg_match_all('/^"([^:]+):\s*(.*?)\\\n"\s*$/m', $block, $hm)) {
            foreach ($hm[1] as $i => $key) {
                $headers[trim($key)] = trim(stripcslashes($hm[2][$i]));
            }
        }
    }
    return $headers;
}

/**
 * AJAX handler: search catalog for similar source strings (translation memory).
 */

// === fluentor_build_po_content+fluentor_wrap_po_string ===
function fluentor_build_po_content(array $catalog, array $project = [], $locale = '', array $headers = [])
{
    $lines = [];
    // Header
    $lines[] = 'msgid ""';
    $lines[] = 'msgstr ""';
    $project_name = isset($project['name']) ? $project['name'] : 'Fluentor';
    $now = date_i18n('Y-m-d H:iO');
    $header_fields = [
        'Project-Id-Version'        => esc_attr(sanitize_text_field($project_name)),
        'PO-Revision-Date'          => esc_attr($now),
        'Last-Translator'           => '',
        'Language-Team'             => '',
        'Language'                  => esc_attr($locale),
        'MIME-Version'              => '1.0',
        'Content-Type'              => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => '8bit',
        'Plural-Forms'              => 'nplurals=2; plural=(n != 1);',
        'X-Generator'               => 'Fluentor',
    ];
    foreach ($header_fields as $key => $default) {
        $val = isset($headers[$key]) && $headers[$key] !== '' ? $headers[$key] : $default;
        if ($val !== '') {
            $lines[] = '"' . esc_attr($key) . ': ' . esc_attr(str_replace('\\"', '"', $val)) . '\\n"';
        }
    }
    $lines[] = '';

    foreach ($catalog as $entry) {
        $c = isset($entry['msgctxt']) ? (string) $entry['msgctxt'] : '';
        $i = isset($entry['msgid']) ? (string) $entry['msgid'] : '';
        $ip = isset($entry['msgid_plural']) ? (string) $entry['msgid_plural'] : '';
        $s = isset($entry['msgstr']) ? (string) $entry['msgstr'] : '';
        $sp = isset($entry['msgstr_plural']) && is_array($entry['msgstr_plural']) ? $entry['msgstr_plural'] : [];
        $fuzzy = !empty($entry['is_fuzzy']);

        if ($i === '' && $c === '') {
            continue;
        }

        // Output preserved comments
        if (!empty($entry['comments']) && is_array($entry['comments'])) {
            foreach ($entry['comments'] as $comment) {
                $lines[] = $comment;
            }
        }

        // Re-add fuzzy flag if set
        if ($fuzzy && (empty($entry['comments']) || !preg_grep('/^#,.*fuzzy/', $entry['comments']))) {
            $lines[] = '#, fuzzy';
        }

        if ($c !== '') {
            $lines[] = 'msgctxt ' . fluentor_wrap_po_string($c);
        }

        $lines[] = 'msgid ' . fluentor_wrap_po_string($i);

        // Plural entry
        if ($ip !== '') {
            $lines[] = 'msgid_plural ' . fluentor_wrap_po_string($ip);
            // msgstr[0] from singular msgstr
            $lines[] = 'msgstr[0] ' . fluentor_wrap_po_string($s);
            // Additional plural forms
            foreach ($sp as $n => $val) {
                if ($n === 0) {
                    continue; // already output
                }
                $lines[] = 'msgstr[' . (int) $n . '] ' . fluentor_wrap_po_string((string) $val);
            }
        } else {
            // Singular entry
            $lines[] = 'msgstr ' . fluentor_wrap_po_string($s);
        }

        $lines[] = '';
    }
    return implode("\n", $lines) . "\n";
}

/**
 * Write a string as one or more quoted PO lines, the way gettext does.
 *
 * Long strings are broken after spaces and after newlines only. Breaking at a
 * fixed byte count used to cut through escape sequences (a line ending in the
 * "\" of \") and multi-byte characters, so the string read back differently
 * and Sync could never match it to the template again.
 *
 * @param string $value Unescaped string.
 * @return string
 */
function fluentor_wrap_po_string($value)
{
    $value = str_replace("\r", '', (string) $value);
    if ($value === '') {
        return '""';
    }
    $escape = static function ($text) {
        return str_replace(["\\", '"', "\n", "\t"], ["\\\\", '\\"', '\\n', '\\t'], $text);
    };

    $max = 76;
    $inner_newline = strpos(substr($value, 0, -1), "\n") !== false;
    if (!$inner_newline && strlen($escape($value)) <= $max) {
        return '"' . $escape($value) . '"';
    }

    // Tokens end after a space or a newline; a newline also ends the line.
    $tokens = preg_split('/(?<= )|(?<=\n)/u', $value, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($tokens)) {
        $tokens = [$value];
    }
    $lines = [];
    $line = '';
    foreach ($tokens as $token) {
        if ($line !== '' && strlen($escape($line . $token)) > $max) {
            $lines[] = $line;
            $line = '';
        }
        $line .= $token;
        if (substr($token, -1) === "\n") {
            $lines[] = $line;
            $line = '';
        }
    }
    if ($line !== '') {
        $lines[] = $line;
    }

    $output = ['""'];
    foreach ($lines as $line) {
        $output[] = '"' . $escape($line) . '"';
    }
    return implode("\n", $output);
}


// === fluentor_filter_translation_catalog_entries+fluentor_count_untranslated_catalog_entries ===
function fluentor_filter_translation_catalog_entries(array $catalog, $search = '', $filter = 'all')
{
    $search = trim((string)$search);
    $filter = sanitize_key((string)$filter);
    return array_values(array_filter($catalog, function ($e) use ($search, $filter) {
        $i = isset($e['msgid']) ? (string)$e['msgid'] : '';
        $ip = isset($e['msgid_plural']) ? (string)$e['msgid_plural'] : '';
        $s = isset($e['msgstr']) ? (string)$e['msgstr'] : '';
        $c = isset($e['msgctxt']) ? (string)$e['msgctxt'] : '';
        $fuzzy = !empty($e['is_fuzzy']);

        // Collect all translatable text for search
        $sp = isset($e['msgstr_plural']) && is_array($e['msgstr_plural']) ? $e['msgstr_plural'] : [];
        $search_text = $i . ' ' . $ip . ' ' . $s . ' ' . $c . ' ' . implode(' ', $sp);
        if ($search !== '' && stripos($search_text, $search) === false) {
            return false;
        }
        if ($filter === 'untranslated' && $s !== '') {
            return false;
        }
        if ($filter === 'translated' && $s === '') {
            return false;
        }
        if ($filter === 'fuzzy' && !$fuzzy) {
            return false;
        }
        return true;
    }));
}

function fluentor_count_untranslated_catalog_entries(array $catalog)
{
    $c = 0;
    foreach ($catalog as $e) {
        $s = isset($e['msgstr']) ? (string)$e['msgstr'] : '';
        if ($s === '') {
            $c++;
        }
    }
    return $c;
}

/**
 * Number of plural forms declared by a Plural-Forms header (default 2).
 *
 * @param string $plural_forms Plural-Forms header value.
 * @return int
 */
function fluentor_get_po_nplurals($plural_forms)
{
    if (is_string($plural_forms) && preg_match('/nplurals\s*=\s*(\d+)/', $plural_forms, $matches)) {
        return max(1, (int) $matches[1]);
    }
    return 2;
}

/**
 * Return a plural entry's translated forms for compiling, complete and in
 * order: [form0, form1, ...] for $nplurals forms. Returns [] when nothing is
 * translated (the source text is then used).
 *
 * Empty forms are filled from the nearest translated form. Auto-translate
 * and partial manual edits often fill only msgstr[0]; WordPress would then
 * have no translation for counts that use another form and print the English
 * plural ("Showing 1–16 of 1026 results"). A neighbouring form in the right
 * language reads far better than English.
 *
 * @param array $entry    Parsed catalog entry.
 * @param int   $nplurals Number of plural forms for the locale.
 * @return string[]
 */
function fluentor_get_po_entry_plural_forms(array $entry, $nplurals = 2)
{
    $forms = isset($entry['msgstr_plural']) && is_array($entry['msgstr_plural']) ? $entry['msgstr_plural'] : [];
    if ((!isset($forms[0]) || trim((string) $forms[0]) === '') && isset($entry['msgstr']) && trim((string) $entry['msgstr']) !== '') {
        $forms[0] = (string) $entry['msgstr'];
    }
    $count = max(1, (int) $nplurals, empty($forms) ? 1 : max(array_keys($forms)) + 1);

    $values = [];
    for ($n = 0; $n < $count; $n++) {
        $values[$n] = isset($forms[$n]) && trim((string) $forms[$n]) !== '' ? (string) $forms[$n] : '';
    }
    if (implode('', $values) === '') {
        return [];
    }

    // Fill gaps: from the previous translated form, else the next one.
    $last = '';
    foreach ($values as $n => $value) {
        if ($value !== '') {
            $last = $value;
        } elseif ($last !== '') {
            $values[$n] = $last;
        }
    }
    $next = '';
    for ($n = $count - 1; $n >= 0; $n--) {
        if ($values[$n] !== '') {
            $next = $values[$n];
        } else {
            $values[$n] = $next;
        }
    }

    return array_values($values);
}

/**
 * Whether a catalog entry counts as translated.
 *
 * The one rule shared by the status counters, Auto-translate and the
 * compilers: a translation made only of whitespace is not a translation (a
 * provider answering " " for a lone "the" would otherwise print a blank on
 * the site), and a plural entry is translated only when every plural form for
 * the locale has text.
 *
 * @param array $entry    Parsed catalog entry.
 * @param int   $nplurals Number of plural forms for the locale.
 * @return bool
 */
function fluentor_po_entry_is_translated(array $entry, $nplurals = 2)
{
    $msgstr = isset($entry['msgstr']) ? (string) $entry['msgstr'] : '';
    if (empty($entry['msgid_plural'])) {
        return trim($msgstr) !== '';
    }
    $forms = isset($entry['msgstr_plural']) && is_array($entry['msgstr_plural']) ? $entry['msgstr_plural'] : [];
    if (!isset($forms[0]) || trim((string) $forms[0]) === '') {
        $forms[0] = $msgstr;
    }
    for ($n = 0; $n < max(1, (int) $nplurals); $n++) {
        if (!isset($forms[$n]) || trim((string) $forms[$n]) === '') {
            return false;
        }
    }
    return true;
}

/**
 * Plural count of the file open in the Translation Files editor (from its
 * Plural-Forms header), so the editor's "untranslated" rule matches the
 * server's. Defaults to 2 when no file is open.
 *
 * @return int
 */
function fluentor_get_editor_request_nplurals()
{
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only: picks which file's header to read for a display rule.
    $project_type = isset($_GET['project_type']) ? sanitize_key(wp_unslash($_GET['project_type'])) : '';
    $project_slug = isset($_GET['project']) ? sanitize_text_field(wp_unslash($_GET['project'])) : '';
    $locale = isset($_GET['locale']) ? fluentor_normalize_translation_locale(sanitize_text_field(wp_unslash($_GET['locale']))) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ($project_type === '' || $project_slug === '' || $locale === '' || !function_exists('fluentor_editor_target_po_path')) {
        return 2;
    }
    $project = fluentor_get_translation_file_project($project_type, $project_slug);
    $po_path = fluentor_editor_target_po_path($project_type, $project_slug, $locale, $project)[0];
    if (!is_string($po_path) || !file_exists($po_path)) {
        return 2;
    }
    $headers = fluentor_parse_po_headers((string) file_get_contents($po_path, false, null, 0, 4096));
    return fluentor_get_po_nplurals($headers['Plural-Forms'] ?? '');
}
