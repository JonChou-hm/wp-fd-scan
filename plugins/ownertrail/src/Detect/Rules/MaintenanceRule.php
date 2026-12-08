<?php
namespace OwnerTrail\Detect\Rules;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Detect\RuleInterface;
use OwnerTrail\Model\Event;
use OwnerTrail\Model\Snapshot;
use OwnerTrail\Support\ClockInterface;

final class MaintenanceRule implements RuleInterface
{
    const RULE_STALE = 'R4a';
    const RULE_WITHDRAWN = 'R4b';
    const STALE_DAYS = 365;
    const VERY_STALE_DAYS = 730;
    const DAY = 86400;

    public function evaluate(Snapshot $current, ?Snapshot $previous, array $context, ClockInterface $clock): array
    {
        if (!$current->foundInDirectory) {
            // A closure is a fact about today, so it counts on the first scan
            // too: a site that installs OwnerTrail after the closure must hear it.
            if ($current->closedOnDirectory) {
                return array(new Event(
                    $current->slug,
                    self::RULE_WITHDRAWN,
                    Event::SEVERITY_HIGH,
                    __('Closed on wordpress.org', 'ownertrail'),
                    array(
                        'closed' => true,
                        'closed_date' => (string) $current->closedDate,
                        'reason' => (string) $current->closedReason,
                        'last_seen_version' => $previous !== null ? (string) $previous->directoryVersion : '',
                    ),
                    $clock->now()
                ));
            }
            if ($previous === null || !$previous->foundInDirectory) {
                return array();
            }

            return array(new Event(
                $current->slug,
                self::RULE_WITHDRAWN,
                Event::SEVERITY_HIGH,
                __('Removed from the wordpress.org plugin directory', 'ownertrail'),
                array('last_seen_version' => (string) $previous->directoryVersion),
                $clock->now()
            ));
        }

        $updatedAt = $this->toTimestamp($current->lastUpdated);
        if ($updatedAt === null) {
            return array();
        }

        $days = (int) floor(($clock->now() - $updatedAt) / self::DAY);
        if ($days <= self::STALE_DAYS) {
            return array();
        }

        return array(new Event(
            $current->slug,
            self::RULE_STALE,
            $days > self::VERY_STALE_DAYS ? Event::SEVERITY_HIGH : Event::SEVERITY_MEDIUM,
            sprintf(
                /* translators: %d: number of days since the last update */
                __('No update in %d days', 'ownertrail'),
                $days
            ),
            array('days_since_update' => $days, 'last_updated' => (string) $current->lastUpdated),
            $clock->now()
        ));
    }

    private function toTimestamp(?string $utcDate): ?int
    {
        if ($utcDate === null || $utcDate === '') {
            return null;
        }

        $timestamp = strtotime($utcDate . ' UTC');

        return $timestamp === false ? null : $timestamp;
    }
}
