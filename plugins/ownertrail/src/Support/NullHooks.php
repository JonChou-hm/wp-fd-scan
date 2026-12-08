<?php
namespace OwnerTrail\Support;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * The default HooksInterface: every filter passes its value through
 * unchanged and every action is a no-op. Used wherever a caller does not
 * inject a HooksInterface, so no existing call site (or test) has to know
 * hooks exist at all.
 *
 * @since 1.0.0
 */
final class NullHooks implements HooksInterface
{
    /** @param mixed $value */
    public function applyFilters(string $tag, $value, array $args = array())
    {
        return $value;
    }

    public function doAction(string $tag, array $args = array()): void
    {
    }
}
