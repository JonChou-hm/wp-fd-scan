<?php
namespace OwnerTrail\Detect\Rules;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Detect\RuleInterface;
use OwnerTrail\Model\Event;
use OwnerTrail\Model\Snapshot;
use OwnerTrail\Support\ClockInterface;

final class NewCommitterRule implements RuleInterface
{
    const RULE_ID = 'R2';

    public function evaluate(Snapshot $current, ?Snapshot $previous, array $context, ClockInterface $clock): array
    {
        // The first scan backfills history; treating every historical
        // committer as new would bury the user in false alarms on day one.
        // A previous record without a revision never read the history (its
        // SVN request failed): this scan is the backfill, not news.
        if ($previous === null || $previous->lastCommitRev === null || $current->isFirstScan || !$current->svnAvailable) {
            return array();
        }

        $known = $previous->committerNames();
        $new = array_values(array_diff($current->committerNames(), $known));

        $events = array();
        foreach ($new as $username) {
            $entry = $current->committers[$username];

            $events[] = new Event(
                $current->slug,
                self::RULE_ID,
                Event::SEVERITY_HIGH,
                sprintf(
                    /* translators: %s: committer username */
                    __('First commit by a previously unseen committer: %s', 'ownertrail'),
                    $username
                ),
                array(
                    'committer' => $username,
                    'first_revision' => (int) $entry['first_rev'],
                    'first_date' => (string) $entry['first_date'],
                    'previously_known' => $known,
                ),
                $clock->now()
            );
        }

        return $events;
    }
}
