<?php
/*
Plugin Name: Sprout for WooCommerce
Plugin URI: https://plugins.svn.wordpress.org/sprout-for-woocommerce/
Description: A plugin to enable a chat bubble for customer support in WooCommerce stores.
Version: 1.0.3
Author: hellosprout.ai
Author URI: https://hellosprout.ai/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Copyright: (C) Copyright 2010-$today.year hSenid Mobile Solutions (Pvt) Limited.All Rights Reserved.
Text Domain: sprout-for-woocommerce
Requires Plugins:  woocommerce
*/

if (!defined('ABSPATH')) {
    exit;
}

class Sprout_Bubble
{
    public function __construct()
    {
        // Initialize admin menu and scripts
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('wp_head', array($this, 'head_script'));
        add_action('wp_footer', array($this, 'body_script'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_styles'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }

    public function enqueue_admin_styles()
    {
        // Check if we are on the Sprout WooCommerce admin page
        $current_screen = get_current_screen();
        if ($current_screen && $current_screen->id === 'woocommerce_page_sprout_bubble') {
            $handle = 'sprout-chat-bubble-style';
            $src = plugin_dir_url(__FILE__) . 'assets/style.css';

            // Check if file exists before enqueueing
            if (file_exists(plugin_dir_path(__FILE__) . 'assets/style.css')) {
                wp_enqueue_style($handle, $src, array(), '1.0.1', 'all');
            }
        }
    }


    // Enqueue admin scripts
    public function enqueue_admin_scripts()
    {
        wp_enqueue_script('jquery');

        $inline_script = '
        jQuery(document).ready(function($) {
            $("#reset-button").on("click", function() {
                $("#enterprise_id").val("");
            });

            $("#paste-button").on("click", async function() {
                try {
                    const text = await navigator.clipboard.readText();
                    $("#enterprise_id").val(text);
                } catch (err) {
                    alert("Failed to read clipboard contents");
                }
            });
        });
        ';

        wp_add_inline_script('jquery', $inline_script);
    }

    // Admin menu function
    public function add_admin_menu()
    {
        if (in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
            add_submenu_page(
                'woocommerce',
                'Sprout WooCommerce',
                'Sprout',
                'manage_options',
                'sprout_bubble',
                array($this, 'admin_page')
            );
        }
    }

    // Admin page content
    public function admin_page()
    {
        $is_active = get_option('sprout_bubble_active', 'no');
        $enterprise_id = get_option('sprout_bubble_enterprise_id', '');

        if (isset($_POST['sprout_bubble_activate']) && check_admin_referer('sprout_bubble_action', 'sprout_bubble_nonce')) {
            $enterprise_id = isset($_POST['enterprise_id']) ? sanitize_text_field(wp_unslash($_POST['enterprise_id'])) : '';
            update_option('sprout_bubble_enterprise_id', $enterprise_id);
            update_option('sprout_bubble_active', 'yes');
            $this->check_page_reload();
        } elseif (isset($_POST['sprout_bubble_deactivate']) && check_admin_referer('sprout_bubble_action', 'sprout_bubble_nonce')) {
            update_option('sprout_bubble_active', 'no');
            $this->check_page_reload();
        }

        ?>
        <div class="wrap">
            <h1>
                <img src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/SproutFullLogo.svg'); ?>"
                     alt="Sprout Logo"/>
            </h1>
            <hr>
            <form method="post">
                <?php wp_nonce_field('sprout_bubble_action', 'sprout_bubble_nonce'); ?>
                <?php if ($is_active === 'yes') : ?>
                    <p>
                        <label for="enterprise_id">Enter Enterprise ID: </label>
                        <input type="text" id="enterprise_id" name="enterprise_id"
                               value="<?php echo esc_attr($enterprise_id); ?>" readonly/>
                    </p>
                    <p>Chat bubble is currently: <strong class="active">active</strong></p>
                    <button type="submit" name="sprout_bubble_deactivate" class="button button-primary">Deactivate
                    </button>
                <?php else : ?>
                    <p>
                        <label for="enterprise_id">Enter Enterprise ID: </label>
                        <input type="text" id="enterprise_id" name="enterprise_id"
                               value="<?php echo esc_attr($enterprise_id); ?>" required/>
                        <button type="button" class="button" id="reset-button">Reset</button>
                        <button type="button" class="button" id="paste-button">Paste</button>
                    </p>
                    <p>Chat bubble is currently: <strong class="inactive">inactive</strong></p>
                    <button type="submit" name="sprout_bubble_activate" class="button button-primary">Activate</button>
                <?php endif; ?>
            </form>
            <p>
                To find your Enterprise ID, follow these steps:
            <ol>
                <li>Log in to your Sprout account.</li>
                <li>Go to <strong>Test & Integration</strong> and select <strong>WooCommerce</strong>.</li>
                <li>Copy the Enterprise ID displayed on that page.</li>
                <li>Paste the copied Enterprise ID in the field provided here.</li>
            </ol>
            </p>
        </div>
        <?php
    }

    // Reload the page to reflect changes
    public function check_page_reload()
    {
        if (!headers_sent() && isset($_SERVER['REQUEST_URI'])) {
            $current_url = esc_url_raw(wp_unslash($_SERVER['REQUEST_URI']));
            wp_redirect(add_query_arg('sprout_bubble_reloaded', 'true', $current_url));
            exit;
        }
    }

    // Enqueue frontend script for head section
    public function head_script()
    {
        if (get_option('sprout_bubble_active', 'no') === 'yes') {
            wp_enqueue_script('sprout-chat-bubble', 'https://app.hellosprout.ai/chat/assets/chat-bubble.js', array(), '1.0.2', false);
        }
    }

    // Enqueue frontend script for body section
    public function body_script()
    {
        if (get_option('sprout_bubble_active', 'no') === 'yes') {
            $enterprise_id = get_option('sprout_bubble_enterprise_id', '');

            if (!empty($enterprise_id)) {
                wp_enqueue_script('sprout-webchat', 'https://app.hellosprout.ai/chat', array(), '1.0.2', true);
                $inline_script = '
                    window.sproutWebChat.init({
                        "hostUrl": "https://app.hellosprout.ai/chat",
                        "chatId": "' . esc_js($enterprise_id) . '"
                    });
                ';
                wp_add_inline_script('sprout-webchat', $inline_script);
            } else {
                wp_add_inline_script('sprout-webchat', 'console.error("Enterprise ID is not set.");');
            }
        }
    }

    // Deactivate plugin and remove frontend chat bubble
    public function deactivate_plugin()
    {
        delete_option('sprout_bubble_active');
        delete_option('sprout_bubble_enterprise_id');

        remove_action('wp_head', array($this, 'head_script'));
        remove_action('wp_footer', array($this, 'body_script'));
    }
}

new Sprout_Bubble();

