<?php
namespace LSDPACCON;

class Compatibility
{
    public const BASENAME = 'listdom-connect/listdom-connect.php';

    public function init()
    {
        add_action('plugins_loaded', [$this, 'loaded'], 20);
        add_action('admin_init', [$this, 'retire']);
        add_filter('lsd_products', [$this, 'licenses'], PHP_INT_MAX);
        add_filter('lsd_addons_catalog', [$this, 'catalog'], PHP_INT_MAX);
        add_filter('site_transient_update_plugins', [$this, 'updates'], PHP_INT_MAX);
    }

    public function loaded()
    {
        // Keep the extension event when the standalone wrapper is absent.
        if (!did_action('lsdaddcon_loaded')) do_action('lsdaddcon_loaded');
    }

    public function retire()
    {
        // Silent deactivation leaves all inquiry records and settings in place.
        if (!current_user_can('activate_plugins')) return;
        if (!is_plugin_active(self::BASENAME)) return;
        if (is_plugin_active_for_network(self::BASENAME) && !current_user_can('manage_network_plugins')) return;

        deactivate_plugins(self::BASENAME, true, is_plugin_active_for_network(self::BASENAME));
    }

    public function licenses(array $products): array
    {
        // Older installed wrappers may still register their paid product.
        unset($products['lsdaddcon']);
        return $products;
    }

    public function catalog(array $addons): array
    {
        // Apply to cached catalogs as well as fresh responses from Webilia.
        return array_values(array_filter($addons, static function ($addon)
        {
            return ($addon->basename ?? '') !== self::BASENAME;
        }));
    }

    public function updates($updates)
    {
        if (is_object($updates))
        {
            unset($updates->response[self::BASENAME], $updates->no_update[self::BASENAME]);
        }

        return $updates;
    }
}
