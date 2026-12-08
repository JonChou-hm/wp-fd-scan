<?php
/**
 * Plugin Name: Menu Item Custom Attributes
 * Plugin URI:  https://wordpress.org/plugins/menu-item-custom-attributes
 * Description: Adds custom ID, Class, and Data attributes to WordPress menu items directly from the admin panel.
 * Version:     1.3
 * Author:      Ponsiva Pandian
 * Author URI:  http://iamponsiva.rf.gd
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: menu-item-custom-attributes
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Tested up to: 7.1
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adds custom fields (ID, Class, Data) to menu items in WordPress admin panel.
 * 
 * @param int $item_id The ID of the menu item
 * @param object $item The menu item object
 * @return void Outputs HTML for custom fields
 */
function menu_item_custom_attributes_fields($item_id, $item) {
    // Retrieve saved values
    $custom_id    = get_post_meta($item_id, '_menu_item_custom_id', true);
    $custom_class = get_post_meta($item_id, '_menu_item_custom_class', true);
    $custom_data  = get_post_meta($item_id, '_menu_item_custom_data', true);

    // Add nonce for security
    wp_nonce_field('menu_item_custom_attr_save', 'menu_item_custom_attr_nonce');
    ?>
    <p class="description description-wide">
        <label for="edit-menu-item-custom-id-<?php echo esc_attr($item_id); ?>">
            <?php esc_html_e('Custom ID', 'menu-item-custom-attributes'); ?><br>
            <input type="text" id="edit-menu-item-custom-id-<?php echo esc_attr($item_id); ?>" class="widefat code edit-menu-item-custom-id" name="menu-item-custom-id[<?php echo esc_attr($item_id); ?>]" value="<?php echo esc_attr($custom_id); ?>">
        </label>
    </p>
    <p class="description description-wide">
        <label for="edit-menu-item-custom-class-<?php echo esc_attr($item_id); ?>">
            <?php esc_html_e('Custom Class', 'menu-item-custom-attributes'); ?><br>
            <input type="text" id="edit-menu-item-custom-class-<?php echo esc_attr($item_id); ?>" class="widefat code edit-menu-item-custom-class" name="menu-item-custom-class[<?php echo esc_attr($item_id); ?>]" value="<?php echo esc_attr($custom_class); ?>">
        </label>
    </p>
    <p class="description description-wide">
        <label for="edit-menu-item-custom-data-<?php echo esc_attr($item_id); ?>">
            <?php esc_html_e('Custom Data Attribute (e.g., data-gtm="click-tracking")', 'menu-item-custom-attributes'); ?><br>
            <input type="text" id="edit-menu-item-custom-data-<?php echo esc_attr($item_id); ?>" class="widefat code edit-menu-item-custom-data" name="menu-item-custom-data[<?php echo esc_attr($item_id); ?>]" value="<?php echo esc_attr($custom_data); ?>">
        </label>
    </p>
    <?php
}
add_action('wp_nav_menu_item_custom_fields', 'menu_item_custom_attributes_fields', 10, 2);

/**
 * Saves custom menu attributes with proper sanitization and nonce verification.
 * 
 * @param int $menu_id The ID of the menu being saved
 * @param int $menu_item_db_id The ID of the menu item being saved
 * @return void Updates post meta with sanitized values
 */
function menu_item_custom_attributes_save($menu_id, $menu_item_db_id) {
    // Verify nonce before processing form data.
    if (!isset($_POST['menu_item_custom_attr_nonce']) || 
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['menu_item_custom_attr_nonce'])), 'menu_item_custom_attr_save')) {
        return;
    }

    // Save Custom ID
    if (isset($_POST['menu-item-custom-id'][$menu_item_db_id])) {
        $custom_id = sanitize_text_field(wp_unslash($_POST['menu-item-custom-id'][$menu_item_db_id]));
        update_post_meta($menu_item_db_id, '_menu_item_custom_id', $custom_id);
    } else {
        delete_post_meta($menu_item_db_id, '_menu_item_custom_id');
    }

    // Save Custom Class
    if (isset($_POST['menu-item-custom-class'][$menu_item_db_id])) {
        $custom_class = sanitize_text_field(wp_unslash($_POST['menu-item-custom-class'][$menu_item_db_id]));
        update_post_meta($menu_item_db_id, '_menu_item_custom_class', $custom_class);
    } else {
        delete_post_meta($menu_item_db_id, '_menu_item_custom_class');
    }

    // Save Custom Data
    if (isset($_POST['menu-item-custom-data'][$menu_item_db_id])) {
        $custom_data = sanitize_text_field(wp_unslash($_POST['menu-item-custom-data'][$menu_item_db_id]));
        update_post_meta($menu_item_db_id, '_menu_item_custom_data', $custom_data);
    } else {
        delete_post_meta($menu_item_db_id, '_menu_item_custom_data');
    }
}
add_action('wp_update_nav_menu_item', 'menu_item_custom_attributes_save', 10, 2);

/**
 * Outputs the custom ID, class, and data attributes on the front-end.
 * 
 * @param array $atts The HTML attributes for the menu item
 * @param object $item The menu item object
 * @param object $args The menu arguments
 * @return array Modified HTML attributes with custom values
 */
function menu_item_custom_attributes_output($atts, $item, $args) {
    $custom_id    = get_post_meta($item->ID, '_menu_item_custom_id', true);
    $custom_class = get_post_meta($item->ID, '_menu_item_custom_class', true);
    $custom_data  = get_post_meta($item->ID, '_menu_item_custom_data', true);

    if (!empty($custom_id)) {
        $atts['id'] = esc_attr($custom_id);
    }

    if (!empty($custom_class)) {
        if (isset($atts['class'])) {
            $atts['class'] .= ' ' . esc_attr($custom_class);
        } else {
            $atts['class'] = esc_attr($custom_class);
        }
    }

    if (!empty($custom_data)) {
        // Parse key-value for valid data attribute
        if (strpos($custom_data, '=') !== false) {
            list($data_key, $data_val) = array_map('trim', explode('=', $custom_data, 2));
            $data_key = str_replace(['data-', '"', "'"], '', $data_key);
            $atts['data-' . sanitize_key($data_key)] = esc_attr(str_replace(['"', "'"], '', $data_val));
        }
    }

    return $atts;
}
add_filter('nav_menu_link_attributes', 'menu_item_custom_attributes_output', 10, 3);
