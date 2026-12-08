<?php
namespace OwnerTrail\Storage;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * Plugin state held in memory, for a scan that must leave the database
 * untouched. Ships in the plugin, not only in tests: OwnerTrail Pro's
 * pre-install check reads a plugin with it before the plugin is installed.
 *
 * @since 1.1.0
 */
final class InMemoryStateRepository implements StateRepositoryInterface
{
    /** @var array<string, StateRecord> */
    private $rows = array();

    public function find(string $slug): ?StateRecord
    {
        return isset($this->rows[$slug]) ? $this->rows[$slug] : null;
    }

    public function save(StateRecord $record): void
    {
        // Snapshot::$isFirstScan is documented as transient and never
        // persisted. A real $wpdb-backed store has no column for it, so a
        // freshly-read record always comes back with it false; mirror that
        // here so this double doesn't hide a first-scan bug that only a
        // real reload would expose.
        $record->snapshot->isFirstScan = false;

        $this->rows[$record->snapshot->slug] = $record;
    }

    public function all(): array
    {
        $rows = array_values($this->rows);

        usort($rows, static function (StateRecord $a, StateRecord $b) {
            $left = $a->trustScore === null ? PHP_INT_MAX : $a->trustScore;
            $right = $b->trustScore === null ? PHP_INT_MAX : $b->trustScore;

            if ($left === $right) {
                return strcmp($a->snapshot->slug, $b->snapshot->slug);
            }

            return $left <=> $right;
        });

        return $rows;
    }

    public function slugs(): array
    {
        return array_keys($this->rows);
    }

    public function setMuted(string $slug, bool $muted): void
    {
        if (isset($this->rows[$slug])) {
            $this->rows[$slug]->muted = $muted;
        }
    }

    public function delete(string $slug): void
    {
        unset($this->rows[$slug]);
    }
}
