<?php
// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

// Enqueue admin styles
function crypto_converter_styles($hook) {
    if ($hook !== 'toplevel_page_crypto-converter') {
        return;
    }
    wp_enqueue_style('crypto-converter-admin-style', plugins_url('includes/css/crypto-converter.css', __FILE__), array(), '1.0.0');
}
add_action('admin_enqueue_scripts', 'crypto_converter_styles');

// Function to display the settings page
function crypto_converter_settings_page() {
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Crypto Price Table Settings', 'crypto-converter'); ?></h1>
        <div class="cpt-crypto-settings-container">
            
            <!-- Settings Box -->
            <div class="cpt-crypto-settings-box">
                <h2><?php esc_html_e('General Settings', 'crypto-converter'); ?></h2>
                <form method="post" action="options.php">
                    <?php
                    settings_fields('crypto_converter_settings_group');
                    do_settings_sections('setting_group_1');
                    ?>
                    <button type="submit" class="cpt-button"><?php esc_html_e('Generate Shortcode & Preview', 'crypto-converter'); ?></button>
                </form>
                
                <!-- Shortcode Textarea Section -->
                <div class="cpt-crypto-shortcode-section">
                    <h3 style="text-align:center;"><?php esc_html_e('Shortcode', 'crypto-converter'); ?></h3>
                    <textarea id="shortcode-textarea" class="widefat" rows="3" readonly><?php echo esc_textarea(crypto_converter_preview()); ?></textarea>
                </div>
            </div>
            
            <!-- Preview Box -->
            <div class="cpt-crypto-preview-box">
                <h2><?php esc_html_e('Preview', 'crypto-converter'); ?></h2>
                <div class="preview-inner">
                    <?php echo do_shortcode(crypto_converter_preview()); ?>
                </div>
            </div>
            
        </div>

    </div>
    <?php
}



// Function to generate shortcode preview
function crypto_converter_preview() {
    $coin = get_option('crypto_converter_coins', 'BTC'); 
    $fiat = get_option('crypto_converter_fiat', 'USD');
    $show_all = get_option('crypto_converter_all', true);
    $show_footer = get_option('crypto_converter_footer', true);
    $text_color = get_option('crypto_converter_text_color', '#FFFFFF');
    $change_color = get_option('crypto_converter_change_color', '#ffff00');
    $box_color = get_option('crypto_converter_box_color', '#2b2f3b');

    // Build the settings string for shortcode
    $settings_str = "coin='$coin' fiat='$fiat' show_all='" . ($show_all ? 'true' : 'false') . "' show_footer='" . ($show_footer ? 'true' : 'false') . "' text_color='" . esc_attr($text_color) . "' change_color='" . esc_attr($change_color) . "' box_color='" . esc_attr($box_color) . "'";
    return '[crypto_converter ' . $settings_str . ']';
}

// Register settings
function crypto_converter_register_settings() {
    register_setting('crypto_converter_settings_group', 'crypto_converter_coins', 'crypto_converter_sanitize_coins');
    register_setting('crypto_converter_settings_group', 'crypto_converter_fiat', 'crypto_converter_sanitize_fiat');
    register_setting('crypto_converter_settings_group', 'crypto_converter_text_color', 'sanitize_hex_color');
    register_setting('crypto_converter_settings_group', 'crypto_converter_change_color', 'sanitize_hex_color');
    register_setting('crypto_converter_settings_group', 'crypto_converter_box_color', 'sanitize_hex_color');
    register_setting('crypto_converter_settings_group', 'crypto_converter_footer', 'intval');
    register_setting('crypto_converter_settings_group', 'crypto_converter_all', 'intval');

    // Settings group 1
    add_settings_section(
        'crypto_converter_main_section',
        '',
        'crypto_converter_main_section_cb',
        'setting_group_1'
    );

    add_settings_field(
        'crypto_converter_coins',
        __('Select Cryptocurrencies', 'crypto-converter'),
        'crypto_converter_coins_field_cb',
        'setting_group_1',
        'crypto_converter_main_section'
    );

    add_settings_field(
        'crypto_converter_fiat',
        __('Select fiat', 'crypto-converter'),
        'crypto_converter_fiat_field_cb',
        'setting_group_1',
        'crypto_converter_main_section'
    );

    add_settings_field(
        'crypto_converter_all',
        __('MultiCoin', 'crypto-converter'),
        'crypto_converter_all_cb',
        'setting_group_1',
        'crypto_converter_main_section'
    );

    add_settings_field(
        'crypto_converter_footer',
        __('show footer', 'crypto-converter'),
        'crypto_converter_footer_cb',
        'setting_group_1',
        'crypto_converter_main_section'
    );

    add_settings_field(
        'crypto_converter_text_color',
        __('Text Color', 'crypto-converter'),
        'crypto_converter_text_color_cb',
        'setting_group_1',
        'crypto_converter_main_section'
    );

    add_settings_field(
        'crypto_converter_change_color',
        __('Change Color', 'crypto-converter'),
        'crypto_converter_change_color_cb',
        'setting_group_1',
        'crypto_converter_main_section'
    );

    add_settings_field(
        'crypto_converter_box_color',
        __('Box Color', 'crypto-converter'),
        'crypto_converter_box_color_cb',
        'setting_group_1',
        'crypto_converter_main_section'
    );
}


// Section callback
function crypto_converter_main_section_cb() {
    // Can be used for future messages
}

// Callback function for the coins field
function crypto_converter_coins_field_cb() {
    // Ensure the WordPress filesystem API is available
    if ( ! function_exists('WP_Filesystem') ) {
        require_once(ABSPATH . 'wp-admin/includes/file.php');
    }

    // Initialize the WordPress filesystem
    WP_Filesystem();

    global $wp_filesystem;

    // Get all available coins
    $json_file = plugin_dir_path(__FILE__) . 'includes/data/crypto-data.json';
    if ( $wp_filesystem->exists($json_file) ) {
        $json_data = $wp_filesystem->get_contents($json_file);
        $data = json_decode($json_data, true);
        $all_coins = $data['coins'];
    } else {
        $all_coins = [];
    }
    
    // Get Previously Selected Coins
    $selected_coins = get_option('crypto_converter_coins', 'bitcoin');
    if (!is_array($selected_coins)) {
        $selected_coins = explode(',', $selected_coins);
    }

    echo '<select id="crypto_converter_coins" name="crypto_converter_coins" style="width: 100%;">';
    foreach ($all_coins as $coin) {
        $selected = in_array($coin, $selected_coins) ? 'selected' : '';
        echo '<option value="' . esc_attr($coin) . '" ' . esc_attr($selected) . '>' . esc_html($coin) . '</option>';
    }
    echo '</select>';
}


// Callback function for the fiat field
function crypto_converter_fiat_field_cb() {
    // Ensure the WordPress filesystem API is available
    if ( ! function_exists('WP_Filesystem') ) {
        require_once(ABSPATH . 'wp-admin/includes/file.php');
    }

    // Initialize the WordPress filesystem
    WP_Filesystem();

    global $wp_filesystem;

    // Get all available coins
    $json_file = plugin_dir_path(__FILE__) . 'includes/data/fiat-data.json';
    if ( $wp_filesystem->exists($json_file) ) {
        $json_data = $wp_filesystem->get_contents($json_file);
        $data = json_decode($json_data, true);
        $all_coins = $data['fiat'];
    } else {
        $all_coins = [];
    }
    
    // Get Previously Selected Coins
    $selected_coins = get_option('crypto_converter_fiat', 'USD');
    if (!is_array($selected_coins)) {
        $selected_coins = explode(',', $selected_coins);
    }

    echo '<select id="crypto_converter_fiat" name="crypto_converter_fiat" style="width: 100%;">';
    foreach ($all_coins as $coin) {
        $selected = in_array($coin, $selected_coins) ? 'selected' : '';
        echo '<option value="' . esc_attr($coin) . '" ' . esc_attr($selected) . '>' . esc_html($coin) . '</option>';
    }
    echo '</select>';
}


// Callback function for the text color field
function crypto_converter_text_color_cb() {
    $text_color = get_option('crypto_converter_text_color', '#FFFFFF'); // Default to black if not set
    echo '<input type="text" id="crypto_converter_text_color" name="crypto_converter_text_color" value="' . esc_attr($text_color) . '" class="color-field">';
}

// Callback function for the text color field
function crypto_converter_change_color_cb() {
    $change_color = get_option('crypto_converter_change_color', '#ffff00'); // Default to black if not set
    echo '<input type="text" id="crypto_converter_change_color" name="crypto_converter_change_color" value="' . esc_attr($change_color) . '" class="color-field">';
}

// Callback function for the text color field
function crypto_converter_box_color_cb() {
    $box_color = get_option('crypto_converter_box_color', '#2b2f3b'); // Default to black if not set
    echo '<input type="text" id="crypto_converter_box_color" name="crypto_converter_box_color" value="' . esc_attr($box_color) . '" class="color-field">';
}

// Show All Coins checkbox callback
function crypto_converter_all_cb() {
    $show_all_coins = get_option('crypto_converter_all', true);
    echo '
    <label class="switch">
        <input type="checkbox" id="crypto_converter_all" name="crypto_converter_all" value="1" ' . checked(1, $show_all_coins, false) . '>
        <span class="slider round"></span>
    </label>';
}

// Show Footer checkbox callback
function crypto_converter_footer_cb() {
    $show_footer = get_option('crypto_converter_footer', true);
    echo '
    <label class="switch">
        <input type="checkbox" id="crypto_converter_footer" name="crypto_converter_footer" value="1" ' . checked(1, $show_footer, false) . '>
        <span class="slider round"></span>
    </label>';
}




// Enqueue Select2 and color picker script and style
function crypto_converter_enqueue_scripts() {
    wp_enqueue_style('wp-color-picker');
    wp_enqueue_script('crypto-converter-color-picker', plugins_url('includes/js/crypto-converter-color-picker.js', __FILE__), array('wp-color-picker'), '1.0.0', true);

    // Enqueue Select2
    wp_enqueue_style('select2', plugin_dir_url(__FILE__) . 'includes/css/select2.css', array(), '1.0.0');
    wp_enqueue_script('select2', plugins_url('includes/js/select2.js', __FILE__), array('jquery'), '1.0.0', true);

    // Initialize Select2 and Color Picker
    wp_add_inline_script('select2', 'jQuery(document).ready(function($) { $("#crypto_converter_coins").select2(); $("#crypto_converter_fiat").select2(); $(".color-field").wpColorPicker(); });');
}
add_action('admin_enqueue_scripts', 'crypto_converter_enqueue_scripts');


// Hook into admin_init to register settings
add_action('admin_init', 'crypto_converter_register_settings');

?>
