<?php

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class SVGPlus_Logger {
    private static $instance = null;
    private $log_file;
    private $enabled = true;

    private function __construct() {
        try {
            $upload_dir = wp_upload_dir();
            $this->log_file = $upload_dir['basedir'] . '/svgplus-debug.log';
            
            // Create log directory if it doesn't exist
            $log_dir = dirname($this->log_file);
            if (!file_exists($log_dir)) {
                wp_mkdir_p($log_dir);
            }
            
            // Create log file if it doesn't exist
            if (!file_exists($this->log_file)) {
                touch($this->log_file);
                chmod($this->log_file, 0644);
            }
            
            // Start new log session
            $this->log_message("=== SVGPlus Log Session Started ===");
            $this->log_message("WordPress Version: " . get_bloginfo('version'));
            $this->log_message("PHP Version: " . PHP_VERSION);
            $this->log_message("SVGPlus Version: 1.1.2");
            $this->log_message("Upload Directory: " . $upload_dir['basedir']);
            $this->log_message("Log File: " . $this->log_file);
        } catch (Exception $e) {
            error_log('SVGPlus Logger initialization failed: ' . $e->getMessage());
        }
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function log_message($message, $level = 'INFO') {
        try {
            if (!$this->enabled || !$this->log_file) {
                return;
            }

            $timestamp = current_time('mysql');
            $formatted_message = sprintf(
                "[%s] [%s] %s\n",
                $timestamp,
                strtoupper($level),
                $message
            );

            file_put_contents($this->log_file, $formatted_message, FILE_APPEND);
        } catch (Exception $e) {
            error_log('SVGPlus Logger error: ' . $e->getMessage());
        }
    }

    public function log_array($array, $prefix = '') {
        try {
            if (!$this->enabled || !$this->log_file) {
                return;
            }

            foreach ($array as $key => $value) {
                if (is_array($value)) {
                    $this->log_message($prefix . $key . ': Array', 'DEBUG');
                    $this->log_array($value, $prefix . '  ');
                } else {
                    $this->log_message($prefix . $key . ': ' . print_r($value, true), 'DEBUG');
                }
            }
        } catch (Exception $e) {
            error_log('SVGPlus Logger error: ' . $e->getMessage());
        }
    }

    public function log_xml_errors() {
        try {
            $errors = libxml_get_errors();
            foreach ($errors as $error) {
                $this->log_message(
                    sprintf(
                        'XML Error [%d]: %s (Line: %d, Column: %d)',
                        $error->code,
                        trim($error->message),
                        $error->line,
                        $error->column
                    ),
                    'ERROR'
                );
            }
            libxml_clear_errors();
        } catch (Exception $e) {
            error_log('SVGPlus Logger error: ' . $e->getMessage());
        }
    }

    public function get_log_contents() {
        try {
            if (file_exists($this->log_file)) {
                return file_get_contents($this->log_file);
            }
        } catch (Exception $e) {
            error_log('SVGPlus Logger error: ' . $e->getMessage());
        }
        return '';
    }

    public function clear_log() {
        try {
            if (file_exists($this->log_file)) {
                unlink($this->log_file);
                touch($this->log_file);
                chmod($this->log_file, 0644);
            }
        } catch (Exception $e) {
            error_log('SVGPlus Logger error: ' . $e->getMessage());
        }
    }
}
