<?php
namespace LSDPACCON;

class I18n
{
    public function init()
    {
        add_action('plugins_loaded', [$this, 'load_languages']);
    }

    public function load_languages()
    {
        // Preserve existing Connect catalogs and custom translations unchanged.
        $locale = apply_filters('plugin_locale', get_locale(), 'listdom-connect');
        $filename = 'listdom-connect-' . $locale . '.mo';
        $paths = [
            WP_LANG_DIR . '/' . $filename,
            WP_LANG_DIR . '/plugins/' . $filename,
            LSD_ABSPATH . '/i18n/languages/' . $filename,
            WP_PLUGIN_DIR . '/listdom-connect/i18n/languages/' . $filename,
        ];

        foreach ($paths as $path)
        {
            if (is_file($path) && load_textdomain('listdom-connect', $path)) return;
        }

        load_plugin_textdomain('listdom-connect', false, dirname(LSD_BASENAME) . '/i18n/languages/');
    }
}
