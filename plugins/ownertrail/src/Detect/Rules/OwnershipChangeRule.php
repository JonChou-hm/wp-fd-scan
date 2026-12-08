<?php
namespace OwnerTrail\Detect\Rules;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Detect\RuleInterface;
use OwnerTrail\Model\Event;
use OwnerTrail\Model\Snapshot;
use OwnerTrail\Support\ClockInterface;

final class OwnershipChangeRule implements RuleInterface
{
    const RULE_ID = 'R1';
    const MAX_SUMMARY = 255;

    public function evaluate(Snapshot $current, ?Snapshot $previous, array $context, ClockInterface $clock): array
    {
        if ($previous === null || !$current->foundInDirectory || !$previous->foundInDirectory) {
            return array();
        }

        $authorChanged = (string) $previous->author !== (string) $current->author;

        $before = $this->normalise($previous->contributors);
        $after = $this->normalise($current->contributors);
        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));

        if (!$authorChanged && $added === array() && $removed === array()) {
            return array();
        }

        $detail = array(
            'author_from' => (string) $previous->author,
            'author_to' => (string) $current->author,
            'contributors_added' => $added,
            'contributors_removed' => $removed,
        );

        return array(new Event(
            $current->slug,
            self::RULE_ID,
            Event::SEVERITY_HIGH,
            $this->summarise($current, $authorChanged, $added, $removed),
            $detail,
            $clock->now()
        ));
    }

    /** @return string[] */
    private function normalise(array $contributors): array
    {
        $clean = array();
        foreach ($contributors as $name) {
            if (is_string($name) && $name !== '') {
                $clean[] = $name;
            }
        }

        sort($clean);

        return array_values(array_unique($clean));
    }

    private function summarise(Snapshot $current, bool $authorChanged, array $added, array $removed): string
    {
        $parts = array();
        if ($authorChanged) {
            $parts[] = sprintf(
                /* translators: %s: new author name */
                __('author is now "%s"', 'ownertrail'),
                (string) $current->author
            );
        }
        if ($added !== array()) {
            $parts[] = sprintf(
                /* translators: %s: comma-separated list of added contributors */
                __('added %s', 'ownertrail'),
                implode(', ', $added)
            );
        }
        if ($removed !== array()) {
            $parts[] = sprintf(
                /* translators: %s: comma-separated list of removed contributors */
                __('removed %s', 'ownertrail'),
                implode(', ', $removed)
            );
        }

        $summary = __('Ownership changed: ', 'ownertrail') . implode('; ', $parts);

        return strlen($summary) > self::MAX_SUMMARY
            ? mb_strcut($summary, 0, self::MAX_SUMMARY - 3, 'UTF-8') . "\u{2026}"
            : $summary;
    }
}
