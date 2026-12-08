<?php

/**
 * Admin area bootstrap.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

use Nestero\Fakturownia\Admin\Assets\Assets;
use Nestero\Fakturownia\Admin\Menu;
use Nestero\Fakturownia\Admin\OrderListColumn;
use Nestero\Fakturownia\Admin\OrderMetabox;
use Nestero\Fakturownia\Admin\AdminNotices;
use Nestero\Fakturownia\Integrations\WooCommerce\ProductMetaFields;

/**
 * Registers admin-specific hooks and screens.
 */
final class Admin
{
    /**
     * Register admin hooks.
     */
    public function register(): void
    {
        ( new Menu() )->register();
        ( new Assets() )->register();

        // Standardowe linki przy wtyczce na liście wtyczek (Ustawienia + Pro).
        add_filter(
            'plugin_action_links_' . plugin_basename( NESTERO_FAKT_PLUGIN_FILE ),
            array( Upsell::class, 'pluginActionLinks' )
        );

        ( new OrderMetabox() )->register();
        ( new OrderListColumn() )->register();
        ( new AdminNotices() )->register();
        ( new ProductMetaFields() )->register();
    }
}
