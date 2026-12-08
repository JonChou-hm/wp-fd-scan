<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Map a stored product ID to the current language equivalent when a multilingual plugin is active.
 * Falls back to original ID if no mapping is available.
 */
function wishlist_map_product_id_to_current_language($product_id) {
    // WPML
    if (function_exists('has_filter') && has_filter('wpml_object_id')) {
        $current_lang = defined('ICL_LANGUAGE_CODE') ? ICL_LANGUAGE_CODE : apply_filters('wpml_current_language', null);
        $mapped = apply_filters('wpml_object_id', $product_id, 'product', false, $current_lang);
        if (!empty($mapped)) {
            return (int) $mapped;
        }
    }

    // Polylang
    if (function_exists('pll_get_post')) {
        $current_lang = function_exists('pll_current_language') ? pll_current_language() : null;
        $mapped = pll_get_post($product_id, $current_lang);
        if (!empty($mapped)) {
            return (int) $mapped;
        }
    }

    // fallback
    return $product_id;
}

/**
 * Return a canonical product ID (site default language) to store in DB so wishlist is language-agnostic.
 */
function wishlist_get_canonical_product_id($product_id) {
    // WPML: map to default language
    if (function_exists('has_filter') && has_filter('wpml_object_id')) {
        $default_lang = apply_filters('wpml_default_language', null);
        if ($default_lang) {
            $mapped = apply_filters('wpml_object_id', $product_id, 'product', false, $default_lang);
            if (!empty($mapped)) {
                return (int) $mapped;
            }
        }
    }

    // Polylang: map to default language
    if (function_exists('pll_get_post') && function_exists('pll_default_language')) {
        $default_lang = pll_default_language();
        if ($default_lang) {
            $mapped = pll_get_post($product_id, $default_lang);
            if (!empty($mapped)) {
                return (int) $mapped;
            }
        }
    }

    return $product_id;
}

/**
 * Check whether a user has a product (considering translations).
 * Compares mapped stored IDs to the current display product ID.
 */
function wishlist_user_has_product($user_id, $display_product_id) {
    global $wpdb;

    $cache_key = "wishlist_user_products_{$user_id}";
    $product_ids = wp_cache_get($cache_key);

    if ($product_ids === false) {
        $table_name = $wpdb->prefix . 'wishlist_table';
        $product_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT item_id FROM $table_name WHERE user_id = %d",
                $user_id
            )
        );
        wp_cache_set($cache_key, $product_ids, '', 3600);
    }

    if (empty($product_ids)) return false;

    foreach ($product_ids as $stored_id) {
        $mapped = wishlist_map_product_id_to_current_language($stored_id);
        if ((int)$mapped === (int)$display_product_id) return true;
    }

    return false;
}

function wishlist_enqueue_dynamic_styles() {
    $options     = get_option('wishlist_settings');
    $icon_color  = isset($options['wishlist_icon_color']) ? $options['wishlist_icon_color'] : '#ff0000';
    $text_color  = isset($options['wishlist_text_color']) ? $options['wishlist_text_color'] : '#000000';

    $custom_css = "
        :root {
            --wishlist-icon-color: {$icon_color};
            --wishlist-text-color: {$text_color};
        }
    ";

    $css_version = md5($custom_css); // hash del CSS
    wp_register_style('light-wishlist-vars', false, array(), $css_version);
    wp_enqueue_style('light-wishlist-vars');
    wp_add_inline_style('light-wishlist-vars', $custom_css);
}

function wishlist_create_table() {
    global $wpdb;

    $table_name = $wpdb->prefix . 'wishlist_table';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id INT(11) NOT NULL AUTO_INCREMENT,
        user_id INT(11) NOT NULL,
        item_id INT(11) NOT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
}

function wishlist_button_renderer($is_in_wishlist, $show_icon = true, $show_text = true) {
    $options = get_option('wishlist_settings');

    $add_wishlist_icon = isset($options['wishlist_add_icon']) ? $options['wishlist_add_icon'] : '';
    $remove_wishlist_icon = isset($options['wishlist_remove_icon']) ? $options['wishlist_remove_icon'] : '';

    $add_wishlist_text = !empty($options['wishlist_add_wishlist_text']) 
        ? esc_html($options['wishlist_add_wishlist_text']) 
        : __('Add to Wishlist', 'light-wishlist');

    $remove_wishlist_text = !empty($options['wishlist_remove_wishlist_text']) 
        ? esc_html($options['wishlist_remove_wishlist_text']) 
        : __('Remove from Wishlist', 'light-wishlist');

    $output = '<a>';

    if ($show_icon) {
        $icon_class = $is_in_wishlist ? 'fa-solid' : 'heart-empty';
        $icon = $is_in_wishlist ? $remove_wishlist_icon : $add_wishlist_icon;

        $output .= '<i class="wishlist_color_icon fa ' . esc_attr($icon_class) . ' ' . esc_attr($icon) . '"></i>';

    }

    if ($show_text) {
        $text = $is_in_wishlist ? $remove_wishlist_text : $add_wishlist_text;
        $output .= '<div class="wishlist_color_text">' . esc_html($text) . '</div>';
    }

    $output .= '</a>';
    return $output;
}

function wishlist_add_item() {
    global $wpdb;
    $user_id = get_current_user_id();
    $item_id = intval($_POST['item_id']);

    // Map the received/displayed item ID to a canonical ID to store (so wishlist is shared across translations)
    $canonical_item_id = wishlist_get_canonical_product_id($item_id);
    if (empty($canonical_item_id)) {
        $canonical_item_id = $item_id;
    }
    $show_icon = intval($_POST['show_icon']);
    $show_text = intval($_POST['show_text']);

    $table_name = $wpdb->prefix . 'wishlist_table';

    // Check if the canonical item already exists for the user
    $cache_key = "wishlist_exists_{$user_id}_{$canonical_item_id}";
    $exists = wp_cache_get($cache_key);

    if ($exists === false) {
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE user_id = %d AND item_id = %d",
            $user_id, $canonical_item_id
        ));
        wp_cache_set($cache_key, $exists, '', 3600);
    }


    if ($exists == 0) {
        $wpdb->insert(
            $table_name,
            array(
                'user_id' => $user_id,
                'item_id' => $canonical_item_id
            )
        );
        // Invalidate single item cache
        wp_cache_delete($cache_key);
        // Invalidate user product list cache
        wp_cache_delete("wishlist_user_products_{$user_id}");

        wp_send_json_success(wishlist_button_renderer(true, $show_icon, $show_text));
    } else {
        // Se già esiste, lo elimina (toggle)
        $wpdb->delete(
            $table_name,
            array(
                'user_id' => $user_id,
                'item_id' => $canonical_item_id
            )
        );
        // Invalidate single item cache
        wp_cache_delete($cache_key);
        // Invalidate user product list cache
        wp_cache_delete("wishlist_user_products_{$user_id}");

        wp_send_json_success(wishlist_button_renderer(false, $show_icon, $show_text));
    }
    wp_die();
}

function wishlist_add_item_button($atts) {
    if (!is_user_logged_in()) {
        return ''; // Non mostrare nulla se l'utente non è loggato
    }

    $user_id = get_current_user_id();
    $item_id = isset($atts['item_id']) ? intval($atts['item_id']) : get_the_ID();

    // Imposta attributi di visibilità con valori predefiniti
    $show_icon = !isset($atts['show_icon']) || $atts['show_icon'] !== 'false';
    $show_text = !isset($atts['show_text']) || $atts['show_text'] !== 'false';

    // Determine if the current displayed product (possibly translated) is present in the user's wishlist
    $is_added = wishlist_user_has_product($user_id, $item_id);

    return '<div class="wishlist-add-item wishlist-added" data-item-id="' . esc_attr($item_id) . '" data-show-icon="' . esc_attr($show_icon) . '" data-show-text="' . esc_attr($show_text) . '">' .
        wishlist_button_renderer($is_added, $show_icon, $show_text) .
        '</div>';
}


function wishlist_add_item_button_autoinject($atts) {
    if (is_user_logged_in()) {
        $user_id = get_current_user_id();
        $item_id = 0;

        if ($atts && isset($atts['item_id'])) {
            $item_id = intval($atts['item_id']); // Sanitize
        } else {
            $item_id = get_the_ID();
        }

        // Determine presence using translation-aware check
        $is_added = wishlist_user_has_product($user_id, $item_id);

        if ($is_added) {
            $button = '<div class="wishlist-add-item wishlist-added" data-item-id="' . esc_attr($item_id) . '" data-show-icon="1" data-show-text="1">' . wishlist_button_renderer(true, true, true) . '</div>';
            echo wp_kses_post($button);
        } else {
            $button = '<div class="wishlist-add-item wishlist-added" data-item-id="' . esc_attr($item_id) . '" data-show-icon="1" data-show-text="1">' . wishlist_button_renderer(false, true, true) . '</div>';
            echo wp_kses_post($button);
        }
    }
}

function wishlist_user_table($user_id = false) {
    global $wpdb;

    if (!$user_id) {
        $user_id = get_current_user_id();
    }

    $cache_key = "wishlist_user_products_{$user_id}";
    $product_ids = wp_cache_get($cache_key);

    if ($product_ids === false) {
        $table_name = $wpdb->prefix . 'wishlist_table';
        $product_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT item_id FROM $table_name WHERE user_id = %d",
                $user_id
            )
        );
        wp_cache_set($cache_key, $product_ids, '', 3600); // cache 1 ora
    }

    $html = '';

    if (empty($product_ids)) {
        $html .= "<p>" . __('No products found for this user.', 'light-wishlist') . "</p>";
        return $html;
    }

    $html .= "<table class='wishlist_table widefat fixed striped'>";
    $html .= "<thead>
            <tr>
                <th>" . __('&nbsp;', 'light-wishlist') . "</th> <!-- Rimuovi -->
                <th>" . __('Image', 'light-wishlist') . "</th>
                <th>" . __('Product Name', 'light-wishlist') . "</th>
                <th>" . __('Price', 'light-wishlist') . "</th>
                <th>" . __('&nbsp;', 'light-wishlist') . "</th>
            </tr>
        </thead>";
    $html .= "<tbody>";
    foreach ($product_ids as $product_id) {
        // Try to map stored product ID to the current language equivalent if possible
        $display_id = wishlist_map_product_id_to_current_language($product_id);
        $product = wc_get_product($display_id);
        if (!$product) continue;

        $image = $product->get_image('thumbnail');
        $name = esc_html($product->get_name());
        $link = get_permalink($display_id);
        $price = wc_price($product->get_price());

        if ($product->is_type('variable')) {
            $add_to_cart_button = '<a href="' . esc_url($link) . '" class="button view_product_button">' . __('Select Options', 'light-wishlist') . '</a>';
        } else {
            $add_to_cart_url = '?add-to-cart=' . $product_id;
            $add_to_cart_button = '<a href="' . esc_url($add_to_cart_url) . '" class="button add_to_cart_button ajax_add_to_cart" data-product_id="' . esc_attr($product_id) . '">' . __('Add to Cart', 'light-wishlist') . '</a>';
        }

        // Keep the remove button tied to the original stored ID so deletion affects the correct DB row
        $remove_button = '<div class="wishlist-add-item wishlist-added wishlist-table-button" data-item-id="' . $product_id . '"> <i class="fa-solid fa-xmark"></i> </div>';

        $html .= "<tr>";
        $html .= "<td class='product_remove'>{$remove_button}</td>";
        $html .= "<td class='product_image'>{$image}</td>";
        $html .= "<td class='product_name'><a href='{$link}'>{$name}</a></td>";
        $html .= "<td class='product_price'>{$price}</td>";
        $html .= "<td class='product_add_to_cart'>{$add_to_cart_button}</td>";
        $html .= "</tr>";
    }
    $html .= "</tbody>";
    $html .= "</table>";

    return $html;
}


function wishlist_add_item_button_autoinject_custom_position() {
    echo '<div class="custom-wishlist-button-top-left">';
    wishlist_add_item_button_autoinject(get_the_ID());
    echo '</div>';
}

function wishlist_add_item_button_after_price() {
    echo '<div class="wishlist-after-price">';
    wishlist_add_item_button_autoinject(get_the_ID());
    echo '</div>';
}




