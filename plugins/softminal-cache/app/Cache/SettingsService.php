<?php

namespace SoftminalCache\App\Cache;

use SoftminalCache\App\Check\SelfCheck;
use SoftminalCache\App\Core\SafeMode;
use SoftminalCache\App\Preload\HostLimits;
use SoftminalCache\App\Profiles\Service;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The settings changes the admin screen makes (save, Undo, Safe Mode, profile switch), in one place so
 * every caller (the REST controllers, AI access) goes through the same steps: Config::save() records
 * the history entry, turning the cache on sets it up, and every stored page is purged.
 */
final class SettingsService
{
    /**
     * Validation rules of POST /settings (the screen's normal save).
     *
     * @return array<string, string>
     */
    public static function rules(): array
    {
        return [
            'enabled'  => 'sometimes|boolean',
            'mobile_cache' => 'sometimes|boolean',
            'browser_cache' => 'sometimes|boolean',
            'compression' => 'sometimes|boolean',
            'static_serving' => 'sometimes|boolean',
            'status_header' => 'sometimes|boolean',
            'preload_after_purge' => 'sometimes|boolean',
            'modules' => 'sometimes|array',
            'preload_speed' => 'sometimes|in:' . implode(',', HostLimits::SPEEDS),
            'logged_in_cache' => 'sometimes|boolean',
            'cache_404_feeds' => 'sometimes|boolean',
            'stale_while_revalidate' => 'sometimes|boolean',
            'lifetime' => 'sometimes|integer|in:' . implode(',', Config::LIFETIMES),
            'exclusions'  => 'sometimes|string|max:20000',
            'cookies'  => 'sometimes|string|max:5000',
            'ignored_params' => 'sometimes|string|max:5000',
            'user_agents' => 'sometimes|string|max:5000',
            'purge_urls' => 'sometimes|string|max:10000',
            'lifetime_rules' => 'sometimes|array',
            'label' => 'sometimes|string|max:120',
        ];
    }

    /**
     * Save validated settings (see rules()) the way the screen does.
     *
     * @param array<string, mixed> $data
     * @return array{before: array<string, mixed>, after: array<string, mixed>, check: int|null} `check` is the
     *         history entry the self-check must judge, when the change can break pages.
     */
    public static function save(array $data): array
    {
        // A name for the history entry (a profile switch says "Profile: Safe → Balanced").
        $label = isset($data['label']) && $data['label'] !== '' ? (string) $data['label'] : null;
        unset($data['label']);

        $before = Config::get();
        $after  = Config::save($data, $label);

        if ($after['enabled'] && !$before['enabled']) {
            PageCache::setup();
        }
        // New lifetime or exclusions apply to every page, and "off" empties the cache.
        Purger::all();

        $undoable = SelfCheck::needed($before, $after) ? Snapshots::undoable() : null;

        return ['before' => $before, 'after' => $after, 'check' => $undoable === null ? null : $undoable['id']];
    }

    /**
     * Replace the settings as a whole (Restore from the history, import from a file, factory reset): one
     * history entry, the cache set up when it was turned on, and every stored page purged.
     *
     * @param array<string, mixed> $settings
     * @return array{before: array<string, mixed>, after: array<string, mixed>, check: int|null} As save().
     */
    public static function replace(array $settings, string $label): array
    {
        $before = Config::get();
        $after  = Config::restore($settings);
        Snapshots::record($before, $after, $label);

        if ($after['enabled'] && !$before['enabled']) {
            PageCache::setup();
        }
        Purger::all();

        $undoable = $before !== $after && SelfCheck::needed($before, $after) ? Snapshots::undoable() : null;

        return ['before' => $before, 'after' => $after, 'check' => $undoable === null ? null : $undoable['id']];
    }

    /**
     * Undo the newest change (the navbar's Undo button).
     *
     * @return array<string, mixed>|null The settings now, or null when there is nothing to undo.
     */
    public static function undo(): ?array
    {
        $before = Snapshots::undo();
        if ($before === null) {
            return null;
        }

        $wasEnabled = Config::get()['enabled'];
        $settings   = Config::restore($before);

        if ($settings['enabled'] && !$wasEnabled) {
            PageCache::setup();
        }
        Purger::all();

        return $settings;
    }

    /**
     * Safe Mode on or off (the gear menu switch). False when wp-config.php forces it on.
     */
    public static function safeMode(bool $on): bool
    {
        if (SafeMode::source() === SafeMode::SOURCE_CONSTANT) {
            return false;
        }

        Config::save(['safe_mode' => $on]);
        // Cached pages hold the optimised HTML; rebuild them with the new mode.
        Purger::all();

        return true;
    }

    /**
     * Switch to a profile: one history entry, Undo works.
     *
     * @return array{before: array<string, mixed>, after: array<string, mixed>}|null Null for an unknown profile.
     */
    public static function switchProfile(string $id): ?array
    {
        $before = Config::get();
        $after  = Service::switchTo($id);
        if ($after === null) {
            return null;
        }
        if ($after['enabled'] && !$before['enabled']) {
            PageCache::setup();
        }
        Purger::all();

        return ['before' => $before, 'after' => $after];
    }
}
