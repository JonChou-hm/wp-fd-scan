<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Sync;

use SendigramMail\Api\Client;
use SendigramMail\Settings;

/**
 * Pull fallback for import-batch confirmations. The webhook is the fast path,
 * but it can never arrive on sites the EMS has no route to (basic auth,
 * firewalled staging, local dev). For batches that stay `pending` past a
 * grace period this sweep asks the EMS for the import status directly — the
 * outbound direction is always available, it is how the batch was dispatched
 * — and confirms rows through the same idempotent ImportLog::confirm() path
 * the webhook uses, so whichever channel answers first wins and the other
 * no-ops.
 */
class Confirmer
{
    /**
     * @var int Seconds a row must stay pending before the pull asks the EMS.
     *          The webhook normally lands within seconds of the job
     *          finishing; polling earlier would only duplicate it.
     */
    public const GRACE = 30;

    /**
     * @var int Rows per modal-driven sweep. Keeps the admin request carrying
     *          the sweep fast even when many batches are overdue.
     */
    public const SWEEP_LIMIT = 5;

    /**
     * @var int Rows per reconciler-driven sweep: the background pass has no
     *          user waiting on it, so it may clear a whole backlog before
     *          anything is marked stale.
     */
    public const RECONCILE_LIMIT = 100;

    /** @var string Transient throttling the modal-driven sweep. */
    private const THROTTLE = 'sendigram_mail_confirm_throttle';

    /**
     * @var int Seconds between modal-driven sweeps. The modal polls every 2s;
     *          each poll must not turn into EMS requests.
     */
    private const THROTTLE_TTL = 20;

    /**
     * @var int Seconds a single sweep() call may spend before returning
     *          early; checked between requests, so the worst case is one
     *          in-flight call past the deadline. Keeps the admin request
     *          that carries the sweep responsive when the EMS is slow.
     */
    public const TIME_BUDGET = 10;

    /**
     * Throttled sweep for the sync status endpoint, which runs on every modal
     * poll. The throttle is set before sweeping so a failing sweep cannot
     * retry on every poll.
     */
    public function sweepThrottled(): void
    {
        if (get_transient(self::THROTTLE) !== false) {
            return;
        }

        set_transient(self::THROTTLE, time(), self::THROTTLE_TTL);

        $this->sweep(self::SWEEP_LIMIT);
    }

    /**
     * Asks the EMS about up to $limit longest-pending batches and confirms
     * the completed ones. A 404 (unknown id, or an older EMS without the
     * status endpoint) skips just that row — the stale timer stays its
     * backstop. A transport-level error aborts the whole sweep: every further
     * request would fail the same way.
     *
     * @param int         $limit
     * @param object|null $client Test seam; defaults to a Client built from settings.
     */
    public function sweep(int $limit = self::RECONCILE_LIMIT, $client = null): void
    {
        $rows = ImportLog::pendingOlderThan(self::GRACE, $limit);
        if (!$rows) {
            return;
        }

        if ($client === null) {
            $settings = new Settings();

            // Disconnected: every status request would just 401.
            if (!$settings->isConnected()) {
                return;
            }

            $client = new Client($settings->getApiBaseUrl(), $settings->getApiKey());
        }

        $deadline = time() + self::TIME_BUDGET;

        foreach ($rows as $row) {
            if (time() >= $deadline) {
                return; // Out of budget — the next sweep continues from here.
            }

            $body = $client->getImportStatus((string) $row->import_id);

            if (is_wp_error($body)) {
                $httpStatus = (int) ($body->get_error_data()['http_status'] ?? 0);
                if ($httpStatus === 404) {
                    continue;
                }
                return;
            }

            $status = (string) ($body['status'] ?? '');

            // The EMS job died with its retries exhausted: no summary will
            // ever come, so close the row out now instead of letting it sit
            // until the 30-minute timer does the same thing.
            if ($status === 'failed') {
                ImportLog::markStaleByImportId((string) $row->import_id);
                continue;
            }

            if ($status !== 'completed') {
                continue; // Still processing on the EMS side.
            }

            // Same validation/normalisation path as the webhook body; the
            // row's id is authoritative — it is the id we asked about. A
            // malformed import_id echo in the body must not strand the row.
            $payload = WebhookPayload::fromArray(
                array_merge((array) $body, ['import_id' => (string) $row->import_id])
            );
            if ($payload !== null) {
                ImportLog::confirm($payload['import_id'], $payload);
            }
        }
    }
}
