<?php

namespace SoftminalCache\App\Debug;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Files;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The debug log: a short record of what the cache did and why, for Tools → Debug log.
 *
 * It does nothing until an administrator switches it on, and it switches itself off after a day, so
 * it can never fill a disk. Only the WordPress side is recorded (a stored copy is served before
 * WordPress starts, so a HIT cannot be logged cheaply). Nothing personal goes in: only the path of
 * a page (never its query string, and long token-like parts are hidden), never cookies, addresses
 * or user names.
 *
 * Lines are `timestamp TAB kind TAB path TAB detail`.
 *
 * @phpstan-type Entry array{ts: int, kind: string, path: string, detail: string}
 */
final class Log
{
    const OPTION    = 'softminal_cache_debug';
    const WINDOW    = DAY_IN_SECONDS;
    const MAX_LINES = 200;
    const MAX_BYTES = 65536;
    const KINDS     = ['HIT', 'MISS', 'BYPASS', 'STORE', 'PURGE', 'CHECK'];

    private static ?bool $on = null;

    /** What this request's page is (for the admin-only footer comment). */
    private static string $status = '';

    /** While a post's purge is counted: how many pages went. */
    private static ?int $group = null;

    public function init(): void
    {
        add_action('wp_footer', [self::class, 'footer'], 99999);
    }

    // ---------------------------------------------------------------------------------------
    // Plain helpers
    // ---------------------------------------------------------------------------------------

    /** Make a piece of text safe for one log field: no control characters, a limited length. */
    public static function clean(string $text, int $max): string
    {
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text);

        return mb_substr(trim($text), 0, $max);
    }

    /**
     * The path of a page for the log: no query string, no long token-like segments.
     */
    public static function cleanPath(string $uri): string
    {
        $path = self::clean((string) strtok($uri, '?#'), 200);
        if ($path === '') {
            return '/';
        }
        $parts = explode('/', $path);
        foreach ($parts as $index => $part) {
            if (preg_match('/^[A-Za-z0-9_-]{24,}$/', $part) === 1) {
                $parts[$index] = '*';
            }
        }

        return mb_substr(implode('/', $parts), 0, 120);
    }

    public static function line(int $ts, string $kind, string $path, string $detail = ''): string
    {
        $kind = in_array($kind, self::KINDS, true) ? $kind : 'MISS';

        return $ts . "\t" . $kind . "\t" . self::clean($path, 120) . "\t" . self::clean($detail, 120) . "\n";
    }

    /**
     * @return Entry|null
     */
    public static function parse(string $line): ?array
    {
        $parts = explode("\t", rtrim($line, "\r\n"), 4);
        if (count($parts) < 3 || !ctype_digit($parts[0]) || !in_array($parts[1], self::KINDS, true)) {
            return null;
        }

        return ['ts' => (int) $parts[0], 'kind' => $parts[1], 'path' => $parts[2], 'detail' => $parts[3] ?? ''];
    }

    /** Keep only the newest lines. */
    public static function trim(string $content, int $max = self::MAX_LINES): string
    {
        $lines = array_values(array_filter(explode("\n", $content), static fn(string $line): bool => $line !== ''));
        if (count($lines) <= $max) {
            return $content;
        }

        return implode("\n", array_slice($lines, -$max)) . "\n";
    }

    /**
     * The newest entries first.
     *
     * @return list<Entry>
     */
    public static function entries(string $content, int $limit): array
    {
        $entries = [];
        foreach (array_reverse(explode("\n", $content)) as $line) {
            $entry = self::parse($line);
            if ($entry !== null) {
                $entries[] = $entry;
                if (count($entries) >= $limit) {
                    break;
                }
            }
        }

        return $entries;
    }

    /** A plain-text version for the Download button, oldest first. */
    public static function text(string $content): string
    {
        $out = '';
        foreach (array_reverse(self::entries($content, self::MAX_LINES)) as $entry) {
            $out .= gmdate('Y-m-d H:i:s', $entry['ts']) . ' UTC  ' . str_pad($entry['kind'], 6) . '  ' . $entry['path'] . ($entry['detail'] !== '' ? '  ' . $entry['detail'] : '') . "\n";
        }

        return $out;
    }

    // ---------------------------------------------------------------------------------------
    // Switch
    // ---------------------------------------------------------------------------------------

    /**
     * @return array{on: bool, until: int}
     */
    public static function state(): array
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $until  = (int) ($stored['until'] ?? 0);

        return ['on' => !empty($stored['on']) && $until > time(), 'until' => $until];
    }

    public static function enabled(): bool
    {
        if (self::$on === null) {
            self::$on = self::state()['on'];
        }

        return self::$on;
    }

    public static function setEnabled(bool $on): void
    {
        update_option(self::OPTION, ['on' => $on, 'until' => $on ? time() + self::WINDOW : 0], false);
        self::$on = $on;
    }

    /** Forget what was read in this request (tests). */
    public static function flush(): void
    {
        self::$on     = null;
        self::$status = '';
        self::$group  = null;
    }

    // ---------------------------------------------------------------------------------------
    // Writing
    // ---------------------------------------------------------------------------------------

    public static function file(): string
    {
        return Config::root() . 'logs/debug.log.php';
    }

    /** First line of the log file: a web server that reaches it runs this and sends nothing. */
    const GUARD = '<?php exit; // Softminal Cache debug log: data, not code';

    /** The content with the guard line first and nowhere else. */
    public static function guarded(string $content): string
    {
        return self::GUARD . "\n" . ltrim(self::unguarded($content), "\n");
    }

    /** The content without guard lines. */
    public static function unguarded(string $content): string
    {
        return (string) preg_replace('/^<\?php[^\n]*\n?/m', '', $content);
    }

    /** Record one thing. Does nothing unless the log is on. */
    public static function write(string $kind, string $path, string $detail = ''): void
    {
        if (!self::enabled()) {
            return;
        }

        $file = self::file();
        if (!is_dir(dirname($file)) && !Files::ensureDir(dirname($file))) {
            return;
        }
        if (!is_file($file) && !Files::write($file, self::GUARD . "\n")) {
            return;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- An append to the plugin's own log file, kept short below
        file_put_contents($file, self::line(time(), $kind, $path, $detail), FILE_APPEND | LOCK_EX);

        if ((int) @filesize($file) > self::MAX_BYTES) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The file may have just been removed
            $content = file_get_contents($file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Our own log file
            if (is_string($content)) {
                Files::write($file, self::guarded(self::trim(self::unguarded($content))));
            }
        }
    }

    /** A page request that WordPress is building: a MISS (it will be stored) or a BYPASS (with the reason). */
    public static function request(string $kind, string $detail = ''): void
    {
        self::$status = $detail === '' ? $kind : $kind . ': ' . $detail;
        if (self::enabled()) {
            self::write($kind, self::requestPath(), $detail);
        }
    }

    /** The page just built was stored. */
    public static function stored(): void
    {
        if (self::enabled()) {
            self::write('STORE', self::requestPath(), 'stored');
        }
    }

    /** Everything was purged. */
    public static function purgedAll(): void
    {
        self::write('PURGE', '*', 'everything');
    }

    /** Start counting the pages one change purges (a post and the pages that list it). */
    public static function beginPurge(): void
    {
        self::$group = 0;
    }

    /** A page was purged: counted inside a group, written on its own outside one. */
    public static function purgedUrl(string $url): void
    {
        if (self::$group !== null) {
            ++self::$group;

            return;
        }
        self::write('PURGE', self::cleanPath((string) wp_parse_url($url, PHP_URL_PATH)), 'page');
    }

    /** End the group: one line for the change. */
    public static function endPurge(string $label): void
    {
        $count       = (int) self::$group;
        self::$group = null;
        self::write('PURGE', $label, $count . ' URLs');
    }

    /**
     * The self-check finished.
     *
     * @param array<string, mixed> $result
     */
    public static function check(array $result): void
    {
        if (!self::enabled()) {
            return;
        }
        $problems = isset($result['problems']) && is_array($result['problems']) ? array_values($result['problems']) : [];
        $detail   = !empty($result['ok']) ? 'passed' : 'failed: ' . (string) ($problems[0] ?? 'JS error') . (!empty($result['reverted']) ? ' → reverted' : '');
        self::write('CHECK', (string) ($result['label'] ?? ''), $detail);
    }

    /** A comment at the end of the page, for administrators only, while the log is on. */
    public static function footer(): void
    {
        if (!self::enabled() || self::$status === '' || !current_user_can('manage_options')) {
            return;
        }
        echo "\n<!-- Softminal Cache: " . esc_html(self::$status) . ' · ' . esc_html(timer_stop(0, 3)) . " s -->\n";
    }

    /**
     * What the screen shows.
     *
     * @return array{on: bool, until: int, lines: list<Entry>}
     */
    public static function view(int $limit = 40): array
    {
        return self::state() + ['lines' => self::entries(self::content(), $limit)];
    }

    /** The whole log as text. */
    public static function download(): string
    {
        return self::text(self::content());
    }

    private static function content(): string
    {
        $content = is_file(self::file()) ? file_get_contents(self::file()) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Our own log file

        return is_string($content) ? self::unguarded($content) : '';
    }

    private static function requestPath(): string
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Only the path is kept, cleaned by cleanPath()
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';

        return self::cleanPath($uri);
    }
}
