<?php
namespace OwnerTrail\Storage;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;

interface EventRepositoryInterface
{
    public function insert(Event $event): int;

    /** @return Event[] */
    public function forSlugSince(string $slug, int $since): array;

    /** @return Event[] Newest first, at or above $minSeverity when given. */
    public function since(int $since, int $limit, ?string $minSeverity = null): array;

    /** @return Event[] Newest first, at or above $minSeverity. */
    public function unacknowledged(string $minSeverity, int $limit): array;

    /**
     * First acknowledgement wins. Returns true only when a previously
     * unacknowledged event was just acknowledged; returns false, leaving
     * the row untouched, when the event does not exist **or** was already
     * acknowledged -- so the audit trail keeps the first admin's name and
     * timestamp, not a later admin's double-click.
     */
    public function acknowledge(int $id, int $userId, int $now, string $note = ''): bool;

    /**
     * The same finding seen again: bump its count and last-seen time, and
     * merge $detail into it, instead of writing a second row.
     *
     * @since 1.3.1
     */
    public function touch(int $id, int $when, array $detail): bool;

    /**
     * Unacknowledged findings at or above $minSeverity: the one number every
     * screen, notice and email uses.
     *
     * @since 1.3.1
     */
    public function openCount(string $minSeverity): int;

    /**
     * Notes on an open code finding that its files are genuine again
     * (detail "restored_at"). The finding stays open: the owner should still
     * see that it happened. Returns false when the event does not exist.
     *
     * @since 1.2.0
     */
    public function markRestored(int $id, int $when): bool;

    /** @return int Rows removed. */
    public function pruneBefore(int $timestamp): int;

    /** @return array<string,int> Severity to count, omitting zeroes. */
    public function countBySeverity(bool $unacknowledgedOnly): array;
}
