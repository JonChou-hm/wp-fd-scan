<?php
namespace OwnerTrail\Detect;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Snapshot;
use OwnerTrail\Support\ClockInterface;

interface RuleInterface
{
    /**
     * @param array $context Keys: recent_events (Event[] from the last 90 days for this slug).
     *
     * @return \OwnerTrail\Model\Event[]
     */
    public function evaluate(Snapshot $current, ?Snapshot $previous, array $context, ClockInterface $clock): array;
}
