<?php
namespace OwnerTrail\Storage;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;

/**
 * Findings held in memory, for a scan that must leave the database
 * untouched. Ships in the plugin, not only in tests: OwnerTrail Pro's
 * pre-install check reads a plugin with it before the plugin is installed.
 *
 * @since 1.1.0
 */
final class InMemoryEventRepository implements EventRepositoryInterface
{
    /** @var Event[] */
    private $rows = array();
    /** @var int */
    private $nextId = 1;

    public function insert(Event $event): int
    {
        $event->id = $this->nextId++;
        $this->rows[] = $event;

        return $event->id;
    }

    public function forSlugSince(string $slug, int $since): array
    {
        return $this->sortNewestFirst(array_filter($this->rows, static function (Event $e) use ($slug, $since) {
            return $e->slug === $slug && $e->detectedAt >= $since;
        }));
    }

    public function since(int $since, int $limit, ?string $minSeverity = null): array
    {
        $floor = $minSeverity === null ? null : Event::severityRank($minSeverity);

        $matching = $this->sortNewestFirst(array_filter($this->rows, static function (Event $e) use ($since, $floor) {
            if ($e->detectedAt < $since) {
                return false;
            }

            return $floor === null || Event::severityRank($e->severity) >= $floor;
        }));

        return array_slice($matching, 0, $limit);
    }

    public function unacknowledged(string $minSeverity, int $limit): array
    {
        $floor = Event::severityRank($minSeverity);

        $matching = $this->sortNewestFirst(array_filter($this->rows, static function (Event $e) use ($floor) {
            return $e->acknowledgedAt === null && Event::severityRank($e->severity) >= $floor;
        }));

        return array_slice($matching, 0, $limit);
    }

    public function acknowledge(int $id, int $userId, int $now, string $note = ''): bool
    {
        foreach ($this->rows as $event) {
            if ($event->id === $id) {
                if ($event->acknowledgedAt !== null) {
                    return false;
                }

                $event->acknowledgedAt = $now;
                $event->acknowledgedBy = $userId;
                $event->ackNote = $note === '' ? null : $note;

                return true;
            }
        }

        return false;
    }

    public function touch(int $id, int $when, array $detail): bool
    {
        foreach ($this->rows as $event) {
            if ($event->id === $id) {
                $event->seenCount++;
                $event->lastSeen = $when;
                $event->detail = array_merge($event->detail, $detail);

                return true;
            }
        }

        return false;
    }

    public function openCount(string $minSeverity): int
    {
        $floor = Event::severityRank($minSeverity);

        return count(array_filter($this->rows, static function (Event $e) use ($floor) {
            return $e->acknowledgedAt === null && Event::severityRank($e->severity) >= $floor;
        }));
    }

    public function markRestored(int $id, int $when): bool
    {
        foreach ($this->rows as $event) {
            if ($event->id === $id) {
                $event->detail['restored_at'] = $when;

                return true;
            }
        }

        return false;
    }

    public function pruneBefore(int $timestamp): int
    {
        $before = count($this->rows);

        $this->rows = array_values(array_filter($this->rows, static function (Event $e) use ($timestamp) {
            return $e->acknowledgedAt === null || ($e->lastSeen !== null ? $e->lastSeen : $e->detectedAt) >= $timestamp;
        }));

        return $before - count($this->rows);
    }

    public function countBySeverity(bool $unacknowledgedOnly): array
    {
        $counts = array();
        foreach ($this->rows as $event) {
            if ($unacknowledgedOnly && $event->acknowledgedAt !== null) {
                continue;
            }
            $counts[$event->severity] = (isset($counts[$event->severity]) ? $counts[$event->severity] : 0) + 1;
        }

        return $counts;
    }

    /**
     * Newest first, breaking a same-second tie by id descending -- matching
     * EventRepository's "ORDER BY detected_at DESC, id DESC" exactly, so a
     * tie does not silently order differently between the two stores.
     *
     * @return Event[]
     */
    private function sortNewestFirst(array $events): array
    {
        $events = array_values($events);
        usort($events, static function (Event $a, Event $b) {
            if ($a->detectedAt !== $b->detectedAt) {
                return $b->detectedAt <=> $a->detectedAt;
            }

            return $b->id <=> $a->id;
        });

        return $events;
    }
}
