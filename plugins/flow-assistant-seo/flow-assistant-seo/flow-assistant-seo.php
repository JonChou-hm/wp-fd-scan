<?php

/**
 * Plugin Name:       Flow Assistant SEO
 * Plugin URI:        https://aiflowia.com/flow-assistant-seo/
 * Description:       Write SEO articles with your own AI key (Claude, OpenAI, Gemini): SEO title, meta description, Elementor layout. Your key stays in your browser.
 * Version:           1.3.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Emmanuel Preizal
 * Author URI:        https://aiflowia.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       flow-assistant-seo
 * Domain Path:       /languages
 *
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// The free and the Pro version are both installed: only one of them runs, Freemius handles the other one.
if ( function_exists( 'flow_assistant_seo_fs' ) ) {
    flow_assistant_seo_fs()->set_basename( false, __FILE__ );
    return;
}
define( 'FLOW_ASSISTANT_SEO_VERSION', '1.3.2' );
define( 'FLOW_ASSISTANT_SEO_FILE', __FILE__ );
define( 'FLOW_ASSISTANT_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'FLOW_ASSISTANT_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'FLOW_ASSISTANT_SEO_SUPPORT_URL', 'https://aiflowia.com/flow-assistant-seo/' );
define( 'FLOW_ASSISTANT_SEO_SUPPORT_EMAIL', 'help@aiflowia.com' );
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
    add_action( 'admin_notices', function () {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__( 'Flow Assistant SEO requires PHP 7.4 or higher.', 'flow-assistant-seo' );
        echo '</p></div>';
    } );
    return;
}
if ( !function_exists( 'flow_assistant_seo_fs' ) ) {
    /**
     * Freemius: licences, payments and updates of the Pro version.
     * Anonymous mode: nothing is sent to Freemius unless the user connects
     * their site (Account page) or activates a Pro licence.
     */
    function flow_assistant_seo_fs() {
        global $flow_assistant_seo_fs;
        if ( !isset( $flow_assistant_seo_fs ) ) {
            require_once FLOW_ASSISTANT_SEO_DIR . 'vendor/freemius/start.php';
            $flow_assistant_seo_fs = fs_dynamic_init( array(
                'id'               => '40579',
                'slug'             => 'flow-assistant-seo',
                'premium_slug'     => 'flow-assistant-seo-pro',
                'type'             => 'plugin',
                'public_key'       => 'pk_9bbd1334604839af9e88fb6a19ec4',
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'anonymous_mode'   => true,
                'menu'             => array(
                    'slug'    => 'flow-assistant-seo',
                    'account' => true,
                    'contact' => true,
                    'support' => false,
                ),
                'is_live'          => true,
            ) );
        }
        return $flow_assistant_seo_fs;
    }

    flow_assistant_seo_fs();
    do_action( 'flow_assistant_seo_fs_loaded' );
    /**
     * Uninstallation (run by Freemius): the plugin settings are deleted, the values saved with each article stay.
     */
    function flow_assistant_seo_uninstall_cleanup() {
        delete_option( 'flow_assistant_seo_settings' );
        delete_option( 'flow_assistant_seo_welcome' );
    }

    flow_assistant_seo_fs()->add_action( 'after_uninstall', 'flow_assistant_seo_uninstall_cleanup' );
}
require_once FLOW_ASSISTANT_SEO_DIR . 'includes/class-settings.php';
require_once FLOW_ASSISTANT_SEO_DIR . 'includes/class-access.php';
require_once FLOW_ASSISTANT_SEO_DIR . 'includes/class-generator-page.php';
require_once FLOW_ASSISTANT_SEO_DIR . 'includes/class-seo-adapter.php';
require_once FLOW_ASSISTANT_SEO_DIR . 'includes/class-elementor-builder.php';
require_once FLOW_ASSISTANT_SEO_DIR . 'includes/class-article-generator.php';
require_once FLOW_ASSISTANT_SEO_DIR . 'includes/class-rest-endpoints.php';
require_once FLOW_ASSISTANT_SEO_DIR . 'includes/class-meta-box.php';
require_once FLOW_ASSISTANT_SEO_DIR . 'includes/class-theme-title.php';
require_once FLOW_ASSISTANT_SEO_DIR . 'includes/class-privacy.php';
register_activation_hook( __FILE__, array('\\FlowAssistantSEO\\Settings', 'activate') );
// Optional modules: every folder of the plugin that contains a module.php file. The free version has none.
$flow_assistant_seo_modules = glob( FLOW_ASSISTANT_SEO_DIR . '*/module.php' );
if ( $flow_assistant_seo_modules ) {
    foreach ( $flow_assistant_seo_modules as $flow_assistant_seo_module ) {
        require_once $flow_assistant_seo_module;
    }
}
// The translations are shipped inside the plugin (the Pro version is not distributed by WordPress.org, and WordPress 5.8 is still supported).
add_action( 'init', function () {
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
    load_plugin_textdomain( 'flow-assistant-seo', false, dirname( plugin_basename( FLOW_ASSISTANT_SEO_FILE ) ) . '/languages' );
} );
add_action( 'plugins_loaded', function () {
    \FlowAssistantSEO\Settings::init();
    \FlowAssistantSEO\Generator_Page::init();
    \FlowAssistantSEO\Rest_Endpoints::init();
    \FlowAssistantSEO\Meta_Box::init();
    \FlowAssistantSEO\Theme_Title::init();
    \FlowAssistantSEO\Privacy::init();
} );