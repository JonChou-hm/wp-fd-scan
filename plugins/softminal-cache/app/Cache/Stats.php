<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Cached pages count and size, and removal of expired copies.
 */
final class Stats
{
    /** Stop counting after this many files so a huge cache never slows the admin. */
    const LIMIT = 50000;

    /** Visit counts older than this are thrown away. */
    const VISITS_KEEP = 2 * DAY_IN_SECONDS;

    /** @return array{pages: int, mobile: int, bytes: int, capped: bool} */
    public static function collect(): array
    {
        $pages  = 0;
        $mobile = 0;
        $bytes  = 0;
        foreach (self::files() as $file) {
            ++$pages;
            $bytes += (int) $file->getSize();
            if (strpos($file->getFilename(), '-mobile') !== false) {
                ++$mobile;
            }
            if ($pages >= self::LIMIT) {
                return ['pages' => $pages, 'mobile' => $mobile, 'bytes' => $bytes, 'capped' => true];
            }
        }

        return ['pages' => $pages, 'mobile' => $mobile, 'bytes' => $bytes, 'capped' => false];
    }

    /**
     * Visits in the last 24 hours: pages served from the cache against pages WordPress had to build.
     * Each hourly file under `stats/` holds one byte per visit (see Rules::count()).
     *
     * @return array{hits: int, misses: int, ratio: int|null}
     */
    public static function visits(): array
    {
        $hits   = 0;
        $misses = 0;
        $since  = time() - DAY_IN_SECONDS;
        foreach (self::visitFiles() as $file) {
            [$kind, $stamp] = $file['parts'];
            if ($stamp < $since) {
                continue;
            }
            $size = (int) filesize($file['path']);
            if ($kind === 'h') {
                $hits += $size;
            } else {
                $misses += $size;
            }
        }
        $total = $hits + $misses;

        return ['hits' => $hits, 'misses' => $misses, 'ratio' => $total > 0 ? (int) round(100 * $hits / $total) : null];
    }

    /**
     * The hourly visit files, with the kind (`h` or `m`) and the hour they belong to.
     *
     * @return \Generator<array{path: string, parts: array{0: string, 1: int}}>
     */
    private static function visitFiles(): \Generator
    {
        foreach ((array) glob(Config::root() . 'stats/*-*') as $path) {
            $path = (string) $path;
            if (preg_match('/^([hm])-(\d{10})$/', basename($path), $m) !== 1) {
                continue;
            }
            $hour = \DateTime::createFromFormat('YmdH', $m[2], new \DateTimeZone('UTC'));
            if ($hour === false) {
                continue;
            }
            yield ['path' => $path, 'parts' => [$m[1], $hour->getTimestamp()]];
        }
    }

    /** Delete copies older than the lifetime (daily cron). */
    public static function removeExpired(): void
    {
        $settings = Config::get();
        // Copies may be served stale for a while after they expire, so keep them that long.
        // A lifetime rule can keep some pages longer than the site's lifetime: use the longest one, since
        // a copy that is past its own lifetime is never served anyway (only the disk space waits a little).
        $longest = max(array_merge([$settings['lifetime']], array_column($settings['lifetime_rules'], 'lifetime')));
        $cutoff = time() - $longest - ($settings['stale_while_revalidate'] ? Server::STALE_GRACE : 0);
        $usersCutoff = time() - Rules::USER_LIFETIME;
        foreach (self::files() as $file) {
            // Logged-in users' copies live for six hours at most, whatever the site lifetime is.
            $isUserCopy = strpos($file->getPathname(), Config::root() . 'users/') === 0;
            if ($file->getMTime() < ($isUserCopy ? $usersCutoff : $cutoff)) {
                Files::delete($file->getPathname());
            }
        }
        Files::pruneEmptyDirs(Config::root() . 'users');

        // Visit counts nobody will look at any more.
        foreach (self::visitFiles() as $file) {
            if ($file['parts'][1] < time() - self::VISITS_KEEP) {
                Files::delete($file['path']);
            }
        }

        // Locks of rebuilds that never finished.
        foreach ((array) glob(Config::root() . 'locks/*.lock') as $lock) {
            if (is_file((string) $lock) && filemtime((string) $lock) < time() - 5 * MINUTE_IN_SECONDS) {
                Files::delete((string) $lock);
            }
        }
    }

    /** @return \Generator<\SplFileInfo> Stored pages, 404 pages and feeds. */
    private static function files(): \Generator
    {
        foreach (['pages', '404', 'feeds', 'users'] as $folder) {
            $dir = Config::root() . $folder;
            if (!is_dir($dir)) {
                continue;
            }

            $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($items as $item) {
                /** @var \SplFileInfo $item */
                if ($item->isFile() && in_array(strtolower(pathinfo($item->getFilename(), PATHINFO_EXTENSION)), ['html', 'xml'], true)) {
                    yield $item;
                }
            }
        }
    }
}
