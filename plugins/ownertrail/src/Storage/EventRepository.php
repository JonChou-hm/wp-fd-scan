<?php
namespace OwnerTrail\Storage;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own events table: WordPress has no API for it, and the rows change on every scan, so an object cache in front would only serve stale findings.

final class EventRepository implements EventRepositoryInterface
{
    public function insert(Event $event): int
    {
        global $wpdb;

        $inserted = $wpdb->insert(Schema::eventsTable(), array(
            'slug' => $event->slug,
            'rule_id' => $event->ruleId,
            'severity' => $event->severity,
            'summary' => $event->summary,
            'detail' => wp_json_encode($event->detail),
            'detected_at' => gmdate('Y-m-d H:i:s', $event->detectedAt),
            'acknowledged_at' => null,
            'acknowledged_by' => null,
            'last_seen' => gmdate('Y-m-d H:i:s', $event->detectedAt),
            'seen_count' => 1,
            'summary' => function_exists('mb_substr') ? mb_substr($event->summary, 0, 255) : substr($event->summary, 0, 255),
        ));

        if ($inserted === false) {
            // 0 is not a valid AUTO_INCREMENT id, so it is a deliberate,
            // detectable failure signal here rather than an accident of
            // reading $wpdb->insert_id after a failed write.
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debugging only: a lost finding should not pass silently.
                error_log(sprintf('[OwnerTrail] Failed to insert event for %s (%s): %s', $event->slug, $event->ruleId, $wpdb->last_error));
            }
            $event->id = 0;

            return 0;
        }

        $event->id = (int) $wpdb->insert_id;

        return $event->id;
    }

    public function forSlugSince(string $slug, int $since): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE slug = %s AND detected_at >= %s ORDER BY detected_at DESC, id DESC',
            Schema::eventsTable(),
            $slug,
            gmdate('Y-m-d H:i:s', $since)
        ), ARRAY_A);

        return $this->hydrateAll($rows);
    }

    public function since(int $since, int $limit, ?string $minSeverity = null): array
    {
        global $wpdb;

        $table = Schema::eventsTable();

        if ($minSeverity === null) {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT * FROM %i WHERE detected_at >= %s ORDER BY detected_at DESC, id DESC LIMIT %d',
                $table,
                gmdate('Y-m-d H:i:s', $since),
                $limit
            ), ARRAY_A);

            return $this->hydrateAll($rows);
        }

        $allowed = self::allowedSeverities($minSeverity);
        if ($allowed === array()) {
            return array();
        }

        $arguments = array_merge(array($table, gmdate('Y-m-d H:i:s', $since)), $allowed, array($limit));

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE detected_at >= %s AND severity IN (' . implode(', ', array_fill(0, count($allowed), '%s')) . ') ORDER BY detected_at DESC, id DESC LIMIT %d',
            $arguments
        ), ARRAY_A);

        return $this->hydrateAll($rows);
    }

    public function unacknowledged(string $minSeverity, int $limit): array
    {
        global $wpdb;

        $allowed = self::allowedSeverities($minSeverity);
        if ($allowed === array()) {
            return array();
        }

        $arguments = array_merge(array(Schema::eventsTable()), $allowed, array($limit));

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE acknowledged_at IS NULL AND severity IN (' . implode(', ', array_fill(0, count($allowed), '%s')) . ') ORDER BY detected_at DESC, id DESC LIMIT %d',
            $arguments
        ), ARRAY_A);

        return $this->hydrateAll($rows);
    }

    /** @return string[] Every known severity at or above $minSeverity. */
    private static function allowedSeverities(string $minSeverity): array
    {
        $allowed = array();
        $floor = Event::severityRank($minSeverity);
        foreach (array(Event::SEVERITY_INFO, Event::SEVERITY_LOW, Event::SEVERITY_MEDIUM, Event::SEVERITY_HIGH, Event::SEVERITY_CRITICAL) as $severity) {
            if (Event::severityRank($severity) >= $floor) {
                $allowed[] = $severity;
            }
        }

        return $allowed;
    }

    public function acknowledge(int $id, int $userId, int $now, string $note = ''): bool
    {
        global $wpdb;

        // First acknowledgement wins: the WHERE is scoped by both id and
        // 'acknowledged_at' => null (WordPress renders that as "IS NULL"),
        // so an already-acknowledged row matches nothing and this update
        // becomes a no-op. This is an audit trail on a security product --
        // the record of who first accepted a finding, and when, is the
        // thing worth keeping. Two administrators clicking Acknowledge on
        // the same row must leave the first one's name on it, not the
        // second's. InMemoryEventRepository mirrors this: it returns false
        // and leaves the row untouched when the event is already
        // acknowledged.
        $updated = $wpdb->update(
            Schema::eventsTable(),
            array('acknowledged_at' => gmdate('Y-m-d H:i:s', $now), 'acknowledged_by' => $userId, 'ack_note' => $note === '' ? null : (function_exists('mb_substr') ? mb_substr($note, 0, 255) : substr($note, 0, 255))),
            array('id' => $id, 'acknowledged_at' => null)
        );

        return $updated === 1;
    }

    public function touch(int $id, int $when, array $detail): bool
    {
        global $wpdb;
        $table = Schema::eventsTable();
        $raw = $wpdb->get_var($wpdb->prepare('SELECT detail FROM %i WHERE id = %d', $table, $id));
        if ($raw === null) {
            return false;
        }
        $merged = json_decode((string) $raw, true);
        $merged = array_merge(is_array($merged) ? $merged : array(), $detail);

        return $wpdb->query($wpdb->prepare(
            'UPDATE %i SET seen_count = seen_count + 1, last_seen = %s, detail = %s WHERE id = %d',
            $table,
            gmdate('Y-m-d H:i:s', $when),
            (string) wp_json_encode($merged),
            $id
        )) !== false;
    }

    public function openCount(string $minSeverity): int
    {
        global $wpdb;
        $allowed = self::allowedSeverities($minSeverity);

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE acknowledged_at IS NULL AND severity IN (' . implode(', ', array_fill(0, count($allowed), '%s')) . ')',
            array_merge(array(Schema::eventsTable()), $allowed)
        ));
    }

    public function markRestored(int $id, int $when): bool
    {
        global $wpdb;
        $table = Schema::eventsTable();
        $raw = $wpdb->get_var($wpdb->prepare('SELECT detail FROM %i WHERE id = %d', $table, $id));
        if ($raw === null) {
            return false;
        }
        $detail = json_decode((string) $raw, true);
        $detail = is_array($detail) ? $detail : array();
        $detail['restored_at'] = $when;

        return $wpdb->update($table, array('detail' => wp_json_encode($detail)), array('id' => $id)) !== false;
    }

    public function pruneBefore(int $timestamp): int
    {
        global $wpdb;

        return (int) $wpdb->query($wpdb->prepare(
            // Open findings, and reviewed ones still being seen, are kept:
            // deleting them would raise them again as new.
            'DELETE FROM %i WHERE acknowledged_at IS NOT NULL AND COALESCE(last_seen, detected_at) < %s',
            Schema::eventsTable(),
            gmdate('Y-m-d H:i:s', $timestamp)
        ));
    }

    public function countBySeverity(bool $unacknowledgedOnly): array
    {
        global $wpdb;

        // $unacknowledgedOnly only selects between two fixed statements; the
        // table name is the one value, bound as an identifier.
        $rows = $unacknowledgedOnly
            ? $wpdb->get_results($wpdb->prepare('SELECT severity, COUNT(*) AS total FROM %i WHERE acknowledged_at IS NULL GROUP BY severity', Schema::eventsTable()), ARRAY_A)
            : $wpdb->get_results($wpdb->prepare('SELECT severity, COUNT(*) AS total FROM %i GROUP BY severity', Schema::eventsTable()), ARRAY_A);

        $counts = array();
        foreach ((array) $rows as $row) {
            $counts[(string) $row['severity']] = (int) $row['total'];
        }

        return $counts;
    }

    /** @return Event[] */
    private function hydrateAll($rows): array
    {
        $events = array();

        foreach ((array) $rows as $row) {
            $detail = json_decode((string) $row['detail'], true);
            $acknowledgedAt = $row['acknowledged_at'] === null || $row['acknowledged_at'] === ''
                ? null
                : (int) strtotime((string) $row['acknowledged_at'] . ' UTC');

            $events[] = new Event(
                (string) $row['slug'],
                (string) $row['rule_id'],
                (string) $row['severity'],
                (string) $row['summary'],
                is_array($detail) ? $detail : array(),
                (int) strtotime((string) $row['detected_at'] . ' UTC'),
                (int) $row['id'],
                $acknowledgedAt,
                $row['acknowledged_by'] === null ? null : (int) $row['acknowledged_by'],
                isset($row['last_seen']) && $row['last_seen'] !== null && $row['last_seen'] !== '' ? (int) strtotime((string) $row['last_seen'] . ' UTC') : null,
                isset($row['seen_count']) ? (int) $row['seen_count'] : 1,
                isset($row['ack_note']) && $row['ack_note'] !== null && $row['ack_note'] !== '' ? (string) $row['ack_note'] : null
            );
        }

        return $events;
    }
}
