<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Debug
{
    public static function is_debug_mode_enabled()
    {
        $settings = get_option(Pasts_Express_Core::get_configs('settings_key'));
        return isset($settings['debug_mode']) && $settings['debug_mode'] === 'yes';
    }

    public static function debug_write($message, $type = '')
    {
        if (self::is_debug_mode_enabled()) {
            Pasts_Express_Core::add_required_directories();

            $time = current_time('Y-m-d H:i:s');
            $file_name = 'ekis_' . current_time('Y-m-d') . '.log';
            $log = $time . PHP_EOL;
            if ($type) {
                $log .= '===== ' . $type . ' =====' . PHP_EOL;
            }
            $normalized_message = is_scalar($message)
                ? (string) $message
                : wp_json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($normalized_message)) {
                $normalized_message = '[unserializable debug payload]';
            }
            $log .= $normalized_message . PHP_EOL;
            Pasts_Express_Uploads_Files::append_file('debug', $file_name, $log);
        }
    }


    public static function courier_call_write($endpoint, $request_body, $response)
    {
        Pasts_Express_Core::add_required_directories();

        $masked_request_body = self::mask_sensitive_values($request_body);
        $masked_api_key = '';
        if (is_array($request_body)) {
            if (isset($request_body['secret'])) {
                $masked_api_key = self::mask_api_key($request_body['secret']);
            } elseif (isset($request_body['auth'])) {
                $masked_api_key = self::mask_api_key($request_body['auth']);
            } elseif (isset($request_body['api_key'])) {
                $masked_api_key = self::mask_api_key($request_body['api_key']);
            }
        }

        $response_output = is_scalar($response)
            ? (string) $response
            : wp_json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($response_output)) {
            $response_output = '[unserializable response payload]';
        }

        $time = current_time('Y-m-d H:i:s');
        $file_name = 'courier_' . current_time('Y-m-d') . '.log';
        $request_output = wp_json_encode($masked_request_body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($request_output)) {
            $request_output = '[unserializable request payload]';
        }

        $separator = str_repeat('=', 90);
        $log = $separator . PHP_EOL;
        $log .= 'COURIER CALL | ' . $time . PHP_EOL;
        $log .= $separator . PHP_EOL;
        $log .= 'Endpoint: ' . esc_url_raw((string) $endpoint) . PHP_EOL;
        $log .= 'API key: ' . $masked_api_key . PHP_EOL;
        $log .= PHP_EOL . '--- REQUEST JSON BODY ---' . PHP_EOL;
        $log .= $request_output . PHP_EOL;
        $log .= PHP_EOL . '--- ENDPOINT RESPONSE ---' . PHP_EOL;
        $log .= $response_output . PHP_EOL;
        $log .= $separator . PHP_EOL . PHP_EOL;

        Pasts_Express_Uploads_Files::append_file('debug', $file_name, $log);
        self::delete_old_files(30);
    }

    public static function mask_api_key($api_key)
    {
        $api_key = (string) $api_key;
        $length = strlen($api_key);
        if ($length === 0) {
            return '';
        }
        if ($length <= 6) {
            return substr($api_key, 0, 1) . '***' . substr($api_key, -1);
        }

        return substr($api_key, 0, 3) . '***' . substr($api_key, -3);
    }

    private static function mask_sensitive_values($data)
    {
        if (!is_array($data)) {
            return $data;
        }

        foreach ($data as $key => $value) {
            $normalized_key = strtolower((string) $key);
            if (in_array($normalized_key, array('secret', 'auth', 'api_key'), true)) {
                $data[$key] = self::mask_api_key($value);
            } elseif (is_array($value)) {
                $data[$key] = self::mask_sensitive_values($value);
            }
        }

        return $data;
    }

    public static function get_all_files()
    {
        if (!self::is_debug_mode_enabled()) {
            return array();
        }

        $debug_params = Pasts_Express_Core::get_configs('debug');
        $delete_after = isset($debug_params['delete_after']) ? (int) $debug_params['delete_after'] : 30;
        self::delete_old_files($delete_after);
        return self::filter_log_files(Pasts_Express_Uploads_Files::read_log_files('debug'), 'ekis_');
    }

    public static function get_courier_files()
    {
        self::delete_old_files(30);
        return self::filter_log_files(Pasts_Express_Uploads_Files::read_log_files('debug'), 'courier_');
    }

    private static function filter_log_files($files, $prefix)
    {
        return array_values(array_filter((array) $files, static function ($file) use ($prefix) {
            return isset($file['name']) && strpos((string) $file['name'], $prefix) === 0;
        }));
    }

    private static function delete_old_files($older_than)
    {
        Pasts_Express_Core::add_required_directories();
        foreach (Pasts_Express_Uploads_Files::read_log_files('debug') as $file) {
            $date = $file['day'] ?? '';
            if ($date === '') {
                continue;
            }

            $file_time = strtotime($date);
            if ($file_time === false) {
                continue;
            }

            $file_retention_days = (int) $older_than;
            $threshold = current_time('timestamp') - ($file_retention_days * DAY_IN_SECONDS);
            if ($file_time < $threshold) {
                Pasts_Express_Uploads_Files::delete_file('debug', $file['name']);
            }
        }
    }
}
