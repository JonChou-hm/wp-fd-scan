<?php

class LSD_Connect extends LSD_Base
{
    public const BASENAME = 'listdom-connect/listdom-connect.php';

    public function init()
    {
        // Load Core's implementation before a legacy plugin or theme autoloader.
        foreach (['Base', 'Addon', 'Block', 'PTypes\\Inquiry', 'Menus', 'Shortcodes', 'Dashboard', 'Compatibility', 'I18n', 'Boot'] as $class) class_exists('LSDPACCON\\' . $class);

        if (class_exists(\LSDPACCON\Boot::class)) (new \LSDPACCON\Boot())->init();
    }
}
