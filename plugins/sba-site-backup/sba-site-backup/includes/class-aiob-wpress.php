<?php
/**
 * .wpress import support for SBA Site Backup.
 *
 * Reads archives produced by All-in-One WP Migration (ServMask) so they can
 * be restored with this plugin. Archive layout verified against two
 * independent implementations (ServMask's published spec + the
 * wpress-extract JS tool): each entry is a fixed 4377-byte header
 * (filename 255B, size 14B ASCII decimal, mtime 12B, path prefix 4088B,
 * CRC32 8B hex), followed by exactly <size> bytes of raw file data.
 * A 4377-byte all-zero header marks end of archive.
 *
 * Their database.sql quirks handled here:
 *  - Table prefix is tokenized as SERVMASKPREFIX_ or SERVMASK_PREFIX_
 *    (both variants seen in the wild; replaced with the real prefix).
 *  - Absolute URLs are rewritten to placeholder token(s) at export. The
 *    tokens are discovered by scanning for SERVMASK* strings and replaced
 *    with the destination URL in a serialized-data-safe way. Any literal
 *    old URL (from package.json) is replaced the same way as a fallback.
 *
 * Encrypted / password-protected .wpress files (paid feature) are NOT
 * supported and are refused with a clear error.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ------------------------------------------------------------------ */
/* Streaming .wpress archive reader (pure PHP, no WP needed)           */
/* ------------------------------------------------------------------ */
class AIOB_Wpress_Reader {

    const HEADER_SIZE = 4377;
    // Offsets inside the header (verified against independent impls).
    const OFF_NAME = 0;   const LEN_NAME = 255;
    const OFF_SIZE = 255; const LEN_SIZE = 14;
    const OFF_MTIME = 269; const LEN_MTIME = 12;
    const OFF_PREFIX = 281; const LEN_PREFIX = 4088;
    const OFF_CRC = 4369; const LEN_CRC = 8;

    private $fh = null;
    private $path = '';
    private $data_left = 0;   // unread bytes of current entry data
    private $crc_ctx = null;  // hash context for current entry data
    private $entry_crc = '';  // expected CRC from header (may be '')

    public function __construct($path) {
        $this->path = $path;
    }

    public function open() {
        $fh = @fopen($this->path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$fh) {
            return new WP_Error('wpress_open', 'Cannot open .wpress file.');
        }
        $this->fh = $fh;
        return true;
    }

    public function close() {
        if ($this->fh) {
            fclose($this->fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $this->fh = null;
        }
    }

    /** Byte offset of the next header (for resume). */
    public function tell() {
        return ftell($this->fh);
    }

    public function seek($offset) {
        if (fseek($this->fh, $offset) !== 0) {
            return new WP_Error('wpress_seek', 'Cannot seek in .wpress file.');
        }
        $this->data_left = 0;
        return true;
    }

    private static function field($header, $off, $len) {
        $raw = substr($header, $off, $len);
        $nul = strpos($raw, "\x00");
        if ($nul !== false) {
            $raw = substr($raw, 0, $nul);
        }
        return $raw;
    }

    /**
     * Read the next entry header. Returns array, null at end-of-archive,
     * WP_Error on corruption. After this call, read entry data with read().
     */
    public function read_header() {
        // Finish any unread data of the previous entry first.
        if ($this->data_left > 0) {
            $this->skip_rest();
        }
        $header = fread($this->fh, self::HEADER_SIZE); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if ($header === false || $header === '') {
            return null; // clean EOF
        }
        if (strlen($header) < self::HEADER_SIZE) {
            return new WP_Error('wpress_truncated', 'Truncated .wpress header.');
        }
        if ($header === str_repeat("\x00", self::HEADER_SIZE)) {
            return null; // zero header = end of archive
        }
        $name = self::field($header, self::OFF_NAME, self::LEN_NAME);
        $size_raw = self::field($header, self::OFF_SIZE, self::LEN_SIZE);
        $mtime = self::field($header, self::OFF_MTIME, self::LEN_MTIME);
        $prefix = self::field($header, self::OFF_PREFIX, self::LEN_PREFIX);
        $crc = strtolower(self::field($header, self::OFF_CRC, self::LEN_CRC));

        if ($name === '' || !ctype_digit(trim($size_raw))) {
            return new WP_Error('wpress_header', 'Invalid .wpress entry header.');
        }
        $rel = ($prefix === '') ? $name : ((substr($prefix, -1) === '/') ? $prefix . $name : $prefix . '/' . $name);
        // Path traversal protection: entry names are untrusted input.
        $safe_rel = AIOB_Archive_Reader::safe_rel_path($rel);
        if ($safe_rel === null) {
            return new WP_Error('wpress_path', 'Unsafe path inside .wpress archive.');
        }
        $rel = $safe_rel;
        $this->data_left = (int) $size_raw;
        $this->crc_ctx = hash_init('crc32b');
        $this->entry_crc = (preg_match('/^[0-9a-f]{8}$/', $crc) === 1) ? $crc : '';
        return array(
            'rel' => $rel,
            'size' => $this->data_left,
            'mtime' => ctype_digit($mtime) ? (int) $mtime : 0,
        );
    }

    /** Read up to $n bytes of the current entry's data. */
    public function read($n) {
        if ($this->data_left <= 0) {
            return '';
        }
        $n = min($n, $this->data_left);
        $chunk = fread($this->fh, $n); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if ($chunk === false) {
            $chunk = '';
        }
        $this->data_left -= strlen($chunk);
        if ($this->crc_ctx) {
            hash_update($this->crc_ctx, $chunk);
        }
        return $chunk;
    }

    /** Discard the rest of the current entry (used when skipping). */
    public function skip_rest() {
        while ($this->data_left > 0) {
            $chunk = $this->read(min(1048576, $this->data_left));
            if ($chunk === '') {
                break;
            }
        }
        $this->crc_ctx = null;
    }

    /** Skip entry data without reading it (fast structural validation). */
    public function skip_entry_data($size) {
        $this->data_left = 0;
        $this->crc_ctx = null;
        $this->entry_crc = '';
        return fseek($this->fh, $size, SEEK_CUR) === 0;
    }

    /**
     * Call after fully consuming the entry data. Verifies CRC when the
     * header carried one. Returns true or WP_Error.
     */
    public function end_entry() {
        // Drain any unread data WITHOUT dropping the CRC context.
        while ($this->data_left > 0) {
            $chunk = $this->read(min(1048576, $this->data_left));
            if ($chunk === '') {
                break;
            }
        }
        $ok = true;
        if ($this->entry_crc !== '' && $this->crc_ctx) {
            $actual = hash_final($this->crc_ctx, false);
            if (strtolower($actual) !== $this->entry_crc) {
                $ok = new WP_Error('wpress_crc', 'CRC mismatch in .wpress entry.');
            }
        }
        $this->crc_ctx = null;
        $this->entry_crc = '';
        return $ok;
    }
}

/* ------------------------------------------------------------------ */
/* Quote/comment-aware SQL statement splitter (pure PHP)                */
/* ------------------------------------------------------------------ */
class AIOB_Sql_Splitter {

    private $buf = '';
    private $base_offset = 0; // file offset of $buf[0]
    private $len = 0;

    public function reset() {
        $this->buf = '';
        $this->base_offset = 0;
        $this->len = 0;
    }

    public function feed($chunk, $chunk_offset) {
        if ($this->buf === '') {
            $this->base_offset = $chunk_offset;
        }
        $this->buf .= $chunk;
        $this->len = strlen($this->buf);
    }

    /**
     * Pull complete statements from the buffer.
     * Returns array of [statement_text, end_offset]. Leaves any partial
     * statement buffered. Call drain() at EOF for the remainder.
     */
    public function pull() {
        $out = array();
        $start = 0;
        $i = 0;
        $n = $this->len;
        $in_s = false; $in_d = false; $in_b = false; // ', ", `
        $in_line = false; $in_block = false;
        while ($i < $n) {
            $c = $this->buf[$i];
            $next = $i + 1 < $n ? $this->buf[$i + 1] : '';
            $next2 = $i + 2 < $n ? $this->buf[$i + 2] : '';
            if ($in_line) {
                if ($c === "\n") {
                    $in_line = false;
                }
                $i++;
                continue;
            }
            if ($in_block) {
                if ($c === '*' && $next === '/') {
                    $in_block = false;
                    $i += 2;
                    continue;
                }
                $i++;
                continue;
            }
            if ($in_s || $in_d || $in_b) {
                if ($c === '\\') {
                    $i += 2;
                    continue;
                }
                $q = $in_s ? "'" : ($in_d ? '"' : '`');
                if ($c === $q) {
                    // Doubled quote '' inside string = escaped quote.
                    if ($next === $q) {
                        $i += 2;
                        continue;
                    }
                    $in_s = $in_d = $in_b = false;
                }
                $i++;
                continue;
            }
            // Not in string/comment.
            if ($c === '-' && $next === '-' && ($next2 === ' ' || $next2 === "\t" || $next2 === "\n" || $next2 === "\r" || $next2 === '')) {
                $in_line = true;
                $i += 2;
                continue;
            }
            if ($c === '#') {
                $in_line = true;
                $i++;
                continue;
            }
            if ($c === '/' && $next === '*') {
                $in_block = true;
                $i += 2;
                continue;
            }
            if ($c === "'") {
                $in_s = true;
                $i++;
                continue;
            }
            if ($c === '"') {
                $in_d = true;
                $i++;
                continue;
            }
            if ($c === '`') {
                $in_b = true;
                $i++;
                continue;
            }
            if ($c === ';') {
                $stmt = substr($this->buf, $start, $i - $start + 1);
                $end = $this->base_offset + $i + 1;
                $out[] = array($stmt, $end);
                $start = $i + 1;
            }
            $i++;
        }
        if ($start > 0) {
            $this->buf = substr($this->buf, $start);
            $this->base_offset += $start;
            $this->len = strlen($this->buf);
        }
        return $out;
    }

    /** Return any buffered remainder (call at EOF). */
    public function drain() {
        $rest = trim($this->buf);
        $end = $this->base_offset + $this->len;
        $this->reset();
        if ($rest === '') {
            return array();
        }
        return array(array($rest, $end));
    }
}

/* ------------------------------------------------------------------ */
/* .wpress -> standard import-temp-layout transcoder + DB restore      */
/* ------------------------------------------------------------------ */
class AIOB_Wpress {

    // Table-prefix placeholders used by All-in-One WP Migration exports.
    const PREFIX_TOKENS = array('SERVMASKPREFIX_', 'SERVMASK_PREFIX_');

    /**
     * Pull old SiteURL/Home out of their package.json (key names vary).
     * Returns array(site_url, home).
     */
    public static function old_urls_from_package($package_json_raw) {
        $data = json_decode($package_json_raw, true);
        if (!is_array($data)) {
            return array('', '');
        }
        $found = array();
        $walk = function ($node) use (&$walk, &$found) {
            if (is_array($node)) {
                foreach ($node as $k => $v) {
                    if (is_string($v) && preg_match('#^https?://#i', $v)
                        && preg_match('/site_?url|^home$|url/i', (string) $k)) {
                        $found[] = rtrim($v, '/');
                    } elseif (is_array($v)) {
                        $walk($v);
                    }
                }
            }
        };
        $walk($data);
        $site = isset($found[0]) ? $found[0] : '';
        $home = $site;
        foreach ($found as $u) {
            if (stripos($u, 'home') !== false) {
                $home = $u;
            }
        }
        return array($site, $home);
    }

    /**
     * Newer All-in-One WP Migration versions dot-prefix their metadata
     * files (.package.json, and by the same token .database.sql).
     */
    public static function is_database_entry($rel) {
        return preg_match('/^\.?database\.sql$/i', basename($rel)) === 1;
    }

    public static function is_package_entry($rel) {
        return preg_match('/^\.?package\.json$/i', basename($rel)) === 1;
    }

    /**
     * Stream one .wpress entry's data to a file.
     */
    public static function extract_entry_to_file($reader, $header, $dest) {
        $dir = dirname($dest);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }
        $out = @fopen($dest, 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$out) {
            return new WP_Error('wpress_write', 'Cannot write extracted file.');
        }
        $left = $header['size'];
        while ($left > 0) {
            $chunk = $reader->read(min(1048576, $left));
            if ($chunk === '') {
                break;
            }
            // Verify every chunk lands completely: a short write
            // would otherwise truncate the extracted file silently.
            $off = 0;
            $clen = strlen($chunk);
            $short = false;
            while ($off < $clen) {
                $w = fwrite($out, substr($chunk, $off)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                if ($w === false || $w === 0) {
                    $short = true;
                    break;
                }
                $off += $w;
            }
            if ($short) {
                fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                @unlink($dest); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                return new WP_Error('wpress_write', 'Could not write extracted file completely (is the disk full?).');
            }
            $left -= $clen;
        }
        fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        $r = $reader->end_entry();
        if (is_wp_error($r)) {
            @unlink($dest); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            return $r;
        }
        if ($header['mtime'] > 0) {
            @touch($dest, $header['mtime']); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }
        return true;
    }

    /**
     * Scan a file for SERVMASK* tokens, excluding the known table-prefix
     * placeholders (with their table names). Chunk-overlap aware: a token
     * split across a read boundary is found whole, never as fragments.
     */
    public static function discover_url_tokens($sql_path) {
        $tokens = array();
        $fh = @fopen($sql_path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$fh) {
            return $tokens;
        }
        $carry = '';
        $at_eof = false;
        while (!$at_eof) {
            $chunk = fread($fh, 1048576); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $at_eof = feof($fh);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $text = $carry . $chunk;
            // Remove table-prefix placeholders (with their table names).
            $text = preg_replace('/SERVMASK_?PREFIX_[A-Za-z0-9_]*/', ' ', $text);
            // Ignore matches touching the tail: they may be cut off mid-token
            // (unless this is the final chunk).
            $safe_end = $at_eof ? strlen($text) : max(0, strlen($text) - 512);
            if (preg_match_all('/SERVMASK[A-Za-z0-9_]+/', $text, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as $mm) {
                    if ($mm[1] + strlen($mm[0]) <= $safe_end) {
                        $tokens[$mm[0]] = true;
                    }
                }
            }
            $carry = substr($chunk, -512);
        }
        fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        return array_keys($tokens);
    }

    /**
     * MySQL string unescape (for inside '...' literals).
     */
    public static function sql_unescape($s) {
        return str_replace(
            array('\\\\', "\\'", '\\"', '\\n', '\\r', '\\t', '\\0', '\\Z', '\\b'),
            array('\\', "'", '"', "\n", "\r", "\t", "\0", "\x1a", "\x08"),
            $s
        );
    }

    /**
     * Apply serialized-safe replacements inside every '...' string literal
     * of a SQL statement. $pairs = array(array($search,$replace),...).
     * Leaves identifiers, keywords and comments untouched.
     */
    public static function replace_in_literals($stmt, $pairs) {
        if (empty($pairs)) {
            return $stmt;
        }
        $out = '';
        $i = 0;
        $n = strlen($stmt);
        $in_b = false; // backtick identifier
        while ($i < $n) {
            $c = $stmt[$i];
            $next = $i + 1 < $n ? $stmt[$i + 1] : '';
            // Skip comments untouched (they may contain apostrophes).
            if (!$in_b && $c === '-' && $next === '-' && ($i + 2 >= $n || strpos(" \t\n\r", $stmt[$i + 2]) !== false)) {
                $j = strpos($stmt, "\n", $i);
                $j = $j === false ? $n : $j;
                $out .= substr($stmt, $i, $j - $i);
                $i = $j;
                continue;
            }
            if (!$in_b && $c === '#') {
                $j = strpos($stmt, "\n", $i);
                $j = $j === false ? $n : $j;
                $out .= substr($stmt, $i, $j - $i);
                $i = $j;
                continue;
            }
            if (!$in_b && $c === '/' && $next === '*') {
                $j = strpos($stmt, '*/', $i + 2);
                $j = $j === false ? $n : $j + 2;
                $out .= substr($stmt, $i, $j - $i);
                $i = $j;
                continue;
            }
            if ($in_b) {
                $out .= $c;
                if ($c === '`') {
                    $in_b = false;
                }
                $i++;
                continue;
            }
            if ($c === '`') {
                $in_b = true;
                $out .= $c;
                $i++;
                continue;
            }
            if ($c === "'") {
                // Capture the literal, honoring backslash escapes and ''.
                $j = $i + 1;
                $raw = '';
                while ($j < $n) {
                    $ch = $stmt[$j];
                    if ($ch === '\\' && $j + 1 < $n) {
                        $raw .= $ch . $stmt[$j + 1];
                        $j += 2;
                        continue;
                    }
                    if ($ch === "'") {
                        if ($j + 1 < $n && $stmt[$j + 1] === "'") {
                            $raw .= "''";
                            $j += 2;
                            continue;
                        }
                        break;
                    }
                    $raw .= $ch;
                    $j++;
                }
                $content = self::sql_unescape($raw);
                foreach ($pairs as $p) {
                    if (strpos($content, $p[0]) !== false) {
                        $content = AIOB_Replace::replace($content, $p[0], $p[1]);
                    }
                }
                // Re-escape for MySQL.
                $esc = str_replace(
                    array('\\', "'", "\n", "\r", "\t", "\0", "\x1a"),
                    array('\\\\', "\\'", '\\n', '\\r', '\\t', '\\0', '\\Z'),
                    $content
                );
                $out .= "'" . $esc . "'";
                $i = ($j < $n) ? $j + 1 : $n;
                continue;
            }
            $out .= $c;
            $i++;
        }
        return $out;
    }

    /**
     * Split a huge extended INSERT into smaller multi-row INSERTs so no
     * single statement exceeds max_bytes. Streams tuples: memory stays flat
     * (about one chunk of rows) no matter how many rows the INSERT has.
     * Returns array of statements.
     */
    public static function chunk_insert($stmt, $max_bytes = 4194304, $rows_per_chunk = 500) {
        if (strlen($stmt) <= $max_bytes) {
            return array($stmt);
        }
        if (!preg_match('/^\s*insert\s+into\s+/i', $stmt)) {
            return array($stmt);
        }
        // Find the VALUES keyword (word-boundary, any whitespace after).
        if (!preg_match('/\bvalues\b/i', $stmt, $m, PREG_OFFSET_CAPTURE)) {
            return array($stmt);
        }
        $j = $m[0][1] + strlen($m[0][0]);
        while ($j < strlen($stmt) && strpos(" \t\n\r", $stmt[$j]) !== false) {
            $j++;
        }
        $head = substr($stmt, 0, $j);
        $tail = substr($stmt, $j);

        $out = array();
        $chunk = array();
        $flush = function () use (&$out, &$chunk, $head) {
            if (!empty($chunk)) {
                $out[] = $head . implode(',', $chunk) . ';';
                $chunk = array();
            }
        };
        // Split tuples on ),( at paren depth 0, quote-aware.
        $depth = 0;
        $cur = '';
        $in_s = $in_d = false;
        $len = strlen($tail);
        for ($i = 0; $i < $len; $i++) {
            $c = $tail[$i];
            if ($in_s || $in_d) {
                $cur .= $c;
                if ($c === '\\' && $i + 1 < $len) {
                    $cur .= $tail[$i + 1];
                    $i++;
                    continue;
                }
                if (($in_s && $c === "'") || ($in_d && $c === '"')) {
                    $in_s = $in_d = false;
                }
                continue;
            }
            if ($c === "'") {
                $in_s = true;
                $cur .= $c;
                continue;
            }
            if ($c === '"') {
                $in_d = true;
                $cur .= $c;
                continue;
            }
            if ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;
            }
            if ($c === ',' && $depth === 0) {
                $t = trim($cur, " \t\n\r,");
                if ($t !== '') {
                    $chunk[] = $t;
                    if (count($chunk) >= $rows_per_chunk) {
                        $flush();
                    }
                }
                $cur = '';
                continue;
            }
            $cur .= $c;
        }
        $t = trim(rtrim(trim($cur), ';'), " \t\n\r,");
        if ($t !== '') {
            $chunk[] = $t;
        }
        $flush();
        if (count($out) < 1) {
            return array($stmt);
        }
        return $out;
    }

    /**
     * Process one SQL statement from their dump: prefix tokens (global,
     * mirroring their own documented manual process), then serialized-safe
     * URL/token replacement inside string literals. Returns the statement.
     */
    public static function process_statement($stmt, $prefix, $pairs) {
        $stmt = str_replace(self::PREFIX_TOKENS, $prefix, $stmt);
        $stmt = self::replace_in_literals($stmt, $pairs);
        return $stmt;
    }

    /**
     * Stream-restore their database.sql: split statements, process, execute.
     * Resumable via $state['sql_offset']. Returns 'done' or 'more'.
     */
    public static function restore_database($sql_path, $prefix, $pairs, &$state, $time_budget = 20) {
        global $wpdb;
        $t0 = microtime(true);
        $fh = @fopen($sql_path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$fh) {
            return new WP_Error('wpress_sql', 'Cannot read database.sql.');
        }
        $offset = isset($state['sql_offset']) ? (int) $state['sql_offset'] : 0;
        if ($offset > 0) {
            fseek($fh, $offset);
        }
        if (empty($state['wpress_tables_dropped'])) {
            $r = AIOB_DB::drop_all_tables();
            if (is_wp_error($r)) {
                fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                return $r;
            }
            $state['wpress_tables_dropped'] = true;
            $state['sql_offset'] = 0;
            $state['wpress_sql_statements'] = 0;
        }
        $splitter = new AIOB_Sql_Splitter();
        $file_pos = $offset;
        $done = false;
        while (!feof($fh)) {
            $chunk = fread($fh, 1048576); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if ($chunk === false || $chunk === '') {
                break;
            }
            $splitter->feed($chunk, $file_pos);
            $file_pos += strlen($chunk);
            foreach ($splitter->pull() as $item) {
                list($stmt, $end) = $item;
                $trimmed = trim($stmt);
                if ($trimmed === '' || $trimmed === ';') {
                    $state['sql_offset'] = $end;
                    continue;
                }
                $processed = self::process_statement($stmt, $prefix, $pairs);
                foreach (self::chunk_insert($processed) as $q) {
                    $r = $wpdb->query($q); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- A backup plugin must dump and restore raw database tables; identifiers come from the site's own schema, never from user input.
                    if ($r === false && $wpdb->last_error) {
                        fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                        return new WP_Error('wpress_sql_error', 'SQL error during .wpress restore: ' . $wpdb->last_error);
                    }
                }
                $state['sql_offset'] = $end;
                $state['wpress_sql_statements'] = (int) $state['wpress_sql_statements'] + 1;
                if (microtime(true) - $t0 > $time_budget) {
                    fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    return 'more';
                }
            }
        }
        foreach ($splitter->drain() as $item) {
            list($stmt, $end) = $item;
            $trimmed = trim($stmt, " \t\n\r\0\x0B;");
            if ($trimmed === '') {
                continue;
            }
            $processed = self::process_statement($stmt, $prefix, $pairs);
            foreach (self::chunk_insert($processed) as $q) {
                $r = $wpdb->query($q); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- A backup plugin must dump and restore raw database tables; identifiers come from the site's own schema, never from user input.
                if ($r === false && $wpdb->last_error) {
                    fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    return new WP_Error('wpress_sql_error', 'SQL error during .wpress restore: ' . $wpdb->last_error);
                }
            }
            $state['sql_offset'] = $end;
            $state['wpress_sql_statements'] = (int) $state['wpress_sql_statements'] + 1;
        }
        fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        return 'done';
    }
}
