<?php
namespace OwnerTrail\Detect\Rules;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Detect\RuleInterface;
use OwnerTrail\Model\Event;
use OwnerTrail\Model\Snapshot;
use OwnerTrail\Support\ClockInterface;

final class UnknownOriginRule implements RuleInterface
{
    const RULE_ID = 'R5';

    public function evaluate(Snapshot $current, ?Snapshot $previous, array $context, ClockInterface $clock): array
    {
        if ($current->origin === Snapshot::ORIGIN_DIRECTORY) {
            return array();
        }

        return array(new Event(
            $current->slug,
            self::RULE_ID,
            Event::SEVERITY_INFO,
            __('Not distributed through wordpress.org, so it cannot be monitored for ownership changes', 'ownertrail'),
            array('origin' => $current->origin),
            $clock->now()
        ));
    }
}
