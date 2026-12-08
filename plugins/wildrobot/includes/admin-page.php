<?php

/**
 * Admin page functionality.
 *
 * @link       https://wildrobot.no
 * @since      1.1.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Handles the Wildrobot admin page under WooCommerce menu.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Admin_Page
{
    /**
     * Add Wildrobot submenu under WooCommerce.
     */
    public function add_menu()
    {
        add_submenu_page(
            "woocommerce",
            __("Wildrobot", "wildrobot"),
            __("Wildrobot", "wildrobot"),
            "manage_woocommerce",
            "wildrobot",
            [$this, "render"],
        );
    }

    /**
     * Render the admin page container.
     */
    public function render()
    {
        $props = [
            "apiUrl" => rest_url("wildrobot/v1"),
            "nonce" => wp_create_nonce("wp_rest"),
            "settings" => wildrobot_get_settings_for_frontend(),
            "currency" => Wildrobot_Price_Format::settings_for_frontend(),
        ];

        echo '<div class="wrap">';
        echo '<div id="wildrobot-admin-page" data-props="' .
            esc_attr(wp_json_encode($props)) .
            '"></div>';
        echo "</div>";
    }

    /**
     * Enqueue admin page assets.
     *
     * @param string $hook The current admin page hook.
     */
    public function enqueue_assets($hook)
    {
        if ($hook !== "woocommerce_page_wildrobot") {
            return;
        }

        Wildrobot_Svelte_Assets::enqueue_bundle("admin/admin-page");
    }
}
