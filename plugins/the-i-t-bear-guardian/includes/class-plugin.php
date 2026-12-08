<?php

if (!defined('ABSPATH')) {
    exit;
}

class TIB_Org_Plugin
{
    public static function init()
    {
        add_action('template_redirect', array('TIB_Org_Gate', 'handle'), 0);
        TIB_Org_Protect::hooks();
        if (is_admin()) {
            TIB_Org_Admin::hooks();
        }
    }

    public static function activate()
    {
        TIB_Org_Store::activate();
    }

    public static function deactivate()
    {
    }
}
