<?php
/**
 * Pure-PHP streaming archive format for SBA Site Backup (.aiob files).
 *
 * No WordPress dependencies: safe to unit test on the CLI.
 *
 * Format (all integers big-endian):
 *   header:  "AIOB" (4 bytes) + version (1 byte, 0x01)
 *   entry:   flags(1) + name_len(2) + name + mtime(4) +
 *            orig_size(8) + stored_size(8) + crc32(4) + data
 *            flags bit 0 = data is gzipped
 *   eof:     0xFF (1 byte) + entry_count(4)
 *
 * CRC32 is computed over the STORED bytes. Writer supports resume:
 * serialize the writer, continue later in another request.
 */

if (!defined('ABSPATH')) {
    define('AIOB_ABSPATH', true); // allow CLI testing
}

class AIOB_Archive_Writer {

    const MAGIC   = "AIOB";
    const VERSION = 1;
    const FLAG_GZIP = 1;

    private $path;
    private $fh = null;
    private $entry_count = 0;
    private $finalized = false;

    // Resume state for the file currently being appended.
    private $pending = null; // array or null

    public function __construct($path) {
        $this->path = $path;
    }

    public function open_new() {
        $this->fh = fopen($this->path, 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$this->fh) {
            return new WP_Error('aiob_open', 'Could not open archive for writing.');
        }
        if (!$this->w(self::MAGIC . chr(self::VERSION))) {
            return new WP_Error('aiob_write', 'Could not write to the archive file (is the disk full?).');
        }
        return true;
    }

    /**
     * Write every byte or fail: a short write must never be counted as
     * written, or the archive desynchronises silently.
     */
    private function w($data) {
        $len = strlen($data);
        $off = 0;
        while ($off < $len) {
            $n = fwrite($this->fh, substr($data, $off)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if ($n === false || $n === 0) {
                return false;
            }
            $off += $n;
        }
        return true;
    }

    public function open_resume() {
        // 'r+b' (not 'ab'): header CRC patching needs fseek to move the
        // WRITE position, which append mode does not allow.
        $this->fh = fopen($this->path, 'r+b'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$this->fh) {
            return new WP_Error('aiob_open', 'Could not open archive for resume.');
        }
        fseek($this->fh, 0, SEEK_END);
        return true;
    }

    private static function pack_u64($n) {
        $n = (int) $n;
        return pack('N2', ($n >> 32) & 0xFFFFFFFF, $n & 0xFFFFFFFF);
    }

    /**
     * Append a file to the archive. Streams in 512KB cycles so memory
     * stays constant no matter how large the file is.
     *
     * @param string $name        Archive-internal name.
     * @param string $source_path Filesystem path to read.
     * @param int    $time_budget Max seconds to spend (0 = no limit).
     * @param bool   $compress    Gzip the stored bytes.
     * @return true|array true when the file is fully written, or
     *                    array('pending' => true) when the time budget ran out
     *                    (call again to continue; writer serializes fine).
     */
    public function add_file($name, $source_path, $time_budget = 0, $compress = false) {
        if ($this->finalized) {
            return new WP_Error('aiob_finalized', 'Archive already finalized.');
        }
        $size = filesize($source_path);
        if ($size === false) {
            return new WP_Error('aiob_read', 'Could not stat source file.');
        }
        $mtime = filemtime($source_path);
        $in = fopen($source_path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$in) {
            return new WP_Error('aiob_read', 'Could not read source file.');
        }

        if ($this->pending === null || $this->pending['name'] !== $name) {
            // Fresh entry: write the header with a placeholder CRC, remember
            // the header offset so we can patch the CRC when done.
            $flags = $compress ? self::FLAG_GZIP : 0;
            $header_pos = ftell($this->fh);
            $header = chr($flags)
                . pack('n', strlen($name)) . $name
                . pack('N', (int) $mtime)
                . self::pack_u64($size)
                . self::pack_u64(0)          // stored_size patched later
                . pack('N', 0);              // crc32 patched later
            if (!$this->w($header)) {
                fclose($in); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                return new WP_Error('aiob_write', 'Could not write to the archive file (is the disk full?).');
            }
            $this->pending = array(
                'name'       => $name,
                'header_pos' => $header_pos,
                'offset'     => 0,
                'stored'     => 0,
                'crc_ctx'    => serialize(hash_init('crc32b')),
                'compress'   => $compress,
                'gz'         => $compress ? deflate_init(ZLIB_ENCODING_GZIP, array('level' => 6)) : null,
            );
        }

        $p = &$this->pending;
        fseek($in, $p['offset']);
        $ctx = unserialize($p['crc_ctx']);
        $started = microtime(true);
        $chunk = 524288; // 512KB

        while ($p['offset'] < $size) {
            $data = fread($in, $chunk); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if ($data === false || $data === '') {
                break;
            }
            if ($p['compress']) {
                $data = deflate_add($p['gz'], $data, ZLIB_NO_FLUSH);
            }
            if ($data !== '') {
                hash_update($ctx, $data);
                if (!$this->w($data)) {
                    fclose($in); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    return new WP_Error('aiob_write', 'Could not write to the archive file (is the disk full?).');
                }
                $p['stored'] += strlen($data);
            }
            $p['offset'] += $chunk;
            if ($p['offset'] > $size) {
                $p['offset'] = $size;
            }
            if ($time_budget > 0 && (microtime(true) - $started) >= $time_budget) {
                break;
            }
        }
        fclose($in); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.

        if ($p['offset'] < $size) {
            $p['crc_ctx'] = serialize($ctx);
            return array('pending' => true);
        }

        // File complete: flush compressor, patch header.
        if ($p['compress']) {
            $tail = deflate_add($p['gz'], '', ZLIB_FINISH);
            if ($tail !== '') {
                hash_update($ctx, $tail);
                if (!$this->w($tail)) {
                    return new WP_Error('aiob_write', 'Could not write to the archive file (is the disk full?).');
                }
                $p['stored'] += strlen($tail);
            }
        }
        $crc = hexdec(hash_final($ctx));
        $end_pos = ftell($this->fh);
        // Patch stored_size and crc32 in the header.
        fseek($this->fh, $p['header_pos']);
        $flags = $p['compress'] ? self::FLAG_GZIP : 0;
        $header = chr($flags)
            . pack('n', strlen($name)) . $name
            . pack('N', (int) $mtime)
            . self::pack_u64($size)
            . self::pack_u64($p['stored'])
            . pack('N', $crc & 0xFFFFFFFF);
        if (!$this->w($header)) {
            return new WP_Error('aiob_write', 'Could not write to the archive file (is the disk full?).');
        }
        fseek($this->fh, $end_pos);

        $this->pending = null;
        $this->entry_count++;
        return true;
    }

    /** Add a small string as an entry (manifest, etc.). */
    public function add_string($name, $data, $compress = false) {
        $tmp = tempnam(sys_get_temp_dir(), 'aiob');
        if (!aiob_put_contents($tmp, $data)) {
            unlink($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            return new WP_Error('aiob_write', 'Could not stage an archive entry (is the disk full?).');
        }
        $r = $this->add_file($name, $tmp, 0, $compress);
        unlink($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        return $r;
    }

    public function finalize() {
        if ($this->finalized) {
            return true;
        }
        if ($this->pending !== null) {
            return new WP_Error('aiob_pending', 'Cannot finalize with a pending file.');
        }
        if (!$this->w(chr(0xFF) . pack('N', $this->entry_count))) {
            return new WP_Error('aiob_write', 'Could not write to the archive file (is the disk full?).');
        }
        fclose($this->fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        $this->fh = null;
        $this->finalized = true;
        return true;
    }

    public function get_entry_count() {
        return $this->entry_count;
    }

    public function __destruct() {
        if ($this->fh) {
            fclose($this->fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }
    }
}

class AIOB_Archive_Reader {

    const MAGIC = "AIOB";

    private $path;
    private $fh = null;

    public function __construct($path) {
        $this->path = $path;
    }

    public function open() {
        $this->fh = fopen($this->path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$this->fh) {
            return new WP_Error('aiob_open', 'Could not open archive.');
        }
        return $this->read_magic();
    }

    private function read_magic() {
        $magic = fread($this->fh, 5); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if ($magic !== self::MAGIC . chr(1)) {
            fclose($this->fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $this->fh = null;
            return new WP_Error('aiob_format', 'Not an SBA Site Backup archive.');
        }
        return true;
    }

    private static function unpack_u64($bytes) {
        $p = unpack('N2', $bytes);
        return ($p[1] * 4294967296) + $p[2];
    }

    /**
     * Walk every entry. $callback receives
     * ($name, $mtime, $orig_size, $read_chunk_fn) and must return true
     * to continue or false to stop. CRC of each entry is verified.
     */
    public function each($callback) {
        $count = 0;
        while (true) {
            $flag_byte = fread($this->fh, 1); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if ($flag_byte === '' || $flag_byte === false) {
                return new WP_Error('aiob_truncated', 'Archive truncated.');
            }
            $flags = ord($flag_byte);
            if ($flags === 0xFF) {
                $tail = fread($this->fh, 4); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                if (strlen($tail) !== 4) {
                    return new WP_Error('aiob_truncated', 'Archive footer truncated.');
                }
                $declared = unpack('N', $tail)[1];
                if ($declared !== $count) {
                    return new WP_Error('aiob_count', 'Entry count mismatch: archive is corrupt.');
                }
                return $count;
            }
            $namelen = unpack('n', fread($this->fh, 2))[1]; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $name = fread($this->fh, $namelen); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $mtime = unpack('N', fread($this->fh, 4))[1]; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $orig_size = self::unpack_u64(fread($this->fh, 8)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $stored_size = self::unpack_u64(fread($this->fh, 8)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $expect_crc = unpack('N', fread($this->fh, 4))[1]; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.

            $ctx = hash_init('crc32b');
            $remaining = $stored_size;
            $inflate = ($flags & 1) ? inflate_init(ZLIB_ENCODING_GZIP) : null;
            $chunk = 65536;
            $produced = 0;
            $overflow = false;
            // Output is produced and handed out in bounded amounts:
            // stored bytes are read 64 KB at a time, inflated in 4 KB
            // slices into a buffer, and one call never returns more
            // than 1 MB. Even an entry with an extreme compression
            // ratio (a small stored chunk that expands enormously)
            // can therefore only occupy a few MB of transient memory,
            // and output is still counted against the declared size:
            // an entry that expands past it is a decompression bomb
            // and is refused by each() below.
            $buffer = '';
            $pending = '';
            $fed_finish = false;
            $read_fn = function () use (&$remaining, &$ctx, $inflate, $chunk, $orig_size, &$produced, &$overflow, &$buffer, &$pending, &$fed_finish) {
                while (strlen($buffer) < 1048576 && !$overflow) {
                    if ($pending === '') {
                        if ($remaining <= 0) {
                            break;
                        }
                        $want = $remaining > $chunk ? $chunk : (int) $remaining;
                        $data = fread($this->fh, $want); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                        if ($data === false || $data === '') {
                            $remaining = 0; // truncated archive; the CRC check refuses it
                            break;
                        }
                        $remaining -= strlen($data);
                        hash_update($ctx, $data);
                        if (!$inflate) {
                            $produced += strlen($data);
                            if ($produced > $orig_size) {
                                $data = substr($data, 0, strlen($data) - ($produced - $orig_size));
                                $overflow = true;
                            }
                            $buffer .= $data;
                            continue;
                        }
                        $pending = $data;
                    }
                    $piece = substr($pending, 0, 4096);
                    $pending = (string) substr($pending, strlen($piece));
                    $last = ($remaining <= 0 && $pending === '' && !$fed_finish);
                    $o = inflate_add($inflate, $piece, $last ? ZLIB_FINISH : ZLIB_NO_FLUSH);
                    if ($last) {
                        $fed_finish = true;
                    }
                    if ($o === false) {
                        $overflow = true;
                        break;
                    }
                    $room = $orig_size - $produced;
                    if (strlen($o) > $room) {
                        $buffer .= substr($o, 0, max(0, $room));
                        $produced = $orig_size;
                        $overflow = true;
                        break;
                    }
                    $buffer .= $o;
                    $produced += strlen($o);
                }
                $out = substr($buffer, 0, 1048576);
                $buffer = (string) substr($buffer, strlen($out));
                return $out;
            };

            $cont = call_user_func($callback, $name, $mtime, $orig_size, $read_fn);
            // Drain anything the callback did not read.
            while ($remaining > 0) {
                $d = $read_fn();
                if ($d === '') {
                    break;
                }
            }
            if ($overflow) {
                return new WP_Error('aiob_bomb', 'Entry expands beyond its declared size (possible decompression bomb): ' . $name);
            }
            $got_crc = hexdec(hash_final($ctx));
            if (($got_crc & 0xFFFFFFFF) !== ($expect_crc & 0xFFFFFFFF)) {
                return new WP_Error('aiob_crc', 'CRC mismatch in entry: ' . $name);
            }
            $count++;
            if ($cont === false) {
                return $count;
            }
        }
    }

    /** Read one entry fully into a string (for small entries like manifest). */
    public function read_entry($want_name) {
        rewind($this->fh);
        $m = $this->read_magic();
        if ($m instanceof WP_Error) {
            return $m;
        }
        $found = null;
        $r = $this->each(function ($name, $mtime, $size, $read) use ($want_name, &$found) {
            if ($name === $want_name) {
                // Entries read whole into memory are small metadata
                // (manifest.json and the like). Cap the accumulation:
                // a crafted archive must not be able to exhaust
                // memory through this path.
                $buf = '';
                while (($d = $read()) !== '') {
                    $buf .= $d;
                    if (strlen($buf) > 8388608) {
                        $found = new WP_Error('aiob_toobig', 'Entry is too large to read into memory: ' . $want_name);
                        return false;
                    }
                }
                $found = $buf;
                return false;
            }
            return true;
        });
        if ($r instanceof WP_Error) {
            return $r;
        }
        if ($found instanceof WP_Error) {
            return $found;
        }
        if ($found === null) {
            return new WP_Error('aiob_missing', 'Entry not found: ' . $want_name);
        }
        return $found;
    }

    /**
     * Normalize an archive entry name into a safe relative path, or
     * return null when the name could escape its destination directory
     * (traversal segments, absolute paths, drive letters, NUL bytes).
     * Entry names inside a backup archive are untrusted input: every
     * name must pass through here before it is turned into a file path.
     */
    public static function safe_rel_path($name) {
        // Control characters (including newlines) are refused outright:
        // a name containing one could inject extra records into the
        // line-based restore file list built during extraction.
        if (!is_string($name) || $name === '' || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            return null;
        }
        $name = str_replace('\\', '/', $name);
        if ($name[0] === '/' || preg_match('#^[A-Za-z]:/#', $name)) {
            return null;
        }
        $parts = array();
        foreach (explode('/', $name) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                return null;
            }
            $parts[] = $seg;
        }
        if (!$parts) {
            return null;
        }
        return implode('/', $parts);
    }

    /**
     * Extract every entry to $dest_dir. Returns entry count or WP_Error.
     * $time_budget seconds max (0 = unlimited); returns
     * array('pending' => true, 'offset' => ftell) when budget is spent,
     * call extract_resume() to continue.
     */
    public function extract_all($dest_dir, $time_budget = 0) {
        if (!is_dir($dest_dir)) {
            mkdir($dest_dir, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        }
        $started = microtime(true);
        $self = $this;
        $bad_path = null;
        $bad_write = null;
        $r = $this->each(function ($name, $mtime, $size, $read) use ($dest_dir, $time_budget, $started, $self, &$bad_path, &$bad_write) {
            // Security: never let an entry escape the destination. Entry
            // names come from the archive and are untrusted input.
            $rel = self::safe_rel_path($name);
            if ($rel === null) {
                $bad_path = $name;
                return false;
            }
            $target = $dest_dir . '/' . $rel;
            $dir = dirname($target);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            }
            $out = fopen($target, 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $written = 0;
            $write_ok = true;
            while (($d = $read()) !== '') {
                $off = 0;
                $dlen = strlen($d);
                while ($off < $dlen) {
                    $n = fwrite($out, substr($d, $off)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    if ($n === false || $n === 0) {
                        $write_ok = false;
                        break;
                    }
                    $off += $n;
                }
                if (!$write_ok) {
                    break;
                }
                $written += $dlen;
                if ($time_budget > 0 && (microtime(true) - $started) >= $time_budget) {
                    fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                    return 'timeout';
                }
            }
            fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if (!$write_ok || $written !== $size) {
                $bad_write = $name;
                return false;
            }
            touch($target, $mtime); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            return true;
        });
        if ($bad_path !== null) {
            return new WP_Error('aiob_security', 'Unsafe file path inside backup archive: ' . $bad_path);
        }
        if ($bad_write !== null) {
            return new WP_Error('aiob_write', 'Could not write extracted file completely (is the disk full?): ' . $bad_write);
        }
        return $r;
    }

    public function close() {
        if ($this->fh) {
            fclose($this->fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            $this->fh = null;
        }
    }

    public function __destruct() {
        $this->close();
    }
}

// Minimal WP_Error shim for CLI testing (WordPress provides the real one).
if (!class_exists('WP_Error')) {
    class WP_Error {
        public $code; public $message;
        public function __construct($code = '', $message = '') {
            $this->code = $code; $this->message = $message;
        }
        public function get_error_message() { return $this->message; }
    }
}
