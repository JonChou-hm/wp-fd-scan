<?php
namespace OwnerTrail\Storage;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;

/**
 * One open finding per problem.
 *
 * On a real cleaned site the same finding was written again on every
 * check: 39 Acknowledge buttons for about 15 problems. A finding is now the
 * same one when its part of the site, its rule, its severity and the set
 * of files (or pages, or package) it names are the same: it is then
 * touched (seen again, counted) instead of written twice. When the set or
 * the severity changes, the new finding is written and the open one it
 * replaces is closed as superseded, so the history keeps both and the list
 * of things to review shows only the current one. A finding already noted
 * as put back that comes back is a new finding: that is a re-infection.
 */
final class Findings
{
    const SUPERSEDED = 'Superseded by a newer finding for the same part of the site.';
    const NO_LONGER_FOUND = 'No longer found: the files are unchanged and OwnerTrail\'s checks were refined.';

    /** @return Event|null the stored new finding, or null when an open one was touched instead */
    public static function record(EventRepositoryInterface $events, Event $event): ?Event
    {
        $identity = self::identity($event);
        $current = null;
        $reviewed = null;
        $replace = array();
        foreach ($events->forSlugSince($event->slug, 0) as $open) {
            if ($open->id === null || $open->ruleId !== $event->ruleId || isset($open->detail['restored_at'])) {
                continue;
            }
            if ($open->acknowledgedAt !== null) {
                // Reviewed by someone and still there, no worse: it stays
                // reviewed instead of coming back as new every day.
                // A further edit to the same files is news: the content
                // fingerprint must match too, not only the file names.
                if ($reviewed === null && !in_array((string) $open->ackNote, array(self::SUPERSEDED, self::NO_LONGER_FOUND), true)
                    && self::identity($open) === $identity && self::rank($open->severity) >= self::rank($event->severity)
                    && self::fingerprint($open) === self::fingerprint($event)) {
                    $reviewed = $open;
                }
                continue;
            }
            $same = self::identity($open) === $identity;
            if ($same && $open->severity === $event->severity && $current === null) {
                $current = $open;
                continue;
            }
            // The same files at another severity, new files at this severity,
            // or a second copy of this one: the current finding replaces it.
            if ($same || $open->severity === $event->severity) {
                $replace[] = (int) $open->id;
            }
        }
        foreach ($replace as $id) {
            $events->acknowledge($id, 0, $event->detectedAt, self::SUPERSEDED);
        }
        if ($current === null && $replace === array() && $reviewed !== null) {
            $current = $reviewed;
        }
        if ($current !== null) {
            $events->touch((int) $current->id, $event->detectedAt, array_diff_key($event->detail, array('first_seen' => true)));

            return null;
        }
        $event->id = $events->insert($event);

        return $event;
    }

    private static function fingerprint(Event $event): string
    {
        return isset($event->detail['fingerprint']) ? (string) $event->detail['fingerprint'] : '';
    }

    private static function rank(string $severity): int
    {
        $ranks = array(Event::SEVERITY_INFO => 0, Event::SEVERITY_LOW => 1, Event::SEVERITY_MEDIUM => 2, Event::SEVERITY_HIGH => 3, Event::SEVERITY_CRITICAL => 4);

        return isset($ranks[$severity]) ? $ranks[$severity] : 0;
    }

    /** What makes two findings the same problem: the files, pages or package they name. */
    public static function identity(Event $event): string
    {
        $detail = $event->detail;
        foreach (array('files', 'themes') as $list) {
            if (isset($detail[$list]) && is_array($detail[$list]) && $detail[$list] !== array()) {
                $names = array_map('strval', $detail[$list]);
                sort($names);

                return $list . ':' . implode("\n", $names);
            }
        }
        if (isset($detail['package'])) {
            return 'package:' . (string) $detail['package'];
        }
        if (isset($detail['signals']) && is_array($detail['signals'])) {
            $keys = array_keys($detail['signals']);
            sort($keys);

            return 'pages:' . implode("\n", array_map('strval', $keys));
        }

        return 'summary:' . $event->summary;
    }
}
