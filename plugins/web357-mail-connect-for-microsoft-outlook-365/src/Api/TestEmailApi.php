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

use Web357\WP\MicrosoftOutlook365MailConnect\MO365MCEngine;

use Web357\WP\MicrosoftOutlook365MailConnect\Services\GraphMailService;
use Web357\WP\MicrosoftOutlook365MailConnect\Services\OAuthService;
use WP_REST_Request;
use WP_REST_Response;

class TestEmailApi extends AdminApiAbstract
{
    public function __construct()
    {
        $this->namespace = 'web357/mail365/v1';
        $this->restBase = 'email';
    }

    public function registerRoutes(): void
    {
        register_rest_route($this->namespace, '/' . $this->restBase . '/test', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'sendTestEmail'],
                'permission_callback' => [$this, 'getPermissionCallback'],
            ],
        ]);
    }

    public function getPermissionCallback(): bool
    {
        return current_user_can('manage_options');
    }

    public function sendTestEmail(WP_REST_Request $request): WP_REST_Response
    {
        $email = sanitize_email($request->get_param('email') ?? '');

        if (!is_email($email)) {
            return rest_ensure_response([
                'status' => 'error',
                'message' => __('Invalid email address.', 'web357-mail-connect-for-microsoft-outlook-365'),
            ]);
        }

        $oauthService = new OAuthService();

        if (!$oauthService->isAuthorized()) {
            return rest_ensure_response([
                'status' => 'error',
                'message' => __('Microsoft account is not connected.', 'web357-mail-connect-for-microsoft-outlook-365'),
            ]);
        }

        $accessToken = $oauthService->getActiveAccessToken();
        if (empty($accessToken)) {
            $message = $oauthService->appendLastError(
                __('Could not obtain a valid access token. Please reconnect your Microsoft account.', 'web357-mail-connect-for-microsoft-outlook-365')
            );
            return rest_ensure_response([
                'status' => 'error',
                'message' => $message,
            ]);
        }

        $graphService = new GraphMailService();
        $settings = MO365MCEngine::$pluginSettings->settings;
        $siteName = get_bloginfo('name');
        $siteUrl = get_site_url();
        $connectedEmail = $settings['oauth_connected_email'] ?? '';
        $fromEmail = $settings['oauth_from_email'] ?? '';
        $sentFrom = $fromEmail
            ? sprintf('%s (%s)', $fromEmail, $connectedEmail)
            : $connectedEmail;
        $currentUser = wp_get_current_user();
        $sentBy = $currentUser->user_login ?? '';
        $dateTime = current_time('Y-m-d H:i:s');

        $subject = sprintf(
        /* translators: %s: site name */
            __('Microsoft Auth 2.0 Mail Test Email from %s', 'web357-mail-connect-for-microsoft-outlook-365'),
            $siteName
        );

        $body = $this->buildEmailBody($siteName, $siteUrl, $sentFrom, $email, $sentBy, $dateTime);

        $payload = $graphService->buildPayload([
            'to' => $email,
            'subject' => $subject,
            'message' => $body,
            'headers' => ['Content-Type: text/html; charset=UTF-8'],
            'attachments' => [],
        ]);

        $success = $graphService->send($payload, $accessToken);
        

        if ($success) {
            return rest_ensure_response(['status' => 'success']);
        }

        return rest_ensure_response([
            'status' => 'error',
            'message' => __('Failed to send test email. Check your configuration and try again.', 'web357-mail-connect-for-microsoft-outlook-365'),
        ]);
    }

    private function buildEmailBody(
        string $siteName,
        string $siteUrl,
        string $sentFrom,
        string $sentTo,
        string $sentBy,
        string $dateTime
    ): string {
        $rows = [
            __('Site Name', 'web357-mail-connect-for-microsoft-outlook-365') => esc_html($siteName),
            __('Site URL', 'web357-mail-connect-for-microsoft-outlook-365') => '<a href="' . esc_url($siteUrl) . '" style="color:#0078d4;">' . esc_html($siteUrl) . '</a>',
            __('Sent From', 'web357-mail-connect-for-microsoft-outlook-365') => esc_html($sentFrom),
            __('Sent To', 'web357-mail-connect-for-microsoft-outlook-365') => esc_html($sentTo),
            __('Sent By', 'web357-mail-connect-for-microsoft-outlook-365') => esc_html($sentBy),
            __('Date & Time', 'web357-mail-connect-for-microsoft-outlook-365') => esc_html($dateTime),
        ];

        $tableRows = '';
        $i = 0;
        foreach ($rows as $label => $value) {
            $bg = ($i % 2 === 0) ? '#f9f9f9' : '#ffffff';
            $tableRows .= '<tr style="background:' . $bg . ';">'
                . '<th style="text-align:left;padding:10px 14px;border:1px solid #e0e0e0;white-space:nowrap;color:#444;font-weight:600;width:160px;">' . esc_html($label) . '</th>'
                . '<td style="padding:10px 14px;border:1px solid #e0e0e0;color:#222;">' . $value . '</td>'
                . '</tr>';
            $i++;
        }

        return '<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f4f4f4;font-family:Arial,sans-serif;font-size:14px;color:#333;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;padding:30px 0;">
    <tr><td align="center">
      <table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:6px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08);max-width:600px;width:100%;">

        <!-- Header -->
        <tr>
          <td style="background:#0078d4;padding:28px 32px;">
            <h1 style="margin:0;font-size:20px;color:#fff;font-weight:600;">
              ' . esc_html__('Test Email from Microsoft/Outlook 365 Mail Connect', 'web357-mail-connect-for-microsoft-outlook-365') . '
            </h1>
          </td>
        </tr>

        <!-- Intro -->
        <tr>
          <td style="padding:24px 32px 8px;">
            <p style="margin:0;line-height:1.6;">
              ' . esc_html__('This is a test email sent from your Microsoft/Outlook 365 Mail Connect settings.', 'web357-mail-connect-for-microsoft-outlook-365') . '
            </p>
          </td>
        </tr>

        <!-- Details table -->
        <tr>
          <td style="padding:16px 32px 24px;">
            <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:13px;">
              ' . $tableRows . '
            </table>
          </td>
        </tr>

        <!-- Success note -->
        <tr>
          <td style="padding:0 32px 24px;">
            <p style="margin:0;padding:14px 16px;background:#e6f4ea;border-left:4px solid #34a853;border-radius:3px;color:#1e7e34;font-size:13px;">
              <strong>&#10003; ' . esc_html__('Success:', 'web357-mail-connect-for-microsoft-outlook-365') . '</strong>
              ' . esc_html__('If you received this email, your Microsoft/Outlook 365 account settings are configured correctly.', 'web357-mail-connect-for-microsoft-outlook-365') . '
            </p>
          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style="padding:16px 32px;background:#f9f9f9;border-top:1px solid #eee;">
            <p style="margin:0;font-size:11px;color:#999;line-height:1.5;">
              ' . esc_html__('This is an automated message sent from the Microsoft/Outlook 365 Mail Connect plugin by Web357. Please do not reply to this email.', 'web357-mail-connect-for-microsoft-outlook-365') . '
            </p>
          </td>
        </tr>

      </table>
    </td></tr>
  </table>
</body>
</html>';
    }
}
