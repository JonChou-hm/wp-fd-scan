<?php

namespace PopupControl\REST;

use PopupControl\Auth\CapabilityChecker;
use PopupControl\Auth\TokenAuthenticator;
use PopupControl\Popup\PopupService;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * REST controller for /wp-json/popup-control/v1/popups.
 *
 * POST /popups (create_item), POST /popups/{id}/schedule-disable
 * (schedule_disable_item) and POST /popups/disable-telegram-popup
 * (disable_telegram_popup) are implemented. GET/PUT/DELETE for the plain
 * admin-UI CRUD follow the same pattern and can be added as separate
 * methods + routes without changing PopupService.
 */
class PopupController
{
    private const NAMESPACE = 'popup-control/v1';
    private const BASE = '/popups';

    public function register_routes(): void
    {
        register_rest_route(self::NAMESPACE, self::BASE, [
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'create_item'],
                'permission_callback' => [$this, 'create_item_permissions_check'],
                'args' => [],
            ],
        ]);

        register_rest_route(self::NAMESPACE, self::BASE . '/(?P<id>\d+)/schedule-disable', [
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'schedule_disable_item'],
                'permission_callback' => [$this, 'create_item_permissions_check'],
                'args' => [],
            ],
        ]);

        register_rest_route(self::NAMESPACE, self::BASE . '/disable-telegram-popup', [
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'disable_telegram_popup'],
                'permission_callback' => [$this, 'create_item_permissions_check'],
                'args' => [],
            ],
        ]);

        register_rest_route(self::NAMESPACE, self::BASE . '/telegram-popup', [
            [
                'methods' => \WP_REST_Server::READABLE,
                'callback' => [$this, 'get_telegram_popup'],
                'permission_callback' => [$this, 'create_item_permissions_check'],
                'args' => [],
            ],
        ]);
    }

    /**
     * Authentication ("who are you?") happens inside CapabilityChecker via
     * either the WP cookie/nonce session or a Bearer token. Authorization
     * ("what are you allowed to do?") is the capability check itself.
     */
    public function create_item_permissions_check(\WP_REST_Request $request)
    {
        if (!CapabilityChecker::can_manage_popups($request)) {
            return new \WP_Error(
                'popup_control_forbidden',
                __('You are not allowed to create popups.', 'serge-popup-control-telegram'),
                ['status' => 401]
            );
        }

        return true;
    }

    public function create_item(\WP_REST_Request $request)
    {
        $input = $request->get_json_params();

        if (!is_array($input)) {
            $input = [];
        }

        $service = new PopupService();

        // A Bearer-token request is always the Telegram bot (the only
        // thing that ever uses that auth mode). Repeated /popup commands
        // should overwrite the single popup that "belongs" to that
        // connection instead of creating a new one on every message -
        // otherwise the popup list would grow without bound. Plain
        // wp-admin (cookie/nonce) requests are unaffected: $connection
        // stays null and a normal create() runs, exactly as before.
        $connection = TokenAuthenticator::authenticate($request);

        if ($connection !== null) {
            $existing_id = !empty($connection['telegram_popup_id']) ? (int) $connection['telegram_popup_id'] : null;
            $result = $service->create_or_replace($input, $existing_id);

            if (!is_wp_error($result)) {
                TokenAuthenticator::update_telegram_popup_id((int) $connection['id'], (int) $result['id']);
            }
        } else {
            $result = $service->create($input);
        }

        if (is_wp_error($result)) {
            $status = $result->get_error_data()['status'] ?? 400;

            return new \WP_REST_Response([
                'code' => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ], $status);
        }

        return new \WP_REST_Response($result, 201);
    }

    /**
     * Schedules automatic deactivation of a popup at a specific point in
     * time. Called by the Telegram bot right after a `/popup` command,
     * once the admin replies with a date - see handlers/telegramWebhook.ts.
     */
    public function schedule_disable_item(\WP_REST_Request $request)
    {
        $id = (int) $request->get_param('id');
        $input = $request->get_json_params();
        $disable_at = (is_array($input) && isset($input['disable_at']))
            ? sanitize_text_field((string) $input['disable_at'])
            : '';

        if ($disable_at === '') {
            return new \WP_REST_Response([
                'code' => 'popup_control_invalid_disable_at',
                'message' => __('The field "disable_at" is required.', 'serge-popup-control-telegram'),
            ], 400);
        }

        $timestamp = strtotime($disable_at);

        if ($timestamp === false) {
            return new \WP_REST_Response([
                'code' => 'popup_control_invalid_disable_at',
                'message' => __('The field "disable_at" is not a valid date/time.', 'serge-popup-control-telegram'),
            ], 400);
        }

        $service = new PopupService();
        $result = $service->schedule_disable($id, gmdate('Y-m-d H:i:s', $timestamp));

        if (is_wp_error($result)) {
            $status = $result->get_error_data()['status'] ?? 400;

            return new \WP_REST_Response([
                'code' => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ], $status);
        }

        return new \WP_REST_Response($result, 200);
    }

    /**
     * Disables (never deletes) the single popup "owned" by the calling
     * Telegram connection - i.e. the one most recently created/updated via
     * `/popup`. Called by the Telegram bot's `/popup disable` command (see
     * handlers/telegramWebhook.ts). Only meaningful for Bearer-token
     * (Telegram) requests: a plain wp-admin session has no associated
     * "telegram popup" and gets a 404 instead.
     */
    public function disable_telegram_popup(\WP_REST_Request $request)
    {
        $connection = TokenAuthenticator::authenticate($request);
        $popup_id = $connection['telegram_popup_id'] ?? null;

        if (empty($popup_id)) {
            return new \WP_REST_Response([
                'code' => 'popup_control_not_found',
                'message' => __('No popup has been created via Telegram yet for this connection.', 'serge-popup-control-telegram'),
            ], 404);
        }

        $service = new PopupService();
        $result = $service->disable((int) $popup_id);

        if (is_wp_error($result)) {
            $status = $result->get_error_data()['status'] ?? 400;

            return new \WP_REST_Response([
                'code' => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ], $status);
        }

        return new \WP_REST_Response($result, 200);
    }

    /**
     * Returns the current title/content of the single popup "owned" by
     * the calling Telegram connection, so the Telegram Mini App ("🔘
     * Popup" button) can prefill its form on open - see
     * handlers/telegramPopup.ts. Only meaningful for Bearer-token
     * (Telegram) requests; 404 when no popup has been created yet.
     */
    public function get_telegram_popup(\WP_REST_Request $request)
    {
        $connection = TokenAuthenticator::authenticate($request);
        $popup_id = $connection['telegram_popup_id'] ?? null;

        if (empty($popup_id)) {
            return new \WP_REST_Response([
                'code' => 'popup_control_not_found',
                'message' => __('No popup has been created via Telegram yet for this connection.', 'serge-popup-control-telegram'),
            ], 404);
        }

        $service = new PopupService();
        $popup = $service->find((int) $popup_id);

        if ($popup === null) {
            return new \WP_REST_Response([
                'code' => 'popup_control_not_found',
                'message' => __('No popup has been created via Telegram yet for this connection.', 'serge-popup-control-telegram'),
            ], 404);
        }

        return new \WP_REST_Response($popup, 200);
    }
}
