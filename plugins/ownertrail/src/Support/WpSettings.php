<?php
namespace OwnerTrail\Support;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

final class WpSettings implements SettingsInterface
{
    const OPTION = 'ownertrail_settings';

    public function get(string $key, $default = null)
    {
        $stored = $this->stored();

        if (array_key_exists($key, $stored)) {
            return $stored[$key];
        }
        if (array_key_exists($key, self::DEFAULTS)) {
            return self::DEFAULTS[$key];
        }

        return $default;
    }

    public function set(string $key, $value): void
    {
        $stored = $this->stored();
        $stored[$key] = $value;

        update_option(self::OPTION, $stored, false);
    }

    public function all(): array
    {
        return array_merge(self::DEFAULTS, $this->stored());
    }

    private function stored(): array
    {
        $stored = get_option(self::OPTION, array());

        return is_array($stored) ? $stored : array();
    }
}
