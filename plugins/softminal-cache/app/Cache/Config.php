<?php

namespace SoftminalCache\App\Cache;

use SoftminalCache\App\Admin\AdminBarRoles;
use SoftminalCache\App\Cdn\Cdn;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Modules;
use SoftminalCache\App\Images\Gravatar;
use SoftminalCache\App\Preload\HostLimits;
use SoftminalCache\App\Rewriter\Assets;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings (one versioned option) and the runtime config file the drop-in reads.
 *
 * @phpstan-type Settings array{version: int, enabled: bool, safe_mode: bool, mobile_cache: bool, stale_while_revalidate: bool, cache_404_feeds: bool, logged_in_cache: bool, browser_cache: bool, compression: bool, static_serving: bool, status_header: bool, preload_after_purge: bool, preload_speed: string, modules: array<string, array<string, mixed>>, lifetime: int, exclusions: list<string>, cookies: list<string>, ignored_params: list<string>, user_agents: list<string>, lifetime_rules: list<array{pattern: string, lifetime: int}>, purge_urls: list<string>, admin_bar_roles: list<string>}
 */
final class Config
{
    const OPTION = 'softminal_cache_settings';
    const STATE_OPTION = 'softminal_cache_state';

    /** Allowed "Keep pages for" values, in seconds. */
    const LIFETIMES = [3600, 10800, 21600, 36000, 86400, 172800, 604800];

    /** Lifetimes a rule for some pages may use: the usual ones plus shorter ones for pages that change often. */
    const RULE_LIFETIMES = [900, 1800, 3600, 10800, 21600, 36000, 86400, 172800, 604800];

    /** Most lifetime rules, extra addresses to clear and browser names kept. */
    const MAX_RULES = 20;
    const MAX_PURGE_URLS = 30;
    const MAX_AGENTS = 30;

    /** @return Settings */
    public static function defaults(): array
    {
        return [
            'version'        => 1,
            'enabled'        => true,
            'safe_mode'      => false,
            'mobile_cache'   => false,
            'stale_while_revalidate' => false,
            'cache_404_feeds' => false,
            'logged_in_cache' => false,
            'browser_cache'  => false,
            'compression'    => false,
            'static_serving' => false,
            'status_header'  => true,
            'preload_after_purge' => false,
            'preload_speed'  => 'auto',
            'modules'        => Modules::defaults(),
            'lifetime'       => 36000,
            'exclusions'     => [],
            'cookies'        => [],
            'ignored_params' => Rules::IGNORED_QUERY,
            'user_agents'    => [],
            'lifetime_rules' => [],
            'purge_urls'     => [],
            // Roles (besides administrators) that see the Purge menu in the admin bar; see AdminBar.
            'admin_bar_roles' => [],
        ];
    }

    /**
     * Settings for a brand-new install: the safe defaults of the plan, which include the
     * browser-cache and compression rules. Upgrades keep them off until someone turns them on,
     * because turning them on edits the site's .htaccess.
     *
     * @return Settings
     */
    public static function fresh(): array
    {
        return ['browser_cache' => true, 'compression' => true, 'preload_after_purge' => true, 'modules' => Modules::fresh()] + self::defaults();
    }

    /** @return Settings */
    public static function get(): array
    {
        $stored = get_option(self::OPTION, []);

        // A valid softminal-cache.json lays its values over the stored ones (see ConfigFile).
        return self::sanitize(ConfigFile::apply(is_array($stored) ? $stored : []));
    }

    /**
     * @param array<string, mixed> $input
     * @return Settings
     */
    public static function sanitize(array $input): array
    {
        $settings = self::defaults();

        if (array_key_exists('enabled', $input)) {
            $settings['enabled'] = (bool) filter_var($input['enabled'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('safe_mode', $input)) {
            $settings['safe_mode'] = (bool) filter_var($input['safe_mode'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('mobile_cache', $input)) {
            $settings['mobile_cache'] = (bool) filter_var($input['mobile_cache'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('stale_while_revalidate', $input)) {
            $settings['stale_while_revalidate'] = (bool) filter_var($input['stale_while_revalidate'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('cache_404_feeds', $input)) {
            $settings['cache_404_feeds'] = (bool) filter_var($input['cache_404_feeds'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('logged_in_cache', $input)) {
            $settings['logged_in_cache'] = (bool) filter_var($input['logged_in_cache'], FILTER_VALIDATE_BOOLEAN);
        }

        foreach (['browser_cache', 'compression', 'status_header', 'static_serving'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $settings[$flag] = (bool) filter_var($input[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }

        if (array_key_exists('preload_after_purge', $input)) {
            $settings['preload_after_purge'] = (bool) filter_var($input['preload_after_purge'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($input['preload_speed']) && in_array($input['preload_speed'], HostLimits::SPEEDS, true)) {
            $settings['preload_speed'] = (string) $input['preload_speed'];
        }

        // Each module owns its section; see Modules::sanitize().
        $stored = isset($input['modules']) && is_array($input['modules']) ? $input['modules'] : [];
        $settings['modules'] = Modules::sanitize($stored);

        $lifetime = isset($input['lifetime']) ? (int) $input['lifetime'] : $settings['lifetime'];
        $settings['lifetime'] = in_array($lifetime, self::LIFETIMES, true) ? $lifetime : $settings['lifetime'];

        $lines = $input['exclusions'] ?? [];
        if (is_string($lines)) {
            $lines = preg_split('/\R/', $lines) ?: [];
        }
        $settings['exclusions'] = self::sanitizeExclusions(is_array($lines) ? $lines : []);

        if (array_key_exists('cookies', $input)) {
            $settings['cookies'] = self::sanitizeNames(self::lines($input['cookies']), '#^[A-Za-z0-9_.-]+$#', false);
        }
        if (array_key_exists('ignored_params', $input)) {
            $settings['ignored_params'] = self::sanitizeNames(self::lines($input['ignored_params']), '#^[a-z0-9_.-]+$#', true);
        }
        if (array_key_exists('user_agents', $input)) {
            $settings['user_agents'] = self::sanitizeAgents(self::lines($input['user_agents']));
        }
        if (array_key_exists('lifetime_rules', $input)) {
            $settings['lifetime_rules'] = self::sanitizeLifetimeRules($input['lifetime_rules']);
        }
        if (array_key_exists('purge_urls', $input)) {
            $settings['purge_urls'] = self::sanitizePurgeUrls(self::lines($input['purge_urls']));
        }
        if (array_key_exists('admin_bar_roles', $input)) {
            $settings['admin_bar_roles'] = AdminBarRoles::sanitize(self::lines($input['admin_bar_roles']));
        }

        return $settings;
    }

    /**
     * Parts of a browser's name (user agent): printable text, compared without case.
     *
     * @param array<int|string, mixed> $lines
     * @return list<string>
     */
    public static function sanitizeAgents(array $lines): array
    {
        $clean = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if (strlen($line) < 2 || strlen($line) > 80 || !preg_match('#^[\x20-\x7E]+$#', $line)) {
                continue;
            }
            $clean[strtolower($line)] = $clean[strtolower($line)] ?? $line;
        }

        return array_slice(array_values($clean), 0, self::MAX_AGENTS);
    }

    /**
     * Lifetime rules: a pattern (as for exclusions) and an allowed lifetime. Broken rows are dropped;
     * the first rule for a pattern wins.
     *
     * @param mixed $rules
     * @return list<array{pattern: string, lifetime: int}>
     */
    public static function sanitizeLifetimeRules($rules): array
    {
        $clean = [];
        foreach (is_array($rules) ? $rules : [] as $rule) {
            if (!is_array($rule) || !isset($rule['pattern'], $rule['lifetime']) || !is_numeric($rule['lifetime'])) {
                continue;
            }
            $pattern  = self::sanitizeExclusions([(string) $rule['pattern']])[0] ?? null;
            $lifetime = (int) $rule['lifetime'];
            if ($pattern === null || !in_array($lifetime, self::RULE_LIFETIMES, true) || isset($clean[$pattern])) {
                continue;
            }
            $clean[$pattern] = ['pattern' => $pattern, 'lifetime' => $lifetime];
        }

        return array_slice(array_values($clean), 0, self::MAX_RULES);
    }

    /**
     * Addresses on this site to clear whenever a post is updated: a path, or a full address whose path
     * is kept. No wildcards: each one is a single page.
     *
     * @param array<int|string, mixed> $lines
     * @return list<string>
     */
    public static function sanitizePurgeUrls(array $lines): array
    {
        $clean = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if (preg_match('#^https?://#i', $line)) {
                $path = wp_parse_url($line, PHP_URL_PATH);
                $line = is_string($path) && $path !== '' ? $path : '/';
            }
            if ($line === '') {
                continue;
            }
            if ($line[0] !== '/') {
                $line = '/' . $line;
            }
            if (strlen($line) > 200 || !preg_match('#^[A-Za-z0-9/_.%-]+$#', $line) || strpos($line, '..') !== false) {
                continue;
            }
            $clean[] = $line;
        }

        return array_slice(array_values(array_unique($clean)), 0, self::MAX_PURGE_URLS);
    }

    /**
     * One URL pattern per entry: a path with `*` as wildcard, or `~` followed by
     * a regular expression. Anything else is dropped.
     *
     * @param array<int|string, mixed> $lines
     * @return list<string>
     */
    public static function sanitizeExclusions(array $lines): array
    {
        $clean = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            if ($line[0] === '~') {
                if (self::validRegex(substr($line, 1))) {
                    $clean[] = $line;
                }
                continue;
            }
            if ($line[0] !== '/') {
                $line = '/' . $line;
            }
            if (strlen($line) > 200 || !preg_match('#^[A-Za-z0-9/_.*%-]+$#', $line)) {
                continue;
            }
            $clean[] = $line;
        }

        return array_slice(array_values(array_unique($clean)), 0, 100);
    }

    /** A regular expression the page cache is willing to run on every request. */
    public static function validRegex(string $body): bool
    {
        if ($body === '' || strlen($body) > 200 || preg_match('/[\\x00-\\x1F]/', $body)) {
            return false;
        }

        return @preg_match(Rules::regex($body), '') !== false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Compile check on admin input; a bad pattern is rejected, not shown as a warning
    }

    /**
     * Names (cookie prefixes, query parameters) one per entry. A trailing `*` is
     * kept for query parameters (`utm_*`) and dropped for cookies.
     *
     * @param array<int|string, mixed> $lines
     * @return list<string>
     */
    public static function sanitizeNames(array $lines, string $allowed, bool $isParam): array
    {
        $clean = [];
        foreach ($lines as $line) {
            $name = trim((string) $line);
            $star = substr($name, -1) === '*';
            $name = $star ? substr($name, 0, -1) : $name;
            $name = $isParam ? strtolower($name) : $name;
            if ($name === '' || strlen($name) > 60 || !preg_match($allowed, $name)) {
                continue;
            }
            // Cookie names always match as a prefix, so their `*` adds nothing; parameters keep it.
            $clean[] = $name . ($star && $isParam ? '*' : '');
        }

        return array_slice(array_values(array_unique($clean)), 0, 60);
    }

    /**
     * @param mixed $value A list, or text with one entry per line.
     * @return array<int|string, mixed>
     */
    private static function lines($value): array
    {
        if (is_string($value)) {
            $value = preg_split('/\R/', $value) ?: [];
        }

        return is_array($value) ? $value : [];
    }

    /**
     * Keys missing from $input keep their stored value, so a partial save
     * (just Safe Mode, say) never resets the rest.
     *
     * @param array<string, mixed> $input
     * @return Settings
     */
    public static function save(array $input, ?string $label = null): array
    {
        $before   = self::get();
        $settings = self::merge($before, $input);
        update_option(self::OPTION, $settings);
        Snapshots::record($before, $settings, $label);
        Assets::sync($before, $settings);
        Gravatar::sync($before, $settings);
        self::writeRuntime();
        ServerRules::sync($settings);
        StaticCopies::sync($settings);

        return $settings;
    }

    /**
     * The settings save() would store for this input, without storing anything: the AI approval card
     * shows the owner this result, never the raw input (see Ai\Handlers\ChangeTools).
     *
     * @param array<string, mixed> $input
     * @return Settings
     */
    public static function preview(array $input): array
    {
        return self::merge(self::get(), $input);
    }

    /**
     * The settings restore() would store, without storing anything.
     *
     * @param array<string, mixed> $settings
     * @return Settings
     */
    public static function previewRestore(array $settings): array
    {
        return self::keepCdnUrls(self::get(), self::sanitize($settings));
    }

    /**
     * Lay a partial save over the stored settings, the one way save() and preview() both do it.
     *
     * @param Settings             $before
     * @param array<string, mixed> $input
     * @return Settings
     */
    private static function merge(array $before, array $input): array
    {
        if (array_key_exists('modules', $input) && !is_array($input['modules'])) {
            unset($input['modules']); // An empty string is not "reset every module".
        }
        foreach ($input as $key => $value) {
            // Null, or an empty string for anything but a list, means "unchanged", never "default".
            if ($value === null || ($value === '' && !in_array($key, ['exclusions', 'cookies', 'ignored_params', 'user_agents', 'purge_urls', 'admin_bar_roles'], true))) {
                unset($input[$key]);
            }
        }
        $merged = array_merge($before, $input);
        if (isset($input['modules']) && is_array($input['modules'])) {
            // Only the modules that were sent change, and only the fields that were sent.
            $merged['modules'] = Modules::sanitize($input['modules'], $before['modules']);
        }

        return self::keepCdnUrls($before, self::sanitize($merged));
    }

    /**
     * Put back settings from the history (Undo / Restore). Not recorded as a new change.
     *
     * @param array<string, mixed> $settings
     * @return Settings
     */
    public static function restore(array $settings): array
    {
        $before   = self::get();
        $settings = self::keepCdnUrls($before, self::sanitize($settings));
        update_option(self::OPTION, $settings);
        Assets::sync($before, $settings);
        Gravatar::sync($before, $settings);
        self::writeRuntime();
        ServerRules::sync($settings);
        StaticCopies::sync($settings);

        return $settings;
    }

    /**
     * The CDN addresses stay as they were when the current user may not change them (see
     * Cdn::mayChangeUrls()), whichever way the change came: the screen, a profile, an import, Undo.
     *
     * @param Settings $before
     * @param Settings $settings
     * @return Settings
     */
    private static function keepCdnUrls(array $before, array $settings): array
    {
        if (!Cdn::mayChangeUrls()) {
            $settings['modules']['cdn']['urls'] = $before['modules']['cdn']['urls'] ?? [];
        }

        return $settings;
    }

    /** Cache root, with a trailing slash. Movable with SOFTMINAL_CACHE_CACHE_DIR in wp-config.php. */
    public static function root(): string
    {
        $root = rtrim(self::networkRoot(), '/');
        // Every site on a network keeps its own copies, so one site's purge never empties another's.
        if (function_exists('is_multisite') && is_multisite() && !is_main_site()) {
            $root .= '/site-' . get_current_blog_id();
        }

        return trailingslashit($root);
    }

    /** The cache folder of the main site, which holds the `site-{id}/` folders of the other network sites. */
    public static function networkRoot(): string
    {
        $root = WP_CONTENT_DIR . '/cache/softminal-cache';
        if (defined('SOFTMINAL_CACHE_CACHE_DIR') && self::safeCustomRoot((string) SOFTMINAL_CACHE_CACHE_DIR)) {
            $root = rtrim((string) SOFTMINAL_CACHE_CACHE_DIR, '/\\');
        }

        return trailingslashit($root);
    }

    /**
     * A custom cache folder may not be, or contain, WordPress itself, wp-content or the uploads: the folder
     * gets a deny-all rule and is emptied on uninstall.
     */
    public static function safeCustomRoot(string $candidate): bool
    {
        $candidate = rtrim($candidate, '/\\');
        // Absolute only: a relative folder would be resolved against whatever the current directory is (cron, CLI, FPM differ).
        if ($candidate === '' || strpos($candidate, "\0") !== false || !preg_match('#^(/|[A-Za-z]:[\\/])#', $candidate)) {
            return false;
        }
        $real = realpath($candidate);
        $candidate = $real !== false ? $real : $candidate;

        $uploads   = function_exists('wp_get_upload_dir') ? (string) wp_get_upload_dir()['basedir'] : '';
        $protected = [rtrim(ABSPATH, '/\\'), rtrim(WP_CONTENT_DIR, '/\\'), rtrim($uploads, '/\\')];
        foreach ($protected as $path) {
            if ($path === '') {
                continue;
            }
            $realPath = realpath($path);
            $path     = $realPath !== false ? $realPath : $path;
            if ($candidate === $path || strpos($path, $candidate . DIRECTORY_SEPARATOR) === 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Hosts this site answers on (home and site URL), lower case with port.
     *
     * @return list<string>
     */
    public static function hosts(): array
    {
        $hosts = [];
        foreach ([home_url(), site_url()] as $url) {
            $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
            $port = wp_parse_url($url, PHP_URL_PORT);
            if ($host !== '') {
                $hosts[] = $port ? $host . ':' . $port : $host;
            }
        }

        return array_values(array_unique($hosts));
    }

    /**
     * Everything the drop-in needs, as plain values.
     *
     * @return array<string, mixed>
     */
    public static function runtime(): array
    {
        $settings = self::get();

        return [
            'enabled'  => $settings['enabled'] && Compat::pageCacheBlocker() === null,
            'lifetime' => $settings['lifetime'],
            'mobile_cache' => $settings['mobile_cache'],
            'stale_while_revalidate' => $settings['stale_while_revalidate'],
            'cache_404_feeds' => $settings['cache_404_feeds'],
            'logged_in_cache' => $settings['logged_in_cache'],
            'login_cookie' => self::loginCookie(),
            'status_header' => $settings['status_header'],
            'exclusions'  => $settings['exclusions'],
            'cookies'  => $settings['cookies'],
            'ignored_params' => $settings['ignored_params'],
            'user_agents' => $settings['user_agents'],
            'lifetime_rules' => $settings['lifetime_rules'],
            'hosts'    => self::hosts(),
            'rebuild_key' => self::rebuildKey(),
            'user_salt' => self::userSalt(),
            'root'     => self::root(),
            'charset'  => (string) get_option('blog_charset', 'UTF-8'),
        ];
    }

    /** One runtime file per site, so network sites keep their own settings. */
    public static function runtimeFile(): string
    {
        return self::root() . (is_multisite() ? 'config-' . get_current_blog_id() . '.php' : 'config.php');
    }

    /** Write the runtime config for the drop-in. */
    public static function writeRuntime(): bool
    {
        if (!Files::ensureDir(self::root())) {
            return false;
        }

        $php = "<?php\n// Softminal Cache runtime settings for the page-cache drop-in. Generated; do not edit.\n"
            . "if (!defined('ABSPATH')) {\n    exit;\n}\n\n"
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Writes plain values (no objects) into a PHP config file
            . 'return ' . var_export(self::runtime(), true) . ";\n";

        return Files::write(self::runtimeFile(), $php);
    }

    /**
     * Name of WordPress's logged-in cookie, which the drop-in needs to find a user's own copies
     * before WordPress (and its cookie constants) has loaded.
     */
    public static function loginCookie(): string
    {
        if (defined('LOGGED_IN_COOKIE')) {
            return (string) LOGGED_IN_COOKIE;
        }

        return 'wordpress_logged_in_' . md5((string) get_option('siteurl'));
    }

    /**
     * Secret that lets Revalidator's own request through the drop-in. Made once, kept in
     * the site's state and mirrored into the runtime file the drop-in reads.
     */
    /**
     * Secret that private logged-in copies are keyed with, derived from WordPress's logged_in key and salt
     * (never the salt itself). Rotating the salts changes it, so a cookie revoked that way finds no copies.
     */
    public static function userSalt(): string
    {
        return hash_hmac('sha256', 'softminal-cache user copies', wp_salt('logged_in'));
    }

    public static function rebuildKey(): string
    {
        $key = self::state()['rebuild_key'] ?? '';
        if (!is_string($key) || strlen($key) < 32) {
            $key = wp_generate_password(40, false);
            self::updateState(['rebuild_key' => $key]);
        }

        return $key;
    }

    /** @return array<string, mixed> */
    public static function state(): array
    {
        $state = get_option(self::STATE_OPTION, []);

        return is_array($state) ? $state : [];
    }

    /** @param array<string, mixed> $changes */
    public static function updateState(array $changes): void
    {
        update_option(self::STATE_OPTION, array_merge(self::state(), $changes), false);
    }
}
