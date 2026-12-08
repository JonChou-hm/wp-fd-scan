<?php

/**
 * Decides whether the Builderius plugin whose main file is passed in may boot on this
 * request. Returns a closure taking that file and answering true or false.
 *
 * Every Builderius plugin carries its own copy of this file, and only one of them may run:
 * two would declare the same classes. When two are active, WordPress still loads both main
 * files, in alphabetical order of their folders, so the decision cannot rest on which one
 * loads first. And since both copies of this file are included on such a request, it
 * declares nothing — no function, class or constant until the one that marks the winner —
 * or the second include would be a fatal redeclaration.
 *
 * Nothing here names a plugin. Each describes itself in its main file's header:
 *
 *   Edition:      its tier, e.g. `pro`
 *   Edition Rank: where that tier stands; a higher tier includes everything a lower one has
 *   Replaces:     the plugins from before the split into tiers that it supersedes,
 *                 comma-separated main files (they have no `Edition` header)
 *
 * and records itself in the `builderius_plugins` option whenever it runs or is activated,
 * which is how the others find it without reading every active plugin's header.
 *
 * The rules, in order:
 *  1. Activating a Builderius plugin is choosing that tier: every other one is deactivated,
 *     higher or lower. Except right after a tier switch: WordPress may re-activate the
 *     plugin the site has just left, and that must not switch the new tier off. Rule 4 then
 *     deactivates the old one on its next load. "Right after" is an hour: the old plugin
 *     stays installed, and activating it later is a choice like any other.
 *  2. A plugin this one replaces that is still active is deactivated, and nothing boots on
 *     this request: its code may already be loaded. The next request runs this plugin
 *     alone. A plain page request is sent straight to it, so that no visitor gets the page
 *     the old plugin would have served on its own.
 *  3. If another Builderius plugin already booted on this request — the request that
 *     activates a second one — this one stays out of it.
 *  4. If a higher-ranked Builderius plugin is active as well, it runs and this one
 *     deactivates itself.
 */

return static function (string $pluginFile): bool {
    $self = plugin_basename($pluginFile);
    $header = static function (string $file): array {
        $data = get_file_data($file, [
            'name' => 'Plugin Name',
            'edition' => 'Edition',
            'rank' => 'Edition Rank',
            'replaces' => 'Replaces',
        ]);

        return [
            'name' => (string) $data['name'],
            'edition' => (string) $data['edition'],
            'rank' => (int) $data['rank'],
            'replaces' => array_values(array_filter(array_map('trim', explode(',', (string) $data['replaces'])))),
        ];
    };
    $me = $header($pluginFile);
    $selfName = $me['name'] !== '' ? $me['name'] : $self;

    $registry = static fn(): array => (array) get_option('builderius_plugins', []);
    $register = static function () use ($self, $me, $registry): void {
        $entry = ['name' => $me['name'], 'edition' => $me['edition'], 'rank' => $me['rank']];
        $plugins = $registry();
        $known = array_filter(
            $plugins,
            static fn($plugin) => $plugin === $self || is_file(WP_PLUGIN_DIR . '/' . $plugin),
            ARRAY_FILTER_USE_KEY
        );
        if (($known[$self] ?? null) !== $entry || count($known) !== count($plugins)) {
            $known[$self] = $entry;
            update_option('builderius_plugins', $known);
        }
    };
    $deactivate = static function (array $plugins): void {
        if (!function_exists('deactivate_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        deactivate_plugins($plugins, true);
    };
    $notice = static function (string $message): void {
        $print = static function () use ($message): void {
            if (current_user_can('activate_plugins')) {
                printf('<div class="notice notice-warning"><p>%s</p></div>', esc_html($message));
            }
        };
        add_action('admin_notices', $print);
        add_action('network_admin_notices', $print);
    };
    $activePlugins = static function (): array {
        $active = (array) get_option('active_plugins', []);
        if (is_multisite()) {
            $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
        }

        return $active;
    };

    // 1.
    register_activation_hook($pluginFile, static function () use ($self, $me, $register, $registry, $deactivate): void {
        $register();
        $switch = get_option('builderius_tier_switch');
        if (is_array($switch) && ($switch['from'] ?? null) === $self && ($switch['state'] ?? null) === 'switched'
            && time() - (int) ($switch['time'] ?? 0) < 3600
            && in_array($switch['to'] ?? null, (array) get_option('active_plugins', []), true)) {
            return;
        }
        $others = array_merge(array_keys($registry()), $me['replaces']);
        $deactivate(array_values(array_unique(array_diff($others, [$self]))));
    });

    $active = $activePlugins();

    // 2.
    $legacy = [];
    foreach ($me['replaces'] as $plugin) {
        if ($plugin !== $self && in_array($plugin, $active, true)
            && is_file(WP_PLUGIN_DIR . '/' . $plugin) && $header(WP_PLUGIN_DIR . '/' . $plugin)['edition'] === '') {
            $legacy[] = $plugin;
        }
    }
    if (!empty($legacy)) {
        $deactivate($legacy);
        $notice(sprintf(
            '%s replaces %s, which has been deactivated. %s starts on the next page load.',
            $selfName,
            implode(' and ', array_map(static fn($plugin) => $header(WP_PLUGIN_DIR . '/' . $plugin)['name'] ?: $plugin, $legacy)),
            $selfName
        ));

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $isPlainPage = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
            && !wp_doing_ajax() && !wp_doing_cron() && !(defined('WP_CLI') && WP_CLI)
            && !str_contains($uri, '/wp-json/') && !isset($_GET['rest_route'])
            && $uri !== '' && !headers_sent();
        // Only once they are really gone: otherwise every page would redirect to itself.
        if ($isPlainPage && empty(array_intersect($legacy, $activePlugins()))) {
            header('Location: ' . $uri, true, 302);
            exit;
        }

        return false;
    }

    // 3.
    if (defined('BUILDERIUS_LOADED')) {
        return false;
    }

    // 4.
    foreach ($registry() as $plugin => $info) {
        if ($plugin === $self || !in_array($plugin, $active, true) || !is_file(WP_PLUGIN_DIR . '/' . $plugin)) {
            continue;
        }
        $other = $header(WP_PLUGIN_DIR . '/' . $plugin);
        if ($other['edition'] !== '' && $other['rank'] > $me['rank']) {
            $deactivate([$self]);
            $notice(sprintf('%s is active and includes everything in %s, which has been deactivated.', $other['name'], $selfName));

            return false;
        }
    }

    $register();
    define('BUILDERIUS_LOADED', $self);

    return true;
};
