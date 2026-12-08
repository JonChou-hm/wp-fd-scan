<?php
namespace OwnerTrail\Security;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;
use OwnerTrail\Scan\InventoryCollector;

/**
 * Holds the next update of a plugin that just changed hands (1.3.6).
 *
 * A new owner's or a new committer's first release is the one most likely to
 * matter, so while such a finding is open the plugin's update waits: from the
 * Update button, bulk updates, background auto-updates and WP-CLI alike, which
 * all fetch the package through upgrader_pre_download. Acknowledging the
 * finding - OwnerTrail's own "I have looked at this" - lets the next update
 * install. Nothing else is needed and nothing is stored: the open finding is
 * the hold.
 *
 * Deliberately narrow. Only a serious ownership change or new committer
 * (R1, R2) from the last year holds - a year, because in the 31 plugins
 * compromised in 2025-26 the hidden code switched on 41 to 321 days after the new
 * committer appeared - never OwnerTrail itself, never a muted plugin.
 * OwnerTrail Pro holds instead only when its own hold is really running (an
 * active licence): it adds approving one exact version, showing what an
 * update changes, and score and policy holds, so the two never both answer.
 *
 * Hardened (break-it pass, 1.3.6): the check runs last on the download
 * filter and refuses even when another plugin answered first (an update
 * manager, a host proxy); uploading a zip over the installed plugin, or
 * wp plugin install --force, is held too (upgrader_source_selection); and
 * the hold steps aside for Pro only when Pro's gate is hooked, never on a
 * constant someone could define.
 *
 * Deploys that copy files directly (git, SFTP, Composer) never pass through
 * WordPress's updater and are not held. A site can switch the hold off with
 * the ownertrail_hold_updates filter.
 */
final class UpdateHold
{
    const RULES = array('R1', 'R2');
    const WINDOW = 31536000; // 365 days
    const FILTER = 'ownertrail_hold_updates';

    /**
     * Pure: the open finding that holds this plugin's update, or null.
     *
     * @param Event[] $events the plugin's findings, acknowledged or not
     */
    public static function holdingFinding(string $slug, array $events, bool $muted, int $now): ?Event
    {
        if ($slug === '' || $muted || in_array(strtolower($slug), array('ownertrail', 'ownertrail-pro'), true)) {
            return null;
        }
        $latest = null;
        foreach ($events as $event) {
            if (!$event instanceof Event || $event->acknowledgedAt !== null || $event->slug !== $slug) {
                continue;
            }
            if (!in_array($event->ruleId, self::RULES, true) || !Event::serious($event->severity) || $event->detectedAt < $now - self::WINDOW) {
                continue;
            }
            if ($latest === null || $event->detectedAt > $latest->detectedAt) {
                $latest = $event;
            }
        }

        return $latest;
    }

    /**
     * OwnerTrail Pro's own hold is running: its gate is hooked on the download
     * filter. Pro installed without an active licence does not hook it, so
     * then the free hold keeps answering.
     */
    public static function proActive(): bool
    {
        global $wp_filter;
        $hook = isset($wp_filter['upgrader_pre_download']) ? $wp_filter['upgrader_pre_download'] : null;
        $callbacks = is_object($hook) && isset($hook->callbacks) ? (array) $hook->callbacks : array();
        foreach ($callbacks as $priority) {
            foreach ((array) $priority as $callback) {
                $fn = isset($callback['function']) ? $callback['function'] : null;
                if (is_array($fn) && isset($fn[0]) && is_object($fn[0]) && get_class($fn[0]) === 'OwnerTrailPro\Quarantine\UpdateGate') {
                    return true;
                }
            }
        }

        return false;
    }

    /** The finding holding this plugin file's update on this site now, or null. */
    public static function forFile(Plugin $plugin, string $file, ?int $now = null): ?Event
    {
        $slug = InventoryCollector::slugFromFile($file);

        return $slug === null ? null : self::forSlug($plugin, $slug, $now);
    }

    /** The finding holding this plugin's updates on this site now, or null. */
    public static function forSlug(Plugin $plugin, string $slug, ?int $now = null): ?Event
    {
        if (self::proActive() || !apply_filters('ownertrail_hold_updates', true, $slug)) {
            return null;
        }
        $now = $now !== null ? $now : time();
        $record = $plugin->state()->find($slug);

        return self::holdingFinding($slug, $plugin->events()->forSlugSince($slug, $now - self::WINDOW), $record !== null && $record->muted, $now);
    }

    public static function register(Plugin $plugin): void
    {
        // Last, so an earlier answer (an update manager, a host proxy that
        // fetched the package itself) cannot carry a held update past it.
        add_filter('upgrader_pre_download', static function ($reply, $package, $upgrader, $hookExtra) use ($plugin) {
            return self::beforeDownload($plugin, $reply, $hookExtra);
        }, 999, 4);
        // A zip uploaded over the installed plugin, or wp plugin install
        // --force, installs rather than updates: it never names the plugin
        // to upgrader_pre_download, so it is caught once unpacked.
        add_filter('upgrader_source_selection', static function ($source, $remoteSource, $upgrader, $hookExtra = array()) use ($plugin) {
            return self::beforeOverwrite($plugin, $source, $hookExtra, $upgrader);
        }, 999, 4);
        add_filter('auto_update_plugin', static function ($update, $item) use ($plugin) {
            // Background updates skip a held plugin quietly, instead of
            // failing loudly every twelve hours.
            if (is_object($item) && !empty($item->plugin) && is_string($item->plugin) && self::forFile($plugin, $item->plugin) !== null) {
                return false;
            }

            return $update;
        }, 20, 2);
        $mark = static function () use ($plugin): void {
            self::markRows($plugin);
        };
        add_action('load-plugins.php', $mark);
        add_action('load-update-core.php', $mark);
    }

    /**
     * Stops a held plugin's package before a byte of it is fetched.
     *
     * @param mixed $reply
     * @param mixed $hookExtra
     *
     * @return mixed
     */
    public static function beforeDownload(Plugin $plugin, $reply, $hookExtra)
    {
        // Already refused elsewhere, or not a plugin update (a new install
        // carries no 'plugin'). Any other earlier answer - a package some
        // other filter fetched - is still checked.
        if ($reply instanceof \WP_Error || !is_array($hookExtra) || empty($hookExtra['plugin']) || !is_string($hookExtra['plugin'])) {
            return $reply;
        }
        $finding = self::forFile($plugin, $hookExtra['plugin']);
        if ($finding === null) {
            return $reply;
        }

        return new \WP_Error('ownertrail_held', self::message($finding));
    }

    /**
     * A plugin zip unpacked to go over a held plugin that is already
     * installed: an upload with "Replace current with uploaded", or
     * wp plugin install --force. Neither names the plugin to
     * upgrader_pre_download, so the unpacked folder's name says which
     * plugin it is. A fresh install has nothing to overwrite and is left
     * alone; themes are not held.
     *
     * @param mixed $source the unpacked folder
     * @param mixed $hookExtra
     * @param mixed $upgrader
     *
     * @return mixed
     */
    public static function beforeOverwrite(Plugin $plugin, $source, $hookExtra, $upgrader = null, ?string $pluginDir = null)
    {
        if (!is_string($source) || $source === '') {
            return $source; // a WP_Error from an earlier filter, or nothing to look at
        }
        $hookExtra = is_array($hookExtra) ? $hookExtra : array();
        $isPlugin = (isset($hookExtra['type']) && $hookExtra['type'] === 'plugin') || (class_exists('Plugin_Upgrader', false) && $upgrader instanceof \Plugin_Upgrader);
        if (!empty($hookExtra['plugin']) || !$isPlugin) {
            return $source; // an update (held before download) or not a plugin
        }
        $pluginDir = $pluginDir !== null ? $pluginDir : (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : '');
        $slug = basename(rtrim(str_replace(chr(92), '/', $source), '/'));
        if ($slug === '' || $pluginDir === '' || !is_dir($pluginDir . '/' . $slug)) {
            return $source;
        }
        $finding = self::forSlug($plugin, $slug);

        return $finding === null ? $source : new \WP_Error('ownertrail_held', self::message($finding));
    }

    public static function message(Event $finding): string
    {
        return sprintf(
            /* translators: %s: the finding, e.g. "New committer: someone has committed to Acme Forms for the first time." */
            __('Update held by OwnerTrail: %s Look at the finding on the plugin\'s OwnerTrail page; acknowledging it lets the next update install.', 'ownertrail'),
            rtrim($finding->summary, '.') . '.'
        );
    }

    /** On the Plugins and Updates screens, say on each held row why, and where to look. */
    private static function markRows(Plugin $plugin): void
    {
        $offers = get_site_transient('update_plugins');
        if (!is_object($offers) || empty($offers->response) || !is_array($offers->response)) {
            return;
        }
        foreach (array_keys($offers->response) as $file) {
            $file = (string) $file;
            if (self::forFile($plugin, $file) === null) {
                continue;
            }
            add_action('in_plugin_update_message-' . $file, static function () use ($plugin, $file): void {
                $finding = self::forFile($plugin, $file);
                if ($finding === null) {
                    return;
                }
                printf(
                    ' <strong>%s</strong> %s <a href="%s">%s</a>',
                    esc_html__('Held by OwnerTrail.', 'ownertrail'),
                    esc_html(rtrim($finding->summary, '.') . '.'),
                    esc_url(add_query_arg(array('page' => 'ownertrail-detail', 'slug' => $finding->slug), admin_url('admin.php'))),
                    esc_html__('Review', 'ownertrail')
                );
            });
        }
    }
}
