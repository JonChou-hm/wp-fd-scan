<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @since      1.0.0
 * @package    TripPlan
 */

class TripPlan_Admin {

    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param    string    $plugin_name       The name of this plugin.
     * @param    string    $version           The version of this plugin.
     */
    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
        
        $this->init();
    }

    /**
     * Register the stylesheets for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_styles() {
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_style($this->plugin_name . '-admin', TRIPPLAN_PLUGIN_URL . 'assets/css/tripplan-admin.css', array(), $this->version, 'all');
    }

    /**
     * Register the JavaScript for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts($hook) {
        // Get settings once for all blocks
        $settings = get_option('tripplan_options');
        $public_key = isset($settings['public_key']) ? $settings['public_key'] : '';
        $mapbox_api_key = isset($settings['mapbox_api_key']) ? $settings['mapbox_api_key'] : '';

        // Enqueue Mapbox in block editor context
        if (function_exists('get_current_screen') && get_current_screen() && get_current_screen()->is_block_editor) {
            wp_enqueue_style('mapbox-gl', 'https://api.mapbox.com/mapbox-gl-js/v2.14.1/mapbox-gl.css', array(), '2.14.1');
            wp_enqueue_script('mapbox-gl', 'https://api.mapbox.com/mapbox-gl-js/v2.14.1/mapbox-gl.js', array(), '2.14.1', true);
            wp_add_inline_script('mapbox-gl', 'mapboxgl.accessToken = "' . esc_js($mapbox_api_key) . '";', 'after');
        }

        // Only enqueue these scripts on the plugin admin page
        if ('toplevel_page_tripplan' !== $hook) {
            return;
        }

        wp_enqueue_script('wp-color-picker');
        wp_enqueue_script('jquery-ui-core');
        wp_enqueue_script('jquery-ui-autocomplete');
        
        wp_enqueue_script(
            $this->plugin_name . '-admin',
            TRIPPLAN_PLUGIN_URL . 'assets/js/tripplan-admin.js',
            array('jquery', 'wp-color-picker', 'jquery-ui-autocomplete'),
            $this->version,
            false
        );

        // Localize the script with our data
        $calculator = new TripPlan_Calculator();
        
        wp_localize_script(
            $this->plugin_name . '-admin',
            'tripplanAdmin',
            array(
                'apiUrl' => TRIPPLAN_API_URL,
                'publicKey' => $public_key,
                'mapboxApiKey' => $mapbox_api_key,
                'calculatorTypes' => $calculator->get_calculator_types(),
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('tripplan-admin-nonce')
            )
        );
    }

    /**
     * Add menu items to the WordPress admin.
     *
     * @since    1.0.0
     */
    public function add_admin_menu() {
        add_menu_page(
            __('TripPlan.com Plugin', 'tripplan'),
            __('TripPlan', 'tripplan'),
            'manage_options',
            'tripplan',
            array($this, 'display_admin_page'),
            'dashicons-calculator',
            30
        );
    }

    /**
     * Register the plugin settings.
     *
     * @since    1.0.0
     */
    public function register_settings() {
        // All options in validate_options() are sanitized and validated before saving.
        register_setting(
            'tripplan_options_group',
            'tripplan_options',
            array(
                'type' => 'array',
                'sanitize_callback' => array($this, 'validate_options'),
                'default' => array()
            )
        );

        // Settings section
        add_settings_section(
            'tripplan_settings_section',
            __('API Settings', 'tripplan'),
            array($this, 'settings_section_callback'),
            'tripplan'
        );

        // API Keys
        add_settings_field(
            'tripplan_public_key',
            __('Public Key', 'tripplan'),
            array($this, 'public_key_callback'),
            'tripplan',
            'tripplan_settings_section'
        );

        add_settings_field(
            'tripplan_private_key',
            __('Private Key', 'tripplan'),
            array($this, 'private_key_callback'),
            'tripplan',
            'tripplan_settings_section'
        );
        
        // MapBox API Key
        add_settings_field(
            'tripplan_mapbox_api_key',
            __('MapBox API Key', 'tripplan'),
            array($this, 'mapbox_api_key_callback'),
            'tripplan',
            'tripplan_settings_section'
        );

        // Calculation Display
        add_settings_field(
            'tripplan_calculation_display',
            __('Calculation Results', 'tripplan'),
            array($this, 'calculation_display_callback'),
            'tripplan',
            'tripplan_settings_section'
        );

        // Tracking Statistics
        add_settings_field(
            'tripplan_track_statistics',
            __('Track Statistics', 'tripplan'),
            array($this, 'track_statistics_callback'),
            'tripplan',
            'tripplan_settings_section'
        );

        // Theme settings section
        add_settings_section(
            'tripplan_theme_section',
            __('Theme Settings', 'tripplan'),
            array($this, 'theme_section_callback'),
            'tripplan'
        );

        // Border Settings
        add_settings_field(
            'tripplan_border',
            __('Border', 'tripplan'),
            array($this, 'border_callback'),
            'tripplan',
            'tripplan_theme_section'
        );

        // Background Color
        add_settings_field(
            'tripplan_background_color',
            __('Background Color', 'tripplan'),
            array($this, 'background_color_callback'),
            'tripplan',
            'tripplan_theme_section'
        );

        // Font Size
        add_settings_field(
            'tripplan_font_size',
            __('Font Size', 'tripplan'),
            array($this, 'font_size_callback'),
            'tripplan',
            'tripplan_theme_section'
        );

        // Button Settings
        add_settings_field(
            'tripplan_button',
            __('Button', 'tripplan'),
            array($this, 'button_callback'),
            'tripplan',
            'tripplan_theme_section'
        );
    }

    /**
     * Validate the options.
     *
     * @since    1.0.0
     * @param    array    $input    The options to validate.
     * @return   array    The validated options.
     */
    public function validate_options($input) {
        $output = array();
        
        // Ensure $input is an array
        if (!is_array($input)) {
            $input = array();
        }

        // Sanitize API keys
        $output['public_key'] = isset($input['public_key']) ? sanitize_text_field($input['public_key']) : '';
        $output['private_key'] = isset($input['private_key']) ? sanitize_text_field($input['private_key']) : '';
        $output['mapbox_api_key'] = isset($input['mapbox_api_key']) ? sanitize_text_field($input['mapbox_api_key']) : '';

        // Sanitize calculation display with enumeration check
        $calculation_display = isset($input['calculation_display']) ? sanitize_text_field($input['calculation_display']) : 'external';
        $output['calculation_display'] = in_array($calculation_display, array('external', 'inline')) ? $calculation_display : 'external';

        // Sanitize track statistics
        $output['track_statistics'] = isset($input['track_statistics']) ? 'on' : 'off';

        // Sanitize border settings
        $output['border_width'] = isset($input['border_width']) ? sanitize_text_field($input['border_width']) : '';
        $output['border_style'] = isset($input['border_style']) ? sanitize_text_field($input['border_style']) : '';
        $output['border_color'] = isset($input['border_color']) ? sanitize_hex_color($input['border_color']) : '';
        $output['border_radius'] = isset($input['border_radius']) ? sanitize_text_field($input['border_radius']) : '';

        // Sanitize background color
        $output['background_color'] = isset($input['background_color']) ? sanitize_hex_color($input['background_color']) : '';

        // Sanitize font size with enumeration check
        $font_size = isset($input['font_size']) ? sanitize_text_field($input['font_size']) : '';
        $output['font_size'] = in_array($font_size, array('', 'small', 'medium', 'large')) ? $font_size : '';

        // Sanitize button settings
        $output['button_border_width'] = isset($input['button_border_width']) ? sanitize_text_field($input['button_border_width']) : '';
        $output['button_border_style'] = isset($input['button_border_style']) ? sanitize_text_field($input['button_border_style']) : '';
        $output['button_border_color'] = isset($input['button_border_color']) ? sanitize_hex_color($input['button_border_color']) : '';
        $output['button_border_radius'] = isset($input['button_border_radius']) ? sanitize_text_field($input['button_border_radius']) : '';
        $output['button_background_color'] = isset($input['button_background_color']) ? sanitize_hex_color($input['button_background_color']) : '';
        $output['button_text_color'] = isset($input['button_text_color']) ? sanitize_hex_color($input['button_text_color']) : '';

        // Validate border style values
        $valid_border_styles = array('', 'none', 'solid', 'dashed', 'dotted', 'double');
        if (!in_array($output['border_style'], $valid_border_styles)) {
            $output['border_style'] = '';
        }
        if (!in_array($output['button_border_style'], $valid_border_styles)) {
            $output['button_border_style'] = '';
        }

        // Add error messages for invalid values
        if (!empty($input['border_color']) && empty($output['border_color'])) {
            add_settings_error(
                'tripplan_options',
                'invalid_border_color',
                __('Invalid border color value. Please use a valid hex color.', 'tripplan')
            );
        }

        if (!empty($input['button_border_color']) && empty($output['button_border_color'])) {
            add_settings_error(
                'tripplan_options',
                'invalid_button_border_color',
                __('Invalid button border color value. Please use a valid hex color.', 'tripplan')
            );
        }

        if (!empty($input['background_color']) && empty($output['background_color'])) {
            add_settings_error(
                'tripplan_options',
                'invalid_background_color',
                __('Invalid background color value. Please use a valid hex color.', 'tripplan')
            );
        }

        if (!empty($input['button_background_color']) && empty($output['button_background_color'])) {
            add_settings_error(
                'tripplan_options',
                'invalid_button_background_color',
                __('Invalid button background color value. Please use a valid hex color.', 'tripplan')
            );
        }

        if (!empty($input['button_text_color']) && empty($output['button_text_color'])) {
            add_settings_error(
                'tripplan_options',
                'invalid_button_text_color',
                __('Invalid button text color value. Please use a valid hex color.', 'tripplan')
            );
        }

        return $output;
    }

    /**
     * Settings section callback.
     *
     * @since    1.0.0
     */
    public function settings_section_callback() {
        echo '<p>' . esc_html__('Enter your TripPlan.com API keys below. You can get your FREE keys at ', 'tripplan') . '<a href="https://app.tripplan.com/partner" target="_blank">TripPlan.com</a>.</p>';
        echo '<p>' . esc_html__('For maps functionality, you will also need a MapBox API key. You can get it at ', 'tripplan') . '<a href="https://account.mapbox.com/access-tokens/" target="_blank">MapBox.com</a>.</p>';
    }

    /**
     * Public key callback.
     *
     * @since    1.0.0
     */
    public function public_key_callback() {
        $options = get_option('tripplan_options');
        $public_key = isset($options['public_key']) ? $options['public_key'] : '';
        echo '<input type="password" id="tripplan_public_key" name="tripplan_options[public_key]" value="' . esc_attr($public_key) . '" class="regular-text" />';
    }

    /**
     * Private key callback.
     *
     * @since    1.0.0
     */
    public function private_key_callback() {
        $options = get_option('tripplan_options');
        $private_key = isset($options['private_key']) ? $options['private_key'] : '';
        echo '<input type="password" id="tripplan_private_key" name="tripplan_options[private_key]" value="' . esc_attr($private_key) . '" class="regular-text" />';
    }

    /**
     * MapBox API key callback.
     *
     * @since    1.0.0
     */
    public function mapbox_api_key_callback() {
        $options = get_option('tripplan_options');
        $mapbox_api_key = isset($options['mapbox_api_key']) ? $options['mapbox_api_key'] : '';
        echo '<input type="password" id="tripplan_mapbox_api_key" name="tripplan_options[mapbox_api_key]" value="' . esc_attr($mapbox_api_key) . '" class="regular-text" />';
        echo '<p class="description">' . esc_html__('Required for the map block. Get your API key at', 'tripplan') . ' <a href="https://account.mapbox.com/access-tokens/" target="_blank">MapBox.com</a>.</p>';
    }

    /**
     * Calculation display callback.
     *
     * @since    1.0.0
     */
    public function calculation_display_callback() {
        $options = get_option('tripplan_options');
        $calculation_display = isset($options['calculation_display']) ? $options['calculation_display'] : 'external';
        ?>
        <fieldset>
            <label>
                <input type="radio" name="tripplan_options[calculation_display]" value="external" <?php checked($calculation_display, 'external'); ?> />
                <?php esc_html_e('New tab. Open results in a new tab', 'tripplan'); ?>
            </label><br>
            <label>
                <input type="radio" name="tripplan_options[calculation_display]" value="inline" <?php checked($calculation_display, 'inline'); ?> />
                <?php esc_html_e('Inline. Show results in the calculator', 'tripplan'); ?>
            </label>
        </fieldset>
        <?php
    }

    /**
     * Track statistics callback.
     *
     * @since    1.0.0
     */
    public function track_statistics_callback() {
        $options = get_option('tripplan_options');
        $track_statistics = isset($options['track_statistics']) ? $options['track_statistics'] : 'off';
        ?>
        <label>
            <input type="checkbox" id="tripplan_track_statistics" name="tripplan_options[track_statistics]" <?php checked($track_statistics, 'on'); ?> />
            <?php esc_html_e('Enable statistics tracking', 'tripplan'); ?>
        </label>
        <p class="description">
            <?php esc_html_e('When you enable this feature, TripPlan.com will track the usage of the calculator. This helps us understand how the calculator is used, improve it and provide you with better service and usage statistics. Please note that tracking user data may be subject to local privacy laws, such as the GDPR, CCPA, or other applicable regulations. As the site administrator, it is your responsibility to ensure that users are informed about this data collection, its purpose, and their rights.', 'tripplan'); ?>
        </p>
        <?php
    }

    /**
     * Theme section callback.
     *
     * @since    1.0.0
     */
    public function theme_section_callback() {
        echo '<p>' . esc_html__('Customize the appearance of the calculator. Leave fields empty to use your theme\'s default styles.', 'tripplan') . '</p>';
    }

    /**
     * Border callback.
     *
     * @since    1.0.0
     */
    public function border_callback() {
        $options = get_option('tripplan_options');
        $border_width = isset($options['border_width']) ? $options['border_width'] : '';
        $border_style = isset($options['border_style']) ? $options['border_style'] : '';
        $border_color = isset($options['border_color']) ? $options['border_color'] : '';
        $border_radius = isset($options['border_radius']) ? $options['border_radius'] : '';
        
        $border_styles = array(
            '' => __('Select Style', 'tripplan'),
            'none' => __('None', 'tripplan'),
            'solid' => __('Solid', 'tripplan'),
            'dashed' => __('Dashed', 'tripplan'),
            'dotted' => __('Dotted', 'tripplan'),
            'double' => __('Double', 'tripplan')
        );
        ?>
        <div class="tripplan-settings-group">
            <label>
                <?php esc_html_e('Width', 'tripplan'); ?>
            </label>
            <input type="number" min="0" id="tripplan_border_width" name="tripplan_options[border_width]" value="<?php echo esc_attr($border_width); ?>" class="small-text" /> px
        </div>
        <div class="tripplan-settings-group">
            <label>
                <?php esc_html_e('Style', 'tripplan'); ?>
            </label>
            <select id="tripplan_border_style" name="tripplan_options[border_style]">
                    <?php foreach ($border_styles as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($border_style, $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
        </div>
        <div class="tripplan-settings-group">
            <label>
                <?php esc_html_e('Color', 'tripplan'); ?>
            </label>
            <input type="text" id="tripplan_border_color" name="tripplan_options[border_color]" value="<?php echo esc_attr($border_color); ?>" class="tripplan-color-picker" />
        </div>
        <div class="tripplan-settings-group">
            <label>
                <?php esc_html_e('Radius', 'tripplan'); ?>
            </label>
            <input type="number" min="0" id="tripplan_border_radius" name="tripplan_options[border_radius]" value="<?php echo esc_attr($border_radius); ?>" class="small-text" /> px
        </div>
        <?php
    }

    /**
     * Background color callback.
     *
     * @since    1.0.0
     */
    public function background_color_callback() {
        $options = get_option('tripplan_options');
        $background_color = isset($options['background_color']) ? $options['background_color'] : '';
        echo '<input type="text" id="tripplan_background_color" name="tripplan_options[background_color]" value="' . esc_attr($background_color) . '" class="tripplan-color-picker" />';
    }

    /**
     * Font size callback.
     *
     * @since    1.0.0
     */
    public function font_size_callback() {
        $options = get_option('tripplan_options');
        $font_size = isset($options['font_size']) ? $options['font_size'] : '';
        
        $font_sizes = array(
            '' => __('Theme Default', 'tripplan'),
            'small' => __('Small', 'tripplan'),
            'medium' => __('Medium', 'tripplan'),
            'large' => __('Large', 'tripplan')
        );
        ?>
        <select id="tripplan_font_size" name="tripplan_options[font_size]">
            <?php foreach ($font_sizes as $value => $label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected($font_size, $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    /**
     * Button callback.
     *
     * @since    1.0.0
     */
    public function button_callback() {
        $options = get_option('tripplan_options');
        $button_border_width = isset($options['button_border_width']) ? $options['button_border_width'] : '';
        $button_border_style = isset($options['button_border_style']) ? $options['button_border_style'] : '';
        $button_border_color = isset($options['button_border_color']) ? $options['button_border_color'] : '';
        $button_border_radius = isset($options['button_border_radius']) ? $options['button_border_radius'] : '';
        $button_background_color = isset($options['button_background_color']) ? $options['button_background_color'] : '';
        $button_text_color = isset($options['button_text_color']) ? $options['button_text_color'] : '';
        
        $border_styles = array(
            '' => __('Select Style', 'tripplan'),
            'none' => __('None', 'tripplan'),
            'solid' => __('Solid', 'tripplan'),
            'dashed' => __('Dashed', 'tripplan'),
            'dotted' => __('Dotted', 'tripplan'),
            'double' => __('Double', 'tripplan')
        );
        ?>
        <div class="tripplan-settings-group">
            <h4><?php esc_html_e('Border', 'tripplan'); ?></h4>
            <div class="tripplan-settings-group">
                <label>
                    <?php esc_html_e('Width', 'tripplan'); ?>
                    <input type="number" min="0" id="tripplan_button_border_width" name="tripplan_options[button_border_width]" value="<?php echo esc_attr($button_border_width); ?>" class="small-text" /> px
                </label>
            </div>
            <div class="tripplan-settings-group">
                <label>
                    <?php esc_html_e('Style', 'tripplan'); ?>
                    <select id="tripplan_button_border_style" name="tripplan_options[button_border_style]">
                        <?php foreach ($border_styles as $value => $label) : ?>
                            <option value="<?php echo esc_attr($value); ?>" <?php selected($button_border_style, $value); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="tripplan-settings-group">
                <label>
                    <?php esc_html_e('Color', 'tripplan'); ?>
                </label>
                <input type="text" id="tripplan_button_border_color" name="tripplan_options[button_border_color]" value="<?php echo esc_attr($button_border_color); ?>" class="tripplan-color-picker" />
            </div>
            <div class="tripplan-settings-group">
                <label>
                    <?php esc_html_e('Radius', 'tripplan'); ?>
                </label>
                <input type="number" min="0" id="tripplan_button_border_radius" name="tripplan_options[button_border_radius]" value="<?php echo esc_attr($button_border_radius); ?>" class="small-text" /> px
            </div>
        </div>
        <div class="tripplan-settings-group">
            <h4><?php esc_html_e('Colors', 'tripplan'); ?></h4>
            <div class="tripplan-settings-group">
                <label>
                    <?php esc_html_e('Background color', 'tripplan'); ?>
                </label>
                <input type="text" id="tripplan_button_background_color" name="tripplan_options[button_background_color]" value="<?php echo esc_attr($button_background_color); ?>" class="tripplan-color-picker" />
            </div>
            <div class="tripplan-settings-group">
                <label>
                    <?php esc_html_e('Text color', 'tripplan'); ?>
                </label>
                <input type="text" id="tripplan_button_text_color" name="tripplan_options[button_text_color]" value="<?php echo esc_attr($button_text_color); ?>" class="tripplan-color-picker" />
            </div>
        </div>
        <?php
    }

    /**
     * Display the admin page.
     *
     * @since    1.0.0
     */
    public function display_admin_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Get active tab - Fix nonce verification and sanitization
        $active_tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'settings';

        // Add nonce verification for POST requests - with proper validation and sanitization
        if (isset($_SERVER['REQUEST_METHOD']) && 'POST' === $_SERVER['REQUEST_METHOD']) {
            $nonce = isset($_POST['tripplan_nonce']) ? sanitize_text_field(wp_unslash($_POST['tripplan_nonce'])) : '';
            if (!wp_verify_nonce($nonce, 'tripplan_action')) {
                return; // Nonce is invalid, do not process the form
            }
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <h2 class="nav-tab-wrapper">
                <a href="?page=tripplan&tab=settings" class="nav-tab <?php echo $active_tab == 'settings' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Settings', 'tripplan'); ?></a>
                <a href="?page=tripplan&tab=shortcodes" class="nav-tab <?php echo $active_tab == 'shortcodes' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Shortcodes', 'tripplan'); ?></a>
            </h2>

            <div class="tab-content">
                <div data-tab="settings" style="display: <?php echo ($active_tab == 'settings') ? 'block' : 'none'; ?>;">
                    <?php $this->display_settings_tab(); ?>
                </div>
                <div data-tab="shortcodes" style="display: <?php echo ($active_tab == 'shortcodes') ? 'block' : 'none'; ?>;">
                    <?php $this->display_shortcodes_tab(); ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Display the settings tab.
     *
     * @since    1.0.0
     */
    private function display_settings_tab() {
        ?>
        <form method="post" action="options.php">
            <input type="hidden" name="active_tab" value="settings" />
            <?php
            settings_fields('tripplan_options_group');
            do_settings_sections('tripplan');
            submit_button();
            ?>
            <div class="tripplan-reset-section">
                <button type="button" id="tripplan-reset-settings" class="button button-secondary">
                    <?php esc_html_e('Reset All Settings', 'tripplan'); ?>
                </button>
                <p class="tripplan-reset-settings-description">
                    <?php esc_html_e('This will reset all settings to their default values and cannot be undone!', 'tripplan'); ?>
                </p>
            </div>
        </form>
        <script>
        jQuery(document).ready(function($) {
            $('#tripplan-reset-settings').on('click', function(e) {
                e.preventDefault();
                
                if (confirm('<?php echo esc_js(__('Are you sure you want to reset all settings to their default values? This action cannot be undone.', 'tripplan')); ?>')) {
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'tripplan_reset_settings',
                            nonce: '<?php echo esc_js(wp_create_nonce('tripplan-reset-settings')); ?>'
                        },
                        beforeSend: function() {
                            $('#tripplan-reset-settings').prop('disabled', true);
                        },
                        success: function(response) {
                            if (response.success) {
                                window.location.reload();
                            } else {
                                alert(response.data.message);
                                $('#tripplan-reset-settings').prop('disabled', false);
                            }
                        },
                        error: function() {
                            alert('<?php echo esc_js(__('An error occurred. Please try again.', 'tripplan')); ?>');
                            $('#tripplan-reset-settings').prop('disabled', false);
                        }
                    });
                }
            });
        });
        </script>
        <?php
    }

    /**
     * Display the shortcodes tab.
     *
     * @since    1.0.0
     */
    private function display_shortcodes_tab() {
        ?>
        <div class="tripplan-shortcodes-docs">
            <h2><?php esc_html_e('Available Shortcodes', 'tripplan'); ?></h2>
            
            <div class="tripplan-shortcode-section">
                <h3><?php esc_html_e('Basic Shortcode Usage', 'tripplan'); ?></h3>
                <p><?php esc_html_e('Use the following shortcode to embed a TripPlan calculator on your site:', 'tripplan'); ?></p>
                <code>[tripplan_calculator]</code>
                <p><?php esc_html_e('This will display the calculator with all available types.', 'tripplan'); ?></p>
            </div>

            <div class="tripplan-shortcode-section">
                <h3><?php esc_html_e('Specify Calculator Type', 'tripplan'); ?></h3>
                <p><?php esc_html_e('You can specify which calculator type to display:', 'tripplan'); ?></p>
                <code>[tripplan_calculator type="flying-time"]</code>
                <p><?php esc_html_e('Available calculator types:', 'tripplan'); ?></p>
                <ul>
                    <li><code>flying-time</code> - <?php esc_html_e('Flying time calculator', 'tripplan'); ?></li>
                    <li><code>nearest-airport</code> - <?php esc_html_e('Nearest Airport Finder', 'tripplan'); ?></li>
                    <li><code>trip-distance</code> - <?php esc_html_e('Trip Distance', 'tripplan'); ?></li>
                    <li><code>time-difference</code> - <?php esc_html_e('Time Difference', 'tripplan'); ?></li>
                    <li><code>location-coordinates</code> - <?php esc_html_e('Location Coordinates', 'tripplan'); ?></li>
                    <li><code>driving-time</code> - <?php esc_html_e('Driving time', 'tripplan'); ?></li>
                    <li><code>currency-converter</code> - <?php esc_html_e('Currency Converter', 'tripplan'); ?></li>
                </ul>
            </div>

            <div class="tripplan-shortcode-section">
                <h3><?php esc_html_e('Preset Field Values', 'tripplan'); ?></h3>
                <p><?php esc_html_e('You can preset field values for the calculator:', 'tripplan'); ?></p>
                <code>[tripplan_calculator type="flying-time" fieldA='{"key":"AMS", "value":"Amsterdam Schiphol, The Netherlands"}' fieldB='{"key":"SGN", "value":"Tan Son, Vietnam"}']</code>
                <p><?php esc_html_e('The field values should be specified as JSON strings with the appropriate format based on the field type. Use a Block Editor to easily preset the field values.', 'tripplan'); ?></p>
                <p><strong><?php esc_html_e('Airport format:', 'tripplan'); ?></strong></p>
                <code>{"key":"Airport Name, Country", "value":"IATA"}</code>
                <p><strong><?php esc_html_e('Place format:', 'tripplan'); ?></strong></p>
                <code>{"key":"place_id", "value":"Place Name"}</code>
                <p><strong><?php esc_html_e('Currency format:', 'tripplan'); ?></strong></p>
                <code>{"code":"USD", "name":"US Dollar", "flag":"🇺🇸"}</code>
                <p><strong><?php esc_html_e('Amount format (for currency converter):', 'tripplan'); ?></strong></p>
                <code>100</code>
            </div>

            <div class="tripplan-shortcode-section">
                <h3><?php esc_html_e('Multiple Calculators', 'tripplan'); ?></h3>
                <p><?php esc_html_e('You can add multiple calculators on the same page:', 'tripplan'); ?></p>
                <code>[tripplan_calculator type="flying-time"]</code>
                <code>[tripplan_calculator type="currency-converter"]</code>
                <p><?php esc_html_e('Each calculator will function independently.', 'tripplan'); ?></p>
            </div>
        </div>
        <?php
    }

    /**
     * Register Gutenberg block.
     *
     * @since    1.0.0
     */
    public function register_block() {
        // Check if Gutenberg is active
        if (!function_exists('register_block_type')) {
            return;
        }

        // Get settings once for all blocks
        $settings = get_option('tripplan_options');
        $public_key = isset($settings['public_key']) ? $settings['public_key'] : '';
        $mapbox_api_key = isset($settings['mapbox_api_key']) ? $settings['mapbox_api_key'] : '';

        // Register Mapbox library first
        wp_register_style('mapbox-gl', 'https://api.mapbox.com/mapbox-gl-js/v2.14.1/mapbox-gl.css', array(), '2.14.1');
        wp_register_script('mapbox-gl', 'https://api.mapbox.com/mapbox-gl-js/v2.14.1/mapbox-gl.js', array(), '2.14.1', true);

        // Set Mapbox access token globally
        wp_add_inline_script('mapbox-gl', 'mapboxgl.accessToken = "' . esc_js($mapbox_api_key) . '";', 'after');

        // Register block scripts
        wp_register_script(
            'tripplan-calculator-block',
            TRIPPLAN_PLUGIN_URL . 'assets/js/blocks/calculator-block.js',
            array('wp-blocks', 'wp-element', 'wp-components', 'wp-editor', 'jquery', 'jquery-ui-autocomplete'),
            $this->version,
            true
        );

        // Register POI block with Mapbox dependency
        wp_register_script(
            'tripplan-poi-block',
            TRIPPLAN_PLUGIN_URL . 'assets/js/blocks/poi-block.js',
            array('wp-blocks', 'wp-element', 'wp-components', 'wp-editor', 'mapbox-gl'),
            $this->version,
            true
        );

        // Register Map block with Mapbox dependency
        wp_register_script(
            'tripplan-map-block',
            TRIPPLAN_PLUGIN_URL . 'assets/js/blocks/map-block.js',
            array('wp-blocks', 'wp-element', 'wp-components', 'wp-editor', 'mapbox-gl'),
            $this->version,
            true
        );

        wp_register_script(
            'tripplan-plan-block',
            TRIPPLAN_PLUGIN_URL . 'assets/js/blocks/plan-block.js',
            array('wp-blocks', 'wp-element', 'wp-components', 'wp-editor'),
            $this->version,
            true
        );

        // Localize script with calculator types
        $calculator = new TripPlan_Calculator();

        wp_localize_script(
            'tripplan-calculator-block',
            'tripplanBlock',
            array(
                'apiUrl' => TRIPPLAN_API_URL,
                'publicKey' => $public_key,
                'calculatorTypes' => $calculator->get_calculator_types(),
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('tripplan-block-nonce')
            )
        );

        // Register calculator block
        register_block_type('tripplan/calculator', array(
            'editor_script' => 'tripplan-calculator-block',
            'render_callback' => array($this, 'render_calculator_block'),
            'attributes' => array(
                'type' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'fieldA' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'fieldB' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'fieldC' => array(
                    'type' => 'string',
                    'default' => ''
                )
            )
        ));

        // Register POI block
        register_block_type('tripplan/poi', array(
            'editor_script' => 'tripplan-poi-block',
            'editor_style' => 'mapbox-gl',
            'render_callback' => array($this, 'render_poi_block'),
            'attributes' => array(
                'key' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'name' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'country' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'countryCode' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'state' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'city' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'lng' => array(
                    'type' => 'number',
                    'default' => 0
                ),
                'lat' => array(
                    'type' => 'number',
                    'default' => 0
                ),
                'tags' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'website' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'duration' => array(
                    'type' => 'string',
                    'default' => ''
                ),
                'presentation' => array(
                    'type' => 'string',
                    'default' => 'inline'
                )
            )
        ));

        // Register Map block
        register_block_type('tripplan/map', array(
            'editor_script' => 'tripplan-map-block',
            'editor_style' => 'mapbox-gl',
            'render_callback' => array($this, 'render_map_block'),
            'attributes' => array()
        ));

        // Register Plan block
        register_block_type('tripplan/plan', array(
            'editor_script' => 'tripplan-plan-block',
            'render_callback' => array($this, 'render_plan_block'),
            'attributes' => array()
        ));

        // Localize the POI block script
        wp_localize_script(
            'tripplan-poi-block',
            'tripplanBlock',
            array(
                'publicKey' => $public_key,
                'mapboxApiKey' => $mapbox_api_key
            )
        );

        // Localize the Map block script
        wp_localize_script(
            'tripplan-map-block',
            'tripplanBlock',
            array(
                'publicKey' => $public_key,
                'mapboxApiKey' => $mapbox_api_key
            )
        );

        // Localize the Plan block script
        wp_localize_script(
            'tripplan-plan-block',
            'tripplanBlock',
            array(
                'publicKey' => $public_key
            )
        );

        // Add Mapbox to block editor assets
        add_action('enqueue_block_editor_assets', function() use ($mapbox_api_key) {
            wp_enqueue_style('mapbox-gl');
            wp_enqueue_script('mapbox-gl');
            wp_add_inline_script('mapbox-gl', 'mapboxgl.accessToken = "' . esc_js($mapbox_api_key) . '";', 'after');
        });
    }

    /**
     * Render Gutenberg block.
     *
     * @since    1.0.0
     * @param    array    $attributes    Block attributes.
     * @return   string    Rendered block.
     */
    public function render_calculator_block($attributes) {
        $plugin_public = new TripPlan_Public($this->plugin_name, $this->version);
        
        $shortcode_atts = array();
        
        if (!empty($attributes['type'])) {
            $shortcode_atts['type'] = $attributes['type'];
        }
        
        if (!empty($attributes['fieldA'])) {
            $shortcode_atts['fieldA'] = $attributes['fieldA'];
        }
        
        if (!empty($attributes['fieldB'])) {
            $shortcode_atts['fieldB'] = $attributes['fieldB'];
        }
        
        if (!empty($attributes['fieldC'])) {
            $shortcode_atts['fieldC'] = $attributes['fieldC'];
        }

        return $plugin_public->tripplan_calculator_shortcode($shortcode_atts);
    }

    // Add render methods for the new blocks
    public function render_poi_block($attributes) {
        require_once TRIPPLAN_PLUGIN_DIR . 'templates/poi-template.php';
        return render_poi_block($attributes);
    }

    public function render_map_block($attributes) {
        require_once TRIPPLAN_PLUGIN_DIR . 'templates/map-template.php';
        return render_map_block($attributes);
    }

    public function render_plan_block($attributes) {
        require_once TRIPPLAN_PLUGIN_DIR . 'templates/plan-template.php';
        return render_plan_block($attributes);
    }

    // Add this method to handle the reset action
    public function init() {
        add_action('wp_ajax_tripplan_reset_settings', array($this, 'reset_settings'));
    }

    public function reset_settings() {
       // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'tripplan-reset-settings')) {    
            wp_send_json_error(array('message' => __('Invalid security token. Please refresh the page and try again.', 'tripplan')));
        }


        // Verify user capabilities
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('You do not have permission to perform this action.', 'tripplan')));
        }

        // Delete the options
        delete_option('tripplan_options');

        // Send success response
        wp_send_json_success(array('message' => __('Settings have been reset successfully.', 'tripplan')));
    }
}
