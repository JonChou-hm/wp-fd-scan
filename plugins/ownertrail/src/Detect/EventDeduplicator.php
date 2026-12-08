<?php
namespace OwnerTrail\Detect;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;

final class EventDeduplicator
{
    /** Seconds during which an identical event is treated as already reported. */
    const DEFAULT_WINDOWS = array(
        'R1' => 86400,
        'R2' => 86400,
        'R3' => 86400,
        'R4a' => 2592000,
        'R4b' => 7776000,
        'R5' => 7776000,
    );

    /**
     * @param Event[] $candidates
     * @param Event[] $existing
     *
     * @return Event[]
     */
    public static function filter(array $candidates, array $existing, int $now, array $windows = array()): array
    {
        $windows = $windows === array() ? self::DEFAULT_WINDOWS : $windows;

        $seen = array();
        foreach ($existing as $event) {
            if ($event instanceof Event) {
                $key = self::key($event);
                if (!isset($seen[$key]) || $event->detectedAt > $seen[$key]) {
                    $seen[$key] = $event->detectedAt;
                }
            }
        }

        $kept = array();
        foreach ($candidates as $candidate) {
            if (!$candidate instanceof Event) {
                continue;
            }

            $key = self::key($candidate);
            $window = isset($windows[$candidate->ruleId]) ? (int) $windows[$candidate->ruleId] : 0;

            if (isset($seen[$key]) && ($now - $seen[$key]) < $window) {
                continue;
            }

            $kept[] = $candidate;
            $seen[$key] = $candidate->detectedAt;
        }

        return $kept;
    }

    private static function key(Event $event): string
    {
        $discriminator = isset($event->detail['committer']) && is_string($event->detail['committer'])
            ? $event->detail['committer']
            : '';

        return $event->slug . '|' . $event->ruleId . '|' . $discriminator;
    }
}
