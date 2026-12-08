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


use Web357\WP\MicrosoftOutlook365MailConnect\Api\OAuthApi;
use Web357\WP\MicrosoftOutlook365MailConnect\Api\SettingsApi;
use Web357\WP\MicrosoftOutlook365MailConnect\Api\TestEmailApi;

class RegisterAdminEndpointsHook extends HookAbstract
{
    /**
     * Register the hook.
     */
    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerAdminEndpoints']);
    }

    /**
     * Register the admin endpoints.
     */
    public function registerAdminEndpoints(): void
    {
        (new SettingsApi())->registerRoutes();
        (new OAuthApi())->registerRoutes();
        (new TestEmailApi())->registerRoutes();
        
    }
}
