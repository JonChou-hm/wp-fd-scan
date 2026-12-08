<?php
namespace OwnerTrail\Storage;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Integrity\FileRepositoryInterface;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own files table: WordPress has no API for it, and a code check must compare against what is stored now, never a cached copy.

/** Each checked file's last known state, in {prefix}ownertrail_files. */
final class FileRepository implements FileRepositoryInterface
{
    public function get(string $component, string $path): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT hash, source, state, version, checked, size, mtime, ctime, first_seen, flags FROM %i WHERE component = %s AND path_hash = %s', Schema::filesTable(), $component, md5($path)), ARRAY_A);

        return is_array($row) ? self::shape($row) : null;
    }

    const FORMATS = array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s');

    /** Rows per transaction in putMany(). */
    const BATCH = 100;

    public function put(string $component, string $path, array $row): void
    {
        global $wpdb;
        if (strlen($path) > 500) {
            return; // longer than the column: such a path is reported, never stored
        }
        $wpdb->replace(Schema::filesTable(), self::columns($component, $path, $row), self::FORMATS);
    }

    /**
     * Many rows, BATCH to a transaction. Written one by one, each row is its
     * own commit and waits for the disk, which on a slow host made a large
     * plugin's first check take minutes; in a transaction the disk is waited
     * for once a batch. (A table without transactions just writes them one
     * by one, as before.) Not part of the interface; Checker uses it when
     * the store has it.
     *
     * @param array<string, array> $rows path => row
     */
    public function putMany(string $component, array $rows): void
    {
        global $wpdb;
        foreach (array_chunk($rows, self::BATCH, true) as $batch) {
            $wpdb->query('START TRANSACTION');
            foreach ($batch as $path => $row) {
                $this->put($component, (string) $path, $row);
            }
            $wpdb->query('COMMIT');
        }
    }

    /** One row as the table stores it, cut to its columns' sizes. */
    private static function columns(string $component, string $path, array $row): array
    {
        return array(
            'component' => $component,
            'path' => $path,
            'path_hash' => md5($path),
            'hash' => (string) $row['hash'],
            'source' => (string) $row['source'],
            'state' => (string) $row['state'],
            'version' => substr((string) $row['version'], 0, 32),
            'checked' => (int) $row['checked'],
            'size' => isset($row['size']) ? (int) $row['size'] : 0,
            'mtime' => isset($row['mtime']) ? (int) $row['mtime'] : 0,
            'ctime' => isset($row['ctime']) ? (int) $row['ctime'] : 0,
            'first_seen' => isset($row['first_seen']) ? (int) $row['first_seen'] : 0,
            'flags' => isset($row['flags']) ? substr((string) $row['flags'], 0, 191) : '',
        );
    }

    public function forComponent(string $component): array
    {
        global $wpdb;
        $out = array();
        foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT path, hash, source, state, version, checked, size, mtime, ctime, first_seen, flags FROM %i WHERE component = %s', Schema::filesTable(), $component), ARRAY_A) as $row) {
            $out[(string) $row['path']] = self::shape($row);
        }

        return $out;
    }

    public function deleteComponent(string $component): void
    {
        global $wpdb;
        $wpdb->delete(Schema::filesTable(), array('component' => $component), array('%s'));
    }

    public function delete(string $component, string $path): void
    {
        global $wpdb;
        $wpdb->delete(Schema::filesTable(), array('component' => $component, 'path_hash' => md5($path)), array('%s', '%s'));
    }

    private static function shape(array $row): array
    {
        return array(
            'hash' => (string) $row['hash'],
            'source' => (string) $row['source'],
            'state' => (string) $row['state'],
            'version' => (string) $row['version'],
            'checked' => (int) $row['checked'],
            'size' => isset($row['size']) ? (int) $row['size'] : 0,
            'mtime' => isset($row['mtime']) ? (int) $row['mtime'] : 0,
            'ctime' => isset($row['ctime']) ? (int) $row['ctime'] : 0,
            'first_seen' => isset($row['first_seen']) ? (int) $row['first_seen'] : 0,
            'flags' => isset($row['flags']) ? (string) $row['flags'] : '',
        );
    }
}
