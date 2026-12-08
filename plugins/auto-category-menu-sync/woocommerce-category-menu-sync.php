<?php
/**
 * Plugin Name: Auto Category Menu Sync
 * Plugin URI: https://Webspreb.com
 * Description: Synchronizes WooCommerce product categories with the selected menu in real-time, maintaining hierarchy.
 * Version: 1.9.10
 * Author: Webspreb
 * Text Domain: Auto-category
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.0
 * Tested up to: 6.7
 * Requires PHP: 7.0
 * Stable tag: 1.9.10
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if ( ! function_exists( 'wc_category_menu_sync_sanitize_absint' ) ) { // Define sanitization function if not exists (just in case)
    function wc_category_menu_sync_sanitize_absint( $input ) {
        return absint( $input );
    }
}

class WooCommerceCategoryMenuSync {

    private $menu_id_option = 'wc_category_menu_sync_menu_id';
    private $uncategorized_term_id_option = 'wc_category_menu_sync_uncategorized_term_id';

    public function __construct() {
        add_action('admin_menu', [$this, 'create_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('create_product_cat', [$this, 'sync_menu']);
        add_action('edit_product_cat', [$this, 'sync_menu']);
        add_action('delete_product_cat', [$this, 'delete_category_menu_item']);
        add_action('admin_notices', [$this, 'admin_notices']);
        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);
    }

    public function activate() {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', function(){
                echo '<div class="error"><p>Auto Category Menu Sync requires WooCommerce to be installed and activated.</p></div>';
            });
            return;
        }

        $menus = wp_get_nav_menus();
        $primary_menu = array_filter($menus, function ($menu) {
            return $menu->theme_location === 'primary';
        });
        $primary_menu = reset($primary_menu);
        if (!$primary_menu && !empty($menus)) {
            // If no primary menu is found, use the first menu if menus exist
            $primary_menu = reset($menus);
        }

        $menu_id = $primary_menu->term_id ?? 0;
        if ($menu_id) {
            update_option($this->menu_id_option, $menu_id);
            $this->sync_menu(0);
        }
    }

    public function deactivate() {
        $menu_id = get_option($this->menu_id_option);
        if ($menu_id) {
            $this->delete_plugin_menu_items($menu_id);
        }
        delete_option($this->menu_id_option);
        // Optional: Uncomment the line below if you want to delete the entire menu on deactivation (USE WITH CAUTION)
        // wp_delete_nav_menu($menu_id);
    }

    private function delete_plugin_menu_items($menu_id) {
        $menu_items = wp_get_nav_menu_items($menu_id);
        foreach ($menu_items as $item) {
            if (get_post_meta($item->ID, '_wc_category_menu_sync_managed', true)) {
                wp_delete_post($item->ID, true);
            }
        }
    }

    public function create_settings_page() {
        add_submenu_page(
            'woocommerce', // Parent slug is now 'woocommerce'
            'Category Menu Sync', // Page title
            'Category Menu Sync', // Menu title
            'manage_woocommerce', // Capability - use 'manage_woocommerce' for WooCommerce settings
            'wc-category-menu-sync', // Menu slug
            [$this, 'settings_page_html'] // Callback function
        );
    }

    public function register_settings() {
        register_setting(
            'wc-category-menu-sync-settings',
            $this->menu_id_option,
            array(
                'sanitize_callback' => 'wc_category_menu_sync_sanitize_absint', // Function name as string - UPDATED
            )
        );

        register_setting(
            'wc-category-menu-sync-settings',
            $this->uncategorized_term_id_option,
            array(
                'sanitize_callback' => 'wc_category_menu_sync_sanitize_absint', // Function name as string - UPDATED
            )
        );

        add_settings_section(
            'wc_category_menu_sync_section',
            'Menu Selection',
            null,
            'wc-category-menu-sync'
        );

        add_settings_field(
            $this->menu_id_option,
            'Select Menu',
            [$this, 'menu_dropdown_html'],
            'wc-category-menu-sync',
            'wc_category_menu_sync_section'
        );

        add_settings_field(
            'wc_category_menu_sync_option_2',
            'Uncategorized Term ID',
            [$this, 'display_uncategorized_term_id'],
            'wc-category-menu-sync',
            'wc_category_menu_sync_section'
        );
    }

    public function settings_page_html() {
        ?>
        <div class="wrap">
            <h1>WooCommerce Category Menu Sync</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('wc-category-menu-sync-settings');
                do_settings_sections('wc-category-menu-sync');
                submit_button();
                ?>
            </form>
            <h2>Menu Items:</h2>
            <?php $this->print_menu_items(); ?>
            <h2>Plugin-Added Menu Items:</h2>
            <?php $this->print_plugin_menu_items(); ?>
        </div>
        <?php
    }

    public function menu_dropdown_html() {
        $menus = wp_get_nav_menus();
        $selected_menu_id = get_option($this->menu_id_option);

        if (!empty($menus)) {
            echo '<select name="' . esc_attr($this->menu_id_option) . '">';
            foreach ($menus as $menu) {
                $primary_text = ($menu->theme_location === 'primary') ? ' (Primary Menu)' : '';
                printf(
                    '<option value="%s" %s>%s%s</option>',
                    esc_attr($menu->term_id),
                    selected($selected_menu_id, $menu->term_id, false),
                    esc_html($menu->name),
                    esc_html($primary_text)
                );
            }
            echo '</select>';
        } else {
            echo '<p>No menus found. Please create a menu first in <a href="' . esc_url(admin_url('nav-menus.php')) . '">Appearance > Menus</a>.</p>';
        }
    }

    public function display_uncategorized_term_id() {
        $uncategorized_term_id = $this->get_uncategorized_term_id();
        echo '<p>Uncategorized Term ID: ' . esc_html($uncategorized_term_id) . '</p>';
    }

    public function get_uncategorized_term_id() {
        $terms = get_terms([
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
            'name' => 'Uncategorized',
        ]);

        if (is_wp_error($terms)) {
            return 0;
        }

        if (!empty($terms)) {
            return $terms[0]->term_id;
        }

        return 0;
    }

    public function sync_menu($term_id = 0) {
        $menu_id = get_option($this->menu_id_option);
        if (!$menu_id) {
            return;
        }

        $uncategorized_term_id = $this->get_uncategorized_term_id();

        // Directly fetch only top-level categories (parent = 0)
        $top_level_categories = get_terms([
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
            'parent'     => 0, // Get only top-level categories
        ]);

        if (is_wp_error($top_level_categories)) {
            return;
        }

        $all_categories = get_terms([ // Still need to fetch all categories for recursive processing
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
        ]);
        if (is_wp_error($all_categories)) {
            return;
        }


        $existing_items = $this->get_existing_menu_items($menu_id);
        $processed_categories = []; // Keep track of processed category term IDs

        // Process top-level categories and their children recursively
        foreach ($top_level_categories as $category) {
            if ($category->term_id !== $uncategorized_term_id) { // Exclude Uncategorized if needed
                $this->add_category_to_menu_recursive($category, $menu_id, $existing_items, $all_categories, $processed_categories);
            }
        }

        $this->cleanup_menu_items($menu_id, $existing_items, $processed_categories);
    }

    private function add_category_to_menu_recursive($category, $menu_id, &$existing_items, $all_categories, &$processed_categories, $parent_menu_item_id = 0) {
        if (in_array($category->term_id, $processed_categories)) {
            return; // Avoid re-processing if somehow called again
        }
        $processed_categories[] = $category->term_id;

        $category_menu_item_id = $this->add_category_to_menu($category, $menu_id, $existing_items, $parent_menu_item_id);

        // Find child categories for the current category
        $child_categories = array_filter($all_categories, function ($child_category) use ($category) {
            return $child_category->parent === $category->term_id;
        });

        // Recursively process child categories
        foreach ($child_categories as $child_category) {
            $this->add_category_to_menu_recursive($child_category, $menu_id, $existing_items, $all_categories, $processed_categories, $category_menu_item_id);
        }
    }


    private function add_category_to_menu($category, $menu_id, &$existing_items, $parent_id = 0) {
        if (isset($existing_items[$category->term_id])) {
            return $existing_items[$category->term_id]; // Return existing menu item ID
        }

        $category_url = get_term_link($category);
        if (is_wp_error($category_url)) {
            return 0;
        }

        $menu_item_data = [
            'menu-item-title' => $category->name,
            'menu-item-url' => $category_url,
            'menu-item-status' => 'publish',
            'menu-item-type' => 'taxonomy',
            'menu-item-object' => 'product_cat',
            'menu-item-object-id' => $category->term_id,
            'menu-item-parent-id' => $parent_id, // Use the provided parent ID
        ];

        $menu_item_id = wp_update_nav_menu_item($menu_id, 0, $menu_item_data);
        if (!is_wp_error($menu_item_id)) {
            update_post_meta($menu_item_id, '_wc_category_menu_sync_managed', true);
            $existing_items[$category->term_id] = $menu_item_id;
            return $menu_item_id; // Return the newly created menu item ID
        } else {
            return 0;
        }
    }

    private function get_existing_menu_items($menu_id) {
        $menu_items = wp_get_nav_menu_items($menu_id) ?: [];
        $existing_items = [];
        foreach ($menu_items as $item) {
            if ($item->type === 'taxonomy' && $item->object === 'product_cat' && $item->post_status !== 'trash') {
                $existing_items[$item->object_id] = $item->ID;
            }
        }
        return $existing_items;
    }

    private function get_menu_item_id($term_id, $existing_items) {
        return $existing_items[$term_id] ?? 0;
    }

    private function cleanup_menu_items($menu_id, $existing_items, $processed_categories) {
        $menu_items = wp_get_nav_menu_items($menu_id);
        foreach ($menu_items as $item) {
            if ($item->type === 'taxonomy' && $item->object === 'product_cat' && get_post_meta($item->ID, '_wc_category_menu_sync_managed', true)) {
                if (!isset($existing_items[$item->object_id]) || !in_array($item->object_id, $processed_categories)) {
                    wp_delete_post($item->ID, true);
                }
            }
        }
    }


    public function delete_category_menu_item($term_id) {
        $menu_id = get_option($this->menu_id_option);
        if (!$menu_id) {
            return;
        }

        $existing_items = $this->get_existing_menu_items($menu_id);
        if (isset($existing_items[$term_id])) {
            wp_delete_post($existing_items[$term_id], true);
        }
    }

    private function print_menu_items() {
        $menu_id = get_option($this->menu_id_option);
        echo '<p>Menu ID: ' . esc_html($menu_id) . '</p>';

        if (!$menu_id) {
            echo '<p>No menu selected.</p>';
            return;
        }

        $menu_items = wp_get_nav_menu_items($menu_id);
        echo '<p>Menu items count: ' . count($menu_items) . '</p>';

        if (empty($menu_items)) {
            echo '<p>No menu items found.</p>';
            return;
        }

        echo '<ul>';
        foreach ($menu_items as $item) {
            if ($item->menu_item_parent == 0) {
                $this->print_menu_item($item, $menu_items);
            }
        }
        echo '</ul>';
    }

    private function print_menu_item($item, $menu_items, $level = 0) {
        $menu_item_output = str_repeat('  ', $level) . '<li>' . esc_html( $item->title ) . '</li>';
        echo wp_kses_post( $menu_item_output );
        $children = array_filter($menu_items, function ($child) use ($item) {
            return $child->menu_item_parent == $item->ID;
        });
        if (!empty($children)) {
            echo '<ul>';
            foreach ($children as $child) {
                $this->print_menu_item($child, $menu_items, $level + 1);
            }
            echo '</ul>';
        }
        echo '</li>';
    }

    private function print_plugin_menu_items() {
        $menu_id = get_option($this->menu_id_option);
        if (!$menu_id) {
            echo '<p>No menu selected.</p>';
            return;
        }

        $menu_items = wp_get_nav_menu_items($menu_id);
        $plugin_menu_items = array_filter($menu_items, function ($item) {
            return get_post_meta($item->ID, '_wc_category_menu_sync_managed', true);
        });

        if (empty($plugin_menu_items)) {
            echo '<p>No plugin-added menu items found.</p>';
            return;
        }

        echo '<ul>';
        foreach ($plugin_menu_items as $item) {
            echo '<li>' . esc_html($item->title) . '</li>';
        }
        echo '</ul>';
    }

    public function admin_notices() {
        if (!class_exists('WooCommerce') && is_plugin_active(plugin_basename(__FILE__))) {
            echo '<div class="error"><p>Auto Category Menu Sync requires WooCommerce to be installed and activated.</p></div>';
            deactivate_plugins(plugin_basename(__FILE__));
            unset($_GET['activate']); // Clear the activation redirect
        }
    }
}

new WooCommerceCategoryMenuSync();