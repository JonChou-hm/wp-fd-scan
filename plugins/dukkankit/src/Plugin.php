<?php

/**
 * Plugin composition root.
 *
 * @package DukkanKit
 */
namespace DukkanKit;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use DukkanKit\Admin\SettingsPage;
use DukkanKit\Admin\DataCleanupSettings;
use DukkanKit\Checkout\CityDistrictFields;
use DukkanKit\Checkout\InvoiceIdentityFields;
use DukkanKit\Tax\KdvSettings;
final class Plugin {
    public static function boot() : void {
        add_action( 'before_woocommerce_init', array(self::class, 'declare_compatibility') );
        add_filter(
            'lang_dir_for_domain',
            array(self::class, 'translation_directory'),
            10,
            3
        );
        ( new SettingsPage() )->register();
        ( new \DukkanKit\Admin\SupportDiagnostics() )->register();
        ( new InvoiceIdentityFields() )->register();
        ( new CityDistrictFields() )->register();
        ( new KdvSettings() )->register();
        ( new DataCleanupSettings() )->register();
        ( new \DukkanKit\Checkout\CustomFieldPrivacy() )->register();
    }

    public static function declare_compatibility() : void {
        if ( class_exists( FeaturesUtil::class ) ) {
            FeaturesUtil::declare_compatibility( 'custom_order_tables', DUKKANKIT_PLUGIN_FILE, true );
            FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', DUKKANKIT_PLUGIN_FILE, true );
        }
    }

    public static function translation_directory( string|false $path, string $domain, string $locale ) : string|false {
        // Keep WordPress language packs and other plugins' catalog paths authoritative.
        if ( false !== $path || 'dukkankit' !== $domain || 'tr_TR' !== $locale ) {
            return $path;
        }
        // Network activation may lack header-based discovery of the bundled catalog.
        return dirname( __DIR__ ) . '/languages/';
    }

}
