<?php
namespace OwnerTrail\Support;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

interface ClockInterface
{
    /** Current time as UTC Unix seconds. */
    public function now(): int;
}
