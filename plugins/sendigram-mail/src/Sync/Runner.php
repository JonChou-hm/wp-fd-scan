<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Sync;

use SendigramMail\Api\Client;
use SendigramMail\Rest\WebhookController;
use SendigramMail\Settings;
use SendigramMail\Support\ApiDate;

/**
 * Background sync runner. One batch per tick on the
 * sendigram_mail_run_sync_batch hook; reschedules itself until done.
 *
 * WP-Cron is the primary driver, but it cannot be relied on: it may be disabled
 * outright, and its loopback request to wp-cron.php is blocked outright by
 * HTTP basic-auth (a staging-site staple). Because a run that nothing advances
 * would otherwise sit in `queued` forever, batches can also be driven inline
 * from an ordinary authenticated request — see driveIfCronIsLate(). A transient
 * lock keeps the two paths from ever processing a batch at the same time.
 */
class Runner
{
    /** @var string */
    public const HOOK = 'sendigram_mail_run_sync_batch';

    /** @var int Users per EMS import request (<= the endpoint's 1000 cap). */
    public const BATCH_SIZE = 250;

    /**
     * @var int Distinct API validation messages listed in the error notice. A
     *          rejected batch can name a great many attributes; enough to
     *          identify the broken mapping is useful, all of them is a wall.
     */
    private const MAX_REPORTED_API_ERRORS = 5;

    /**
     * @var int Seconds the batch event may be overdue before the inline driver
     *          takes over. A false positive is cheap — the same batch simply
     *          runs in-request instead of in cron — so this favours a fast
     *          first batch over waiting on a cron tick that may never come.
     */
    public const CRON_LATE_AFTER = 30;

    /** @var string Transient held while a batch is being processed. */
    private const LOCK = 'sendigram_mail_sync_lock';

    /**
     * @var string Transient recording that a batch had to be driven in-request
     *             because the cron event was overdue. Read by the status
     *             endpoint to tell the user WP-Cron is not working on the site.
     *             Cleared the moment wp-cron delivers a tick again; the TTL is
     *             only the backstop when no further tick ever comes.
     */
    private const FALLBACK_FLAG = 'sendigram_mail_cron_fallback';

    /**
     * @var int Fallback-flag lifetime. Every inline-driven batch refreshes it,
     *          so it only has to bridge the gaps between batches of an active
     *          run — not warn for an hour after the run is over.
     */
    private const FALLBACK_TTL = 15 * MINUTE_IN_SECONDS;

    /**
     * @var int Lock lifetime. Must exceed the worst-case batch (a 30s import
     *          request plus mapping) so it never expires mid-batch, and stay
     *          well under SyncState::STALE_AFTER so a process killed while
     *          holding it cannot wedge the run.
     */
    private const LOCK_TTL = 120;

    /** Registers the cron callback. Called from Plugin::boot unconditionally. */
    public function register(): void
    {
        add_action(self::HOOK, [$this, 'runBatch']);

        // Fallback driver for sites where WP-Cron never delivers. Costs one
        // option read per admin request when no sync is in flight.
        add_action('admin_init', [$this, 'driveIfCronIsLate']);
    }

    /** Schedules the first batch immediately. */
    public function schedule(): void
    {
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_single_event(time(), self::HOOK);
        }
    }

    /**
     * Whether the batch event is overdue (or missing) and so cannot be trusted
     * to advance the run. A missing event counts as late: with a run still open
     * it means the event was stranded, and the case where a batch is executing
     * right now — which also clears the event — is covered by the lock.
     */
    public static function cronIsLate(): bool
    {
        $next = wp_next_scheduled(self::HOOK);

        if ($next === false) {
            return true;
        }

        return $next < (time() - self::CRON_LATE_AFTER);
    }

    /**
     * Runs one batch inline when WP-Cron is demonstrably not delivering.
     * Hooked on admin_init and called from the sync status endpoint, so a run
     * keeps advancing while the initiator is in the admin — on a cron-less site
     * this is the only thing that moves it at all.
     */
    public function driveIfCronIsLate(): void
    {
        // The cron path is already the driver there, and only the people who
        // may start a sync should carry one: a batch runs inline, so it must
        // not slow page loads down for anyone else.
        if (wp_doing_cron() || !current_user_can('manage_options')) {
            return;
        }

        $state = new SyncState();

        if ($state->isRunning() && !$state->isStale() && self::cronIsLate()) {
            // Record the fallback only when this request actually did the
            // work. cronIsLate() is also true while a cron-driven batch is
            // executing — wp-cron claims the single event before firing the
            // hook — and the modal polls every 2s, so stamping the flag on a
            // missing event alone would brand perfectly healthy sites as
            // cron-less. A refused lock means someone else is driving the run.
            if ($this->runBatch()) {
                set_transient(self::FALLBACK_FLAG, time(), self::FALLBACK_TTL);
            }
        }

        // The reconcile sweep is an hourly cron job too, so on a cron-less site
        // nothing would close out batches whose completion webhook never
        // arrived — and inbound webhooks are exactly what basic-auth blocks.
        Reconciler::driveIfCronIsLate();
    }

    /**
     * Processes one batch under the lock. Registered as the cron callback and
     * reused by the inline driver; whichever gets the lock does the work and
     * the other returns immediately.
     *
     * @return bool True when this call processed a batch (acquired the lock).
     */
    public function runBatch(): bool
    {
        // A tick actually delivered by wp-cron proves cron works (again):
        // drop the fallback notice right away instead of waiting out the TTL.
        if (wp_doing_cron()) {
            delete_transient(self::FALLBACK_FLAG);
        }

        if (!$this->acquireLock()) {
            return false;
        }

        try {
            $this->processBatch();
        } finally {
            $this->releaseLock();
        }

        return true;
    }

    /**
     * Claims the batch lock. get-then-set is not atomic, so a narrow race can
     * let two batches through. The damage is bounded: the import endpoint
     * upserts by email, so the repeated batch is idempotent, and because the
     * offset below is derived from the snapshot each batch read at its start,
     * both writes land on the same value rather than skipping past users.
     */
    private function acquireLock(): bool
    {
        if (get_transient(self::LOCK) !== false) {
            return false;
        }

        set_transient(self::LOCK, time(), self::LOCK_TTL);

        return true;
    }

    private function releaseLock(): void
    {
        delete_transient(self::LOCK);
    }

    /** Whether a batch is being processed right now. */
    public static function isProcessing(): bool
    {
        return get_transient(self::LOCK) !== false;
    }

    /**
     * Whether batches recently had to be driven in-request because WP-Cron was
     * not delivering. The sync still works, but the site owner should know.
     */
    public static function cronFallbackInUse(): bool
    {
        return get_transient(self::FALLBACK_FLAG) !== false;
    }

    /** Processes a single batch and reschedules if more remain. */
    private function processBatch(): void
    {
        // Claim the pending event the way wp-cron.php does before firing a hook.
        // No-op on the cron path (core already removed it); on the inline path
        // it stops a finished run from leaving an overdue event behind, which
        // would otherwise show up in Site Health forever.
        $pending = wp_next_scheduled(self::HOOK);
        if ($pending !== false) {
            wp_unschedule_event($pending, self::HOOK);
        }

        $state = new SyncState();
        $data = $state->all();

        if (($data['status'] ?? 'idle') === 'idle' || ($data['status'] ?? '') === 'done') {
            return;
        }
        if ($state->isCancelRequested()) {
            $state->update(['status' => 'cancelled']);
            return;
        }

        $roles = $data['roles'] ?? [];
        if (!is_array($roles) || $roles === []) {
            $state->update(['status' => 'error', 'message' => 'No roles selected for sync.']);
            return;
        }

        $state->update(['status' => 'running']);

        $offset = (int) ($data['offset'] ?? 0);
        $users = get_users([
            'role__in' => $roles,
            'orderby'  => 'ID',
            'order'    => 'ASC',
            'number'   => self::BATCH_SIZE,
            'offset'   => $offset,
            'fields'   => 'all',
        ]);

        if (!$users) {
            $sent = (int) ($data['sent'] ?? 0);
            $state->update(['status' => 'done']);
            (new Settings())->saveLastSync($sent, time());
            return;
        }

        $mapper = new ContactMapper($data['systemKeys'] ?? []);
        $contacts = [];
        foreach ($users as $user) {
            $mapped = $mapper->map($this->userToArray($user), $data['mapping'] ?? []);
            if ($mapped !== null) {
                $contacts[] = $mapped;
            }
        }

        if ($contacts) {
            $settings = new Settings();
            $client = new Client($settings->getApiBaseUrl(), $settings->getApiKey());

            // Per-batch secret: raw token travels in notify_url, only its hash is stored.
            $token = wp_generate_password(40, false);
            $notifyUrl = add_query_arg(
                'token',
                $token,
                rest_url(WebhookController::REST_NAMESPACE . '/import-webhook')
            );

            // Default true for forward-compat with runs whose state predates the flag.
            $updateExisting = (bool) ($data['updateExisting'] ?? true);
            $result = $client->importContacts($contacts, $data['groups'] ?? [], $notifyUrl, $updateExisting);

            if (is_wp_error($result)) {
                $errorData = $result->get_error_data();
                $message = $result->get_error_message();
                $httpStatus = (int) ($errorData['http_status'] ?? 0);

                // A 422 from the import endpoint means the EMS rejected the
                // payload as unprocessable — almost always because a mapped
                // attribute does not match a Sendigram field. Point the user at
                // the mapping so the fix is obvious.
                if ($httpStatus === 422) {
                    $message .= ' ' . __('Please check the mapped fields.', 'sendigram-mail');
                }

                $message .= self::formatApiErrors((array) ($errorData['api_errors'] ?? []));

                $state->update(['status' => 'error', 'message' => $message]);
                return;
            }

            $importId = (string) ($result['import_id'] ?? '');
            if ($importId !== '') {
                ImportLog::record(
                    (string) ($data['run_id'] ?? ''),
                    $importId,
                    hash('sha256', $token),
                    count($contacts)
                );
            }
        }

        $state->update([
            'offset' => $offset + count($users),
            'sent'   => (int) ($data['sent'] ?? 0) + count($contacts),
        ]);

        // More users likely remain — run the next batch on the next tick.
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_single_event(time(), self::HOOK);
        }
    }

    /**
     * Appends the reasons the API gave for rejecting a batch, one per line, to
     * the status message shown on the sync screen.
     *
     * Without this the user is told only "HTTP 422" and has to guess which of
     * the mapped fields the EMS objected to. The messages arrive already
     * deduplicated (see Api\ErrorResponse), and only the first few are shown so
     * that a batch failing for many distinct reasons cannot flood the notice.
     *
     * @param array<int,mixed> $apiErrors
     */
    private static function formatApiErrors(array $apiErrors): string
    {
        $apiErrors = array_values(array_filter($apiErrors, 'is_string'));
        if ($apiErrors === []) {
            return '';
        }

        $shown = array_slice($apiErrors, 0, self::MAX_REPORTED_API_ERRORS);
        $out = "\n" . implode("\n", $shown);

        if (count($shown) < count($apiErrors)) {
            $out .= "\n" . sprintf(
                /* translators: %1$d: validation errors listed; %2$d: total reported. */
                __('Showing %1$d of %2$d validation errors.', 'sendigram-mail'),
                count($shown),
                count($apiErrors)
            );
        }

        return $out;
    }

    /**
     * Flattens a WP_User into the array ContactMapper expects.
     *
     * `user_registered` is the one datetime column here and is reduced to a bare
     * date: Sendigram has no datetime type, so a raw `Y-m-d H:i:s` value fails
     * the `date_format:Y-m-d` rule on every date target and the whole batch
     * comes back as HTTP 422. See Support\ApiDate.
     *
     * @param \WP_User $user
     * @return array<string,mixed>
     */
    private function userToArray($user): array
    {
        return [
            'user_email'      => $user->user_email,
            'user_login'      => $user->user_login,
            'user_url'        => $user->user_url,
            'user_registered' => ApiDate::fromGmt((string) $user->user_registered),
            'display_name'    => $user->display_name,
            'first_name'      => $user->first_name,
            'last_name'       => $user->last_name,
            'nickname'        => $user->nickname,
            'description'     => $user->description,
            'roles'           => (array) $user->roles,
        ];
    }
}
