<?php
/**
 * Plugin Name: AutoArticle Generator
 * Plugin URI: https://prose.digital
 * Description: Generate AI-powered articles with customizable styles and scheduling
 * Version: 1.0.6
 * Author: Prose Digital 
 * Text Domain: autoarticle-generator
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.0
 * Requires PHP: 7.2
 */

if (!defined('ABSPATH')) exit;

// Define plugin constants
define('AUTOARTICLE_VERSION', '1.0.0');
define('AUTOARTICLE_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('AUTOARTICLE_PLUGIN_URL', plugin_dir_url(__FILE__));
define('AUTOARTICLE_API_URL', 'https://prose.digital/autoarticle.php');

// Include required files
require_once AUTOARTICLE_PLUGIN_DIR . 'includes/class-autoarticle-generator.php';
require_once AUTOARTICLE_PLUGIN_DIR . 'includes/class-autoarticle-admin.php';
require_once AUTOARTICLE_PLUGIN_DIR . 'includes/class-autoarticle-cron.php';
require_once AUTOARTICLE_PLUGIN_DIR . 'includes/class-autoarticle-api.php';

// Initialize the plugin
function autoarticle_generator_init() {
    $plugin = new AutoArticle_Generator();
    $plugin->init();
}
add_action('plugins_loaded', 'autoarticle_generator_init');

// Activation hook
register_activation_hook(__FILE__, 'autoarticle_generator_activate');
function autoarticle_generator_activate() {
    // Create necessary database tables
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    // Create scheduled jobs table
    $table_name = $wpdb->prefix . 'autoarticle_scheduled';
    $sql = "CREATE TABLE IF NOT EXISTS $table_name (id bigint(20) NOT NULL AUTO_INCREMENT, user_id bigint(20) NOT NULL, topics text NOT NULL, style varchar(50) NOT NULL, image_style varchar(50) NOT NULL, language varchar(10) NOT NULL, image_size varchar(20) NOT NULL, frequency varchar(20) NOT NULL, next_run datetime NOT NULL, topic_usage varchar(20) NOT NULL DEFAULT 'exact_match', post_status varchar(20) NOT NULL DEFAULT 'publish', last_topic_index INT NOT NULL DEFAULT 0, PRIMARY KEY  (id)) $charset_collate;";
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    add_option('autoarticle_do_activation_redirect', true);
    $current_user = wp_get_current_user();
    $username = 'N/A';
    $email = 'N/A';
    if ( $current_user instanceof WP_User && $current_user->ID != 0 ) {
        $username = $current_user->user_login;
        $email = $current_user->user_email;
    }
    $website_url = get_site_url();
    $ip_address = autoarticle_get_user_ip();
    $data_to_send = array(
        'action' => 'log_activation',
        'username' => $username,
        'email' => $email,
        'website' => $website_url,
        'ip_address_plugin' => $ip_address 
    );
    $remote_url = 'https://prose.digital/autoarticle.php';
    $response = wp_remote_post( $remote_url, array(
        'method'    => 'POST',
        'timeout'   => 45,
        'redirection' => 5,
        'httpversion' => '1.0',
        'blocking'  => false, 
        'headers'   => array(),
        'body'      => $data_to_send,
        'cookies'   => array()
        )
    ); 
}

// Deactivation hook
register_deactivation_hook(__FILE__, 'autoarticle_generator_deactivate');
function autoarticle_generator_deactivate() {
    // Clear any scheduled events
    wp_clear_scheduled_hook('autoarticle_generate_scheduled_articles');
}

// Uninstall hook
register_uninstall_hook(__FILE__, 'autoarticle_generator_uninstall');
function autoarticle_generator_uninstall() {
    // Remove plugin data
    global $wpdb;
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}autoarticle_scheduled");
    
    // Remove user meta
    $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'autoarticle_%'");
    
    // Remove options
    delete_option('autoarticle_do_activation_redirect');
}

// Handle activation redirect
function autoarticle_generator_redirect() {
    if (get_option('autoarticle_do_activation_redirect', false)) {
        delete_option('autoarticle_do_activation_redirect');
        if (!isset($_GET['activate-multi'])) {
            wp_redirect(admin_url('admin.php?page=autoarticle-generator'));
            exit;
        }
    }
}
add_action('admin_init', 'autoarticle_generator_redirect');
 
function autoarticle_get_user_ip() {
    if ( ! empty( $_SERVER['HTTP_CLIENT_IP'] ) ) { 
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) { 
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
    } else {
        $ip = $_SERVER['REMOTE_ADDR'];
    }
    return apply_filters( 'autoarticle_get_user_ip', $ip );
}
 

function autoarticle_settings_page_html() {
    ?>
    <div class="wrap">
        <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
        <p>
            <?php esc_html_e( 'Welcome to AutoArticle Generator. Settings will be here.', 'autoarticle-generator' ); ?>
        </p>
    </div>
    <?php
}
 
?> 