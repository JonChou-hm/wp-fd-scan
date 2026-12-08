<?php
/**
 * Plugin Name: StaticForm App
 * Plugin URI: https://staticform.app/integrations/wordpress
 * Description: Connect WordPress to StaticForm. Embed forms via Gutenberg block or shortcode using your API key.
 * Version: 1.2.7
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: StaticForm
 * Author URI: https://staticform.app
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: staticform-app
 * Domain Path: /languages
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

define( 'STATICFORM_VERSION', '1.2.7' );
define( 'STATICFORM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'STATICFORM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'STATICFORM_API_URL', 'https://api.staticform.app/api/v1' );

register_activation_hook( __FILE__, function () {
    add_option( 'staticform_version', STATICFORM_VERSION );
    StaticForm_Stats::invalidate();
    flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function () {
    StaticForm_Stats::deactivate();
    flush_rewrite_rules();
} );

require_once STATICFORM_PLUGIN_DIR . 'includes/class-staticform-api-key-auth.php';
require_once STATICFORM_PLUGIN_DIR . 'includes/class-staticform-api.php';
require_once STATICFORM_PLUGIN_DIR . 'includes/class-staticform-forms-storage.php';
require_once STATICFORM_PLUGIN_DIR . 'includes/class-staticform-stats.php';
StaticForm_Stats::register();
require_once STATICFORM_PLUGIN_DIR . 'includes/class-staticform-rest-api.php';
require_once STATICFORM_PLUGIN_DIR . 'public/class-staticform-public.php';

if ( is_admin() ) {
    require_once STATICFORM_PLUGIN_DIR . 'admin/class-staticform-admin.php';
}

if ( function_exists( 'register_block_type' ) ) {
    require_once STATICFORM_PLUGIN_DIR . 'includes/class-staticform-gutenberg.php';
}

add_action( 'init', function () {
    new StaticForm_Public();
    new StaticForm_REST_API();

    if ( is_admin() ) {
        new StaticForm_Admin();
    }

    if ( function_exists( 'register_block_type' ) ) {
        new StaticForm_Gutenberg();
    }
}, 5 );

// Elementor widget: register after Elementor has initialised all its core classes.
add_action( 'elementor/widgets/register', function ( $widgets_manager ) {
    require_once STATICFORM_PLUGIN_DIR . 'includes/class-staticform-elementor.php';
    $widgets_manager->register( new StaticForm_Elementor_Widget() );
} );

// Sync AJAX handler: must be registered independently of Elementor's boot so it
// fires on plain admin-ajax.php requests where Elementor never initialises.
add_action( 'wp_ajax_staticform_sync_form', function () {
    check_ajax_referer( 'staticform_sync', 'nonce' );
    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( 'Unauthorized', 403 );
    }
    $form_id   = sanitize_text_field( wp_unslash( $_POST['form_id'] ?? '' ) );
    $cache_key = StaticForm_API::elementor_fields_cache_key( $form_id );
    delete_transient( $cache_key );
    delete_transient( StaticForm_API::form_cache_key( $form_id ) );

    $fields = [];
    try {
        $api  = new StaticForm_API();
        $form = $api->get_form_cached( $form_id );
        if ( ! is_wp_error( $form ) && ! empty( $form['fields'] ) ) {
            $fields = StaticForm_API::api_fields_to_block_fields( $form['fields'] );
        }
    } catch ( \Exception $e ) {
        $fields = [];
    }

    set_transient( $cache_key, $fields, 5 * MINUTE_IN_SECONDS );
    wp_send_json_success( [ 'fields' => $fields ] );
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
    array_unshift( $links, '<a href="' . admin_url( 'admin.php?page=staticform-settings' ) . '">' . __( 'Settings', 'staticform-app' ) . '</a>' );
    return $links;
} );

function staticform_is_authenticated() {
    $auth = new StaticForm_API_Key_Auth();
    return $auth->is_authenticated();
}
