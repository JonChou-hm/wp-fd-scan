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

use Exception;

abstract class AdminApiAbstract implements AdminApiInterface
{
    /** @var string Namespace for the AJAX actions */
    protected string $namespace = '';

    /** @var string REST base path for REST API endpoints */
    protected string $restBase = '';

    /** @var array List of registered endpoints */
    protected array $endpoints = [];

    abstract public function registerRoutes(): void;

    /**
     * Register the endpoints
     */
    public function register(): void
    {
        foreach ($this->endpoints as $endpoint => $config) {
            add_action('wp_ajax_web357_' . $this->namespace . '_' . $endpoint, [$this, 'handleRequest']);
        }
    }

    /**
     * Handle the request
     */
    public function handleRequest(): void
    {
        try {
            if (!current_user_can('manage_options')) {
                throw new Exception(esc_html__('Permission denied.', 'web357-mail-connect-for-microsoft-outlook-365'));
            }

            $nonce = isset($_REQUEST['_wpnonce']) ? sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])) : '';
            if (!$nonce || !wp_verify_nonce($nonce, 'web357_mail365_ajax')) {
                throw new Exception(esc_html__('Invalid security token.', 'web357-mail-connect-for-microsoft-outlook-365'));
            }

            $action = str_replace('web357_' . $this->namespace . '_', '', sanitize_text_field(wp_unslash($_GET['action'] ?? ($_POST['action'] ?? ''))));

            $requestMethod = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
            if (!isset($this->endpoints[$action])) {
                throw new Exception(esc_html__('Invalid action', 'web357-mail-connect-for-microsoft-outlook-365'));
            } elseif ($this->endpoints[$action]['method'] !== $requestMethod) {
                throw new Exception(esc_html__('Invalid method', 'web357-mail-connect-for-microsoft-outlook-365'));
            }
            $action = 'action' . ucfirst($action);
            $return = $this->$action();
            $message = '';
            if (isset($return['message'])) {
                $message = $return['message'];
                unset($return['message']);
            }
            $response = ['data' => $return, 'message' => $message, 'success' => true];
        } catch (Exception $e) {
            $response = ['message' => $e->getMessage(), 'success' => false];
        }
        wp_send_json($response);
    }
}
