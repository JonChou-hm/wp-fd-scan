<?php

/**
 * Plugin Name: PI Accessibility Toolbar
 * Description: Pasek narzędzi ułatwiający dostępność strony.
 * Version: 1.1
 * Author: Plugin Isle
 * Text Domain: pi-accessibility-toolbar
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (! defined('ABSPATH')) exit;


add_action('wp_enqueue_scripts', 'a11y_toolbar_assets');
function a11y_toolbar_assets()
{

    wp_enqueue_style('a11y-google-fonts', 'https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200', array(), '1.1');

    wp_enqueue_style('pi-a11y-style', plugins_url('assets/css/style.css', __FILE__), array(), '1.1');

    $bg     = get_option('a11y_bg_color', '#ffffff');
    $text   = get_option('a11y_text_color', '#555555');
    $accent = get_option('a11y_accent_color', '#2563eb');

    $custom_css = "
        #a11y-main-container { background-color: " . esc_attr($bg) . " !important; }
        #a11y-main-container .a11y-label { color: " . esc_attr($text) . " !important; }
        #a11y-main-container .a11y-btn.active { 
            background-color: " . esc_attr($accent) . " !important; 
            border-color: " . esc_attr($accent) . " !important;
            color: #ffffff !important; 
        }
        #a11y-main-container span[id$='-val'] { color: " . esc_attr($accent) . " !important; }
        #a11y-main-container .a11y-group:not(:last-child)::after {
            background-color: " . esc_attr($text) . " !important;
            opacity: 0.2;
        }
    ";

    if (is_admin_bar_showing()) {
        $custom_css .= "
            #wpadminbar { --fontSize: 13px !important; font-size: 13px !important; height: 32px !important; }
            #wpadminbar * { letter-spacing: normal !important; font-size: 13px !important; line-height: 2.46 !important; }
        ";
    }

    wp_add_inline_style('a11y-custom-style', $custom_css);

    wp_enqueue_script('a11y-custom-script', plugin_dir_url(__FILE__) . 'assets/js/script.js', array('jquery'), '1.1', true);
}


add_action('wp_body_open', 'a11y_render_custom_toolbar');
function a11y_render_custom_toolbar()
{
?>
    <div id="a11y-main-container" class="translation-ignore" data-no-translation>

        <div class="a11y-group">
            <?php if (get_option('a11y_show_label_contrast', '1') == '1') : ?>
                <span class="a11y-label"><?php esc_html_e('Contrast', 'pi-accessibility-toolbar'); ?></span>
            <?php endif; ?>

            <?php
            $contrast_btns = [
                'a11y_show_invert' => ['action' => 'invert', 'icon' => 'contrast', 'tip' => 'Invert Colors'],
                'a11y_show_monochrome' => ['action' => 'monochrome', 'icon' => 'monochrome_photos', 'tip' => 'Monochrome'],
                'a11y_show_darkcontrast' => ['action' => 'dark-contrast', 'icon' => 'dark_mode', 'tip' => 'Dark Contrast'],
                'a11y_show_lightcontrast' => ['action' => 'light-contrast', 'icon' => 'light_mode', 'tip' => 'Light Contrast'],
                'a11y_show_lowsat' => ['action' => 'low-sat', 'icon' => 'filter_drama', 'tip' => 'Low Saturation'],
                'a11y_show_highsat' => ['action' => 'high-sat', 'icon' => 'filter_vintage', 'tip' => 'High Saturation']
            ];

            foreach ($contrast_btns as $key => $btn) :
                if (get_option($key) == '1') : ?>
                    <div class="a11y-item-wrapper" data-tooltip="<?php echo esc_attr($btn['tip']); ?>">
                        <button class="a11y-btn" data-action="<?php echo esc_attr($btn['action']); ?>">
                            <span class="material-symbols-outlined a11y-icon"><?php echo esc_html($btn['icon']); ?></span>
                        </button>
                    </div>
            <?php endif;
            endforeach; ?>
        </div>

        <div class="a11y-group">
            <?php if (get_option('a11y_show_label_text', '1') == '1') : ?>
                <span class="a11y-label"><?php esc_html_e('Text', 'pi-accessibility-toolbar'); ?></span>
            <?php endif; ?>

            <?php
            $text_btns = [
                'a11y_show_readmode' => ['action' => 'read-mode', 'icon' => 'menu_book', 'tip' => 'Read Mode'],
                'a11y_show_highlightlinks' => ['action' => 'highlight-links', 'icon' => 'highlight', 'tip' => 'Highlight Links'],
                'a11y_show_readablefont' => ['action' => 'readable-font', 'icon' => 'format_size', 'tip' => 'Readable Font']
            ];

            foreach ($text_btns as $key => $btn) :
                if (get_option($key) == '1') : ?>
                    <div class="a11y-item-wrapper" data-tooltip="<?php echo esc_attr($btn['tip']); ?>">
                        <button class="a11y-btn" data-action="<?php echo esc_attr($btn['action']); ?>">
                            <span class="material-symbols-outlined a11y-icon"><?php echo esc_html($btn['icon']); ?></span>
                        </button>
                    </div>
            <?php endif;
            endforeach; ?>
        </div>

        <?php if (get_option('a11y_show_scaling') == '1') : ?>
            <div class="a11y-group">
                <?php if (get_option('a11y_show_label_scaling', '1') == '1') : ?>
                    <span class="a11y-label">Scaling</span>
                <?php endif; ?>

                <div class="a11y-controls-wrapper a11y-dynamic-group" id="group-scaling" data-tooltip="Scaling: <?php echo esc_attr(get_option('a11y_current_scaling', '100%')); ?>">
                    <button id="a11y-zoom-out" class="a11y-btn"><span class="material-symbols-outlined">remove</span></button>
                    <span class="material-symbols-outlined a11y-icon">zoom_in</span>
                    <button id="a11y-zoom-in" class="a11y-btn"><span class="material-symbols-outlined">add</span></button>
                </div>
            </div>
        <?php endif; ?>

        <?php
        $sliders = [
            'fontsize' => ['opt' => 'a11y_show_fontsize', 'btn_in' => 'a11y-fs-in', 'btn_out' => 'a11y-fs-out', 'label' => 'Font size', 'icon' => 'text_increase'],
            'lineheight' => ['opt' => 'a11y_show_lineheight', 'btn_in' => 'a11y-lh-in', 'btn_out' => 'a11y-lh-out', 'label' => 'Line Height', 'icon' => 'line_weight'],
            'letterspacing' => ['opt' => 'a11y_show_letterspacing', 'btn_in' => 'a11y-ls-in', 'btn_out' => 'a11y-ls-out', 'label' => 'Letter Spacing', 'icon' => 'format_letter_spacing'],
        ];

        foreach ($sliders as $id => $s) :
            if (get_option($s['opt']) == '1') : ?>
                <div class="a11y-group">
                    <div class="a11y-controls-wrapper a11y-dynamic-group" id="group-<?php echo esc_attr($id); ?>">
                        <button id="<?php echo esc_attr($s['btn_out']); ?>" class="a11y-btn"><span class="material-symbols-outlined">remove</span></button>
                        <span class="material-symbols-outlined a11y-icon"><?php echo esc_html($s['icon']); ?></span>
                        <button id="<?php echo esc_attr($s['btn_in']); ?>" class="a11y-btn"><span class="material-symbols-outlined">add</span></button>
                    </div>
                </div>
        <?php endif;
        endforeach; ?>

        <div class="a11y-group">
            <?php if (get_option('a11y_show_migam') == '1') : ?>
                <div class="a11y-item-wrapper" data-tooltip="Migam">
                    <a href="<?php echo esc_url(get_option('a11y_migam_link', '#')); ?>" target="_blank" class="a11y-btn"><span class="material-symbols-outlined">sign_language</span></a>
                </div>
            <?php endif; ?>

            <?php if (get_option('a11y_show_phone') == '1') : ?>
                <div class="a11y-item-wrapper" data-tooltip="Zadzwoń do nas">
                    <a href="tel:<?php echo esc_attr(str_replace(' ', '', get_option('a11y_phone_number', ''))); ?>" class="a11y-btn">
                        <span class="material-symbols-outlined a11y-icon">phone_enabled</span>
                    </a>
                </div>
            <?php endif; ?>

            <div class="a11y-item-wrapper" data-tooltip="Reset">
                <button class="a11y-btn" id="a11y-master-reset"><span class="material-symbols-outlined">restart_alt</span></button>
            </div>
        </div>
    </div>
<?php
}


add_action('admin_menu', 'a11y_toolbar_settings_menu');
function a11y_toolbar_settings_menu()
{
    add_options_page('A11y Toolbar', 'A11y Toolbar', 'manage_options', 'a11y-toolbar-settings', 'a11y_toolbar_settings_page');
}

function a11y_toolbar_settings_page()
{
?>
    <div class="wrap">
        <h1>Settings</h1>
        <form method="post" action="options.php">
            <?php settings_fields('a11y_toolbar_group'); ?>

            <h2 class="title">Toolbar Color Scheme</h2>
            <table class="form-table">
                <tr>
                    <th scope="row">Panel background color</th>
                    <td><input type="text" name="a11y_bg_color" value="<?php echo esc_attr(get_option('a11y_bg_color', '#ffffff')); ?>" class="a11y-color-field" /></td>
                </tr>
                <tr>
                    <th scope="row">Text color (labels)</th>
                    <td><input type="text" name="a11y_text_color" value="<?php echo esc_attr(get_option('a11y_text_color', '#555555')); ?>" class="a11y-color-field" /></td>
                </tr>
                <tr>
                    <th scope="row">Accent color (active/hover)</th>
                    <td><input type="text" name="a11y_accent_color" value="<?php echo esc_attr(get_option('a11y_accent_color', '#2563eb')); ?>" class="a11y-color-field" /></td>
                </tr>
            </table>

            <h2 class="title">Labels and tools</h2>
            <table class="form-table">
                <?php
                $all_options = [
                    'a11y_show_label_contrast' => 'Label "Contrast"',
                    'a11y_show_invert'         => 'Tool: Invert Colors',
                    'a11y_show_monochrome'     => 'Tool: Monochrome',
                    'a11y_show_darkcontrast'   => 'Tool: Dark Contrast',
                    'a11y_show_lightcontrast'  => 'Tool: Light Contrast',
                    'a11y_show_lowsat'         => 'Tool: Low Saturation',
                    'a11y_show_highsat'        => 'Tool: High Saturation',
                    'hr_1'                     => '',
                    'a11y_show_label_text'     => 'Label "Text"',
                    'a11y_show_readmode'       => 'Tool: Reading Mode',
                    'a11y_show_highlightlinks' => 'Tool: Highlight Links',
                    'a11y_show_readablefont'   => 'Tool: Readable Font',
                    'hr_2'                     => '',
                    'a11y_show_label_scaling'  => 'Tool: Readable Font',
                    'a11y_show_scaling'        => 'Tool: View Scaling',
                    'a11y_show_fontsize'       => 'Tool: Font Size',
                    'a11y_show_lineheight'     => 'Tool: Line Height',
                    'a11y_show_letterspacing'  => 'Tool: Letter Spacing',
                    'hr_3'                     => '',
                    'a11y_show_migam'          => 'Sign Language Button',
                    'a11y_show_phone'          => 'Phone Button'
                ];

                foreach ($all_options as $id => $label) :
                    if (strpos($id, 'hr_') === 0) : echo '<tr><td colspan="2"><hr></td></tr>';
                        continue;
                    endif;
                ?>
                    <tr>
                        <th scope="row"><?php echo esc_html($label); ?></th>
                        <td>
                            <label class="a11y-switch">
                                <input type="checkbox" name="<?php echo esc_attr($id); ?>" value="1" <?php checked(get_option($id, '1'), '1'); ?>>
                                <span class="a11y-slider"></span>
                            </label>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <tr>
                    <th scope="row">Link to translator/th>
                    <td><input type="url" name="a11y_migam_link" value="<?php echo esc_url(get_option('a11y_migam_link', '#')); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th scope="row">Phone number</th>
                    <td><input type="text" name="a11y_phone_number" value="<?php echo esc_attr(get_option('a11y_phone_number', '')); ?>" class="regular-text" /></td>
                </tr>
            </table>

            <?php submit_button(); ?>
        </form>
    </div>
<?php
}


add_action('admin_enqueue_scripts', function ($hook) {
    if ('settings_page_a11y-toolbar-settings' !== $hook) return;

    wp_enqueue_style('wp-color-picker');
    wp_enqueue_script('a11y-admin-js', plugins_url('assets/js/script.js', __FILE__), array('jquery', 'wp-color-picker'), '1.1', true);

    $admin_css = "
        .a11y-switch { position: relative; display: inline-block; width: 46px; height: 24px; }
        .a11y-switch input { opacity: 0; width: 0; height: 0; }
        .a11y-slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .3s; border-radius: 34px; }
        .a11y-slider:before { position: absolute; content: ''; height: 18px; width: 18px; left: 3px; bottom: 3px; background-color: white; transition: .3s; border-radius: 50%; }
        input:checked + .a11y-slider { background-color: #2563eb; }
        input:checked + .a11y-slider:before { transform: translateX(22px); }
    ";
    wp_add_inline_style('wp-color-picker', $admin_css);

    wp_add_inline_script('a11y-admin-js', 'jQuery(document).ready(function($){ $(".a11y-color-field").wpColorPicker(); });');
});
