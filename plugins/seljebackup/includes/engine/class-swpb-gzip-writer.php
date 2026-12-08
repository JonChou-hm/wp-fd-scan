<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Streams large compressed output with seek/truncate/resume, which WP_Filesystem does not support.

/**
 * Writes ONE standard gzip stream across many short requests.
 *
 * Appending a new gzip "member" per request would be simpler, but some tools (for example
 * PHP's gzdecode()) only read the first member and would silently import a partial
 * database. Instead each request continues the same deflate stream: it ends with a
 * full flush (a clean byte boundary), the next request starts a fresh compressor, and
 * the CRC-32 is combined across requests. The result is a normal single-member .gz file.
 *
 * State (kept in the job between requests): size (committed bytes), crc, isize, started.
 */
final class SWPB_Gzip_Writer
{
    /** @var resource */
    private $handle;
    /** @var resource|\DeflateContext */
    private $deflate;
    /** @var \HashContext */
    private $hash;
    private int $segment_len = 0;
    private array $state;
    /**
     * The most recent write is held back so the flush at the end of a request can be sent
     * together with real data: PHP's deflate_add() ignores a FULL_FLUSH with empty input,
     * which would leave compressed data stuck in the compressor.
     */
    private string $pending = '';

    public static function new_state(): array
    {
        return ['size' => 0, 'crc' => 0, 'isize' => 0, 'started' => false];
    }

    /**
     * Open for appending; anything written after the last commit (by a request that died) is discarded.
     */
    public function __construct(string $path, array $state)
    {
        $handle = fopen($path, 'c+b');
        if (!$handle) {
            throw new SWPB_Exception(esc_html__('Could not write the database backup file. Check that the backup folder is writable.', 'seljebackup'));
        }
        ftruncate($handle, (int)$state['size']);
        fseek($handle, 0, SEEK_END);
        if (empty($state['started'])) {
            // gzip header: magic, deflate, no flags, no mtime, no extra flags, OS = unknown.
            fwrite($handle, "\x1f\x8b\x08\x00\x00\x00\x00\x00\x00\xff");
            $state['started'] = true;
        }
        $this->handle = $handle;
        $this->state = $state;
        $this->deflate = deflate_init(ZLIB_ENCODING_RAW, ['level' => 6]);
        $this->hash = hash_init('crc32b');
    }

    public function write(string $data): void
    {
        if ($data === '') {
            return;
        }
        hash_update($this->hash, $data);
        $this->segment_len += strlen($data);
        if ($this->pending !== '') {
            $out = deflate_add($this->deflate, $this->pending, ZLIB_NO_FLUSH);
            if ($out !== '' && $out !== false) {
                fwrite($this->handle, $out);
            }
        }
        $this->pending = $data;
    }

    /**
     * End this request's part at a clean boundary and return the state to save.
     */
    public function commit(): array
    {
        $this->end_segment(ZLIB_FULL_FLUSH);
        fclose($this->handle);
        return $this->state;
    }

    /**
     * Finish the stream (final deflate block + gzip trailer). The file is complete afterwards.
     */
    public function finish(): array
    {
        $this->end_segment(ZLIB_FINISH);
        fwrite($this->handle, pack('VV', $this->state['crc'], $this->state['isize'] & 0xFFFFFFFF));
        fflush($this->handle);
        $this->state['size'] = (int)ftell($this->handle);
        fclose($this->handle);
        return $this->state;
    }

    private function end_segment(int $flush): void
    {
        // With nothing written in this request the compressor holds no data, so an
        // (ignored) empty FULL_FLUSH is harmless; an empty FINISH is handled by PHP.
        $out = deflate_add($this->deflate, $this->pending, $flush);
        $this->pending = '';
        if ($out !== '' && $out !== false) {
            fwrite($this->handle, $out);
        }
        fflush($this->handle);
        $this->state['crc'] = SWPB_Zip_Writer::crc32_combine((int)$this->state['crc'], (int)hexdec(hash_final($this->hash)), $this->segment_len);
        $this->state['isize'] = (int)$this->state['isize'] + $this->segment_len;
        $this->state['size'] = (int)ftell($this->handle);
        $this->segment_len = 0;
        $this->hash = hash_init('crc32b');
    }
}
