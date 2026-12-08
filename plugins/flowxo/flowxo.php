<?php
/*
 * Plugin Name:       FlowXO
 * Plugin URI:        https://flowxo.com/
 * Description:       Embed your bots on your wordpress site.
 * Version:           2.0.0
 * Requires at least: 5.2
 * Requires PHP:      7.2
 * Author:            Nathan Stults
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       flowxo
 */

 // Ensure this file is being called by WordPress
if (!defined('ABSPATH')) {
    exit;
}

// Register a settings menu item in the WordPress admin dashboard
function flowxo_menu() {
    add_options_page(
        'Flowxo Chat Widget Settings',    // Page title
        'Flowxo Chat Widget',             // Menu title
        'manage_options',              // Capability
        'flowxo-chat-widget',             // Menu slug
        'flowxo_settings_page'// Function to display settings page
    );
}
add_action('admin_menu', 'flowxo_menu');

// Sanitizing the embed code
function flowxo_sanitize_function($input) {
    // Sanitize input
    return sanitize_text_field($input);
}

// Register the settings option
function flowxo_settings_init() {
    $args = array(
        'type' => 'string', 
        'sanitize_callback' => 'flowxo_sanitize_function',
        'default' => '',
        );
    register_setting('flowxo_settings', 'flowxo_embed_code', $args);
}
add_action('admin_init', 'flowxo_settings_init');

// Create the settings page content
function flowxo_settings_page() {
    ?>
    <div class="wrap">
        <h1>API Chat Widget Settings</h1>
        <form method="post" action="options.php">
            <?php
            settings_fields('flowxo_settings');
            do_settings_sections('flowxo_settings');
            ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row">Embed Code</th>
                    <td><input type="text" name="flowxo_embed_code" value="<?php echo esc_attr(get_option('flowxo_embed_code')); ?>" /></td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

// Enqueue the FlowXO script and add inline embed code
function flowxo_enqueue_scripts() {
    // Register the Flow XO widget script
    wp_register_script(
        'flowxo_embed_script',                 // Handle name
        "https://cb.flowxo.com/chatbot.js",  // Script URL
        array(),                               // Dependencies
        '1.0.0',                                  // Version
        true                                   // Load in footer
    );

    // Get the saved embed code option
    $embed_code = get_option('flowxo_embed_code');

    // Check if the embed code exists
    if ($embed_code) {
        // Enqueue the script
        wp_enqueue_script('flowxo_embed_script');
        
        // Add inline script to initialize the Flow XO widget
        wp_add_inline_script(
            'flowxo_embed_script',
            "var flowxoEmbed = document.createElement('script');
            flowxoEmbed.src = 'https://cb.flowxo.com/chatbot.js';
            flowxoEmbed.setAttribute('data-apikey', '" . esc_js($embed_code) . "');
            flowxoEmbed.async = true;
            flowxoEmbed.defer = true;
            document.body.appendChild(flowxoEmbed);"
        );
    }
}
add_action('wp_enqueue_scripts', 'flowxo_enqueue_scripts');