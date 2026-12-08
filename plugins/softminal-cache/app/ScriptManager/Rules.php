<?php

namespace SoftminalCache\App\ScriptManager;

use SoftminalCache\App\Rewriter\ExclusionList;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Script Manager rules: which script or style file loads where. Pure logic, no WordPress calls.
 *
 * A rule says where a file is still allowed to load. A file with no rule loads everywhere, as before.
 *
 *  - `never`      the file does not load on any page.
 *  - `only`       it loads only on pages matching one of `pages`.
 *  - `logged_in`  it loads only for logged-in users.
 *
 * A page pattern is `@home`, `@shop`, `~regular expression` (tested against the path and query),
 * or plain text that must be part of the path and query.
 *
 * @phpstan-type Rule array{handle: string, type: string, load: string, pages: list<string>}
 * @phpstan-type Context array{path: string, loggedIn: bool, home: bool, shop: bool}
 */
final class Rules
{
    const TYPES = ['js', 'css'];
    const LOADS = ['never', 'only', 'logged_in'];

    const MAX_RULES = 200;
    const MAX_PAGES = 10;

    /** Files that must always load: the admin bar, and scripts most other files depend on. */
    const PROTECTED = ['jquery', 'jquery-core', 'jquery-migrate', 'admin-bar', 'wp-hooks', 'wp-i18n'];

    /**
     * Clean submitted rules: only known fields, safe handles, valid patterns, one rule per file.
     *
     * @param mixed $input
     * @return list<Rule>
     */
    public static function sanitize($input): array
    {
        $kept = [];
        foreach (is_array($input) ? $input : [] as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $handle = isset($rule['handle']) && is_string($rule['handle']) ? trim($rule['handle']) : '';
            $type   = isset($rule['type']) && is_string($rule['type']) ? $rule['type'] : '';
            $load   = isset($rule['load']) && is_string($rule['load']) ? $rule['load'] : '';
            if (preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $handle) !== 1
                || !in_array($type, self::TYPES, true)
                || !in_array($load, self::LOADS, true)
                || in_array($handle, self::PROTECTED, true)
            ) {
                continue;
            }

            $pages = $load === 'only' ? self::cleanPages($rule['pages'] ?? []) : [];
            if ($load === 'only' && $pages === []) {
                $load = 'never';
            }
            $kept[$type . ':' . $handle] = ['handle' => $handle, 'type' => $type, 'load' => $load, 'pages' => $pages];
        }

        return array_slice(array_values($kept), 0, self::MAX_RULES);
    }

    /**
     * @param mixed $input A list, or text with patterns separated by lines or commas.
     * @return list<string>
     */
    public static function cleanPages($input): array
    {
        if (is_string($input)) {
            $input = preg_split('/[\r\n,]+/', $input) ?: [];
        }
        $pages = [];
        foreach (ExclusionList::clean($input) as $pattern) {
            if ($pattern[0] === '~' && !self::validRegex(substr($pattern, 1))) {
                continue;
            }
            $pages[] = $pattern;
        }

        return array_slice($pages, 0, self::MAX_PAGES);
    }

    public static function validRegex(string $regex): bool
    {
        return $regex !== '' && @preg_match(self::wrap($regex), '') !== false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Checking a pattern someone typed; a bad one is dropped
    }

    /**
     * Whether any page pattern matches. A pattern that cannot be tested counts as a match, so the file keeps loading.
     *
     * @param list<string> $pages
     * @param Context      $context
     */
    public static function matches(array $pages, array $context): bool
    {
        foreach ($pages as $pattern) {
            if ($pattern === '@home') {
                if ($context['home']) {
                    return true;
                }
            } elseif ($pattern === '@shop') {
                if ($context['shop']) {
                    return true;
                }
            } elseif ($pattern !== '' && $pattern[0] === '~') {
                $found = @preg_match(self::wrap(substr($pattern, 1)), $context['path']); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A bad pattern keeps the file loading
                if ($found === false || $found === 1) {
                    return true;
                }
            } elseif ($pattern !== '' && stripos($context['path'], $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a rule keeps its file off this page.
     *
     * @param Rule    $rule
     * @param Context $context
     */
    public static function blocks(array $rule, array $context): bool
    {
        switch ($rule['load']) {
            case 'never':
                return true;
            case 'logged_in':
                return !$context['loggedIn'];
            default:
                return !self::matches($rule['pages'], $context);
        }
    }

    /**
     * The files to take off this page.
     *
     * A file other files still need is never removed (taking it away would stop them loading too).
     * That is worked out again after each removal, since a removed file no longer needs its own dependencies.
     *
     * @param list<Rule>                  $rules
     * @param string                      $type    'js' or 'css'.
     * @param list<string>                $queued  Files the page asked for.
     * @param array<string, list<string>> $deps    What each known file depends on, by handle.
     * @param Context                     $context
     * @return list<string>
     */
    public static function removals(array $rules, string $type, array $queued, array $deps, array $context): array
    {
        $remove = [];
        foreach ($rules as $rule) {
            if ($rule['type'] === $type && in_array($rule['handle'], $queued, true) && self::blocks($rule, $context)) {
                $remove[$rule['handle']] = true;
            }
        }

        do {
            $changed = false;
            $needed  = self::needed(array_values(array_diff($queued, array_map('strval', array_keys($remove)))), $deps);
            foreach (array_keys($remove) as $handle) {
                if (isset($needed[$handle])) {
                    unset($remove[$handle]);
                    $changed = true;
                }
            }
        } while ($changed);

        return array_map('strval', array_keys($remove));
    }

    /**
     * Every file the given ones need, directly or through others.
     *
     * @param list<string>                $handles
     * @param array<string, list<string>> $deps
     * @return array<string, true>
     */
    public static function needed(array $handles, array $deps): array
    {
        $needed = [];
        $stack  = $handles;
        while ($stack !== []) {
            $handle = array_pop($stack);
            foreach ($deps[$handle] ?? [] as $dep) {
                if (!isset($needed[$dep])) {
                    $needed[$dep] = true;
                    $stack[]      = $dep;
                }
            }
        }

        return $needed;
    }

    /**
     * How many of the given files need this one directly.
     *
     * @param list<string>                $handles
     * @param array<string, list<string>> $deps
     */
    public static function requiredBy(string $handle, array $handles, array $deps): int
    {
        $count = 0;
        foreach ($handles as $other) {
            if ($other !== $handle && in_array($handle, $deps[$other] ?? [], true)) {
                ++$count;
            }
        }

        return $count;
    }

    private static function wrap(string $regex): string
    {
        // A `~` the pattern already escapes stays as it is; a bare one is escaped so it cannot end the pattern.
        return '~' . (string) preg_replace('/(?<!\\\\)~/', '\~', $regex) . '~i';
    }
}
