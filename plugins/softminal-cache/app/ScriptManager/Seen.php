<?php

namespace SoftminalCache\App\ScriptManager;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The script and style files seen on pages an administrator opened, so the Script Manager can list
 * them. Kept for a few pages only, and written only when something changed.
 *
 * @phpstan-type FileInfo array{handle: string, type: string, from: string, size: int, requiredBy: int, removed: bool}
 * @phpstan-type Page array{key: string, label: string, path: string, at: int, files: list<FileInfo>}
 */
final class Seen
{
    const OPTION = 'softminal_cache_script_seen';

    const MAX_PAGES = 20;
    const MAX_FILES = 150;

    /** A page that has not changed is not written again for this long. */
    const REFRESH = 3600;

    /**
     * Remember the files on a page.
     *
     * @param list<FileInfo> $files
     */
    public static function record(string $key, string $label, string $path, array $files, ?int $now = null): void
    {
        $now   = $now ?? time();
        $pages = self::all();

        foreach ($pages as $index => $page) {
            if ($page['key'] === $key) {
                if ($page['files'] === $files && $now - $page['at'] < self::REFRESH) {
                    return;
                }
                unset($pages[$index]);
            }
        }

        $pages[] = ['key' => $key, 'label' => $label, 'path' => $path, 'at' => $now, 'files' => array_slice($files, 0, self::MAX_FILES)];
        usort($pages, static fn(array $a, array $b): int => $b['at'] <=> $a['at']);

        update_option(self::OPTION, array_slice($pages, 0, self::MAX_PAGES), false);
    }

    /**
     * Pages seen, newest first.
     *
     * @return list<Page>
     */
    public static function all(): array
    {
        $stored = get_option(self::OPTION, []);
        $pages  = [];
        foreach (is_array($stored) ? $stored : [] as $page) {
            $clean = self::clean($page);
            if ($clean !== null) {
                $pages[] = $clean;
            }
        }

        return $pages;
    }

    /**
     * Turn whatever was stored into a well-formed page, or null.
     *
     * @param mixed $page
     * @return Page|null
     */
    private static function clean($page): ?array
    {
        if (!is_array($page) || !isset($page['key'], $page['label'], $page['files']) || !is_string($page['key']) || !is_string($page['label']) || !is_array($page['files'])) {
            return null;
        }

        $files = [];
        foreach ($page['files'] as $file) {
            if (is_array($file) && isset($file['handle'], $file['type']) && is_string($file['handle']) && is_string($file['type']) && in_array($file['type'], Rules::TYPES, true)) {
                $files[] = [
                    'handle'     => $file['handle'],
                    'type'       => $file['type'],
                    'from'       => isset($file['from']) && is_string($file['from']) ? $file['from'] : '',
                    'size'       => isset($file['size']) ? max(0, (int) $file['size']) : 0,
                    'requiredBy' => isset($file['requiredBy']) ? max(0, (int) $file['requiredBy']) : 0,
                    'removed'    => !empty($file['removed']),
                ];
            }
        }

        return [
            'key'   => $page['key'],
            'label' => $page['label'],
            'path'  => isset($page['path']) && is_string($page['path']) ? $page['path'] : '',
            'at'    => isset($page['at']) ? (int) $page['at'] : 0,
            'files' => $files,
        ];
    }
}
