<?php

if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Notice_Ownership
{
    public static function belongs_to_plugin($callback, $plugin_dir)
    {
        if (is_string($callback)) {
            return self::name_is_ours($callback);
        }
        if (is_array($callback) && isset($callback[0])) {
            $owner = is_object($callback[0]) ? get_class($callback[0]) : (string) $callback[0];
            return self::name_is_ours($owner);
        }
        if ($callback instanceof Closure) {
            return self::closure_lives_in($callback, $plugin_dir);
        }
        if (is_object($callback)) {
            return self::name_is_ours(get_class($callback));
        }
        return false;
    }

    public static function foreign_callbacks($hook_callbacks, $plugin_dir)
    {
        $foreign = array();
        foreach ((array) $hook_callbacks as $priority => $callbacks) {
            foreach ((array) $callbacks as $entry) {
                if (!isset($entry['function']) || self::belongs_to_plugin($entry['function'], $plugin_dir)) {
                    continue;
                }
                $foreign[] = array('function' => $entry['function'], 'priority' => $priority);
            }
        }
        return $foreign;
    }

    private static function name_is_ours($name)
    {
        return stripos(ltrim((string) $name, '\\'), 'neuroon') === 0;
    }

    private static function closure_lives_in(Closure $closure, $plugin_dir)
    {
        $plugin_dir = rtrim((string) $plugin_dir, '/\\');
        if ($plugin_dir === '') {
            return false;
        }
        try {
            $file = (string) (new ReflectionFunction($closure))->getFileName();
        } catch (ReflectionException $e) {
            return false;
        }
        return strpos($file, $plugin_dir . DIRECTORY_SEPARATOR) === 0;
    }
}
