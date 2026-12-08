<?php
namespace OwnerTrail\Support;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * The seam every WordPress filter/action in this plugin fires through.
 * Nothing in the detection domain (ScanRunner, RuleEngine, TrustScore, the
 * rules, the parsers, the models) calls apply_filters()/do_action()
 * directly -- those classes are pure and stay testable under bare PHPUnit
 * with no WordPress bootstrap. They depend on this interface instead,
 * defaulting to NullHooks so no existing call site breaks.
 *
 * @since 1.0.0
 */
interface HooksInterface
{
    /**
     * @param mixed $value The value to be filtered.
     * @param array $args  Extra, named context passed to the filter after
     *                      $value, in the order documented for the tag.
     *
     * @return mixed
     */
    public function applyFilters(string $tag, $value, array $args = array());

    /**
     * @param array $args Named context passed to the action, in the order
     *                     documented for the tag.
     */
    public function doAction(string $tag, array $args = array()): void;
}
