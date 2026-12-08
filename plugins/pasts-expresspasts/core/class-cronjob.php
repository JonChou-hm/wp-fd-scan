<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Cronjob
{
    const HOOK = 'pasts_express_location_update';
    const DEFAULT_INTERVAL = 'daily';

    public static function init()
    {
        add_filter('cron_schedules', array(__CLASS__, 'pasts_express_add_custom_schedules'));
        add_action(self::HOOK, array(__CLASS__, 'pasts_express_generate_locations_file'));
        add_action('wp_ajax_pasts_express_fetch_data', array(__CLASS__, 'ajax_generate_locations_file'));
        add_action('wp_ajax_pasts_express_save_locations_update_interval', array(__CLASS__, 'ajax_save_locations_update_interval'));

        register_activation_hook(WP_PLUGIN_DIR . '/' . PASTS_EXPRESS_BASENAME, array(__CLASS__, 'activation'));
        register_deactivation_hook(WP_PLUGIN_DIR . '/' . PASTS_EXPRESS_BASENAME, array(__CLASS__, 'deactivation'));
    }

    public static function activation()
    {
        self::reschedule_location_update(self::get_saved_interval());
    }

    public static function deactivation()
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    public static function pasts_express_add_custom_schedules($schedules)
    {
        if (!isset($schedules['daily'])) {
            $schedules['daily'] = array(
                'interval' => DAY_IN_SECONDS,
                'display'  => __('Once daily', 'pasts-expresspasts'),
            );
        }

        if (!isset($schedules['weekly'])) {
            $schedules['weekly'] = array(
                'interval' => WEEK_IN_SECONDS,
                'display'  => __('Once weekly', 'pasts-expresspasts'),
            );
        }

        return $schedules;
    }

    public static function get_interval_options()
    {
        return array(
            'disabled'   => __('Disabled', 'pasts-expresspasts'),
            'hourly'     => __('Once hourly', 'pasts-expresspasts'),
            'twicedaily' => __('Twice daily', 'pasts-expresspasts'),
            'daily'      => __('Once daily', 'pasts-expresspasts'),
            'weekly'     => __('Once weekly', 'pasts-expresspasts'),
        );
    }

    public static function get_saved_interval()
    {
        $settings = Pasts_Express_Core::get_settings();
        $interval = is_array($settings) && isset($settings['locations_update_interval']) ? $settings['locations_update_interval'] : self::DEFAULT_INTERVAL;
        $options = self::get_interval_options();

        return isset($options[$interval]) ? $interval : self::DEFAULT_INTERVAL;
    }

    public static function reschedule_location_update($interval = null)
    {
        $interval = $interval ?: self::get_saved_interval();
        $options = self::get_interval_options();

        if (!isset($options[$interval])) {
            $interval = self::DEFAULT_INTERVAL;
        }

        wp_clear_scheduled_hook(self::HOOK);

        if ($interval === 'disabled') {
            self::log('Automatic data update disabled.', true);
            return;
        }

        $schedules = wp_get_schedules();
        $start_time = time();

        if (isset($schedules[$interval]['interval'])) {
            $start_time += (int) $schedules[$interval]['interval'];
        }

        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event($start_time, $interval, self::HOOK);
            self::log(sprintf('Automatic data update scheduled. Interval: %s.', $interval), true);
        }
    }

    public static function get_next_scheduled_text()
    {
        $timestamp = wp_next_scheduled(self::HOOK);
        if (!$timestamp) {
            return __('Not scheduled', 'pasts-expresspasts');
        }

        if (function_exists('wp_date') && function_exists('wp_timezone')) {
            return wp_date('Y-m-d H:i:s', $timestamp, wp_timezone());
        }

        return get_date_from_gmt(gmdate('Y-m-d H:i:s', $timestamp), 'Y-m-d H:i:s');
    }

    public static function ajax_save_locations_update_interval()
    {
        check_ajax_referer('pasts_express_save_locations_update_interval', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array(
                'message' => __('You do not have permission to change data update interval.', 'pasts-expresspasts'),
            ), 403);
        }

        $interval = isset($_POST['interval']) ? sanitize_key(wp_unslash($_POST['interval'])) : self::DEFAULT_INTERVAL;
        $options = self::get_interval_options();

        if (!isset($options[$interval])) {
            wp_send_json_error(array(
                'message' => __('Invalid automatic data update interval.', 'pasts-expresspasts'),
            ), 400);
        }

        $settings = Pasts_Express_Core::get_settings();
        if (!is_array($settings)) {
            $settings = array();
        }

        $settings['locations_update_interval'] = $interval;
        update_option('woocommerce_post_settings', $settings);

        self::reschedule_location_update($interval);

        wp_send_json_success(array(
            'message'               => __('Automatic data update interval saved.', 'pasts-expresspasts'),
            'interval'              => $interval,
            'next_scheduled_update' => self::get_next_scheduled_text(),
        ));
    }

    public static function ajax_generate_locations_file()
    {
        check_ajax_referer('pasts_express_fetch_data', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array(
                'message' => __('You do not have permission to update data.', 'pasts-expresspasts'),
                'log'     => self::get_log_content(120),
            ), 403);
        }

        $result = self::pasts_express_generate_locations_file('manual');

        if (!empty($result['failed'])) {
            $message = sprintf(
                /* translators: 1: number of successful updates, 2: number of failed updates */
                __('Data update finished with errors. Success: %1$d. Failed: %2$d.', 'pasts-expresspasts'),
                (int) $result['success'],
                (int) $result['failed']
            );

            wp_send_json_error(array(
                'message' => $message,
                'result'  => $result,
                'log'     => self::get_log_content(120),
            ), 500);
        }

        wp_send_json_success(array(
            'message' => __('Data update completed.', 'pasts-expresspasts'),
            'result'  => $result,
            'log'     => self::get_log_content(120),
        ));
    }

    public static function pasts_express_generate_locations_file($run_type = 'cron')
    {
        self::log(sprintf('Data update started. Run type: %s.', $run_type), true);

        $summary = array(
            'success' => 0,
            'failed'  => 0,
            'items'   => array(),
        );

        $settings = Pasts_Express_Core::get_settings();
        $source_key = (is_array($settings) && isset($settings['test_mode']) && $settings['test_mode'] === 'yes') ? 'test_source_url' : 'source_url';

        $sources = array(
            array(
                'label'       => 'Countries',
                'config_key'  => 'post_countries',
                'source_key'  => 'source_url',
                'target_file' => 'countries.json',
            ),
            array(
                'label'       => 'Latvia parcel terminals',
                'config_key'  => 'locations',
                'source_key'  => $source_key,
                'target_file' => 'locations.json',
            ),
            array(
                'label'       => 'Lithuania parcel terminals',
                'config_key'  => 'locations_lt',
                'source_key'  => $source_key,
                'target_file' => 'locations_lt.json',
            ),
            array(
                'label'       => 'Latvia post offices',
                'config_key'  => 'office_locations',
                'source_key'  => $source_key,
                'target_file' => 'locations_office.json',
            ),
            array(
                'label'       => 'Lithuania post offices',
                'config_key'  => 'office_locations_lt',
                'source_key'  => $source_key,
                'target_file' => 'locations_office_lt.json',
            ),
            array(
                'label'       => 'External parcel terminals',
                'config_key'  => 'ext_locations',
                'source_key'  => $source_key,
                'target_file' => 'ext_locations.json',
            ),
        );

        foreach ($sources as $source) {
            $item_result = self::update_json_source($source);
            $summary['items'][] = $item_result;

            if (!empty($item_result['success'])) {
                $summary['success']++;
            } else {
                $summary['failed']++;
            }
        }

        self::log(sprintf('Data update finished. Success: %d. Failed: %d.', $summary['success'], $summary['failed']), true);

        return $summary;
    }

    private static function update_json_source($source)
    {
        self::log(sprintf('Preparing %s update...', $source['label']), true, true);

        $result = array(
            'label'   => $source['label'],
            'file'    => $source['target_file'],
            'records' => 0,
            'success' => false,
            'message' => '',
        );

        $params = Pasts_Express_Core::get_configs($source['config_key']);
        if (empty($params[$source['source_key']])) {
            $result['message'] = 'Empty source URL.';
            self::log($result['message'], false);
            return $result;
        }

        $response = wp_remote_get(
            esc_url_raw($params[$source['source_key']]),
            array(
                'timeout'   => 30,
                'sslverify' => false,
            )
        );

        if (is_wp_error($response)) {
            $result['message'] = 'Failed. ' . $response->get_error_message();
            self::log($result['message'], false);
            return $result;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code < 200 || $code >= 300 || !is_string($body) || $body === '') {
            $result['message'] = sprintf('Failed. HTTP %d.', $code);
            self::log($result['message'], false);
            return $result;
        }

        $decoded = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $result['message'] = 'Failed. Invalid JSON: ' . json_last_error_msg();
            self::log($result['message'], false);
            return $result;
        }

        if (!Pasts_Express_Uploads_Files::write_file('terminals', $source['target_file'], $body)) {
            $result['message'] = sprintf('Failed. Cannot write file: %s.', $source['target_file']);
            self::log($result['message'], false);
            return $result;
        }

        $result['records'] = is_array($decoded) ? count($decoded) : 0;
        $result['success'] = true;
        $result['message'] = sprintf('Updated. Records: %d. File: %s.', $result['records'], $source['target_file']);

        self::log($result['message'], false);
        return $result;
    }

    public static function get_log_content($limit = 80)
    {
        $limit = absint($limit);
        $limit = $limit > 0 ? $limit : 80;

        $content = Pasts_Express_Uploads_Files::read_file('cron', 'cronjob.log');
        if (!is_string($content) || $content === '') {
            return '';
        }

        $lines = preg_split('/\r\n|\r|\n/', rtrim($content, "\r\n"));
        if (!is_array($lines) || empty($lines)) {
            return '';
        }

        return implode(PHP_EOL, array_slice($lines, -$limit));
    }

    public static function log($message, $show_date = true, $next_same_line = false)
    {
        $message = ($show_date) ? current_time('Y-m-d H:i:s') . ' ' . $message : $message;
        $message = ($next_same_line) ? $message . ' ' : $message . PHP_EOL;

        Pasts_Express_Uploads_Files::append_file('cron', 'cronjob.log', $message);
    }
}
