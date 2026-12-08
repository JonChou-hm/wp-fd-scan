<?php
namespace OwnerTrail\Support;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

final class SystemClock implements ClockInterface
{
    public function now(): int
    {
        return time();
    }
}
