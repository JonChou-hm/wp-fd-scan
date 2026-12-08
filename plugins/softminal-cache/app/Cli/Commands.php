<?php

namespace SoftminalCache\App\Cli;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Snapshots;
use SoftminalCache\App\Tools\Transfer;
use SoftminalCache\App\Cache\ConfigFile;
use SoftminalCache\App\Cache\PageCache;
use SoftminalCache\App\Cache\Purger;
use SoftminalCache\App\Cache\Stats;
use SoftminalCache\App\Core\Modules;
use SoftminalCache\App\Preload\Preloader;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Manage Softminal Cache from the command line.
 *
 * Registered only when WP-CLI is running. Everything here goes through the same code as the
 * admin screen, so the same checks and cleaning apply.
 */
class Commands
{
    /** Longest settings file `settings import` will read. */
    const MAX_IMPORT_BYTES = 65536;

    public function init(): void
    {
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('softminal-cache', self::class);
        }
    }

    // ---------------------------------------------------------------------------------------
    // Plain helpers
    // ---------------------------------------------------------------------------------------

    /**
     * An address given to `purge <url>`, when it is on this site.
     *
     * @param list<string> $hosts Hosts the site answers on.
     */
    public static function siteUrl(string $url, array $hosts): ?string
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || !isset($parts['host']) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');

        return in_array($host, $hosts, true) ? $url : null;
    }

    /**
     * Read a settings file for `settings import`: a regular file of a sensible size holding a JSON object.
     *
     * @return array<string, mixed>|string The cleaned values, or a message saying what is wrong.
     */
    public static function readSettingsFile(string $path)
    {
        if (!is_file($path) || !is_readable($path)) {
            return 'That file can’t be read.';
        }
        if ((int) filesize($path) > self::MAX_IMPORT_BYTES) {
            return 'That file is too large for a settings file.';
        }
        $json = file_get_contents($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file the person running the command named, size-limited above
        $data = is_string($json) ? ConfigFile::parse($json) : null;

        return $data ?? 'That file is not a settings file (a JSON object).';
    }

    // ---------------------------------------------------------------------------------------
    // Commands
    // ---------------------------------------------------------------------------------------

    /**
     * Empty the page cache, all of it or one address.
     *
     * ## OPTIONS
     *
     * [<url>]
     * : Only this address (it must be on this site).
     *
     * ## EXAMPLES
     *
     *     wp softminal-cache purge
     *     wp softminal-cache purge https://example.com/about/
     *
     * @param list<string> $args
     */
    public function purge($args): void
    {
        // `--url` is WP-CLI's own global flag (which site to run on), so the address is positional.
        if (isset($args[0]) && $args[0] !== '') {
            $url = self::siteUrl((string) $args[0], Config::hosts());
            if ($url === null) {
                \WP_CLI::error('That address is not on this site.');
            }
            Purger::url((string) $url);
            \WP_CLI::success('Purged ' . $url);

            return;
        }

        Purger::all();
        \WP_CLI::success('The page cache is empty.');
    }

    /**
     * Fill the page cache from the sitemap.
     *
     * ## OPTIONS
     *
     * [--wait]
     * : Stay until it is done instead of running in the background.
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function preload($args, $assoc): void
    {
        Preloader::start();
        $status = Preloader::status();
        if ($status['status'] !== 'running') {
            \WP_CLI::error('Preload could not start' . ($status['reason'] !== '' ? ': ' . $status['reason'] : '.'));
        }
        if (!isset($assoc['wait'])) {
            \WP_CLI::success(sprintf('Preload started: %d pages, in the background.', $status['total']));

            return;
        }

        while (Preloader::status()['status'] === 'running') {
            Preloader::step();
            $now = Preloader::status();
            \WP_CLI::log(sprintf('%d of %d pages', $now['done'], $now['total']));
        }
        \WP_CLI::success('Preload finished.');
    }

    /**
     * Show how the cache is doing.
     */
    public function status(): void
    {
        $settings = Config::get();
        $stats    = Stats::collect();
        $modules  = [];
        foreach (Modules::LIST as $class) {
            $module = new $class();
            if ($module->isEnabled($settings)) {
                $modules[] = $module->id();
            }
        }

        $file = ConfigFile::summary();
        \WP_CLI::line('Mode:          ' . PageCache::mode());
        \WP_CLI::line('Cached pages:  ' . $stats['pages'] . ($stats['capped'] ? '+' : ''));
        \WP_CLI::line('Lifetime:      ' . $settings['lifetime'] . ' s');
        \WP_CLI::line('Safe Mode:     ' . ($settings['safe_mode'] ? 'on' : 'off'));
        \WP_CLI::line('Preload:       ' . Preloader::status()['status']);
        \WP_CLI::line('Modules on:    ' . ($modules === [] ? 'none' : implode(', ', $modules)));
        \WP_CLI::line('Config file:   ' . ($file['managed'] ? 'in use (' . $file['path'] . ')' : 'not used'));
    }

    /**
     * Database tasks.
     *
     * ## OPTIONS
     *
     * <action>
     * : What to do. Only `clean` is available.
     *
     * @param list<string> $args
     */
    public function db($args): void
    {
        if (($args[0] ?? '') !== 'clean') {
            \WP_CLI::error('Use: wp softminal-cache db clean');
        }
        // The same kinds and "revisions to keep" as the Database tab (Clean up).
        $settings = \SoftminalCache\App\Database\Settings::get();
        $total    = 0;
        do {
            $result = \SoftminalCache\App\Database\Cleaner::run($settings['types'], $settings['keep'], 20.0);
            $total += array_sum($result['deleted']);
        } while (!$result['done']);

        \WP_CLI::success(sprintf('Database cleaned: %d rows removed.', $total));
    }

    /**
     * Export or import the settings as JSON.
     *
     * ## OPTIONS
     *
     * <action>
     * : `export` or `import`.
     *
     * [<file>]
     * : The file. Export prints to the screen without one; import needs one.
     *
     * ## EXAMPLES
     *
     *     wp softminal-cache settings export settings.json
     *     wp softminal-cache settings import settings.json
     *
     * @param list<string> $args
     */
    public function settings($args): void
    {
        $action = $args[0] ?? '';
        $file   = $args[1] ?? '';

        if ($action === 'export') {
            // The same document as Tools → Export JSON, so the two are interchangeable.
            $json = (string) wp_json_encode(Transfer::export(Config::get()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if ($file === '') {
                \WP_CLI::line($json);

                return;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writes the file the person running the command named
            if (file_put_contents($file, $json . "\n") === false) {
                \WP_CLI::error('Could not write ' . $file);
            }
            \WP_CLI::success('Settings written to ' . $file);

            return;
        }

        if ($action === 'import' && $file !== '') {
            if (ConfigFile::isManaged()) {
                \WP_CLI::error('The settings are managed by a config file, so they can’t be imported.');
            }
            $text = is_readable($file) ? file_get_contents($file) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the file the person running the command named
            $whole = is_string($text) ? Transfer::parse($text) : null;
            if ($whole !== null) {
                $before = Config::get();
                Snapshots::record($before, Config::restore($whole), 'Imported from file (WP-CLI)');
            } else {
                $data = self::readSettingsFile($file);
                if (is_string($data)) {
                    \WP_CLI::error($data);
                }
                Config::save($data);
            }
            Purger::all();
            \WP_CLI::success('Settings imported. The previous ones are in Tools → Settings history.');

            return;
        }

        \WP_CLI::error('Use: wp softminal-cache settings export [<file>] | import <file>');
    }
}
