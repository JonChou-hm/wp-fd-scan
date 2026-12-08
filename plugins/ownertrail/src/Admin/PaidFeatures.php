<?php
namespace OwnerTrail\Admin;

defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * What OwnerTrail Pro and Agency add, shown - muted - where each would live,
 * so nobody has to guess what exists beyond the free plugin.
 *
 * Nothing here is functionality. There is no paid code in this plugin, no
 * disabled feature waiting for a key, and no request to anywhere: each entry
 * is a label and a sentence, and clicking one only opens a short note (the
 * browser's own popover - no JavaScript) saying which add-on it belongs to.
 * They appear only on OwnerTrail's own screens, never on the dashboard or in
 * a site-wide notice.
 *
 * When an add-on provides a feature, it removes that entry through
 * ownertrail_locked_features and the real feature takes its place. The
 * filter can only remove entries: an add-on cannot add one or change what
 * one says.
 */
final class PaidFeatures
{
    const PRO = 'pro';
    const AGENCY = 'agency';

    const PLACE_TAB = 'tab';
    const PLACE_DETAIL = 'detail';
    const PLACE_LIST = 'list';

    /**
     * @return array<string,array{tier:string,place:string,slug:string,tab:string,name:string,summary:string,control:array}>
     */
    public static function catalogue(): array
    {
        return array(
            'quarantine' => self::entry(self::PRO, self::PLACE_TAB, 'ownertrail-quarantine', __('Quarantine', 'ownertrail'), __('Update quarantine', 'ownertrail'), __('Free OwnerTrail already holds the update of a plugin that changed hands. Pro also holds on any serious finding or a falling score, and lets you approve one exact version, with an email showing what it changes.', 'ownertrail'), array('checkbox', __('Hold an update when its plugin has an unacknowledged high-severity finding, or a score in the risk band', 'ownertrail'))),
            'policies' => self::entry(self::PRO, self::PLACE_TAB, 'ownertrail-policies', __('Policies', 'ownertrail'), __('Policy gates', 'ownertrail'), __('Refuses to activate or install plugins that fail your rules.', 'ownertrail'), array('number', __('Block activation of plugins scoring below', 'ownertrail'), '40')),
            'check' => self::entry(self::PRO, self::PLACE_TAB, 'ownertrail-check', __('Check a plugin', 'ownertrail'), __('Pre-install check', 'ownertrail'), __('OwnerTrail\'s reading of a plugin before you install it.', 'ownertrail'), array('checkbox', __('Show OwnerTrail\'s reading on every card in Plugins > Add New', 'ownertrail'))),
            'developer_access' => self::entry(self::PRO, self::PLACE_TAB, 'ownertrail-developer-access', __('Developer access', 'ownertrail'), __('Temporary developer access', 'ownertrail'), __('Access for a set time, to the parts of the site a developer works on; a change anywhere else suspends it.', 'ownertrail'), array('checkbox', __('Give a developer access that ends by itself and stays in its areas', 'ownertrail'))),
            'timeline' => self::entry(self::PRO, self::PLACE_DETAIL, '', '', __('Trust timeline', 'ownertrail'), __('Each plugin\'s score over time, with the findings that moved it.', 'ownertrail'), array('checkbox', __('Record a trust reading for every plugin, every day', 'ownertrail'))),
            'release_diff' => self::entry(self::PRO, self::PLACE_DETAIL, '', '', __('What an update changes', 'ownertrail'), __('The files an update adds or changes, and any new web address or risky call in its code.', 'ownertrail'), array('checkbox', __('Compare what each held update changes', 'ownertrail'))),
            'pre_update_check' => self::entry(self::PRO, self::PLACE_LIST, '', '', __('Pre-update check', 'ownertrail'), __('A fresh reading of a plugin just before its update installs.', 'ownertrail'), array('checkbox', __('Re-read a plugin\'s history just before its update installs', 'ownertrail'))),
            'fleet' => self::entry(self::AGENCY, self::PLACE_TAB, 'ownertrail-fleet', __('Fleet', 'ownertrail'), __('Fleet hub', 'ownertrail'), __('Every client site in one view, and one place to approve updates.', 'ownertrail'), array('url', __('Report to the fleet hub at', 'ownertrail'), 'https://')),
            'reports' => self::entry(self::AGENCY, self::PLACE_TAB, 'ownertrail-reports', __('Reports', 'ownertrail'), __('Client reports', 'ownertrail'), __('White-label reports with your own logo, monthly or on demand.', 'ownertrail'), array('checkbox', __('Send each client a monthly report with your logo', 'ownertrail'))),
            'fleet_policies' => self::entry(self::AGENCY, self::PLACE_LIST, '', '', __('Fleet policies', 'ownertrail'), __('Policies set once and applied on every site.', 'ownertrail'), array('checkbox', __('Take policies from the fleet hub', 'ownertrail'))),
            'host_watch' => self::entry(self::AGENCY, self::PLACE_LIST, '', '', __('Outbound host watch', 'ownertrail'), __('An alert when a plugin starts contacting an outside host it never has before.', 'ownertrail'), array('checkbox', __('Alert when a plugin contacts an outside host it never has before', 'ownertrail'))),
            'tamper_alerts' => self::entry(self::AGENCY, self::PLACE_LIST, '', '', __('Tamper alerts', 'ownertrail'), __('A notice when a site stops reporting or OwnerTrail is switched off.', 'ownertrail'), array('checkbox', __('Alert when a site stops reporting or OwnerTrail is switched off', 'ownertrail'))),
            'team_roles' => self::entry(self::AGENCY, self::PLACE_LIST, '', '', __('Team roles and multisite', 'ownertrail'), __('Approval rights for named team members, and support for multisite networks.', 'ownertrail'), array('checkbox', __('Let named team members approve held updates', 'ownertrail'))),
        );
    }

    /**
     * The entries still to show: those whose keys ownertrail_locked_features
     * returned. Unknown keys and anything that is not a string are ignored,
     * so the filter can remove entries and do nothing else.
     *
     * @param mixed $filtered
     *
     * @return array<string,array>
     */
    public static function remaining($filtered): array
    {
        $catalogue = self::catalogue();
        if (!is_array($filtered)) {
            return $catalogue;
        }
        $keep = array();
        foreach ($filtered as $key) {
            if (is_string($key) && isset($catalogue[$key])) {
                $keep[$key] = $catalogue[$key];
            }
        }

        return $keep;
    }

    /**
     * @param array<string,array> $remaining
     *
     * @return array<string,array>
     */
    public static function at(array $remaining, string $place): array
    {
        return array_filter($remaining, function (array $f) use ($place) {
            return $f['place'] === $place;
        });
    }

    /**
     * Muted tabs for features whose screen is not already in the tab bar.
     *
     * @param array<string,array> $remaining
     * @param array<string,string> $tabs the real tabs, page slug => label
     *
     * @return array<string,array>
     */
    public static function tabs(array $remaining, array $tabs): array
    {
        return array_filter(self::at($remaining, self::PLACE_TAB), function (array $f) use ($tabs) {
            return !isset($tabs[$f['slug']]);
        });
    }

    /** A muted tab: a button that opens the feature's note, and the note. */
    public static function tab(string $key, array $f): string
    {
        $id = self::id('tab', $key);

        return sprintf(
            '<button type="button" class="nav-tab ownertrail-locked" popovertarget="%1$s">%2$s %3$s</button>%4$s',
            esc_attr($id),
            esc_html($f['tab']),
            self::badge($f['tier']),
            self::note($id, $f)
        );
    }

    /** A muted panel for the detail page. */
    public static function panel(string $key, array $f): string
    {
        $id = self::id('panel', $key);

        return sprintf(
            '<div class="postbox ownertrail-section ownertrail-section-wide ownertrail-locked-panel"><h2 class="hndle is-non-sortable"><span>%1$s</span></h2>'
            . '<div class="inside"><button type="button" class="ownertrail-locked-row" popovertarget="%2$s"><span class="ownertrail-locked-summary">%3$s</span> %4$s</button>%5$s</div></div>',
            esc_html($f['name']),
            esc_attr($id),
            esc_html($f['summary']),
            self::badge($f['tier']),
            self::note($id, $f)
        );
    }

    /**
     * Every remaining feature, Pro first, as one list for the Settings screen.
     *
     * @param array<string,array> $remaining
     */
    public static function listing(array $remaining): string
    {
        $out = '';
        foreach (array(self::PRO, self::AGENCY) as $tier) {
            $items = array_filter($remaining, function (array $f) use ($tier) {
                return $f['tier'] === $tier;
            });
            if ($items === array()) {
                continue;
            }
            $out .= sprintf('<h3 class="ownertrail-locked-heading">%s</h3><ul class="ownertrail-locked-list">', esc_html(self::tierName($tier)));
            foreach ($items as $key => $f) {
                $id = self::id('list', $key);
                $out .= sprintf(
                    '<li><button type="button" class="ownertrail-locked-row" popovertarget="%1$s"><span class="ownertrail-locked-name">%2$s</span> %3$s<span class="ownertrail-locked-summary">%4$s</span></button>%5$s</li>',
                    esc_attr($id),
                    esc_html($f['name']),
                    self::badge($f['tier']),
                    esc_html($f['summary']),
                    self::note($id, $f)
                );
            }
            $out .= '</ul>';
        }

        return $out;
    }

    /**
     * Every remaining feature as the setting it would be, shown disabled: a
     * form table of controls that cannot be changed, each marked with its
     * add-on. The crown badge opens the note; the control itself does
     * nothing. Rendered outside any form, and disabled controls are never
     * submitted in any case.
     *
     * @param array<string,array> $remaining
     */
    public static function settings(array $remaining): string
    {
        $out = '';
        foreach (array(self::PRO, self::AGENCY) as $tier) {
            $items = array_filter($remaining, function (array $f) use ($tier) {
                return $f['tier'] === $tier;
            });
            if ($items === array()) {
                continue;
            }
            $out .= sprintf('<h3 class="ownertrail-locked-heading">%s</h3><table class="form-table ownertrail-locked-settings" role="presentation"><tbody>', esc_html(self::tierName($tier)));
            foreach ($items as $key => $f) {
                $id = self::id('setting', $key);
                $out .= sprintf(
                    '<tr><th scope="row">%1$s %2$s</th><td>%3$s<p class="description">%4$s</p>%5$s</td></tr>',
                    esc_html($f['name']),
                    self::badgeButton($id, $f['tier']),
                    self::control($key, $f['control']),
                    esc_html($f['summary']),
                    self::note($id, $f)
                );
            }
            $out .= '</tbody></table>';
        }

        return $out;
    }

    /** A setting that cannot be changed: disabled, and announced as such. */
    private static function control(string $key, array $control): string
    {
        $type = isset($control[0]) ? $control[0] : 'checkbox';
        $label = isset($control[1]) ? (string) $control[1] : '';
        $value = isset($control[2]) ? (string) $control[2] : '';
        $field = 'ownertrail-locked-field-' . str_replace('_', '-', $key);

        if ($type === 'number' || $type === 'url') {
            return sprintf(
                '<label for="%1$s">%2$s</label> <input type="%3$s" id="%1$s" value="%4$s" class="%5$s" disabled aria-disabled="true">',
                esc_attr($field),
                esc_html($label),
                esc_attr($type === 'number' ? 'number' : 'url'),
                esc_attr($value),
                esc_attr($type === 'number' ? 'small-text' : 'regular-text')
            );
        }

        return sprintf(
            '<label for="%1$s"><input type="checkbox" id="%1$s" disabled aria-disabled="true"> %2$s</label>',
            esc_attr($field),
            esc_html($label)
        );
    }

    public static function tierName(string $tier): string
    {
        return $tier === self::AGENCY ? __('OwnerTrail Agency', 'ownertrail') : __('OwnerTrail Pro', 'ownertrail');
    }

    public static function badge(string $tier): string
    {
        return sprintf(
            '<span class="ownertrail-tier ownertrail-tier-%1$s">%2$s%3$s</span>',
            esc_attr($tier === self::AGENCY ? self::AGENCY : self::PRO),
            self::crown(),
            esc_html($tier === self::AGENCY ? __('Agency', 'ownertrail') : __('Pro', 'ownertrail'))
        );
    }

    /** The badge as a button that opens a note. */
    private static function badgeButton(string $noteId, string $tier): string
    {
        return sprintf(
            '<button type="button" class="ownertrail-tier-button" popovertarget="%1$s" aria-label="%2$s">%3$s</button>',
            esc_attr($noteId),
            esc_attr(sprintf(
                /* translators: %s: add-on name */
                __('Needs %s', 'ownertrail'),
                self::tierName($tier)
            )),
            self::badge($tier)
        );
    }

    /** A small drawn crown, in the badge's own colour. Decorative: the badge text says the tier. */
    private static function crown(): string
    {
        return '<svg class="ownertrail-crown" viewBox="0 0 16 16" aria-hidden="true" focusable="false">'
            . '<path d="M2 5.5 5 8l3-4.5L11 8l3-2.5-1.2 7H3.2Z" fill="currentColor"/></svg>';
    }

    /**
     * The note a muted entry opens. It says which add-on the feature needs,
     * and - honestly - that the add-on is not on sale yet.
     */
    private static function note(string $id, array $f): string
    {
        return sprintf(
            '<div popover id="%1$s" class="ownertrail-locked-note" role="status"><strong>%2$s</strong><span>%3$s</span><span class="ownertrail-locked-soon">%4$s</span></div>',
            esc_attr($id),
            esc_html(sprintf(
                /* translators: 1: feature name, 2: add-on name, e.g. "OwnerTrail Pro" */
                __('%1$s needs %2$s.', 'ownertrail'),
                $f['name'],
                self::tierName($f['tier'])
            )),
            esc_html($f['summary']),
            esc_html(sprintf(
                /* translators: %s: add-on name */
                __('%s is coming soon.', 'ownertrail'),
                self::tierName($f['tier'])
            ))
        );
    }

    private static function id(string $context, string $key): string
    {
        return 'ownertrail-locked-' . $context . '-' . str_replace('_', '-', $key);
    }

    /** @param array{0:string,1:string,2?:string} $control type, label, placeholder value */
    private static function entry(string $tier, string $place, string $slug, string $tab, string $name, string $summary, array $control): array
    {
        return array('tier' => $tier, 'place' => $place, 'slug' => $slug, 'tab' => $tab, 'name' => $name, 'summary' => $summary, 'control' => $control);
    }
}
