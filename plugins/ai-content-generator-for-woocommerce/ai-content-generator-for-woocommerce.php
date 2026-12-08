<?php
/**
 * Plugin Name: AI Content Generator for WooCommerce
 * Description: Generate AI-powered product images, descriptions, brands, tags and gallery images for your WooCommerce products using OpenAI (ChatGPT), Google Gemini, or Anthropic APIs.
 * Plugin URI: https://wordpress.org/plugins/ai-content-generator-for-woocommerce/
 * Version: 1.1.8
 * Author: WebToffee
 * Author URI: https://www.webtoffee.com
 * License: GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: ai-content-generator-for-woocommerce
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WTOFE_AI_VERSION',       '1.1.8' );
define( 'WTOFE_AI_PLUGIN_DIR',    plugin_dir_path( __FILE__ ) );
define( 'WTOFE_AI_PLUGIN_URL',    plugin_dir_url( __FILE__ ) );
define( 'WTOFE_AI_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Load Composer dependencies (MCP adapter, etc.).
if ( file_exists( WTOFE_AI_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
    require_once WTOFE_AI_PLUGIN_DIR . 'vendor/autoload.php';
}

// ── Activation / Deactivation hooks ──────────────────────────────────────────
require_once WTOFE_AI_PLUGIN_DIR . 'includes/class-ai-content-generator-for-woocommerce-activator.php';
require_once WTOFE_AI_PLUGIN_DIR . 'includes/class-ai-content-generator-for-woocommerce-deactivator.php';

register_activation_hook( __FILE__, array( 'AI_Content_Generator_For_WooCommerce_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AI_Content_Generator_For_WooCommerce_Deactivator', 'deactivate' ) );

// ── Admin notices ─────────────────────────────────────────────────────────────
// Show the MCP Adapter notice only when WP 6.9 Abilities API is present but the
// MCP Adapter plugin is not active, and only until the current admin user dismisses it.
add_action( 'plugins_loaded', static function () {
    // Ensure is_plugin_active() is available before checking.
    if ( ! function_exists( 'is_plugin_active' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    if ( class_exists( 'WP_Ability' )
        && ! class_exists( 'WP\\MCP\\Core\\McpAdapter' )
        && ! is_plugin_active( 'mcp-adapter/mcp-adapter.php' )
    ) {
        // Load the core scripts that open the plugin details modal used by the notice's install link.
        add_action( 'admin_enqueue_scripts', static function () {
            if ( ! current_user_can( 'install_plugins' )
                || get_user_meta( get_current_user_id(), '_wtofe_ai_mcp_notice_dismissed', true )
            ) {
                return;
            }
            add_thickbox();
            wp_enqueue_script( 'plugin-install' );
        } );

        add_action( 'admin_notices', static function () {
            if ( get_user_meta( get_current_user_id(), '_wtofe_ai_mcp_notice_dismissed', true ) ) {
                return;
            }

            // Link to the MCP Adapter details in the admin's Add Plugins modal, where it can be installed and activated.
            $plugin_link = esc_html__( 'MCP Adapter', 'ai-content-generator-for-woocommerce' );
            if ( current_user_can( 'install_plugins' ) ) {
                $plugin_link = sprintf(
                    '<a href="%1$s" class="thickbox open-plugin-details-modal" data-title="%2$s">%3$s</a>',
                    esc_url( network_admin_url( 'plugin-install.php?tab=plugin-information&plugin=mcp-adapter&TB_iframe=true&width=600&height=550' ) ),
                    esc_attr__( 'MCP Adapter', 'ai-content-generator-for-woocommerce' ),
                    $plugin_link
                );
            }
            ?>
            <div class="notice notice-info is-dismissible" id="wtofe-mcp-adapter-notice">
                <p><?php
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: MCP Adapter plugin name, linked to its details in the Add Plugins screen. */
                            __( 'AI Content Generator: To enable AI agent access via Claude Desktop, Cursor, and Claude Code, install and activate the %s plugin.', 'ai-content-generator-for-woocommerce' ),
                            $plugin_link
                        ),
                        array(
                            'a' => array(
                                'href'       => array(),
                                'class'      => array(),
                                'data-title' => array(),
                            ),
                        )
                    );
                ?></p>
            </div>
            <script>
                (function () {
                    var n = document.getElementById( 'wtofe-mcp-adapter-notice' );
                    if ( ! n ) { return; }
                    n.addEventListener( 'click', function ( e ) {
                        if ( ! e.target.classList.contains( 'notice-dismiss' ) ) { return; }
                        var fd = new FormData();
                        fd.append( 'action', 'wtofe_dismiss_mcp_notice' );
                        fd.append( '_wpnonce', '<?php echo esc_js( wp_create_nonce( 'wtofe_dismiss_mcp_notice' ) ); ?>' );
                        fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd } );
                    } );
                }());
            </script>
            <?php
        } );

        // Persist the per-user dismissal flag via AJAX.
        add_action( 'wp_ajax_wtofe_dismiss_mcp_notice', static function () {
            check_ajax_referer( 'wtofe_dismiss_mcp_notice' );
            update_user_meta( get_current_user_id(), '_wtofe_ai_mcp_notice_dismissed', '1' );
            wp_die( '', '', array( 'response' => 204 ) );
        } );
    }
} );

// Backwards compatibility: auto-enable the API key toggle for existing installs.
add_action( 'admin_init', function() {
    if ( '' !== trim( (string) get_option( 'wtofe_chatgpt_api_key', '' ) )
        && false === get_option( 'wtofe_use_custom_api_key' ) ) {
        update_option( 'wtofe_use_custom_api_key', true );
    }
} );

// Backwards compatibility: raise product names from the old 300-token default,
// which reasoning models use up before writing any names. Runs once, so a
// limit of 300 chosen later is left alone.
add_action( 'admin_init', function() {
    if ( get_option( 'wtofe_ai_title_tokens_raised' ) ) {
        return;
    }
    if ( 300 === absint( get_option( 'wtofe_ai_max_tokens_title', 0 ) ) ) {
        update_option( 'wtofe_ai_max_tokens_title', 2000 );
    }
    update_option( 'wtofe_ai_title_tokens_raised', 1 );
} );

// ── Core loader ───────────────────────────────────────────────────────────────
require_once WTOFE_AI_PLUGIN_DIR . 'includes/class-ai-content-generator-for-woocommerce-loader.php';
require_once WTOFE_AI_PLUGIN_DIR . 'includes/class-ai-content-generator-for-woocommerce.php';

// ── Module files loaded at request time ──────────────────────────────────────
require_once WTOFE_AI_PLUGIN_DIR . 'admin/modules/uninstall-feedback.php';
require_once WTOFE_AI_PLUGIN_DIR . 'admin/modules/request-feature/class-request-feature.php';

// ── Boot ─────────────────────────────────────────────────────────────────────
function wtofe_run_ai_content_generator() {
    $plugin = new AI_Content_Generator_For_WooCommerce();
    $plugin->run();
}

wtofe_run_ai_content_generator();