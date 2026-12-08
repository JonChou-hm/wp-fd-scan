<?php
namespace OwnerTrail\Storage;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Snapshot;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own state table: WordPress has no API for it, and every scan rewrites the rows, so an object cache in front would only serve stale scores.

final class StateRepository implements StateRepositoryInterface
{
    public function find(string $slug): ?StateRecord
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE slug = %s', Schema::stateTable(), $slug), ARRAY_A);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function save(StateRecord $record): void
    {
        global $wpdb;

        // Snapshot::$isFirstScan is documented as transient and never
        // persisted. This table has no column for it, so a freshly-read
        // record always comes back with it false; set it here too (not just
        // on the next find()) so the record this call hands back to the
        // caller already matches the contract InMemoryStateRepository pins.
        $record->snapshot->isFirstScan = false;

        $snapshot = $record->snapshot;
        $now = gmdate('Y-m-d H:i:s');

        $data = array(
            'slug' => $snapshot->slug,
            'plugin_file' => $snapshot->pluginFile,
            'name' => $snapshot->name,
            'origin' => $snapshot->origin,
            'installed_version' => $snapshot->installedVersion === null ? null : substr((string) $snapshot->installedVersion, 0, 32),
            'directory_version' => $snapshot->directoryVersion === null ? null : substr((string) $snapshot->directoryVersion, 0, 32),
            'author' => $snapshot->author,
            'contributors' => wp_json_encode($snapshot->contributors),
            'committers' => wp_json_encode($snapshot->committers),
            'last_commit_rev' => $snapshot->lastCommitRev,
            'last_commit_date' => $snapshot->lastCommitDate,
            'last_updated' => $snapshot->lastUpdated,
            'added' => $snapshot->added,
            'active_installs' => $snapshot->activeInstalls,
            'tested_up_to' => $snapshot->testedUpTo,
            'support_threads' => $snapshot->supportThreads,
            'support_threads_resolved' => $snapshot->supportThreadsResolved,
            'found_in_directory' => $snapshot->foundInDirectory ? 1 : 0,
            'svn_available' => $snapshot->svnAvailable ? 1 : 0,
            'trust_score' => $record->trustScore,
            'muted' => $record->muted ? 1 : 0,
            'last_scanned' => $record->lastScanned === null ? null : gmdate('Y-m-d H:i:s', $record->lastScanned),
            'scan_error' => $record->scanError,
            'updated_at' => $now,
        );

        $table = Schema::stateTable();
        $existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $table, $snapshot->slug));

        if ($existing === null) {
            $data['created_at'] = $now;

            if ($wpdb->insert($table, $data) === false) {
                self::logFailure(sprintf('[OwnerTrail] Failed to insert state row for %s: %s', $snapshot->slug, $wpdb->last_error));
            }

            return;
        }

        if ($wpdb->update($table, $data, array('slug' => $snapshot->slug)) === false) {
            self::logFailure(sprintf('[OwnerTrail] Failed to update state row for %s: %s', $snapshot->slug, $wpdb->last_error));
        }
    }

    public function all(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i ORDER BY (trust_score IS NULL) ASC, trust_score ASC, slug ASC',
            Schema::stateTable()
        ), ARRAY_A);

        $records = array();
        foreach ((array) $rows as $row) {
            $records[] = $this->hydrate($row);
        }

        return $records;
    }

    public function slugs(): array
    {
        global $wpdb;

        return array_map('strval', (array) $wpdb->get_col($wpdb->prepare('SELECT slug FROM %i', Schema::stateTable())));
    }

    public function setMuted(string $slug, bool $muted): void
    {
        global $wpdb;

        $wpdb->update(Schema::stateTable(), array('muted' => $muted ? 1 : 0), array('slug' => $slug));
    }

    public function delete(string $slug): void
    {
        global $wpdb;

        $wpdb->delete(Schema::stateTable(), array('slug' => $slug));
    }

    /** A failed write is logged while debugging, so it does not pass silently. */
    private static function logFailure(string $message): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with WP_DEBUG on.
            error_log($message);
        }
    }

    private function hydrate(array $row): StateRecord
    {
        $snapshot = new Snapshot((string) $row['slug']);
        $snapshot->pluginFile = $this->nullableString($row, 'plugin_file');
        $snapshot->name = $this->nullableString($row, 'name');
        $snapshot->origin = (string) $row['origin'];
        $snapshot->installedVersion = $this->nullableString($row, 'installed_version');
        $snapshot->directoryVersion = $this->nullableString($row, 'directory_version');
        $snapshot->author = $this->nullableString($row, 'author');
        $snapshot->contributors = $this->decodeArray($row, 'contributors');
        $snapshot->committers = $this->decodeArray($row, 'committers');
        $snapshot->lastCommitRev = $this->nullableInt($row, 'last_commit_rev');
        $snapshot->lastCommitDate = $this->nullableString($row, 'last_commit_date');
        $snapshot->lastUpdated = $this->nullableString($row, 'last_updated');
        $snapshot->added = $this->nullableString($row, 'added');
        $snapshot->activeInstalls = $this->nullableInt($row, 'active_installs');
        $snapshot->testedUpTo = $this->nullableString($row, 'tested_up_to');
        $snapshot->supportThreads = $this->nullableInt($row, 'support_threads');
        $snapshot->supportThreadsResolved = $this->nullableInt($row, 'support_threads_resolved');
        $snapshot->foundInDirectory = (int) $row['found_in_directory'] === 1;
        $snapshot->svnAvailable = (int) $row['svn_available'] === 1;

        $lastScanned = $this->nullableString($row, 'last_scanned');

        return new StateRecord(
            $snapshot,
            $this->nullableInt($row, 'trust_score'),
            (int) $row['muted'] === 1,
            $lastScanned === null ? null : (int) strtotime($lastScanned . ' UTC'),
            $this->nullableString($row, 'scan_error')
        );
    }

    private function decodeArray(array $row, string $key): array
    {
        if (!isset($row[$key]) || $row[$key] === '') {
            return array();
        }

        // json_decode, never unserialize: this column holds data derived
        // from remote responses.
        $decoded = json_decode((string) $row[$key], true);

        return is_array($decoded) ? $decoded : array();
    }

    private function nullableString(array $row, string $key): ?string
    {
        return isset($row[$key]) && $row[$key] !== null && $row[$key] !== '' ? (string) $row[$key] : null;
    }

    private function nullableInt(array $row, string $key): ?int
    {
        return isset($row[$key]) && $row[$key] !== null && $row[$key] !== '' ? (int) $row[$key] : null;
    }
}
