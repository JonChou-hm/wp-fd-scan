<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Deletes old backups: "keep the last N" on this server and per storage destination.
 */
final class SWPB_Retention
{
    /**
     * @return string[] Warnings (retention problems never fail a backup).
     */
    public static function apply(SWPB_Registry $registry, SWPB_Destinations $destinations, SWPB_Fs $fs, SWPB_Settings $settings, SWPB_Log $log): array
    {
        $warnings = [];
        $entries = $registry->all(); // newest first
        $keep_local = (int)$settings->get('keep_local');

        // Local copies.
        $index = 0;
        foreach ($entries as $id => $entry) {
            if (empty($entry['local'])) {
                continue;
            }
            $index++;
            $delete = false;
            if ($keep_local === 0) {
                // "Keep none" only applies once the backup is safely stored somewhere else.
                $delete = self::is_fully_offsite($entry);
            } elseif ($index > $keep_local) {
                $delete = true;
            }
            if ($delete) {
                self::delete_local_files($fs, $entry);
                $entries[$id]['local'] = false;
                $log->line('Retention: removed local copy of backup ' . $id);
            }
        }

        // Remote copies, per destination.
        foreach ($destinations->all() as $dest) {
            $keep = (int)($dest['keep'] ?? 0);
            if ($keep <= 0) {
                continue;
            }
            $dest_id = (string)$dest['id'];
            $count = 0;
            foreach ($entries as $id => $entry) {
                if (empty($entry['remote'][$dest_id]['refs'])) {
                    continue;
                }
                $count++;
                if ($count <= $keep) {
                    continue;
                }
                try {
                    $adapter = $destinations->adapter($dest);
                    foreach ((array)$entry['remote'][$dest_id]['refs'] as $ref) {
                        $adapter->delete((array)$ref);
                    }
                    unset($entries[$id]['remote'][$dest_id]);
                    $log->line(sprintf('Retention: removed backup %s from %s', $id, (string)$dest['name']));
                } catch (Throwable $e) {
                    /* translators: 1: storage name, 2: error message */
                    $warnings[] = sprintf(__('Could not delete an old backup from %1$s: %2$s', 'seljebackup'), (string)$dest['name'], SWPB_Exception::text($e));
                }
            }
        }

        foreach ($entries as $id => $entry) {
            if (empty($entry['local']) && empty($entry['remote'])) {
                if (!empty($entry['log'])) {
                    $log_path = $fs->backup_file_path((string)$entry['log']);
                    if ($log_path) {
                        wp_delete_file($log_path);
                    }
                }
                $registry->delete((string)$id);
            } else {
                $registry->put($entry);
            }
        }

        return $warnings;
    }

    public static function delete_local_files(SWPB_Fs $fs, array $entry): void
    {
        foreach ((array)($entry['files'] ?? []) as $file) {
            $path = $fs->backup_file_path((string)$file['name']);
            if ($path) {
                wp_delete_file($path);
            }
        }
    }

    private static function is_fully_offsite(array $entry): bool
    {
        $names = array_column((array)($entry['files'] ?? []), 'name');
        foreach ((array)($entry['remote'] ?? []) as $remote) {
            $refs = (array)($remote['refs'] ?? []);
            if ($names && !array_diff($names, array_keys($refs))) {
                return true;
            }
        }
        return false;
    }
}
