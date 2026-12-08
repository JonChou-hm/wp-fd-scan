<?php

/**
 * Plugin Name:       FunnelNode
 * Plugin URI:        https://funnelnode.io
 * Description:       Self-hosted visual funnel builder: multi-step lead funnels with branching, stored on your own server.
 * Version:           1.3.0
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Author:            André Wunsch
 * Author URI:        https://andrewunsch.de
 * Text Domain:       funnelnode
 * Domain Path:       /languages
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 *
 * @package FunnelNode
 */
declare (strict_types = 1);
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
define( 'FUNNELNODE_VERSION', '1.3.0' );
define( 'FUNNELNODE_FILE', __FILE__ );
define( 'FUNNELNODE_DIR', plugin_dir_path( __FILE__ ) );
define( 'FUNNELNODE_URL', plugin_dir_url( __FILE__ ) );
define( 'FUNNELNODE_ASSETS_URL', FUNNELNODE_URL . 'assets/dist/' );
define( 'FUNNELNODE_BASENAME', plugin_basename( __FILE__ ) );
$funnelnode_autoload = FUNNELNODE_DIR . 'vendor/autoload.php';
if ( !is_readable( $funnelnode_autoload ) ) {
    add_action( 'admin_notices', static function () : void {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__( 'FunnelNode: Composer dependencies are missing. Run "composer install" in the plugin directory.', 'funnelnode' );
        echo '</p></div>';
    } );
    return;
}
require_once $funnelnode_autoload;
if ( !function_exists( 'funnelnode_fs' ) ) {
    function funnelnode_fs() {
        global $funnelnode_fs;
        if ( !isset( $funnelnode_fs ) ) {
            $funnelnode_fs = fs_dynamic_init( [
                'id'               => '34971',
                'slug'             => 'funnelnode',
                'type'             => 'plugin',
                'public_key'       => 'pk_ba1706c1a308625ac24c4a10b7f11',
                'is_premium'       => false,
                'is_premium_only'  => false,
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'trial'            => [
                    'days'               => 7,
                    'is_require_payment' => false,
                ],
                'menu'             => [
                    'slug'           => 'funnelnode-pro',
                    'parent'         => [
                        'slug' => 'funnelnode',
                    ],
                    'first-path'     => 'admin.php?page=funnelnode',
                    'support'        => false,
                    'account'        => false,
                    'pricing'        => false,
                    'override_exact' => true,
                ],
                'is_live'          => true,
            ] );
        }
        return $funnelnode_fs;
    }

    funnelnode_fs();
    do_action( 'funnelnode_fs_loaded' );
    funnelnode_fs()->add_filter( 'show_trial', '__return_false' );
    funnelnode_fs()->add_filter( 'plugin_icon', static function () {
        return FUNNELNODE_DIR . 'assets/brand/funnelnode-icon.svg';
    } );
    add_action( 'admin_enqueue_scripts', static function () : void {
        if ( !funnelnode_fs()->is_activation_mode() ) {
            return;
        }
        wp_register_style(
            'funnelnode-fs-connect-ci',
            false,
            [],
            FUNNELNODE_VERSION
        );
        wp_enqueue_style( 'funnelnode-fs-connect-ci' );
        wp_add_inline_style( 'funnelnode-fs-connect-ci', '' . '.funnels_page_funnelnode-pro #wpbody {height: 100vh;display: flex;align-items: center;}' . '#fs_connect{border-radius:14px;border:1px solid #e5e7eb;' . 'box-shadow:0 10px 34px rgba(17,24,39,.10);}' . '#fs_connect .fs-box-container{background:#f4f4fb;border-radius:0;}' . '#fs_connect .fs-actions .button.button-primary{background:#5b5bd6;' . 'border-color:#4a4ac6;border-radius:10px;text-shadow:none;box-shadow:none;}' . '#fs_connect .fs-actions .button.button-primary:hover,' . '#fs_connect .fs-actions .button.button-primary:focus{background:#4a4ac6;' . 'border-color:#4a4ac6;}' . '#fs_connect .fs-actions .button.button-primary:disabled,' . '#fs_connect .fs-actions .button.button-primary[disabled]{background:#c9c9ef !important;' . 'border-color:#c9c9ef !important;color:#fff !important;text-shadow:none;}' . '#fs_connect a,#fs_connect .button-link{color:#5b5bd6;}' . '#fs_connect .fs-license-key-container input:focus{border-color:#5b5bd6;' . 'box-shadow:0 0 0 1px #5b5bd6;}' );
    } );
    funnelnode_fs()->add_action( 'after_uninstall', ['\\FunnelNode\\Uninstaller', 'uninstall'] );
}
if ( !defined( 'FUNNELNODE_HASH_SALT' ) ) {
    $funnelnode_salt = ( defined( 'AUTH_SALT' ) && AUTH_SALT ? AUTH_SALT : (( defined( 'NONCE_SALT' ) && NONCE_SALT ? NONCE_SALT : '' )) );
    if ( '' === $funnelnode_salt ) {
        $funnelnode_salt = (string) get_option( 'funnelnode_hash_salt', '' );
        if ( '' === $funnelnode_salt ) {
            $funnelnode_salt = bin2hex( random_bytes( 32 ) );
            update_option( 'funnelnode_hash_salt', $funnelnode_salt, true );
        }
    }
    define( 'FUNNELNODE_HASH_SALT', $funnelnode_salt );
    unset($funnelnode_salt);
}
$funnelnode_action_scheduler = FUNNELNODE_DIR . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
if ( is_readable( $funnelnode_action_scheduler ) ) {
    require_once $funnelnode_action_scheduler;
}
if ( !\FunnelNode\Requirements::met() ) {
    add_action( 'admin_notices', [\FunnelNode\Requirements::class, 'render_notice'] );
    return;
}
register_activation_hook( __FILE__, [\FunnelNode\Activator::class, 'activate'] );
register_deactivation_hook( __FILE__, [\FunnelNode\Activator::class, 'deactivate'] );
add_action( 'plugins_loaded', static function () : void {
    \FunnelNode\Plugin::instance()->boot();
} );