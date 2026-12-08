<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Serve stored pages without PHP (G16): the web server answers cookie-free visitors from a public
 * folder of its own, `{cache root}/static/{host}/{path}/index.html`, and everything else falls through
 * to the drop-in, which works as before.
 *
 * Why a folder of its own and not `pages/`: `pages/` stays deny-all, private copies can never be
 * reached, and when a copy runs out only its static file goes, so "serve the old copy while
 * rebuilding" still works from `pages/`.
 *
 * Rules without files do nothing. So the safe state is always "no files": nothing is written until a
 * probe has proved that this server really sends a file from the folder, and turning the feature off,
 * or anything that makes it unsafe, empties the folder.
 *
 * Only pages built for a visitor with no cookies at all, with no query, for the site's own scheme and
 * its own slash style get a file. Addresses with other characters stay with the drop-in.
 *
 * @phpstan-import-type Settings from Config
 * @phpstan-type Probe array{ok: bool, reason: string, layer: bool}
 */
final class StaticCopies
{
    const FOLDER = 'static';

    const SWEEP_HOOK     = 'softminal_cache_static_sweep';
    const SWEEP_SCHEDULE = 'softminal_cache_quarter_hour';

    /** The folder name of the probe's one-off page. */
    const PROBE_PREFIX = 'softminal-cache-probe-';

    /** One path segment. No dots (so never `..` or a file name) and no percent signs. */
    const SEGMENT = '[A-Za-z0-9_~-]+';

    /** Set while the plugin is being taken down in this request: nothing may be put back. */
    private static bool $stopped = false;

    public static function init(): void
    {
        add_filter('cron_schedules', [self::class, 'schedules']); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Fifteen minutes: the shortest lifetime a rule can set
        add_action(self::SWEEP_HOOK, [self::class, 'sweep']);
        add_action('admin_init', [self::class, 'keepScheduled']);
        // After the page cache's own purge: another cache plugin, or a new address, changes what is safe.
        foreach (['activated_plugin', 'deactivated_plugin', 'update_option_permalink_structure', 'update_option_home', 'update_option_siteurl'] as $hook) {
            add_action($hook, [self::class, 'refresh'], 120, 0); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Core hooks from the list above
        }
    }

    /**
     * @param array<string, mixed> $schedules
     * @return array<string, mixed>
     */
    public static function schedules(array $schedules): array
    {
        $schedules[self::SWEEP_SCHEDULE] = ['interval' => 15 * MINUTE_IN_SECONDS, 'display' => 'Softminal Cache: every 15 minutes'];

        return $schedules;
    }

    public static function refresh(): void
    {
        if (!self::$stopped) {
            self::sync(Config::get());
        }
    }

    /**
     * The plugin is being deactivated. Core fires deactivated_plugin after our teardown, in the same
     * request and with our hooks still on it, and refresh() must not undo the teardown then.
     */
    public static function stop(): void
    {
        self::$stopped = true;
    }

    /** The event can get lost (a cron clean-up plugin, a restored database), and then copies would never run out. */
    public static function keepScheduled(): void
    {
        if (self::active(Config::get())) {
            self::schedule();
        }
    }

    /** The public folder, with a trailing slash. */
    public static function root(): string
    {
        return Config::root() . self::FOLDER . '/';
    }

    /** URL path of the public folder, with a trailing slash; '' when the cache lives outside the web root. */
    public static function urlPath(): string
    {
        $path = ServerRules::cacheUrlPath();

        return $path === '' ? '' : $path . self::FOLDER . '/';
    }

    /** Whether this site's addresses end with a slash, from its permalink structure (plain permalinks only have "/"). */
    public static function slash(): bool
    {
        $structure = (string) get_option('permalink_structure', '');

        return $structure === '' || substr($structure, -1) === '/';
    }

    /** Whether the site's own address is https: only that scheme is served without PHP. */
    public static function https(): bool
    {
        return strtolower((string) wp_parse_url(home_url('/'), PHP_URL_SCHEME)) === 'https';
    }

    /**
     * The addresses this site can serve without PHP. Group 1 is the path without its first slash, as the
     * server rules use it.
     */
    public static function pathPattern(bool $slash): string
    {
        return $slash
            ? '^/((?:' . self::SEGMENT . '/)*)$'
            : '^/((?:' . self::SEGMENT . '(?:/' . self::SEGMENT . ')*)?)$';
    }

    /**
     * Why this cannot run here, or '' when it can. "off" is the owner's choice; every other reason is shown.
     *
     * @param array<string, mixed> $settings
     */
    public static function blocked(array $settings): string
    {
        if (empty($settings['static_serving'])) {
            return 'off';
        }
        if (is_multisite()) {
            return 'multisite';
        }
        if (!PageCache::isActive()) {
            return 'cache-off';
        }
        // A web server rule cannot safely repeat a free-text browser list, so those sites stay with the drop-in.
        if (!empty($settings['user_agents'])) {
            return 'agents';
        }
        if (self::urlPath() === '') {
            return 'outside';
        }
        // The address goes unquoted into an Nginx location, and hosts into both servers' rules: no spaces there.
        if (!self::safeForRules(self::root()) || strpos(self::urlPath(), ' ') !== false || !self::safeForRules(self::urlPath())) {
            return 'path';
        }
        foreach (Config::hosts() as $host) {
            if (preg_match('/^[a-z0-9.-]+(:[0-9]{1,5})?$/', $host) !== 1) {
                return 'path';
            }
        }

        return '';
    }

    /** A path that can stand inside quotes in a server rule. Spaces are fine; anything the rules would read as syntax is not. */
    public static function safeForRules(string $path): bool
    {
        return preg_match('#^[A-Za-z0-9 ._~/-]+$#', $path) === 1;
    }

    /**
     * What the last check proved is tied to these values: when the site moves, it must be proved again.
     * The phone setting is one of them: rules pasted by hand before it was turned on send phones the desktop page.
     */
    public static function signature(): string
    {
        return md5((string) wp_json_encode([Config::hosts(), self::root(), self::urlPath(), self::https(), self::slash(), Config::get()['mobile_cache']]));
    }

    /** @return array{ok: bool, signature: string, at: int, reason: string, layer: bool} */
    public static function state(): array
    {
        $state = Config::state()['static'] ?? [];
        $state = is_array($state) ? $state : [];

        return [
            'ok'        => !empty($state['ok']),
            'signature' => isset($state['signature']) ? (string) $state['signature'] : '',
            'at'        => (int) ($state['at'] ?? 0),
            'reason'    => isset($state['reason']) ? (string) $state['reason'] : '',
            'layer'     => !empty($state['layer']),
        ];
    }

    /**
     * Whether pages are being written to the public folder right now: on, safe here, and proved.
     *
     * @param array<string, mixed> $settings
     */
    public static function active(array $settings): bool
    {
        if (self::blocked($settings) !== '') {
            return false;
        }
        $state = self::state();

        return $state['ok'] && hash_equals($state['signature'], self::signature());
    }

    /**
     * The file for one address, or null when the address cannot be served without PHP.
     */
    public static function fileFor(string $host, string $path): ?string
    {
        if (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(:[0-9]{1,5})?$/', $host) !== 1) {
            return null;
        }
        $trimmed = trim($path, '/');
        if ($trimmed !== '' && preg_match('#^' . self::SEGMENT . '(/' . self::SEGMENT . ')*$#', $trimmed) !== 1) {
            return null;
        }

        return self::root() . str_replace(':', '_', $host) . '/' . ($trimmed === '' ? '' : $trimmed . '/') . 'index.html';
    }

    /**
     * Where the page this request is building should also go, or null when it must stay out of the
     * public folder. A page built for a visitor with any cookie is never a static copy, whatever the
     * cookie is: only what a stranger would get may be served to strangers.
     *
     * @param array<string, mixed> $server  $_SERVER
     * @param array<string, mixed> $cookies $_COOKIE
     * @param array<string, mixed> $runtime Runtime config.
     */
    public static function targetFor(array $server, array $cookies, array $runtime, bool $https, bool $slash): ?string
    {
        if ($cookies !== [] || Rules::wantsMobileCopy($server, $runtime) || Rules::isHttps($server) !== $https) {
            return null;
        }
        if ((string) ($server['QUERY_STRING'] ?? '') !== '' || strpos((string) ($server['REQUEST_URI'] ?? ''), '?') !== false) {
            return null;
        }
        $host = Rules::host($server);
        $path = Rules::path($server);
        if (!in_array($host, (array) ($runtime['hosts'] ?? []), true) || preg_match('#' . self::pathPattern($slash) . '#', $path) !== 1) {
            return null;
        }

        return self::fileFor($host, $path);
    }

    /**
     * Write one copy. The folder's own rules come first: without them the cache root's deny-all answers,
     * if a clean-up tool removed them.
     */
    public static function store(string $file, string $contents): void
    {
        if (!is_file(self::root() . '.htaccess')) {
            self::prepareFolder(Config::get());
        }
        Files::write($file, $contents);
    }

    /** Remove the static copy of one address (and its /page/N/ copies). */
    public static function deleteFor(string $host, string $path, bool $paged): void
    {
        $file = self::fileFor($host, $path === '' ? '/' : $path);
        if ($file === null) {
            return;
        }
        Files::delete($file);
        if ($paged) {
            Files::deleteTree(dirname($file) . '/page');
        }
    }

    /** Empty the public folder. Its own rules stay, so the next copy is served the same way. */
    public static function purgeAll(): void
    {
        foreach ((array) glob(self::root() . '*', GLOB_ONLYDIR) as $dir) {
            Files::deleteTree((string) $dir);
        }
    }

    /**
     * The web server cannot look at a file's age, so copies are removed when they run out. This runs from
     * WP-Cron; see decisions.md for what that means on a site where almost nothing reaches PHP.
     */
    public static function sweep(): void
    {
        $settings = Config::get();
        if (!self::active($settings)) {
            self::sync($settings);

            return;
        }
        if (!is_dir(self::root())) {
            return;
        }

        $runtime = Config::runtime();
        $slash   = self::slash();
        $now     = time();
        foreach ((array) glob(self::root() . '*', GLOB_ONLYDIR) as $hostDir) {
            $hostDir = (string) $hostDir;
            $items   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($hostDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($items as $item) {
                /** @var \SplFileInfo $item */
                if ($item->getFilename() !== 'index.html' || !$item->isFile()) {
                    continue;
                }
                $relative = trim(str_replace('\\', '/', substr(dirname($item->getPathname()), strlen($hostDir))), '/');
                $path     = '/' . $relative . ($slash && $relative !== '' ? '/' : '');
                $lifetime = Rules::lifetimeFor($path, $runtime);
                if ($lifetime > 0 && $item->getMTime() + $lifetime < $now) {
                    Files::delete($item->getPathname());
                }
            }
        }
        Files::pruneEmptyDirs(self::root());
    }

    /**
     * Make the server's state match the settings, after anything that can change them. Never probes: that
     * is check(), which the owner starts. Anything not proved or no longer safe leaves no rule and no file.
     *
     * @param array<string, mixed> $settings
     */
    public static function sync(array $settings): void
    {
        if (empty($settings['static_serving']) && !is_dir(self::root())) {
            return;
        }

        if (!self::active($settings)) {
            ServerRules::removeStaticBlock();
            self::purgeAll();
            wp_clear_scheduled_hook(self::SWEEP_HOOK);
            // Off or unsafe forgets the proof: Undo, an import or a config file cannot bring it back untested.
            if (self::blocked($settings) !== '' && isset(Config::state()['static'])) {
                Config::updateState(['static' => null]);
            }

            return;
        }

        self::prepareFolder($settings);
        if (ServerRules::software() === 'apache') {
            ServerRules::writeStaticBlock(self::apacheLines($settings));
        }
        self::schedule();
    }

    /**
     * The check behind the toggle and the "Check" button: put the rules in place, ask the server for a
     * one-off page that only exists in the public folder, and keep the rules only when it came back.
     *
     * @return array<string, mixed> status()
     */
    public static function check(): array
    {
        $settings = Config::get();
        if (self::blocked($settings) !== '') {
            self::sync($settings);

            return self::status();
        }

        self::prepareFolder($settings);
        $wrote = ServerRules::software() === 'apache' && ServerRules::writeStaticBlock(self::apacheLines($settings));
        $probe = self::probe();

        self::record($probe['ok'], $probe['reason'], $probe['layer']);
        if (!$probe['ok']) {
            if ($wrote) {
                ServerRules::removeStaticBlock();
            }
            self::purgeAll();
            wp_clear_scheduled_hook(self::SWEEP_HOOK);

            return self::status();
        }

        self::schedule();
        // Copies already stored in pages/ are served by the drop-in and never reach Store: start over.
        Purger::all();

        return self::status();
    }

    /**
     * Ask the server, as a visitor with no cookies, for a page that only exists as a file in the public folder.
     *
     * @return Probe
     */
    public static function probe(): array
    {
        $token = bin2hex(random_bytes(16));
        $name  = self::PROBE_PREFIX . substr($token, 0, 12);
        $url   = home_url('/' . $name . (self::slash() ? '/' : ''));
        $host  = Config::hosts()[0] ?? '';
        $file  = self::fileFor($host, (string) wp_parse_url($url, PHP_URL_PATH));
        if ($file === null) {
            return ['ok' => false, 'reason' => 'path', 'layer' => false];
        }
        if (!Files::write($file, '<!-- ' . $token . " -->\n")) {
            return ['ok' => false, 'reason' => 'not-writable', 'layer' => false];
        }

        $args = [
            'timeout'     => 15,
            'redirection' => 0,
            'sslverify'   => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter
            'headers'     => ['Accept' => 'text/html'],
            'cookies'     => [],
        ];
        $response = wp_remote_get($url, $args);
        // With ALTERNATE_WP_CRON, WordPress may answer a first visit with a redirect to run cron.
        if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) >= 300 && (int) wp_remote_retrieve_response_code($response) < 400) {
            $response = wp_remote_get($url, $args);
        }
        // With separate phone copies, the rules must also keep phones out of this folder.
        $phone = null;
        if (!is_wp_error($response) && Config::get()['mobile_cache']) {
            $phone = wp_remote_get($url, ['user-agent' => 'Mozilla/5.0 (iPhone) Mobile Safari'] + $args);
        }
        Files::deleteTree(dirname($file));

        if (is_wp_error($response)) {
            return ['ok' => false, 'reason' => 'unreachable', 'layer' => false];
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status >= 500) {
            return ['ok' => false, 'reason' => 'server-error', 'layer' => false];
        }
        if ($status !== 200 || strpos((string) wp_remote_retrieve_body($response), $token) === false) {
            return ['ok' => false, 'reason' => 'not-served', 'layer' => false];
        }

        if ($phone !== null && !is_wp_error($phone) && strpos((string) wp_remote_retrieve_body($phone), $token) !== false) {
            return ['ok' => false, 'reason' => 'phone-rules', 'layer' => false];
        }

        return ['ok' => true, 'reason' => '', 'layer' => wp_remote_retrieve_header($response, 'x-softminal-layer') === 'static'];
    }

    /**
     * What the screen shows.
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $settings = Config::get();
        $state    = self::state();
        $blocked  = self::blocked($settings);
        $apache   = ServerRules::software() === 'apache';

        return [
            'active'    => self::active($settings),
            'blocked'   => $blocked === 'off' ? '' : $blocked,
            'failure'   => $state['ok'] ? '' : $state['reason'],
            'checkedAt' => $state['at'],
            'stale'     => $state['ok'] && !hash_equals($state['signature'], self::signature()),
            'layer'     => $state['layer'],
            'automatic' => $apache && ServerRules::canWrite(),
            'apacheRules' => $blocked === '' ? implode("\n", self::wrapped(self::apacheLines($settings))) : '',
        ];
    }

    /**
     * The block with its markers, for someone who pastes it by hand.
     *
     * @param list<string> $lines
     * @return list<string>
     */
    private static function wrapped(array $lines): array
    {
        return array_merge(['# BEGIN ' . ServerRules::STATIC_MARKER], $lines, ['# END ' . ServerRules::STATIC_MARKER]);
    }

    /**
     * The .htaccess lines: above WordPress's own block, one rule set per host. Each condition is something
     * the drop-in would also check; whatever does not fit falls through to it.
     *
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    public static function apacheLines(array $settings): array
    {
        $slash = self::slash();
        $file  = ($slash ? '%1' : '%1/') . 'index.html';

        $lines = [
            '# Softminal Cache: stored pages, sent by the web server without PHP. Generated; change it in the plugin.',
            '<IfModule mod_rewrite.c>',
            'RewriteEngine On',
        ];
        foreach (Config::hosts() as $host) {
            $folder = str_replace(':', '_', $host);

            $lines[] = 'RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$';
            $lines[] = 'RewriteCond %{QUERY_STRING} ^$';
            $lines[] = 'RewriteCond %{HTTP:Cookie} ^$';
            $lines[] = 'RewriteCond %{HTTP:X-Softminal-Rebuild} ^$';
            $lines[] = 'RewriteCond %{HTTPS} ' . (self::https() ? '=on' : '!=on');
            if (!empty($settings['mobile_cache'])) {
                // Phones have their own copy, which only the drop-in can pick. Mirrors Rules::isMobile(), on the safe side.
                $lines[] = 'RewriteCond %{HTTP:Sec-CH-UA-Mobile} !=?1';
                $lines[] = 'RewriteCond %{HTTP_USER_AGENT} "!(' . implode('|', array_map(static fn(string $marker): string => preg_quote($marker, '#'), Rules::MOBILE_MARKERS)) . ')"';
            }
            $lines[] = 'RewriteCond %{HTTP_HOST} ^' . preg_quote($host, '#') . '$ [NC]';
            // Without the folder's own rules the cache root's deny-all would answer: leave the visit to the drop-in.
            $lines[] = 'RewriteCond "' . self::root() . '.htaccess" -f';
            // The last condition with a group, so %1 below is the path.
            $lines[] = 'RewriteCond %{REQUEST_URI} ' . self::pathPattern($slash);
            $lines[] = 'RewriteCond "' . self::root() . $folder . '/' . $file . '" -f';
            $lines[] = 'RewriteRule ^ "' . self::urlPath() . $folder . '/' . $file . '" [L]';
        }
        $lines[] = '</IfModule>';

        return $lines;
    }

    /**
     * The same for Nginx: to paste into the server { } block, above its location blocks.
     *
     * @param array<string, mixed> $settings
     */
    public static function nginxRules(array $settings): string
    {
        $url = self::urlPath();
        if ($url === '' || self::blocked($settings) !== '') {
            return '';
        }
        $slash = self::slash();

        $out = "# Serve stored pages without PHP. Put this above your location blocks.\n"
            . "set \$smc_skip \"\";\nset \$smc_folder \"\";\nset \$smc_file \"\";\n"
            . "if (\$request_method !~ ^(GET|HEAD)\$) { set \$smc_skip 1; }\n"
            . "if (\$args != \"\") { set \$smc_skip 1; }\n"
            . "if (\$http_cookie != \"\") { set \$smc_skip 1; }\n"
            . "if (\$http_x_softminal_rebuild != \"\") { set \$smc_skip 1; }\n"
            . 'if ($scheme ' . (self::https() ? '!=' : '=') . " \"https\") { set \$smc_skip 1; }\n";
        if (!empty($settings['mobile_cache'])) {
            $out .= "if (\$http_sec_ch_ua_mobile = \"?1\") { set \$smc_skip 1; }\n"
                . 'if ($http_user_agent ~ "' . implode('|', Rules::MOBILE_MARKERS) . "\") { set \$smc_skip 1; }\n";
        }
        $out .= 'if ($uri !~ "' . self::pathPattern($slash) . "\") { set \$smc_skip 1; }\n";
        foreach (Config::hosts() as $host) {
            $out .= 'if ($http_host = "' . $host . '") { set $smc_folder "' . str_replace(':', '_', $host) . "\"; }\n";
        }
        $out .= "if (\$smc_folder = \"\") { set \$smc_skip 1; }\n"
            . 'if ($smc_skip = "") { set $smc_file "' . $url . '${smc_folder}${uri}' . ($slash ? '' : '/') . "index.html\"; }\n"
            . "if (-f \$document_root\$smc_file) { rewrite ^ \$smc_file last; }\n"
            . 'location ^~ ' . $url . " {\n    internal;\n    charset " . strtolower(self::charset()) . ";\n"
            . "    add_header Cache-Control \"no-cache\";\n";
        foreach (self::headers($settings) as $name => $value) {
            $out .= '    add_header ' . $name . ' "' . $value . "\";\n";
        }

        return $out . "}\n";
    }

    /**
     * Headers a static copy is sent with, as far as they depend on the settings. The same as Server::send().
     *
     * @param array<string, mixed> $settings
     * @return array<string, string>
     */
    private static function headers(array $settings): array
    {
        $headers = [];
        if (!array_key_exists('status_header', $settings) || !empty($settings['status_header'])) {
            $headers['X-Softminal-Cache'] = 'HIT';
            $headers['X-Softminal-Layer'] = 'static';
        }
        $vary = [];
        if (!empty($settings['mobile_cache'])) {
            $vary[] = 'User-Agent, Sec-CH-UA-Mobile';
        }
        if (!empty($settings['logged_in_cache'])) {
            $vary[] = 'Cookie';
        }
        if ($vary !== []) {
            $headers['Vary'] = implode(', ', $vary);
        }

        return $headers;
    }

    private static function charset(): string
    {
        $charset = (string) get_option('blog_charset', 'UTF-8');

        return preg_match('/^[A-Za-z0-9_-]+$/', $charset) === 1 ? $charset : 'UTF-8';
    }

    /**
     * The .htaccess inside the public folder: opens it (the cache root above it is deny-all) and sets the
     * headers. Headers sit in a module check, so a server without mod_headers still serves the page.
     *
     * @param array<string, mixed> $settings
     */
    public static function folderRules(array $settings): string
    {
        $lines = [
            '# Softminal Cache: pages for visitors with no cookies. Generated; change it in the plugin.',
            '<IfModule mod_authz_core.c>',
            'Require all granted',
            '</IfModule>',
            '<IfModule !mod_authz_core.c>',
            'Order allow,deny',
            'Allow from all',
            '</IfModule>',
            '<IfModule mod_headers.c>',
            'Header set Content-Type "text/html; charset=' . self::charset() . '"',
            'Header set Cache-Control "no-cache"',
        ];
        foreach (self::headers($settings) as $name => $value) {
            // Append for Vary: mod_deflate adds its own Accept-Encoding, which "set" could overwrite.
            $lines[] = 'Header ' . ($name === 'Vary' ? 'append' : 'set') . ' ' . $name . ' "' . $value . '"';
        }
        $lines[] = '</IfModule>';

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<string, mixed> $settings
     */
    private static function prepareFolder(array $settings): void
    {
        if (!Files::ensureDir(self::root(), false)) {
            return;
        }
        $file  = self::root() . '.htaccess';
        $rules = self::folderRules($settings);
        if (!is_file($file) || (string) file_get_contents($file) !== $rules) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Our own file in the cache folder
            Files::write($file, $rules);
        }
    }

    private static function schedule(): void
    {
        if (!wp_next_scheduled(self::SWEEP_HOOK)) {
            wp_schedule_event(time() + 15 * MINUTE_IN_SECONDS, self::SWEEP_SCHEDULE, self::SWEEP_HOOK);
        }
    }

    private static function record(bool $ok, string $reason, bool $layer): void
    {
        Config::updateState(['static' => ['ok' => $ok, 'signature' => self::signature(), 'at' => time(), 'reason' => $reason, 'layer' => $layer]]);
    }
}
