<?php
namespace OwnerTrail\Security;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;

/**
 * One click to stop WordPress auto-updating a plugin whose owner or
 * committers just changed, or that wordpress.org closed. OwnerTrail only
 * reads core's per-plugin setting; the click is core's own "Disable
 * auto-updates" link, so core checks the capability, the nonce and multisite
 * rules and makes the change. The owner can switch it back on the Plugins
 * screen. Since 1.3.6 a change of hands (R1, R2) also holds manual, bulk and
 * WP-CLI updates (UpdateHold); for dormancy and closure OwnerTrail Pro's hold
 * covers those.
 */
final class AutoUpdates
{
    const OPTION = 'auto_update_plugins';
    const RULES = array('R1', 'R2', 'R3', 'R4b');

    /** The plugin files core will auto-update that belong to this slug. */
    public static function filesFor(string $slug): array
    {
        // Off site-wide (AUTOMATIC_UPDATER_DISABLED or a filter): nothing will auto-update.
        if ($slug === '' || (function_exists('wp_is_auto_update_enabled_for_type') && !wp_is_auto_update_enabled_for_type('plugin'))) {
            return array();
        }
        $out = array();
        foreach ((array) get_site_option(self::OPTION, array()) as $file) {
            $file = (string) $file;
            if (strpos($file, $slug . '/') === 0 || $file === $slug . '.php') {
                $out[] = $file;
            }
        }

        return $out;
    }

    public static function isOn(string $slug): bool
    {
        return self::filesFor($slug) !== array();
    }

    /** Core's own link that turns auto-updates off for this plugin, or '' when they are not on. */
    public static function disableUrl(string $slug): string
    {
        $files = self::filesFor($slug);
        if ($files === array()) {
            return '';
        }
        $base = is_multisite() ? network_admin_url('plugins.php') : admin_url('plugins.php');

        return wp_nonce_url(add_query_arg(array('action' => 'disable-auto-update', 'plugin' => rawurlencode($files[0])), $base), 'updates');
    }

    /**
     * Whether these findings make the next automatic update a risk worth a
     * warning: a serious change of hands, dormancy or closure.
     *
     * @param Event[] $events
     */
    public static function warranted(array $events): bool
    {
        foreach ($events as $event) {
            if ($event instanceof Event && $event->severity === Event::SEVERITY_HIGH && in_array($event->ruleId, self::RULES, true)) {
                return true;
            }
        }

        return false;
    }
}
