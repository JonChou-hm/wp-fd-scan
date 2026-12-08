<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

final class SettingsProviderRegistry
{
    /** @var array<mixed> */
    private static array $settings = [];

    /**
     * @param array<mixed> $keys
     */
    public static function register(string $id, array $keys, callable $default, callable $sanitize): void
    {
        $id = trim($id);
        if ($id === '') {
            throw new \InvalidArgumentException('Settings provider ID must not be empty.');
        }
        foreach ($keys as $key) {
            if (!is_string($key) || !preg_match('/^aist_[a-z0-9_]+$/', $key)) {
                throw new \InvalidArgumentException('Settings provider keys must be valid option names.');
            }
            if (isset(self::$settings[$key]) && self::$settings[$key]['id'] !== $id) {
                throw new \InvalidArgumentException('Settings option already belongs to another provider.');
            }
        }
        foreach ($keys as $key) {
            self::$settings[$key] = ['id'=>$id,'default'=>$default,'sanitize'=>$sanitize];
        }
    }
    public static function has(string $key): bool { return isset(self::$settings[$key]); }
    /**
     * @return mixed
     */
    public static function default_value(string $key)
    {
        if (!self::has($key)) throw new \InvalidArgumentException('No settings provider for option.');
        return (self::$settings[$key]['default'])($key);
    }
    /**
     * @param mixed $value
     * @return array<mixed>
     */
    public static function sanitize(string $key, $value): array
    {
        if (!self::has($key)) return ['ok'=>false,'value'=>null];
        $result=(self::$settings[$key]['sanitize'])($key,$value);
        if (!is_array($result) || !isset($result['ok']) || !is_bool($result['ok']) || !array_key_exists('value',$result)) {
            throw new \UnexpectedValueException('Settings sanitizer must return an ok flag and value.');
        }
        return $result;
    }
}
