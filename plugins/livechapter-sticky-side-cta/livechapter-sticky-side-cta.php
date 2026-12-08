<?php
/**
 * Plugin Name: LiveChapter Sticky Side CTA
 * Plugin URI: https://livechapter.com/plugins/livechapter-sticky-side-cta/
 * Description: Create stunning sticky side tab buttons with call-to-action features. Perfect for contact, social media, and conversion buttons with visual icon picker and color controls.
 * Version: 1.0.0
 * Requires at least: 5.0
 * Tested up to: 6.8
 * Requires PHP: 7.0
 * Author: LiveChapter
 * Author URI: https://livechapter.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: livechapter-sticky-side-cta
 * Domain Path: /languages
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('SIDE_CTA_VERSION', '1.0.0');
define('SIDE_CTA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SIDE_CTA_PLUGIN_URL', plugin_dir_url(__FILE__));

class SideTabButtons {
    
    private $options;
    
    public function __construct() {
        add_action('admin_menu', array($this, 'add_plugin_page'));
        add_action('admin_init', array($this, 'page_init'));
        add_action('wp_footer', array($this, 'render_buttons'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_styles'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }
    
    public function add_plugin_page() {
        add_options_page(
            'Side Tab Buttons Settings',
            'Side Tab Buttons',
            'manage_options',
            'side-tab-buttons',
            array($this, 'create_admin_page')
        );
    }
    
    public function create_admin_page() {
        $this->options = get_option('side_tab_buttons_options');
        ?>
        <div class="wrap">
            <h1>Side Tab Buttons Settings</h1>
            <form method="post" action="options.php">
            <?php
                settings_fields('side_tab_buttons_option_group');
                do_settings_sections('side-tab-buttons-admin');
                submit_button();
            ?>
            </form>
        </div>
        <?php
    }
    
    public function page_init() {
        register_setting(
            'side_tab_buttons_option_group',
            'side_tab_buttons_options',
            array($this, 'sanitize')
        );
        
        // General Settings Section
        add_settings_section(
            'general_settings',
            'General Settings',
            array($this, 'general_section_info'),
            'side-tab-buttons-admin'
        );
        
        add_settings_field(
            'position',
            'Position',
            array($this, 'position_callback'),
            'side-tab-buttons-admin',
            'general_settings'
        );
        
        add_settings_field(
            'text_display',
            'Text Display',
            array($this, 'text_display_callback'),
            'side-tab-buttons-admin',
            'general_settings'
        );
        
        add_settings_field(
            'font_size_desktop',
            'Text Font Size - Desktop (px)',
            array($this, 'font_size_desktop_callback'),
            'side-tab-buttons-admin',
            'general_settings'
        );
        
        add_settings_field(
            'font_size_mobile',
            'Text Font Size - Mobile (px)',
            array($this, 'font_size_mobile_callback'),
            'side-tab-buttons-admin',
            'general_settings'
        );
        
        add_settings_field(
            'exclude_pages',
            'Exclude Pages',
            array($this, 'exclude_pages_callback'),
            'side-tab-buttons-admin',
            'general_settings'
        );
        
        add_settings_field(
            'exclude_posts',
            'Exclude Posts',
            array($this, 'exclude_posts_callback'),
            'side-tab-buttons-admin',
            'general_settings'
        );
        
        add_settings_field(
            'exclude_by_url',
            'Exclude by URL Pattern',
            array($this, 'exclude_by_url_callback'),
            'side-tab-buttons-admin',
            'general_settings'
        );
        
        // Button 1 Section
        add_settings_section(
            'button1_settings',
            'Button 1 Settings',
            array($this, 'button1_section_info'),
            'side-tab-buttons-admin'
        );
        
        add_settings_field(
            'button1_enabled',
            'Enable Button 1',
            array($this, 'button1_enabled_callback'),
            'side-tab-buttons-admin',
            'button1_settings'
        );
        
        add_settings_field(
            'button1_width',
            'Button Width (px)',
            array($this, 'button1_width_callback'),
            'side-tab-buttons-admin',
            'button1_settings'
        );
        
        add_settings_field(
            'button1_height',
            'Button Height (px)',
            array($this, 'button1_height_callback'),
            'side-tab-buttons-admin',
            'button1_settings'
        );
        
        add_settings_field(
            'button1_hide_mobile',
            'Hide on Mobile',
            array($this, 'button1_hide_mobile_callback'),
            'side-tab-buttons-admin',
            'button1_settings'
        );
        
        add_settings_field(
            'button1_icon',
            'Icon Class',
            array($this, 'button1_icon_callback'),
            'side-tab-buttons-admin',
            'button1_settings'
        );
        
        add_settings_field(
            'button1_color',
            'Background Color',
            array($this, 'button1_color_callback'),
            'side-tab-buttons-admin',
            'button1_settings'
        );
        
        add_settings_field(
            'button1_hover_color',
            'Hover Color',
            array($this, 'button1_hover_color_callback'),
            'side-tab-buttons-admin',
            'button1_settings'
        );
        
        add_settings_field(
            'button1_text_color',
            'Text Color',
            array($this, 'button1_text_color_callback'),
            'side-tab-buttons-admin',
            'button1_settings'
        );
        
        add_settings_field(
            'button1_link',
            'Link URL',
            array($this, 'button1_link_callback'),
            'side-tab-buttons-admin',
            'button1_settings'
        );
        
        add_settings_field(
            'button1_text',
            'Tooltip Text',
            array($this, 'button1_text_callback'),
            'side-tab-buttons-admin',
            'button1_settings'
        );
        
        // Button 2 Section
        add_settings_section(
            'button2_settings',
            'Button 2 Settings',
            array($this, 'button2_section_info'),
            'side-tab-buttons-admin'
        );
        
        add_settings_field(
            'button2_enabled',
            'Enable Button 2',
            array($this, 'button2_enabled_callback'),
            'side-tab-buttons-admin',
            'button2_settings'
        );
        
        add_settings_field(
            'button2_width',
            'Button Width (px)',
            array($this, 'button2_width_callback'),
            'side-tab-buttons-admin',
            'button2_settings'
        );
        
        add_settings_field(
            'button2_height',
            'Button Height (px)',
            array($this, 'button2_height_callback'),
            'side-tab-buttons-admin',
            'button2_settings'
        );
        
        add_settings_field(
            'button2_hide_mobile',
            'Hide on Mobile',
            array($this, 'button2_hide_mobile_callback'),
            'side-tab-buttons-admin',
            'button2_settings'
        );
        
        add_settings_field(
            'button2_icon',
            'Icon Class',
            array($this, 'button2_icon_callback'),
            'side-tab-buttons-admin',
            'button2_settings'
        );
        
        add_settings_field(
            'button2_color',
            'Background Color',
            array($this, 'button2_color_callback'),
            'side-tab-buttons-admin',
            'button2_settings'
        );
        
        add_settings_field(
            'button2_hover_color',
            'Hover Color',
            array($this, 'button2_hover_color_callback'),
            'side-tab-buttons-admin',
            'button2_settings'
        );
        
        add_settings_field(
            'button2_text_color',
            'Text Color',
            array($this, 'button2_text_color_callback'),
            'side-tab-buttons-admin',
            'button2_settings'
        );
        
        add_settings_field(
            'button2_link',
            'Link URL',
            array($this, 'button2_link_callback'),
            'side-tab-buttons-admin',
            'button2_settings'
        );
        
        add_settings_field(
            'button2_text',
            'Tooltip Text',
            array($this, 'button2_text_callback'),
            'side-tab-buttons-admin',
            'button2_settings'
        );
        
        // Button 3 Section
        add_settings_section(
            'button3_settings',
            'Button 3 Settings',
            array($this, 'button3_section_info'),
            'side-tab-buttons-admin'
        );
        
        add_settings_field(
            'button3_enabled',
            'Enable Button 3',
            array($this, 'button3_enabled_callback'),
            'side-tab-buttons-admin',
            'button3_settings'
        );
        
        add_settings_field(
            'button3_width',
            'Button Width (px)',
            array($this, 'button3_width_callback'),
            'side-tab-buttons-admin',
            'button3_settings'
        );
        
        add_settings_field(
            'button3_height',
            'Button Height (px)',
            array($this, 'button3_height_callback'),
            'side-tab-buttons-admin',
            'button3_settings'
        );
        
        add_settings_field(
            'button3_hide_mobile',
            'Hide on Mobile',
            array($this, 'button3_hide_mobile_callback'),
            'side-tab-buttons-admin',
            'button3_settings'
        );
        
        add_settings_field(
            'button3_icon',
            'Icon Class',
            array($this, 'button3_icon_callback'),
            'side-tab-buttons-admin',
            'button3_settings'
        );
        
        add_settings_field(
            'button3_color',
            'Background Color',
            array($this, 'button3_color_callback'),
            'side-tab-buttons-admin',
            'button3_settings'
        );
        
        add_settings_field(
            'button3_hover_color',
            'Hover Color',
            array($this, 'button3_hover_color_callback'),
            'side-tab-buttons-admin',
            'button3_settings'
        );
        
        add_settings_field(
            'button3_text_color',
            'Text Color',
            array($this, 'button3_text_color_callback'),
            'side-tab-buttons-admin',
            'button3_settings'
        );
        
        add_settings_field(
            'button3_link',
            'Link URL',
            array($this, 'button3_link_callback'),
            'side-tab-buttons-admin',
            'button3_settings'
        );
        
        add_settings_field(
            'button3_text',
            'Tooltip Text',
            array($this, 'button3_text_callback'),
            'side-tab-buttons-admin',
            'button3_settings'
        );
    }
    
    public function sanitize($input) {
        $sanitary_values = array();
        
        if (isset($input['position'])) {
            $sanitary_values['position'] = sanitize_text_field($input['position']);
        }
        
        if (isset($input['text_display'])) {
            $sanitary_values['text_display'] = sanitize_text_field($input['text_display']);
        }
        
        if (isset($input['font_size_desktop'])) {
            $sanitary_values['font_size_desktop'] = absint($input['font_size_desktop']);
        }
        
        if (isset($input['font_size_mobile'])) {
            $sanitary_values['font_size_mobile'] = absint($input['font_size_mobile']);
        }
        
        // Exclusion settings
        if (isset($input['exclude_pages'])) {
            $sanitary_values['exclude_pages'] = array_map('absint', (array) $input['exclude_pages']);
        } else {
            $sanitary_values['exclude_pages'] = array();
        }
        
        if (isset($input['exclude_posts'])) {
            $sanitary_values['exclude_posts'] = array_map('absint', (array) $input['exclude_posts']);
        } else {
            $sanitary_values['exclude_posts'] = array();
        }
        
        if (isset($input['exclude_by_url'])) {
            $sanitary_values['exclude_by_url'] = sanitize_textarea_field($input['exclude_by_url']);
        }
        
        // Button 1
        $sanitary_values['button1_enabled'] = isset($input['button1_enabled']) ? 1 : 0;
        
        if (isset($input['button1_width'])) {
            $sanitary_values['button1_width'] = absint($input['button1_width']);
        }
        
        if (isset($input['button1_height'])) {
            $sanitary_values['button1_height'] = absint($input['button1_height']);
        }
        
        $sanitary_values['button1_hide_mobile'] = isset($input['button1_hide_mobile']) ? 1 : 0;
        
        if (isset($input['button1_icon'])) {
            $sanitary_values['button1_icon'] = sanitize_text_field($input['button1_icon']);
        }
        
        if (isset($input['button1_color'])) {
            $sanitary_values['button1_color'] = sanitize_text_field($input['button1_color']);
        }
        
        if (isset($input['button1_hover_color'])) {
            $sanitary_values['button1_hover_color'] = sanitize_text_field($input['button1_hover_color']);
        }
        
        if (isset($input['button1_text_color'])) {
            $sanitary_values['button1_text_color'] = sanitize_text_field($input['button1_text_color']);
        }
        
        if (isset($input['button1_link'])) {
            $sanitary_values['button1_link'] = esc_url_raw($input['button1_link']);
        }
        
        if (isset($input['button1_text'])) {
            $sanitary_values['button1_text'] = sanitize_text_field($input['button1_text']);
        }
        
        // Button 2
        $sanitary_values['button2_enabled'] = isset($input['button2_enabled']) ? 1 : 0;
        
        if (isset($input['button2_width'])) {
            $sanitary_values['button2_width'] = absint($input['button2_width']);
        }
        
        if (isset($input['button2_height'])) {
            $sanitary_values['button2_height'] = absint($input['button2_height']);
        }
        
        $sanitary_values['button2_hide_mobile'] = isset($input['button2_hide_mobile']) ? 1 : 0;
        
        if (isset($input['button2_icon'])) {
            $sanitary_values['button2_icon'] = sanitize_text_field($input['button2_icon']);
        }
        
        if (isset($input['button2_color'])) {
            $sanitary_values['button2_color'] = sanitize_text_field($input['button2_color']);
        }
        
        if (isset($input['button2_hover_color'])) {
            $sanitary_values['button2_hover_color'] = sanitize_text_field($input['button2_hover_color']);
        }
        
        if (isset($input['button2_text_color'])) {
            $sanitary_values['button2_text_color'] = sanitize_text_field($input['button2_text_color']);
        }
        
        if (isset($input['button2_link'])) {
            $sanitary_values['button2_link'] = esc_url_raw($input['button2_link']);
        }
        
        if (isset($input['button2_text'])) {
            $sanitary_values['button2_text'] = sanitize_text_field($input['button2_text']);
        }
        
        // Button 3
        $sanitary_values['button3_enabled'] = isset($input['button3_enabled']) ? 1 : 0;
        
        if (isset($input['button3_width'])) {
            $sanitary_values['button3_width'] = absint($input['button3_width']);
        }
        
        if (isset($input['button3_height'])) {
            $sanitary_values['button3_height'] = absint($input['button3_height']);
        }
        
        $sanitary_values['button3_hide_mobile'] = isset($input['button3_hide_mobile']) ? 1 : 0;
        
        if (isset($input['button3_icon'])) {
            $sanitary_values['button3_icon'] = sanitize_text_field($input['button3_icon']);
        }
        
        if (isset($input['button3_color'])) {
            $sanitary_values['button3_color'] = sanitize_text_field($input['button3_color']);
        }
        
        if (isset($input['button3_hover_color'])) {
            $sanitary_values['button3_hover_color'] = sanitize_text_field($input['button3_hover_color']);
        }
        
        if (isset($input['button3_text_color'])) {
            $sanitary_values['button3_text_color'] = sanitize_text_field($input['button3_text_color']);
        }
        
        if (isset($input['button3_link'])) {
            $sanitary_values['button3_link'] = esc_url_raw($input['button3_link']);
        }
        
        if (isset($input['button3_text'])) {
            $sanitary_values['button3_text'] = sanitize_text_field($input['button3_text']);
        }
        
        return $sanitary_values;
    }
    
    // Section Callbacks
    public function general_section_info() {
        echo '<p>Configure the general appearance and position of your side tab buttons.</p>';
    }
    
    public function button1_section_info() {
        echo '<p>Configure Button 1 settings. Each button has independent width, height, and color settings.</p>';
    }
    
    public function button2_section_info() {
        echo '<p>Configure Button 2 settings. Each button has independent width, height, and color settings.</p>';
    }
    
    public function button3_section_info() {
        echo '<p>Configure Button 3 settings. Each button has independent width, height, and color settings.</p>';
    }
    
    // Field Callbacks
    public function position_callback() {
        $value = isset($this->options['position']) ? $this->options['position'] : 'right';
        ?>
        <select name="side_tab_buttons_options[position]">
            <option value="right" <?php selected($value, 'right'); ?>>Right Side</option>
            <option value="left" <?php selected($value, 'left'); ?>>Left Side</option>
        </select>
        <?php
    }
    
    public function text_display_callback() {
        $value = isset($this->options['text_display']) ? $this->options['text_display'] : 'vertical';
        ?>
        <select name="side_tab_buttons_options[text_display]">
            <option value="vertical" <?php selected($value, 'vertical'); ?>>Vertical Text (Always Visible)</option>
            <option value="hover" <?php selected($value, 'hover'); ?>>Tooltip on Hover</option>
            <option value="both" <?php selected($value, 'both'); ?>>Both Vertical & Tooltip</option>
        </select>
        <p class="description">Choose how to display button text</p>
        <?php
    }
    
    public function font_size_desktop_callback() {
        $value = isset($this->options['font_size_desktop']) ? $this->options['font_size_desktop'] : 13;
        printf(
            '<input type="number" name="side_tab_buttons_options[font_size_desktop]" value="%s" min="8" max="30" step="1" /> <span class="description">Text size for desktop (8-30px)</span>',
            esc_attr($value)
        );
    }
    
    public function font_size_mobile_callback() {
        $value = isset($this->options['font_size_mobile']) ? $this->options['font_size_mobile'] : 10;
        printf(
            '<input type="number" name="side_tab_buttons_options[font_size_mobile]" value="%s" min="6" max="20" step="1" /> <span class="description">Text size for mobile (6-20px)</span>',
            esc_attr($value)
        );
    }
    
    public function exclude_pages_callback() {
        $excluded = isset($this->options['exclude_pages']) ? $this->options['exclude_pages'] : array();
        $pages = get_pages(array('sort_column' => 'post_title'));
        
        if (empty($pages)) {
            echo '<p class="description">No pages found.</p>';
            return;
        }
        
        echo '<div style="max-height: 200px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #f9f9f9; border-radius: 4px;">';
        foreach ($pages as $page) {
            $checked = in_array($page->ID, $excluded) ? 'checked' : '';
            printf(
                '<label style="display: block; margin-bottom: 8px;">
                    <input type="checkbox" name="side_tab_buttons_options[exclude_pages][]" value="%d" %s /> %s
                </label>',
                absint($page->ID),
                esc_attr($checked),
                esc_html($page->post_title)
            );
        }
        echo '</div>';
        echo '<p class="description" style="margin-top: 10px;">Select pages where buttons should NOT appear</p>';
    }
    
    public function exclude_posts_callback() {
        $excluded = isset($this->options['exclude_posts']) ? $this->options['exclude_posts'] : array();
        $posts = get_posts(array(
            'numberposts' => 50,
            'orderby' => 'title',
            'order' => 'ASC'
        ));
        
        if (empty($posts)) {
            echo '<p class="description">No posts found.</p>';
            return;
        }
        
        echo '<div style="max-height: 200px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #f9f9f9; border-radius: 4px;">';
        foreach ($posts as $post) {
            $checked = in_array($post->ID, $excluded) ? 'checked' : '';
            printf(
                '<label style="display: block; margin-bottom: 8px;">
                    <input type="checkbox" name="side_tab_buttons_options[exclude_posts][]" value="%d" %s /> %s
                </label>',
                absint($post->ID),
                esc_attr($checked),
                esc_html($post->post_title)
            );
        }
        echo '</div>';
        echo '<p class="description" style="margin-top: 10px;">Select posts where buttons should NOT appear (showing latest 50)</p>';
    }
    
    public function exclude_by_url_callback() {
        $value = isset($this->options['exclude_by_url']) ? $this->options['exclude_by_url'] : '';
        printf(
            '<textarea name="side_tab_buttons_options[exclude_by_url]" rows="5" class="large-text">%s</textarea>
            <p class="description">Enter URL patterns to exclude (one per line). Examples:<br>
            - <code>/thank-you</code> - Excludes pages with this in URL<br>
            - <code>/checkout</code> - Excludes checkout pages<br>
            - <code>/cart</code> - Excludes cart page<br>
            - <code>category/news</code> - Excludes news category<br>
            Buttons will not show on any page matching these patterns.</p>',
            esc_textarea($value)
        );
    }
    
    // Button 1 Callbacks
    public function button1_enabled_callback() {
        $checked = isset($this->options['button1_enabled']) && $this->options['button1_enabled'] == 1 ? 'checked' : '';
        printf('<input type="checkbox" name="side_tab_buttons_options[button1_enabled]" value="1" %s />', esc_attr($checked));
    }
    
    public function button1_width_callback() {
        $value = isset($this->options['button1_width']) ? $this->options['button1_width'] : 90;
        printf(
            '<input type="number" name="side_tab_buttons_options[button1_width]" value="%s" min="60" max="200" step="5" /> <span class="description">Width in pixels (60-200)</span>',
            esc_attr($value)
        );
    }
    
    public function button1_height_callback() {
        $value = isset($this->options['button1_height']) ? $this->options['button1_height'] : 120;
        printf(
            '<input type="number" name="side_tab_buttons_options[button1_height]" value="%s" min="40" max="300" step="5" /> <span class="description">Height in pixels (40-300)</span>',
            esc_attr($value)
        );
    }
    
    public function button1_hide_mobile_callback() {
        $checked = isset($this->options['button1_hide_mobile']) && $this->options['button1_hide_mobile'] == 1 ? 'checked' : '';
        printf('<input type="checkbox" name="side_tab_buttons_options[button1_hide_mobile]" value="1" %s /> <span class="description">Hide this button on mobile devices</span>', esc_attr($checked));
    }
    
    public function button1_icon_callback() {
        $value = isset($this->options['button1_icon']) ? $this->options['button1_icon'] : 'dashicons-phone';
        printf(
            '<div class="stb-icon-field">
                <input type="text" name="side_tab_buttons_options[button1_icon]" value="%s" class="regular-text" />
                <span class="description">Icon will appear on the button</span>
            </div>',
            esc_attr($value)
        );
    }
    
    public function button1_color_callback() {
        $value = isset($this->options['button1_color']) ? $this->options['button1_color'] : '#3b5998';
        printf(
            '<div class="stb-color-field">
                <input type="color" name="side_tab_buttons_options[button1_color]" value="%s" class="stb-color-picker" data-target="button1_color_text" />
                <input type="text" name="side_tab_buttons_options[button1_color]" id="button1_color_text" value="%s" class="stb-color-input" />
                <select class="stb-color-format" data-target="button1_color_text">
                    <option value="hex">Hex</option>
                    <option value="rgb">RGB</option>
                    <option value="hsl">HSL</option>
                </select>
                <span class="description">Background color</span>
            </div>',
            esc_attr($value),
            esc_attr($value)
        );
    }
    
    public function button1_hover_color_callback() {
        $value = isset($this->options['button1_hover_color']) ? $this->options['button1_hover_color'] : '#2d4373';
        printf(
            '<div class="stb-color-field">
                <input type="color" name="side_tab_buttons_options[button1_hover_color]" value="%s" class="stb-color-picker" data-target="button1_hover_color_text" />
                <input type="text" name="side_tab_buttons_options[button1_hover_color]" id="button1_hover_color_text" value="%s" class="stb-color-input" />
                <select class="stb-color-format" data-target="button1_hover_color_text">
                    <option value="hex">Hex</option>
                    <option value="rgb">RGB</option>
                    <option value="hsl">HSL</option>
                </select>
                <span class="description">Hover color</span>
            </div>',
            esc_attr($value),
            esc_attr($value)
        );
    }
    
    public function button1_text_color_callback() {
        $value = isset($this->options['button1_text_color']) ? $this->options['button1_text_color'] : '#ffffff';
        printf(
            '<div class="stb-color-field">
                <input type="color" name="side_tab_buttons_options[button1_text_color]" value="%s" class="stb-color-picker" data-target="button1_text_color_text" />
                <input type="text" name="side_tab_buttons_options[button1_text_color]" id="button1_text_color_text" value="%s" class="stb-color-input" />
                <select class="stb-color-format" data-target="button1_text_color_text">
                    <option value="hex">Hex</option>
                    <option value="rgb">RGB</option>
                    <option value="hsl">HSL</option>
                </select>
                <span class="description">Text/Icon color</span>
            </div>',
            esc_attr($value),
            esc_attr($value)
        );
    }
    
    public function button1_link_callback() {
        $value = isset($this->options['button1_link']) ? $this->options['button1_link'] : 'tel:+1234567890';
        printf(
            '<input type="url" name="side_tab_buttons_options[button1_link]" value="%s" class="regular-text" /> <span class="description">e.g., tel:+1234567890 or mailto:info@example.com</span>',
            esc_attr($value)
        );
    }
    
    public function button1_text_callback() {
        $value = isset($this->options['button1_text']) ? $this->options['button1_text'] : 'Call Us';
        printf(
            '<input type="text" name="side_tab_buttons_options[button1_text]" value="%s" class="regular-text" />',
            esc_attr($value)
        );
    }
    
    // Button 2 Callbacks
    public function button2_enabled_callback() {
        $checked = isset($this->options['button2_enabled']) && $this->options['button2_enabled'] == 1 ? 'checked' : '';
        printf('<input type="checkbox" name="side_tab_buttons_options[button2_enabled]" value="1" %s />', esc_attr($checked));
    }
    
    public function button2_width_callback() {
        $value = isset($this->options['button2_width']) ? $this->options['button2_width'] : 90;
        printf(
            '<input type="number" name="side_tab_buttons_options[button2_width]" value="%s" min="60" max="200" step="5" /> <span class="description">Width in pixels (60-200)</span>',
            esc_attr($value)
        );
    }
    
    public function button2_height_callback() {
        $value = isset($this->options['button2_height']) ? $this->options['button2_height'] : 80;
        printf(
            '<input type="number" name="side_tab_buttons_options[button2_height]" value="%s" min="40" max="300" step="5" /> <span class="description">Height in pixels (40-300)</span>',
            esc_attr($value)
        );
    }
    
    public function button2_hide_mobile_callback() {
        $checked = isset($this->options['button2_hide_mobile']) && $this->options['button2_hide_mobile'] == 1 ? 'checked' : '';
        printf('<input type="checkbox" name="side_tab_buttons_options[button2_hide_mobile]" value="1" %s /> <span class="description">Hide this button on mobile devices</span>', esc_attr($checked));
    }
    
    public function button2_icon_callback() {
        $value = isset($this->options['button2_icon']) ? $this->options['button2_icon'] : 'dashicons-email';
        printf(
            '<div class="stb-icon-field">
                <input type="text" name="side_tab_buttons_options[button2_icon]" value="%s" class="regular-text" />
                <span class="description">Icon will appear on the button</span>
            </div>',
            esc_attr($value)
        );
    }
    
    public function button2_color_callback() {
        $value = isset($this->options['button2_color']) ? $this->options['button2_color'] : '#dd4b39';
        printf(
            '<div class="stb-color-field">
                <input type="color" name="side_tab_buttons_options[button2_color]" value="%s" class="stb-color-picker" data-target="button2_color_text" />
                <input type="text" name="side_tab_buttons_options[button2_color]" id="button2_color_text" value="%s" class="stb-color-input" />
                <select class="stb-color-format" data-target="button2_color_text">
                    <option value="hex">Hex</option>
                    <option value="rgb">RGB</option>
                    <option value="hsl">HSL</option>
                </select>
                <span class="description">Background color</span>
            </div>',
            esc_attr($value),
            esc_attr($value)
        );
    }
    
    public function button2_hover_color_callback() {
        $value = isset($this->options['button2_hover_color']) ? $this->options['button2_hover_color'] : '#c23321';
        printf(
            '<div class="stb-color-field">
                <input type="color" name="side_tab_buttons_options[button2_hover_color]" value="%s" class="stb-color-picker" data-target="button2_hover_color_text" />
                <input type="text" name="side_tab_buttons_options[button2_hover_color]" id="button2_hover_color_text" value="%s" class="stb-color-input" />
                <select class="stb-color-format" data-target="button2_hover_color_text">
                    <option value="hex">Hex</option>
                    <option value="rgb">RGB</option>
                    <option value="hsl">HSL</option>
                </select>
                <span class="description">Hover color</span>
            </div>',
            esc_attr($value),
            esc_attr($value)
        );
    }
    
    public function button2_text_color_callback() {
        $value = isset($this->options['button2_text_color']) ? $this->options['button2_text_color'] : '#ffffff';
        printf(
            '<div class="stb-color-field">
                <input type="color" name="side_tab_buttons_options[button2_text_color]" value="%s" class="stb-color-picker" data-target="button2_text_color_text" />
                <input type="text" name="side_tab_buttons_options[button2_text_color]" id="button2_text_color_text" value="%s" class="stb-color-input" />
                <select class="stb-color-format" data-target="button2_text_color_text">
                    <option value="hex">Hex</option>
                    <option value="rgb">RGB</option>
                    <option value="hsl">HSL</option>
                </select>
                <span class="description">Text/Icon color</span>
            </div>',
            esc_attr($value),
            esc_attr($value)
        );
    }
    
    public function button2_link_callback() {
        $value = isset($this->options['button2_link']) ? $this->options['button2_link'] : 'mailto:info@example.com';
        printf(
            '<input type="url" name="side_tab_buttons_options[button2_link]" value="%s" class="regular-text" /> <span class="description">e.g., mailto:info@example.com or https://example.com/contact</span>',
            esc_attr($value)
        );
    }
    
    public function button2_text_callback() {
        $value = isset($this->options['button2_text']) ? $this->options['button2_text'] : 'Email Us';
        printf(
            '<input type="text" name="side_tab_buttons_options[button2_text]" value="%s" class="regular-text" />',
            esc_attr($value)
        );
    }
    
    // Button 3 Callbacks
    public function button3_enabled_callback() {
        $checked = isset($this->options['button3_enabled']) && $this->options['button3_enabled'] == 1 ? 'checked' : '';
        printf('<input type="checkbox" name="side_tab_buttons_options[button3_enabled]" value="1" %s />', esc_attr($checked));
    }
    
    public function button3_width_callback() {
        $value = isset($this->options['button3_width']) ? $this->options['button3_width'] : 90;
        printf(
            '<input type="number" name="side_tab_buttons_options[button3_width]" value="%s" min="60" max="200" step="5" /> <span class="description">Width in pixels (60-200)</span>',
            esc_attr($value)
        );
    }
    
    public function button3_height_callback() {
        $value = isset($this->options['button3_height']) ? $this->options['button3_height'] : 80;
        printf(
            '<input type="number" name="side_tab_buttons_options[button3_height]" value="%s" min="40" max="300" step="5" /> <span class="description">Height in pixels (40-300)</span>',
            esc_attr($value)
        );
    }
    
    public function button3_hide_mobile_callback() {
        $checked = isset($this->options['button3_hide_mobile']) && $this->options['button3_hide_mobile'] == 1 ? 'checked' : '';
        printf('<input type="checkbox" name="side_tab_buttons_options[button3_hide_mobile]" value="1" %s /> <span class="description">Hide this button on mobile devices</span>', esc_attr($checked));
    }
    
    public function button3_icon_callback() {
        $value = isset($this->options['button3_icon']) ? $this->options['button3_icon'] : 'dashicons-location';
        printf(
            '<div class="stb-icon-field">
                <input type="text" name="side_tab_buttons_options[button3_icon]" value="%s" class="regular-text" />
                <span class="description">Icon will appear on the button</span>
            </div>',
            esc_attr($value)
        );
    }
    
    public function button3_color_callback() {
        $value = isset($this->options['button3_color']) ? $this->options['button3_color'] : '#25D366';
        printf(
            '<div class="stb-color-field">
                <input type="color" name="side_tab_buttons_options[button3_color]" value="%s" class="stb-color-picker" data-target="button3_color_text" />
                <input type="text" name="side_tab_buttons_options[button3_color]" id="button3_color_text" value="%s" class="stb-color-input" />
                <select class="stb-color-format" data-target="button3_color_text">
                    <option value="hex">Hex</option>
                    <option value="rgb">RGB</option>
                    <option value="hsl">HSL</option>
                </select>
                <span class="description">Background color</span>
            </div>',
            esc_attr($value),
            esc_attr($value)
        );
    }
    
    public function button3_hover_color_callback() {
        $value = isset($this->options['button3_hover_color']) ? $this->options['button3_hover_color'] : '#1DA851';
        printf(
            '<div class="stb-color-field">
                <input type="color" name="side_tab_buttons_options[button3_hover_color]" value="%s" class="stb-color-picker" data-target="button3_hover_color_text" />
                <input type="text" name="side_tab_buttons_options[button3_hover_color]" id="button3_hover_color_text" value="%s" class="stb-color-input" />
                <select class="stb-color-format" data-target="button3_hover_color_text">
                    <option value="hex">Hex</option>
                    <option value="rgb">RGB</option>
                    <option value="hsl">HSL</option>
                </select>
                <span class="description">Hover color</span>
            </div>',
            esc_attr($value),
            esc_attr($value)
        );
    }
    
    public function button3_text_color_callback() {
        $value = isset($this->options['button3_text_color']) ? $this->options['button3_text_color'] : '#ffffff';
        printf(
            '<div class="stb-color-field">
                <input type="color" name="side_tab_buttons_options[button3_text_color]" value="%s" class="stb-color-picker" data-target="button3_text_color_text" />
                <input type="text" name="side_tab_buttons_options[button3_text_color]" id="button3_text_color_text" value="%s" class="stb-color-input" />
                <select class="stb-color-format" data-target="button3_text_color_text">
                    <option value="hex">Hex</option>
                    <option value="rgb">RGB</option>
                    <option value="hsl">HSL</option>
                </select>
                <span class="description">Text/Icon color</span>
            </div>',
            esc_attr($value),
            esc_attr($value)
        );
    }
    
    public function button3_link_callback() {
        $value = isset($this->options['button3_link']) ? $this->options['button3_link'] : 'https://maps.google.com';
        printf(
            '<input type="url" name="side_tab_buttons_options[button3_link]" value="%s" class="regular-text" /> <span class="description">e.g., https://maps.google.com or https://wa.me/1234567890</span>',
            esc_attr($value)
        );
    }
    
    public function button3_text_callback() {
        $value = isset($this->options['button3_text']) ? $this->options['button3_text'] : 'Location';
        printf(
            '<input type="text" name="side_tab_buttons_options[button3_text]" value="%s" class="regular-text" />',
            esc_attr($value)
        );
    }
    
    public function enqueue_frontend_styles() {
        // Enqueue Dashicons (built into WordPress, no external CDN)
        wp_enqueue_style('dashicons');
        
        // Enqueue custom styles
        wp_enqueue_style('side-tab-buttons-style', plugin_dir_url(__FILE__) . 'css/style.css', array(), '1.0.0');
        
        // Add inline styles for dynamic colors
        $options = get_option('side_tab_buttons_options');
        $custom_css = $this->generate_custom_css($options);
        wp_add_inline_style('side-tab-buttons-style', $custom_css);
    }
    
    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'settings_page_side-tab-buttons') {
            return;
        }
        
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        
        // Enqueue Dashicons for icon preview
        wp_enqueue_style('dashicons');
        
        wp_enqueue_style('side-tab-buttons-admin', plugin_dir_url(__FILE__) . 'css/admin-style.css', array(), '1.0.0');
        
        // Add comprehensive color picker and icon picker JavaScript
        wp_add_inline_script('wp-color-picker', '
            jQuery(document).ready(function($) {
                // Icon Library Data
                var iconLibrary = {
                    "Communication": [
                        {icon: "dashicons-phone", name: "Phone"},
                        {icon: "dashicons-smartphone", name: "Mobile"},
                        {icon: "dashicons-email", name: "Email"},
                        {icon: "dashicons-testimonial", name: "Comment"},
                        {icon: "dashicons-admin-comments", name: "Message"},
                        {icon: "dashicons-whatsapp", name: "WhatsApp"},
                        {icon: "dashicons-admin-comments", name: "Telegram"},
                        {icon: "dashicons-testimonial", name: "Comments"}
                    ],
                    "Social Media": [
                        {icon: "dashicons-facebook", name: "Facebook"},
                        {icon: "dashicons-twitter", name: "Twitter"},
                        {icon: "dashicons-instagram", name: "Instagram"},
                        {icon: "dashicons-linkedin", name: "LinkedIn"},
                        {icon: "dashicons-youtube", name: "YouTube"},
                        {icon: "dashicons-video-alt3", name: "TikTok"},
                        {icon: "dashicons-pinterest", name: "Pinterest"},
                        {icon: "dashicons-camera", name: "Snapchat"}
                    ],
                    "Actions": [
                        {icon: "dashicons-arrow-right-alt", name: "Arrow Right"},
                        {icon: "dashicons-arrow-up-alt", name: "Arrow Up"},
                        {icon: "dashicons-download", name: "Download"},
                        {icon: "dashicons-upload", name: "Upload"},
                        {icon: "dashicons-share", name: "Share"},
                        {icon: "dashicons-plus", name: "Plus"},
                        {icon: "dashicons-yes", name: "Check"},
                        {icon: "dashicons-no", name: "Close"}
                    ],
                    "Business": [
                        {icon: "dashicons-businessman", name: "Briefcase"},
                        {icon: "dashicons-building", name: "Building"},
                        {icon: "dashicons-chart-line", name: "Chart"},
                        {icon: "dashicons-thumbs-up", name: "Handshake"},
                        {icon: "dashicons-media-document", name: "Contract"},
                        {icon: "dashicons-yes", name: "Checklist"},
                        {icon: "dashicons-calendar", name: "Calendar"},
                        {icon: "dashicons-clock", name: "Clock"}
                    ],
                    "Location & Travel": [
                        {icon: "dashicons-location", name: "Location"},
                        {icon: "dashicons-location-alt", name: "Map Marker"},
                        {icon: "dashicons-location", name: "Map"},
                        {icon: "dashicons-admin-site", name: "Globe"},
                        {icon: "dashicons-car", name: "Car"},
                        {icon: "dashicons-airplane", name: "Plane"},
                        {icon: "dashicons-building", name: "Hotel"},
                        {icon: "dashicons-location", name: "Compass"}
                    ],
                    "Shopping": [
                        {icon: "dashicons-cart", name: "Cart"},
                        {icon: "dashicons-products", name: "Shopping Bag"},
                        {icon: "dashicons-money", name: "Credit Card"},
                        {icon: "dashicons-tag", name: "Tag"},
                        {icon: "dashicons-awards", name: "Gift"},
                        {icon: "dashicons-media-text", name: "Receipt"},
                        {icon: "dashicons-editor-code", name: "Barcode"},
                        {icon: "dashicons-tickets", name: "Discount"}
                    ],
                    "User & Account": [
                        {icon: "dashicons-admin-users", name: "User"},
                        {icon: "dashicons-plus-alt", name: "Add User"},
                        {icon: "dashicons-groups", name: "Users"},
                        {icon: "dashicons-admin-users", name: "User Circle"},
                        {icon: "dashicons-id", name: "ID Card"},
                        {icon: "dashicons-lock", name: "Lock"},
                        {icon: "dashicons-admin-network", name: "Key"},
                        {icon: "dashicons-migrate", name: "Sign In"}
                    ],
                    "Media": [
                        {icon: "dashicons-format-image", name: "Image"},
                        {icon: "dashicons-video-alt3", name: "Video"},
                        {icon: "dashicons-controls-play", name: "Play"},
                        {icon: "dashicons-controls-pause", name: "Pause"},
                        {icon: "dashicons-camera", name: "Camera"},
                        {icon: "dashicons-format-audio", name: "Music"},
                        {icon: "dashicons-microphone", name: "Microphone"},
                        {icon: "dashicons-video-alt", name: "Film"}
                    ],
                    "Interface": [
                        {icon: "dashicons-menu", name: "Menu"},
                        {icon: "dashicons-search", name: "Search"},
                        {icon: "dashicons-admin-generic", name: "Settings"},
                        {icon: "dashicons-admin-home", name: "Home"},
                        {icon: "dashicons-star-filled", name: "Star"},
                        {icon: "dashicons-heart", name: "Heart"},
                        {icon: "dashicons-bell", name: "Bell"},
                        {icon: "dashicons-info", name: "Help"}
                    ]
                };
                
                // Create icon picker modal
                function createIconPicker(targetInput) {
                    var modal = $("<div>", {class: "stb-icon-modal"});
                    var modalContent = $("<div>", {class: "stb-icon-modal-content"});
                    var header = $("<div>", {class: "stb-icon-modal-header"}).html("<h3>Select Icon</h3><span class=\"stb-icon-close\">&times;</span>");
                    var search = $("<input>", {type: "text", class: "stb-icon-search", placeholder: "Search icons..."});
                    var tabs = $("<div>", {class: "stb-icon-tabs"});
                    var iconGrid = $("<div>", {class: "stb-icon-grid"});
                    var customInput = $("<div>", {class: "stb-icon-custom"}).html(\'<label>Or enter custom icon class:</label><input type="text" class="stb-custom-icon-input" placeholder="e.g., fa-solid fa-star" /><button class="button stb-use-custom">Use Custom</button>\');
                    
                    // Create tabs
                    var firstTab = true;
                    $.each(iconLibrary, function(category, icons) {
                        var tab = $("<button>", {
                            class: "stb-icon-tab" + (firstTab ? " active" : ""),
                            "data-category": category,
                            text: category
                        });
                        tabs.append(tab);
                        firstTab = false;
                    });
                    
                    modalContent.append(header, search, tabs, iconGrid, customInput);
                    modal.append(modalContent);
                    $("body").append(modal);
                    
                    // Show icons for first category
                    showIcons(Object.keys(iconLibrary)[0], iconGrid, targetInput, modal);
                    
                    // Tab switching
                    tabs.on("click", ".stb-icon-tab", function() {
                        tabs.find(".stb-icon-tab").removeClass("active");
                        $(this).addClass("active");
                        showIcons($(this).data("category"), iconGrid, targetInput, modal);
                    });
                    
                    // Search functionality
                    search.on("input", function() {
                        var searchTerm = $(this).val().toLowerCase();
                        if (searchTerm === "") {
                            showIcons(tabs.find(".stb-icon-tab.active").data("category"), iconGrid, targetInput, modal);
                        } else {
                            var filteredIcons = [];
                            $.each(iconLibrary, function(category, icons) {
                                $.each(icons, function(i, iconData) {
                                    if (iconData.name.toLowerCase().includes(searchTerm) || iconData.icon.includes(searchTerm)) {
                                        filteredIcons.push(iconData);
                                    }
                                });
                            });
                            iconGrid.empty();
                            $.each(filteredIcons, function(i, iconData) {
                                var iconBox = $("<div>", {class: "stb-icon-box", "data-icon": iconData.icon})
                                    .html(\'<span class="dashicons \' + iconData.icon + \'"></span><span>\' + iconData.name + \'</span>\');
                                iconGrid.append(iconBox);
                            });
                        }
                    });
                    
                    // Custom icon input
                    customInput.find(".stb-use-custom").on("click", function() {
                        var customIcon = customInput.find(".stb-custom-icon-input").val().trim();
                        if (customIcon) {
                            targetInput.val(customIcon);
                            targetInput.siblings(".stb-icon-preview").html(\'<span class="dashicons \' + customIcon + \'"></span>\');
                            modal.remove();
                        }
                    });
                    
                    // Close modal
                    modal.find(".stb-icon-close").on("click", function() {
                        modal.remove();
                    });
                    
                    modal.on("click", function(e) {
                        if ($(e.target).hasClass("stb-icon-modal")) {
                            modal.remove();
                        }
                    });
                    
                    return modal;
                }
                
                function showIcons(category, container, targetInput, modal) {
                    container.empty();
                    var icons = iconLibrary[category];
                    $.each(icons, function(i, iconData) {
                        var iconBox = $("<div>", {class: "stb-icon-box", "data-icon": iconData.icon})
                            .html(\'<span class="dashicons \' + iconData.icon + \'"></span><span>\' + iconData.name + \'</span>\');
                        
                        iconBox.on("click", function() {
                            targetInput.val(iconData.icon);
                            targetInput.siblings(".stb-icon-preview").html(\'<span class="dashicons \' + iconData.icon + \'"></span>\');
                            modal.remove();
                        });
                        
                        container.append(iconBox);
                    });
                }
                
                // Add icon picker button to each icon field
                $(".stb-icon-field input[type=\"text\"]").each(function() {
                    var input = $(this);
                    if (!input.siblings(".stb-icon-preview").length) {
                        var currentIcon = input.val() || "dashicons-star-filled";
                        var preview = $("<span>", {class: "stb-icon-preview"}).html(\'<span class="dashicons \' + currentIcon + \'"></span>\');
                        var button = $("<button>", {type: "button", class: "button stb-icon-picker-btn", text: "Choose Icon"});
                        input.after(button);
                        input.after(preview);
                        
                        button.on("click", function(e) {
                            e.preventDefault();
                            createIconPicker(input);
                        });
                    }
                });
                
                // Helper functions for color conversion
                function hexToRgb(hex) {
                    var result = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex);
                    return result ? {
                        r: parseInt(result[1], 16),
                        g: parseInt(result[2], 16),
                        b: parseInt(result[3], 16)
                    } : null;
                }
                
                function rgbToHex(r, g, b) {
                    return "#" + ((1 << 24) + (r << 16) + (g << 8) + b).toString(16).slice(1);
                }
                
                function rgbToHsl(r, g, b) {
                    r /= 255; g /= 255; b /= 255;
                    var max = Math.max(r, g, b), min = Math.min(r, g, b);
                    var h, s, l = (max + min) / 2;
                    if (max == min) {
                        h = s = 0;
                    } else {
                        var d = max - min;
                        s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
                        switch (max) {
                            case r: h = (g - b) / d + (g < b ? 6 : 0); break;
                            case g: h = (b - r) / d + 2; break;
                            case b: h = (r - g) / d + 4; break;
                        }
                        h /= 6;
                    }
                    return {
                        h: Math.round(h * 360),
                        s: Math.round(s * 100),
                        l: Math.round(l * 100)
                    };
                }
                
                function updateColorDisplay(textInput, format) {
                    var picker = textInput.siblings(".stb-color-picker");
                    var hex = picker.val();
                    
                    if (format === "hex") {
                        textInput.val(hex.toUpperCase());
                    } else if (format === "rgb") {
                        var rgb = hexToRgb(hex);
                        if (rgb) {
                            textInput.val("rgb(" + rgb.r + ", " + rgb.g + ", " + rgb.b + ")");
                        }
                    } else if (format === "hsl") {
                        var rgb = hexToRgb(hex);
                        if (rgb) {
                            var hsl = rgbToHsl(rgb.r, rgb.g, rgb.b);
                            textInput.val("hsl(" + hsl.h + ", " + hsl.s + "%, " + hsl.l + "%)");
                        }
                    }
                }
                
                // Initialize all color fields to show hex by default
                $(".stb-color-format").each(function() {
                    var select = $(this);
                    var targetId = select.data("target");
                    var textInput = $("#" + targetId);
                    
                    // Set to hex if current value is hex format
                    var currentValue = textInput.val().trim();
                    if (currentValue.startsWith("#")) {
                        select.val("hex");
                    } else if (currentValue.startsWith("rgb")) {
                        select.val("rgb");
                    } else if (currentValue.startsWith("hsl")) {
                        select.val("hsl");
                    } else {
                        // Default to hex
                        select.val("hex");
                        updateColorDisplay(textInput, "hex");
                    }
                });
                
                // Handle color picker changes
                $(".stb-color-picker").on("change", function() {
                    var picker = $(this);
                    var targetId = picker.data("target");
                    var textInput = $("#" + targetId);
                    var formatSelect = $(".stb-color-format[data-target=\"" + targetId + "\"]");
                    var format = formatSelect.val() || "hex";
                    
                    updateColorDisplay(textInput, format);
                });
                
                // Handle format selector changes
                $(".stb-color-format").on("change", function() {
                    var select = $(this);
                    var targetId = select.data("target");
                    var textInput = $("#" + targetId);
                    var format = select.val();
                    
                    updateColorDisplay(textInput, format);
                });
                
                // Handle text input changes (convert to hex for picker)
                $(".stb-color-input").on("change blur", function() {
                    var textInput = $(this);
                    var value = textInput.val().trim();
                    var picker = textInput.siblings(".stb-color-picker");
                    
                    if (value.startsWith("#") && /^#[0-9A-Fa-f]{6}$/.test(value)) {
                        picker.val(value);
                    } else if (value.startsWith("rgb")) {
                        var rgb = value.match(/\d+/g);
                        if (rgb && rgb.length >= 3) {
                            var hex = rgbToHex(parseInt(rgb[0]), parseInt(rgb[1]), parseInt(rgb[2]));
                            picker.val(hex);
                        }
                    } else if (value.startsWith("hsl")) {
                        // HSL conversion is complex, so we will keep the picker as is
                        // User can use RGB or Hex for picker sync
                    }
                });
            });
        ');
    }
    
    private function generate_custom_css($options) {
        $position = isset($options['position']) ? $options['position'] : 'right';
        $text_display = isset($options['text_display']) ? $options['text_display'] : 'vertical';
        $font_size_desktop = isset($options['font_size_desktop']) ? $options['font_size_desktop'] : 13;
        $font_size_mobile = isset($options['font_size_mobile']) ? $options['font_size_mobile'] : 10;
        
        $css = "
        .side-tab-buttons-container {
            {$position}: 0;
        }
        
        .side-tab-button .vertical-text {
            font-size: {$font_size_desktop}px;
        }
        ";
        
        // Button 1 styles
        if (isset($options['button1_enabled']) && $options['button1_enabled'] == 1) {
            $b1_width = isset($options['button1_width']) ? $options['button1_width'] : 90;
            $b1_height = isset($options['button1_height']) ? $options['button1_height'] : 120;
            $b1_color = isset($options['button1_color']) ? $options['button1_color'] : '#3b5998';
            $b1_hover = isset($options['button1_hover_color']) ? $options['button1_hover_color'] : '#2d4373';
            $b1_text_color = isset($options['button1_text_color']) ? $options['button1_text_color'] : '#ffffff';
            $b1_hide_mobile = isset($options['button1_hide_mobile']) && $options['button1_hide_mobile'] == 1;
            
            $icon_size1 = min($b1_width, $b1_height) * 0.35;
            
            $css .= "
            .side-tab-button.button-1 {
                width: {$b1_width}px;
                height: {$b1_height}px;
                background-color: {$b1_color};
            }
            
            .side-tab-button.button-1:hover {
                background-color: {$b1_hover};
            }
            
            .side-tab-button.button-1 i,
            .side-tab-button.button-1 .dashicons,
            .side-tab-button.button-1 .vertical-text {
                color: {$b1_text_color};
            }
            
            .side-tab-button.button-1 i {
                font-size: {$icon_size1}px;
            }
            
            .side-tab-button.button-1 .dashicons {
                width: {$icon_size1}px;
                height: {$icon_size1}px;
                font-size: {$icon_size1}px;
            }
            ";
            
            if ($b1_hide_mobile) {
                $css .= "
                @media (max-width: 768px) {
                    .side-tab-button.button-1 {
                        display: none !important;
                    }
                }
                ";
            }
        }
        
        // Button 2 styles
        if (isset($options['button2_enabled']) && $options['button2_enabled'] == 1) {
            $b2_width = isset($options['button2_width']) ? $options['button2_width'] : 90;
            $b2_height = isset($options['button2_height']) ? $options['button2_height'] : 80;
            $b2_color = isset($options['button2_color']) ? $options['button2_color'] : '#dd4b39';
            $b2_hover = isset($options['button2_hover_color']) ? $options['button2_hover_color'] : '#c23321';
            $b2_text_color = isset($options['button2_text_color']) ? $options['button2_text_color'] : '#ffffff';
            $b2_hide_mobile = isset($options['button2_hide_mobile']) && $options['button2_hide_mobile'] == 1;
            
            $icon_size2 = min($b2_width, $b2_height) * 0.35;
            
            $css .= "
            .side-tab-button.button-2 {
                width: {$b2_width}px;
                height: {$b2_height}px;
                background-color: {$b2_color};
            }
            
            .side-tab-button.button-2:hover {
                background-color: {$b2_hover};
            }
            
            .side-tab-button.button-2 i,
            .side-tab-button.button-2 .dashicons,
            .side-tab-button.button-2 .vertical-text {
                color: {$b2_text_color};
            }
            
            .side-tab-button.button-2 i {
                font-size: {$icon_size2}px;
            }
            
            .side-tab-button.button-2 .dashicons {
                width: {$icon_size2}px;
                height: {$icon_size2}px;
                font-size: {$icon_size2}px;
            }
            ";
            
            if ($b2_hide_mobile) {
                $css .= "
                @media (max-width: 768px) {
                    .side-tab-button.button-2 {
                        display: none !important;
                    }
                }
                ";
            }
        }
        
        // Button 3 styles
        if (isset($options['button3_enabled']) && $options['button3_enabled'] == 1) {
            $b3_width = isset($options['button3_width']) ? $options['button3_width'] : 90;
            $b3_height = isset($options['button3_height']) ? $options['button3_height'] : 80;
            $b3_color = isset($options['button3_color']) ? $options['button3_color'] : '#25D366';
            $b3_hover = isset($options['button3_hover_color']) ? $options['button3_hover_color'] : '#1DA851';
            $b3_text_color = isset($options['button3_text_color']) ? $options['button3_text_color'] : '#ffffff';
            $b3_hide_mobile = isset($options['button3_hide_mobile']) && $options['button3_hide_mobile'] == 1;
            
            $icon_size3 = min($b3_width, $b3_height) * 0.35;
            
            $css .= "
            .side-tab-button.button-3 {
                width: {$b3_width}px;
                height: {$b3_height}px;
                background-color: {$b3_color};
            }
            
            .side-tab-button.button-3:hover {
                background-color: {$b3_hover};
            }
            
            .side-tab-button.button-3 i,
            .side-tab-button.button-3 .dashicons,
            .side-tab-button.button-3 .vertical-text {
                color: {$b3_text_color};
            }
            
            .side-tab-button.button-3 i {
                font-size: {$icon_size3}px;
            }
            
            .side-tab-button.button-3 .dashicons {
                width: {$icon_size3}px;
                height: {$icon_size3}px;
                font-size: {$icon_size3}px;
            }
            ";
            
            if ($b3_hide_mobile) {
                $css .= "
                @media (max-width: 768px) {
                    .side-tab-button.button-3 {
                        display: none !important;
                    }
                }
                ";
            }
        }
        
        // Handle text display modes
        if ($text_display === 'vertical' || $text_display === 'both') {
            $css .= "
            .side-tab-button .vertical-text {
                display: block !important;
            }
            .side-tab-button .button-content {
                flex-direction: column;
                gap: 6px;
            }
            ";
        } else {
            $css .= "
            .side-tab-button .vertical-text {
                display: none !important;
            }
            ";
        }
        
        if ($text_display === 'hover') {
            $css .= "
            .side-tab-button .tooltip {
                display: block;
            }
            ";
        } else if ($text_display === 'vertical') {
            $css .= "
            .side-tab-button .tooltip {
                display: none !important;
            }
            ";
        }
        
        if ($position === 'left') {
            $css .= "
            .side-tab-button .tooltip {
                left: 100%;
                right: auto;
                margin-left: 10px;
                margin-right: 0;
            }
            
            .side-tab-button .tooltip::after {
                right: auto;
                left: -8px;
                border-color: transparent rgba(0, 0, 0, 0.8) transparent transparent;
            }
            ";
        }
        
        // Mobile font size
        $css .= "
        @media (max-width: 768px) {
            .side-tab-button .vertical-text {
                font-size: {$font_size_mobile}px !important;
            }
        }
        ";
        
        return $css;
    }
    
    private function should_display_buttons() {
        $options = get_option('side_tab_buttons_options');
        
        // Check excluded pages
        if (is_page()) {
            $page_id = get_the_ID();
            $excluded_pages = isset($options['exclude_pages']) ? $options['exclude_pages'] : array();
            if (in_array($page_id, $excluded_pages)) {
                return false;
            }
        }
        
        // Check excluded posts
        if (is_single()) {
            $post_id = get_the_ID();
            $excluded_posts = isset($options['exclude_posts']) ? $options['exclude_posts'] : array();
            if (in_array($post_id, $excluded_posts)) {
                return false;
            }
        }
        
        // Check URL patterns
        $exclude_patterns = isset($options['exclude_by_url']) ? $options['exclude_by_url'] : '';
        if (!empty($exclude_patterns)) {
            $current_url = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
            if (empty($current_url)) {
                return true;
            }
            
            $patterns = array_filter(array_map('trim', explode("\n", $exclude_patterns)));
            
            foreach ($patterns as $pattern) {
                // Remove leading/trailing slashes for consistent matching
                $pattern = trim($pattern, '/');
                if (!empty($pattern) && strpos($current_url, $pattern) !== false) {
                    return false;
                }
            }
        }
        
        return true;
    }
    
    public function render_buttons() {
        // Check if buttons should be displayed on this page
        if (!$this->should_display_buttons()) {
            return;
        }
        
        $options = get_option('side_tab_buttons_options');
        
        $button1_enabled = isset($options['button1_enabled']) && $options['button1_enabled'] == 1;
        $button2_enabled = isset($options['button2_enabled']) && $options['button2_enabled'] == 1;
        $button3_enabled = isset($options['button3_enabled']) && $options['button3_enabled'] == 1;
        $text_display = isset($options['text_display']) ? $options['text_display'] : 'vertical';
        
        if (!$button1_enabled && !$button2_enabled && !$button3_enabled) {
            return;
        }
        
        ?>
        <div class="side-tab-buttons-container">
            <?php if ($button1_enabled): 
                $button1_link = isset($options['button1_link']) ? $options['button1_link'] : '#';
                $button1_icon = isset($options['button1_icon']) ? $options['button1_icon'] : 'dashicons-phone';
                $button1_text = isset($options['button1_text']) ? $options['button1_text'] : 'Call Us';
                $icon_class = strpos($button1_icon, 'dashicons') !== false ? 'dashicons ' . $button1_icon : '';
                $fa_class = strpos($button1_icon, 'fa-') !== false ? $button1_icon : '';
            ?>
            <a href="<?php echo esc_url($button1_link); ?>" class="side-tab-button button-1" target="_blank" rel="noopener noreferrer">
                <div class="button-content">
                    <div class="button-icon">
                        <?php if ($icon_class): ?>
                            <span class="<?php echo esc_attr($icon_class); ?>"></span>
                        <?php elseif ($fa_class): ?>
                            <i class="<?php echo esc_attr($fa_class); ?>"></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($text_display === 'vertical' || $text_display === 'both'): ?>
                        <span class="vertical-text"><?php echo esc_html($button1_text); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($text_display === 'hover' || $text_display === 'both'): ?>
                    <span class="tooltip"><?php echo esc_html($button1_text); ?></span>
                <?php endif; ?>
            </a>
            <?php endif; ?>
            
            <?php if ($button2_enabled): 
                $button2_link = isset($options['button2_link']) ? $options['button2_link'] : '#';
                $button2_icon = isset($options['button2_icon']) ? $options['button2_icon'] : 'dashicons-email';
                $button2_text = isset($options['button2_text']) ? $options['button2_text'] : 'Email Us';
                $icon_class = strpos($button2_icon, 'dashicons') !== false ? 'dashicons ' . $button2_icon : '';
                $fa_class = strpos($button2_icon, 'fa-') !== false ? $button2_icon : '';
            ?>
            <a href="<?php echo esc_url($button2_link); ?>" class="side-tab-button button-2" target="_blank" rel="noopener noreferrer">
                <div class="button-content">
                    <div class="button-icon">
                        <?php if ($icon_class): ?>
                            <span class="<?php echo esc_attr($icon_class); ?>"></span>
                        <?php elseif ($fa_class): ?>
                            <i class="<?php echo esc_attr($fa_class); ?>"></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($text_display === 'vertical' || $text_display === 'both'): ?>
                        <span class="vertical-text"><?php echo esc_html($button2_text); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($text_display === 'hover' || $text_display === 'both'): ?>
                    <span class="tooltip"><?php echo esc_html($button2_text); ?></span>
                <?php endif; ?>
            </a>
            <?php endif; ?>
            
            <?php if ($button3_enabled): 
                $button3_link = isset($options['button3_link']) ? $options['button3_link'] : '#';
                $button3_icon = isset($options['button3_icon']) ? $options['button3_icon'] : 'dashicons-location';
                $button3_text = isset($options['button3_text']) ? $options['button3_text'] : 'Location';
                $icon_class = strpos($button3_icon, 'dashicons') !== false ? 'dashicons ' . $button3_icon : '';
                $fa_class = strpos($button3_icon, 'fa-') !== false ? $button3_icon : '';
            ?>
            <a href="<?php echo esc_url($button3_link); ?>" class="side-tab-button button-3" target="_blank" rel="noopener noreferrer">
                <div class="button-content">
                    <div class="button-icon">
                        <?php if ($icon_class): ?>
                            <span class="<?php echo esc_attr($icon_class); ?>"></span>
                        <?php elseif ($fa_class): ?>
                            <i class="<?php echo esc_attr($fa_class); ?>"></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($text_display === 'vertical' || $text_display === 'both'): ?>
                        <span class="vertical-text"><?php echo esc_html($button3_text); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($text_display === 'hover' || $text_display === 'both'): ?>
                    <span class="tooltip"><?php echo esc_html($button3_text); ?></span>
                <?php endif; ?>
            </a>
            <?php endif; ?>
        </div>
        <?php
    }
}

// Initialize the plugin
if (class_exists('SideTabButtons')) {
    $side_tab_buttons = new SideTabButtons();
}

// Activation hook - set default options
register_activation_hook(__FILE__, 'side_tab_buttons_activate');
function side_tab_buttons_activate() {
    $default_options = array(
        'position' => 'right',
        'text_display' => 'vertical',
        'font_size_desktop' => 13,
        'font_size_mobile' => 10,
        'exclude_pages' => array(),
        'exclude_posts' => array(),
        'exclude_by_url' => '',
        'button1_enabled' => 1,
        'button1_width' => 90,
        'button1_height' => 120,
        'button1_hide_mobile' => 0,
        'button1_icon' => 'dashicons-phone',
        'button1_color' => '#3b5998',
        'button1_hover_color' => '#2d4373',
        'button1_text_color' => '#ffffff',
        'button1_link' => 'tel:+1234567890',
        'button1_text' => 'Call Us',
        'button2_enabled' => 1,
        'button2_width' => 90,
        'button2_height' => 80,
        'button2_hide_mobile' => 0,
        'button2_icon' => 'dashicons-email',
        'button2_color' => '#dd4b39',
        'button2_hover_color' => '#c23321',
        'button2_text_color' => '#ffffff',
        'button2_link' => 'mailto:info@example.com',
        'button2_text' => 'Email Us',
        'button3_enabled' => 0,
        'button3_width' => 90,
        'button3_height' => 80,
        'button3_hide_mobile' => 0,
        'button3_icon' => 'dashicons-location',
        'button3_color' => '#25D366',
        'button3_hover_color' => '#1DA851',
        'button3_text_color' => '#ffffff',
        'button3_link' => 'https://maps.google.com',
        'button3_text' => 'Location',
    );
    
    add_option('side_tab_buttons_options', $default_options);
}
