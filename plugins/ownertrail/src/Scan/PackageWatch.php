<?php
namespace OwnerTrail\Scan;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Integrity\LockGaps;
use OwnerTrail\Model\Event;
use OwnerTrail\Notify\UrgentAlert;
use OwnerTrail\Plugin;

/**
 * R12: code packages that arrive the wrong way.
 *
 * In October 2026 an attacker added a theme called "flavor" and a plugin
 * called "flavor-starter" in the same three minutes as everything else,
 * without WordPress's installer ever running. A plugin or theme that
 * appears while OwnerTrail is watching, with no install through
 * WordPress, is serious; so is a name built from another package's name
 * plus a suffix, and a file manager or migration tool appearing at all,
 * because those write code past every lock. What was installed before
 * OwnerTrail is recorded quietly: there is no telling how it arrived.
 * Themes that are installed but not in use are listed once, as a note:
 * they were among the infection hosts too.
 */
final class PackageWatch
{
    const RULE = 'R12';
    const SEEN_OPTION = 'ownertrail_packages_seen';
    const INSTALLS_OPTION = 'ownertrail_wp_installs';
    /** Suffixes a lookalike adds to a real package's name. */
    const SUFFIXES = array('starter', 'core', 'lib', 'pro', 'plus', 'addon', 'addons', 'helper', 'helpers', 'extension', 'ext', 'tools', 'framework', 'kit', 'base', 'assets', 'vendor', 'loader');

    /** @var Plugin */
    private $plugin;
    /** @var callable(): array<string, array{name: string, template: string}> */
    private $themes;
    /** @var callable(): string[] */
    private $active;

    /**
     * @param callable|null $themes stylesheet => name and parent; WordPress's installed themes by default
     * @param callable|null $active the stylesheets in use (the theme and its parent)
     */
    public function __construct(Plugin $plugin, ?callable $themes = null, ?callable $active = null)
    {
        $this->plugin = $plugin;
        $this->themes = $themes ?: static function (): array {
            $out = array();
            foreach (function_exists('wp_get_themes') ? wp_get_themes() : array() as $stylesheet => $theme) {
                $out[(string) $stylesheet] = array('name' => (string) $theme->get('Name'), 'template' => (string) $theme->get_template());
            }

            return $out;
        };
        $this->active = $active ?: static function (): array {
            return function_exists('get_stylesheet') ? array_values(array_unique(array(get_stylesheet(), get_template()))) : array();
        };
    }

    /**
     * WordPress's installer or updater wrote these packages: they arrived
     * the right way.
     *
     * @param string[] $keys plugin:<slug> or theme:<stylesheet>
     */
    public static function recordInstall(array $keys, int $now): void
    {
        $installs = get_option(self::INSTALLS_OPTION, array());
        $installs = is_array($installs) ? $installs : array();
        foreach ($keys as $key) {
            $installs[(string) $key] = $now;
        }
        update_option(self::INSTALLS_OPTION, $installs, false);
    }

    /** @return Event[] the findings recorded this time */
    public function check(int $now): array
    {
        $packages = array();
        foreach ($this->plugin->inventory()->collect() as $slug => $data) {
            $packages['plugin:' . $slug] = array('slug' => (string) $slug, 'name' => (string) ($data['name'] !== '' ? $data['name'] : $slug), 'template' => '', 'event' => (string) $slug);
        }
        $themes = ($this->themes)();
        foreach ($themes as $stylesheet => $theme) {
            $packages['theme:' . $stylesheet] = array('slug' => (string) $stylesheet, 'name' => $theme['name'] !== '' ? $theme['name'] : (string) $stylesheet, 'template' => $theme['template'], 'event' => 'theme-' . $stylesheet);
        }

        $seen = get_option(self::SEEN_OPTION, array());
        $seen = is_array($seen) ? $seen : array();
        $firstLook = $seen === array();
        $installs = get_option(self::INSTALLS_OPTION, array());
        $installs = is_array($installs) ? $installs : array();
        $recorded = array();

        foreach ($packages as $key => $package) {
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = $now;
            if ($firstLook) {
                continue; // there before OwnerTrail: no telling how it arrived
            }
            $reasons = array();
            if (!isset($installs[$key])) {
                $reasons[] = 'not_installed_by_wordpress';
            }
            $twin = $this->lookalikeOf($key, $package, $packages);
            if ($twin !== null) {
                $reasons[] = 'lookalike';
            }
            $tool = strpos($key, 'plugin:') === 0 ? LockGaps::knownKind($package['slug']) : '';
            if ($tool !== '') {
                $reasons[] = 'risky_tool';
            }
            if ($reasons === array()) {
                continue;
            }
            $type = strpos($key, 'theme:') === 0 ? __('theme', 'ownertrail') : __('plugin', 'ownertrail');
            $summary = in_array('not_installed_by_wordpress', $reasons, true)
                /* translators: 1: plugin or theme, 2: its name */
                ? sprintf(__('A %1$s appeared without being installed through WordPress: %2$s.', 'ownertrail'), $type, $package['name'])
                /* translators: 1: plugin or theme, 2: its name */
                : sprintf(__('A %1$s that can change code past Code lock was installed: %2$s.', 'ownertrail'), $type, $package['name']);
            $event = new Event($package['event'], self::RULE, Event::SEVERITY_HIGH, $summary, array(
                'package' => $key,
                'reasons' => $reasons,
                'lookalike_of' => $twin !== null ? $twin : '',
                'tool' => $tool,
                'first_seen' => $now,
            ), $now);
            $this->plugin->events()->insert($event);
            UrgentAlert::take($event, false);
            $recorded[] = $event;
        }
        foreach (array_keys($seen) as $key) {
            if (!isset($packages[$key])) {
                unset($seen[$key]);
            }
        }
        update_option(self::SEEN_OPTION, $seen, false);

        $note = $this->unusedThemes($themes, $now);
        if ($note !== null) {
            $recorded[] = $note;
        }

        return $recorded;
    }

    /**
     * The package this one imitates: its name is another's plus a suffix
     * ("flavor-starter" beside "flavor"), or the other way round. A child
     * theme naming its parent is how WordPress works, not imitation.
     */
    private function lookalikeOf(string $key, array $package, array $packages): ?string
    {
        foreach ($packages as $otherKey => $other) {
            if ($otherKey === $key || $other['slug'] === $package['slug']) {
                continue;
            }
            if ($package['template'] !== '' && $package['template'] === $other['slug']) {
                continue;
            }
            if ($other['template'] !== '' && $other['template'] === $package['slug']) {
                continue;
            }
            foreach (array(array($package['slug'], $other['slug']), array($other['slug'], $package['slug'])) as $pair) {
                [$long, $short] = $pair;
                foreach (self::SUFFIXES as $suffix) {
                    if ($long === $short . '-' . $suffix || $long === $short . '_' . $suffix) {
                        return (string) $otherKey;
                    }
                }
            }
        }

        return null;
    }

    /** One note listing installed themes that are not in use, again only when that list changes. */
    private function unusedThemes(array $themes, int $now): ?Event
    {
        $active = ($this->active)();
        $unused = array();
        foreach ($themes as $stylesheet => $theme) {
            if (!in_array((string) $stylesheet, $active, true)) {
                $unused[] = (string) $stylesheet;
            }
        }
        sort($unused);
        if ($unused === array()) {
            return null;
        }
        $fingerprint = md5(implode(',', $unused));
        foreach ($this->plugin->events()->forSlugSince('themes', 0) as $event) {
            if ($event->ruleId === self::RULE && isset($event->detail['fingerprint']) && $event->detail['fingerprint'] === $fingerprint) {
                return null;
            }
        }
        $event = new Event('themes', self::RULE, Event::SEVERITY_INFO, sprintf(
            /* translators: 1: number of themes, 2: comma-separated theme folder names */
            _n('%1$d theme is installed but not in use: %2$s. Delete what you do not need; an unused theme\'s code can still be run from the web.', '%1$d themes are installed but not in use: %2$s. Delete what you do not need; an unused theme\'s code can still be run from the web.', count($unused), 'ownertrail'),
            count($unused),
            implode(', ', $unused)
        ), array('themes' => $unused, 'fingerprint' => $fingerprint), $now);
        $this->plugin->events()->insert($event);

        return $event;
    }

    public static function label(string $reason): string
    {
        $labels = array(
            'not_installed_by_wordpress' => __('not installed through WordPress', 'ownertrail'),
            'lookalike' => __('named after another package', 'ownertrail'),
            'risky_tool' => __('can write code past Code lock (file manager, migration or backup tool)', 'ownertrail'),
        );

        return isset($labels[$reason]) ? $labels[$reason] : $reason;
    }
}
