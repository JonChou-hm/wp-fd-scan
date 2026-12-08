<?php

if (!defined('ABSPATH'))
    exit;


if (!class_exists('Tricot_Debug')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot_Debug
    {
        /** @var Tricot father class */
        private $tricot;
        public $debug_level;
        public $debug = [];
        
        
        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            global $wpdb;
            
            $this->tricot = &$tricot;
        }
        
        public function get_debug_level()
        {
     
            if (!$this->debug_level) {
                
                if(defined('TRICOT_FLUSH_DEBUG') && TRICOT_FLUSH_DEBUG) {
                    $this->flush_debug_log();
                }
                
                
                $this->debug_level = get_option('tricot_debug_level', 'none');
            }
          
            return $this->debug_level;
        }
        
        public function log($level, $message, $context = [])
        {
            if (!$this->should_log($level)) {
                return false;
            }
            $formatted = $this->format_message($level, $message, $context);
            
            if ($this->get_debug_level() == 'show_debug') {
                $this->debug[] = $formatted;
            }
            
            if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
                // phpcs:ignore
                error_log($formatted);
            } else {
                $this->write_to_file($formatted);
            }
        }
        
        private function should_log($level)
        {
            $levels = array(
                'none' => 0,
                'error' => 1,
                'warning' => 2,
                'info' => 3,
                'debug' => 4,
                'show_debug' => 5,
            );
            
            if (!isset($levels[$level]) || !isset($levels[$this->get_debug_level()])) {
                return false;
            }
            
            return $levels[$level] <= $levels[$this->get_debug_level()];
        }
        
        private function format_message($level, $message, $context = array())
        {
            $date = date_i18n('Y-m-d H:i:s');
            $formatted = "[{$date}] [{$level}] {$message}";

            if (!empty($context)) {
                // phpcs:ignore
                $formatted .= PHP_EOL . print_r($this->redact_sensitive($context), true);
            }

            return $formatted;
        }

        /**
         * Keys whose values must never reach the log files in clear text.
         * Compared case-insensitively.
         *
         * @since 3.7.1
         * @var string[]
         */
        private static $sensitive_keys = array(
            'license',
            'license_key',
            'api_key',
            'authorization',
            'tricot_license_key',
            'tricot_api_key',
        );

        /**
         * Recursively masks secret values (license and API keys) before a
         * context payload is written to the debug log. The log files live in
         * wp-uploads — anyone who obtains them (support bundle, misconfigured
         * server, backup leak) must not be able to impersonate the site
         * against the Tricot app.
         *
         * Objects are cloned so the caller's data is never mutated.
         *
         * @since 3.7.1
         */
        private function redact_sensitive($data)
        {
            if (is_array($data)) {
                foreach ($data as $key => $value) {
                    if (is_string($key) && in_array(strtolower($key), self::$sensitive_keys, true) && is_string($value) && $value !== '') {
                        $data[$key] = self::mask_secret($value);
                    } else {
                        $data[$key] = $this->redact_sensitive($value);
                    }
                }
                return $data;
            }

            if (is_object($data)) {
                $clone = clone $data;
                foreach (get_object_vars($clone) as $key => $value) {
                    if (in_array(strtolower($key), self::$sensitive_keys, true) && is_string($value) && $value !== '') {
                        $clone->$key = self::mask_secret($value);
                    } else {
                        $clone->$key = $this->redact_sensitive($value);
                    }
                }
                return $clone;
            }

            return $data;
        }

        private static function mask_secret($value)
        {
            if (strlen($value) <= 8) {
                return '***';
            }

            return substr($value, 0, 4) . '…' . substr($value, -4);
        }
        
        /**
         * Absolute path of the directory holding the debug log, inside
         * wp-uploads.
         *
         * @since 3.7.3
         */
        private function get_log_dir()
        {
            $upload_dir = wp_upload_dir();
            return trailingslashit($upload_dir['basedir']) . 'tricot';
        }

        /**
         * Absolute path of the debug log file. The basename carries a
         * per-site random suffix so the file is not guessable from outside on
         * servers where the .htaccess guard is ignored (e.g. nginx).
         *
         * @since 3.7.3
         */
        private function get_log_file()
        {
            $suffix = get_option('tricot_debug_log_suffix');
            if (!is_string($suffix) || $suffix === '') {
                $suffix = function_exists('wp_generate_password')
                    ? wp_generate_password(20, false, false)
                    : substr(md5(uniqid('', true)), 0, 20);
                update_option('tricot_debug_log_suffix', $suffix, false);
            }
            return $this->get_log_dir() . '/tricot-debug-' . $suffix . '.log';
        }

        /**
         * Creates the log directory and drops the access-protection files.
         * The debug log lives in wp-uploads and previously sat at a fixed,
         * publicly downloadable path (…/uploads/tricot/tricot_debug.log). We
         * deny direct HTTP access (Apache) and remove any legacy exposed log.
         *
         * @since 3.7.3
         */
        private function ensure_log_dir()
        {
            $dir = $this->get_log_dir();
            if (!is_dir($dir)) {
                wp_mkdir_p($dir);
            }

            $htaccess = $dir . '/.htaccess';
            if (!file_exists($htaccess)) {
                // phpcs:ignore
                @file_put_contents(
                    $htaccess,
                    "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n"
                );
            }

            $index = $dir . '/index.php';
            if (!file_exists($index)) {
                // phpcs:ignore
                @file_put_contents($index, "<?php // Silence is golden");
            }

            // Remove the legacy, publicly-guessable log left by earlier
            // versions so an upgraded site stops exposing it.
            $legacy = $dir . '/tricot_debug.log';
            if (is_file($legacy)) {
                wp_delete_file($legacy);
            }

            return $dir;
        }

        private function write_to_file($message)
        {
            $this->ensure_log_dir();

            $message .= PHP_EOL;

            // phpcs:ignore
            $result = @file_put_contents($this->get_log_file(), $message, FILE_APPEND);
            return $result !== false;
        }

        public function flush_debug_log(){
            $log_file = $this->get_log_file();
            if(is_file($log_file)){
                wp_delete_file($log_file);
            }
            // Also drop the legacy fixed-name log if it is still around.
            $legacy = $this->get_log_dir() . '/tricot_debug.log';
            if (is_file($legacy)) {
                wp_delete_file($legacy);
            }
        }
        
        public function log_debug($name, $log, $n)
        {
            $this->log("debug", $name, $log);
        }
        
        public function show_log()
        {
            $logs = "";
            if ($this->debug) {
                foreach ($this->debug as $item) {
                    $logs .= "<pre>".$item . "</pre>";
                }
            }
            
            return $logs;
        }
    }
    
}