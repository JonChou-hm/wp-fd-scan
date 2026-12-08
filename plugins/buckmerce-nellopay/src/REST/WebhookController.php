<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\REST;

use Buckmerce\NelloPay\Background\Scheduler;
use Buckmerce\NelloPay\Container;
use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\NelloPay\DTO\WebhookEvent;
use Buckmerce\NelloPay\NelloPay\Exception\WebhookRejectedException;
use Buckmerce\NelloPay\NelloPay\Webhook\WebhookAuthenticator;
use Buckmerce\NelloPay\NelloPay\Webhook\WebhookParser;
use Buckmerce\NelloPay\Persistence\WebhookEventStore;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * POST /wp-json/buckmerce-nellopay/v1/webhook
 *
 * Nello Pay's payment status updates (docs/WEBHOOKS_AND_EVENTS.md). Nothing about a request is
 * trusted until the shared webhook key in its "api-key" header was verified in constant time.
 *
 * An authenticated update is stored durably BEFORE it is acknowledged, and only then applied.
 * Nello Pay waits 5 seconds for HTTP 200, redelivers anything else for up to 7 days, and holds
 * back the next update of the same payment until the previous one was acknowledged. Therefore:
 *  - a stored update is always answered with 200, whatever happens while applying it
 *    (background processing finishes it);
 *  - an authenticated request that is not a usable update is answered with 200 as well, so it
 *    can never block the updates behind it;
 *  - only a request that is not authenticated (401), too large (413) or cannot be stored (503)
 *    is refused.
 */
final class WebhookController
{
    /** Last authenticated webhook (time, status, outcome) for diagnostics. */
    public const LAST_WEBHOOK_OPTION = 'buckmerce_nellopay_last_webhook';
    /** Last rejected webhook (time, reason, HTTP status); written at most once a minute. */
    public const LAST_REJECTION_OPTION = 'buckmerce_nellopay_last_webhook_rejection';
    private const REJECTION_RECORD_INTERVAL_SECONDS = 60;
    /** Seconds spent applying the update inside the webhook request (Nello Pay waits 5 seconds). */
    private const INLINE_BUDGET_SECONDS = 2;

    /** @var \WeakMap<\WP_REST_Request, true> */
    private \WeakMap $authenticated;
    /** @var \WeakMap<\WP_REST_Request, \WP_Error> */
    private \WeakMap $refused;

    public function __construct()
    {
        $this->authenticated = new \WeakMap();
        $this->refused = new \WeakMap();
    }

    public function authorize(\WP_REST_Request $request): bool|\WP_Error
    {
        // WordPress calls a permission callback again for the "Allow" header of the answer: a
        // refused request is judged, logged and recorded once.
        if (isset($this->refused[$request])) {
            return $this->refused[$request];
        }
        $logger = new Logger();
        $raw_body = (string) $request->get_body();
        if (strlen($raw_body) > WebhookParser::MAX_BODY_BYTES) {
            $logger->security('webhook_rejected', array('reason' => WebhookRejectedException::OVERSIZED_BODY, 'bytes' => strlen($raw_body)));
            self::record_rejection(WebhookRejectedException::OVERSIZED_BODY, 413);
            return $this->refused[$request] = new \WP_Error('buckmerce_invalid_webhook', 'invalid_webhook', array('status' => 413));
        }
        // The guides name the header "api-key"; the OpenAPI definition of the checkout API calls
        // the same key "x-api-key", so that name is accepted for webhooks as well (ADR-0004).
        $presented = (string) $request->get_header('api_key');
        if ('' === $presented) {
            $presented = (string) $request->get_header('x_api_key');
        }
        try {
            ( new WebhookAuthenticator(Settings::load()->webhook_key()) )->authenticate($presented);
        } catch (WebhookRejectedException $exception) {
            $status = WebhookRejectedException::NOT_CONFIGURED === $exception->reason ? 503 : 401;
            $logger->security('webhook_rejected', array('reason' => $exception->reason, 'body_sha256' => Logger::fingerprint($raw_body)));
            self::record_rejection($exception->reason, $status);
            return $this->refused[$request] = new \WP_Error('buckmerce_invalid_webhook', 'invalid_webhook', array('status' => $status));
        }
        $this->authenticated[$request] = true;
        return true;
    }

    public function handle(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if (! isset($this->authenticated[$request])) {
            return new \WP_Error('buckmerce_invalid_webhook', 'invalid_webhook', array('status' => 401));
        }
        unset($this->authenticated[$request]);
        $logger = new Logger();
        try {
            $event = WebhookParser::parse((string) $request->get_body());
        } catch (WebhookRejectedException $exception) {
            // Authenticated but unusable: acknowledged so that it cannot block later updates.
            $logger->log('warning', 'webhook_unusable', array('reason' => $exception->reason, 'body_sha256' => Logger::fingerprint((string) $request->get_body())));
            self::record_authenticated('', 'unusable_' . $exception->reason);
            return new \WP_REST_Response(array('received' => true), 200);
        }
        $container = new Container();
        try {
            $recorded = $container->event_store()->record($event);
        } catch (\Throwable $exception) {
            // Not stored: ask Nello Pay to deliver it again.
            $logger->log('error', 'webhook_store_failed', array('checkout_id' => $event->checkout_id, 'checkout_status' => $event->status, 'error_code' => Logger::fingerprint($exception->getMessage())));
            self::record_authenticated($event->status, 'store_failed');
            return new \WP_REST_Response(array('error' => 'temporarily_unavailable'), 503);
        }
        $outcome = WebhookEventStore::DUPLICATE === $recorded ? 'duplicate' : 'stored';
        // From here on the update is safe; nothing below may turn the answer into an error.
        try {
            // Scheduled first, so a crash while applying the update still leaves a job that finishes it.
            Scheduler::enqueue_event_processing();
            $outcome = $this->apply($container, $event, $outcome);
        } catch (\Throwable $exception) {
            $logger->log('error', 'webhook_inline_processing_failed', array('checkout_id' => $event->checkout_id, 'checkout_status' => $event->status, 'error_code' => Logger::fingerprint($exception->getMessage())));
        }
        $logger->log('info', 'webhook_received', array('checkout_id' => $event->checkout_id, 'checkout_status' => $event->status, 'outcome' => $outcome));
        self::record_authenticated($event->status, $outcome);
        do_action('buckmerce_nellopay_webhook_processed', $event->checkout_id, $event->status, $outcome);
        return new \WP_REST_Response(array('received' => true), 200);
    }

    /** Applies the stored updates of this checkout right away, within a small time budget. */
    private function apply(Container $container, WebhookEvent $event, string $outcome): string
    {
        if (function_exists('ignore_user_abort')) {
            // Nello Pay may give up waiting; the work in progress must still finish.
            ignore_user_abort(true);
        }
        $result = $container->event_processing()->run($event->checkout_id, self::INLINE_BUDGET_SECONDS);
        if ('ok' === $result['status'] && ! $result['more'] && 0 === $result['deferred']) {
            return 'duplicate' === $outcome ? 'duplicate' : 'processed';
        }
        return 'queued';
    }

    private static function record_authenticated(string $status, string $outcome): void
    {
        update_option(self::LAST_WEBHOOK_OPTION, array(
            'at' => gmdate('c'),
            'status' => self::code($status, 40),
            'outcome' => self::code($outcome, 40),
        ), false);
    }

    /** Throttled so unauthenticated junk traffic cannot turn into a stream of option writes. */
    private static function record_rejection(string $reason, int $status): void
    {
        $last = get_option(self::LAST_REJECTION_OPTION, array());
        $last_at = is_array($last) ? strtotime((string) ($last['at'] ?? '')) : false;
        if (false !== $last_at && $last_at > time() - self::REJECTION_RECORD_INTERVAL_SECONDS) {
            return;
        }
        update_option(self::LAST_REJECTION_OPTION, array('at' => gmdate('c'), 'reason' => self::code($reason, 40), 'status' => $status), false);
    }

    private static function code(string $value, int $length): string
    {
        return substr(preg_replace('/[^A-Za-z0-9_\-]/', '', $value) ?? '', 0, $length);
    }
}
