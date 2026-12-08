<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Rest;

use SendigramMail\Sync\ImportLog;
use SendigramMail\Sync\WebhookPayload;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Receives the EMS import-completion callback (notify_url). The route is public
 * because EMS sends no credentials; each call is authenticated by matching the
 * batch's import_id and its one-time token against the stored token hash.
 */
class WebhookController
{
    /** @var string */
    public const REST_NAMESPACE = 'sendigram-mail/v1';

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/import-webhook', [
            'methods'             => 'POST',
            'callback'            => [$this, 'handle'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function handle(WP_REST_Request $request): WP_REST_Response
    {
        $token   = (string) $request->get_param('token');
        $payload = WebhookPayload::fromArray((array) $request->get_json_params());

        if ($payload === null) {
            return new WP_REST_Response(['ok' => false, 'error' => 'invalid_payload'], 400);
        }

        $row = ImportLog::findByImportId($payload['import_id']);
        if ($row === null) {
            $this->debugLog('webhook for unknown import_id: ' . $payload['import_id']);
            return new WP_REST_Response(['ok' => false, 'error' => 'not_found'], 404);
        }

        if (!hash_equals((string) $row->token_hash, hash('sha256', $token))) {
            $this->debugLog('webhook token mismatch for import_id: ' . $payload['import_id']);
            return new WP_REST_Response(['ok' => false, 'error' => 'forbidden'], 403);
        }

        // Already closed (confirmed or stale): repeated callbacks are a no-op.
        if ($row->status !== 'pending') {
            return new WP_REST_Response(['ok' => true, 'idempotent' => true], 200);
        }

        ImportLog::confirm($payload['import_id'], $payload);

        return new WP_REST_Response(['ok' => true], 200);
    }

    /**
     * Auth-failure diagnostics, emitted only when WP_DEBUG is on. Silent in
     * production: the REST response already carries the outcome, and this
     * route is public, so unauthenticated callers must not be able to grow
     * the error log at will.
     */
    private function debugLog(string $message): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only, gated on WP_DEBUG.
            error_log('[sendigram-mail] ' . $message);
        }
    }
}
