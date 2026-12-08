<?php
namespace OwnerTrail\Support;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * Forwards to WordPress's real apply_filters()/do_action(), spreading
 * $args into the call as positional arguments after $value (for a filter)
 * or as the whole argument list (for an action) -- exactly how
 * add_filter()/add_action() callbacks with more than one parameter expect
 * to receive them.
 *
 * @since 1.0.0
 */
final class WpHooks implements HooksInterface
{
    /** @param mixed $value */
    public function applyFilters(string $tag, $value, array $args = array())
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- a thin wrapper; every caller passes a literal ownertrail_ hook name.
        return apply_filters($tag, $value, ...array_values($args));
    }

    public function doAction(string $tag, array $args = array()): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- a thin wrapper; every caller passes a literal ownertrail_ hook name.
        do_action($tag, ...array_values($args));
    }
}
