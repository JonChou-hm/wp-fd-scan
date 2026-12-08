<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Event Category Manager Class
 */
class EVQRA_Event_Category_Manager {
    public function __construct() {
        add_action('init', [$this, 'register_evqra_event_category_taxonomy']);
        add_action('evqra_event_category_add_form_fields', [$this, 'add_custom_fields'], 10, 2);
        add_action('evqra_event_category_edit_form_fields', [$this, 'edit_custom_fields'], 10, 2);
        add_action('created_evqra_event_category', [$this, 'save_custom_fields'], 10, 2);
        add_action('edited_evqra_event_category', [$this, 'save_custom_fields'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'load_color_picker']);
    }

    public function register_evqra_event_category_taxonomy() {
        register_taxonomy('evqra_event_category', 'evqra_event', [
            'label' => __('Event Categories', 'eventqora'),
            'hierarchical' => true,
            'show_admin_column' => true,
            'show_ui' => true,
            'show_in_rest' => true,
            'rewrite' => ['slug' => 'event-category'],
        ]);
    }

    public function load_color_picker($hook_suffix) {
        if (strpos($hook_suffix, 'edit-tags.php') !== false && filter_input(INPUT_GET, 'taxonomy', FILTER_SANITIZE_SPECIAL_CHARS) === 'evqra_event_category') {
            wp_enqueue_style('wp-color-picker');
            wp_enqueue_media();
            wp_enqueue_script('evqra-category-fields', EVQRA_JS_URL . 'category-fields.js', ['wp-color-picker', 'wp-i18n'], null, true);
            wp_set_script_translations('evqra-category-fields', 'eventqora');
        }
    }

    public function add_custom_fields() {
        ?>
        <div class="form-field">
            <label for="evqra_category_bg_color"><?php esc_html_e('Background Color', 'eventqora'); ?></label>
            <input type="text" name="evqra_category_bg_color" id="evqra_category_bg_color" class="color-picker" data-default-color="#f0f0f0">
        </div>
        <div class="form-field">
            <label for="evqra_category_text_color"><?php esc_html_e('Text Color', 'eventqora'); ?></label>
            <input type="text" name="evqra_category_text_color" id="evqra_category_text_color" class="color-picker" data-default-color="#000000">
        </div>
        <div class="form-field">
            <label for="evqra_category_age_group"><?php esc_html_e('Age Group Restriction', 'eventqora'); ?></label>
            <input type="text" name="evqra_category_age_group" id="evqra_category_age_group">
        </div>
        <div class="form-field">
            <label for="evqra_category_image"><?php esc_html_e('Category Image', 'eventqora'); ?></label>
            <input type="hidden" name="evqra_category_image" id="evqra_category_image">
            <div id="evqra-category-image-preview"></div>
            <button type="button" class="button" id="evqra-category-image-upload"><?php esc_html_e('Upload Image', 'eventqora'); ?></button>
        </div>
        <?php
    }

    public function edit_custom_fields($term) {
        $bg_color = get_term_meta($term->term_id, 'evqra_category_bg_color', true);
        $text_color = get_term_meta($term->term_id, 'evqra_category_text_color', true);
        $age_group = get_term_meta($term->term_id, 'evqra_category_age_group', true);
        $image_id = get_term_meta($term->term_id, 'evqra_category_image', true);
        $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : '';
        ?>
        <tr class="form-field">
            <th scope="row"><label for="evqra_category_bg_color"><?php esc_html_e('Background Color', 'eventqora'); ?></label></th>
            <td><input type="text" name="evqra_category_bg_color" id="evqra_category_bg_color" class="color-picker" value="<?php echo esc_attr($bg_color); ?>" data-default-color="#f0f0f0"></td>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="evqra_category_text_color"><?php esc_html_e('Text Color', 'eventqora'); ?></label></th>
            <td><input type="text" name="evqra_category_text_color" id="evqra_category_text_color" class="color-picker" value="<?php echo esc_attr($text_color); ?>" data-default-color="#000000"></td>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="evqra_category_age_group"><?php esc_html_e('Age Group Restriction', 'eventqora'); ?></label></th>
            <td><input type="text" name="evqra_category_age_group" id="evqra_category_age_group" value="<?php echo esc_attr($age_group); ?>"></td>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="evqra_category_image"><?php esc_html_e('Category Image', 'eventqora'); ?></label></th>
            <td>
                <input type="hidden" name="evqra_category_image" id="evqra_category_image" value="<?php echo esc_attr($image_id); ?>">
                <div id="evqra-category-image-preview">
                    <?php if ($image_url) echo '<img src="' . esc_url($image_url) . '" style="max-width:100px;">'; ?>
                </div>
                <button type="button" class="button" id="evqra-category-image-upload"><?php esc_html_e('Upload Image', 'eventqora'); ?></button>
            </td>
        </tr>
        <?php
    }

    public function save_custom_fields($term_id) {
        $fields = ['bg_color', 'text_color', 'age_group', 'image'];
        foreach ($fields as $field) {
            $field_value = filter_input(INPUT_POST, "evqra_category_{$field}", FILTER_SANITIZE_SPECIAL_CHARS);
            if (null !== $field_value && false !== $field_value) {
                update_term_meta($term_id, "evqra_category_{$field}", sanitize_text_field($field_value));
            }
        }
    }
}

new EVQRA_Event_Category_Manager();

