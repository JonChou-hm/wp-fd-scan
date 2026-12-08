<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * List of completed backups and where their copies live.
 *
 * Entry shape:
 *   id, created (unix), type (full|database|files), trigger (manual|schedule|remote),
 *   files: [ ['name' => ..., 'kind' => 'database'|'files', 'size' => int], ... ],
 *   local: bool, log: string (file name),
 *   remote: [ destId => ['status' => 'ok'|'failed', 'refs' => [fileName => ref array], 'error' => string] ],
 *   warnings: string[], duration: int, manifest: array
 */
final class SWPB_Registry
{
    public const OPTION = 'swpb_backups';

    public function all(): array
    {
        wp_cache_delete(self::OPTION, 'options');
        $items = get_option(self::OPTION, []);
        $items = is_array($items) ? $items : [];
        uasort($items, static function ($a, $b) {
            return (int)($b['created'] ?? 0) <=> (int)($a['created'] ?? 0);
        });
        return $items;
    }

    public function get(string $id): ?array
    {
        $items = $this->all();
        return isset($items[$id]) && is_array($items[$id]) ? $items[$id] : null;
    }

    public function put(array $entry): void
    {
        $items = $this->all();
        $items[(string)$entry['id']] = $entry;
        update_option(self::OPTION, $items, false);
    }

    public function delete(string $id): void
    {
        $items = $this->all();
        unset($items[$id]);
        update_option(self::OPTION, $items, false);
    }

    public function latest(): ?array
    {
        $items = $this->all();
        $first = reset($items);
        return is_array($first) ? $first : null;
    }
}
