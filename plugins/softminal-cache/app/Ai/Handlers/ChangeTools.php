<?php

namespace SoftminalCache\App\Ai\Handlers;

use SoftminalCache\App\Ai\Approvals;
use SoftminalCache\App\Ai\Outcome;
use SoftminalCache\App\Ai\Redact;
use SoftminalCache\App\Ai\Review;
use SoftminalCache\App\Ai\SettingsGuide;
use SoftminalCache\App\Ai\ToolError;
use SoftminalCache\App\Audit\Runner;
use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Purger;
use SoftminalCache\App\Cache\SettingsService;
use SoftminalCache\App\Cache\Snapshots;
use SoftminalCache\App\Check\SelfCheck;
use SoftminalCache\App\Core\Modules;
use SoftminalCache\App\Edge\Edge;
use SoftminalCache\App\PageSpeed\PageSpeed;
use SoftminalCache\App\Preload\Preloader;
use SoftminalCache\App\Profiles\Profiles;
use SoftminalCache\Framework\Validation\ValidationException;
use SoftminalCache\Framework\Validation\Validator;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The change tools. Each goes through the same service the admin screen's button uses, so settings
 * changes are recorded in the history (Undo works), every stored page is purged, and the self-check
 * runs after a change that can break pages and switches it back when the site got worse.
 */
final class ChangeTools
{
    /** Google PageSpeed checks an AI app may start per hour (they use the owner's Google quota). */
    const PAGESPEED_PER_HOUR = 10;
    const PAGESPEED_COUNT    = 'softminal_cache_ai_pagespeed';

    /** Times one connection may clear the whole cache per hour (single pages are not limited). */
    const PURGE_ALL_PER_HOUR = 10;
    const PURGE_ALL_COUNT    = 'softminal_cache_ai_purge_';

    /**
     * Settings an AI app may not change on its own: they load code or files from another host, decide
     * which scripts a page loads, or keep personal pages out of the shared cache. A prompt-injected AI could
     * otherwise point every visitor's assets at an attacker's server, or empty the cookie list of a
     * membership site so one member's page is stored and served to everyone (the self-check loads pages as
     * a visitor, so it cannot see that). Reading them is fine (get_settings). A call that touches one files an approval
     * request for the whole call (step 4); it runs only after the owner's Approve in wp-admin.
     * Path => where the owner changes it.
     */
    const AI_BLOCKED = [
        'modules.cdn'                => 'Cache → CDN, Cloudflare and Bunny',
        'modules.hints.preload'      => 'Optimize → JavaScript → Speed hints',
        'modules.hints.preconnect'   => 'Optimize → JavaScript → Speed hints',
        'modules.hints.dns_prefetch' => 'Optimize → JavaScript → Speed hints',
        'modules.script-manager'     => 'Optimize → Script Manager',
        'cookies'                    => 'Cache → Exclusions',
        'exclusions'                 => 'Cache → Exclusions',
    ];

    /**
     * @param array<string, mixed>                       $args
     * @param array{id?: string}|array<string, mixed>    $who The connection (the "clear everything" limit is per connection).
     */
    public static function purge(array $args, bool $approved = false, array $who = []): Outcome
    {
        unset($approved);
        $target = (string) ($args['target'] ?? 'all');
        $edges  = self::edges();
        $data   = ['target' => $target, 'edge_caches' => $edges, 'preload_after' => Config::get()['preload_after_purge']];

        if ($target === 'url') {
            $url = ReadTools::ownUrl((string) ($args['url'] ?? ''));
            Purger::url($url);
            $data['url'] = $url;

            /* translators: %s: page address */
            return new Outcome($data, sprintf(__('Cleared the cache of %s.', 'softminal-cache'), $url));
        }

        if ($target === 'post') {
            $id   = (int) ($args['post_id'] ?? 0);
            $post = $id > 0 ? get_post($id) : null;
            if (!$post instanceof \WP_Post || !is_post_type_viewable($post->post_type) || $post->post_status !== 'publish') {
                throw new ToolError('No published post or page with that post_id.');
            }
            Purger::post($id);
            $data['post_id'] = $id;
            $data['url']     = (string) get_permalink($post);

            /* translators: %d: post ID */
            return new Outcome($data, sprintf(__('Cleared the cache of post %d and the pages that list it.', 'softminal-cache'), $id));
        }

        // Clearing everything makes every visitor wait for rebuilt pages; a looping AI must not keep the site cold.
        $key   = self::PURGE_ALL_COUNT . substr(hash('sha256', (string) ($who['id'] ?? '')), 0, 16);
        $count = (int) get_transient($key);
        if ($count >= self::PURGE_ALL_PER_HOUR) {
            throw new ToolError('The whole cache was cleared ' . self::PURGE_ALL_PER_HOUR . ' times by this connection in the last hour, so it was not cleared again. Clear one page (target "url" or "post") instead, or try again later.'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }
        set_transient($key, $count + 1, HOUR_IN_SECONDS);

        Purger::all();

        return new Outcome($data, __('Cleared the whole cache.', 'softminal-cache'));
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function preload(array $args): Outcome
    {
        $action = (string) ($args['action'] ?? '');
        switch ($action) {
            case 'start':
                Preloader::start();
                break;
            case 'pause':
                Preloader::pause();
                break;
            case 'resume':
                Preloader::resume();
                break;
            case 'stop':
                Preloader::stop();
                break;
            default:
                throw new ToolError('Use start, pause, resume or stop.');
        }

        /* translators: %s: preload action: start, pause, resume or stop */
        return new Outcome(['preload' => Preloader::status()], sprintf(__('Preload: %s.', 'softminal-cache'), $action));
    }

    /**
     * @param array<string, mixed> $args
     * @param bool                 $approved True when the owner approved this exact call (blocked settings).
     */
    public static function updateSettings(array $args, bool $approved = false): Outcome
    {
        $bound = self::takeBinding($args, self::EFFECT);
        unset($args['label']);
        // All or nothing: one blocked setting and nothing in the call is saved without the owner's OK.
        if (!$approved) {
            self::refuseBlocked($args);
        }
        $data    = self::validSettings($args);
        $changes = self::effect($data);
        if ($approved) {
            // Save exactly what the owner saw on the card, or nothing.
            self::checkBinding($bound, self::digest($changes), 'The settings changed since the owner approved this, so the approved change is not what would be saved now. Nothing was changed. Call update_settings again to send the owner a new request.');
        } else {
            self::refuseBlocked(array_fill_keys(self::blockedChanges($changes), true), true);
        }

        return self::save(static fn(): array => SettingsService::save($data));
    }

    /**
     * Before update_settings runs: a call that touches a blocked setting needs the owner's approval for
     * the whole call. Null when it does not (it then runs at once).
     *
     * The owner is shown what the call would really do: the settings as they would be saved (after the
     * same cleaning the save does), compared with the settings now. The approval is bound to that result,
     * so the call only runs while it would still save exactly that.
     *
     * @param array<string, mixed> $args
     */
    public static function reviewSettings(array $args): ?Review
    {
        unset($args['label'], $args[self::EFFECT]);
        // Never file a request that could not be saved anyway.
        $data    = self::validSettings($args);
        $changes = self::effect($data);
        $hits    = array_values(array_unique(array_merge(self::blockedPaths($args), self::blockedChanges($changes))));
        if ($hits === []) {
            return null;
        }
        if ($changes === []) {
            throw new ToolError('Nothing would change: the settings already have these values. No request was filed.');
        }
        $lines = self::lines($changes, sprintf('This change would change %%d settings, more than the %d the site owner can review at once. Send the settings that need the owner\'s approval on their own, and the rest in a separate call.', self::REVIEW_MAX_LINES));

        return new Review($args + [self::EFFECT => self::digest($changes)], sprintf(
            /* translators: %s: list of settings, e.g. "modules.cdn" */
            __('Change settings that need your approval: %s', 'softminal-cache'),
            implode(', ', $hits)
        ), $lines);
    }

    /**
     * Check a settings change the way POST /settings does, and more strictly: no dotted names (a name
     * like "cdn.urls" would look like a nested setting on the owner's card), and no unknown module or
     * field, so everything the owner is shown is something that is saved.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private static function validSettings(array $args): array
    {
        if ($args === []) {
            throw new ToolError('Send at least one setting to change. Read get_settings for the names.');
        }
        self::refuseDottedKeys($args);
        if (isset($args['modules'])) {
            self::checkModules($args['modules']);
        }
        try {
            return Validator::make($args, SettingsService::rules())->validate();
        } catch (ValidationException $error) {
            throw new ToolError('Not saved: ' . (string) $error->firstError()); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }
    }

    /**
     * @param array<mixed> $value
     */
    private static function refuseDottedKeys(array $value, string $prefix = ''): void
    {
        foreach ($value as $key => $item) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (strpos((string) $key, '.') !== false) {
                throw new ToolError(sprintf('Not saved: the name "%s" contains a dot. Send nested settings as nested objects, for example {"modules": {"cdn": {"enabled": true}}}.', mb_substr($path, 0, 120))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
            }
            if (is_array($item)) {
                self::refuseDottedKeys($item, $path);
            }
        }
    }

    /**
     * Every module and every field sent must exist, with the right shape: a list where the setting is a
     * list, a single value where it is one.
     *
     * @param mixed $modules
     */
    private static function checkModules($modules): void
    {
        if (!is_array($modules) || ($modules !== [] && array_keys($modules) === range(0, count($modules) - 1))) {
            throw new ToolError('Not saved: modules must be an object, for example {"js": {"defer": true}}.');
        }
        $known = Modules::defaults();
        foreach ($modules as $id => $fields) {
            if (!isset($known[$id])) {
                throw new ToolError(sprintf('Not saved: there is no module "%s". The modules are: %s.', mb_substr((string) $id, 0, 60), implode(', ', array_keys($known)))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
            }
            if (!is_array($fields) || ($fields !== [] && array_keys($fields) === range(0, count($fields) - 1))) {
                throw new ToolError(sprintf('Not saved: modules.%s must be an object of its settings. Read get_settings for the names.', $id)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
            }
            foreach ($fields as $field => $value) {
                if (!array_key_exists($field, $known[$id])) {
                    throw new ToolError(sprintf('Not saved: modules.%s has no setting "%s". Read get_settings for the names.', $id, mb_substr((string) $field, 0, 60))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
                }
                $isObject = is_array($value) && $value !== [] && array_keys($value) !== range(0, count($value) - 1);
                if (is_array($known[$id][$field]) ? $isObject : is_array($value)) {
                    throw new ToolError(sprintf('Not saved: modules.%s.%s must be %s.', $id, $field, is_array($known[$id][$field]) ? 'a list' : 'a single value')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
                }
            }
        }
    }

    /**
     * What saving this input would really change, worked out without saving: the settings now against
     * the settings as Config::save() would store them.
     *
     * @param array<string, mixed> $data
     * @return list<array{setting: string, before: mixed, after: mixed, may_break?: string}>
     */
    private static function effect(array $data): array
    {
        unset($data['label']);

        return SettingsGuide::changes(Config::get(), Config::preview($data));
    }

    /** Most lines one approval may show; a longer change is refused, never cut short. */
    const REVIEW_MAX_LINES = 20;
    /** Longest value shown on one line; a longer value is refused, never cut short. */
    const REVIEW_MAX_VALUE = 300;

    /** The key in an approved call's arguments that binds it to the change the owner saw. */
    const EFFECT = 'effect';

    /**
     * One line per setting a change would change ("modules.cdn.urls: [] → [\"https://cdn.example\"]"), for
     * the owner to approve. The owner must see the whole change, so nothing is ever cut short: a change
     * with more lines or a longer value than fits is refused, as is a value that would be masked as a
     * secret or that holds invisible characters (which can make text read differently from what it is).
     * Lines for the settings that need approval come first.
     *
     * @param list<array{setting: string, before: mixed, after: mixed, may_break?: string}> $changes From SettingsGuide::changes().
     * @param string                                                                     $tooMany Message when there are too many lines (%d: how many).
     * @return list<string>
     * @throws ToolError When the change cannot be shown to the owner in full.
     */
    public static function lines(array $changes, string $tooMany = ''): array
    {
        $blocked = [];
        $other   = [];
        $seen    = [];
        foreach ($changes as $change) {
            $path = $change['setting'];
            if (isset($seen[$path])) {
                throw new ToolError(sprintf('The setting %s shows up twice in this change, so it cannot be shown to the site owner clearly. Nothing was filed.', mb_substr($path, 0, 120))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
            }
            $seen[$path] = true;
            $shown       = [];
            foreach (['before' => $change['before'], 'after' => $change['after']] as $value) {
                $text = (string) wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if (mb_strlen($text) > self::REVIEW_MAX_VALUE) {
                    throw new ToolError(sprintf('The value for %s is too long to show the site owner in full (over %d characters). Send a shorter value, or ask the owner to make this change in wp-admin.', $path, self::REVIEW_MAX_VALUE)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
                }
                $shown[] = $text;
            }
            $line = $path . ': ' . $shown[0] . ' → ' . $shown[1];
            if (preg_match('/\p{Cf}/u', $line) !== 0) {
                throw new ToolError(sprintf('The value for %s holds invisible characters (such as direction marks or zero-width spaces), so it cannot be shown to the site owner as it really is. Send plain text.', $path)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
            }
            if (Redact::text($line) !== $line) {
                throw new ToolError(sprintf('The value for %s looks like a key or password, so it cannot be sent to the site owner for approval. Keys and passwords are set in wp-admin only.', $path)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
            }
            if (self::isBlocked($path)) {
                $blocked[] = $line;
            } else {
                $other[] = $line;
            }
        }
        $lines = array_merge($blocked, $other);
        if (count($lines) > self::REVIEW_MAX_LINES) {
            $tooMany = $tooMany !== '' ? $tooMany : 'This change would change %d settings, more than the ' . self::REVIEW_MAX_LINES . ' the site owner can review at once.';
            throw new ToolError(sprintf($tooMany, count($lines))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }

        return $lines;
    }

    /** True for a setting path inside one of the AI_BLOCKED settings. */
    public static function isBlocked(string $path): bool
    {
        return self::blockedRoot($path) !== null;
    }

    /** The AI_BLOCKED setting a path is inside, or null. */
    private static function blockedRoot(string $path): ?string
    {
        foreach (array_keys(self::AI_BLOCKED) as $root) {
            if ($path === $root || strpos($path, $root . '.') === 0) {
                return $root;
            }
        }

        return null;
    }

    /**
     * The blocked settings (AI_BLOCKED) among the changes a call would make.
     *
     * @param list<array{setting: string, before: mixed, after: mixed, may_break?: string}> $changes
     * @return list<string>
     */
    public static function blockedChanges(array $changes): array
    {
        $hits = [];
        foreach ($changes as $change) {
            $root = self::blockedRoot($change['setting']);
            if ($root !== null) {
                $hits[] = $root;
            }
        }

        return array_values(array_unique($hits));
    }

    /**
     * A fixed hash of a value (object keys sorted), to bind an approval to what the owner was shown.
     *
     * @param array<mixed> $value
     */
    public static function digest(array $value): string
    {
        return hash('sha256', (string) wp_json_encode(Approvals::canonical($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Take a binding hash out of the arguments.
     *
     * @param array<string, mixed> $args
     */
    private static function takeBinding(array &$args, string $key): ?string
    {
        $bound = isset($args[$key]) && is_string($args[$key]) ? $args[$key] : null;
        unset($args[$key]);

        return $bound;
    }

    /**
     * Refuse an approved call whose binding hash no longer matches what it would do now.
     *
     * @throws ToolError
     */
    public static function checkBinding(?string $bound, string $now, string $message): void
    {
        if ($bound === null || !hash_equals($bound, $now)) {
            throw new ToolError($message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }
    }

    /**
     * The blocked settings (AI_BLOCKED) a change would touch, as dotted paths.
     *
     * @param array<mixed> $patch
     * @return list<string>
     */
    public static function blockedPaths(array $patch, string $prefix = ''): array
    {
        $hits = [];
        foreach ($patch as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            foreach (array_keys(self::AI_BLOCKED) as $blocked) {
                // The blocked setting itself, anything inside it, or a parent that carries it (modules => [cdn => …]).
                if ($path === $blocked || strpos($path, $blocked . '.') === 0) {
                    $hits[] = $blocked;
                    continue 2;
                }
            }
            if (is_array($value)) {
                $hits = array_merge($hits, self::blockedPaths($value, $path));
            }
        }

        return array_values(array_unique($hits));
    }

    /**
     * @param array<mixed> $patch     The call's input, or (with $resolved) blocked root => true.
     * @param bool         $resolved  True when $patch already names the blocked settings.
     */
    private static function refuseBlocked(array $patch, bool $resolved = false): void
    {
        $hits = $resolved ? array_map('strval', array_keys($patch)) : self::blockedPaths($patch);
        if ($hits === []) {
            return;
        }
        $where = array_values(array_unique(array_map(static fn(string $path): string => self::AI_BLOCKED[$path], $hits)));

        $message = 'Not saved (nothing in this call was changed): AI apps cannot change ' . implode(', ', $hits) . ' without the owner\'s approval, because these settings load files or scripts from other hosts, or keep personal pages out of the cache. '
            . 'Ask the owner to change them in wp-admin (Softminal Cache → ' . implode('; ', $where) . ').';

        throw new ToolError($message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
    }

    /**
     * Before apply_fix runs: a fix that would set a blocked setting needs the owner's approval. No audit
     * fix sets one today, so this is null in practice. The approval is bound to the fix's settings patch
     * and to what it would change, so a fix that is different by the time it runs is refused.
     *
     * @param array<string, mixed> $args
     */
    public static function reviewFix(array $args): ?Review
    {
        $id    = (string) ($args['fix_id'] ?? '');
        $found = self::findFix($id);
        $patch = is_array($found['patch'] ?? null) ? $found['patch'] : [];

        return self::reviewPatch($id, (string) ($found['title'] ?? $id), $patch);
    }

    /**
     * The review of one audit fix's settings patch (reviewFix without the audit lookup).
     *
     * @param array<string, mixed> $patch
     */
    public static function reviewPatch(string $id, string $title, array $patch): ?Review
    {
        if ($patch === []) {
            return null;
        }
        $changes = self::effect($patch);
        $hits    = array_values(array_unique(array_merge(self::blockedPaths($patch), self::blockedChanges($changes))));
        if ($hits === []) {
            return null;
        }

        return new Review(['fix_id' => $id, self::PATCH => self::digest($patch), self::EFFECT => self::digest($changes)], sprintf(
            /* translators: 1: name of the audit fix, 2: list of settings */
            __('Apply the audit fix "%1$s", which changes settings that need your approval: %2$s', 'softminal-cache'),
            $title,
            implode(', ', $hits)
        ), self::lines($changes));
    }

    /** The key in an approved apply_fix call that binds it to the fix's settings patch. */
    const PATCH = 'patch';

    /**
     * The open fix with this id from the latest audit.
     *
     * @return array<string, mixed>
     */
    private static function findFix(string $id): array
    {
        $state = Runner::state();
        if ($state['latest'] === null) {
            throw new ToolError('No audit has been run yet. Ask the owner to click "Run audit" on the Softminal Cache Dashboard.');
        }
        $found = null;
        foreach ((array) $state['fixes'] as $fix) {
            if (is_array($fix) && ($fix['id'] ?? '') === $id) {
                $found = $fix;
            }
        }
        if ($found === null) {
            throw new ToolError('There is no open fix with that fix_id. Read get_audit for the open fixes.');
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $args
     * @param bool                 $approved True when the owner approved this exact call (blocked settings).
     */
    public static function applyFix(array $args, bool $approved = false): Outcome
    {
        $id    = (string) ($args['fix_id'] ?? '');
        $found = self::findFix($id);
        $patch = is_array($found['patch'] ?? null) ? $found['patch'] : [];
        if ($patch === []) {
            throw new ToolError('This fix is a step for the owner or the host, not a setting: ' . (string) $found['fix']); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }

        // No audit fix sets these today; if one ever does, it needs the owner's approval first.
        self::checkPatch($args, $patch, $approved);

        // The Fix button: the normal save path with the finding's settings patch.
        $outcome = self::save(static fn(): array => SettingsService::save($patch));
        $outcome->data['fix_id'] = $id;
        if (!empty($found['manual'])) {
            $outcome->data['still_to_do'] = (string) $found['fix'];
        }

        return $outcome;
    }

    /**
     * Before an audit fix's patch is saved: without approval it may not touch a blocked setting; with
     * approval it must be the very patch, with the very effect, that the owner approved.
     *
     * @param array<string, mixed> $args  The call's arguments (an approved one carries the binding hashes).
     * @param array<string, mixed> $patch The fix's settings patch as the audit gives it now.
     * @throws ToolError
     */
    public static function checkPatch(array $args, array $patch, bool $approved): void
    {
        $changes = self::effect($patch);
        if ($approved) {
            $stale = 'This fix is not the same as when the owner approved it (the audit or the settings changed since). Nothing was changed. Call apply_fix again to send the owner a new request.';
            self::checkBinding(isset($args[self::PATCH]) && is_string($args[self::PATCH]) ? $args[self::PATCH] : null, self::digest($patch), $stale);
            self::checkBinding(isset($args[self::EFFECT]) && is_string($args[self::EFFECT]) ? $args[self::EFFECT] : null, self::digest($changes), $stale);

            return;
        }
        self::refuseBlocked($patch);
        self::refuseBlocked(array_fill_keys(self::blockedChanges($changes), true), true);
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function switchProfile(array $args): Outcome
    {
        $id = (string) ($args['profile'] ?? '');
        if (!in_array($id, Profiles::IDS, true)) {
            throw new ToolError('Use safe, balanced or aggressive.');
        }

        return self::save(static function () use ($id): array {
            $switched = SettingsService::switchProfile($id);
            if ($switched === null) {
                throw new ToolError('That profile does not exist.');
            }
            $undoable = SelfCheck::needed($switched['before'], $switched['after']) ? Snapshots::undoable() : null;

            return $switched + ['check' => $undoable === null ? null : $undoable['id']];
        });
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function safeMode(array $args): Outcome
    {
        $on = !empty($args['on']);

        return self::save(static function () use ($on): array {
            $before = Config::get();
            if (!SettingsService::safeMode($on)) {
                throw new ToolError('Safe Mode is forced on in wp-config.php (SOFTMINAL_CACHE_SAFE_MODE), so it cannot be changed here.');
            }

            return ['before' => $before, 'after' => Config::get(), 'check' => null];
        });
    }

    /**
     * Before undo runs: an undo that would change a blocked setting (put back an older CDN address, say)
     * needs the owner's approval, like any other change to it. Bound to the history entry being undone
     * and to what the undo would change.
     *
     * @param array<string, mixed> $args
     */
    public static function reviewUndo(array $args): ?Review
    {
        unset($args);
        $change = Snapshots::undoable();
        if ($change === null) {
            return null; // The handler says there is nothing to undo.
        }
        $changes = SettingsGuide::changes(Config::get(), Config::previewRestore($change['before']));
        $hits    = self::blockedChanges($changes);
        if ($hits === []) {
            return null;
        }
        $lines = self::lines($changes, sprintf('Undoing this would change %%d settings, more than the %d the site owner can review at once. Ask the owner to press Undo in wp-admin instead.', self::REVIEW_MAX_LINES));

        return new Review(['history_id' => $change['id'], self::EFFECT => self::digest($changes)], sprintf(
            /* translators: 1: name of the change that would be undone, 2: list of settings */
            __('Undo "%1$s", which changes settings that need your approval: %2$s', 'softminal-cache'),
            $change['label'],
            implode(', ', $hits)
        ), $lines);
    }

    /**
     * @param array<string, mixed> $args
     * @param bool                 $approved True when the owner approved this exact undo (blocked settings).
     */
    public static function undo(array $args = [], bool $approved = false): Outcome
    {
        $change = Snapshots::undoable();
        if ($change === null) {
            throw new ToolError('There is nothing to undo. Only the newest settings change from the last 24 hours can be undone; older ones are restored by the owner in Tools → Settings history.');
        }
        $changes = SettingsGuide::changes(Config::get(), Config::previewRestore($change['before']));
        if ($approved) {
            $stale = 'The settings history changed since the owner approved this undo, so it would not undo what the owner saw. Nothing was changed. Call undo again to send the owner a new request.';
            if ((int) ($args['history_id'] ?? 0) !== $change['id']) {
                throw new ToolError($stale); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
            }
            self::checkBinding(isset($args[self::EFFECT]) && is_string($args[self::EFFECT]) ? $args[self::EFFECT] : null, self::digest($changes), $stale);
        } else {
            self::refuseBlocked(array_fill_keys(self::blockedChanges($changes), true), true);
        }
        if (SettingsService::undo() === null) {
            throw new ToolError('There is nothing to undo. Only the newest settings change from the last 24 hours can be undone; older ones are restored by the owner in Tools → Settings history.');
        }

        $data = ['undone' => $change['label'], 'history_id' => $change['id']];

        /* translators: %s: name of the change that was undone */
        return new Outcome($data, sprintf(__('Undone: %s', 'softminal-cache'), $change['label']));
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function pagespeed(array $args): Outcome
    {
        $url      = ReadTools::ownUrl(isset($args['url']) && $args['url'] !== '' ? (string) $args['url'] : home_url('/'));
        $strategy = ($args['strategy'] ?? 'mobile') === 'desktop' ? 'desktop' : 'mobile';
        if (PageSpeed::key() === null) {
            throw new ToolError('Google PageSpeed needs the owner\'s free Google API key. Ask the owner to add it on the Dashboard ("Check with Google").');
        }

        $count = (int) get_transient(self::PAGESPEED_COUNT);
        if ($count >= self::PAGESPEED_PER_HOUR) {
            throw new ToolError('Google PageSpeed was asked ' . self::PAGESPEED_PER_HOUR . ' times in the last hour. Try again later.'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }
        set_transient(self::PAGESPEED_COUNT, $count + 1, HOUR_IN_SECONDS);

        $reply = PageSpeed::run($url, $strategy);
        if (!$reply['ok']) {
            throw new ToolError('Google could not test the page: ' . (string) ($reply['error'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }
        $status = PageSpeed::status();
        $result = $status['results'][$strategy] ?? null;

        $score = is_array($result) && isset($result['score']) ? (int) $result['score'] : 0;

        return new Outcome(
            ['url' => $url, 'strategy' => $strategy, 'result' => $result],
            /* translators: 1: page address, 2: phone or desktop, 3: score out of 100 */
            sprintf(__('Google PageSpeed for %1$s (%2$s): %3$d', 'softminal-cache'), $url, $strategy, $score)
        );
    }

    /**
     * Run a settings change, then describe it: what changed, any "May break" notes, the history entry for
     * Undo, and the server's self-check when the change can break pages.
     *
     * @param callable(): array{before: array<string, mixed>, after: array<string, mixed>, check: int|null} $change
     */
    public static function save(callable $change): Outcome
    {
        $newestBefore = self::newestHistoryId();
        $saved        = $change();
        $newest       = self::newestHistoryId();
        $snapshotId   = $newest > $newestBefore ? $newest : null;
        $changes      = SettingsGuide::changes($saved['before'], $saved['after']);

        $data = [
            'changed'    => $changes,
            'history_id' => $snapshotId,
            'can_undo'   => $snapshotId !== null,
        ];
        if ($changes === []) {
            $data['note'] = 'Nothing changed: the settings already had these values.';

            return new Outcome($data, __('Nothing changed.', 'softminal-cache'));
        }

        $label = '';
        foreach (Snapshots::recent(1) as $entry) {
            $label = $snapshotId !== null && $entry['id'] === $snapshotId ? $entry['label'] : '';
        }

        if ($saved['check'] !== null) {
            $data['self_check'] = self::selfCheck($saved['check']);
        }
        $data['next'] = 'Check a page with check_page, and ask the owner to look at the site in a browser. Use undo if anything broke.';

        $summary = $label !== '' ? $label : __('Settings changed', 'softminal-cache');
        if (!empty($data['self_check']['reverted'])) {
            /* translators: %s: name of the change */
            $summary = sprintf(__('%s (switched back by the self-check)', 'softminal-cache'), $summary);
        }

        return new Outcome($data, $summary, $snapshotId);
    }

    /**
     * The server half of the self-check (the browser half needs the admin screen): the homepage and the
     * latest post are loaded as a visitor, and the change is undone when they broke.
     *
     * @return array{ok: bool, reverted: bool, problems: list<string>, note: string}
     */
    private static function selfCheck(int $snapshotId): array
    {
        $start  = SelfCheck::start();
        $result = SelfCheck::finish($snapshotId, $start['token'], []);

        return [
            'ok'       => !empty($result['ok']),
            'reverted' => !empty($result['reverted']),
            'problems' => array_values(array_map('strval', (array) ($result['problems'] ?? []))),
            'note'     => 'The server loaded the homepage and the latest post as a visitor. Errors that only show in a browser are not checked from here.',
        ];
    }

    private static function newestHistoryId(): int
    {
        $recent = Snapshots::recent(1);

        return $recent === [] ? 0 : $recent[0]['id'];
    }

    /**
     * Edge caches that a purge also clears.
     *
     * @return list<string>
     */
    private static function edges(): array
    {
        $edges = [];
        foreach (['cloudflare' => Edge::cloudflareOn(), 'bunny' => Edge::bunnyOn(), 'varnish' => Edge::varnishOn()] as $name => $on) {
            if ($on) {
                $edges[] = $name;
            }
        }

        return $edges;
    }
}
