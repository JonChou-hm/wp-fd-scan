<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Sync;

/**
 * Typed wrapper over the sendigram_mail_sync_state option (autoload off).
 * Single source of truth for an in-flight or finished sync run.
 *
 * status: idle | queued | running | done | error | cancelled
 */
class SyncState
{
    /** @var string */
    public const OPTION = 'sendigram_mail_sync_state';

    /**
     * @var int Seconds a run may go without a heartbeat before it counts as dead.
     *
     * Generous on purpose: a batch is driven by one cron tick, and a site using
     * a real system cron instead of WP-Cron may only tick every few minutes.
     * The threshold must clear several such gaps, because declaring a live run
     * dead would let a second run start over the same users.
     */
    public const STALE_AFTER = 900; // 15 minutes

    /** @return array<string,mixed> */
    public function all(): array
    {
        $data = get_option(self::OPTION, []);

        return is_array($data) ? $data : [];
    }

    public function status(): string
    {
        return (string) ($this->all()['status'] ?? 'idle');
    }

    /**
     * Raw status check: the run has not reached a terminal status. Says nothing
     * about whether anything is still advancing it — pair with isStale().
     */
    public function isRunning(): bool
    {
        return in_array($this->status(), ['queued', 'running'], true);
    }

    /**
     * Whether a non-terminal run has stopped being advanced.
     *
     * Every batch stamps `updated_at`, so a missing heartbeat means nothing is
     * driving the run: WP-Cron never delivered the event (disabled, or its
     * loopback request blocked by basic-auth), or the batch process died
     * mid-flight. This is deliberately a plain option read with no cron
     * involvement — a cron-based watchdog cannot fire on the very sites where
     * cron is the thing that broke.
     */
    public function isStale(): bool
    {
        if (!$this->isRunning()) {
            return false;
        }

        $updatedAt = (int) ($this->all()['updated_at'] ?? 0);

        // No heartbeat at all: the run was stored before this field existed, so
        // it has been sitting since before the watchdog and must not keep
        // blocking new runs.
        if ($updatedAt <= 0) {
            return true;
        }

        return (time() - $updatedAt) > self::STALE_AFTER;
    }

    /**
     * Initialise a new run. Stores parameters and resets progress.
     *
     * @param array<int,string>    $roles
     * @param array<int,int>       $groups
     * @param array<string,string> $mapping
     * @param array<int,string>    $systemKeys
     */
    public function start(array $roles, array $groups, array $mapping, array $systemKeys, int $total, bool $updateExisting = true): void
    {
        update_option(self::OPTION, [
            'status'         => 'queued',
            'run_id'         => wp_generate_uuid4(),
            'roles'          => array_values($roles),
            'groups'         => array_values($groups),
            'mapping'        => $mapping,
            'updateExisting' => $updateExisting,
            'systemKeys'     => array_values($systemKeys),
            'total'          => $total,
            'sent'           => 0,
            'offset'         => 0,
            'cancel'         => false,
            'message'        => '',
            'updated_at'     => time(),
        ], false);
    }

    /**
     * Merges changes and refreshes the heartbeat, so every batch that reports
     * progress also proves the run is still being driven.
     *
     * @param array<string,mixed> $changes
     */
    public function update(array $changes): void
    {
        $changes['updated_at'] = time();

        update_option(self::OPTION, array_merge($this->all(), $changes), false);
    }

    public function requestCancel(): void
    {
        if ($this->isRunning()) {
            $this->update(['cancel' => true]);
        }
    }

    public function isCancelRequested(): bool
    {
        return (bool) ($this->all()['cancel'] ?? false);
    }

    public function clear(): void
    {
        delete_option(self::OPTION);
    }

    /**
     * Public progress shape for the status endpoint.
     *
     * @return array<string,mixed>
     */
    public function publicStatus(): array
    {
        $s = $this->all();

        return [
            'status'  => $s['status'] ?? 'idle',
            'run_id'  => (string) ($s['run_id'] ?? ''),
            'sent'    => (int) ($s['sent'] ?? 0),
            'total'   => (int) ($s['total'] ?? 0),
            'message' => (string) ($s['message'] ?? ''),
            'stale'   => $this->isStale(),
        ];
    }
}
