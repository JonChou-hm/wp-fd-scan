<?php
namespace OwnerTrail\Scan;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Api\SvnLogClient;
use OwnerTrail\Cron\Scheduler;
use OwnerTrail\Integrity\Checker;
use OwnerTrail\Integrity\FileRepositoryInterface;
use OwnerTrail\Integrity\PathGuard;
use OwnerTrail\Integrity\Runner;
use OwnerTrail\Model\Event;
use OwnerTrail\Notify\UrgentAlert;
use OwnerTrail\Plugin;

/**
 * Keeps what OwnerTrail shows in step with what is on disk.
 *
 * A plugin deleted from the admin, or a folder removed over FTP during a
 * cleanup, used to stay on the Overview and the Code screen until the next
 * daily scan, findings and all. This runs the moment WordPress deletes a
 * plugin, whenever an OwnerTrail screen opens, and once a day: every record
 * of a plugin that is no longer installed is dropped, and the removal is
 * written to the history.
 *
 * It also finds folders in the plugins directory that hold no plugin. A
 * deletion that failed half way (malware often makes its files read-only)
 * leaves one behind, and so does an attacker who parks planted code beside
 * the real plugins. Plugin folders are reachable from the web, so a code
 * file in one is a serious finding even though no plugin loads it.
 */
final class Reconciler
{
    const ORPHANS_OPTION = 'ownertrail_orphan_folders';
    const RULE_REMOVED = 'removed';
    const RESOLVED_REMOVED = 'Resolved: plugin removed.';
    /** Findings recorded under these names are about the site, not a plugin. */
    const NOT_PLUGINS = array('wordpress', 'uploads', 'config', 'wp-content', 'mu-plugins', 'site', 'bootstrap', 'search-view', 'themes', 'plugins-folder', 'access', 'languages', 'fonts', 'upgrade', 'upgrade-temp-backup', 'ai1wm-backups', 'updraft');

    /** Entries one orphan folder walk reads at most. */
    const MAX_ENTRIES = 2000;
    /** File names kept per orphan folder: code files first. */
    const MAX_LISTED = 50;

    /** @var Plugin */
    private $plugin;
    /** @var FileRepositoryInterface */
    private $files;
    /** @var string */
    private $pluginDir;
    /** @var bool */
    private static $ranThisRequest = false;

    public function __construct(Plugin $plugin, FileRepositoryInterface $files, string $pluginDir)
    {
        $this->plugin = $plugin;
        $this->files = $files;
        $this->pluginDir = $pluginDir;
    }

    /**
     * WordPress has just tried to delete a plugin (deleted_plugin). It reads
     * the plugin list from a cache that the deletion has not cleared yet, so
     * that cache goes first.
     *
     * @param mixed $pluginFile
     * @param mixed $deleted
     */
    public function onDeletedPlugin($pluginFile, $deleted = true): void
    {
        if (function_exists('wp_clean_plugins_cache')) {
            wp_clean_plugins_cache(false);
        }
        $slug = is_string($pluginFile) ? InventoryCollector::slugFromFile($pluginFile) : null;
        $this->reconcile($slug !== null ? array($slug => (int) get_current_user_id()) : array());
    }

    /** Once per request, for a screen about to list plugins or code. */
    public function reconcileOnce(): void
    {
        if (!self::$ranThisRequest) {
            self::$ranThisRequest = true;
            $this->reconcile();
        }
    }

    /**
     * @param array<string, int> $removedBy slug => the user who deleted it in
     *                                      WordPress; any other removal
     *                                      happened outside WordPress
     *
     * @return array{removed: string[], orphans: string[]}
     */
    public function reconcile(array $removedBy = array()): array
    {
        $inventory = $this->plugin->inventory()->collect();
        $inUse = array();
        foreach ($inventory as $data) {
            $folder = dirname((string) $data['file']);
            if ($folder !== '.' && $folder !== '') {
                $inUse[$folder] = true;
            }
        }

        $state = $this->plugin->state();
        $former = array();
        $removed = array();
        foreach ($state->all() as $record) {
            $slug = $record->snapshot->slug;
            if (isset($inventory[$slug])) {
                continue;
            }
            $file = (string) $record->snapshot->pluginFile;
            $folder = dirname($file);
            $name = (string) ($record->snapshot->name !== null && $record->snapshot->name !== '' ? $record->snapshot->name : $slug);
            if ($folder !== '.' && $folder !== '') {
                $former[$folder] = $name;
            }
            $leftover = $folder !== '.' && $folder !== '' && !isset($inUse[$folder]) && $this->isFolder($folder);
            $this->forget($slug);
            $this->recordRemoval($slug, $name, $record->snapshot->installedVersion, isset($removedBy[$slug]) ? $removedBy[$slug] : 0, $leftover);
            $removed[] = $slug;
        }

        $orphans = $this->findOrphans($inUse, $former);
        $this->resolveStale(array_keys($inventory), array_keys($orphans));

        return array('removed' => $removed, 'orphans' => array_keys($orphans));
    }

    /** Every stored trace of one plugin's current state. Its findings stay in the history. */
    private function forget(string $slug): void
    {
        $this->plugin->state()->delete($slug);
        $key = 'plugin:' . $slug;
        $this->files->deleteComponent($key);
        foreach (array(Runner::RESULTS_OPTION => $key, Runner::LOCK_GAPS_OPTION => $slug) as $option => $entry) {
            $value = get_option($option, array());
            if (is_array($value) && array_key_exists($entry, $value)) {
                unset($value[$entry]);
                update_option($option, $value, false);
            }
        }
        foreach (array(Scheduler::QUEUE_OPTION => $slug, Runner::QUEUE_OPTION => $key) as $option => $entry) {
            $queue = get_option($option, array());
            if (is_array($queue) && in_array($entry, $queue, true)) {
                update_option($option, array_values(array_diff($queue, array($entry))), false);
            }
        }
    }

    /**
     * One line in the history. A plugin that is gone with nothing left on
     * disk closes its open findings as resolved (in the name of whoever
     * deleted it in WordPress, otherwise the system): its code can no longer
     * run, and the history keeps every finding. Leftover files keep them open.
     */
    private function recordRemoval(string $slug, string $name, ?string $version, int $userId, bool $leftover): void
    {
        $events = $this->plugin->events();
        $summary = $userId > 0
            /* translators: %s: plugin name */
            ? sprintf(__('%s was deleted in WordPress.', 'ownertrail'), $name)
            /* translators: %s: plugin name */
            : sprintf(__('%s is no longer installed. It was removed outside WordPress, for example over FTP.', 'ownertrail'), $name);
        if ($leftover) {
            $summary .= ' ' . __('Its folder is still there, with files in it.', 'ownertrail');
        }
        $events->insert(new Event($slug, self::RULE_REMOVED, Event::SEVERITY_INFO, $summary, array(
            'name' => $name,
            'version' => (string) $version,
            'by' => $userId,
            'leftover' => $leftover,
        ), time()));

        if ($leftover) {
            return; // code is still on disk: its findings stay open
        }
        foreach ($events->forSlugSince($slug, 0) as $event) {
            if ($event->id !== null && $event->acknowledgedAt === null && $event->ruleId !== self::RULE_REMOVED) {
                $events->acknowledge((int) $event->id, max(0, $userId), time(), self::RESOLVED_REMOVED);
            }
        }
    }

    /**
     * Open findings about a plugin that is no longer here at all (no plugin,
     * no leftover folder), from a removal OwnerTrail did not see happen:
     * closed as resolved, kept in the history.
     *
     * @param string[] $installed slugs of installed plugins
     * @param string[] $orphans   leftover folders still on disk
     */
    private function resolveStale(array $installed, array $orphans): void
    {
        $keep = array_flip(array_merge($installed, $orphans, self::NOT_PLUGINS));
        $events = $this->plugin->events();
        foreach ($events->unacknowledged(Event::SEVERITY_INFO, 2000) as $event) {
            if ($event->id === null || isset($keep[$event->slug]) || strpos($event->slug, 'theme-') === 0
                || $event->ruleId === self::RULE_REMOVED || !InventoryCollector::isLocalSlug($event->slug)) {
                continue;
            }
            $events->acknowledge((int) $event->id, 0, time(), self::RESOLVED_REMOVED);
        }
    }

    /**
     * Folders in the plugins directory with no installed plugin in them.
     *
     * @param array<string, bool>   $inUse  folder => true for every installed plugin
     * @param array<string, string> $former folder => the plugin that was just removed from it
     *
     * @return array<string, array{name: string, former: bool, files: string[], code: int, total: int, found: int}>
     */
    private function findOrphans(array $inUse, array $former): array
    {
        $before = get_option(self::ORPHANS_OPTION, array());
        $before = is_array($before) ? $before : array();
        $base = realpath($this->pluginDir);
        $orphans = array();
        $hashes = array();
        $names = $base !== false ? scandir($base) : false;
        foreach (is_array($names) ? $names : array() as $folder) {
            $folder = (string) $folder;
            if ($folder === '.' || $folder === '..' || isset($inUse[$folder]) || !PathGuard::relative($folder) || strlen($folder) > 200) {
                continue;
            }
            $path = $base . '/' . $folder;
            if (!is_dir($path) || is_link($path)) {
                continue;
            }
            $known = isset($before[$folder]) && is_array($before[$folder]) ? $before[$folder] : array();
            $contents = $this->describe($path);
            $hashes[$folder] = $contents['hashes'];
            $orphans[$folder] = array(
                'name' => isset($former[$folder]) ? $former[$folder] : (isset($known['name']) ? (string) $known['name'] : $folder),
                'former' => isset($former[$folder]) || !empty($known['former']),
                'files' => $contents['files'],
                'code' => $contents['code'],
                'total' => $contents['total'],
                'found' => isset($known['found']) ? (int) $known['found'] : time(),
            );
        }
        ksort($orphans);
        if ($orphans !== $before) {
            update_option(self::ORPHANS_OPTION, $orphans, false);
        }
        foreach ($orphans as $folder => $row) {
            if ($row['code'] > 0) {
                $this->emitOrphanFinding((string) $folder, $row, $hashes[$folder]);
            }
        }

        return $orphans;
    }

    /** @return array{files: string[], code: int, total: int, hashes: array<string, string>} */
    private function describe(string $path): array
    {
        $code = array();
        $other = array();
        $hashes = array();
        $seen = 0;
        $walk = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            static function (\SplFileInfo $f): bool {
                return !$f->isLink();
            }
        ));
        try {
            foreach ($walk as $file) {
                if (++$seen > self::MAX_ENTRIES) {
                    break;
                }
                if (!$file->isFile()) {
                    continue;
                }
                $relative = ltrim(substr(str_replace(chr(92), '/', $file->getPathname()), strlen(str_replace(chr(92), '/', $path))), '/');
                if (!PathGuard::relative($relative)) {
                    continue;
                }
                if (Checker::code($relative)) {
                    $code[] = $relative;
                    if (count($hashes) < self::MAX_LISTED) {
                        $hashes[$relative] = (string) hash_file('sha256', $file->getPathname());
                    }
                } else {
                    $other[] = $relative;
                }
            }
        } catch (\UnexpectedValueException $unreadable) {
            // A folder the web server cannot read: report what was seen.
        }
        sort($code);
        sort($other);

        return array(
            'files' => array_slice(array_merge($code, $other), 0, self::MAX_LISTED),
            'code' => count($code),
            'total' => count($code) + count($other),
            'hashes' => $hashes,
        );
    }

    /** R7 for code in a folder no plugin owns. The same files with the same content are never reported twice. */
    /** @param array<string, string> $hashes relative path => sha256, for the code files listed */
    private function emitOrphanFinding(string $folder, array $row, array $hashes): void
    {
        // Recorded under the folder's name when it could be a plugin slug, so
        // planted code left in "akismet" sits beside Akismet's own history.
        $slug = SvnLogClient::isValidSlug($folder) ? $folder : 'plugins-folder';
        $files = array();
        foreach (array_slice($row['files'], 0, self::MAX_LISTED) as $relative) {
            if (Checker::code((string) $relative)) {
                $files[] = $folder . '/' . $relative;
            }
        }
        $pairs = array();
        foreach ($hashes as $relative => $hash) {
            $pairs[] = $folder . '/' . $relative . ':' . $hash;
        }
        sort($pairs);
        $fingerprint = md5(implode("\n", $pairs));
        $summary = sprintf(
            /* translators: 1: number of files, 2: folder name */
            _n('%1$d code file in %2$s, a folder in the plugins directory with no plugin in it.', '%1$d code files in %2$s, a folder in the plugins directory with no plugin in it.', (int) $row['code'], 'ownertrail'),
            (int) $row['code'],
            $folder
        );
        $event = new Event($slug, 'R7', Event::SEVERITY_HIGH, $summary, array('files' => $files, 'fingerprint' => $fingerprint, 'orphan' => $folder), time());
        if (\OwnerTrail\Storage\Findings::record($this->plugin->events(), $event) === null) {
            return; // the same leftover files, seen again
        }
        UrgentAlert::take($event, false);
        /** This action is documented in src/Integrity/Runner.php. */
        do_action('ownertrail_code_finding', $event, 'orphan:' . $folder);
    }

    private function isFolder(string $folder): bool
    {
        $base = realpath($this->pluginDir);

        return $base !== false && PathGuard::relative($folder) && is_dir($base . '/' . $folder) && !is_link($base . '/' . $folder);
    }
}
