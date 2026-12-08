<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class Integration_Rest
{
    private Settings $settings;

    private Account_Webhook_Subscriptions $webhookSubscriptions;

    private Account_Webhook_Receiver $webhookReceiver;

    private WordPress_Event_Deliveries $eventDeliveries;

    public function __construct(
        Settings $settings,
        Account_Webhook_Subscriptions $webhookSubscriptions,
        Account_Webhook_Receiver $webhookReceiver,
        WordPress_Event_Deliveries $eventDeliveries
    ) {
        $this->settings = $settings;
        $this->webhookSubscriptions = $webhookSubscriptions;
        $this->webhookReceiver = $webhookReceiver;
        $this->eventDeliveries = $eventDeliveries;
    }

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'register_routes']);
        add_filter('rest_pre_dispatch', [$this->webhookReceiver, 'limit_body'], 10, 3);
    }

    public function register_routes(): void
    {
        register_rest_route('maildroppa/v1', '/integrations', [
            'methods'             => 'GET',
            'callback'            => [$this, 'status'],
            'permission_callback' => [$this, 'can_manage_local'],
        ]);

        register_rest_route('maildroppa/v1', '/account-webhooks/reconcile', [
            'methods'             => 'POST',
            'callback'            => [$this, 'reconcile_account_webhooks'],
            'permission_callback' => [$this, 'can_manage_local'],
        ]);

        register_rest_route('maildroppa/v1', '/account-webhooks/(?P<event>[a-z._]+)', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'enable_account_webhook'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'disable_account_webhook'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/wordpress-event-deliveries/failed', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'failed_wordpress_event_deliveries'],
                'permission_callback' => [$this, 'can_manage_local'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'delete_failed_wordpress_event_deliveries'],
                'permission_callback' => [$this, 'can_manage_local'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/wordpress-event-deliveries/failed/(?P<id>\d+)', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'retry_failed_wordpress_event_delivery'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'delete_failed_wordpress_event_delivery'],
                'permission_callback' => [$this, 'can_manage_local'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/wordpress-user-events/undelivered', [
            'methods'             => 'DELETE',
            'callback'            => [$this, 'dismiss_undelivered_user_event'],
            'permission_callback' => [$this, 'can_manage_local'],
        ]);

        register_rest_route('maildroppa/v1', '/webhooks/account', [
            'methods'             => 'POST',
            'callback'            => [$this->webhookReceiver, 'receive'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * @return true|WP_Error
     */
    public function can_manage_local(WP_REST_Request $request)
    {
        if (! current_user_can('manage_options')) {
            return new WP_Error('maildroppa_forbidden', Translations::text('missingCapability'), ['status' => 403]);
        }

        $nonce = $request->get_header('x-wp-nonce');

        if (! is_string($nonce) || $nonce === '' || ! wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error('maildroppa_nonce_invalid', Translations::text('invalidRestNonce'), ['status' => 403]);
        }

        return true;
    }

    /** @return true|WP_Error */
    public function can_manage(WP_REST_Request $request)
    {
        $permission = $this->can_manage_local($request);
        if (is_wp_error($permission)) {
            return $permission;
        }

        if (! $this->settings->has_valid_api_key()) {
            return new WP_Error(
                'maildroppa_api_key_not_validated',
                Translations::text('apiKeyNotValidated'),
                ['status' => 401]
            );
        }

        return true;
    }

    public function status(WP_REST_Request $request): WP_REST_Response
    {
        unset($request);

        return new WP_REST_Response([
            'wordpressEventDeliveries' => $this->eventDeliveries->counts(),
            'undeliveredUserEvent'     => WordPress_User_Events::undelivered_event(),
            'accountWebhooks'          => $this->webhook_status(),
            'accountWebhookReconciliationCount' => count($this->webhookSubscriptions->reconciliation_items()),
            'receiverUrl'              => rest_url('maildroppa/v1/webhooks/account'),
        ], 200);
    }

    public function dismiss_undelivered_user_event(WP_REST_Request $request): WP_REST_Response
    {
        unset($request);

        WordPress_User_Events::clear_undelivered_event();

        return new WP_REST_Response(null, 204);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function reconcile_account_webhooks(WP_REST_Request $request)
    {
        unset($request);

        try {
            $this->webhookSubscriptions->reconcile();
        } catch (\RuntimeException $exception) {
            return new WP_Error('maildroppa_webhook_reconciliation_failed', $exception->getMessage(), ['status' => 502]);
        }

        return new WP_REST_Response([
            'remaining' => count($this->webhookSubscriptions->reconciliation_items()),
        ], 200);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function failed_wordpress_event_deliveries(WP_REST_Request $request)
    {
        $page = max(1, (int) $request->get_param('page'));

        try {
            $items = $this->eventDeliveries->failed($page);
            $total = $this->eventDeliveries->failed_count();
        } catch (\RuntimeException $exception) {
            return new WP_Error('maildroppa_wordpress_event_deliveries_unavailable', $exception->getMessage(), ['status' => 500]);
        }

        return new WP_REST_Response([
            'items'         => $items,
            'page'          => $page,
            'pageSize'      => WordPress_Event_Deliveries::FAILED_PAGE_SIZE,
            'total'         => $total,
            'retentionDays' => WordPress_Event_Deliveries::FAILED_RETENTION_DAYS,
        ], 200);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function retry_failed_wordpress_event_delivery(WP_REST_Request $request)
    {
        try {
            $this->eventDeliveries->retry_failed((int) $request->get_url_params()['id']);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_wordpress_event_delivery_not_failed', $exception->getMessage(), ['status' => 409]);
        }

        return new WP_REST_Response(['retried' => true], 200);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function delete_failed_wordpress_event_delivery(WP_REST_Request $request)
    {
        try {
            $this->eventDeliveries->delete_failed((int) $request->get_url_params()['id']);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_wordpress_event_delivery_not_failed', $exception->getMessage(), ['status' => 409]);
        }

        return new WP_REST_Response(null, 204);
    }

    public function delete_failed_wordpress_event_deliveries(WP_REST_Request $request): WP_REST_Response
    {
        unset($request);

        return new WP_REST_Response([
            'deleted' => $this->eventDeliveries->delete_all_failed(),
        ], 200);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function enable_account_webhook(WP_REST_Request $request)
    {
        $eventKey = sanitize_text_field((string) $request->get_url_params()['event']);

        try {
            $this->webhookSubscriptions->enable($eventKey);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_webhook_subscription_invalid', $exception->getMessage(), ['status' => 409]);
        } catch (\RuntimeException $exception) {
            return new WP_Error('maildroppa_webhook_subscription_failed', $exception->getMessage(), ['status' => 502]);
        }

        return new WP_REST_Response([
            'event'  => $eventKey,
            'enabled' => true,
            'action' => $this->webhookSubscriptions->action_for_event($eventKey),
        ], 201);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function disable_account_webhook(WP_REST_Request $request)
    {
        $eventKey = sanitize_text_field((string) $request->get_url_params()['event']);

        try {
            $this->webhookSubscriptions->disable($eventKey);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_webhook_subscription_invalid', $exception->getMessage(), ['status' => 409]);
        } catch (\RuntimeException $exception) {
            return new WP_Error('maildroppa_webhook_subscription_failed', $exception->getMessage(), ['status' => 502]);
        }

        return new WP_REST_Response([
            'event'   => $eventKey,
            'enabled' => false,
        ], 200);
    }

    /**
     * @return array<int,array{event:string,label:string,enabled:bool,action:string}>
     */
    private function webhook_status(): array
    {
        $enabledEvents = $this->webhookSubscriptions->enabled_events();
        $status = [];

        foreach ($this->webhookSubscriptions->event_options() as $eventKey => $label) {
            $status[] = [
                'event'   => $eventKey,
                'label'   => $label,
                'enabled' => in_array($eventKey, $enabledEvents, true),
                'action'  => $this->webhookSubscriptions->action_for_event($eventKey),
                'requiresRegistration' => in_array($eventKey, $this->webhookSubscriptions->outdated_events(), true),
            ];
        }

        return $status;
    }
}
