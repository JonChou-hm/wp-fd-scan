<?php

namespace SoftminalCache\App\Ai\Handlers;

use SoftminalCache\App\Ai\Approvals;
use SoftminalCache\App\Ai\Outcome;
use SoftminalCache\App\Ai\Review;
use SoftminalCache\App\Ai\SettingsGuide;
use SoftminalCache\App\Ai\ToolError;
use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Purger;
use SoftminalCache\App\Cache\SettingsService;
use SoftminalCache\App\Cache\Snapshots;
use SoftminalCache\App\Check\SelfCheck;
use SoftminalCache\App\Database\Cleaner;
use SoftminalCache\App\Database\Settings as DatabaseSettings;
use SoftminalCache\App\Database\Tables;
use SoftminalCache\App\Import\Importer;
use SoftminalCache\App\ObjectCache\ObjectCache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The tools that always need the owner's approval in wp-admin (G15 step 4), plus get_approval.
 *
 * Each has a review (run before anything happens: checks the arguments, puts them in one fixed form,
 * and works out in plain words what would happen, with dry-run counts) and a handler (runs only after
 * the Runner claimed an approved request). Both use the services the admin screens use; nothing here
 * deletes or changes anything on its own.
 *
 * @phpstan-import-type Who from Approvals
 */
final class ApprovalTools
{
    /** How long one approved run may work, in seconds (the screen calls again; an approval runs once). */
    const RUN_SECONDS = 20.0;

    // ---------------------------------------------------------------------------------------
    // clean_database
    // ---------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $args
     */
    public static function reviewClean(array $args): Review
    {
        $given = is_array($args['kinds'] ?? null) ? $args['kinds'] : [];
        $types = Cleaner::cleanTypes($given);
        if ($types === [] || count($types) !== count(array_unique(array_map('strval', $given)))) {
            throw new ToolError('Name at least one kind to clean: ' . implode(', ', Cleaner::TYPES) . '.'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }
        $keep   = isset($args['keep']) ? (int) $args['keep'] : DatabaseSettings::get()['keep'];
        $labels = self::cleanLabels();
        $total  = 0;
        $parts  = [];
        $counts = [];
        foreach (Cleaner::summary($keep) as $item) {
            if (!in_array($item['id'], $types, true) || $item['rows'] <= 0) {
                continue;
            }
            $counts[$item['id']] = (int) $item['rows'];
            $total  += $item['rows'];
            $parts[] = sprintf('%s: %s', $labels[$item['id']] ?? $item['id'], number_format_i18n($item['rows']));
        }
        if ($total === 0) {
            throw new ToolError('Nothing to delete: there are no rows of these kinds right now. No request was filed.');
        }

        $summary = sprintf(
            /* translators: 1: number of rows, 2: list of kinds with their counts */
            _n('Delete %1$s row from the database (%2$s)', 'Delete %1$s rows from the database (%2$s)', $total, 'softminal-cache'),
            number_format_i18n($total),
            implode(', ', $parts)
        );
        $details = $parts;
        if (in_array('revisions', $types, true)) {
            /* translators: %d: number of revisions kept per post */
            $details[] = sprintf(__('The newest %d revisions of each post are kept.', 'softminal-cache'), $keep);
        }
        $details[] = __('Deleted rows cannot be brought back. Make a backup first if you are unsure.', 'softminal-cache');

        // The counts the owner saw are part of what the approval is bound to (like settings changes): if
        // more rows match by the time the app runs it (something trashed in the meantime), the approved
        // request no longer matches and a new one, with the new counts, goes to the owner.
        return new Review(['kinds' => $types, 'keep' => $keep, 'rows' => $counts], $summary, $details);
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function cleanDatabase(array $args, bool $approved = false): Outcome
    {
        self::needApproval($approved);
        $types    = Cleaner::cleanTypes($args['kinds'] ?? []);
        $keep     = (int) ($args['keep'] ?? DatabaseSettings::get()['keep']);
        $deadline = microtime(true) + self::RUN_SECONDS;
        $deleted  = [];
        $done     = false;
        while (!$done && microtime(true) < $deadline) {
            $round = Cleaner::run($types, $keep, max(1.0, min(10.0, $deadline - microtime(true))));
            foreach ($round['deleted'] as $type => $rows) {
                $deleted[$type] = ($deleted[$type] ?? 0) + $rows;
            }
            $done = $round['done'];
        }
        $rows = array_sum($deleted);

        $data = ['deleted' => $deleted, 'rows' => $rows, 'finished' => $done];
        if (!$done) {
            $data['note'] = 'Not finished in time; the rest is still there. Ask the owner to finish it on the Database screen, or ask again (a new approval).';
        }

        return new Outcome($data, sprintf(
            /* translators: %s: number of rows */
            _n('Deleted %s row from the database', 'Deleted %s rows from the database', $rows, 'softminal-cache'),
            number_format_i18n($rows)
        ));
    }

    // ---------------------------------------------------------------------------------------
    // run_database_task
    // ---------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $args
     */
    public static function reviewTables(array $args): Review
    {
        self::networkTables();
        $action = ($args['task'] ?? '') === 'innodb' ? 'innodb' : 'optimise';
        $dry    = Tables::dryRun($action);
        if ($dry['tables'] === []) {
            throw new ToolError($action === 'innodb' ? 'Every table already uses InnoDB. Nothing to do; no request was filed.' : 'No table needs optimising. Nothing to do; no request was filed.');
        }
        if ($action === 'innodb' && !$dry['innodb']) {
            throw new ToolError('InnoDB is not available on this database server.');
        }
        $count = count($dry['tables']);
        $names = array_map(static fn(array $row): string => $row['name'], array_slice($dry['tables'], 0, 20));

        if ($action === 'innodb') {
            $summary = sprintf(
                /* translators: %s: number of tables */
                _n('Change %s database table from MyISAM to InnoDB', 'Change %s database tables from MyISAM to InnoDB', $count, 'softminal-cache'),
                number_format_i18n($count)
            );
            $note = __('Each table is locked while it changes. Large tables can take a while. Make a backup first.', 'softminal-cache');
        } else {
            $summary = sprintf(
                /* translators: 1: number of tables, 2: amount of space, e.g. "3 MB" */
                _n('Optimise %1$s database table (frees about %2$s)', 'Optimise %1$s database tables (frees about %2$s)', $count, 'softminal-cache'),
                number_format_i18n($count),
                size_format($dry['reclaim'])
            );
            $note = __('Tables are locked for a moment while they are optimised.', 'softminal-cache');
        }

        return new Review(['task' => $action], $summary, array_merge($names, [$note]));
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function runTables(array $args, bool $approved = false): Outcome
    {
        self::needApproval($approved);
        self::networkTables();
        $action   = ($args['task'] ?? '') === 'innodb' ? 'innodb' : 'optimise';
        $deadline = microtime(true) + self::RUN_SECONDS;
        $after    = '';
        $done     = [];
        $errors   = [];
        $finished = false;
        while (!$finished && microtime(true) < $deadline) {
            $round    = Tables::run($action, $after);
            $done     = array_merge($done, $round['done']);
            $errors   = array_merge($errors, $round['errors']);
            $finished = $round['finished'];
            if ($round['next'] === $after) {
                break; // Nothing moved on: stop instead of asking again forever.
            }
            $after = $round['next'];
        }

        $data = ['task' => $action, 'done' => $done, 'errors' => $errors, 'finished' => $finished];
        if (!$finished) {
            $data['note'] = 'Not finished in time. Ask the owner to finish it on the Database screen, or ask again (a new approval).';
        }

        return new Outcome($data, sprintf(
            /* translators: %s: number of tables */
            _n('%s database table done', '%s database tables done', count($done), 'softminal-cache'),
            number_format_i18n(count($done))
        ));
    }

    // ---------------------------------------------------------------------------------------
    // restore_snapshot
    // ---------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $args
     */
    public static function reviewRestore(array $args): Review
    {
        $entry   = self::snapshot($args);
        $changes = self::restoreChanges($entry);
        if ($changes === []) {
            throw new ToolError('Nothing would change: the settings are already like that. No request was filed.');
        }
        // Every setting that would change, the ones that always need approval first; a restore too
        // big to show in full is refused, never cut short.
        $details = ChangeTools::lines($changes, sprintf('Restoring this entry would change %%d settings, more than the %d the site owner can review at once, so it cannot be asked for here. Ask the owner to restore it in Tools → Settings history instead.', ChangeTools::REVIEW_MAX_LINES));

        return new Review(['history_id' => $entry['id'], ChangeTools::EFFECT => ChangeTools::digest($changes)], sprintf(
            /* translators: 1: history entry number, 2: name of that change */
            __('Put back the settings from history entry %1$d (%2$s)', 'softminal-cache'),
            $entry['id'],
            $entry['label']
        ), $details);
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function restoreSnapshot(array $args, bool $approved = false): Outcome
    {
        self::needApproval($approved);
        $entry = self::snapshot($args);
        ChangeTools::checkBinding(
            isset($args[ChangeTools::EFFECT]) && is_string($args[ChangeTools::EFFECT]) ? $args[ChangeTools::EFFECT] : null,
            ChangeTools::digest(self::restoreChanges($entry)),
            'The settings changed since the owner approved this restore, so it would not change what the owner saw. Nothing was changed. Call restore_snapshot again to send the owner a new request.'
        );

        /* translators: %s: name of a history entry, e.g. "Defer JS turned on" */
        $label = sprintf(__('Restored: %s', 'softminal-cache'), $entry['label']);

        return ChangeTools::save(static fn(): array => SettingsService::replace($entry['after'], $label));
    }

    /**
     * What restoring a history entry would change, as Config::restore() would store it.
     *
     * @param array{id: int, label: string, after: array<string, mixed>} $entry
     * @return list<array{setting: string, before: mixed, after: mixed, may_break?: string}>
     */
    private static function restoreChanges(array $entry): array
    {
        return SettingsGuide::changes(Config::get(), Config::previewRestore($entry['after']));
    }

    // ---------------------------------------------------------------------------------------
    // import_settings
    // ---------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $args
     */
    public static function reviewImport(array $args): Review
    {
        $source = (string) ($args['source'] ?? '');
        $found  = null;
        foreach (Importer::detect() as $item) {
            if ($item['id'] === $source) {
                $found = $item;
            }
        }
        if ($found === null) {
            throw new ToolError('No settings from that plugin were found on this site. No request was filed.');
        }
        if ($found['imported'] === []) {
            throw new ToolError('That plugin has no settings that Softminal Cache can take over. No request was filed.');
        }
        $details = $found['imported'];
        if ($found['skipped'] !== []) {
            /* translators: %s: list of settings that are not taken over */
            $details[] = sprintf(__('Not taken over: %s', 'softminal-cache'), implode(', ', $found['skipped']));
        }

        return new Review(['source' => $source], sprintf(
            /* translators: %s: name of another plugin, e.g. WP Rocket */
            __('Take over the settings from %s', 'softminal-cache'),
            $found['name']
        ), $details);
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function importSettings(array $args, bool $approved = false): Outcome
    {
        self::needApproval($approved);
        $source = (string) ($args['source'] ?? '');

        return ChangeTools::save(static function () use ($source): array {
            $before = Config::get();
            $result = Importer::run($source);
            if ($result === null) {
                throw new ToolError('No settings from that plugin were found on this site.');
            }
            // The pages in the cache were built with the old settings (as Tools → Import does).
            Purger::all();
            $after    = Config::get();
            $undoable = $before !== $after && SelfCheck::needed($before, $after) ? Snapshots::undoable() : null;

            return ['before' => $before, 'after' => $after, 'check' => $undoable === null ? null : $undoable['id']];
        });
    }

    // ---------------------------------------------------------------------------------------
    // object_cache
    // ---------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $args
     */
    public static function reviewObjectCache(array $args): Review
    {
        $on = !empty($args['on']);
        if (!ObjectCache::mayManage()) {
            throw new ToolError('The object cache serves every site of the network, so only a network admin can change it.');
        }
        $ours = ObjectCache::dropInStatus() === 'ours';
        if ($on && $ours) {
            throw new ToolError('The object cache is already on. No request was filed.');
        }
        if (!$on && !$ours) {
            throw new ToolError('The object cache is already off. No request was filed.');
        }
        if (!$on) {
            return new Review(['on' => false], __('Turn off the Redis object cache', 'softminal-cache'), [__('Pages work as before, without the extra speed from Redis.', 'softminal-cache')]);
        }
        $blocker = ObjectCache::blocker();
        if ($blocker !== null) {
            throw new ToolError(wp_strip_all_tags($blocker)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }
        $settings = ObjectCache::effective(ObjectCache::settings());
        $server   = $settings['socket'] !== '' ? $settings['socket'] : $settings['host'] . ':' . $settings['port'];

        return new Review(['on' => true], sprintf(
            /* translators: %s: Redis server, e.g. 127.0.0.1:6379 */
            __('Turn on the Redis object cache (server %s)', 'softminal-cache'),
            $server
        ), [__('Adds wp-content/object-cache.php. The connection is tested first; it is not turned on if Redis does not answer.', 'softminal-cache')]);
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function objectCache(array $args, bool $approved = false): Outcome
    {
        self::needApproval($approved);
        $on    = !empty($args['on']);
        $reply = $on ? ObjectCache::enable() : ObjectCache::disable();
        if (!$reply['ok']) {
            throw new ToolError('The object cache was not changed: ' . wp_strip_all_tags((string) ($reply['error'] ?? ''))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }

        return new Outcome(['on' => $on, 'drop_in' => ObjectCache::dropInStatus()], $on ? __('Object cache turned on', 'softminal-cache') : __('Object cache turned off', 'softminal-cache'));
    }

    // ---------------------------------------------------------------------------------------
    // get_approval
    // ---------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $args
     * @param Who                  $who
     */
    public static function getApproval(array $args, bool $approved, array $who, ?Approvals $approvals = null): Outcome
    {
        unset($approved);
        $approvals = $approvals ?? Approvals::instance();
        $request   = $approvals->forApp($who, (int) ($args['request_id'] ?? 0));
        if ($request === null) {
            throw new ToolError('There is no request with that request_id from this connection.');
        }

        /* translators: 1: request number, 2: its status, e.g. waiting */
        return new Outcome($approvals->describe($request), sprintf(__('Request %1$d: %2$s', 'softminal-cache'), $request['id'], $request['status']));
    }

    // ---------------------------------------------------------------------------------------

    /**
     * What each kind of leftover is called (as on the Database screen).
     *
     * @return array<string, string>
     */
    public static function cleanLabels(): array
    {
        return [
            'revisions'                 => __('Post revisions', 'softminal-cache'),
            'auto_drafts'               => __('Auto-drafts', 'softminal-cache'),
            'trashed_posts'             => __('Trashed posts and pages', 'softminal-cache'),
            'spam_comments'             => __('Spam comments', 'softminal-cache'),
            'trashed_comments'          => __('Trashed comments', 'softminal-cache'),
            'transients'                => __('Expired temporary data', 'softminal-cache'),
            'orphan_meta'               => __('Leftover post data', 'softminal-cache'),
            'orphan_commentmeta'        => __('Leftover comment data', 'softminal-cache'),
            'orphan_usermeta'           => __('Leftover user data', 'softminal-cache'),
            'orphan_termmeta'           => __('Leftover category and tag data', 'softminal-cache'),
            'orphan_term_relationships' => __('Leftover category and tag links', 'softminal-cache'),
            'pingbacks'                 => __('Pingbacks and trackbacks', 'softminal-cache'),
        ];
    }

    /** A handler that is reached without an approval refuses: only the Runner, after a claim, may run it. */
    private static function needApproval(bool $approved): void
    {
        if (!$approved) {
            throw new ToolError('This needs the owner\'s approval first.');
        }
    }

    /** Changing table engines or locking tables on a network is a network administrator's call (as the screen). */
    private static function networkTables(): void
    {
        if (is_multisite() && !current_user_can('manage_network_options')) {
            throw new ToolError('Only a network administrator can change tables on a network.');
        }
    }

    /**
     * @param array<string, mixed> $args
     * @return array{id: int, label: string, after: array<string, mixed>}
     */
    private static function snapshot(array $args): array
    {
        $entry = Snapshots::find((int) ($args['history_id'] ?? 0));
        if ($entry === null || $entry['after'] === []) {
            throw new ToolError('There is no settings history entry with that history_id. Read get_history for the ids.');
        }

        return $entry;
    }
}
