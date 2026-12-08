<?php

/**
 * TABLEON Storage
 *
 * Keeps small pieces of data of a not logged in visitor (lists of favourites and compared posts)
 *
 * @since   1.0.0
 */
if (!defined('ABSPATH'))
    die('No direct access allowed');

//keeps current visitor data
if (!class_exists('TABLEON_STORAGE')) {

    final class TABLEON_STORAGE {

        public $type = 'transient'; //session, transient, cookie
        private $cookie_name = 'tableon_visitor';
        private $visitor_key = '';
        private $lifetime = 2592000; //30 days

        public function __construct($type = '') {
            if (!empty($type)) {
                $this->type = $type;
            }

            if ($this->type == 'session') {
                if (!session_id()) {
                    @session_start();
                }
            }

            // Each visitor has own random key kept in a cookie. The key is created only when
            // the visitor saves something, so pages stay free of cookies for everybody else.
            if (isset($_COOKIE[$this->cookie_name]) AND is_string($_COOKIE[$this->cookie_name]) AND preg_match('/^[a-f0-9]{32}$/', $_COOKIE[$this->cookie_name])) {
                $this->visitor_key = $_COOKIE[$this->cookie_name];
            }
        }

        /**
         * Name of the transient of the current visitor
         *
         * @since 1.0.9
         * @param boolean $create create the visitor key if the visitor has no one
         * @return string empty string if the visitor has no key
         */
        private function get_transient_key($create = false) {
            if (empty($this->visitor_key) AND $create AND !headers_sent()) {
                $this->visitor_key = bin2hex(random_bytes(16));
                setcookie($this->cookie_name, $this->visitor_key, time() + $this->lifetime, (defined('COOKIEPATH') AND COOKIEPATH) ? COOKIEPATH : '/', defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '', is_ssl(), true);
                $_COOKIE[$this->cookie_name] = $this->visitor_key;
            }

            return empty($this->visitor_key) ? '' : 'tableon_v_' . $this->visitor_key;
        }

        /**
         * Set value into the storage
         *
         * @since 1.0.0
         * @param string $key
         * @param string $value
         * @return void
         */
        public function set_val($key, $value) {
            $value = sanitize_text_field($value);

            switch ($this->type) {
                case 'session':
                    $_SESSION[$key] = $value;
                    break;
                case 'transient':
                    $transient_key = $this->get_transient_key(true);
                    if (empty($transient_key)) {
                        break;
                    }

                    $data = get_transient($transient_key);
                    if (!is_array($data)) {
                        $data = array();
                    }
                    $data[$key] = $value;
                    set_transient($transient_key, $data, $this->lifetime);
                    break;
                case 'cookie':
                    if (!headers_sent()) {
                        setcookie($key, $value, time() + $this->lifetime, (defined('COOKIEPATH') AND COOKIEPATH) ? COOKIEPATH : '/', defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '', is_ssl(), true);
                    }
                    break;

                default:
                    break;
            }
        }

        /**
         * Get value from the storage
         *
         * @since 1.0.0
         * @param string $key
         * @return string
         */
        public function get_val($key) {
            $value = '';
            switch ($this->type) {
                case 'session':
                    if ($this->is_isset($key)) {
                        $value = $_SESSION[$key];
                    }
                    break;
                case 'transient':
                    $transient_key = $this->get_transient_key();
                    if (empty($transient_key)) {
                        break;
                    }

                    $data = get_transient($transient_key);
                    if (is_array($data) AND isset($data[$key])) {
                        $value = $data[$key];
                    }
                    break;
                case 'cookie':
                    if ($this->is_isset($key)) {
                        $value = $_COOKIE[$key];
                    }
                    break;

                default:
                    break;
            }

            return is_scalar($value) ? sanitize_text_field(strval($value)) : '';
        }

        /**
         * Is key exists
         *
         * @since 1.0.0
         * @param string $key
         * @return boolean
         */
        public function is_isset($key) {
            $isset = false;
            switch ($this->type) {
                case 'session':
                    $isset = isset($_SESSION[$key]);
                    break;
                case 'transient':
                    $isset = (bool) $this->get_val($key);
                    break;
                case 'cookie':
                    $isset = isset($_COOKIE[$key]);
                    break;

                default:
                    break;
            }

            return $isset;
        }

    }

}
