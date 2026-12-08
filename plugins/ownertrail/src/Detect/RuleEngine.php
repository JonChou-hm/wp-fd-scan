<?php
namespace OwnerTrail\Detect;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Detect\Rules\DormantRevivalRule;
use OwnerTrail\Detect\Rules\MaintenanceRule;
use OwnerTrail\Detect\Rules\NewCommitterRule;
use OwnerTrail\Detect\Rules\OwnershipChangeRule;
use OwnerTrail\Detect\Rules\UnknownOriginRule;
use OwnerTrail\Model\Event;
use OwnerTrail\Model\Snapshot;
use OwnerTrail\Support\ClockInterface;
use OwnerTrail\Support\HooksInterface;
use OwnerTrail\Support\NullHooks;

final class RuleEngine
{
    /** @var RuleInterface[] */
    private $rules;

    /** @param RuleInterface[] $rules */
    public function __construct(array $rules)
    {
        $this->rules = $rules;
    }

    /**
     * Assembles the default rule set, then fires the ownertrail_rules filter
     * ({@see HooksInterface}) so an add-on can append its own
     * RuleInterface. Any returned entry that is not a RuleInterface
     * instance is discarded; the rest -- including the built-in five --
     * are kept, in whatever order the filter returned them.
     *
     * @since 1.0.0
     */
    public static function withDefaults(?HooksInterface $hooks = null): self
    {
        $hooks = $hooks === null ? new NullHooks() : $hooks;

        // Order matters: R1 and R2 must run before R3 so their events are
        // present in the context R3 reads for escalation.
        $rules = array(
            new OwnershipChangeRule(),
            new NewCommitterRule(),
            new DormantRevivalRule(),
            new MaintenanceRule(),
            new UnknownOriginRule(),
        );

        $filtered = $hooks->applyFilters('ownertrail_rules', $rules);

        // A non-array return (most commonly a forgotten `return` inside the
        // add_filter() callback, which yields null) must not silently empty
        // the rule set -- that would detect nothing, ever again, with no
        // error or notice anywhere. Keep the original default rules instead.
        if (!is_array($filtered)) {
            return new self($rules);
        }

        $validated = array();
        foreach ($filtered as $rule) {
            if ($rule instanceof RuleInterface) {
                $validated[] = $rule;
            }
        }

        return new self($validated);
    }

    /**
     * @param Event[] $recentEvents Stored events from the last 90 days for this slug.
     *
     * @return Event[]
     */
    public function run(Snapshot $current, ?Snapshot $previous, array $recentEvents, ClockInterface $clock): array
    {
        $context = array('recent_events' => $recentEvents);
        $produced = array();

        foreach ($this->rules as $rule) {
            try {
                $events = $rule->evaluate($current, $previous, $context, $clock);
            } catch (\Throwable $error) {
                // One misbehaving rule must not cost the user every other
                // detection in the same scan.
                continue;
            }

            foreach ($events as $event) {
                if ($event instanceof Event) {
                    $produced[] = $event;
                    $context['recent_events'][] = $event;
                }
            }
        }

        return $produced;
    }
}
