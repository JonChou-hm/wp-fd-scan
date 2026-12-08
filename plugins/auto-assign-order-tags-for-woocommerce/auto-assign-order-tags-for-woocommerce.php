<?php
/*
 * Plugin Name:       Order Tags or Order Label for WooCommerce
 * Plugin URI:        https://www.piwebsolution.com/
 * Description:       Automatically assign order tags for WooCommerce to streamline order management.
 * Version:           1.0.72
 * Author URI:        https://www.piwebsolution.com/shop
 * Author:            PI Websolution
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       auto-assign-order-tags-for-woocommerce
 * Requires Plugins: woocommerce
 * Domain Path:       /languages
 * WC tested up to:   11.2.2
*/

if ( ! defined( 'WPINC' ) ) {
    die;
}

include_once( ABSPATH . 'wp-admin/includes/plugin.php' );

if(!is_plugin_active( 'woocommerce/woocommerce.php')){
    add_action( 'admin_notices', function () {
        ?>
        <div class="error notice">
            <p><?php esc_html_e( '⚠️ Please Install and Activate WooCommerce plugin, without that this plugin cant work', 'auto-assign-order-tags-for-woocommerce' ); ?></p>
        </div>
        <?php
    } );
    return;
}

if(is_plugin_active( 'auto-assign-order-tags-pro-for-woocommerce/auto-assign-order-tags-pro-for-woocommerce.php')){
    deactivate_plugins(plugin_basename(__FILE__));
    return;
}

if(!function_exists('pisol_aaot_error_log')){
    function pisol_aaot_error_log($message, $context = 'custom') {
        if (class_exists('WC_Logger')) {
            $logger = wc_get_logger();
            $logger->error(is_string($message) ? $message : wp_json_encode($message), array('source' => 'Order tag assignment', 'context' => $context));
        }
    }
}

add_action( 'plugin_action_links_' . plugin_basename( __FILE__ ),  function ( $links ) {
    $links = array_merge( array(
        '<a href="' . esc_url( admin_url( '/admin.php?page=wc-settings&tab=pisol_aaot_order_tag' ) ) . '">' . esc_html__( 'Settings', 'auto-assign-order-tags-for-woocommerce' ) . '</a>',
        '<a style="color:#0a9a3e; font-weight:bold;" target="_blank" href="'.esc_url(admin_url('/edit.php?post_type=pisol_aaot_tags')).'">' . esc_html__( 'Order tags','auto-assign-order-tags-for-woocommerce' ) . '</a>'
    ), $links );
    return $links;
} );

/**
 * Declare compatible with HPOS new order table 
 */
add_action( 'before_woocommerce_init', function() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );


define( 'PISOL_AAOT_VERSION', '1.0.72' );
define( 'PISOL_AAOT_FOLDER_URL', plugin_dir_url( __FILE__ ));
define( 'PISOL_AAOT_FOLDER_PATH', plugin_dir_path( __FILE__ ));
define( 'PISOL_AAOT_FOLDER_NAME',  dirname( plugin_basename( __FILE__ ) ));
define( 'PISOL_AAOT_PLUGIN_NAME',  'auto-assign-order-tags-for-woocommerce');

define( 'PISOL_AAOT_WOOCOMMERCE_PLUGIN_FOLDER', plugin_basename( __DIR__ ) );
define( 'PISOL_AAOT_WOOCOMMERCE_PLUGIN_PATH', plugin_basename( __FILE__ ) );
define( 'PISOL_AAOT_WOOCOMMERCE_PLUGIN_FILE',  __FILE__  );
define( 'PISOL_AAOT_BUY_URL',  'https://www.piwebsolution.com/product/order-tags-or-order-label-for-woocommerce-pro/?utm_campaign=buy-now-from-free-version&utm_source=website&utm_medium=notice'  );

define( 'PISOL_AAOT_PRICE',  '$25'  );

if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
    require __DIR__ . '/vendor/autoload.php';
}

require plugin_dir_path( __FILE__ ) . 'class-main.php';

register_activation_hook( __FILE__, function(){
    add_option('pi_aaot_do_activation_redirect', true);
    PISOL\AAOT\ADMIN\Sample_Tags::default_tag();
});

add_action('admin_init', function (){
    if (get_option('pi_aaot_do_activation_redirect', false)) {
        delete_option('pi_aaot_do_activation_redirect');
        if(!isset($_GET['activate-multi']))
        {
            wp_redirect("edit.php?post_type=pisol_aaot_tags");
        }
    }
});



PISOL_AAOT_Main::get_instance();







