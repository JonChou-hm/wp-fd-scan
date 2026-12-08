<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @since      1.0.0
 * @package    TripPlan
 */

class TripPlan_Public {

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
     * The calculator instance.
     *
     * @since    1.0.0
     * @access   private
     * @var      TripPlan_Calculator    $calculator    The calculator instance.
     */
    private $calculator;

    /**
     * Counter for unique calculator instances.
     *
     * @since    1.0.0
     * @access   private
     * @var      int    $calculator_count    Counter for unique calculator instances.
     */
    private static $calculator_count = 0;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param    string    $plugin_name       The name of the plugin.
     * @param    string    $version           The version of this plugin.
     */
    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
        $this->calculator = new TripPlan_Calculator();
    }

    /**
     * Register the stylesheets for the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function enqueue_styles() {
        wp_enqueue_style($this->plugin_name, TRIPPLAN_PLUGIN_URL . 'assets/css/tripplan-public.css', array(), $this->version, 'all');
    }

    /**
     * Register the JavaScript for the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts() {
        wp_enqueue_script('jquery');
        wp_enqueue_script('jquery-ui-autocomplete');
        
        wp_enqueue_script(
            $this->plugin_name,
            TRIPPLAN_PLUGIN_URL . 'assets/js/tripplan-public.js',
            array('jquery', 'jquery-ui-autocomplete'),
            $this->version,
            false
        );

        $options = get_option('tripplan_options');
        $public_key = isset($options['public_key']) ? $options['public_key'] : '';
        $mapbox_api_key = isset($options['mapbox_api_key']) ? $options['mapbox_api_key'] : '';
        $calculation_display = isset($options['calculation_display']) ? $options['calculation_display'] : 'external';
        $track_statistics = isset($options['track_statistics']) ? $options['track_statistics'] : 'off';
        
        wp_localize_script(
            $this->plugin_name,
            'tripplanPublic',
            array(
                'apiUrl' => TRIPPLAN_API_URL,
                'app' => TRIPPLAN_APP,
                'calculatorsUrl' => TRIPPLAN_CALCULATORS_URL,
                'publicKey' => $public_key,
                'mapboxApiKey' => $mapbox_api_key,
                'calculatorTypes' => $this->calculator->get_calculator_types(),
                'calculationDisplay' => $calculation_display,
                'trackStatistics' => $track_statistics,
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('tripplan-public-nonce')
            )
        );
    }

    /**
     * Register shortcodes.
     *
     * @since    1.0.0
     */
    public function register_shortcodes() {
        add_shortcode('tripplan_calculator', array($this, 'tripplan_calculator_shortcode'));
        add_shortcode('tripplan_map', array($this, 'tripplan_map_shortcode'));
        add_shortcode('tripplan_poi', array($this, 'tripplan_poi_shortcode'));
        add_shortcode('tripplan_plan', array($this, 'tripplan_plan_shortcode'));
    }

    /**
     * Shortcode to display the calculator.
     *
     * @since    1.0.0
     * @param    array    $atts    Shortcode attributes.
     * @return   string    Rendered shortcode.
     */
    public function tripplan_calculator_shortcode($atts) {
        // Convert input attributes to lowercase
        $atts = array_change_key_case($atts, CASE_LOWER);

        $atts = shortcode_atts(
            array(
                'type' => '',
                'fielda' => '',
                'fieldb' => '',
                'fieldc' => '',
            ),
            $atts,
            'tripplan_calculator'
        );

        // Now you can handle the attributes as before
        $atts['fieldA'] = $atts['fielda'];
        $atts['fieldB'] = $atts['fieldb'];
        $atts['fieldC'] = $atts['fieldc'];
        
        // Sanitize JSON in fields
        if (!empty($atts['fieldA'])) {
            // Strip slashes that WordPress might have added
            $atts['fieldA'] = stripslashes($atts['fieldA']);
        }
        
        if (!empty($atts['fieldB'])) {
            $atts['fieldB'] = stripslashes($atts['fieldB']);
        }
        
        // Increment calculator count for unique IDs
        self::$calculator_count++;
        $calculator_id = 'tripplan-calculator-' . self::$calculator_count;
        
        // Get plugin options
        $options = get_option('tripplan_options', array());
        
        // Check for required API key
        if (empty($options['public_key'])) {
            return '<div class="tripplan-error">' . esc_html__('TripPlan Calculator requires API keys. Please configure them in the plugin settings.', 'tripplan') . '</div>';
        }
        
        // Get calculation display setting from options
        $calculation_display = isset($options['calculation_display']) ? $options['calculation_display'] : 'external';
        
        // Generate inline styles based on options
        $container_style = $this->generate_container_style($options);
        $button_style = $this->generate_button_style($options);
        
        // Get the template
        ob_start();
        include TRIPPLAN_PLUGIN_DIR . 'templates/calculator-template.php';
        $output = ob_get_clean();
        
        // Add read more link after the result container if applicable
        // Only show read more links when calculation display is inline
        if ($calculation_display === 'inline') {
            // If no type is specified, use the default 'calculators' type
            $calculator_type = !empty($atts['type']) ? $atts['type'] : 'calculators';
            $read_more_html = $this->calculator->get_read_more_html($calculator_type);
            
            if (!empty($read_more_html)) {
                // Try all possible insertion points to ensure the read more HTML is added
                
                // First attempt: look for the result container closing div with comment
                if (strpos($output, '</div><!-- /.tripplan-result-container -->') !== false) {
                    $output = str_replace(
                        '</div><!-- /.tripplan-result-container -->',
                        $read_more_html . '</div><!-- /.tripplan-result-container -->',
                        $output
                    );
                }
                // Second attempt: try a simpler pattern
                elseif (strpos($output, '<div class="tripplan-loading"') !== false) {
                    $output = str_replace(
                        '<div class="tripplan-loading"',
                        $read_more_html . '<div class="tripplan-loading"',
                        $output
                    );
                }
                // Final fallback: add it at the end of the calculator container
                else {
                    $output = str_replace(
                        '</div><!-- /.tripplan-calculator -->',
                        $read_more_html . '</div><!-- /.tripplan-calculator -->',
                        $output
                    );
                }
            }
        }
        
        return $output;
    }
    
    /**
     * Generate inline styles for the calculator container.
     *
     * @since    1.0.0
     * @param    array    $options    Plugin options.
     * @return   string    Inline CSS.
     */
    private function generate_container_style($options) {
        $style = '';
        
        // Border
        if (!empty($options['border_width']) && !empty($options['border_style'])) {
            $style .= 'border-width:' . esc_attr($options['border_width']) . 'px;';
            $style .= 'border-style:' . esc_attr($options['border_style']) . ';';
            
            if (!empty($options['border_color'])) {
                $style .= 'border-color:' . esc_attr($options['border_color']) . ';';
            }
        }
        
        // Border radius
        if (!empty($options['border_radius'])) {
            $style .= 'border-radius:' . esc_attr($options['border_radius']) . 'px;';
        }
        
        // Background color
        if (!empty($options['background_color'])) {
            $style .= 'background-color:' . esc_attr($options['background_color']) . ';';
        }
        
        // Font size
        if (!empty($options['font_size'])) {
            switch ($options['font_size']) {
                case 'small':
                    $style .= 'font-size:0.9em;';
                    break;
                case 'medium':
                    $style .= 'font-size:1em;';
                    break;
                case 'large':
                    $style .= 'font-size:1.2em;';
                    break;
            }
        }
        
        return $style;
    }
    
    /**
     * Generate inline styles for the calculator button.
     *
     * @since    1.0.0
     * @param    array    $options    Plugin options.
     * @return   string    Inline CSS.
     */
    private function generate_button_style($options) {
        $style = '';
        
        // Border
        if (!empty($options['button_border_width']) && !empty($options['button_border_style'])) {
            $style .= 'border-width:' . esc_attr($options['button_border_width']) . 'px;';
            $style .= 'border-style:' . esc_attr($options['button_border_style']) . ';';
            
            if (!empty($options['button_border_color'])) {
                $style .= 'border-color:' . esc_attr($options['button_border_color']) . ';';
            }
        }
        
        // Border radius
        if (!empty($options['button_border_radius'])) {
            $style .= 'border-radius:' . esc_attr($options['button_border_radius']) . 'px;';
        }
        
        // Background color
        if (!empty($options['button_background_color'])) {
            $style .= 'background-color:' . esc_attr($options['button_background_color']) . ';';
        }
        
        // Text color
        if (!empty($options['button_text_color'])) {
            $style .= 'color:' . esc_attr($options['button_text_color']) . ';';
        }
        
        return $style;
    }

    /**
     * Shortcode to display the map.
     *
     * @since    1.0.0
     * @param    array    $atts    Shortcode attributes.
     * @return   string    Rendered shortcode.
     */
    public function tripplan_map_shortcode($atts) {
        // Normalize attribute keys to lowercase
        $atts = array_change_key_case((array) $atts, CASE_LOWER);
        
        // Default attributes
        $atts = shortcode_atts(
            array(
                'height' => '400px',
            ),
            $atts
        );
        
        // Include the map template
        if (!file_exists(TRIPPLAN_PLUGIN_DIR . 'templates/map-template.php')) {
            return '<p>Map template not found!</p>';
        }
        
        require_once TRIPPLAN_PLUGIN_DIR . 'templates/map-template.php';
        return render_map_block($atts);
    }

    /**
     * Shortcode to display the POI.
     *
     * @since    1.0.0
     * @param    array    $atts    Shortcode attributes.
     * @param    string   $content Shortcode content.
     * @return   string    Rendered shortcode.
     */
    public function tripplan_poi_shortcode($atts, $content = null) {
        // Normalize attribute keys to lowercase
        $atts = array_change_key_case((array) $atts, CASE_LOWER);
        
        // Default attributes
        $atts = shortcode_atts(
            array(
                'key' => '',
                'name' => $content,
                'country' => '',
                'countrycode' => '',
                'state' => '',
                'city' => '',
                'lng' => '',
                'lat' => '',
                'tags' => '',
                'website' => '',
                'duration' => '',
                'presentation' => 'inline',
            ),
            $atts
        );
        
        // Include the POI template
        if (!file_exists(TRIPPLAN_PLUGIN_DIR . 'templates/poi-template.php')) {
            return '<p>POI template not found!</p>';
        }
        
        require_once TRIPPLAN_PLUGIN_DIR . 'templates/poi-template.php';
        return render_poi_block($atts);
    }

    /**
     * Shortcode to display the plan.
     *
     * @since    1.0.0
     * @param    array    $atts    Shortcode attributes.
     * @return   string    Rendered shortcode.
     */
    public function tripplan_plan_shortcode($atts) {
        // Normalize attribute keys to lowercase
        $atts = array_change_key_case((array) $atts, CASE_LOWER);
        
        // Default attributes
        $atts = shortcode_atts(
            array(
                'title' => 'Trip Itinerary',
                'headinglevel' => 'h2',
            ),
            $atts
        );
        
        // Include the plan template
        if (!file_exists(TRIPPLAN_PLUGIN_DIR . 'templates/plan-template.php')) {
            return '<p>Plan template not found!</p>';
        }
        
        require_once TRIPPLAN_PLUGIN_DIR . 'templates/plan-template.php';
        return render_plan_block($atts);
    }
}
