<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

class Wishlist_Settings {

    public function wishlist_load_hooks() {
        add_action('admin_menu', array($this, 'add_wishlist_menu_page'));
        add_action('admin_init', array($this, 'register_wishlist_settings'));
    }

    public function add_wishlist_menu_page() {
        add_menu_page(
            __('Wishlist Settings', 'light-wishlist'),
            __('Wishlist', 'light-wishlist'),
            'manage_options',
            'wishlist-settings',
            array($this, 'render_settings_page'),
            'dashicons-heart',
            60
        );
    }

    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Wishlist Settings', 'light-wishlist'); ?></h1>
            <h4><?php esc_html_e("To insert the wishlist button, you can also use the shortcode [light-wishlist-add-item], to which you can pass the following parameters:", 'light-wishlist'); ?></h4>
            <p><?php esc_html_e("item_id=id [manually passing the product ID]", 'light-wishlist'); ?></p>
            <p><?php esc_html_e("show_icon=true/false [passing whether or not to display the icon]", 'light-wishlist'); ?></p>
            <p><?php esc_html_e("show_text=true/false [passing whether or not to display the text]", 'light-wishlist'); ?></p>

            <form method="post" action="options.php">
                <?php
                settings_fields('wishlist_settings_group');
                do_settings_sections('wishlist-settings');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    public function register_wishlist_settings() {
        register_setting('wishlist_settings_group', 'wishlist_settings', array($this, 'sanitize_inputs'));

        add_settings_section(
            'wishlist_main_section',
            __('Wishlist Configuration', 'light-wishlist'),
            function () {
                echo '<p>' . esc_html__('Set the behavior and appearance of your wishlist.', 'light-wishlist') . '</p>';
            },
            'wishlist-settings'
        );

        add_settings_field(
            'wishlist_icons',
            __('Wishlist Icons', 'light-wishlist'),
            array($this, 'icon_select_field'),
            'wishlist-settings',
            'wishlist_main_section'
        );

        add_settings_field(
            'wishlist_icon_color',
            __('Wishlist Icon Color', 'light-wishlist'),
            array($this, 'wishlist_icon_color_field'),
            'wishlist-settings',
            'wishlist_main_section'
        );

        add_settings_field(
            'wishlist_add_wishlist_text',
            __('Add to Wishlist Text', 'light-wishlist'),
            array($this, 'wishlist_add_wishlist_text_field'),
            'wishlist-settings',
            'wishlist_main_section'
        );

        add_settings_field(
            'wishlist_remove_wishlist_text',
            __('Remove from Wishlist Text', 'light-wishlist'),
            array($this, 'wishlist_remove_wishlist_text_field'),
            'wishlist-settings',
            'wishlist_main_section'
        );

        add_settings_field(
            'wishlist_text_color',
            __('Wishlist Text Color', 'light-wishlist'),
            array($this, 'wishlist_text_color_field'),
            'wishlist-settings',
            'wishlist_main_section'
        );

        add_settings_field(
            'wishlist_auto_insert_on_woocommerce_template',
            __('Auto Insert on WooCommerce Template', 'light-wishlist'),
            array($this, 'wishlist_auto_insert_on_woocommerce_template'),
            'wishlist-settings',
            'wishlist_main_section'
        );

        add_settings_field(
            'wishlist_icon_position',
            __('Wishlist Icon Position', 'light-wishlist'),
            array($this, 'wishlist_icon_position_field'),
            'wishlist-settings',
            'wishlist_main_section'
        );

        add_settings_section(
            'wishlist_builder_section',
            __('Builder Integrations', 'light-wishlist'),
            function () {
                echo '<p>' . esc_html__('Enable integration for your page builder(s).', 'light-wishlist') . '</p>';
            },
            'wishlist-settings'
        );

        add_settings_field(
            'wishlist_enable_elementor',
            __('Enable Elementor Support', 'light-wishlist'),
            array($this, 'wishlist_builder_checkbox_field'),
            'wishlist-settings',
            'wishlist_builder_section',
            ['id' => 'wishlist_enable_elementor', 'label' => 'Elementor']
        );

        add_settings_field(
            'wishlist_enable_oxygen',
            __('Enable Oxygen Support', 'light-wishlist'),
            array($this, 'wishlist_builder_checkbox_field'),
            'wishlist-settings',
            'wishlist_builder_section',
            ['id' => 'wishlist_enable_oxygen', 'label' => 'Oxygen']
        );
        /*
        add_settings_field(
            'wishlist_enable_bricks',
            __('Enable Bricks Builder Support', 'light-wishlist'),
            array($this, 'wishlist_builder_checkbox_field'),
            'wishlist-settings',
            'wishlist_builder_section',
            ['id' => 'wishlist_enable_bricks', 'label' => 'Bricks']
        );
        */
    }

    public function sanitize_inputs($input) {
        return array_map('sanitize_text_field', $input);
    }

    public function icon_select_field() {
        $options = get_option('wishlist_settings');
        $selected_add = isset($options['wishlist_add_icon']) ? $options['wishlist_add_icon'] : '';
        $selected_remove = isset($options['wishlist_remove_icon']) ? $options['wishlist_remove_icon'] : '';

        $icons = ['fa-heart', 'fa-star', 'fa-bookmark', 'fa-thumbs-up'];
        ?>
        <label><strong><?php esc_html_e('Icon for "Add to Wishlist"', 'light-wishlist'); ?></strong></label>
        <div class="fa-icon-grid" data-target="wishlist_add_icon">
            <?php foreach ($icons as $icon): ?>
                <div class="fa-icon-option <?php echo ($selected_add === $icon) ? 'selected' : ''; ?>" data-value="<?php echo esc_attr($icon); ?>">
                    <i class="fa wishlist_color_icon heart-empty <?php echo esc_attr($icon); ?>"></i>
                </div>
            <?php endforeach; ?>
        </div>
        <input type="hidden" name="wishlist_settings[wishlist_add_icon]" id="wishlist_add_icon" value="<?php echo esc_attr($selected_add); ?>" />

        <label><strong><?php esc_html_e('Icon for "Remove from Wishlist"', 'light-wishlist'); ?></strong></label>
        <div class="fa-icon-grid" data-target="wishlist_remove_icon">
            <?php foreach ($icons as $icon): ?>
                <div class="fa-icon-option <?php echo ($selected_remove === $icon) ? 'selected' : ''; ?>" data-value="<?php echo esc_attr($icon); ?>">
                    <i class="fa fa-solid <?php echo esc_attr($icon); ?>"></i>
                </div>
            <?php endforeach; ?>
        </div>
        <input type="hidden" name="wishlist_settings[wishlist_remove_icon]" id="wishlist_remove_icon" value="<?php echo esc_attr($selected_remove); ?>" />

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('.fa-icon-grid').forEach(grid => {
                    const inputId = grid.getAttribute('data-target');
                    const hiddenInput = document.getElementById(inputId);

                    grid.querySelectorAll('.fa-icon-option').forEach(icon => {
                        icon.addEventListener('click', function () {
                            grid.querySelectorAll('.fa-icon-option').forEach(i => i.classList.remove('selected'));
                            this.classList.add('selected');
                            hiddenInput.value = this.dataset.value;
                        });
                    });
                });
            });
        </script>
        <?php
    }

    public function wishlist_icon_color_field() {
        $options = get_option('wishlist_settings');
        $value = isset($options['wishlist_icon_color']) ? esc_attr($options['wishlist_icon_color']) : '#ff0000';
        echo "<input type='color' name='wishlist_settings[wishlist_icon_color]' value='" . esc_attr($value) . "' />";
    }

    public function wishlist_add_wishlist_text_field() {
        $options = get_option('wishlist_settings');
        $value = isset($options['wishlist_add_wishlist_text']) ? esc_attr($options['wishlist_add_wishlist_text']) : '';
        echo "<input type='text' name='wishlist_settings[wishlist_add_wishlist_text]' value='" . esc_attr($value) . "' class='regular-text' />";
    }

    public function wishlist_remove_wishlist_text_field() {
        $options = get_option('wishlist_settings');
        $value = isset($options['wishlist_remove_wishlist_text']) ? esc_attr($options['wishlist_remove_wishlist_text']) : '';
        echo "<input type='text' name='wishlist_settings[wishlist_remove_wishlist_text]' value='" . esc_attr($value) . "' class='regular-text' />";
    }

    public function wishlist_text_color_field() {
        $options = get_option('wishlist_settings');
        $value = isset($options['wishlist_text_color']) ? esc_attr($options['wishlist_text_color']) : '#000000';
        echo "<input type='color' name='wishlist_settings[wishlist_text_color]' value='" . esc_attr($value) . "' />";
    }

    public function wishlist_auto_insert_on_woocommerce_template() {
        $options = get_option('wishlist_settings');
        $value = isset($options['wishlist_auto_insert_on_woocommerce_template']) ? $options['wishlist_auto_insert_on_woocommerce_template'] : '';
        $checked = ($value === 'true') ? 'checked' : '';

        echo '<div>
            <label>
                <input type="checkbox" name="wishlist_settings[wishlist_auto_insert_on_woocommerce_template]" value="true" ' . esc_attr($checked) . ' />
                ' . esc_html__('Yes', 'light-wishlist') . '
            </label>
        </div>';

    }

    public function wishlist_icon_position_field() {
        $options = get_option('wishlist_settings');
        $selected = isset($options['wishlist_icon_position']) ? $options['wishlist_icon_position'] : 'before_price';

        $positions = [
            'on_image' => __('On the image', 'light-wishlist'),
            'before_price' => __('Before Price', 'light-wishlist'),
            'end_of_loop' => __('End of Loop Item', 'light-wishlist'),
        ];

        echo '<select name="wishlist_settings[wishlist_icon_position]" id="wishlist_icon_position">';
        foreach ($positions as $value => $label) {
            $is_selected = selected($selected, $value, false) ? ' selected="selected"' : '';
            echo '<option value="' . esc_attr($value) . '"' . esc_attr($is_selected) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';

        echo "<script>
            document.addEventListener('DOMContentLoaded', function () {
                const toggleCheckbox = document.querySelector('input[name=\"wishlist_settings[wishlist_auto_insert_on_woocommerce_template]\"]');
                const positionField = document.getElementById('wishlist_icon_position').closest('tr');

                function togglePositionVisibility() {
                    positionField.style.display = toggleCheckbox.checked ? 'table-row' : 'none';
                }

                toggleCheckbox.addEventListener('change', togglePositionVisibility);
                togglePositionVisibility();
            });
        </script>";
    }

    public function wishlist_builder_checkbox_field($args) {
        $options = get_option('wishlist_settings');
        $id = $args['id'];
        $label = $args['label'];
        $checked = isset($options[$id]) && $options[$id] === 'true' ? 'checked' : '';

        echo '<label>
            <input type="checkbox" name="wishlist_settings[' . esc_attr($id) . ']" value="true" ' . esc_attr($checked) . ' />
            ' . esc_html($label) . '
        </label>';
    }

}