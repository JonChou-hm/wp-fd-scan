<?php
namespace OwnerTrail;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Api\DirectoryClient;
use OwnerTrail\Api\SvnLogClient;
use OwnerTrail\Api\SvnLogParser;
use OwnerTrail\Cron\Scheduler;
use OwnerTrail\Detect\RuleEngine;
use OwnerTrail\Http\WpHttpClient;
use OwnerTrail\Scan\InventoryCollector;
use OwnerTrail\Scan\ScanRunner;
use OwnerTrail\Storage\EventRepository;
use OwnerTrail\Storage\Schema;
use OwnerTrail\Storage\StateRepository;
use OwnerTrail\Support\SystemClock;
use OwnerTrail\Support\WpHooks;
use OwnerTrail\Support\WpSettings;

final class Plugin
{
    /** @var Plugin|null */
    private static $instance;

    /** @var array<string, mixed> */
    private $services = array();

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public static function boot(): void
    {
        $plugin = self::instance();

        register_activation_hook(OWNERTRAIL_FILE, array(Scheduler::class, 'activate'));
        register_deactivation_hook(OWNERTRAIL_FILE, array(Scheduler::class, 'deactivate'));
        register_deactivation_hook(OWNERTRAIL_FILE, array(Notify\SwitchedOff::class, 'send'));

        add_action('plugins_loaded', array($plugin, 'onPluginsLoaded'));
    }

    public function onPluginsLoaded(): void
    {
        Schema::maybeUpgrade();

        $scheduler = $this->scheduler();
        add_action(Scheduler::TICK, array($scheduler, 'tick'));
        add_action(Scheduler::DAILY, array($scheduler, 'daily'));
        add_action(Scheduler::CONTINUE_SCAN, array($scheduler, 'continueScan'));

        Notify\EmailDigest::register();
        Notify\WeeklySummary::register();
        Notify\UrgentAlert::register();

        // Code lock applies to every request (admin, REST, admin-ajax).
        Security\CodeLock::register($this);
        Security\AccessWatch::register($this);
        // Every request: background auto-updates run from cron, and WP-CLI
        // updates never load the admin.
        Security\UpdateHold::register($this);
        add_action('admin_init', array(Security\CodeLock::class, 'ensureOwner'));

        add_action('activated_plugin', array($this, 'onPluginActivated'), 10, 1);
        add_action('upgrader_process_complete', array($this, 'onUpgraderComplete'), 10, 2);
        add_action(Notify\UrgentAlert::RETRY_HOOK, array(Notify\UrgentAlert::class, 'retry'));
        // A deleted plugin leaves every OwnerTrail screen at once, not at the next daily scan.
        add_action('deleted_plugin', function ($pluginFile, $deleted = true): void {
            $this->reconciler()->onDeletedPlugin($pluginFile, $deleted);
        }, 10, 2);

        // Code integrity (1.2.0): daily, continued in the background, and at
        // once whenever WordPress itself writes code.
        add_action(Integrity\Runner::DAILY_HOOK, function (): void {
            if (self::checksSharedFiles(function_exists('is_multisite') && is_multisite(), function_exists('is_main_site') && is_main_site())) {
                $this->integrity()->daily();
            }
        });
        add_action(Integrity\Runner::CONTINUE_HOOK, function (): void {
            if (self::checksSharedFiles(function_exists('is_multisite') && is_multisite(), function_exists('is_main_site') && is_main_site())) {
                $this->integrity()->continueRun();
            }
        });
        add_action('upgrader_process_complete', array($this, 'onCodeUpdated'), 20, 2);
        add_action('wp_ajax_edit-theme-plugin-file', array($this, 'onCodeEdited'), 1);
        // R11 (1.3.0): what search engines are shown, once a day.
        add_action(Integrity\SearchViewCheck::DAILY_HOOK, function (): void {
            $this->canary()->run(time());
        });

        if (is_admin()) {
            $this->registerAdmin();
        }
    }

    /**
     * Admin components are wired here as they are built: Actions in Task 19,
     * Menu in Task 20, EventsPage/CsvExporter in Task 21, SettingsPage in
     * Task 22, DashboardWidget/AdminNotice in Task 23. EmailDigest is
     * registered outside registerAdmin() in onPluginsLoaded(), because cron
     * runs without an admin context.
     */
    private function registerAdmin(): void
    {
        // Sites updated from 1.1 never re-run activation, so schedule here too.
        Notify\WeeklySummary::schedule();
        // Network activation runs activate() on the main site only, and
        // cleanup plugins can empty the cron list: repair the plugin scans too.
        if (!wp_next_scheduled(Cron\Scheduler::TICK)) {
            wp_schedule_event(time() + 60, 'hourly', Cron\Scheduler::TICK);
        }
        if (!wp_next_scheduled(Cron\Scheduler::DAILY)) {
            wp_schedule_event(time() + 300, 'daily', Cron\Scheduler::DAILY);
        }
        if (!wp_next_scheduled(Integrity\Runner::DAILY_HOOK)) {
            wp_schedule_event(time() + 900, 'daily', Integrity\Runner::DAILY_HOOK);
        }
        if (!wp_next_scheduled(Integrity\SearchViewCheck::DAILY_HOOK)) {
            wp_schedule_event(time() + 1800, 'daily', Integrity\SearchViewCheck::DAILY_HOOK);
        }
        Admin\Actions::register($this);
        Admin\ProMoments::register();
        Admin\ReviewPrompt::register();
        Admin\Menu::register($this);
        Admin\EventsPage::register($this);
        Admin\CodePage::register($this);
        Admin\SettingsPage::register($this);
        Admin\CsvExporter::register($this);
        Admin\ScanProgress::register($this);
        Admin\CodeProgress::register($this);
        Admin\DashboardWidget::register($this);
        Notify\AdminNotice::register($this);
    }

    public function onPluginActivated(string $pluginFile): void
    {
        $slug = InventoryCollector::slugFromFile($pluginFile);
        if ($slug !== null) {
            $this->scheduler()->enqueueSlugs(array($slug), true);
        }
    }

    /**
     * Scan one installed plugin now, synchronously, and return its fresh
     * state - or null when the slug is not an installed plugin OwnerTrail
     * can read. Part of the public API since 1.1.0; an add-on uses it to
     * check a plugin at the moment it matters (for example just before an
     * update installs) instead of waiting for the daily queue.
     *
     * It makes the same requests a scheduled scan does, to the same two
     * wordpress.org hosts, and fires the same hooks. Call it from a request
     * that can afford a few seconds, never on a front-end page load.
     */
    public function rescan(string $slug): ?Storage\StateRecord
    {
        $inventory = $this->inventory()->collect();
        if (!isset($inventory[$slug])) {
            return null;
        }

        return $this->runner()->scanSlug($slug, $inventory[$slug]);
    }

    /** @param mixed $upgrader */
    /** The code integrity runner over this site's files. */
    public function integrity(): Integrity\Runner
    {
        return new Integrity\Runner(
            $this,
            $this->files(),
            new Integrity\ChecksumSource(new WpHttpClient($this->hooks())),
            null,
            null,
            null,
            function (string $slug): void {
                $this->rescan($slug);
            }
        );
    }

    /**
     * WordPress updated or installed code itself: forget those components'
     * files and check them fresh, so an update never reads as tampering.
     *
     * @param mixed $upgrader
     */
    public function onCodeUpdated($upgrader, array $data): void
    {
        $type = isset($data['type']) ? (string) $data['type'] : '';
        // An install names nothing in $data: the upgrader knows what it put in place.
        if (isset($data['action']) && $data['action'] === 'install' && is_object($upgrader)) {
            if ($type === 'plugin' && method_exists($upgrader, 'plugin_info')) {
                $installed = $upgrader->plugin_info();
                if (is_string($installed) && $installed !== '') {
                    $data['plugin'] = $installed;
                }
            } elseif ($type === 'theme' && method_exists($upgrader, 'theme_info')) {
                $installed = $upgrader->theme_info();
                if (is_object($installed) && method_exists($installed, 'get_stylesheet')) {
                    $data['themes'] = array($installed->get_stylesheet());
                }
            }
        }
        $keys = array();
        if ($type === 'core') {
            $keys[] = 'core';
        } elseif ($type === 'plugin') {
            $files = isset($data['plugins']) && is_array($data['plugins']) ? $data['plugins'] : array();
            if (isset($data['plugin']) && is_string($data['plugin'])) {
                $files[] = $data['plugin'];
            }
            foreach ($files as $file) {
                $slug = InventoryCollector::slugFromFile((string) $file);
                if ($slug !== null) {
                    $keys[] = 'plugin:' . $slug;
                }
            }
        } elseif ($type === 'theme') {
            foreach (isset($data['themes']) && is_array($data['themes']) ? $data['themes'] : array() as $theme) {
                // The folder name as it is: Divi stays Divi, as the code check names it.
                $keys[] = 'theme:' . preg_replace('/[^A-Za-z0-9._-]/', '', (string) $theme);
            }
        }
        // R12: these arrived through WordPress's installer, the right way.
        Scan\PackageWatch::recordInstall(array_values(array_filter($keys, static function ($key) {
            return strpos((string) $key, 'plugin:') === 0 || strpos((string) $key, 'theme:') === 0;
        })), time());
        $runner = $this->integrity();
        $replaced = isset($data['action']) && $data['action'] === 'install';
        $files = $replaced ? new Storage\FileRepository() : null;
        foreach (array_unique($keys) as $key) {
            // "Replace current with uploaded": the new files become the copy
            // to compare with, so whoever did it is put on record.
            if ($files !== null && $files->forComponent($key) !== array()) {
                $user = wp_get_current_user();
                Storage\Findings::record($this->events(), new Model\Event(
                    \OwnerTrail\Admin\CodePage::componentSlug($key),
                    'R6',
                    Model\Event::SEVERITY_MEDIUM,
                    sprintf(
                        /* translators: 1: plugin or theme folder, 2: user */
                        __('%1$s was replaced from an uploaded zip by %2$s. OwnerTrail now compares it with the uploaded copy.', 'ownertrail'),
                        substr($key, strpos($key, ':') + 1),
                        $user && $user->exists() ? $user->user_login : __('someone without a login', 'ownertrail')
                    ),
                    array('replaced' => $key, 'by' => $user && $user->exists() ? (int) $user->ID : 0),
                    time()
                ));
            }
            $runner->rebaseline($key);
        }
    }

    /** The built-in plugin or theme editor is saving a file: check that component once the request ends. */
    /**
     * Whether this site runs the code check. On a multisite network every
     * site shares one set of files: checking them from each subsite's cron
     * repeats the same work and repeats every alert. The main site does it
     * once. (What search engines are shown differs per site, so that check
     * still runs everywhere.)
     */
    public static function checksSharedFiles(bool $multisite, bool $mainSite): bool
    {
        return !$multisite || $mainSite;
    }

    public function onCodeEdited(): void
    {
        $key = $this->editedComponent();
        if ($key !== null) {
            add_action('shutdown', function () use ($key): void {
                $this->integrity()->checkComponent($key);
            });
        }
    }

    /**
     * The plugin or theme the built-in editor is saving, or null.
     *
     * This runs on the editor's admin-ajax action ahead of WordPress's own
     * handler, so nothing has been checked yet. It makes the same checks
     * WordPress makes before it writes the file -- the editor capability
     * first, then WordPress's nonce for this exact file -- and names nothing
     * unless both pass.
     */
    public function editedComponent(): ?string
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the file and the plugin or theme are read only to rebuild WordPress's nonce action; nothing is used until wp_verify_nonce() below passes.
        $file = isset($_POST['file']) && is_string($_POST['file']) ? sanitize_text_field(wp_unslash($_POST['file'])) : '';
        $plugin = isset($_POST['plugin']) && is_string($_POST['plugin']) ? sanitize_text_field(wp_unslash($_POST['plugin'])) : '';
        $theme = isset($_POST['theme']) && is_string($_POST['theme']) ? sanitize_text_field(wp_unslash($_POST['theme'])) : '';
        // phpcs:enable
        if ($file === '' || !isset($_POST['nonce']) || !is_string($_POST['nonce']) || ($plugin === '' && $theme === '')) {
            return null;
        }

        if ($plugin !== '') {
            if (!current_user_can('edit_plugins')) {
                return null;
            }
            if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'edit-plugin_' . $file)) {
                return null;
            }
            $slug = InventoryCollector::slugFromFile($plugin);

            return $slug !== null ? 'plugin:' . $slug : null;
        }

        if (!current_user_can('edit_themes')) {
            return null;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'edit-theme_' . $theme . '_' . $file)) {
            return null;
        }

        return 'theme:' . preg_replace('/[^A-Za-z0-9._-]/', '', (string) $theme);
    }

    public function onUpgraderComplete($upgrader, array $data): void
    {
        if (!isset($data['type']) || $data['type'] !== 'plugin') {
            return;
        }

        // Bulk updates set 'plugins' (plural). A single "Update Now" click
        // and every automatic background update (Plugin_Upgrader::upgrade(),
        // used by WP_Automatic_Updater) set only the singular 'plugin'.
        // Reading just 'plugins' means the most common update path enqueues
        // nothing until the next daily() catch-all, so read both.
        $files = isset($data['plugins']) && is_array($data['plugins']) ? $data['plugins'] : array();
        if (isset($data['plugin']) && is_string($data['plugin']) && $data['plugin'] !== '') {
            $files[] = $data['plugin'];
        }

        $slugs = array();

        foreach ($files as $file) {
            $slug = InventoryCollector::slugFromFile((string) $file);
            if ($slug !== null && !in_array($slug, $slugs, true)) {
                $slugs[] = $slug;
            }
        }

        if ($slugs !== array()) {
            $this->scheduler()->enqueueSlugs($slugs, true);
        }
    }

    /**
     * The HooksInterface every filter/action in the extension API fires
     * through. WpHooks in production; a test builds a Plugin with 'hooks'
     * already set in its private services map (via Reflection, the same
     * technique used for every other service in this class) to inject
     * RecordingHooks instead.
     */
    public function hooks(): Support\HooksInterface
    {
        return $this->service('hooks', static function () {
            return new WpHooks();
        });
    }

    public function settings(): Support\SettingsInterface
    {
        return $this->service('settings', static function () {
            return new WpSettings();
        });
    }

    public function state(): Storage\StateRepositoryInterface
    {
        return $this->service('state', static function () {
            return new StateRepository();
        });
    }

    public function events(): Storage\EventRepositoryInterface
    {
        return $this->service('events', static function () {
            return new EventRepository();
        });
    }

    public function runner(): ScanRunner
    {
        return $this->service('runner', function () {
            $hooks = $this->hooks();
            $http = new WpHttpClient($hooks);

            return new ScanRunner(
                new DirectoryClient($http),
                new SvnLogClient($http, new SvnLogParser()),
                $this->state(),
                $this->events(),
                RuleEngine::withDefaults($hooks),
                new SystemClock(),
                get_bloginfo('version'),
                $hooks
            );
        });
    }

    public function inventory(): InventoryCollector
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return new InventoryCollector(get_plugins());
    }

    /**
     * Drops what OwnerTrail stores about plugins that are no longer
     * installed, and lists plugin folders with no plugin in them.
     *
     * @since 1.3.0
     */
    public function reconciler(): Scan\Reconciler
    {
        return $this->service('reconciler', function () {
            return new Scan\Reconciler($this, $this->files(), WP_PLUGIN_DIR);
        });
    }

    /** R11: this site asks itself for a few pages as a browser and as Googlebot. */
    public function canary(): Integrity\SearchViewCheck
    {
        return $this->service('canary', function () {
            return Integrity\SearchViewCheck::fromWordPress($this);
        });
    }

    /** Each checked file's last known state. A test injects an in-memory one. */
    public function files(): Integrity\FileRepositoryInterface
    {
        return $this->service('files', static function () {
            return new Storage\FileRepository();
        });
    }

    public function scheduler(): Scheduler
    {
        return $this->service('scheduler', function () {
            return new Scheduler($this);
        });
    }

    /**
     * @param callable $factory
     *
     * @return mixed
     */
    private function service(string $key, $factory)
    {
        if (!isset($this->services[$key])) {
            $this->services[$key] = $factory();
        }

        return $this->services[$key];
    }
}
