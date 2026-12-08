<?php
namespace OwnerTrail\Cron;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Plugin;
use OwnerTrail\Scan\InventoryCollector;
use OwnerTrail\Storage\Schema;

final class Scheduler
{
    const TICK = 'ownertrail_scan_tick';
    const DAILY = 'ownertrail_scan_daily';
    const CONTINUE_SCAN = 'ownertrail_scan_continue';
    const QUEUE_OPTION = 'ownertrail_scan_queue';
    const LAST_FULL_SCAN_OPTION = 'ownertrail_last_full_scan';
    const LOCK_TRANSIENT = 'ownertrail_scan_lock';
    const LOCK_SECONDS = 600;

    /**
     * Seconds one pass may spend reading plugins. Many hosts stop PHP at 30
     * seconds, and a request killed mid-pass never releases the lock, so
     * every scan would then refuse to run for ten minutes. A pass stops
     * before starting another plugin once this is spent.
     */
    const TIME_BUDGET = 20;

    /** @var Plugin */
    private $plugin;
    /** @var callable(): float */
    private $clock;

    /** @param callable(): float|null $clock seconds, for tests; microtime by default */
    public function __construct(Plugin $plugin, ?callable $clock = null)
    {
        $this->plugin = $plugin;
        $this->clock = $clock ?: static function (): float {
            return microtime(true);
        };
    }

    public static function activate(): void
    {
        Schema::install();

        if (!wp_next_scheduled(self::TICK)) {
            wp_schedule_event(time() + 60, 'hourly', self::TICK);
        }
        if (!wp_next_scheduled(self::DAILY)) {
            wp_schedule_event(time() + 300, 'daily', self::DAILY);
        }
        \OwnerTrail\Notify\WeeklySummary::schedule();
        if (!wp_next_scheduled(\OwnerTrail\Integrity\Runner::DAILY_HOOK)) {
            wp_schedule_event(time() + 900, 'daily', \OwnerTrail\Integrity\Runner::DAILY_HOOK);
        }
        if (!wp_next_scheduled(\OwnerTrail\Integrity\SearchViewCheck::DAILY_HOOK)) {
            wp_schedule_event(time() + 1800, 'daily', \OwnerTrail\Integrity\SearchViewCheck::DAILY_HOOK);
        }

        // Activation must never make a network request: it has to stay fast
        // and must not fail when the site is offline. Queue the work instead.
        Plugin::instance()->scheduler()->enqueueAll();
    }

    public static function deactivate(): void
    {
        wp_clear_scheduled_hook(self::TICK);
        wp_clear_scheduled_hook(self::DAILY);
        wp_clear_scheduled_hook(self::CONTINUE_SCAN);
        wp_clear_scheduled_hook(\OwnerTrail\Notify\WeeklySummary::HOOK);
        wp_clear_scheduled_hook(\OwnerTrail\Integrity\Runner::DAILY_HOOK);
        wp_clear_scheduled_hook(\OwnerTrail\Integrity\Runner::CONTINUE_HOOK);
        wp_clear_scheduled_hook(\OwnerTrail\Integrity\SearchViewCheck::DAILY_HOOK);
        delete_transient(\OwnerTrail\Integrity\Runner::LOCK);
        delete_transient(self::LOCK_TRANSIENT);
    }

    /**
     * Scan now: queue every plugin, read one batch while the visitor waits,
     * and hand whatever is left to a background run that starts straight
     * away rather than at the next hourly tick.
     *
     * @return array{queued: int, scanned: int}
     */
    public function scanNow(): array
    {
        $this->enqueueAll();
        $queued = count($this->queue());
        $scanned = $this->tick();
        $this->continueLater($scanned);

        return array('queued' => $queued, 'scanned' => $scanned);
    }

    /**
     * The progress bar's start: queue every plugin for the page to read one
     * at a time. A background run five minutes out finishes whatever a
     * closed tab leaves; while the page is open it does the work itself.
     *
     * @return int how many plugins are queued
     */
    public function startScan(): int
    {
        // The bar counts what is installed now: a slug left in the queue by a
        // plugin since removed would inflate the total and name a plugin that
        // is gone (the scan itself already skips it).
        $installed = array_keys($this->plugin->inventory()->collect());
        update_option(self::QUEUE_OPTION, array_values(array_intersect($this->queue(), $installed)), false);
        $this->enqueueAll();
        if (!wp_next_scheduled(self::CONTINUE_SCAN)) {
            wp_schedule_single_event(time() + 300, self::CONTINUE_SCAN);
        }

        return count($this->queue());
    }

    /**
     * The progress bar's step: read the next queued plugin. busy means
     * another scan holds the lock, so nothing was read; the page waits and
     * asks again.
     *
     * next is the plugin the following step will read, so the page can name
     * it while that request runs.
     *
     * @return array{busy: bool, slug: string, next: string, remaining: int}
     */
    public function scanOne(): array
    {
        $queue = $this->queue();
        $first = $queue !== array() ? (string) reset($queue) : '';
        if (get_transient(self::LOCK_TRANSIENT)) {
            return array('busy' => true, 'slug' => '', 'next' => $first, 'remaining' => count($queue));
        }
        $read = $this->tick(1);
        $after = $this->queue();

        return array(
            'busy' => $first !== '' && $read === 0,
            'slug' => $read > 0 ? $first : '',
            'next' => $after !== array() ? (string) reset($after) : '',
            'remaining' => count($after),
        );
    }

    /** One more batch in the background, then another, until the queue is empty. */
    public function continueScan(): void
    {
        $this->continueLater($this->tick());
    }

    private function continueLater(int $scanned): void
    {
        if ($this->queue() === array() || wp_next_scheduled(self::CONTINUE_SCAN)) {
            return;
        }
        // Nothing read means another run holds the lock: try again in a
        // minute rather than on every page load until it lets go.
        wp_schedule_single_event(time() + ($scanned === 0 ? 60 : 0), self::CONTINUE_SCAN);
    }

    public function enqueueAll(): void
    {
        // Exclude the plugin's own slug: scanning it looks it up on
        // api.wordpress.org (where it is not published) and would surface
        // as OwnerTrail flagging itself as an unrecognised, poorly-scored
        // plugin the first time a user sees the dashboard.
        $ownSlug = InventoryCollector::slugFromFile(plugin_basename(OWNERTRAIL_FILE));
        $slugs = array_keys($this->plugin->inventory()->collect());

        if ($ownSlug !== null) {
            $slugs = array_values(array_filter($slugs, static function ($slug) use ($ownSlug) {
                return $slug !== $ownSlug;
            }));
        }

        $this->enqueueSlugs($slugs);
    }

    /** @param string[] $slugs */
    public function enqueueSlugs(array $slugs, bool $front = false): void
    {
        $slugs = $this->withoutSkippedSlugs($slugs);

        $queue = ScanQueue::enqueue($this->queue(), $slugs, $front);
        update_option(self::QUEUE_OPTION, $queue, false);
    }

    /**
     * Drops any slug ownertrail_skip_plugin excludes, using the freshest installed
     * plugin data available for each -- so a slug never even reaches the
     * queue. tick() below applies the same filter again immediately before
     * scanning, so a slug already queued when the filter was added is still
     * skipped.
     *
     * @param string[] $slugs
     *
     * @return string[]
     */
    private function withoutSkippedSlugs(array $slugs): array
    {
        if ($slugs === array()) {
            return $slugs;
        }

        $inventory = $this->plugin->inventory()->collect();

        return array_values(array_filter($slugs, function ($slug) use ($inventory) {
            return !$this->isSkipped($slug, isset($inventory[$slug]) ? $inventory[$slug] : array());
        }));
    }

    /**
     * Fires ownertrail_skip_plugin.
     *
     * @since 1.0.0
     */
    private function isSkipped(string $slug, array $pluginData): bool
    {
        return $this->plugin->hooks()->applyFilters(
            'ownertrail_skip_plugin',
            false,
            array('slug' => $slug, 'pluginData' => $pluginData)
        ) === true;
    }

    /**
     * @param int|null $limit plugins this pass at most; the chunk_size setting when null
     *
     * @return int The number of slugs taken from the queue and processed this pass.
     */
    public function tick(?int $limit = null): int
    {
        if (get_transient(self::LOCK_TRANSIENT)) {
            return 0;
        }

        set_transient(self::LOCK_TRANSIENT, 1, self::LOCK_SECONDS);

        try {
            $chunkSize = $limit !== null ? $limit : (int) $this->plugin->settings()->get('chunk_size', 10);
            $split = ScanQueue::take($this->queue(), max(1, min(50, $chunkSize)));

            // Deliberately at-most-once: the taken slugs are removed from the
            // stored queue before they are scanned, so a tick that dies
            // mid-chunk loses them rather than retrying forever against a
            // poison plugin. daily()'s enqueueAll() re-queues everything
            // within 24h, which is the recovery path for a lost chunk.
            update_option(self::QUEUE_OPTION, $split['remaining'], false);

            if ($split['taken'] === array()) {
                return 0;
            }

            $inventory = $this->plugin->inventory()->collect();
            $runner = $this->plugin->runner();
            $started = ($this->clock)();
            $processed = 0;
            $unread = array();

            foreach ($split['taken'] as $i => $slug) {
                // At least one plugin a pass, so the queue always moves; then
                // no plugin that, at the average pace so far, would end past
                // the budget. The unread ones go back to the front, in order.
                $elapsed = ($processed > 0) ? ($this->clock)() - $started : 0.0;
                if ($processed > 0 && $elapsed + $elapsed / $processed > self::TIME_BUDGET) {
                    $unread = array_slice($split['taken'], $i);
                    update_option(self::QUEUE_OPTION, ScanQueue::enqueue($this->queue(), $unread, true), false);
                    break;
                }
                ++$processed;

                if (!isset($inventory[$slug])) {
                    // Uninstalled between queueing and running.
                    $this->plugin->state()->delete($slug);
                    continue;
                }

                if ($this->isSkipped($slug, $inventory[$slug])) {
                    // A slug already sitting in the queue when ownertrail_skip_plugin
                    // was added must still be excluded -- enqueueSlugs() only
                    // screens what goes IN, so this second check is what
                    // actually keeps the promise "excludes a plugin from
                    // scanning entirely." Delete its state row too, matching
                    // the uninstalled branch just above: without this, an
                    // excluded plugin keeps showing its old score on the
                    // overview forever, contradicting "entirely". Its events
                    // are left alone, per the same orphaned-events ruling as
                    // an uninstall.
                    $this->plugin->state()->delete($slug);
                    continue;
                }

                try {
                    $runner->scanSlug($slug, $inventory[$slug]);
                } catch (\Throwable $error) {
                    // One bad plugin must not stop the chunk.
                    continue;
                }
            }

            // "Last checked" is when every queued plugin had been read, so
            // it moves when the last batch is done, not when the queue fills.
            if ($split['remaining'] === array() && $unread === array()) {
                update_option(self::LAST_FULL_SCAN_OPTION, time(), false);
            }

            return $processed;
        } finally {
            delete_transient(self::LOCK_TRANSIENT);
        }
    }

    public function daily(): void
    {
        $this->enqueueAll();

        // Reconcile once a day as well: deleted_plugin and the OwnerTrail
        // screens catch most removals at once, but a folder deleted over
        // FTP on a site nobody opens is only seen here.
        $this->plugin->reconciler()->reconcile();

        $retentionDays = (int) $this->plugin->settings()->get('retention_days', 90);
        $this->plugin->events()->pruneBefore(time() - (max(7, $retentionDays) * DAY_IN_SECONDS));

        // Notification is a separate concern and is hooked here in Task 23,
        // so the scheduler never depends on a class that does not exist yet.
        //
        // @since 1.0.0
        do_action('ownertrail_daily_complete', $this->plugin);
    }

    /** @return string[] */
    public function queue(): array
    {
        $queue = get_option(self::QUEUE_OPTION, array());

        return is_array($queue) ? $queue : array();
    }
}
