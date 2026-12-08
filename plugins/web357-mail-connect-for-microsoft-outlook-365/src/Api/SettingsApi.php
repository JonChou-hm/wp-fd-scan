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
use Web357\WP\MicrosoftOutlook365MailConnect\Models\SettingsModel;
use WP_REST_Request;
use WP_REST_Response;

class SettingsApi extends AdminApiAbstract
{
    /**
     * SettingsApi constructor.
     */
    public function __construct()
    {
        $this->namespace = 'web357/mail365/v1';
        $this->restBase = 'settings';
    }

    /**
     * @return void
     */
    public function registerRoutes(): void
    {
        register_rest_route($this->namespace, '/' . $this->restBase, [
            [
                'methods' => 'GET',
                'callback' => [$this, 'getSettings'],
                'permission_callback' => [$this, 'getPermissionCallback'],
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'updateSettings'],
                'permission_callback' => [$this, 'getPermissionCallback'],
            ],
        ]);
    }

    /**
     * Permission callback for REST API.
     */
    public function getPermissionCallback()
    {
        return current_user_can('manage_options');
    }

    /**
     * Fetch settings.
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getSettings(WP_REST_Request $request): WP_REST_Response
    {
        $settings = MO365MCEngine::$pluginSettings->settings;
        $sensitiveFields = ['oauth_access_token', 'oauth_refresh_token', 'oauth_client_secret'];
        foreach ($sensitiveFields as $field) {
            if (!empty($settings[$field])) {
                $settings[$field] = SettingsModel::SECRET_MASK;
            }
        }
        // Mask the license key the same way the license endpoints do. The Free build ships no license helper,
        // so a key left over from a former Pro install is masked completely.
        if (!empty($settings['licenseData']['license_key'])) {
            
             
            $settings['licenseData']['license_key'] = SettingsModel::SECRET_MASK;
             
        }
        return rest_ensure_response([
            'status' => 'success',
            'results' => $settings,
        ]);
    }

    /**
     * Update settings.
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function updateSettings(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_params();

        if (empty($params)) {
            return rest_ensure_response([
                'status' => 'error',
                'message' => 'No parameters received.',
            ]);
        }

        try {
            $settingsModel = new SettingsModel();
            $settingsModel->saveSettings($params);
        } catch (\Exception $e) {
            return rest_ensure_response([
                'status' => 'error',
                'message' => $e->getMessage(),
            ]);
        }

        return rest_ensure_response([
            'status' => 'success',
            'message' => __('Settings successfully updated', 'web357-mail-connect-for-microsoft-outlook-365'),
        ]);
    }
}
