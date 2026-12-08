<?php
namespace OwnerTrail\Detect\Rules;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Detect\RuleInterface;
use OwnerTrail\Model\Event;
use OwnerTrail\Model\Snapshot;
use OwnerTrail\Support\ClockInterface;

final class DormantRevivalRule implements RuleInterface
{
    const RULE_ID = 'R3';
    const DORMANT_DAYS = 180;
    const ESCALATION_WINDOW_DAYS = 90;
    const DAY = 86400;

    public function evaluate(Snapshot $current, ?Snapshot $previous, array $context, ClockInterface $clock): array
    {
        if ($previous === null || $current->isFirstScan || !$current->svnAvailable) {
            return array();
        }

        $before = $this->toTimestamp($previous->lastCommitDate);
        $after = $this->toTimestamp($current->lastCommitDate);

        if ($before === null || $after === null || $after <= $before) {
            return array();
        }

        $gapDays = (int) floor(($after - $before) / self::DAY);
        if ($gapDays < self::DORMANT_DAYS) {
            return array();
        }

        $escalatedBy = $this->escalation($context, $clock->now());

        return array(new Event(
            $current->slug,
            self::RULE_ID,
            $escalatedBy === null ? Event::SEVERITY_MEDIUM : Event::SEVERITY_HIGH,
            sprintf(
                /* translators: %d: number of days without a commit */
                __('Released again after %d days of no commits', 'ownertrail'),
                $gapDays
            ),
            array(
                'dormant_days' => $gapDays,
                'dormant_days_threshold' => self::DORMANT_DAYS,
                'previous_commit_date' => (string) $previous->lastCommitDate,
                'new_commit_date' => (string) $current->lastCommitDate,
                'escalated_by' => $escalatedBy,
            ),
            $clock->now()
        ));
    }

    private function escalation(array $context, int $now): ?string
    {
        $events = isset($context['recent_events']) && is_array($context['recent_events'])
            ? $context['recent_events']
            : array();

        $cutoff = $now - (self::ESCALATION_WINDOW_DAYS * self::DAY);

        foreach ($events as $event) {
            if (!$event instanceof Event) {
                continue;
            }
            if (($event->ruleId === 'R1' || $event->ruleId === 'R2') && $event->detectedAt >= $cutoff) {
                return $event->ruleId;
            }
        }

        return null;
    }

    private function toTimestamp(?string $utcDate): ?int
    {
        if ($utcDate === null || $utcDate === '') {
            return null;
        }

        // Explicit UTC parsing: the site's timezone must not shift the threshold.
        $timestamp = strtotime($utcDate . ' UTC');

        return $timestamp === false ? null : $timestamp;
    }
}
