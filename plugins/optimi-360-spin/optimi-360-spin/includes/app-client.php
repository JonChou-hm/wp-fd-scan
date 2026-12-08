<?php
/**
 * Optimi 360 Spin's own calls (the 360 app's contract 1.3-1.8), built on the shared core
 * in includes/client.php (CLAUDE.md 15, how-to-build 6): what only this app
 * uses stays here, in the plugin's own namespace. The headers, the envelope,
 * the five states, check, plans, signup, unbind, submit, job_status and the
 * file download are the core's.
 */

namespace Optimi\Optimi360Spin;

defined('ABSPATH') || exit;

final class AppClient extends Client
{
    /** POST /360-spin/v1/unbind with the "Before you go" answer (platform-api 19.1). */
    public function unbind_with(string $slug, string $reason, string $note = ''): array
    {
        $body = ['reason' => $reason];
        if ($note !== '') {
            $body['note'] = $note;
        }

        return $this->call($slug, 'unbind', $body, self::TIMEOUT_JOB);
    }

    /**
     * POST /360-spin/v1/check with `origins` (platform-api 13.1): the hosts
     * this site's photos live on - the site and its uploads host, which an
     * offload or CDN plugin changes - so our server may fetch from them. The
     * portal keeps the list on the service; a host that is not a bare
     * hostname is dropped there, never refused. The core's check() sends `{}`.
     */
    public function check_with(string $slug, array $origins): array
    {
        return $this->call($slug, 'check', ['origins' => array_values($origins)], self::TIMEOUT_CHECK);
    }

    /** POST label (contract 1.4): a job; the labeller's view per photo comes back as labels.json. */
    public function label(string $slug, string $requestId, int $productId, array $photos): array
    {
        return $this->submit($slug, 'label', ['request_id' => $requestId, 'product_id' => $productId, 'photos' => $photos]);
    }

    /** POST spin (contract 1.5): uses 1 spin, or a free one; our server decides which. */
    public function spin(string $slug, string $requestId, int $productId, array $photos, ?string $hint, bool $confirmed): array
    {
        return $this->submit($slug, 'spin', ['request_id' => $requestId, 'product_id' => $productId,
            'hint' => $hint, 'confirmed' => $confirmed, 'photos' => $photos]);
    }

    /** POST take (contract 1.6): an extra take of the spin, or a restore of purged files. */
    public function take(string $slug, string $requestId, int $productId, array $photos, ?string $hint, string $reason = 'another_look'): array
    {
        return $this->submit($slug, 'take', ['request_id' => $requestId, 'product_id' => $productId,
            'hint' => $hint, 'reason' => $reason, 'photos' => $photos]);
    }

    /** POST spins (contract 1.7): the app's facts per product, 1-100 ids. */
    public function spins(string $slug, array $productIds): array
    {
        return $this->call($slug, 'spins', ['product_ids' => array_values(array_map('intval', $productIds))], self::TIMEOUT_JOB);
    }

    /** POST accept (contract 1.8): a record only; charges nothing. */
    public function accept(string $slug, int $productId, string $jobId): array
    {
        return $this->call($slug, 'accept', ['product_id' => $productId, 'job_id' => $jobId], self::TIMEOUT_JOB);
    }

    /** POST cancel (contract 1.8): stops a job before its photos are fetched. */
    public function cancel(string $slug, string $jobId): array
    {
        return $this->call($slug, 'cancel', ['job_id' => $jobId], self::TIMEOUT_JOB);
    }

    /** POST report (contract 1.8): "What should be better?"; never gives anything back. */
    public function report(string $slug, string $requestId, int $productId, string $jobId, string $reason, ?int $frame): array
    {
        return $this->call($slug, 'report', ['request_id' => $requestId, 'product_id' => $productId,
            'job_id' => $jobId, 'reason' => $reason, 'frame' => $frame], self::TIMEOUT_JOB);
    }
}
