<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Options_Cache {

    private static $cache = [];

    /**
     * Get option with static caching
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public static function get($key, $default = '') {
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $value = \get_option($key, $default);
        self::$cache[$key] = $value;

        return $value;
    }

    /**
     * Get multiple options at once
     *
     * @param array $keys
     * @return array
     */
    public static function get_many($keys) {
        $results = [];
        foreach ($keys as $key) {
            $results[$key] = self::get($key);
        }
        return $results;
    }

    /**
     * Set option and update cache
     *
     * @param string $key
     * @param mixed $value
     * @return bool
     */
    public static function set($key, $value) {
        self::$cache[$key] = $value;
        return \update_option($key, $value);
    }

    /**
     * Clear the static cache
     */
    public static function flush() {
        self::$cache = [];
    }
}
