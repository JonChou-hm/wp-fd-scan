<?php
namespace OwnerTrail\Admin;

defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * What an add-on may put on an OwnerTrail screen, decided in one place.
 *
 * The admin extension points (ownertrail_admin_tabs, ownertrail_overview_chips)
 * hand an add-on a way onto screens OwnerTrail draws. These methods take
 * whatever the filter returned and keep only what fits: a tab that points at a
 * OwnerTrail screen, a chip in one of the states the stylesheet already has.
 * The built-in tabs cannot be renamed or removed, so a misbehaving add-on can
 * add to the tab bar but never take the product's own screens off it.
 *
 * Pure PHP with no WordPress calls, so it is unit-tested directly. Escaping
 * still happens at the output site, as it does for every other hook.
 */
final class ExtensionPoints
{
    const MAX_EXTRA_TABS = 6;
    const MAX_CHIPS = 3;
    const MAX_LABEL = 40;

    /** Chip states the stylesheet styles: .ownertrail-chip-ok / -watch / -risk. */
    const CHIP_STATES = array('ok', 'watch', 'risk');

    /**
     * @param array<string,string> $builtIn page slug => label, in display order
     * @param mixed                $filtered what ownertrail_admin_tabs returned
     *
     * @return array<string,string>
     */
    public static function mergeTabs(array $builtIn, $filtered): array
    {
        $tabs = $builtIn;
        if (!is_array($filtered)) {
            return $tabs;
        }

        $added = 0;
        foreach ($filtered as $slug => $label) {
            if ($added >= self::MAX_EXTRA_TABS) {
                break;
            }
            // A page slug of OwnerTrail's own family, and nothing that could
            // carry a path or a query string into the tab's URL.
            if (!is_string($slug) || !preg_match('/^ownertrail-[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
                continue;
            }
            if (array_key_exists($slug, $builtIn)) {
                continue;
            }
            $label = self::label($label);
            if ($label === null) {
                continue;
            }
            $tabs[$slug] = $label;
            $added++;
        }

        return $tabs;
    }

    /**
     * @param mixed $filtered what ownertrail_overview_chips returned
     *
     * @return array<int,array{state:string,label:string}>
     */
    public static function sanitiseChips($filtered): array
    {
        if (!is_array($filtered)) {
            return array();
        }

        $chips = array();
        foreach ($filtered as $chip) {
            if (count($chips) >= self::MAX_CHIPS) {
                break;
            }
            if (!is_array($chip) || !isset($chip['state']) || !in_array($chip['state'], self::CHIP_STATES, true)) {
                continue;
            }
            $label = self::label(isset($chip['label']) ? $chip['label'] : null);
            if ($label === null) {
                continue;
            }
            $chips[] = array('state' => $chip['state'], 'label' => $label);
        }

        return $chips;
    }

    /** @param mixed $label */
    private static function label($label): ?string
    {
        if (!is_string($label)) {
            return null;
        }
        $label = trim($label);
        if ($label === '') {
            return null;
        }

        return mb_substr($label, 0, self::MAX_LABEL);
    }
}
