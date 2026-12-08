<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * Every file in a zip, by fingerprint: a real reference for a part of the
 * site that wordpress.org publishes no checksums for.
 *
 * A premium plugin or a theme is otherwise compared with the first copy
 * OwnerTrail saw, and on a site that was already infected that copy is the
 * infection. The vendor's own zip (or, for a wordpress.org theme, the
 * official one) says what the release really holds, file by file.
 *
 * The zip is only read. Nothing in it is extracted, written, included or
 * run, and this class never deletes or writes a file: the caller owns the
 * temporary zip and removes it. Each entry is hashed as a stream, so a large
 * file never sits in memory, and the declared and the actual sizes are both
 * capped, so a zip bomb stops early.
 */
final class ZipManifest
{
    const MAX_ENTRIES = 15000;
    /** Total uncompressed bytes hashed: a zip-bomb guard. */
    const MAX_BYTES = 262144000; // 250 MB uncompressed
    const CHUNK = 65536;

    const ZIP_UNAVAILABLE = 'zip_unavailable';
    const UNREADABLE = 'unreadable';
    const EMPTY_ZIP = 'empty';
    const TOO_LARGE = 'too_large';
    const UNSAFE_PATH = 'unsafe_path';

    /**
     * @param int $maxEntries entries the zip may hold at most (a seam for tests)
     * @param int $maxBytes   uncompressed bytes it may hold at most
     *
     * @return array{root: string, files: array<string, array{md5: string, sha256: string, size: int}>}|string
     *   paths relative to the package folder, '/' separated, with one top
     *   folder shared by every entry stripped and reported as root; or an
     *   error code
     */
    public static function fromZip(string $zipPath, int $maxEntries = self::MAX_ENTRIES, int $maxBytes = self::MAX_BYTES)
    {
        if (!class_exists('ZipArchive')) {
            return self::ZIP_UNAVAILABLE;
        }
        if (!is_file($zipPath) || !is_readable($zipPath)) {
            return self::UNREADABLE;
        }
        $zip = new \ZipArchive();
        $flags = defined('ZipArchive::RDONLY') ? \ZipArchive::RDONLY : 0;
        if ($zip->open($zipPath, $flags) !== true) {
            return self::UNREADABLE;
        }
        try {
            return self::read($zip, $maxEntries, $maxBytes);
        } finally {
            $zip->close();
        }
    }

    /** @return array|string */
    private static function read(\ZipArchive $zip, int $maxEntries, int $maxBytes)
    {
        if ($zip->numFiles > $maxEntries) {
            return self::TOO_LARGE;
        }

        // First every name, before a single byte is hashed: one unsafe path
        // anywhere means the zip is not trusted at all.
        $entries = array();
        $declared = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat) || !isset($stat['name'])) {
                return self::UNREADABLE;
            }
            $name = (string) $stat['name'];
            $parts = self::parts($name);
            if ($parts === null) {
                return self::UNSAFE_PATH;
            }
            if ($parts === array() || substr(str_replace(chr(92), '/', $name), -1) === '/' || self::ignored($parts)) {
                continue; // a folder, or a macOS archive leftover
            }
            $declared += isset($stat['size']) ? (int) $stat['size'] : 0;
            if ($declared > $maxBytes) {
                return self::TOO_LARGE;
            }
            $entries[] = array('name' => $name, 'parts' => $parts);
        }
        if ($entries === array()) {
            return self::EMPTY_ZIP;
        }

        $root = self::sharedRoot($entries);
        $files = array();
        $total = 0;
        foreach ($entries as $entry) {
            $parts = $root !== '' ? array_slice($entry['parts'], 1) : $entry['parts'];
            $relative = implode('/', $parts);
            if (!PathGuard::relative($relative)) {
                return self::UNSAFE_PATH;
            }
            $hashed = self::hash($zip, $entry['name'], $maxBytes - $total);
            if (!is_array($hashed)) {
                return $hashed;
            }
            $total += $hashed['size'];
            $files[$relative] = $hashed;
        }
        ksort($files);

        return array('root' => $root, 'files' => $files);
    }

    /**
     * An entry name as path segments; null when it is unsafe anywhere: an
     * absolute path, a drive letter, a null byte or a step up. Windows tools
     * write backslashes, so those are read as separators first.
     *
     * @return string[]|null
     */
    private static function parts(string $name): ?array
    {
        if (strpos($name, "\0") !== false) {
            return null;
        }
        $name = str_replace(chr(92), '/', $name);
        if ($name !== '' && ($name[0] === '/' || preg_match('#^[A-Za-z]:#', $name))) {
            return null;
        }
        $parts = array();
        foreach (explode('/', $name) as $part) {
            if ($part === '..') {
                return null;
            }
            if ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }

        return $parts;
    }

    /** @param string[] $parts */
    private static function ignored(array $parts): bool
    {
        return $parts[0] === '__MACOSX' || end($parts) === '.DS_Store';
    }

    /** The one top folder every entry sits in, or '' when there is none. */
    private static function sharedRoot(array $entries): string
    {
        $root = null;
        foreach ($entries as $entry) {
            if (count($entry['parts']) < 2) {
                return '';
            }
            if ($root === null) {
                $root = $entry['parts'][0];
            } elseif ($entry['parts'][0] !== $root) {
                return '';
            }
        }

        return (string) $root;
    }

    /** @return array{md5: string, sha256: string, size: int}|string */
    private static function hash(\ZipArchive $zip, string $name, int $budget)
    {
        $stream = $zip->getStream($name);
        if ($stream === false) {
            return self::UNREADABLE;
        }
        $md5 = hash_init('md5');
        $sha256 = hash_init('sha256');
        $size = 0;
        try {
            while (!feof($stream)) {
                $chunk = fread($stream, self::CHUNK); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- a zip entry stream from ZipArchive::getStream(); WP_Filesystem cannot read inside a zip.
                if ($chunk === false) {
                    return self::UNREADABLE;
                }
                if ($chunk === '') {
                    break;
                }
                $size += strlen($chunk);
                // The declared size can lie; the bytes actually read cannot.
                if ($size > $budget) {
                    return self::TOO_LARGE;
                }
                hash_update($md5, $chunk);
                hash_update($sha256, $chunk);
            }
        } finally {
            fclose($stream); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the ZipArchive::getStream() entry stream opened above.
        }

        return array('md5' => hash_final($md5), 'sha256' => hash_final($sha256), 'size' => $size);
    }

    /**
     * The share of the zip's code files that exist on disk: near 1 for this
     * product's zip, near 0 for another's. Without any code file in the zip,
     * every file counts.
     *
     * @param array    $manifest  fromZip()'s array, or its files map
     * @param string[] $diskPaths relative paths on disk
     */
    public static function overlap(array $manifest, array $diskPaths): float
    {
        $files = isset($manifest['files']) && is_array($manifest['files']) ? $manifest['files'] : $manifest;
        $paths = array_map('strval', array_keys($files));
        $code = array_values(array_filter($paths, array(Checker::class, 'code')));
        $wanted = $code !== array() ? $code : $paths;
        if ($wanted === array()) {
            return 0.0;
        }
        $disk = array_flip(array_map('strval', array_values($diskPaths)));
        $found = 0;
        foreach ($wanted as $path) {
            if (isset($disk[$path])) {
                $found++;
            }
        }

        return $found / count($wanted);
    }

    /**
     * The shape Checker::check() takes as its official list.
     *
     * @param array $manifest fromZip()'s array, or its files map
     *
     * @return array<string, array{md5: string, sha256: string}>
     */
    public static function asOfficial(array $manifest): array
    {
        $files = isset($manifest['files']) && is_array($manifest['files']) ? $manifest['files'] : $manifest;
        $official = array();
        foreach ($files as $path => $row) {
            if (is_array($row) && isset($row['md5'], $row['sha256'])) {
                $official[(string) $path] = array('md5' => (string) $row['md5'], 'sha256' => (string) $row['sha256']);
            }
        }

        return $official;
    }
}
