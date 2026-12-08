<?php

/* ======================================================
 # Web357 Mail Connect for Microsoft Outlook 365 for WordPress - v1.0.4 (free version)
 # -------------------------------------------------------
 # Author: Web357
 # Copyright © 2014-2026 Web357. All rights reserved.
 # License: GNU/GPLv3, http://www.gnu.org/licenses/gpl-3.0.html
 # Website: https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin
 # Demo: 
 # Support: https://www.web357.com/support
 # Last modified: Monday 07 December 2026, 09:29:01 PM
 ========================================================= */

declare(strict_types=1);

namespace Web357\WP\MicrosoftOutlook365MailConnect\Api;

defined('ABSPATH') || exit;

use Web357\WP\MicrosoftOutlook365MailConnect\Services\OAuthService;
use WP_REST_Request;
use WP_REST_Response;

class OAuthApi extends AdminApiAbstract
{
    public function __construct()
    {
        $this->namespace = 'web357/mail365/v1';
        $this->restBase = 'oauth';
    }

    public function registerRoutes(): void
    {
        register_rest_route($this->namespace, '/' . $this->restBase . '/revoke', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'revokeToken'],
                'permission_callback' => [$this, 'getPermissionCallback'],
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->restBase . '/callback', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'handleCallback'],
                'permission_callback' => '__return_true',
            ],
        ]);
    }

    public function getPermissionCallback(): bool
    {
        return current_user_can('manage_options');
    }

    public function revokeToken(WP_REST_Request $request): WP_REST_Response
    {
        (new OAuthService())->revokeToken();
        return rest_ensure_response(['status' => 'success']);
    }

    public function handleCallback(WP_REST_Request $request): void
    {
        $state = sanitize_text_field($request->get_param('state') ?? '');
        $code = sanitize_text_field($request->get_param('code') ?? '');
        $service = new OAuthService();

        // The state must be known, unexpired and come back in the same browser
        // session (logged-in cookie) that started the flow.
        $flow = $service->consumeState($state);
        if ($flow === null) {
            $this->redirectWithNotice('state_error');
            return;
        }

        wp_set_current_user($flow['user_id']);

        if (!current_user_can('manage_options')) {
            wp_safe_redirect(admin_url());
            exit;
        }

        if (empty($code)) {
            $this->redirectWithNotice('no_code');
            return;
        }

        if ($service->exchangeCode($code, $flow['verifier'])) {
            $this->redirectWithNotice('connected');
        } else {
            $this->redirectWithNotice('exchange_error');
        }
    }

    private function redirectWithNotice(string $notice): void
    {
        wp_safe_redirect(admin_url(
            'options-general.php?page=web357-mail365&web357_mail365_notice=' . rawurlencode($notice)
        ));
        exit;
    }
}
