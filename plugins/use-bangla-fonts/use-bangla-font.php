<?php

/**
 * Plugin Name: Use Bangla Fonts
 * Description: Bangla Font Collection for Gutenberg.
 * Author: osmansorkar
 * Author URI: http://fb.me/osmansorkar
 * Version: 2.0.0
 * License: GPL2+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.txt
 *
 * @package Bangla Font Gutenberg
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Registers the block using the metadata loaded from the `block.json` file.
 * Behind the scenes, it registers also all assets so they can be enqueued
 * through the block editor in the corresponding context.
 *
 * @see https://developer.wordpress.org/reference/functions/register_block_type/
 */
function user_bangla_font_init()
{
    register_block_type(__DIR__ . '/build');
}
add_action('init', 'user_bangla_font_init');

class Use_Bangla_Fonts_Settings
{
    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_custom_fonts_style']);
        add_action('wp_ajax_delete_custom_font', [$this, 'delete_custom_font']);
        add_action('wp_ajax_nopriv_delete_custom_font', [$this, 'delete_custom_font']);
        add_action('admin_init', [$this, 'add_custom_editor_styles']);
    }

    public function add_custom_editor_styles()
    {
        $custom_fonts_data = $this->get_custom_fonts_upload_dir();
        $custom_fonts_style_path = $custom_fonts_data['path'] . '/style.css';
        $custom_fonts_style_url = $custom_fonts_data['url'] . '/style.css';

        if (file_exists($custom_fonts_style_path)) {
            add_editor_style($custom_fonts_style_url);
        }
    }

    public function add_admin_menu()
    {
        add_options_page(
            __('Use Bangla Fonts Settings', 'use-bangla-fonts'),
            __('Use Bangla Fonts', 'use-bangla-fonts'),
            'manage_options',
            'use-bangla-fonts-settings',
            [$this, 'render_settings_page']
        );
    }

    public function register_settings()
    {
        register_setting('use_bangla_fonts_options', 'use_bangla_fonts_options', [$this, 'sanitize_options']);

        add_settings_section(
            'use_bangla_fonts_main_section',
            __('Font Settings', 'use-bangla-fonts'),
            null,
            'use-bangla-fonts-settings'
        );

        add_settings_field(
            'enabled_fonts',
            __('Enable Fonts', 'use-bangla-fonts'),
            [$this, 'render_enabled_fonts_field'],
            'use-bangla-fonts-settings',
            'use_bangla_fonts_main_section'
        );

        add_settings_field(
            'custom_css',
            __('Custom CSS for Website Frontend', 'use-bangla-fonts'),
            [$this, 'render_custom_css_field'],
            'use-bangla-fonts-settings',
            'use_bangla_fonts_main_section'
        );

        add_settings_field(
            'font_zip_upload',
            __('Upload Font Zip', 'use-bangla-fonts'),
            [$this, 'render_font_zip_upload_field'],
            'use-bangla-fonts-settings',
            'use_bangla_fonts_main_section'
        );
    }

    public function sanitize_options($input)
    {
        $options = get_option('use_bangla_fonts_options');
        if (!is_array($options)) {
            $options = [];
        }



        if (isset($_FILES['font_zip']) && $_FILES['font_zip']['error'] === UPLOAD_ERR_OK) {
            $this->handle_font_zip_upload($_FILES['font_zip']);
        }

        if (isset($input['custom_css'])) {
            $options['custom_css'] = $input['custom_css'];
        }

        if (isset($input['enabled_fonts'])) {
            $options['enabled_fonts'] = $input['enabled_fonts'];
        } else {
            $options['enabled_fonts'] = [];
        }

        return $options;
    }

    public function render_settings_page()
    {
?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <form action="options.php" method="post" enctype="multipart/form-data">
                <?php settings_fields('use_bangla_fonts_options'); ?>
                <div class="use-bangla-fonts-settings-container">
                    <div class="use-bangla-fonts-section-wrapper">
                        <h2><?php _e('Font Settings', 'use-bangla-fonts'); ?></h2>
                        <div class="use-bangla-fonts-field-group">
                            <label for="enabled_fonts"><?php _e('Enable Fonts', 'use-bangla-fonts'); ?></label>
                            <div class="use-bangla-fonts-field-content">
                                <?php $this->render_enabled_fonts_field(); ?>
                            </div>
                        </div>
                        <div class="use-bangla-fonts-field-group">
                            <label for="custom_css"><?php _e('Custom CSS', 'use-bangla-fonts'); ?></label>
                            <div class="use-bangla-fonts-field-content">
                                <?php $this->render_custom_css_field(); ?>
                            </div>
                        </div>
                        <div class="use-bangla-fonts-field-group">
                            <label for="font_zip_upload"><?php _e('Upload Font Zip', 'use-bangla-fonts'); ?></label>
                            <div class="use-bangla-fonts-field-content">
                                <?php $this->render_font_zip_upload_field(); ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="use-bangla-fonts-submit-button">
                    <?php submit_button(); ?>
                </div>
            </form>
        </div>
<?php
    }

    public function render_custom_css_field()
    {
        $options = get_option('use_bangla_fonts_options');
        $custom_css = $options['custom_css'] ?? '';
        echo '<div class="use-bangla-fonts-css-section">';
        echo '<textarea name="use_bangla_fonts_options[custom_css]" id="use_bangla_fonts_options-custom_css" rows="10" cols="50" class="large-text code">' . esc_textarea($custom_css) . '</textarea>';
        echo '<p class="description">' . __('You can use any of the listed fonts as your website\'s main font. Please check the example below on how to add any font as the default website font. This custom CSS will be applied to the entire frontend of your website.', 'use-bangla-fonts') . '</p>';
        echo '<p class="description">' . __('Example: ', 'use-bangla-fonts') . '<code>body { font-family: "Font Name"; }</code></p>';
        echo '</div>';
    }

    public function render_enabled_fonts_field()
    {
        $options = get_option('use_bangla_fonts_options');
        $enabled_fonts = $options['enabled_fonts'] ?? [];
        $default_fonts = [
            'adorsholipi' => 'Adorsholipi',
            'aponalohit' => 'AponaLohit',
            'bangla' => 'Bangla',
            'bensen' => 'BenSen',
            'charuchandan3d' => 'CharuChandan3D',
            'charuchandanhardstroke' => 'CharuChandanHardStroke',
            'ekusheylohit' => 'EkusheyLohit',
            'kalpurush' => 'Kalpurush',
            'mukti' => 'Mukti',
            'siyamrupali' => 'SiyamRupali',
            'solaimanlipi' => 'SolaimanLipi',
        ];

        echo '<div class="use-bangla-fonts-font-list">';
        echo '<h3>' . __('Default Fonts', 'use-bangla-fonts') . '</h3>';
        echo '<div class="font-items-grid">';
        foreach ($default_fonts as $value => $label) {
            $checked = in_array($value, $enabled_fonts) ? 'checked' : '';
            echo "<label class=\"font-item\"><input type='checkbox' name='use_bangla_fonts_options[enabled_fonts][]' value='{$value}' {$checked}> {$label}</label>";
        }
        echo '</div>';

        echo '<h3>' . __('Custom Uploaded Fonts', 'use-bangla-fonts') . '</h3>';
        echo '<div class="font-items-grid">';
        $custom_fonts_data = $this->get_custom_fonts_upload_dir();
        $custom_fonts_dir = $custom_fonts_data['path'];
        if (file_exists($custom_fonts_dir) && is_dir($custom_fonts_dir)) {
            $scanned_dirs = scandir($custom_fonts_dir);
            foreach ($scanned_dirs as $dir) {
                if ($dir !== '.' && $dir !== '..' && is_dir($custom_fonts_dir . '/' . $dir)) {
                    $value = sanitize_title($dir);
                    $label = $dir;
                    $checked = in_array($value, $enabled_fonts) ? 'checked' : '';
                    echo "<label class=\"font-item\"><input type='checkbox' name='use_bangla_fonts_options[enabled_fonts][]' value='{$value}' {$checked}> {$label} <span class=\"font-sample\" style=\"font-family:{$label}\"> বাংলা ফন্ট বাছাই </span> <button type='button' class='delete-custom-font' data-font-name='{$dir}'>" . __('Delete', 'use-bangla-fonts') . "</button></label>";
                }
            }
        } else {
            echo '<p>' . __('No custom fonts uploaded yet.', 'use-bangla-fonts') . '</p>';
        }
        echo '</div>';
        echo '</div>';
    }

    public function delete_custom_font()
    {
        check_ajax_referer('use_bangla_fonts_nonce', 'security');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied.');
        }

        $font_name = sanitize_text_field($_POST['font_name']);
        if (empty($font_name)) {
            wp_send_json_error('Font name is missing.');
        }

        $plugin_dir = plugin_dir_path(__FILE__);
        $custom_fonts_data = $this->get_custom_fonts_upload_dir();
        $font_dir_path = $custom_fonts_data['path'] . '/' . $font_name;

        if (file_exists($font_dir_path) && is_dir($font_dir_path)) {
            $this->rrmdir($font_dir_path); // Recursively remove directory
            $this->generate_combined_css();
            wp_send_json_success('Font deleted successfully.');
        } else {
            wp_send_json_error('Font directory not found.');
        }
    }

    private function rrmdir($dir)
    {
        if (is_dir($dir)) {
            $objects = scandir($dir);
            foreach ($objects as $object) {
                if ($object != "." && $object != "..") {
                    if (is_dir($dir . DIRECTORY_SEPARATOR . $object) && !is_link($dir . DIRECTORY_SEPARATOR . $object)) {
                        $this->rrmdir($dir . DIRECTORY_SEPARATOR . $object);
                    } else {
                        unlink($dir . DIRECTORY_SEPARATOR . $object);
                    }
                }
            }
            rmdir($dir);
        }
    }

    /**
     * Returns the path and URL to the custom fonts upload directory.
     * @return array {
     *     @type string $path The absolute path to the directory.
     *     @type string $url The URL to the directory.
     * }
     */
    private function get_custom_fonts_upload_dir()
    {
        $upload_dir = wp_upload_dir();
        $custom_fonts_base = 'use-bangla-fonts-custom-fonts';
        return [
            'path' => trailingslashit($upload_dir['basedir']) . $custom_fonts_base,
            'url'  => trailingslashit(trailingslashit($upload_dir['baseurl']) . $custom_fonts_base),
        ];
    }



    public function render_font_zip_upload_field()
    {
        echo '<div class="use-bangla-fonts-upload-field">';
        echo '<input type="file" name="font_zip" accept=".zip">';
        echo '<p class="description">' . __('Download sample font zip: ', 'use-bangla-fonts') . '<a href="' . plugin_dir_url(__FILE__) . 'sample/SolaimanLipi.zip" target="_blank">SolaimanLipi.zip</a></p>';
        echo '<p class="description">' . __('Want to Use font by Import : ', 'use-bangla-fonts') . '</p>';
        echo '<code class="description">' . __('@import url(\'https://cdn.rawgit.com/sh4hids/bangla-web-fonts/durbar/stylesheet.css\');', 'use-bangla-fonts') . '</code>';
        echo '<p class="description">' . __('Check this sample font zip: ', 'use-bangla-fonts') . '<a href="' . plugin_dir_url(__FILE__) . 'sample/Durbar.zip" target="_blank">Durbar.zip</a></p>';
        echo '<p class="description">' . __('Web Font Generator: ', 'use-bangla-fonts') . '<a href="https://www.fontsquirrel.com/tools/webfont-generator" target="_blank">fontsquirrel</a></p>';
        echo '</div>';
    }



    private function handle_font_zip_upload($file)
    {


        if (!class_exists('ZipArchive')) {
            return;
        }

        $custom_fonts_data = $this->get_custom_fonts_upload_dir();
        $custom_fonts_dir = $custom_fonts_data['path'];

        if (!file_exists($custom_fonts_dir)) {
            if (!wp_mkdir_p($custom_fonts_dir)) {
                wp_die('Error: Could not create custom fonts directory.');
                return;
            }
        }

        $zip = new ZipArchive;
        $tmp_file_path = $file['tmp_name'];

        $open_result = $zip->open($tmp_file_path);
        if ($open_result === TRUE) {
            // Define disallowed extensions
            $disallowed_extensions = [
                'php',
                'php3',
                'php4',
                'php5',
                'phtml',
                'exe',
                'js',
                'sh',
                'bat',
                'cmd',
                'vbs',
                'cgi',
                'pl',
                'py',
                'rb',
                'asp',
                'aspx',
                'jsp',
                'jar',
                'phar'
            ];

            // Check each file in the zip for disallowed extensions
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry_name = $zip->getNameIndex($i);
                $file_extension = pathinfo($entry_name, PATHINFO_EXTENSION);
                if (in_array(strtolower($file_extension), $disallowed_extensions)) {
                    $zip->close();
                    wp_die('Security error: Uploaded zip contains disallowed file types.');
                    return;
                }
            }

            // Find the root directory inside the zip
            $font_name = '';
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry_name = $zip->getNameIndex($i);
                $parts = explode('/', $entry_name);
                if (!empty($parts[0]) && $parts[0] !== '__MACOSX') { // Ignore __MACOSX directory
                    $font_name = $parts[0];
                    break;
                }
            }

            if (empty($font_name)) {
                $zip->close();
                return;
            }

            // Extract directly to custom_fonts_dir, the zip's root directory will become the font's folder
            if ($zip->extractTo($custom_fonts_dir)) {
                $zip->close();
                $this->generate_combined_css();
            } else {
                $zip->close();
            }
        } else {
            // Detailed error codes: http://php.net/manual/en/ziparchive.open.php
            switch ($open_result) {
                case ZipArchive::ER_EXISTS:
                    break;
                case ZipArchive::ER_INCONS:
                    break;
                case ZipArchive::ER_INVAL:
                    break;
                case ZipArchive::ER_MEMORY:
                    break;
                case ZipArchive::ER_NOENT:
                    break;
                case ZipArchive::ER_NOZIP:
                    break;
                case ZipArchive::ER_OPEN:
                    break;
                case ZipArchive::ER_READ:
                    break;
                case ZipArchive::ER_SEEK:
                    break;
                default:
                    break;
            }
        }
    }

    private function generate_combined_css()
    {
        $custom_fonts_data = $this->get_custom_fonts_upload_dir();
        $custom_fonts_dir = $custom_fonts_data['path'];
        $custom_fonts_url = $custom_fonts_data['url'];

        $combined_css_path = $custom_fonts_dir . '/style.css';
        $all_css = '';

        if (!file_exists($custom_fonts_dir) || !is_dir($custom_fonts_dir)) {
            return; // No custom fonts directory to process
        }

        $directories = new DirectoryIterator($custom_fonts_dir);
        foreach ($directories as $directory) {
            if ($directory->isDir() && !$directory->isDot()) {
                $font_directory_name = $directory->getFilename();
                $font_style_css_path = $directory->getPathname() . '/style.css';

                if (file_exists($font_style_css_path)) {
                    $current_css_content = file_get_contents($font_style_css_path);
                    if ($current_css_content === false) {
                        continue;
                    }

                    // Regex to find url() within @font-face rules and capture its content
                    $modified_css_content = preg_replace_callback(
                        '/(@font-face\s*{[^}]*url\s*\(\s*)([^)]*)(\s*\)[^}]*})/i',
                        function ($matches) use ($font_directory_name) {
                            $url_part = $matches[2]; // The content inside url()
                            // Remove any existing quotes from the content
                            $path_inside_url = trim($url_part, "'\"");
                            // Prepend the font directory name to the path
                            $new_path = $font_directory_name . '/' . ltrim($path_inside_url, './');
                            $modified_url = $matches[1] . "'" . $new_path . "'" . $matches[3]; // Re-add single quotes
                            return $modified_url;
                        },
                        $current_css_content
                    );
                    $all_css .= $modified_css_content . "\n";
                } else {
                }
            }
        }

        // Add the specific rule for Gutenberg editor compatibility
        $all_css .= ".editor-styles-wrapper { /* This rule ensures the stylesheet is processed correctly in the editor */ }\n";

        $write_result = file_put_contents($combined_css_path, $all_css);
        if ($write_result === false) {
        } else {
        }
    }

    public function enqueue_scripts($hook)
    {
        if ('settings_page_use-bangla-fonts-settings' !== $hook && 'post.php' !== $hook && 'post-new.php' !== $hook) {
            return;
        }

        $custom_fonts_data = $this->get_custom_fonts_upload_dir();
        $custom_fonts_style_path = $custom_fonts_data['path'] . '/style.css';
        $custom_fonts_style_url = $custom_fonts_data['url'] . '/style.css';

        if (file_exists($custom_fonts_style_path)) {
            wp_enqueue_style('use-bangla-fonts-custom-admin-styles', $custom_fonts_style_url);
        }

        wp_enqueue_script(
            'use-bangla-fonts-admin-script',
            plugins_url('admin.js', __FILE__),
            ['jquery', 'create-block-bangla-font-editor-script'],
            null,
            true
        );

        wp_enqueue_style(
            'use-bangla-fonts-admin-style',
            plugins_url('admin-style.css', __FILE__),
            [],
            null
        );

        $options = get_option('use_bangla_fonts_options');
        $uploaded_fonts = $options['uploaded_fonts'] ?? [];
        $enabled_fonts = $options['enabled_fonts'] ?? [];

        $font_options = [
            ['value' => 'adorsholipi', 'label' => 'Adorsholipi বাংলা ফন্ট বাছাই'],
            ['value' => 'aponalohit', 'label' => 'AponaLohit বাংলা ফন্ট বাছাই'],
            ['value' => 'bangla', 'label' => 'Bangla বাংলা ফন্ট বাছাই'],
            ['value' => 'bensen', 'label' => 'BenSen বাংলা ফন্ট বাছাই'],
            ['value' => 'charuchandan3d', 'label' => 'CharuChandan3D বাংলা ফন্ট বাছাই'],
            ['value' => 'charuchandanhardstroke', 'label' => 'CharuChandanHardStroke বাংলা ফন্ট বাছাই'],
            ['value' => 'ekusheylohit', 'label' => 'EkusheyLohit বাংলা ফন্ট বাছাই'],
            ['value' => 'kalpurush', 'label' => 'Kalpurush বাংলা ফন্ট বাছাই'],
            ['value' => 'mukti', 'label' => 'Mukti বাংলা ফন্ট বাছাই'],
            ['value' => 'siyamrupali', 'label' => 'SiyamRupali বাংলা ফন্ট বাছাই'],
            ['value' => 'solaimanlipi', 'label' => 'SolaimanLipi বাংলা ফন্ট বাছাই'],
        ];

        $custom_fonts = [];
        $custom_fonts_data = $this->get_custom_fonts_upload_dir();
        $custom_fonts_dir = $custom_fonts_data['path'];
        if (file_exists($custom_fonts_dir) && is_dir($custom_fonts_dir)) {
            $scanned_dirs = scandir($custom_fonts_dir);
            foreach ($scanned_dirs as $dir) {
                if ($dir !== '.' && $dir !== '..' && is_dir($custom_fonts_dir . '/' . $dir)) {
                    // Use the raw directory name for the value, as it's the actual font-family name
                    $custom_fonts[] = ['value' => $dir, 'label' => $dir . ' বাংলা ফন্ট বাছাই'];
                }
            }
        }

        // Filter default fonts based on enabled_fonts (which are sanitized)
        $final_font_options = array_filter($font_options, function ($font) use ($enabled_fonts) {
            return in_array(sanitize_title($font['value']), $enabled_fonts);
        });

        // Filter custom fonts based on enabled_fonts (which are sanitized)
        $filtered_custom_fonts = array_filter($custom_fonts, function ($font) use ($enabled_fonts) {
            return in_array(sanitize_title($font['value']), $enabled_fonts);
        });

        $final_font_options = array_merge($final_font_options, $filtered_custom_fonts);

        wp_localize_script('create-block-bangla-font-editor-script', 'ubfFontOptions', [
            'fonts' => array_values($final_font_options),
            'custom_css' => isset($options['custom_css']) ? $options['custom_css'] : '',
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('use_bangla_fonts_nonce'),
        ]);
    }



    public function enqueue_custom_fonts_style()
    {
        $custom_fonts_data = $this->get_custom_fonts_upload_dir();
        $custom_fonts_style_path = $custom_fonts_data['path'] . '/style.css';
        $custom_fonts_style_url = $custom_fonts_data['url'] . '/style.css';

        // Enqueue the generated custom_fonts/style.css if it exists
        if (file_exists($custom_fonts_style_path)) {
            wp_enqueue_style('use-bangla-fonts-custom-styles', $custom_fonts_style_url);
        } else {
            // If the file doesn't exist, just enqueue the registered handle
            // This ensures the handle is available for wp_add_inline_style
            wp_enqueue_style('use-bangla-fonts-custom-styles');
        }

        $options = get_option('use_bangla_fonts_options');
        $custom_css = $options['custom_css'] ?? '';

        // Add inline CSS after the main stylesheet is enqueued
        if (!empty($custom_css)) {
            wp_add_inline_style('use-bangla-fonts-custom-styles', $custom_css);
        }
    }
}

new Use_Bangla_Fonts_Settings();
