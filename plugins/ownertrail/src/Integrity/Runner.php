<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;

/**
 * Works through the site's code one component at a time (WordPress core,
 * each plugin, the active theme, then uploads) in time-boxed passes, the
 * same shape as the plugin scan, and turns what the Checker finds into
 * findings: R6 "Code changed" and R7 "Unexpected code". A change in a
 * closed area is high, so the urgent alert emails it; in an area the owner
 * opened it is an info note and becomes the new baseline.
 */
final class Runner
{
    const DAILY_HOOK = 'ownertrail_code_daily';
    const CONTINUE_HOOK = 'ownertrail_code_continue';
    const QUEUE_OPTION = 'ownertrail_code_queue';
    const RESULTS_OPTION = 'ownertrail_code_results';
    const LAST_OPTION = 'ownertrail_code_last_full';
    const LOCK = 'ownertrail_code_lock';
    const LOCK_SECONDS = 600;
    const TIME_BUDGET = 20;
    /** Parts whose check has started, and how many times: a count that is still here was stopped. */
    const ATTEMPTS_OPTION = 'ownertrail_code_attempts';
    /** A part the server stops this many times running is set aside until the next full check, and the Code screen says so. */
    const MAX_ATTEMPTS = 3;
    /** Where a large part's check stopped, by part, so the next run goes on from there. */
    const CURSOR_OPTION = 'ownertrail_code_cursor';
    /** A step from the progress bar reads for this long, then hands back to the page. */
    const SLICE_BUDGET = 15;
    /** A stopped check older than this starts again, rather than finishing on stale state. */
    const CURSOR_MAX_AGE = 86400;
    const UPLOADS = 'uploads';
    /** R9's queue entry: the files that run before WordPress does. */
    const BOOTSTRAP = 'bootstrap';
    const UPLOAD_TYPES = array('php', 'phtml', 'phar', 'php5', 'php7', 'php8', 'inc');
    /**
     * Folders in wp-content where code never belongs, beside uploads. The
     * October 2026 loader hid PHP in languages/plugins/data/ and
     * upgrade/temp/sessions/, folders made to look like caches.
     */
    const ZONES = array(
        'zone:languages' => 'languages',
        'zone:fonts' => 'fonts',
        'zone:upgrade' => 'upgrade',
        'zone:upgrade-temp-backup' => 'upgrade-temp-backup',
        'zone:ai1wm-backups' => 'ai1wm-backups',
        'zone:updraft' => 'updraft',
    );
    /** Files at the WordPress root that are not WordPress's own but belong there. */
    const ROOT_ALLOW = array('wp-config.php', 'wp-config-sample.php', '.htaccess', '.user.ini', 'php.ini', 'wordfence-waf.php', 'default.php', 'llms.txt', 'robots.txt', 'favicon.ico', 'ads.txt', 'app-ads.txt', 'sitemap.xml', 'error_log', '.maintenance');
    /** Search engine verification files, also at the root by design. */
    const ROOT_ALLOW_PATTERN = '/^(google[0-9a-f]{16}\.html|BingSiteAuth\.xml|yandex_[0-9a-f]+\.html|pinterest-[0-9a-f]+\.html)$/i';
    /** Must-use plugins hosts install themselves (Hostinger, Bluehost, WordPress.com). */
    const MU_ALLOW_PATTERN = '/^(hostinger[a-z0-9_.-]*|0-hostinger[a-z0-9_.-]*|endurance-[a-z0-9_.-]+|sso\.php|wpcomsh[a-z0-9_.-]*|wp-stack-cache\.php)$/i';
    const FIRST_SWEEP_OPTION = 'ownertrail_code_first_sweep';
    const REHASH_OPTION = 'ownertrail_code_rehash_at';
    const INSTALLED_OPTION = 'ownertrail_wp_installed_at';
    const ZONE_RUNS_OPTION = 'ownertrail_code_zone_runs';
    const THEME_TRIED_OPTION = 'ownertrail_theme_sources_tried';
    /** Every file is read again at least this often, whatever its times say. */
    const REHASH_EVERY = 604800; // 7 days
    /** Updates unpack into upgrade/ and keep a backup in upgrade-temp-backup/ for minutes: give them time. */
    const UPGRADE_GRACE = 21600; // 6 hours
    const MAX_UPLOAD_ENTRIES = 100000;
    /** Seconds one code-free folder (uploads, upgrade...) may take before the rest waits for the next run. */
    const ZONE_TIME_BUDGET = 10;
    /** Where an unfinished code-free folder walk stopped, by folder: resumed next run. */
    const ZONE_CURSOR_OPTION = 'ownertrail_code_zone_cursor';

    /** @var Plugin */
    private $plugin;
    /** @var FileRepositoryInterface */
    private $files;
    /** @var ChecksumSource */
    private $sums;
    /** @var callable(): float */
    private $clock;
    /** @var array|null */
    private $components;
    /** @var string|null */
    private $uploads;
    /** @var callable|null */
    private $rescore;
    /** @var bool */
    private $quick = false;
    /** @var string the component being checked, for ownertrail_code_finding */
    private $component = '';
    /** @var BootstrapGuard|null|false false until first asked for */
    private $bootstrap = false;
    /** @var array<string, string> component => what its files were compared with, once known */
    private $trust = array();
    /**
     * @var float|null when the part being checked must stop, in the clock's
     * seconds. Set only by the background run and the progress bar: a check
     * asked for directly (after a restore, an update) runs to its end.
     */
    private $deadline = null;
    /** @var bool the last part checked stopped at its deadline and will go on next run */
    private $unfinished = false;

    public function __construct(Plugin $plugin, FileRepositoryInterface $files, ChecksumSource $sums, ?callable $clock = null, ?array $components = null, ?string $uploads = null, ?callable $rescore = null, ?BootstrapGuard $bootstrap = null)
    {
        if ($bootstrap !== null) {
            $this->bootstrap = $bootstrap;
        }
        $this->plugin = $plugin;
        $this->files = $files;
        $this->sums = $sums;
        $this->clock = $clock ?: static function (): float {
            return microtime(true);
        };
        $this->components = $components;
        $this->uploads = $uploads;
        $this->rescore = $rescore;
    }

    /** @return string[] */
    public function queue(): array
    {
        $queue = get_option(self::QUEUE_OPTION, array());

        return is_array($queue) ? array_values(array_filter($queue, 'is_string')) : array();
    }

    public function enqueueAll(): void
    {
        $keys = array_keys($this->components());
        $keys[] = self::UPLOADS;
        foreach (array_keys($this->zones()) as $zone) {
            $keys[] = $zone;
        }
        if ($this->bootstrapGuard() !== null) {
            $keys[] = self::BOOTSTRAP;
        }
        // The first full check after install (or after this release) is the
        // one that decides whether the site was already compromised.
        $sweep = get_option(self::FIRST_SWEEP_OPTION, array());
        if (!is_array($sweep) || !isset($sweep['started'])) {
            // A site that has scanned before (an upgrade from an earlier
            // OwnerTrail) is not a fresh install: its first full check must
            // not raise "the site may already be compromised" about code
            // that an older version already watched and found fine.
            $scannedBefore = (int) get_option(self::LAST_OPTION, 0) > 0 || get_option(self::RESULTS_OPTION, array()) !== array();
            update_option(self::FIRST_SWEEP_OPTION, $scannedBefore ? array('started' => time(), 'done' => time()) : array('started' => time()), false);
        }
        // A full check covers what is here now: a plugin or theme removed
        // since the last one drops out of the queue and the Code screen.
        $results = get_option(self::RESULTS_OPTION, array());
        if (is_array($results) && array_diff_key($results, array_flip($keys)) !== array()) {
            update_option(self::RESULTS_OPTION, array_intersect_key($results, array_flip($keys)), false);
        }
        $cursors = $this->cursors();
        if (array_diff_key($cursors, array_flip($keys)) !== array()) {
            update_option(self::CURSOR_OPTION, array_intersect_key($cursors, array_flip($keys)), false);
        }
        $queue = array_values(array_intersect($this->queue(), $keys));
        update_option(self::QUEUE_OPTION, array_values(array_unique(array_merge($queue, $keys))), false);
    }

    public function daily(): void
    {
        $this->enqueueAll();
        // R12: packages that arrived without WordPress's installer.
        (new \OwnerTrail\Scan\PackageWatch($this->plugin))->check(time());
        $this->continueRun();
    }

    public function continueRun(): void
    {
        $this->continueLater($this->tick());
    }

    /** Pro's 15-minute pass: re-read only files whose size or modified time changed. */
    public function quickRun(): void
    {
        $this->quick = true;
        try {
            $this->enqueueAll();
            $this->continueLater($this->tick());
        } finally {
            $this->quick = false;
        }
    }

    /** @return array{queued: int, checked: int} */
    public function checkNow(): array
    {
        $this->enqueueAll();
        $queued = count($this->queue());
        $checked = $this->tick();
        $this->continueLater($checked);

        return array('queued' => $queued, 'checked' => $checked);
    }

    /**
     * The progress bar's start: queue every part for the page to check one
     * at a time. A background run five minutes out finishes whatever a
     * closed tab leaves.
     */
    public function startCheck(): int
    {
        $this->enqueueAll();
        if (!wp_next_scheduled(self::CONTINUE_HOOK)) {
            wp_schedule_single_event(time() + 300, self::CONTINUE_HOOK);
        }

        return count($this->queue());
    }

    /**
     * The progress bar's step: check the next queued part. busy means another
     * check holds the lock, so nothing was read; the page waits and asks again.
     *
     * @return array{busy: bool, name: string, next: string, remaining: int}
     */
    public function checkOne(): array
    {
        $queue = $this->queue();
        if ($queue === array()) {
            return array('busy' => false, 'name' => '', 'next' => '', 'remaining' => 0);
        }
        // Acquire before reading the queue again: get-then-set let two tabs,
        // or a tab and cron, both pass and double-fire findings and emails.
        if (!$this->acquireLock()) {
            return array('busy' => true, 'name' => '', 'next' => $this->nameOf((string) $queue[0]), 'remaining' => count($queue));
        }
        try {
            if ($this->queue() === array()) {
                return array('busy' => false, 'name' => '', 'next' => '', 'remaining' => 0);
            }
            $this->scheduleFallback();
            $key = $this->takeNext();
            // A part too large for one step reads for SLICE_BUDGET and stays
            // queued; the page's next step goes on from where it stopped.
            if ($key !== null && $this->checkSafely($key, ($this->clock)() + self::SLICE_BUDGET)) {
                $this->finishPart($key);
            }
            $queue = $this->queue();
            if ($queue === array()) {
                update_option(self::LAST_OPTION, time(), false);
                $this->sweepDone();
                wp_clear_scheduled_hook(self::CONTINUE_HOOK);
            }

            return array('busy' => false, 'name' => $key !== null ? $this->nameOf($key) : '', 'next' => $queue !== array() ? $this->nameOf((string) $queue[0]) : '', 'remaining' => count($queue));
        } finally {
            $this->releaseLock();
        }
    }

    /**
     * A lock that two requests cannot both take. add_option() is one INSERT
     * against a unique index: the first wins, every other gets false, with no
     * read-then-write gap. A lock left behind by a crash (the row outlives
     * LOCK_SECONDS) is taken over, so a scan can never wedge for good.
     */
    private function acquireLock(): bool
    {
        if (!function_exists('add_option')) {
            return true;
        }
        if (add_option(self::LOCK, time(), '', 'no')) {
            return true;
        }
        $held = (int) get_option(self::LOCK, 0);
        if ($held > 0 && time() - $held < self::LOCK_SECONDS) {
            return false;
        }
        // Stale: clear it and try the atomic insert once more.
        delete_option(self::LOCK);

        return (bool) add_option(self::LOCK, time(), '', 'no');
    }

    private function releaseLock(): void
    {
        if (function_exists('delete_option')) {
            delete_option(self::LOCK);
        }
        delete_transient(self::LOCK);
    }

    private function nameOf(string $key): string
    {
        if ($key === self::UPLOADS) {
            return __('Uploads', 'ownertrail');
        }
        if ($key === self::BOOTSTRAP) {
            return __('Start-up files', 'ownertrail');
        }
        if (isset(self::ZONES[$key])) {
            return 'wp-content/' . self::ZONES[$key];
        }
        $components = $this->components();

        return isset($components[$key]) ? (string) $components[$key]['name'] : $key;
    }

    /** Checks as many queued components as fit in the time budget. */
    public function tick(): int
    {
        if (!$this->acquireLock()) {
            return 0;
        }
        $done = 0;
        try {
            // A run with nothing queued is not the end of a full check: the
            // fallback below can fire on an empty queue, and must not move
            // "last full check".
            $hadWork = $this->queue() !== array();
            if ($hadWork) {
                $this->scheduleFallback();
            }
            $started = ($this->clock)();
            while ($this->queue() !== array()) {
                if ($done > 0) {
                    $elapsed = ($this->clock)() - $started;
                    if ($elapsed + $elapsed / $done > self::TIME_BUDGET) {
                        break;
                    }
                }
                $key = $this->takeNext();
                if ($key === null) {
                    break;
                }
                $finished = $this->checkSafely($key, $started + self::TIME_BUDGET);
                $done++;
                if (!$finished) {
                    break; // out of time: this part goes on from where it stopped, next run
                }
                $this->finishPart($key);
            }
            if ($hadWork && $this->queue() === array()) {
                update_option(self::LAST_OPTION, time(), false);
                $this->sweepDone();
            }
        } finally {
            $this->releaseLock();
        }

        return $done;
    }

    /**
     * Errors that stopped one part's check, by part, kept for support. One
     * marked "stopped" - the server ended the request each time - is also
     * on the Code screen, until that part is checked.
     */
    const ERRORS_OPTION = 'ownertrail_code_errors';

    /**
     * One part that cannot be read (a folder the web server may not open)
     * must not stop the rest of the sweep or leave the lock held.
     *
     * @return bool false when the part stopped at the deadline and goes on next run
     */
    private function checkSafely(string $key, ?float $deadline = null): bool
    {
        $this->deadline = $deadline;
        $this->unfinished = false;
        try {
            $this->checkComponent($key);
        } catch (\Throwable $e) {
            $this->clearCursor($key);
            $this->noteError($key, substr(get_class($e) . ': ' . $e->getMessage(), 0, 300), false);

            return true;
        } finally {
            $this->deadline = null;
        }
        if ($this->unfinished) {
            $this->unfinished = false;
            // A slice that ended on time is progress, not a stop: its count
            // of attempts starts again.
            $attempts = $this->attempts();
            unset($attempts[$key]);
            update_option(self::ATTEMPTS_OPTION, $attempts, false);

            return false;
        }
        $errors = get_option(self::ERRORS_OPTION, array());
        if (is_array($errors) && !empty($errors[$key]['stopped'])) {
            unset($errors[$key]);
            update_option(self::ERRORS_OPTION, $errors, false);
        }

        return true;
    }

    /** @return array<string, array{version: string, at: int, state: array}> */
    private function cursors(): array
    {
        $cursors = get_option(self::CURSOR_OPTION, array());

        return is_array($cursors) ? $cursors : array();
    }

    private function clearCursor(string $key): void
    {
        $cursors = $this->cursors();
        if (isset($cursors[$key])) {
            unset($cursors[$key]);
            update_option(self::CURSOR_OPTION, $cursors, false);
        }
    }

    private function noteError(string $key, string $error, bool $stopped): void
    {
        $errors = get_option(self::ERRORS_OPTION, array());
        $errors = is_array($errors) ? array_slice($errors, -20, null, true) : array();
        $errors[$key] = array('time' => time(), 'error' => $error, 'stopped' => $stopped);
        update_option(self::ERRORS_OPTION, $errors, false);
    }

    /**
     * The next part to check. It stays queued - moved to the end - until its
     * check finishes, and the attempt is counted before it starts. When the
     * server stops a request part-way (PHP's time limit, a memory limit),
     * nothing after the stop runs: a part taken off the queue first used to
     * vanish there, with its old result left on the Code screen as if it
     * were current. Now it comes round again. One stopped MAX_ATTEMPTS times
     * running is set aside and reported, so a part that can never finish on
     * this server cannot hold up the rest.
     */
    private function takeNext(): ?string
    {
        $attempts = $this->attempts();
        while (($queue = $this->queue()) !== array()) {
            $key = (string) array_shift($queue);
            $tries = isset($attempts[$key]) ? (int) $attempts[$key] : 0;
            if ($tries >= self::MAX_ATTEMPTS) {
                update_option(self::QUEUE_OPTION, $queue, false);
                unset($attempts[$key]);
                update_option(self::ATTEMPTS_OPTION, $attempts, false);
                $this->noteError($key, sprintf('The server stopped this check before it finished, %d times running.', $tries), true);
                continue;
            }
            $attempts[$key] = $tries + 1;
            update_option(self::ATTEMPTS_OPTION, $attempts, false);
            $queue[] = $key;
            update_option(self::QUEUE_OPTION, $queue, false);

            return $key;
        }

        return null;
    }

    /** A part's check ran to its end, found something or not: out of the queue, its count cleared. */
    private function finishPart(string $key): void
    {
        update_option(self::QUEUE_OPTION, array_values(array_diff($this->queue(), array($key))), false);
        $attempts = $this->attempts();
        if (isset($attempts[$key])) {
            unset($attempts[$key]);
            update_option(self::ATTEMPTS_OPTION, $attempts, false);
        }
    }

    /** @return array<string,int> */
    private function attempts(): array
    {
        $attempts = get_option(self::ATTEMPTS_OPTION, array());

        return is_array($attempts) ? $attempts : array();
    }

    /**
     * Before any work, a follow-up run. If the server stops this request,
     * continueLater() never runs, and the queue used to sit untouched until
     * the next day's full check. This one fires once the lock the stopped
     * run leaves behind has gone stale; a run that ends normally moves it.
     */
    private function scheduleFallback(): void
    {
        if (!wp_next_scheduled(self::CONTINUE_HOOK)) {
            wp_schedule_single_event(time() + self::LOCK_SECONDS + 60, self::CONTINUE_HOOK);
        }
    }

    /**
     * For the Code screen: a queue with no run coming to finish it - left by
     * a request the server stopped before 1.3.5 - gets one.
     */
    public static function resumeIfStalled(): void
    {
        $queue = get_option(self::QUEUE_OPTION, array());
        if (is_array($queue) && $queue !== array() && !wp_next_scheduled(self::CONTINUE_HOOK)) {
            wp_schedule_single_event(time() + 60, self::CONTINUE_HOOK);
        }
    }

    /**
     * Parts set aside because the server stopped their check each time, by
     * name, for the Code screen.
     *
     * @return string[]
     */
    public function stoppedParts(): array
    {
        $errors = get_option(self::ERRORS_OPTION, array());
        $names = array();
        foreach (is_array($errors) ? $errors : array() as $key => $error) {
            if (!empty($error['stopped'])) {
                $names[] = $this->nameOf((string) $key);
            }
        }

        return $names;
    }

    /** After WordPress itself updated a component: forget its files, then check it fresh. */
    public function rebaseline(string $key): void
    {
        $this->files->deleteComponent($key);
        $this->clearCursor($key);
        $this->checkComponent($key);
    }

    public function checkComponent(string $key): void
    {
        if ($key === self::UPLOADS) {
            $this->checkUploads();

            return;
        }
        if ($key === self::BOOTSTRAP) {
            $guard = $this->bootstrapGuard();
            if ($guard !== null) {
                $guard->check(time());
            }

            return;
        }
        $zones = $this->zones();
        if (isset($zones[$key])) {
            $this->checkZone($key, $zones[$key], 'wp-content/' . self::ZONES[$key], self::ZONES[$key]);

            return;
        }
        $components = $this->components();
        if (!isset($components[$key])) {
            $this->files->deleteComponent($key);
            $gaps = get_option(self::LOCK_GAPS_OPTION, array());
            if (is_array($gaps) && strpos($key, 'plugin:') === 0 && isset($gaps[substr($key, 7)])) {
                unset($gaps[substr($key, 7)]);
                update_option(self::LOCK_GAPS_OPTION, $gaps, false);
            }

            return;
        }
        $c = $components[$key];
        // A development build of OwnerTrail differs from every release by
        // design: one plain notice instead of findings about itself.
        if ($key === 'plugin:ownertrail' && strpos((string) $c['version'], '-dev') !== false) {
            $this->remember($key, $c['name'], false, array('changed' => array(), 'added' => array(), 'missing' => array(), 'baselined' => 0, 'truncated' => false), 'dev-build');
            // Said, not silent: editing OwnerTrail's Version line to a -dev
            // one would otherwise switch off the check of its own files.
            $this->component = $key;
            $this->emit('ownertrail', 'R6', Event::SEVERITY_MEDIUM, sprintf(
                /* translators: %s: version */
                __('OwnerTrail on this site calls itself a development build (%s), so its own files are not compared with the release. Install the release from wordpress.org.', 'ownertrail'),
                (string) $c['version']
            ), array());

            return;
        }
        $official = is_callable($c['official']) ? ($c['official'])() : null;
        $open = $this->isOpen($key);
        $options = $c['options'] + array(
            'quick' => $this->quick,
            // OwnerTrail's own source holds the patterns it hunts; its files
            // are compared with wordpress.org's copy instead. The root
            // .htaccess and wp-config.php are R9's to read, with its allowances.
            'sniff' => !in_array($key, array('plugin:ownertrail', 'plugin:ownertrail-pro', 'config'), true),
            'installedAt' => $this->installedAt(),
            'rehash' => !$this->quick && $this->rehashDue(),
        );
        if ($this->deadline !== null) {
            // The background run reads a large part in slices. A slice goes
            // on from where the last stopped - unless the part's version
            // changed since, or the stop is a day old: then it starts again.
            $options['deadline'] = $this->deadline;
            $options['clock'] = $this->clock;
            $cursors = $this->cursors();
            $cursor = isset($cursors[$key]['state'], $cursors[$key]['version'], $cursors[$key]['at']) && is_array($cursors[$key]['state'])
                && (string) $cursors[$key]['version'] === (string) $c['version'] && time() - (int) $cursors[$key]['at'] < self::CURSOR_MAX_AGE
                ? $cursors[$key]['state'] : null;
            if ($cursor !== null) {
                $options['resume'] = $cursor;
            }
        }
        $result = (new Checker($this->files))->check($key, $c['root'], $official, $c['version'], $open, time(), $options);
        if (isset($result['resume'])) {
            $cursors = $this->cursors();
            $cursors[$key] = array('version' => (string) $c['version'], 'at' => time(), 'state' => $result['resume']);
            update_option(self::CURSOR_OPTION, $cursors, false);
            $this->unfinished = true;

            return;
        }
        // Finished - in one go or in slices: nothing to resume.
        $this->clearCursor($key);
        if ($key === 'core') {
            $result = $this->rootFolders($c['root'], $result);
        }
        $this->component = $key;
        $trust = $official === null ? 'first-seen' : (isset($this->trust[$key]) ? $this->trust[$key] : 'wordpress.org');
        $this->remember($key, $c['name'], $official !== null, $result, $trust);
        if (strpos($key, 'plugin:') === 0) {
            $this->scanLockGaps(substr($key, 7), $c);
        }
        // What a file contains is reported even in an area open to change: a
        // developer's edits never look like a loader.
        $this->emitSuspicious($c['slug'], $c['name'], $result);
        if (!$open) {
            $this->closeStaleSuspicious($c['slug'], $c['root'], $result);
        }
        $this->emitDevFiles($c['slug'], $c['name'], $result);
        // OwnerTrail's own files differing from a release: someone changed
        // the tool that would report them. Never just "high".
        $serious = in_array($key, array('plugin:ownertrail', 'plugin:ownertrail-pro'), true) ? Event::SEVERITY_CRITICAL : Event::SEVERITY_HIGH;

        if ($open) {
            if ($result['baselined'] > 0) {
                /* translators: 1: number of files, 2: plugin, theme or WordPress */
                $this->emit($c['slug'], 'R6', Event::SEVERITY_INFO, sprintf(_n('Changed in an open area: %1$d file in %2$s.', 'Changed in an open area: %1$d files in %2$s.', $result['baselined'], 'ownertrail'), $result['baselined'], $c['name']), $result['baselined_files'], $result['hashes']);
            }

            return;
        }
        $this->noteRestored($c['slug'], $result);
        if (!empty($result['reversioned'])) {
            $count = count($result['reversioned']);
            $this->emit($c['slug'], 'R6', Event::SEVERITY_MEDIUM, sprintf(
                /* translators: 1: number of files, 2: plugin or theme, 3: old version, 4: new version */
                _n('%1$d file in %2$s differs from the copy OwnerTrail saw, and its version changed from %3$s to %4$s without an update through WordPress.', '%1$d files in %2$s differ from the copy OwnerTrail saw, and its version changed from %3$s to %4$s without an update through WordPress.', $count, 'ownertrail'),
                $count,
                $c['name'],
                (string) $result['version_from'],
                (string) $c['version']
            ), $result['reversioned'], $result['hashes']);
        }
        if ($result['changed'] !== array()) {
            // Judged by what changed. Malware shapes in the change: critical.
            // A file wordpress.org vouches for: nobody edits those, high. A
            // theme, a premium plugin or the site's own code with no sign of
            // malware: most likely an edit, medium, and no alarm.
            $risky = false;
            foreach ($result['changed'] as $path) {
                $risky = $risky || (isset($result['suspicious'][$path]) && Event::serious(Inspector::severity($result['suspicious'][$path], Inspector::STRICT)));
            }
            $vouched = $official !== null || !empty($result['verified_before']);
            $severity = $risky ? Event::SEVERITY_CRITICAL : ($vouched || $serious === Event::SEVERITY_CRITICAL ? $serious : Event::SEVERITY_MEDIUM);
            $count = count($result['changed']);
            $summary = $severity === Event::SEVERITY_MEDIUM
                /* translators: 1: number of files, 2: plugin, theme or WordPress */
                ? sprintf(_n('%1$d file changed in %2$s. No signs of malware in the change.', '%1$d files changed in %2$s. No signs of malware in the change.', $count, 'ownertrail'), $count, $c['name'])
                /* translators: 1: number of files, 2: plugin, theme or WordPress */
                : sprintf(_n('%1$d file changed in %2$s.', '%1$d files changed in %2$s.', $count, 'ownertrail'), $count, $c['name']);
            $this->emit($c['slug'], 'R6', $severity, $summary, $result['changed'], $result['hashes'], $this->seen($result['changed'], $result));
        }
        if ($result['added'] !== array()) {
            // Code is serious wherever it appears. Another unknown file in
            // WordPress's own folders is worth a look; one at the root is
            // usually a host's or a search engine's, unless it is PHP.
            $buckets = array(Event::SEVERITY_HIGH => array(), Event::SEVERITY_MEDIUM => array(), Event::SEVERITY_LOW => array());
            foreach ($result['added'] as $path) {
                $code = Checker::code($path) || in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), Inspector::CODE_TYPES, true);
                $buckets[$code || isset($result['suspicious'][$path]) ? Event::SEVERITY_HIGH : (strpos($path, '/') === false ? Event::SEVERITY_LOW : Event::SEVERITY_MEDIUM)][] = $path;
            }
            if ($buckets[Event::SEVERITY_HIGH] !== array()) {
                /* translators: 1: number of files, 2: plugin, theme or WordPress */
                $this->emit($c['slug'], 'R7', $serious, sprintf(_n('%1$d unexpected code file in %2$s.', '%1$d unexpected code files in %2$s.', count($buckets[Event::SEVERITY_HIGH]), 'ownertrail'), count($buckets[Event::SEVERITY_HIGH]), $c['name']), $buckets[Event::SEVERITY_HIGH], $result['hashes'], $this->seen($buckets[Event::SEVERITY_HIGH], $result));
            }
            foreach (array(Event::SEVERITY_MEDIUM, Event::SEVERITY_LOW) as $severity) {
                if ($buckets[$severity] !== array()) {
                    /* translators: 1: number of files, 2: plugin, theme or WordPress */
                    $this->emit($c['slug'], 'R7', $severity, sprintf(_n('%1$d file in %2$s that is not part of it.', '%1$d files in %2$s that are not part of it.', count($buckets[$severity]), 'ownertrail'), count($buckets[$severity]), $c['name']), $buckets[$severity], $result['hashes'], $this->seen($buckets[$severity], $result));
                }
            }
        }
        if ($result['missing'] !== array() && $result['changed'] === array()) {
            /* translators: 1: number of files, 2: plugin, theme or WordPress */
            $this->emit($c['slug'], 'R6', Event::SEVERITY_LOW, sprintf(_n('%1$d file missing from %2$s.', '%1$d files missing from %2$s.', count($result['missing']), 'ownertrail'), count($result['missing']), $c['name']), $result['missing']);
        }
        if ($result['backdated'] !== array()) {
            $files = array_keys($result['backdated']);
            $serious = array_intersect($files, array_merge($result['added'], array_keys($result['suspicious']))) !== array();
            /* translators: 1: number of files, 2: plugin, theme or WordPress */
            $this->emit($c['slug'], 'R13', $serious ? Event::SEVERITY_HIGH : Event::SEVERITY_MEDIUM, sprintf(_n('%1$d file in %2$s carries a back-dated time.', '%1$d files in %2$s carry back-dated times.', count($files), 'ownertrail'), count($files), $c['name']), $files, $result['hashes'], array('reasons' => $result['backdated']) + $this->seen($files, $result));
        }
    }

    /** First-seen times for a finding's files. */
    private function seen(array $files, array $result): array
    {
        $first = isset($result['first_seen']) && is_array($result['first_seen']) ? array_intersect_key($result['first_seen'], array_flip(array_slice($files, 0, 50))) : array();

        return $first === array() ? array() : array('first_seen' => $first);
    }

    /** R10: what files nothing vouches for contain, by kind. */
    private function emitSuspicious(string $slug, string $name, array $result): void
    {
        // One finding per category, so a README note never shares a row
        // (or an alert) with malware.
        $groups = array();
        foreach (isset($result['suspicious']) ? $result['suspicious'] : array() as $path => $signals) {
            $severity = Inspector::severity($signals, Inspector::STRICT);
            if ($severity !== '') {
                $groups[$severity][$path] = array_keys($signals);
            }
        }
        foreach ($groups as $severity => $reasons) {
            $files = array_keys($reasons);
            $count = count($files);
            if ($severity === Event::SEVERITY_CRITICAL) {
                /* translators: 1: number of files, 2: plugin, theme or WordPress */
                $summary = sprintf(_n('%1$d file in %2$s looks like malware.', '%1$d files in %2$s look like malware.', $count, 'ownertrail'), $count, $name);
            } elseif ($severity === Event::SEVERITY_HIGH) {
                /* translators: 1: number of files, 2: plugin, theme or WordPress */
                $summary = sprintf(_n('%1$d suspicious file in %2$s.', '%1$d suspicious files in %2$s.', $count, 'ownertrail'), $count, $name);
            } elseif ($severity === Event::SEVERITY_INFO) {
                /* translators: 1: number of files, 2: plugin, theme or WordPress */
                $summary = sprintf(_n('%1$d note about a file in %2$s.', '%1$d notes about files in %2$s.', $count, 'ownertrail'), $count, $name);
            } else {
                /* translators: 1: number of files, 2: plugin, theme or WordPress */
                $summary = sprintf(_n('%1$d file in %2$s should not be on a live site.', '%1$d files in %2$s should not be on a live site.', $count, 'ownertrail'), $count, $name);
            }
            $extra = array('reasons' => array_slice($reasons, 0, 50, true)) + $this->seen($files, $result);
            $shield = array_intersect_key(isset($result['shield']) ? $result['shield'] : array(), $reasons);
            if ($shield !== array()) {
                $extra['shield'] = $shield;
            }
            $this->emit($slug, 'R10', $severity, $summary, $files, isset($result['hashes']) ? $result['hashes'] : array(), $extra);
        }
    }

    /**
     * An open R10 finding none of whose files is flagged any more. Files
     * still there and unchanged mean the rules changed (a false alarm now
     * fixed): closed as no longer found. Files gone: noted as removed and
     * left open, like any other code finding.
     */
    private function closeStaleSuspicious(string $slug, string $root, array $result): void
    {
        if (!empty($result['truncated'])) {
            return;
        }
        $flagged = isset($result['suspicious']) ? $result['suspicious'] : array();
        $events = $this->plugin->events();
        foreach ($events->forSlugSince($slug, 0) as $event) {
            if ($event->id === null || $event->ruleId !== 'R10' || $event->acknowledgedAt !== null || isset($event->detail['restored_at']) || !empty($event->detail['first_sweep'])) {
                continue;
            }
            $files = isset($event->detail['files']) && is_array($event->detail['files']) ? array_map('strval', $event->detail['files']) : array();
            if ($files === array() || array_intersect_key(array_flip($files), $flagged) !== array()) {
                continue;
            }
            $present = 0;
            foreach ($files as $path) {
                $present += (int) (PathGuard::resolve($root, $path) !== null);
            }
            if ($present === count($files)) {
                $events->acknowledge((int) $event->id, 0, time(), \OwnerTrail\Storage\Findings::NO_LONGER_FOUND);
            } else {
                $events->markRestored((int) $event->id, time());
            }
        }
    }

    /** R14: development folders (.git, .github...) in one package, as one low note. Not malware. */
    private function emitDevFiles(string $slug, string $name, array $result): void
    {
        $folders = array();
        foreach (isset($result['devfiles']) ? $result['devfiles'] : array() as $path) {
            $parts = explode('/', (string) $path);
            foreach ($parts as $i => $part) {
                if ($part !== '' && $part[0] === '.') {
                    $folders[implode('/', array_slice($parts, 0, $i + 1)) . '/'] = true;
                    break;
                }
            }
        }
        if ($folders === array()) {
            return;
        }
        $list = array_keys($folders);
        sort($list);
        /* translators: 1: plugin, theme or WordPress, 2: number of folders */
        $this->emit($slug, 'R14', Event::SEVERITY_LOW, sprintf(_n('Development files on a live site in %1$s (not malware): %2$d folder.', 'Development files on a live site in %1$s (not malware): %2$d folders.', count($list), 'ownertrail'), $name, count($list)), $list);
    }

    /** Hidden folders at the WordPress root (.tmb, .private...): never WordPress's. */
    private function rootFolders(string $root, array $result): array
    {
        $names = is_dir($root) ? scandir($root) : false;
        foreach (is_array($names) ? $names : array() as $name) {
            $name = (string) $name;
            if ($name === '.' || $name === '..' || $name === '' || $name[0] !== '.' || !is_dir($root . '/' . $name) || is_link($root . '/' . $name)) {
                continue;
            }
            $signals = Inspector::counted(Inspector::names($name . '/'), Inspector::STRICT);
            if ($signals !== array()) {
                $result['suspicious'][$name . '/'] = $signals;
            }
        }

        return $result;
    }

    /**
     * The first full check is done. When it found anything serious, say so
     * once, plainly: the copies OwnerTrail first saw may already be infected.
     */
    private function sweepDone(): void
    {
        // Pro's quick pass reads nothing again, so it cannot count as the weekly re-read.
        if (!$this->quick && $this->rehashDue()) {
            update_option(self::REHASH_OPTION, time(), false);
        }
        $sweep = get_option(self::FIRST_SWEEP_OPTION, array());
        if (!is_array($sweep) || !isset($sweep['started']) || isset($sweep['done'])) {
            return;
        }
        $sweep['done'] = time();
        update_option(self::FIRST_SWEEP_OPTION, $sweep, false);
        $serious = 0;
        foreach ($this->plugin->events()->since((int) $sweep['started'], 500, Event::SEVERITY_HIGH) as $event) {
            if (in_array($event->ruleId, array('R6', 'R7', 'R9', 'R10', 'R12', 'R13'), true)) {
                $serious++;
            }
        }
        if ($serious === 0) {
            return;
        }
        $event = new Event('site', 'R10', Event::SEVERITY_HIGH, sprintf(
            /* translators: %d: number of serious findings */
            _n('The site may already be compromised: the first full check found %d serious problem. Anything not verified against wordpress.org or a vendor zip is not trusted, even where it matches the first copy OwnerTrail saw.', 'The site may already be compromised: the first full check found %d serious problems. Anything not verified against wordpress.org or a vendor zip is not trusted, even where it matches the first copy OwnerTrail saw.', $serious, 'ownertrail'),
            $serious
        ), array('first_sweep' => true, 'files' => array()), time());
        $this->plugin->events()->insert($event);
        \OwnerTrail\Notify\UrgentAlert::take($event, false);
    }

    private function rehashDue(): bool
    {
        return time() - (int) get_option(self::REHASH_OPTION, 0) > self::REHASH_EVERY;
    }

    /** When WordPress was installed: the first account's registration. 0 when unknown. */
    private function installedAt(): int
    {
        $known = (int) get_option(self::INSTALLED_OPTION, 0);
        if ($known > 0 || !function_exists('get_users')) {
            return $known;
        }
        $users = get_users(array('number' => 1, 'orderby' => 'registered', 'order' => 'ASC', 'fields' => array('user_registered')));
        $first = is_array($users) && isset($users[0]->user_registered) ? (int) strtotime($users[0]->user_registered . ' UTC') : 0;
        if ($first > 0) {
            update_option(self::INSTALLED_OPTION, $first, false);
        }

        return $first;
    }

    /** @return array<string, string> zone key => its folder, for the zones this site has */
    private function zones(): array
    {
        $out = array();
        if (!defined('WP_CONTENT_DIR')) {
            return $out;
        }
        foreach (self::ZONES as $key => $folder) {
            $root = $key === 'zone:languages' && defined('WP_LANG_DIR') ? WP_LANG_DIR : WP_CONTENT_DIR . '/' . $folder;
            if (is_dir($root)) {
                $out[$key] = $root;
            }
        }

        return $out;
    }

    const LOCK_GAPS_OPTION = 'ownertrail_lock_gaps';

    /** Once per plugin version: can this plugin change code despite Code lock? */
    private function scanLockGaps(string $slug, array $c): void
    {
        if (in_array($slug, array('ownertrail', 'ownertrail-pro'), true)) {
            return;
        }
        $all = get_option(self::LOCK_GAPS_OPTION, array());
        $all = is_array($all) ? $all : array();
        if (isset($all[$slug]['version']) && $all[$slug]['version'] === $c['version']) {
            return;
        }
        // A single-file plugin shares its folder with every other plugin: list check only.
        $reasons = isset($c['options']['files'])
            ? (LockGaps::knownKind($slug) !== '' ? array(LockGaps::KNOWN) : array())
            : LockGaps::scan($slug, $c['root']);
        $all[$slug] = array('version' => $c['version'], 'name' => $c['name'], 'reasons' => $reasons);
        update_option(self::LOCK_GAPS_OPTION, $all, false);
    }

    /** R9's reader, or null where there is no WordPress install to read (unit tests). */
    private function bootstrapGuard(): ?BootstrapGuard
    {
        if ($this->bootstrap === false) {
            $this->bootstrap = BootstrapGuard::fromWordPress($this->plugin);
        }

        return $this->bootstrap;
    }

    /** Whether the owner opened this area to change (Settings: areas open to change). */
    public function isOpen(string $key): bool
    {
        $open = (array) $this->plugin->settings()->get('open_areas', array());
        $isOpen = in_array($key, $open, true)
            || ($key === 'core' && in_array('core', $open, true))
            || (strpos($key, 'plugin:') === 0 && in_array('plugins', $open, true))
            || (strpos($key, 'theme:') === 0 && in_array('themes', $open, true));

        /**
         * Filters whether a part of the site is open to change right now.
         * OwnerTrail Pro opens a developer's areas for the length of their
         * access. A change in an open area is noted quietly; anywhere else it
         * is a serious finding.
         *
         * @since 1.2.0
         *
         * @param bool   $isOpen
         * @param string $key    the component, e.g. "plugin:akismet", "theme:twentytwentyfive", "core"
         */
        return (bool) apply_filters('ownertrail_area_open', $isOpen, $key);
    }

    /** @return array<string, array{name: string, slug: string, root: string, version: string, official: ?callable, options: array}> */
    public function components(): array
    {
        if ($this->components === null) {
            $this->components = $this->siteComponents();
        }

        return $this->components;
    }

    private function siteComponents(): array
    {
        $sums = $this->sums;
        $version = (string) get_bloginfo('version');
        $locale = (string) get_locale();
        $out = array(
            // Every file in wp-admin, wp-includes and the root counts, whatever
            // its extension: the October 2026 loader hid in .ttf, .gif and .png
            // files there, and a root file-manager shell sat beside wp-load.php.
            'core' => array('name' => 'WordPress', 'slug' => 'wordpress', 'root' => ABSPATH, 'version' => $version, 'official' => static function () use ($sums, $version, $locale) {
                return $sums->core($version, $locale) ?: $sums->core($version, 'en_US');
            }, 'options' => array('dirs' => array('wp-admin', 'wp-includes'), 'addedAtRoot' => true, 'allFiles' => true, 'rootAllow' => self::ROOT_ALLOW, 'rootAllowPattern' => self::ROOT_ALLOW_PATTERN)),
            // Site configuration: a fingerprint only. wp-config.php's contents
            // are never shown or emailed; it holds the database password.
            'config' => array('name' => __('Site configuration', 'ownertrail'), 'slug' => 'config', 'root' => ABSPATH, 'version' => '', 'official' => null, 'options' => array('files' => array('wp-config.php', '.htaccess', '.user.ini'))),
            // Drop-ins (object-cache.php, advanced-cache.php, db.php...) and any
            // loose PHP in wp-content itself; its folders are other parts.
            'wp-content' => array('name' => __('wp-content folder and drop-ins', 'ownertrail'), 'slug' => 'wp-content', 'root' => WP_CONTENT_DIR, 'version' => '', 'official' => null, 'options' => array('dirs' => array())),
        );
        if (defined('WPMU_PLUGIN_DIR') && is_dir(WPMU_PLUGIN_DIR)) {
            // Must-use plugins run on every request and never appear in Plugins.
            $out['mu-plugins'] = array('name' => __('Must-use plugins', 'ownertrail'), 'slug' => 'mu-plugins', 'root' => WPMU_PLUGIN_DIR, 'version' => '', 'official' => null, 'options' => array('rootAllowPattern' => self::MU_ALLOW_PATTERN));
        }
        $state = $this->plugin->state();
        foreach ($this->plugin->inventory()->collect() as $slug => $data) {
            $folder = dirname((string) $data['file']);
            $single = $folder === '.' || $folder === '';
            $record = $state->find((string) $slug);
            $directory = $record === null || ($record->snapshot->origin === 'directory' && $record->snapshot->foundInDirectory);
            // WordPress's bundled hello.php is not byte-for-byte the Hello Dolly
            // release on wordpress.org, and core's checksums leave it out: compare
            // it with the first copy OwnerTrail saw, like a theme.
            if ($single && isset(\OwnerTrail\Scan\InventoryCollector::DIRECTORY_SLUGS[(string) $data['file']])) {
                $directory = false;
            }
            $pluginVersion = (string) $data['version'];
            $key = 'plugin:' . $slug;
            $vendor = $directory ? null : $this->vendorOfficial($key, $pluginVersion);
            $out[$key] = array(
                'name' => (string) ($data['name'] !== '' ? $data['name'] : $slug),
                'slug' => (string) $slug,
                // A single-file plugin (hello.php) lives in the plugins folder itself.
                'root' => $single ? WP_PLUGIN_DIR : WP_PLUGIN_DIR . '/' . $folder,
                'version' => $pluginVersion,
                'official' => $directory ? static function () use ($sums, $slug, $pluginVersion) {
                    return $sums->plugin((string) $slug, $pluginVersion);
                } : $vendor,
                'options' => $single ? array('files' => array(basename((string) $data['file']))) : array(),
            );
        }
        // Every theme, not just the one in use: an unused default theme's
        // functions.php was one of the October 2026 infection hosts.
        $active = array_unique(array(get_stylesheet(), get_template()));
        foreach (function_exists('wp_get_themes') ? wp_get_themes() : array() as $stylesheet => $theme) {
            $stylesheet = (string) $stylesheet;
            if (!$theme->exists()) {
                continue;
            }
            $key = 'theme:' . $stylesheet;
            $themeVersion = (string) $theme->get('Version');
            $root = (string) $theme->get_stylesheet_directory();
            $out[$key] = array(
                /* translators: %s: theme name */
                'name' => in_array($stylesheet, $active, true) ? (string) $theme->get('Name') : sprintf(__('%s (not in use)', 'ownertrail'), (string) $theme->get('Name')),
                'slug' => 'theme-' . $stylesheet,
                'root' => $root,
                'version' => $themeVersion,
                'official' => $this->vendorOfficial($key, $themeVersion) ?: function () use ($key, $stylesheet, $themeVersion, $root) {
                    return $this->themeOfficial($key, $stylesheet, $themeVersion, $root);
                },
                'options' => array(),
            );
        }

        return $out;
    }

    /** A verified manifest stored for this part and version (a vendor zip, or a wordpress.org theme zip), as Checker's official list. */
    private function vendorOfficial(string $key, string $version): ?callable
    {
        $stored = (new ManifestStore())->get($key, $version);
        if ($stored === null) {
            return null;
        }

        return function () use ($key, $stored) {
            $this->trust[$key] = $stored['source'] === ManifestStore::SOURCE_VENDOR ? 'vendor' : 'wordpress.org theme zip';

            return ZipManifest::asOfficial($stored['files']);
        };
    }

    /**
     * A theme published on wordpress.org, compared file by file with its
     * official zip (wordpress.org publishes no theme checksums). Fetched at
     * most once per version; a theme that is not there, or whose files do
     * not match that release at all (a premium theme with the same folder
     * name), stays compared with its first copy.
     */
    private function themeOfficial(string $key, string $stylesheet, string $version, string $root): ?array
    {
        $tried = get_option(self::THEME_TRIED_OPTION, array());
        $tried = is_array($tried) ? $tried : array();
        if (isset($tried[$stylesheet]) && $tried[$stylesheet] === $version) {
            return null;
        }
        $source = ThemeSource::fromWordPress();
        $manifest = $source->manifest($stylesheet, $version);
        // Remembered only once wordpress.org gave a definite answer: a
        // network failure is asked again next time.
        if ($manifest !== null || $source->definite) {
            $tried[$stylesheet] = $version;
            update_option(self::THEME_TRIED_OPTION, $tried, false);
        }
        if ($manifest === null) {
            return null;
        }
        $present = array();
        foreach (array_keys($manifest['files']) as $path) {
            if (PathGuard::resolve($root, (string) $path) !== null) {
                $present[] = (string) $path;
            }
        }
        if (ZipManifest::overlap($manifest, $present) < 0.8) {
            return null;
        }
        (new ManifestStore())->put($key, $version, ManifestStore::SOURCE_WORDPRESS, $manifest, array('time' => time()));
        $this->trust[$key] = 'wordpress.org theme zip';

        return ZipManifest::asOfficial($manifest);
    }

    /** Uploads hold media, never code: any PHP file there is unexpected. */
    private function checkUploads(): void
    {
        $root = $this->uploads;
        if ($root === null) {
            $dir = wp_upload_dir(null, false);
            $root = isset($dir['basedir']) ? (string) $dir['basedir'] : '';
        }
        $this->checkZone(self::UPLOADS, $root, __('Uploads', 'ownertrail'), 'uploads');
    }

    /**
     * A folder where code never belongs: uploads, languages, fonts, the
     * upgrade folders and backup plugins' folders. Any PHP file is
     * unexpected (a translation file that only returns its strings, and an
     * empty "silence is golden" index.php, excepted); .htaccess and
     * .user.ini are recorded and reported when they change or switch PHP
     * back on; folder and file names and the first bytes of new media are
     * checked for the shapes malware takes. Media is never read in full.
     *
     * @param string $prefix the folder as it sits in wp-content, so names like uploads/wpo/ are recognised
     */
    private function checkZone(string $key, string $root, string $name, string $prefix): void
    {
        $this->component = $key;
        $base = $root !== '' ? realpath($root) : false;
        if ($base === false) {
            return;
        }
        $base = str_replace(chr(92), '/', $base);
        $found = array();
        $changedConfig = array();
        $suspicious = array();
        $shields = array();
        $stored = $this->files->forComponent($key);
        $runs = get_option(self::ZONE_RUNS_OPTION, array());
        $runs = is_array($runs) ? $runs : array();
        // A clean zone stores no rows: whether it was looked at before is the run time.
        $firstLook = !isset($runs[$key]);
        $since = isset($runs[$key]) ? (int) $runs[$key] - 60 : 0;
        $started = time();
        $grace = in_array($prefix, array('upgrade', 'upgrade-temp-backup'), true) ? self::UPGRADE_GRACE : 0;
        $seen = 0;
        $cursors = get_option(self::ZONE_CURSOR_OPTION, array());
        $cursors = is_array($cursors) ? $cursors : array();
        $resumeAt = isset($cursors[$key]) ? (int) $cursors[$key] : 0;
        $present = array();
        // Best effort: a big first sweep of uploads should not be cut off by
        // the default 30-second limit (ignored where the host forbids it).
        if (function_exists('set_time_limit')) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged, WordPress.PHP.NoSilencedErrors.Discouraged -- best effort so a big first sweep of uploads is not cut off at 30s; silently ignored where the host forbids it.
            @set_time_limit(0);
        }
        $deadline = ($this->clock)() + self::ZONE_TIME_BUDGET;
        $unreadable = false;
        $walk = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            static function (\SplFileInfo $f) use (&$unreadable): bool {
                if ($f->isDir() && !$f->isReadable()) {
                    $unreadable = true;

                    return false;
                }

                return !$f->isLink();
            }
        ), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD);
        $overTime = false;
        foreach ($walk as $file) {
            if (++$seen > self::MAX_UPLOAD_ENTRIES) {
                break;
            }
            // Resuming: entries read by an earlier slice are skipped by count
            // (only their names are listed, nothing is opened).
            if ($seen <= $resumeAt) {
                continue;
            }
            // Stop cleanly before the request is killed; what was read stands,
            // the rest is picked up next run, and the part is marked truncated.
            if ((($seen - $resumeAt) & 1023) === 0 && ($this->clock)() > $deadline) {
                $overTime = true;
                break;
            }
            $relative = ltrim(substr(Checker::slashes($file->getPathname()), strlen($base)), '/');
            if (!PathGuard::relative($relative)) {
                continue;
            }
            // Read from the canonical OS path. The walk's base is stored with
            // forward slashes, so on Windows getPathname() is a mixed-separator
            // path that file_get_contents can reject ("Invalid argument"),
            // which would drop a payload to a plain "unexpected file".
            $absolute = $file->getRealPath();
            if ($absolute === false) {
                continue;
            }
            $present[$relative] = true;
            $lower = strtolower($file->getFilename());
            $signals = Inspector::counted(Inspector::names($prefix . '/' . $relative), Inspector::STRICT);
            // .htaccess and .user.ini can switch PHP back on: recorded on the
            // first look, reported when they change or appear.
            if (in_array($lower, Checker::SENSITIVE, true)) {
                $hash = (string) hash_file('sha256', $absolute);
                $row = isset($stored[$relative]) ? $stored[$relative] : null;
                if ($row === null ? !$firstLook : ($row['hash'] !== $hash && $row['state'] !== 'expected')) {
                    $changedConfig[] = $relative;
                }
                if ($lower === '.htaccess') {
                    $rules = (string) file_get_contents($absolute, false, null, 0, 65536);
                    $shield = Inspector::htaccessShield($rules);
                    $line = $shield === null ? Inspector::htaccessEnablesPhp($rules) : null;
                    if ($shield !== null) {
                        $signals['htaccess_shield'] = array($shield['line']);
                        $shields[$relative] = array('name' => $shield['name'], 'found' => Inspector::shieldTargets($absolute, $shield['name']));
                    } elseif ($line !== null) {
                        $signals['htaccess_enables_php'] = array($line);
                    }
                }
                $this->files->put($key, $relative, array('hash' => $hash, 'source' => 'baseline', 'state' => 'ok', 'version' => '', 'checked' => time()));
            } elseif (in_array(strtolower($file->getExtension()), self::UPLOAD_TYPES, true)) {
                $row = isset($stored[$relative]) ? $stored[$relative] : null;
                // A translation file is proven harmless only by reading all of
                // it (they run to a few megabytes); anything else, its start.
                $l10n = substr(strtolower($relative), -9) === '.l10n.php';
                $head = (string) file_get_contents($absolute, false, null, 0, $l10n ? 8388608 : 65536);
                if ($row !== null && $row['state'] === 'expected') {
                    // "That was us" stands: the row stays, so the next pass does not raise it again.
                    $this->files->put($key, $relative, array('checked' => time()) + $row);
                    if ($signals !== array()) {
                        $suspicious[$relative] = $signals;
                    }
                    continue;
                }
                if (self::harmlessPhp($prefix, $relative, $head)
                    || ($grace > 0 && $started - (int) $file->getCTime() < $grace)) {
                    $this->files->delete($key, $relative);
                    if ($signals !== array()) {
                        $suspicious[$relative] = $signals;
                    }
                    continue;
                }
                $found[] = $relative;
                if ($l10n) {
                    // Named like a translation, but more than strings: critical.
                    $signals['fake_translation'] = array();
                }
                $signals += Inspector::counted(Inspector::content($relative, $head, Inspector::STRICT), Inspector::STRICT);
                $this->files->put($key, $relative, array('hash' => '', 'source' => 'baseline', 'state' => 'added', 'version' => '', 'checked' => time()));
            } elseif ($firstLook || (int) $file->getCTime() >= $since) {
                // New media: its first bytes only. PHP or gzip where an image
                // or font should start is the trick; a whole-file read of
                // every upload is not worth what it costs a small host.
                $head = (string) file_get_contents($absolute, false, null, 0, 4096);
                $signals += Inspector::counted(Inspector::content($relative, $head, Inspector::LOOSE), Inspector::LOOSE);
                if ($signals !== array()) {
                    $this->files->put($key, $relative, array('hash' => '', 'source' => 'seen', 'state' => 'ok', 'version' => '', 'checked' => time(), 'flags' => 'L' . Inspector::RULES_VERSION . ':' . implode(',', array_keys($signals))));
                }
            } elseif (isset($stored[$relative]) && $stored[$relative]['source'] === 'seen' && strpos((string) $stored[$relative]['flags'], 'L' . Inspector::RULES_VERSION . ':') === 0) {
                // Unchanged media found suspicious before stays listed.
                $signals += array_fill_keys(array_filter(explode(',', substr((string) $stored[$relative]['flags'], strlen('L' . Inspector::RULES_VERSION . ':')))), array());
            }
            if ($signals !== array()) {
                $suspicious[$relative] = $signals;
            }
        }
        $truncated = $seen > self::MAX_UPLOAD_ENTRIES || $unreadable || $overTime || $resumeAt > 0;
        // Out of time: remember where to start next run. Finished: start over next time.
        if ($overTime) {
            $cursors[$key] = $seen;
        } else {
            unset($cursors[$key]);
        }
        update_option(self::ZONE_CURSOR_OPTION, $cursors, false);
        if (!$truncated) {
            foreach ($stored as $path => $row) {
                if (!isset($present[$path]) && ($row['state'] === 'added' || $row['state'] === 'expected' || $row['source'] === 'seen')) {
                    $this->files->delete($key, (string) $path);
                }
            }
        }
        $runs[$key] = $started;
        update_option(self::ZONE_RUNS_OPTION, $runs, false);
        sort($found);
        sort($changedConfig);
        ksort($suspicious);
        $result = array('changed' => $changedConfig, 'added' => $found, 'missing' => array(), 'baselined' => 0, 'truncated' => $truncated, 'suspicious' => $suspicious, 'backdated' => array(), 'shield' => $shields);
        $this->remember($key, $name, false, $result, 'no-code');
        $slug = $key === self::UPLOADS ? 'uploads' : $prefix;
        if ($changedConfig !== array()) {
            $this->emit($slug, 'R6', Event::SEVERITY_HIGH, $key === self::UPLOADS
                /* translators: %d: number of files */
                ? sprintf(_n('%d server configuration file changed in the uploads folder.', '%d server configuration files changed in the uploads folder.', count($changedConfig), 'ownertrail'), count($changedConfig))
                /* translators: 1: number of files, 2: folder */
                : sprintf(_n('%1$d server configuration file changed in %2$s.', '%1$d server configuration files changed in %2$s.', count($changedConfig), 'ownertrail'), count($changedConfig), $name), $changedConfig);
        }
        if ($found !== array()) {
            $this->emit($slug, 'R7', Event::SEVERITY_HIGH, $key === self::UPLOADS
                /* translators: %d: number of files */
                ? sprintf(_n('%d PHP file in the uploads folder, where only media belongs.', '%d PHP files in the uploads folder, where only media belongs.', count($found), 'ownertrail'), count($found))
                /* translators: 1: number of files, 2: folder */
                : sprintf(_n('%1$d PHP file in %2$s, where code never belongs.', '%1$d PHP files in %2$s, where code never belongs.', count($found), 'ownertrail'), count($found), $name), $found);
        }
        $this->emitSuspicious($slug, $name, $result);
        // A server rules change is taken as the new baseline at once, so only
        // a removed PHP file can be "put back"; flagged files that are gone
        // or no longer flagged close the same way as in plugins.
        $this->noteRestored($slug, $result, array('R7'));
        $this->closeStaleSuspicious($slug, $root, $result);
    }

    /**
     * PHP that belongs in a code-free folder after all: a WordPress 6.5+
     * translation file that only returns its strings, or an index.php
     * that holds nothing but comments ("Silence is golden").
     */
    private static function harmlessPhp(string $prefix, string $relative, string $content): bool
    {
        if ($prefix === 'languages' && substr(strtolower($relative), -9) === '.l10n.php') {
            return Inspector::translationOnly($content);
        }
        if (strtolower(basename($relative)) === 'index.php' && strlen($content) < 2048 && function_exists('token_get_all')) {
            foreach (token_get_all($content) as $token) {
                if (!is_array($token) || !in_array($token[0], array(T_OPEN_TAG, T_COMMENT, T_DOC_COMMENT, T_WHITESPACE, T_INLINE_HTML), true)) {
                    return false;
                }
                if ($token[0] === T_INLINE_HTML && trim($token[1]) !== '') {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    /** One finding per new state: the same open finding is never repeated. */
    /**
     * An open serious code finding whose files are all back as they should
     * be (a changed file put back, an unexpected file removed) gets a
     * "restored" note. It stays open: the owner should still know it
     * happened. Closed areas only, and never after a truncated check.
     */
    private function noteRestored(string $slug, array $result, array $rules = array('R6', 'R7')): void
    {
        if (!empty($result['truncated'])) {
            return;
        }
        $bad = array_flip(array_merge($result['changed'], $result['added'], $result['missing']));
        foreach ($this->plugin->events()->forSlugSince($slug, 0) as $event) {
            if ($event->id === null || !in_array($event->ruleId, $rules, true) || !Event::serious($event->severity)
                || $event->acknowledgedAt !== null || isset($event->detail['restored_at'])) {
                continue;
            }
            $files = isset($event->detail['files']) && is_array($event->detail['files']) ? $event->detail['files'] : array();
            if ($files !== array() && array_intersect_key($bad, array_flip(array_map('strval', $files))) === array()) {
                $this->plugin->events()->markRestored((int) $event->id, time());
            }
        }
    }

    /**
     * @param array<string, string> $hashes path => current hash, so a second edit to a flagged file is new
     * @param array                 $extra  more detail: reasons, first_seen
     */
    private function emit(string $slug, string $rule, string $severity, string $summary, array $files, array $hashes = array(), array $extra = array()): void
    {
        $files = array_values(array_slice($files, 0, 50));
        $pairs = array_intersect_key($hashes, array_flip($files));
        ksort($pairs);
        $fingerprint = $pairs === array() ? '' : md5(implode("\n", array_map(static function ($path, $hash) {
            return $path . ':' . $hash;
        }, array_keys($pairs), $pairs)));
        // The same part, rule, severity and files: seen again, not written again.
        $event = new Event($slug, $rule, $severity, $summary, array('files' => $files, 'fingerprint' => $fingerprint) + $extra, time());
        if (\OwnerTrail\Storage\Findings::record($this->plugin->events(), $event) === null) {
            return;
        }
        $record = $this->plugin->state()->find($slug);
        \OwnerTrail\Notify\UrgentAlert::take($event, $record !== null && $record->muted);
        /**
         * A code finding was recorded. The component key (core, plugin:<slug>,
         * theme:<stylesheet>, uploads) says where; OwnerTrail Pro pauses a
         * tampered plugin from here.
         *
         * @since 1.2.0
         */
        do_action('ownertrail_code_finding', $event, $this->component);
        if (Event::serious($severity) && $this->rescore !== null && strpos($slug, '-') !== 0 && $slug !== 'wordpress' && $slug !== 'uploads' && strpos($slug, 'theme-') !== 0) {
            ($this->rescore)($slug);
        }
    }

    /** @param string $trust what the files were compared with: wordpress.org, vendor, wordpress.org theme zip, first-seen */
    private function remember(string $key, string $name, bool $official, array $result, string $trust = 'first-seen'): void
    {
        $all = get_option(self::RESULTS_OPTION, array());
        $all = is_array($all) ? $all : array();
        $suspicious = array();
        $categories = array();
        foreach (isset($result['suspicious']) ? $result['suspicious'] : array() as $path => $signals) {
            $severity = Inspector::severity($signals, Inspector::STRICT);
            $categories[$severity] = (isset($categories[$severity]) ? $categories[$severity] : 0) + 1;
            if (count($suspicious) < 50) {
                $suspicious[$path] = array_keys($signals);
            }
        }
        $all[$key] = array(
            'name' => $name,
            'official' => $official,
            'trust' => $trust,
            'changed' => array_slice($result['changed'], 0, 50),
            'added' => array_slice($result['added'], 0, 50),
            'missing' => array_slice($result['missing'], 0, 50),
            'suspicious' => $suspicious,
            'categories' => $categories,
            'shield' => isset($result['shield']) ? $result['shield'] : array(),
            'devfiles' => count(isset($result['devfiles']) ? $result['devfiles'] : array()),
            'backdated' => array_slice(isset($result['backdated']) ? $result['backdated'] : array(), 0, 50, true),
            // The fourth count is new in 1.3.0; add-ons reading the first three are unaffected.
            'counts' => array(count($result['changed']), count($result['added']), count($result['missing']), count(isset($result['suspicious']) ? $result['suspicious'] : array())),
            'truncated' => (bool) $result['truncated'],
            'checked' => time(),
        );
        update_option(self::RESULTS_OPTION, $all, false);
    }

    private function continueLater(int $checked): void
    {
        $next = wp_next_scheduled(self::CONTINUE_HOOK);
        if ($this->queue() === array()) {
            // Done: the fallback this run set up for itself is not needed.
            if ($next !== false) {
                wp_clear_scheduled_hook(self::CONTINUE_HOOK);
            }

            return;
        }
        // Nothing read means another run holds the lock: try again in a
        // minute. Otherwise go on now - sooner than the fallback, if that is
        // what is waiting.
        $at = time() + ($checked === 0 ? 60 : 0);
        if ($next !== false && $next <= $at) {
            return;
        }
        if ($next !== false) {
            wp_unschedule_event($next, self::CONTINUE_HOOK);
        }
        wp_schedule_single_event($at, self::CONTINUE_HOOK);
    }
}
