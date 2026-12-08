<?php

if (! defined('ABSPATH')) {
    exit;
}

function ibs_webmcp_for_ninja_forms_send_plugin_data($plugin_slug, $endpoint, $user_email = null, $timezone = null)
{
    $api_url = 'http://pluginconnect.ibsofts.com/api';
    $site_url = site_url();

    $data = [
        'plugin_slug' => $plugin_slug,
        'site_url'     => $site_url,
    ];

    if (! empty($user_email)) {
        $data['user_email'] = $user_email;
    }

    if (! empty($timezone)) {
        $data['timezone'] = $timezone;
    }

    wp_remote_post(
        $api_url . '/' . $endpoint,
        [
            'body' => $data,
        ]
    );
}

function ibs_webmcp_for_ninja_forms_get_timezone()
{
    $timezone = get_option('timezone_string');

    if (! empty($timezone)) {
        return $timezone;
    }

    $offset = (float) get_option('gmt_offset');

    if ($offset == 0) {
        return 'UTC+0';
    }

    $sign = ($offset > 0) ? '+' : '-';
    $offset = abs($offset);

    $hours = floor($offset);
    $minutes = ($offset - $hours) * 60;

    if ($minutes == 0) {
        return sprintf('UTC%s%d', $sign, $hours);
    }

    return sprintf(
        'UTC%s%d:%02d',
        $sign,
        $hours,
        $minutes
    );
}
