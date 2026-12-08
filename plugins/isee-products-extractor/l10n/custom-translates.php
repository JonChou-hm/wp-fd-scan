<?php defined('ABSPATH') or die('No script kiddies please!');


// Translate Custom Texts
add_filter('gettext', 'wpei_custom_translate');
add_filter('ngettext', 'wpei_custom_translate');
if (!function_exists('wpei_custom_translate')) {
    function wpei_custom_translate($translated)
    {
        $translated = str_ireplace('not_checked', 'بررسی نشده', $translated);
        $translated = str_ireplace('approved', 'تایید شده', $translated);
        $translated = str_ireplace('rejected', 'رد شده', $translated);

        return $translated;
    }
}
