<?php

if (!defined('ABSPATH')) {
    exit;
}

function vdl_ai_seo_get_last_status()
{
    $status = get_option('vdl_ai_seo_last_status', array());
    if (!is_array($status)) {
        return array();
    }

    return $status;
}

function vdl_ai_seo_get_checked_at_ms()
{
    return (int) round(microtime(true) * 1000);
}

function vdl_ai_seo_update_last_status($payload, $is_sanitized = false)
{
    $safe = $is_sanitized ? $payload : vdl_ai_seo_sanitize_status_payload($payload);
    if (empty($safe)) {
        return;
    }

    update_option('vdl_ai_seo_last_status', $safe, false);
}

function vdl_ai_seo_update_status_snapshot($payload, $is_sanitized = false)
{
    $safe = $is_sanitized ? $payload : vdl_ai_seo_sanitize_status_payload($payload);
    if (empty($safe)) {
        return;
    }

    update_option('vdl_ai_seo_status_snapshot', $safe, false);
}

function vdl_ai_seo_redact_status_payload($payload)
{
    if (!is_array($payload)) {
        return $payload;
    }

    $redacted = array();

    foreach ($payload as $key => $value) {
        $lower_key = is_string($key) ? strtolower($key) : '';
        $is_license_key = $lower_key === 'license_key'
            || ($lower_key !== '' && strpos($lower_key, 'license') !== false && strpos($lower_key, 'key') !== false);

        if ($is_license_key && is_scalar($value)) {
            $redacted[$key] = __('(redacted)', 'vdl-ai-seo');
            continue;
        }

        if (is_array($value)) {
            $redacted[$key] = vdl_ai_seo_redact_status_payload($value);
            continue;
        }

        $redacted[$key] = $value;
    }

    return $redacted;
}

function vdl_ai_seo_refresh_license_status()
{
    $response = vdl_ai_seo_get('/v1/license/status');
    if (is_wp_error($response)) {
        return $response;
    }

    vdl_ai_seo_update_last_status($response);

    return $response;
}

function vdl_ai_seo_refresh_status_snapshot($overrides = array())
{
    $settings = vdl_ai_seo_get_settings();
    $base_url = isset($settings['base_url']) ? $settings['base_url'] : VDL_AI_SEO_DEFAULT_BASE_URL;
    $license_key = isset($settings['license_key']) ? trim($settings['license_key']) : '';

    if (is_array($overrides)) {
        if (array_key_exists('base_url', $overrides)) {
            $base_url = $overrides['base_url'] !== '' ? $overrides['base_url'] : VDL_AI_SEO_DEFAULT_BASE_URL;
        }
        if (array_key_exists('license_key', $overrides)) {
            $license_key = $overrides['license_key'];
        }
    }

    $response = vdl_ai_seo_request(
        'GET',
        '/v1/license/status',
        null,
        array(
            'base_url' => $base_url,
            'license_key' => $license_key,
        )
    );

    $ok = true;
    $payload = $response;
    $error_message = '';

    if (is_wp_error($response)) {
        $ok = false;
        $error_message = $response->get_error_message();
        $data = $response->get_error_data();
        $status_code = is_array($data) && isset($data['status']) ? (int) $data['status'] : 0;

        if ($license_key === '' && ($status_code === 401 || $status_code === 402)) {
            $ok = true;
            $payload = array(
                'status' => __('free', 'vdl-ai-seo'),
                'plan' => __('Free', 'vdl-ai-seo'),
            );
            $error_message = '';
        }
    }

    $snapshot = vdl_ai_seo_build_status_snapshot($payload, $error_message);

    return array(
        'ok' => $ok,
        'snapshot' => $snapshot,
    );
}

function vdl_ai_seo_build_status_snapshot($payload, $error_message = '')
{
    if ($error_message !== '') {
        $payload = array(
            'status' => sprintf(
                __('error: %s', 'vdl-ai-seo'),
                sanitize_text_field($error_message)
            ),
        );
    }

    return vdl_ai_seo_sanitize_status_payload($payload);
}

function vdl_ai_seo_format_status_response($payload, $ok = true, $is_sanitized = false)
{
    $safe = $is_sanitized ? $payload : vdl_ai_seo_sanitize_status_payload($payload);
    $safe = vdl_ai_seo_redact_status_payload($safe);
    $response = array_merge(
        $safe,
        array(
            'ok' => (bool) $ok,
            'snapshot' => $safe,
            'status' => isset($safe['status']) ? $safe['status'] : '',
            'plan' => isset($safe['plan']) ? $safe['plan'] : '',
            'upgrade_url' => isset($safe['upgrade_url']) ? $safe['upgrade_url'] : '',
            'used_units' => array_key_exists('used_units', $safe) ? $safe['used_units'] : null,
            'remaining_units' => array_key_exists('remaining_units', $safe) ? $safe['remaining_units'] : null,
            'monthly_limit' => array_key_exists('monthly_limit', $safe) ? $safe['monthly_limit'] : null,
            'free_remaining' => array_key_exists('free_remaining', $safe) ? $safe['free_remaining'] : null,
            'free_limit' => array_key_exists('free_limit', $safe) ? $safe['free_limit'] : null,
            'last_checked' => isset($safe['last_checked']) ? $safe['last_checked'] : current_time('timestamp'),
            'checked_at' => isset($safe['checked_at']) ? $safe['checked_at'] : vdl_ai_seo_get_checked_at_ms(),
        )
    );

    return $response;
}

function vdl_ai_seo_sanitize_status_snapshot($raw)
{
    $safe = vdl_ai_seo_sanitize_status_payload($raw);

    $normalized = array_merge(
        array(
            'status' => '',
            'plan' => '',
            'used_units' => null,
            'remaining_units' => null,
            'monthly_limit' => null,
            'free_remaining' => null,
            'free_limit' => null,
            'usage' => null,
            'last_checked' => current_time('timestamp'),
            'cache_bust' => current_time('timestamp'),
            'checked_at' => vdl_ai_seo_get_checked_at_ms(),
        ),
        $safe
    );

    $last_checked = vdl_ai_seo_get_status_int($raw, array('last_checked'));
    if ($last_checked !== null) {
        $normalized['last_checked'] = $last_checked;
    }

    $cache_bust = vdl_ai_seo_get_status_int($raw, array('cache_bust', 'cache_buster', 'cache_bust_at'));
    if ($cache_bust !== null) {
        $normalized['cache_bust'] = $cache_bust;
    }

    $checked_at = vdl_ai_seo_get_status_int($raw, array('checked_at'));
    if ($checked_at !== null) {
        $normalized['checked_at'] = $checked_at;
    }

    if (!is_array($normalized['usage'])) {
        $normalized['usage'] = null;
    }

    return $normalized;
}

function vdl_ai_seo_normalize_usage($payload)
{
    $usage = array(
        'used' => null,
        'remaining' => null,
        'monthly_limit' => null,
    );

    if (!is_array($payload)) {
        return $usage;
    }

    $usage_payload = null;
    foreach (array('usage', 'quota', 'license_usage', 'units', 'license') as $usage_key) {
        if (isset($payload[$usage_key]) && is_array($payload[$usage_key])) {
            $usage_payload = $payload[$usage_key];
            break;
        }
    }

    $usage['used'] = vdl_ai_seo_get_status_int($usage_payload, array('used', 'used_units', 'consumed', 'total_used', 'charged_units'));
    if ($usage['used'] === null) {
        $usage['used'] = vdl_ai_seo_get_status_int($payload, array('used', 'used_units', 'charged_units'));
    }
    if ($usage['used'] === null && isset($payload['status_snapshot']) && is_array($payload['status_snapshot'])) {
        $usage['used'] = vdl_ai_seo_get_status_int($payload['status_snapshot'], array('used', 'used_units', 'charged_units'));
    }

    $usage['remaining'] = vdl_ai_seo_get_status_int($usage_payload, array('remaining', 'remaining_units', 'left', 'available'));
    if ($usage['remaining'] === null) {
        $usage['remaining'] = vdl_ai_seo_get_status_int($payload, array('remaining', 'remaining_units'));
    }
    if ($usage['remaining'] === null && isset($payload['status_snapshot']) && is_array($payload['status_snapshot'])) {
        $usage['remaining'] = vdl_ai_seo_get_status_int($payload['status_snapshot'], array('remaining', 'remaining_units'));
    }

    $usage['monthly_limit'] = vdl_ai_seo_get_status_int($usage_payload, array('monthly_limit', 'limit', 'monthly_quota', 'monthly_limit_units'));
    if ($usage['monthly_limit'] === null) {
        $usage['monthly_limit'] = vdl_ai_seo_get_status_int($payload, array('monthly_limit', 'monthly_quota', 'monthly_limit_units'));
    }
    if ($usage['monthly_limit'] === null && isset($payload['status_snapshot']) && is_array($payload['status_snapshot'])) {
        $usage['monthly_limit'] = vdl_ai_seo_get_status_int($payload['status_snapshot'], array('monthly_limit', 'monthly_quota', 'monthly_limit_units'));
    }

    return $usage;
}

function vdl_ai_seo_get_last_status_snapshot()
{
    $snapshot = get_option('vdl_ai_seo_status_snapshot', array());
    $snapshot = is_array($snapshot) ? $snapshot : array();

    if (empty($snapshot) || !array_key_exists('last_checked', $snapshot)) {
        return array();
    }

    return vdl_ai_seo_sanitize_status_snapshot($snapshot);
}

function vdl_ai_seo_sanitize_status_payload($payload)
{
    if (!is_array($payload)) {
        $checked_at = current_time('timestamp');

        return array(
            'last_checked' => $checked_at,
            'checked_at' => vdl_ai_seo_get_checked_at_ms(),
        );
    }

    $status_value = vdl_ai_seo_get_status_text($payload, array('status', 'state', 'license_status'));
    $plan_value = vdl_ai_seo_get_status_text($payload, array('plan', 'tier', 'license_plan', 'license_tier', 'product'));
    $upgrade_url = vdl_ai_seo_get_status_text($payload, array('upgrade_url'));

    $usage = null;
    foreach (array('usage', 'quota', 'license_usage', 'units', 'license') as $usage_key) {
        if (isset($payload[$usage_key]) && is_array($payload[$usage_key])) {
            $usage = $payload[$usage_key];
            break;
        }
    }

    $used_units = vdl_ai_seo_get_status_int($usage, array('used', 'used_units', 'consumed', 'total_used', 'charged_units'));
    if ($used_units === null) {
        $used_units = vdl_ai_seo_get_status_int($payload, array('used', 'used_units', 'charged_units'));
    }

    $remaining_units = vdl_ai_seo_get_status_int($usage, array('remaining', 'remaining_units', 'left', 'available'));
    if ($remaining_units === null) {
        $remaining_units = vdl_ai_seo_get_status_int($payload, array('remaining', 'remaining_units'));
    }

    $monthly_limit = vdl_ai_seo_get_status_int($usage, array('monthly_limit', 'limit', 'monthly_quota', 'monthly_limit_units'));
    if ($monthly_limit === null) {
        $monthly_limit = vdl_ai_seo_get_status_int($payload, array('monthly_limit', 'monthly_quota', 'monthly_limit_units'));
    }

    $last_checked = vdl_ai_seo_get_status_int($payload, array('last_checked'));
    if ($last_checked === null) {
        $last_checked = current_time('timestamp');
    }

    $checked_at = vdl_ai_seo_get_status_int($payload, array('checked_at'));
    if ($checked_at === null) {
        $checked_at = vdl_ai_seo_get_checked_at_ms();
    }

    $safe = array(
        'last_checked' => $last_checked,
    );
    $safe['checked_at'] = $checked_at;

    $free_remaining = vdl_ai_seo_get_status_int($usage, array('free_remaining', 'free_remaining_units', 'free_remaining_optimizes'));
    if ($free_remaining === null) {
        $free_remaining = vdl_ai_seo_get_status_int($payload, array('free_remaining', 'free_remaining_units', 'free_remaining_optimizes'));
    }
    if ($free_remaining !== null) {
        $safe['free_remaining'] = $free_remaining;
    }

    $free_limit = vdl_ai_seo_get_status_int($usage, array('free_limit', 'free_limit_units', 'free_limit_optimizes'));
    if ($free_limit === null) {
        $free_limit = vdl_ai_seo_get_status_int($payload, array('free_limit', 'free_limit_units', 'free_limit_optimizes'));
    }
    if ($free_limit !== null) {
        $safe['free_limit'] = $free_limit;
    }

    if ($status_value !== null) {
        $safe['status'] = $status_value;
    }

    if ($plan_value !== null) {
        $safe['plan'] = $plan_value;
    }
    if ($upgrade_url !== null) {
        $safe['upgrade_url'] = esc_url_raw($upgrade_url);
    }

    if ($used_units !== null) {
        $safe['used_units'] = $used_units;
    }

    if ($remaining_units !== null) {
        $safe['remaining_units'] = $remaining_units;
    }

    if ($monthly_limit !== null) {
        $safe['monthly_limit'] = $monthly_limit;
    }
    if ($used_units !== null || $remaining_units !== null || $monthly_limit !== null) {
        $usage_payload = array();
        if ($used_units !== null) {
            $usage_payload['used'] = $used_units;
        }
        if ($remaining_units !== null) {
            $usage_payload['remaining'] = $remaining_units;
        }
        if ($monthly_limit !== null) {
            $usage_payload['monthly_limit'] = $monthly_limit;
        }
        if ($free_remaining !== null) {
            $usage_payload['free_remaining'] = $free_remaining;
        }
        if ($free_limit !== null) {
            $usage_payload['free_limit'] = $free_limit;
        }
        $safe['usage'] = $usage_payload;
    }

    return $safe;
}

function vdl_ai_seo_normalize_free_status($payload)
{
    $safe = vdl_ai_seo_sanitize_status_payload($payload);
    $usage = vdl_ai_seo_normalize_usage($safe);
    $plan_value = isset($safe['plan']) ? $safe['plan'] : '';
    $status_value = isset($safe['status']) ? $safe['status'] : '';
    $free_remaining = array_key_exists('free_remaining', $safe) ? $safe['free_remaining'] : null;
    $free_limit = array_key_exists('free_limit', $safe) ? $safe['free_limit'] : null;

    if ($free_remaining === null && is_numeric($usage['remaining'])) {
        $free_remaining = (int) $usage['remaining'];
    }
    if ($free_limit === null && is_numeric($usage['monthly_limit'])) {
        $free_limit = (int) $usage['monthly_limit'];
    }

    $is_locked = ($free_remaining !== null && (int) $free_remaining <= 0);

    return array(
        'plan' => $plan_value !== '' ? $plan_value : $status_value,
        'free_remaining' => $free_remaining,
        'free_limit' => $free_limit,
        'is_locked' => $is_locked,
    );
}

function vdl_ai_seo_get_status_text($payload, $keys)
{
    if (!is_array($payload)) {
        return null;
    }

    foreach ($keys as $key) {
        if (isset($payload[$key]) && is_scalar($payload[$key])) {
            $value = sanitize_text_field(wp_unslash((string) $payload[$key]));
            if ($value !== '') {
                return $value;
            }
        }
    }

    return null;
}

function vdl_ai_seo_get_status_int($payload, $keys)
{
    if (!is_array($payload)) {
        return null;
    }

    foreach ($keys as $key) {
        if (isset($payload[$key]) && is_scalar($payload[$key]) && $payload[$key] !== '') {
            if (is_numeric($payload[$key])) {
                return max(0, absint($payload[$key]));
            }
        }
    }

    return null;
}
