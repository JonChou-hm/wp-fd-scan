<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Backups stream multi-gigabyte files with seek/append/resume, which WP_Filesystem does not support. All paths are inside the plugin's protected backup folder or files being backed up.

/**
 * Append-only, resumable ZIP (ZIP64-capable) writer.
 *
 * Why not ZipArchive: libzip rewrites the whole archive on every close(), so adding
 * files across many short requests becomes quadratic on large sites. This writer only
 * ever appends, keeps central-directory records in a side file, and can pause in the
 * middle of a large file (deflate streams are flushed at a byte boundary and continued
 * with a fresh compressor, CRCs are combined across segments). Needs only zlib.
 *
 * State shape: path, cd_path, offset, cd_size, entries, cur (file in progress or null)
 */
final class SWPB_Zip_Writer
{
    private const CHUNK = 1048576;
    private const ZIP64_THRESHOLD = 0xFFFFFFFF - 16 * 1048576;
    private const MADE_BY = 0x033F; // UNIX, spec 6.3
    private const STORE_EXT = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic', 'ico',
        'mp4', 'm4v', 'mov', 'avi', 'mkv', 'webm', 'mp3', 'm4a', 'aac', 'ogg', 'oga', 'flac', 'opus',
        'zip', 'gz', 'tgz', 'bz2', 'xz', '7z', 'rar', 'zst', 'br', 'jar',
        'woff', 'woff2', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp', 'epub', 'pdf',
    ];

    public static function new_state(string $path): array
    {
        return [
            'path' => $path,
            'cd_path' => $path . '.cd',
            'offset' => 0,
            'cd_size' => 0,
            'entries' => 0,
            'cur' => null,
        ];
    }

    /**
     * Open the archive for appending, discarding anything written after the last commit
     * (e.g. by a request that was killed mid-write). Returns [zipHandle, cdHandle].
     */
    public static function open(array &$state): array
    {
        $zip = fopen($state['path'], 'c+b');
        $cd = fopen($state['cd_path'], 'c+b');
        if (!$zip || !$cd) {
            throw new SWPB_Exception(esc_html(__('Could not write the files archive. Check that the backup folder is writable and has free space.', 'seljebackup')));
        }
        ftruncate($zip, (int)$state['offset']);
        ftruncate($cd, (int)$state['cd_size']);
        fseek($zip, 0, SEEK_END);
        fseek($cd, 0, SEEK_END);
        return [$zip, $cd];
    }

    public static function close(array $handles): void
    {
        foreach ($handles as $h) {
            if (is_resource($h)) {
                fflush($h);
                fclose($h);
            }
        }
    }

    /**
     * Add (or continue adding) a file. Returns true when the file is complete,
     * false when the deadline was reached; call again with the same arguments to continue.
     */
    public static function add_file(array &$state, array $handles, string $abs, string $zip_name, int $size, int $mtime, float $deadline): bool
    {
        [$zip, $cd] = $handles;

        if (!$state['cur']) {
            $ext = strtolower(pathinfo($zip_name, PATHINFO_EXTENSION));
            $method = ($size === 0 || in_array($ext, self::STORE_EXT, true) || $size > 1024 * 1048576) ? 0 : 8;
            $zip64 = $size >= self::ZIP64_THRESHOLD;
            $header = self::local_header($zip_name, $method, $mtime, $zip64);

            $state['cur'] = [
                'name' => $zip_name,
                'header_offset' => (int)$state['offset'],
                'header_len' => strlen($header),
                'method' => $method,
                'zip64' => $zip64,
                'mtime' => $mtime,
                'read' => 0,
                'written' => 0,
                'crc' => 0,
            ];
            fwrite($zip, $header);
            $state['offset'] += strlen($header);
        }

        $cur = &$state['cur'];
        $src = @fopen($abs, 'rb');
        if (!$src) {
            // File vanished or became unreadable after the scan: store it empty rather than fail the backup.
            $size = (int)$cur['read'];
        } else {
            fseek($src, (int)$cur['read']);
        }

        $deflate = $cur['method'] === 8 ? deflate_init(ZLIB_ENCODING_RAW, ['level' => 6]) : null;
        $hash = hash_init('crc32b');
        $segment_len = 0;
        $finished = false;

        while (true) {
            $remaining = $size - (int)$cur['read'];
            $data = ($src && $remaining > 0) ? (string)fread($src, (int)min(self::CHUNK, $remaining)) : '';
            $eof = $data === '' || ((int)$cur['read'] + strlen($data)) >= $size;

            if ($data !== '') {
                hash_update($hash, $data);
                $segment_len += strlen($data);
                $cur['read'] += strlen($data);
            }

            $out_of_time = !$eof && microtime(true) >= $deadline;

            if ($deflate) {
                $flush = $eof ? ZLIB_FINISH : ($out_of_time ? ZLIB_FULL_FLUSH : ZLIB_NO_FLUSH);
                $out = deflate_add($deflate, $data, $flush);
            } else {
                $out = $data;
            }
            if ($out !== '' && $out !== false) {
                fwrite($zip, $out);
                $cur['written'] += strlen($out);
            }

            if ($eof) {
                $finished = true;
                break;
            }
            if ($out_of_time) {
                break;
            }
        }
        if ($src) {
            fclose($src);
        }

        $cur['crc'] = self::crc32_combine((int)$cur['crc'], (int)hexdec(hash_final($hash)), $segment_len);
        $state['offset'] = (int)$cur['header_offset'] + (int)$cur['header_len'] + (int)$cur['written'];

        if (!$finished) {
            unset($cur);
            return false;
        }

        self::patch_local_header($zip, $cur);
        fseek($zip, 0, SEEK_END);

        $record = self::central_record($cur);
        fwrite($cd, $record);
        $state['cd_size'] += strlen($record);
        $state['entries']++;
        unset($cur);
        $state['cur'] = null;
        return true;
    }

    /**
     * Add a small in-memory file (e.g. the manifest or a cleaned wp-config.php).
     */
    public static function add_string(array &$state, array $handles, string $zip_name, string $data, int $mtime = 0): void
    {
        [$zip, $cd] = $handles;
        $mtime = $mtime > 0 ? $mtime : time();
        $compressed = (string)gzdeflate($data, 6);
        $header = self::local_header($zip_name, 8, $mtime, false);
        $cur = [
            'name' => $zip_name,
            'header_offset' => (int)$state['offset'],
            'header_len' => strlen($header),
            'method' => 8,
            'zip64' => false,
            'mtime' => $mtime,
            'read' => strlen($data),
            'written' => strlen($compressed),
            'crc' => crc32($data),
        ];
        fwrite($zip, $header);
        fwrite($zip, $compressed);
        $state['offset'] += strlen($header) + strlen($compressed);
        self::patch_local_header($zip, $cur);
        fseek($zip, 0, SEEK_END);
        $record = self::central_record($cur);
        fwrite($cd, $record);
        $state['cd_size'] += strlen($record);
        $state['entries']++;
    }

    /**
     * Write the central directory and end records. The archive is complete afterwards.
     */
    public static function finalize(array &$state, array $handles): void
    {
        [$zip, $cd] = $handles;

        $cd_offset = (int)$state['offset'];
        $cd_size = (int)$state['cd_size'];
        $entries = (int)$state['entries'];

        fseek($cd, 0);
        while (!feof($cd)) {
            $buf = fread($cd, self::CHUNK);
            if ($buf === false || $buf === '') {
                break;
            }
            fwrite($zip, $buf);
        }

        $end = '';
        $need64 = $entries >= 0xFFFF || $cd_size >= 0xFFFFFFFF || $cd_offset >= 0xFFFFFFFF;
        if ($need64) {
            $z64_offset = $cd_offset + $cd_size;
            $end .= pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $entries, $entries, $cd_size, $cd_offset);
            $end .= pack('VVPV', 0x07064b50, 0, $z64_offset, 1);
        }
        $end .= pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            min($entries, 0xFFFF),
            min($entries, 0xFFFF),
            min($cd_size, 0xFFFFFFFF),
            min($cd_offset, 0xFFFFFFFF),
            0
        );
        fwrite($zip, $end);
        $state['offset'] = $cd_offset + $cd_size + strlen($end);
    }

    private static function local_header(string $name, int $method, int $mtime, bool $zip64): string
    {
        [$time, $date] = self::dos_time($mtime);
        $extra = $zip64 ? pack('vvPP', 0x0001, 16, 0, 0) : '';
        $sentinel = $zip64 ? 0xFFFFFFFF : 0;
        return pack(
            'VvvvvvVVVvv',
            0x04034b50,
            $zip64 ? 45 : 20,
            0x0800, // UTF-8 names
            $method,
            $time,
            $date,
            0,
            $sentinel,
            $sentinel,
            strlen($name),
            strlen($extra)
        ) . $name . $extra;
    }

    private static function patch_local_header($zip, array $cur): void
    {
        fseek($zip, (int)$cur['header_offset'] + 14);
        if ($cur['zip64']) {
            fwrite($zip, pack('V', $cur['crc']));
            fseek($zip, (int)$cur['header_offset'] + 30 + strlen((string)$cur['name']) + 4);
            fwrite($zip, pack('PP', (int)$cur['read'], (int)$cur['written']));
        } else {
            fwrite($zip, pack('VVV', $cur['crc'], (int)$cur['written'], (int)$cur['read']));
        }
    }

    private static function central_record(array $cur): string
    {
        [$time, $date] = self::dos_time((int)$cur['mtime']);
        $usize = (int)$cur['read'];
        $csize = (int)$cur['written'];
        $offset = (int)$cur['header_offset'];

        $big_sizes = $cur['zip64'] || $usize >= 0xFFFFFFFF || $csize >= 0xFFFFFFFF;
        $big_offset = $offset >= 0xFFFFFFFF;

        $extra_data = '';
        if ($big_sizes) {
            $extra_data .= pack('PP', $usize, $csize);
        }
        if ($big_offset) {
            $extra_data .= pack('P', $offset);
        }
        $extra = $extra_data !== '' ? pack('vv', 0x0001, strlen($extra_data)) . $extra_data : '';
        $name = (string)$cur['name'];

        return pack(
            'VvvvvvvVVVvvvvvVV',
            0x02014b50,
            self::MADE_BY,
            $extra !== '' ? 45 : 20,
            0x0800,
            (int)$cur['method'],
            $time,
            $date,
            (int)$cur['crc'],
            $big_sizes ? 0xFFFFFFFF : $csize,
            $big_sizes ? 0xFFFFFFFF : $usize,
            strlen($name),
            strlen($extra),
            0,
            0,
            0,
            (0100644 << 16) & 0xFFFFFFFF,
            $big_offset ? 0xFFFFFFFF : $offset
        ) . $name . $extra;
    }

    private static function dos_time(int $ts): array
    {
        $ts = max($ts, 315532800); // 1980-01-01, the earliest DOS date
        $d = getdate($ts);
        $time = ($d['hours'] << 11) | ($d['minutes'] << 5) | intdiv($d['seconds'], 2);
        $date = (($d['year'] - 1980) << 9) | ($d['mon'] << 5) | $d['mday'];
        return [$time, $date];
    }

    /**
     * CRC-32 of A+B given crc(A), crc(B) and len(B). Port of zlib's crc32_combine().
     */
    public static function crc32_combine(int $crc1, int $crc2, int $len2): int
    {
        if ($len2 <= 0) {
            return $crc1;
        }

        $odd = [0xEDB88320];
        $row = 1;
        for ($n = 1; $n < 32; $n++) {
            $odd[$n] = $row;
            $row <<= 1;
        }
        $even = self::gf2_square($odd);
        $odd = self::gf2_square($even);

        do {
            $even = self::gf2_square($odd);
            if ($len2 & 1) {
                $crc1 = self::gf2_times($even, $crc1);
            }
            $len2 >>= 1;
            if ($len2 === 0) {
                break;
            }
            $odd = self::gf2_square($even);
            if ($len2 & 1) {
                $crc1 = self::gf2_times($odd, $crc1);
            }
            $len2 >>= 1;
        } while ($len2 !== 0);

        return ($crc1 ^ $crc2) & 0xFFFFFFFF;
    }

    private static function gf2_times(array $mat, int $vec): int
    {
        $sum = 0;
        $i = 0;
        while ($vec) {
            if ($vec & 1) {
                $sum ^= $mat[$i];
            }
            $vec >>= 1;
            $i++;
        }
        return $sum;
    }

    private static function gf2_square(array $mat): array
    {
        $square = [];
        for ($n = 0; $n < 32; $n++) {
            $square[$n] = self::gf2_times($mat, $mat[$n]);
        }
        return $square;
    }
}
