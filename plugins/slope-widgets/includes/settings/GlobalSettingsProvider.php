<?php
declare(strict_types=1);

namespace SlopeWidgets\Settings;

final class GlobalSettingsProvider
{
    private static $cache = null;

    public static function getEstablishmentId()
    {
        return self::get('uuid', '');
    }

    public static function shouldOpenLinksOnANewTab()
    {
        return self::get('book_target', false);
    }

    private static function get($key, $defaultValue = null)
    {
        if (self::$cache == null) {
            self::$cache = get_option('slope_global_settings');
        }

        $options = self::$cache;

        return (isset($options[$key]) && $options[$key] != '') ? $options[$key] : $defaultValue;
    }
}
