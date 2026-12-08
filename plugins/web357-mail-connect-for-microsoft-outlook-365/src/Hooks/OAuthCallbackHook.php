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

use Web357\WP\MicrosoftOutlook365MailConnect\Services\OAuthService;

class OAuthCallbackHook extends HookAbstract
{
    public function register(): void
    {
        add_action('admin_post_web357_mail365_oauth_start', [$this, 'initiate']);
    }

    public function initiate(): void
    {
        if (!current_user_can('manage_options')) {
            wp_safe_redirect(admin_url());
            exit;
        }

        check_admin_referer('web357_mail365_oauth_start');

        $service = new OAuthService();

        if (!$service->isConfigured()) {
            $this->redirectWithNotice('not_configured');
            return;
        }

        // The authorization URL points to Microsoft's external login host, so it
        // must be whitelisted for wp_safe_redirect() (which otherwise blocks
        // off-site hosts and falls back to wp-admin).
        add_filter('allowed_redirect_hosts', static function ($hosts) {
            $hosts[] = 'login.microsoftonline.com';
            $hosts[] = 'login.live.com';
            return $hosts;
        });

        wp_safe_redirect($service->getAuthorizationUrl(), 302, 'Microsoft OAuth');
        exit;
    }

    private function redirectWithNotice(string $notice): void
    {
        wp_safe_redirect(admin_url(
            'options-general.php?page=web357-mail365&web357_mail365_notice=' . rawurlencode($notice)
        ));
        exit;
    }
}
