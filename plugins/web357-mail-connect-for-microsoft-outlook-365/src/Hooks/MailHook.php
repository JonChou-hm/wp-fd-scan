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

namespace Web357\WP\MicrosoftOutlook365MailConnect\Hooks;

defined('ABSPATH') || exit;

use Web357\WP\MicrosoftOutlook365MailConnect\MO365MCEngine;

use Web357\WP\MicrosoftOutlook365MailConnect\Services\GraphMailService;
use Web357\WP\MicrosoftOutlook365MailConnect\Services\OAuthService;

class MailHook extends HookAbstract
{
    public function register(): void
    {
        add_filter('pre_wp_mail', [$this, 'handle'], 1, 2);
    }

    /**
     * @return bool|null True on success, false on Graph API failure, null to fall through to PHPMailer.
     */
    public function handle($returnValue, array $args): ?bool
    {
        $oauthService = new OAuthService();

        if (!$oauthService->isAuthorized()) {
            return null;
        }

        $settings = MO365MCEngine::$pluginSettings->settings;

        $graphService = new GraphMailService();
        $payload = $graphService->buildPayload($args);

        

        $accessToken = $oauthService->getActiveAccessToken();
        if (empty($accessToken)) {
            $errorMsg = $oauthService->appendLastError('Could not obtain a valid access token.');
            
            return null;
        }

        $success = $graphService->send($payload, $accessToken);

        $errorMessage = '';
        if (!$success) {
            $errorMessage = $graphService->getLastError();
            if ($errorMessage === '') {
                $errorMessage = 'Graph API send failed.';
            }
        }

        

        if (!$success) {
            $this->fireMailFailed($args, $errorMessage);
            return false;
        }

        return true;
    }

    /**
     * Fires the core `wp_mail_failed` action, as wp_mail() does when PHPMailer fails,
     * so error loggers and retry plugins also see Graph failures.
     */
    private function fireMailFailed(array $args, string $errorMessage): void
    {
        $mailData = [
            'to' => $args['to'] ?? '',
            'subject' => $args['subject'] ?? '',
            'message' => $args['message'] ?? '',
            'headers' => $args['headers'] ?? [],
            'attachments' => $args['attachments'] ?? [],
        ];
        do_action('wp_mail_failed', new \WP_Error('wp_mail_failed', $errorMessage, $mailData));
    }

    
}
