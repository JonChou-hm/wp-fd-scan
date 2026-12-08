<?php

namespace SoftminalCache\App\Ai;

use SoftminalCache\App\Ai\Handlers\ApprovalTools;
use SoftminalCache\App\Ai\Handlers\ChangeTools;
use SoftminalCache\App\Ai\Handlers\ReadTools;
use SoftminalCache\App\Audit\Findings;
use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Database\Cleaner;
use SoftminalCache\App\Database\Settings as DatabaseSettings;
use SoftminalCache\App\Import\Importer;
use SoftminalCache\App\Preload\HostLimits;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The one list of tools AI apps can use: name, title, what it does, input schema, level and handler.
 * The built-in MCP endpoint and the WordPress abilities (Abilities) both come from this list and call
 * the tools through Runner.
 *
 * Level "read" tools only look. Level "change" tools need a "Read and change" token. Tools marked
 * `settings` change the plugin's settings, so they are refused while a config file manages them.
 * A tool with a `review` needs the owner's approval in wp-admin (always, or, for update_settings and
 * apply_fix, when the call touches a setting in ChangeTools::AI_BLOCKED): see Approvals.
 *
 * Deliberately not here: API keys and passwords, factory reset, uninstall, AI access itself, files, and
 * any "run a command" tool.
 *
 * Text is English: it is read by the AI app, which talks to the owner in their own language.
 *
 * @phpstan-type Annotations array{readOnlyHint: bool, destructiveHint: bool, idempotentHint: bool, openWorldHint: bool}
 * @phpstan-type Tool array{name: string, title: string, description: string, level: string, settings: bool, input: array<string, mixed>, annotations: Annotations, handler: callable, review?: callable|null}
 */
final class Tools
{
    /** Tool names in the MCP list start with this, so they never clash with another server's tools. */
    const PREFIX = 'softminal_cache_';

    /**
     * @return array<string, Tool> By name, without the prefix.
     */
    public static function all(): array
    {
        $none  = self::schema([]);
        $read  = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
        $risky = ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
        $ask   = ' Needs the site owner\'s approval: the first call only files a request and returns status "waiting" with a request_id. Ask the owner to approve it in WordPress → Softminal Cache → AI → Approvals, then call this tool again with exactly the same arguments; it then runs once.';
        $tools = [
            self::tool('get_status', 'Cache status', 'Start here. Is the page cache on and how it serves pages (mode), stored pages, hit rate, preload, Safe Mode, the last settings change and whether it can be undone, the last self-check, and other cache plugins that get in the way.', Tokens::READ, $none, $read, [ReadTools::class, 'status']),
            self::tool('get_settings', 'Settings', 'Every setting with its value, what it does in one line and its "May break" note. Use the names here with update_settings.', Tokens::READ, $none, $read, [ReadTools::class, 'settings']),
            self::tool('check_page', 'Check one page', 'Load one page of this site twice as a logged-out visitor and say whether it was served from the cache (HIT), built (MISS) or skipped on purpose (BYPASS, with the reason), with response times. Only addresses on this site.', Tokens::READ,
                self::schema(['url' => ['type' => 'string', 'description' => 'Full address on this site, or a path like "/shop/".', 'maxLength' => 2000]], ['url']), $read, [ReadTools::class, 'checkPage']),
            self::tool('get_audit', 'Speed audit', 'The latest speed audit from the Dashboard: score, measurements, and the open fixes with their fix_id for apply_fix. The audit itself runs in the owner\'s browser.', Tokens::READ, $none, $read, [ReadTools::class, 'audit']),
            self::tool('get_pagespeed', 'Google PageSpeed results', 'The latest Google PageSpeed results (phone and desktop) for the page tested last.', Tokens::READ, $none, $read, [ReadTools::class, 'pagespeed']),
            self::tool('get_history', 'Settings history', 'Recent settings changes, newest first: what changed, when, and which AI app made it. Only the newest change from the last 24 hours can be undone.', Tokens::READ,
                self::schema(['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'How many entries (default 20).']]), $read, [ReadTools::class, 'history']),
            self::tool('get_database_overview', 'Database overview', 'What a database clean-up would remove (counts only, nothing is deleted), table sizes, heavy autoloaded options and stuck scheduled tasks.', Tokens::READ, $none, $read, [ReadTools::class, 'databaseOverview']),
            self::tool('get_debug_log', 'Debug log', 'The newest lines of the cache\'s debug log (HIT, MISS, BYPASS with reasons, purges), when the owner has it switched on.', Tokens::READ,
                self::schema(['lines' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'How many lines (default 50).']]), $read, [ReadTools::class, 'debugLog']),

            self::tool('purge', 'Clear the cache', 'Clear the saved pages: everything, one address, or one post (with the pages that list it). Connected Cloudflare, Bunny and Varnish are cleared too, as with the normal purge.', Tokens::CHANGE,
                self::schema([
                    'target'  => ['type' => 'string', 'enum' => ['all', 'url', 'post'], 'description' => 'all, url or post.'],
                    'url'     => ['type' => 'string', 'maxLength' => 2000, 'description' => 'With target "url": an address on this site.'],
                    'post_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'With target "post": the post ID.'],
                ], ['target']),
                ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false], [ChangeTools::class, 'purge']),
            self::tool('preload', 'Preload', 'Start, pause, resume or stop building pages in the background (preload).', Tokens::CHANGE,
                self::schema(['action' => ['type' => 'string', 'enum' => ['start', 'pause', 'resume', 'stop']]], ['action']),
                ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false], [ChangeTools::class, 'preload']),
            self::tool('update_settings', 'Change settings', 'Change one or more settings, the same way the settings screen saves them. Send only what changes. Returns what changed and its "May break" notes. The change goes into the settings history and can be undone; after changes that can break pages, the server checks the homepage and the latest post and switches the change back if they broke. Change one thing at a time. Nested settings go in nested objects (never dotted names), and unknown modules or fields are refused. A call that touches the CDN (modules.cdn), the speed hints that name other hosts (modules.hints.preload, preconnect, dns_prefetch), Script Manager rules (modules.script-manager), or the lists that keep personal pages out of the cache (exclusions, cookies) needs the site owner\'s approval for the whole call: it returns status "waiting" with a request_id; ask the owner to approve it in WordPress → Softminal Cache → AI → Approvals, then send the same call again.', Tokens::CHANGE,
                self::settingsSchema(), ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false], [ChangeTools::class, 'updateSettings'], true, [ChangeTools::class, 'reviewSettings']),
            self::tool('apply_fix', 'Apply an audit fix', 'Apply one open fix from get_audit by its fix_id, the same as the Fix button on the Dashboard. Can be undone.', Tokens::CHANGE,
                self::schema(['fix_id' => ['type' => 'string', 'enum' => array_keys(Findings::AREAS)]], ['fix_id']),
                ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false], [ChangeTools::class, 'applyFix'], true, [ChangeTools::class, 'reviewFix']),
            self::tool('switch_profile', 'Switch profile', 'Switch to the Safe, Balanced or Aggressive set of settings. One history entry; can be undone.', Tokens::CHANGE,
                self::schema(['profile' => ['type' => 'string', 'enum' => ['safe', 'balanced', 'aggressive']]], ['profile']),
                ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false], [ChangeTools::class, 'switchProfile'], true),
            self::tool('set_safe_mode', 'Safe Mode', 'Turn Safe Mode on (every file optimisation off, the page cache stays on) or off. Use it when something looks broken.', Tokens::CHANGE,
                self::schema(['on' => ['type' => 'boolean']], ['on']),
                ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false], [ChangeTools::class, 'safeMode'], true),
            self::tool('undo', 'Undo the last change', 'Undo the newest settings change from the last 24 hours, the same as the Undo button. An undo that would change the CDN, the speed hints that name other hosts, Script Manager rules, exclusions or cookies needs the site owner\'s approval: it returns status "waiting" with a request_id; ask the owner to approve it in WordPress → Softminal Cache → AI → Approvals, then call undo again.', Tokens::CHANGE, $none,
                ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false], [ChangeTools::class, 'undo'], true, [ChangeTools::class, 'reviewUndo']),
            self::tool('run_pagespeed', 'Test with Google PageSpeed', 'Ask Google PageSpeed to test one page of this site (phone or desktop). Needs the owner\'s Google API key and uses its quota; at most a few times an hour. Takes up to a minute.', Tokens::CHANGE,
                self::schema([
                    'url'      => ['type' => 'string', 'maxLength' => 2000, 'description' => 'An address on this site (default: the homepage).'],
                    'strategy' => ['type' => 'string', 'enum' => ['mobile', 'desktop'], 'description' => 'Default mobile.'],
                ]),
                ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true], [ChangeTools::class, 'pagespeed']),

            // Need the owner's approval in wp-admin every time (Approvals).
            self::tool('clean_database', 'Clean up the database', 'Delete leftovers from the database, the same as the Database screen\'s clean-up: old post revisions, auto-drafts, trash, spam, expired temporary data (transients), orphaned data. The request shows the owner how many rows of each kind would go (read get_database_overview for the counts first). Deleted rows cannot be brought back.' . $ask, Tokens::CHANGE,
                self::schema([
                    'kinds' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => Cleaner::TYPES], 'description' => 'Which kinds to delete.'],
                    'keep'  => ['type' => 'integer', 'enum' => DatabaseSettings::KEEP, 'description' => 'Post revisions to keep per post (default: the Database screen\'s setting).'],
                ], ['kinds']),
                $risky, [ApprovalTools::class, 'cleanDatabase'], false, [ApprovalTools::class, 'reviewClean']),
            self::tool('run_database_task', 'Database table upkeep', 'Optimise the site\'s database tables (gives back unused space), or change old MyISAM tables to InnoDB, the same as the Database screen. Tables are locked while they change.' . $ask, Tokens::CHANGE,
                self::schema(['task' => ['type' => 'string', 'enum' => ['optimise', 'innodb'], 'description' => 'optimise, or innodb (MyISAM to InnoDB).']], ['task']),
                $risky, [ApprovalTools::class, 'runTables'], false, [ApprovalTools::class, 'reviewTables']),
            self::tool('restore_snapshot', 'Restore older settings', 'Put back the settings as they were right after one entry of the settings history (get_history gives the history_id), the same as Restore in Tools → Settings history. The request lists every setting that would change. Recorded as a new history entry, so it can be undone.' . $ask, Tokens::CHANGE,
                self::schema(['history_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The history_id from get_history.']], ['history_id']),
                $risky, [ApprovalTools::class, 'restoreSnapshot'], true, [ApprovalTools::class, 'reviewRestore']),
            self::tool('import_settings', 'Import from another cache plugin', 'Take over the settings of another cache or speed plugin found on this site (WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Fastest Cache, WP-Optimize, Autoptimize, Perfmatters), the same as Tools → Import. Can be undone.' . $ask, Tokens::CHANGE,
                self::schema(['source' => ['type' => 'string', 'enum' => Importer::ids()]], ['source']),
                $risky, [ApprovalTools::class, 'importSettings'], true, [ApprovalTools::class, 'reviewImport']),
            self::tool('object_cache', 'Object cache on or off', 'Turn the Redis object cache (wp-content/object-cache.php) on or off, with the connection the owner set on the Cache screen. On a network only a network admin can.' . $ask, Tokens::CHANGE,
                self::schema(['on' => ['type' => 'boolean']], ['on']),
                $risky, [ApprovalTools::class, 'objectCache'], false, [ApprovalTools::class, 'reviewObjectCache']),
            self::tool('get_approval', 'Approval request status', 'Where one of this connection\'s approval requests stands: waiting, approved (call the same tool again with the same arguments), denied, expired, done or failed, with the result.', Tokens::READ,
                self::schema(['request_id' => ['type' => 'integer', 'minimum' => 1]], ['request_id']), $read, [ApprovalTools::class, 'getApproval']),
        ];

        $byName = [];
        foreach ($tools as $tool) {
            $byName[$tool['name']] = $tool;
        }

        return $byName;
    }

    /**
     * A tool by its MCP name (with the prefix) or its short name.
     *
     * @return Tool|null
     */
    public static function find(string $name): ?array
    {
        $short = strpos($name, self::PREFIX) === 0 ? substr($name, strlen(self::PREFIX)) : $name;

        return self::all()[$short] ?? null;
    }

    /** True when a token of this level may use a tool of that level. */
    public static function allowed(string $toolLevel, string $tokenLevel): bool
    {
        return $toolLevel === Tokens::READ || $tokenLevel === Tokens::CHANGE;
    }

    /**
     * Check arguments against a tool's input schema (the small part of JSON Schema the list uses).
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $args
     * @return string|null What is wrong, or null when the arguments fit.
     */
    public static function invalid(array $schema, array $args): ?string
    {
        $properties = isset($schema['properties']) && is_array($schema['properties']) ? $schema['properties'] : [];
        foreach ((array) ($schema['required'] ?? []) as $name) {
            if (!array_key_exists((string) $name, $args)) {
                return 'Missing argument: ' . $name;
            }
        }
        if (isset($schema['minProperties']) && count($args) < (int) $schema['minProperties']) {
            return 'Send at least one argument.';
        }
        foreach ($args as $name => $value) {
            $rule = $properties[$name] ?? null;
            if (!is_array($rule)) {
                return 'Unknown argument: ' . $name;
            }
            $problem = self::invalidValue($rule, $value);
            if ($problem !== null) {
                return 'Argument ' . $name . ': ' . $problem;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $rule
     * @param mixed                $value
     */
    private static function invalidValue(array $rule, $value): ?string
    {
        $type = (string) ($rule['type'] ?? '');
        $fits = [
            'string'  => is_string($value),
            'integer' => is_int($value),
            'boolean' => is_bool($value),
            'object'  => is_array($value) && ($value === [] || array_keys($value) !== range(0, count($value) - 1)),
            'array'   => is_array($value) && ($value === [] || array_keys($value) === range(0, count($value) - 1)),
        ];
        if ($type !== '' && empty($fits[$type])) {
            return 'must be ' . ($type === 'integer' ? 'an integer' : ($type === 'object' || $type === 'array' ? 'an ' . $type : 'a ' . $type)) . '.';
        }
        if (isset($rule['enum']) && is_array($rule['enum']) && !in_array($value, $rule['enum'], true)) {
            return 'must be one of ' . implode(', ', array_map('strval', $rule['enum'])) . '.';
        }
        if (is_int($value) && isset($rule['minimum']) && $value < (int) $rule['minimum']) {
            return 'must be at least ' . (int) $rule['minimum'] . '.';
        }
        if (is_int($value) && isset($rule['maximum']) && $value > (int) $rule['maximum']) {
            return 'must be at most ' . (int) $rule['maximum'] . '.';
        }
        if (is_string($value) && isset($rule['maxLength']) && strlen($value) > (int) $rule['maxLength']) {
            return 'is too long.';
        }

        return null;
    }

    /**
     * update_settings takes what POST /settings takes (SettingsService::rules()), without the history label.
     *
     * @return array<string, mixed>
     */
    private static function settingsSchema(): array
    {
        $flag  = ['type' => 'boolean'];
        $lines = static fn(int $max, string $what): array => ['type' => 'string', 'maxLength' => $max, 'description' => $what . ' One per line; replaces the whole list.'];

        $schema = self::schema([
            'enabled'                => $flag,
            'mobile_cache'           => $flag,
            'browser_cache'          => $flag,
            'compression'            => $flag,
            'status_header'          => $flag,
            'preload_after_purge'    => $flag,
            'logged_in_cache'        => $flag,
            'cache_404_feeds'        => $flag,
            'stale_while_revalidate' => $flag,
            'preload_speed'          => ['type' => 'string', 'enum' => HostLimits::SPEEDS],
            'lifetime'               => ['type' => 'integer', 'enum' => Config::LIFETIMES, 'description' => 'Seconds.'],
            'modules'                => ['type' => 'object', 'description' => 'Module settings as nested objects; only the fields sent change. Example: {"js": {"defer": true}}. See get_settings for the names. cdn, script-manager, and hints preload, preconnect and dns_prefetch need the owner\'s approval (the call returns status "waiting").'],
            'exclusions'             => $lines(20000, 'Addresses never cached. Needs the owner\'s approval.'),
            'cookies'                => $lines(5000, 'Cookie names that mean "never cache". Needs the owner\'s approval.'),
            'ignored_params'         => $lines(5000, 'Query parameters to ignore.'),
            'user_agents'            => $lines(5000, 'Browsers that never get a saved page.'),
            'purge_urls'             => $lines(10000, 'Paths cleared whenever a post changes.'),
            'lifetime_rules'         => ['type' => 'array', 'description' => 'List of {"pattern": "/path/", "lifetime": seconds}; replaces the whole list.'],
        ]);
        $schema['minProperties'] = 1;

        return $schema;
    }

    /**
     * @param array<string, array<string, mixed>> $properties
     * @param list<string>                        $required
     * @return array<string, mixed>
     */
    private static function schema(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties === [] ? new \stdClass() : $properties, 'additionalProperties' => false];
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @param array<string, mixed> $input
     * @param Annotations          $annotations
     * @return Tool
     */
    private static function tool(string $name, string $title, string $description, string $level, array $input, array $annotations, callable $handler, bool $settings = false, ?callable $review = null): array
    {
        return [
            'review'      => $review,
            'name'        => $name,
            'title'       => $title,
            'description' => $description,
            'level'       => $level,
            'settings'    => $settings,
            'input'       => $input,
            'annotations' => $annotations,
            'handler'     => $handler,
        ];
    }
}
