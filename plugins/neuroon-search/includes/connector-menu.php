<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function neuroon_connector_present(): bool
{
    return class_exists('\Neuroon\Connector\Connector');
}

function neuroon_connector_has_connect_block(): bool
{
    return neuroon_connector_present() && neuroon_connector_admin_offers_connect_block('\Neuroon\Connector\Admin\Admin');
}

function neuroon_connector_admin_offers_connect_block(string $admin_class): bool
{
    return method_exists($admin_class, 'render_connect_block');
}

function neuroon_register_search_menu(bool $connector_present, $render): void
{
    if ($connector_present) {
        \Neuroon\Connector\Admin\Menu::ensure_parent();
        add_submenu_page(
            \Neuroon\Connector\Admin\Menu::PARENT,
            __('Search', 'neuroon-search'),
            __('Search', 'neuroon-search'),
            'manage_options',
            \Neuroon\Connector\Admin\Menu::SEARCH,
            $render
        );
        return;
    }

    add_menu_page(
        __('Neuroon', 'neuroon-search'),
        __('Neuroon', 'neuroon-search'),
        'manage_options',
        'neuroon-search',
        $render,
        'dashicons-search',
        30
    );
}

function neuroon_panel_url(string $path, string $api_base): string
{
    if (class_exists('\Neuroon\Connector\Connection\Panel')) {
        return \Neuroon\Connector\Connection\Panel::url_for_api($api_base, $path);
    }

    return 'https://neuroon.ai/' . ltrim($path, '/');
}

function neuroon_api_origin(string $api_base): string
{
    if (class_exists('\Neuroon\Connector\Connection\Panel')) {
        return \Neuroon\Connector\Connection\Panel::api_origin($api_base);
    }

    return 'https://api.neuroon.ai';
}
