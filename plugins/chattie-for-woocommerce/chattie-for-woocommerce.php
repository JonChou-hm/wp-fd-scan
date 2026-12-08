<?php
/**
 * Plugin Name: Chattie for WooCommerce
 * Description: Propojení AI chatbota Chattie s vaším WooCommerce e-shopem. Umožňuje AI asistentovi odpovídat na dotazy o produktech, objednávkách a přidávat zboží do košíku.
 * Version:     1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * Author:      Chattie
 * Author URI:  https://chattie.cz
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: chattie-for-woocommerce
 *
 * WC requires at least: 8.0
 * WC tested up to:      9.6
 */

defined( 'ABSPATH' ) || exit;

define( 'CHATTIE_WC_VERSION', '1.0.0' );
define( 'CHATTIE_WC_ENV', 'production' ); // production, stage
define( 'CHATTIE_WC_PLUGIN_FILE', __FILE__ );
define( 'CHATTIE_WC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CHATTIE_WC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Kontrola, zda je WooCommerce aktivní.
 */
function chattie_wc_check_woocommerce(): bool {
    return class_exists( 'WooCommerce' );
}

/**
 * Zobrazí admin notice, pokud WooCommerce není aktivní.
 */
function chattie_wc_missing_woocommerce_notice(): void {
    ?>
    <div class="notice notice-error">
        <p>
            <strong>Chattie for WooCommerce</strong> vyžaduje aktivní plugin
            <a href="https://woocommerce.com/" target="_blank">WooCommerce</a>.
            Prosím nainstalujte a aktivujte WooCommerce.
        </p>
    </div>
    <?php
}

/**
 * Inicializace pluginu.
 */
function chattie_wc_init(): void {
    if ( ! chattie_wc_check_woocommerce() ) {
        add_action( 'admin_notices', 'chattie_wc_missing_woocommerce_notice' );
        return;
    }

    require_once CHATTIE_WC_PLUGIN_DIR . 'includes/class-chattie-admin.php';
    require_once CHATTIE_WC_PLUGIN_DIR . 'includes/class-chattie-frontend.php';

    if ( is_admin() ) {
        new Chattie_Admin();
    }

    new Chattie_Frontend();
}
add_action( 'plugins_loaded', 'chattie_wc_init' );

/**
 * Aktivace pluginu – nastaví výchozí hodnoty.
 */
function chattie_wc_activate(): void {
    if ( false === get_option( 'chattie_wc_settings' ) ) {
        update_option( 'chattie_wc_settings', [
            'public_key'        => '',
            'custom_widget_url' => '',
            'custom_api_url'    => '',
        ] );
    }
}
register_activation_hook( __FILE__, 'chattie_wc_activate' );

/**
 * Deaktivace – úklid (volitelný).
 */
function chattie_wc_deactivate(): void {
    // Ponecháme nastavení v DB pro případ opětovné aktivace.
}
register_deactivation_hook( __FILE__, 'chattie_wc_deactivate' );

/**
 * Odkaz na nastavení v seznamu pluginů.
 */
function chattie_wc_plugin_action_links( array $links ): array {
    $settings_link = sprintf(
        '<a href="%s">%s</a>',
        admin_url( 'admin.php?page=chattie-for-woocommerce' ),
        __( 'Nastavení', 'chattie-for-woocommerce' )
    );
    array_unshift( $links, $settings_link );
    return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'chattie_wc_plugin_action_links' );

/**
 * Deklarace kompatibility s HPOS (High-Performance Order Storage).
 */
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
    }
} );
