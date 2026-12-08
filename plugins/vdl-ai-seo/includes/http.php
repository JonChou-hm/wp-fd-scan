<?php

if (!defined('ABSPATH')) {
    exit;
}

function vdl_ai_seo_get_settings()
{
    $defaults = array(
        'base_url' => VDL_AI_SEO_DEFAULT_BASE_URL,
        'license_key' => '',
        'upgrade_url' => '',
    );

    $settings = get_option(VDL_AI_SEO_OPTION_KEY, array());
    if (!is_array($settings)) {
        $settings = array();
    }

    return wp_parse_args($settings, $defaults);
}

function vdl_ai_seo_is_base_url_allowlisted($host)
{
    $allowed_host = 'ai-seo-api-bey2.onrender.com';

    if (defined('VDL_AI_SEO_ALLOW_CUSTOM_BASE_URL') && VDL_AI_SEO_ALLOW_CUSTOM_BASE_URL) {
        return true;
    }

    return strtolower($host) === $allowed_host;
}

function vdl_ai_seo_is_private_host($host)
{
    $host = strtolower($host);

    if ($host === 'localhost') {
        return true;
    }

    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (strpos($host, '127.') === 0 || strpos($host, '10.') === 0 || strpos($host, '192.168.') === 0) {
            return true;
        }

        if (preg_match('/^172\.(1[6-9]|2[0-9]|3[0-1])\./', $host)) {
            return true;
        }
    }

    return false;
}

function vdl_ai_seo_validate_base_url($base_url)
{
    $candidate = trim($base_url);
    if ($candidate === '') {
        return array(
            'ok' => true,
            'value' => VDL_AI_SEO_DEFAULT_BASE_URL,
        );
    }

    $candidate = esc_url_raw($candidate);
    $candidate = untrailingslashit($candidate);

    $parsed = wp_parse_url($candidate);
    $scheme = isset($parsed['scheme']) ? strtolower($parsed['scheme']) : '';
    $host = isset($parsed['host']) ? strtolower($parsed['host']) : '';

    if ($scheme !== 'https') {
        return array(
            'ok' => false,
            'value' => $candidate,
            'error' => __('Base URL must start with https://.', 'vdl-ai-seo'),
        );
    }

    if ($host === '') {
        return array(
            'ok' => false,
            'value' => $candidate,
            'error' => __('Base URL must include a valid host.', 'vdl-ai-seo'),
        );
    }

    if (vdl_ai_seo_is_private_host($host)) {
        return array(
            'ok' => false,
            'value' => $candidate,
            'error' => __('Base URL cannot point to a local or private network address.', 'vdl-ai-seo'),
        );
    }

    if (!vdl_ai_seo_is_base_url_allowlisted($host)) {
        return array(
            'ok' => false,
            'value' => $candidate,
            'error' => sprintf(
                __('Base URL must use %s unless VDL_AI_SEO_ALLOW_CUSTOM_BASE_URL is enabled.', 'vdl-ai-seo'),
                'ai-seo-api-bey2.onrender.com'
            ),
        );
    }

    return array(
        'ok' => true,
        'value' => $candidate,
    );
}

function vdl_ai_seo_get_client_ip()
{
    $candidates = array(
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_REAL_IP',
        'REMOTE_ADDR',
    );

    foreach ($candidates as $header) {
        if (empty($_SERVER[$header])) {
            continue;
        }

        $raw = sanitize_text_field(wp_unslash($_SERVER[$header]));
        $parts = preg_split('/\s*,\s*/', $raw);
        foreach ($parts as $part) {
            if (filter_var($part, FILTER_VALIDATE_IP)) {
                return $part;
            }
        }
    }

    return 'unknown';
}

function vdl_ai_seo_get_rate_limit_context()
{
    $settings = vdl_ai_seo_get_settings();
    $license_key = isset($settings['license_key']) ? trim($settings['license_key']) : '';
    $ip = vdl_ai_seo_get_client_ip();
    $site_id = vdl_ai_seo_get_site_id();

    return array(
        'license_key' => $license_key,
        'ip' => $ip,
        'site_id' => $site_id,
    );
}

function vdl_ai_seo_build_rate_limit_keys($action, $context)
{
    $action_key = sanitize_key($action);
    $keys = array();
    $license_key = isset($context['license_key']) ? (string) $context['license_key'] : '';
    $ip = isset($context['ip']) ? (string) $context['ip'] : 'unknown';

    if ($license_key !== '') {
        $license_hash = hash('sha256', $license_key);
        $keys[] = sprintf('vdl_ai_seo_rl_%s_license_%s_ip_%s', $action_key, $license_hash, sanitize_key($ip));
    } else {
        $keys[] = sprintf('vdl_ai_seo_rl_%s_ip_%s', $action_key, sanitize_key($ip));
        if (!empty($context['site_id'])) {
            $keys[] = sprintf('vdl_ai_seo_rl_%s_site_%s', $action_key, $context['site_id']);
        }
    }

    return array_values(array_unique($keys));
}

function vdl_ai_seo_build_limit_error($message, $data = array())
{
    $payload = array_merge(
        array(
            'status' => 429,
            'error' => 'limit_exceeded',
        ),
        is_array($data) ? $data : array()
    );

    return new WP_Error('limit_exceeded', $message, $payload);
}

function vdl_ai_seo_build_free_limit_error($message, $data = array())
{
    $payload = array_merge(
        array(
            'status' => 429,
            'error' => 'free_limit_reached',
        ),
        is_array($data) ? $data : array()
    );

    return new WP_Error('free_limit_reached', $message, $payload);
}

function vdl_ai_seo_check_rate_limit($action, $limit, $window = 120)
{
    $limit = max(1, absint($limit));
    $window = max(1, absint($window));
    $context = vdl_ai_seo_get_rate_limit_context();
    $keys = vdl_ai_seo_build_rate_limit_keys($action, $context);

    foreach ($keys as $key) {
        $current = get_transient($key);
        $count = is_numeric($current) ? (int) $current : 0;
        if ($count + 1 > $limit) {
            return vdl_ai_seo_build_limit_error(
                __('Too many requests. Please wait a moment and try again.', 'vdl-ai-seo'),
                array(
                    'limit' => $limit,
                    'window' => $window,
                )
            );
        }
    }

    foreach ($keys as $key) {
        $current = get_transient($key);
        $count = is_numeric($current) ? (int) $current : 0;
        $count++;
        set_transient($key, $count, $window);
    }

    return true;
}

function vdl_ai_seo_get_free_optimize_usage()
{
    return array();
}

function vdl_ai_seo_get_free_optimize_month_key()
{
    return '';
}

function vdl_ai_seo_get_free_optimize_monthly_limit()
{
    return null;
}

function vdl_ai_seo_get_free_optimize_used($site_id)
{
    return 0;
}

function vdl_ai_seo_record_free_optimize_use($site_id)
{
    return;
}

function vdl_ai_seo_build_url($path, $base_url = null)
{
    $settings = vdl_ai_seo_get_settings();
    $resolved_base_url = $base_url !== null && $base_url !== '' ? $base_url : $settings['base_url'];
    $base_url = trailingslashit($resolved_base_url);
    $path = ltrim($path, '/');

    return $base_url . $path;
}

function vdl_ai_seo_get_site_id()
{
    $home_url = home_url();

    if (function_exists('hash') && in_array('sha256', hash_algos(), true)) {
        return hash('sha256', $home_url);
    }

    return md5($home_url);
}

function vdl_ai_seo_get_site_domain()
{
    $site_url = home_url();
    if (!is_string($site_url) || $site_url === '') {
        return '';
    }

    $parsed = wp_parse_url($site_url);
    $host = isset($parsed['host']) ? strtolower((string) $parsed['host']) : '';
    $host = trim($host);
    if ($host === '') {
        return '';
    }

    return sanitize_text_field($host);
}

function vdl_ai_seo_extract_preview_from_response($response)
{
    if (!is_array($response)) {
        return '';
    }

    $fields = array('preview', 'outline', 'content', 'html', 'result');
    foreach ($fields as $field) {
        if (!empty($response[$field]) && is_string($response[$field])) {
            return $response[$field];
        }
    }

    return '';
}

function vdl_ai_seo_request($method, $path, $body = null, $overrides = array())
{
    $settings = vdl_ai_seo_get_settings();
    $timeout = 20;
    if (is_array($overrides)) {
        if (array_key_exists('base_url', $overrides)) {
            $settings['base_url'] = $overrides['base_url'];
        }
        if (array_key_exists('license_key', $overrides)) {
            $settings['license_key'] = $overrides['license_key'];
        }
    }
    $license_key = isset($settings['license_key']) ? trim($settings['license_key']) : '';
    $site_id = vdl_ai_seo_get_site_id();
    if (is_array($overrides) && array_key_exists('site_id', $overrides) && $overrides['site_id'] !== '') {
        $site_id = (string) $overrides['site_id'];
    }

    $base_url_check = vdl_ai_seo_validate_base_url($settings['base_url']);
    if (empty($base_url_check['ok'])) {
        return new WP_Error(
            'vdl_ai_seo_invalid_base_url',
            isset($base_url_check['error']) ? $base_url_check['error'] : __('Base URL is invalid.', 'vdl-ai-seo'),
            array('status' => 400)
        );
    }
    $settings['base_url'] = $base_url_check['value'];

    if (stripos($path, '/optimize') !== false) {
        $timeout = 60;
    } elseif (stripos($path, '/outline') !== false) {
        $timeout = 45;
    }

    $idempotency_key = '';
    if (is_array($overrides) && array_key_exists('idempotency_key', $overrides) && $overrides['idempotency_key'] !== '') {
        $idempotency_key = $overrides['idempotency_key'];
    }

    $headers = array(
        'Accept' => 'application/json',
        'x-site-id' => $site_id,
        'x-idempotency-key' => $idempotency_key !== '' ? $idempotency_key : wp_generate_uuid4(),
    );

    $site_url = home_url();
    if (is_string($site_url) && $site_url !== '') {
        $headers['x-site-url'] = untrailingslashit(esc_url_raw($site_url));
    }

    $site_domain = vdl_ai_seo_get_site_domain();
    if ($site_domain !== '') {
        $headers['x-site-domain'] = $site_domain;
    }

    if ($license_key !== '') {
        $headers['x-license-key'] = $license_key;
    }

    $args = array(
        'method' => $method,
        'timeout' => $timeout,
        'headers' => $headers,
    );

    if (!empty($body) || strtoupper($method) === 'POST') {
        $args['headers']['Content-Type'] = 'application/json';
        if (!empty($body)) {
            $args['body'] = wp_json_encode($body);
        }
    }

    $response = wp_remote_request(vdl_ai_seo_build_url($path, $settings['base_url']), $args);

    if (is_wp_error($response)) {
        $message = $response->get_error_message();
        $code = $response->get_error_code();

        if (
            $code === 'timeout'
            || ($code === 'http_request_failed' && is_string($message) && stripos($message, 'timed out') !== false)
        ) {
            return new WP_Error(
                'vdl_ai_seo_timeout',
                __('Render API request timed out. Render cold start may be in progress. Please try again.', 'vdl-ai-seo'),
                array(
                    'error' => $message,
                    'code' => $code,
                )
            );
        }

        return $response;
    }

    $status = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);

    if ($status < 200 || $status >= 300) {
        $decoded = json_decode($body, true);
        $preview = '';
        $message = __('API request failed.', 'vdl-ai-seo');
        $data = array(
            'status' => $status,
            'body' => $body,
        );

        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $preview = vdl_ai_seo_extract_preview_from_response($decoded);
            $data['response'] = $decoded;

            if (!empty($decoded['message']) && is_string($decoded['message'])) {
                $message = $decoded['message'];
            } elseif (!empty($decoded['error']) && is_string($decoded['error'])) {
                $message = $decoded['error'];
            } elseif (!empty($decoded['detail']) && is_string($decoded['detail'])) {
                $message = $decoded['detail'];
            }
        }

        if (!empty($preview)) {
            $data['preview'] = $preview;
        }

        return new WP_Error(
            'vdl_ai_seo_remote_error',
            $message,
            $data
        );
    }

    $decoded = json_decode($body, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        return $decoded;
    }

    return $body;
}

function vdl_ai_seo_get($path)
{
    return vdl_ai_seo_request('GET', $path);
}

function vdl_ai_seo_post($path, $body)
{
    return vdl_ai_seo_request('POST', $path, $body);
}
