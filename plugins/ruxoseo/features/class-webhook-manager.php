<?php
/**
 * Webhook Manager Class
 *
 * @package RuxoSEO\Features
 * @since 16.2.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Webhook Manager class
 *
 * Sends outgoing HTTP POST requests to configured URLs on specific SEO actions
 */
class Webhook_Manager
{
    /**
     * Validate outgoing webhook URL (SSRF prevention)
     *
     * @param string $url Webhook URL
     * @return bool
     */
    public static function is_valid_external_webhook_url($url)
    {
        if (empty($url)) {
            return false;
        }

        // Validate URL syntax
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        // Parse components
        $parsed = wp_parse_url($url);
        if (!$parsed || !isset($parsed['scheme']) || !isset($parsed['host'])) {
            return false;
        }

        // Validate scheme (http or https)
        $scheme = strtolower($parsed['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return false;
        }

        $host = $parsed['host'];

        // Normalize host (strip surrounding brackets for IPv6)
        if (strpos($host, '[') === 0 && strrpos($host, ']') === strlen($host) - 1) {
            $host = substr($host, 1, -1);
        }

        // Check for loopback or private hostnames directly
        $lower_host = strtolower($host);
        if ($lower_host === 'localhost' || $lower_host === 'loopback') {
            return false;
        }

        // Resolve DNS to verify the target IP is not private
        $ip = gethostbyname($host);
        if (!$ip || $ip === $host) {
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                $ip = $host;
            } else {
                // Block if it matches local domains (e.g. .local, .test, .lan, etc.)
                if (preg_match('/\\.(local|test|invalid|localhost|internal|lan|home|corp)$/i', $host)) {
                    return false;
                }
                return true;
            }
        }

        // Validate resolved IP
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Additional link-local check (169.254.x.x)
        if (strpos($ip, '169.254.') === 0) {
            return false;
        }

        return true;
    }

    /**
     * Trigger a webhook event
     *
     * @param string $event Event name
     * @param array $data Payload data
     * @return bool Success of dispatch
     */
    public static function trigger_webhook($event, $data)
    {
        $webhook_url = get_option('ruxoseo_webhook_url');
        if (empty($webhook_url) || !self::is_valid_external_webhook_url($webhook_url)) {
            return false;
        }

        // Check if this trigger is enabled
        $enabled_triggers = get_option('ruxoseo_webhook_triggers', []);
        if (!is_array($enabled_triggers)) {
            $enabled_triggers = [];
        }

        if (!in_array($event, $enabled_triggers, true)) {
            return false;
        }

        // Formulate payload
        $payload = [
            'event'     => $event,
            'site_url'  => home_url(),
            'timestamp' => time(),
            'data'      => $data
        ];

        // Send non-blocking asynchronous POST request
        $response = wp_remote_post($webhook_url, [
            'method'      => 'POST',
            'timeout'     => 3,
            'redirection' => 5,
            'httpversion' => '1.0',
            'blocking'    => false, // async execution
            'headers'     => [
                'Content-Type' => 'application/json; charset=utf-8'
            ],
            'body'        => wp_json_encode($payload),
            'cookies'     => []
        ]);

        return !is_wp_error($response);
    }
}
