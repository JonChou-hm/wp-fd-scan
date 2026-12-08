<?php

class VounceAI_Logger
{

  // should be called when the plugin is loaded
    public static function setup_logger()
    {
        if (!isset($GLOBALS['wp_log_plugins'])) {
            $GLOBALS['wp_log_plugins'] = array();
        }
        $GLOBALS['wp_log_plugins'][VounceAI_Config::VOUNCE_PLUGIN_NAME] = array();
        $GLOBALS['wp_log_plugins'][VounceAI_Config::VOUNCE_PLUGIN_NAME . '-vars'] = array();
    }

    public static function format_log_entry($level, $msg)
    {
        if (!is_string($msg)) {
            $encoded_msg = wp_json_encode($msg);
            $msg = false === $encoded_msg ? '' : $encoded_msg;
        }

        return '[' . VounceAI_Config::VOUNCE_PLUGIN_NAME . '] [' . $level . '] ' . $msg;
    }

    private static function log_wp_log($log_entry)
    {
        $GLOBALS['wp_log'][VounceAI_Config::VOUNCE_PLUGIN_NAME][] = $log_entry;
    }

    private static function log_wp_log_var($var, $val)
    {
        $GLOBALS['wp_log'][VounceAI_Config::VOUNCE_PLUGIN_NAME . '-vars'][$var] = $val;
    }

    private static function log_error_log($log_entry)
    {
        error_log($log_entry);
    }

    public static function log($level, $msg)
    {
        if (VounceAI_Config::debug_loggging_enabled()) {
            $log_entry = VounceAI_Logger::format_log_entry($level, $msg);
            VounceAI_Logger::log_wp_log($log_entry);
            VounceAI_Logger::log_error_log($log_entry);
        }
    }

    public static function log_var($level, $var, $val)
    {
        if (VounceAI_Config::debug_loggging_enabled()) {
            VounceAI_Logger::log($level, '$' . $var . ': ' . $val);
            VounceAI_Logger::log_wp_log_var($var, $val);
        }
    }

    public static function info($msg)
    {
        VounceAI_Logger::log('INFO', $msg);
    }

    public static function warning($msg)
    {
        VounceAI_Logger::log('WARNING', $msg);
    }

    public static function debug($msg)
    {
        VounceAI_Logger::log('DEBUG', $msg);
    }

    public static function debug_var($var, $val)
    {
        VounceAI_Logger::log_var('DEBUG', $var, $val);
    }

    public static function config($msg)
    {
        VounceAI_Logger::log('CONFIG', $msg);
    }
}
