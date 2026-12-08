<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

class HFADC_Elementor_Widget extends \Elementor\Widget_Base {

    private function is_pro_installed() {
        return function_exists( 'hfadc_is_pro_plugin_active' ) && hfadc_is_pro_plugin_active();
    }

    public function get_name() {
        return 'hfadc_domain_checker';
    }

    public function get_title() {
        return __( 'HFA Domain Checker', 'hostingforall-domain-checker' );
    }

    public function get_icon() {
        return 'eicon-search';
    }

    public function get_categories() {
        return [ 'general' ];
    }
    
    public function get_script_depends() {
        wp_register_script( 'hfadc-elementor-frontend', plugin_dir_url(__FILE__) . '../assets/js/hdc-elementor-frontend.js', ['jquery', 'elementor-frontend'], HFADC_VERSION, true);
        
        $ajax_data = [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'hfadc_check_domain_nonce' ),
             'texts'    => [
                'available'    => hfadc_get_option('text_available', __( 'Available', 'hostingforall-domain-checker' )),
                'unavailable'  => hfadc_get_option('text_unavailable', __( 'Unfortunately, taken', 'hostingforall-domain-checker' )),
                'order_button' => hfadc_get_option('text_order_button', __( 'Order for ${price}', 'hostingforall-domain-checker' )),
                'no_domain'    => __( 'Please enter a domain name.', 'hostingforall-domain-checker' ),
                'error'        => __( 'An unknown error occurred.', 'hostingforall-domain-checker' ),
            ],
            'settings' => [
     'result_button_bg'    => hfadc_get_option('result_button_bg', '#28a745'),
     'result_button_color' => hfadc_get_option('result_button_color', '#ffffff'),
]
        ];
        wp_localize_script( 'hfadc-elementor-frontend', 'hfadc_ajax_obj', $ajax_data );

        return [ 'hfadc-elementor-frontend' ];
    }
    
    public function get_style_depends() {
        wp_register_style( 'hfadc-frontend-styles', plugin_dir_url(__FILE__) . '../assets/css/hdc-frontend-styles.css', [], HFADC_VERSION );
        return [ 'hfadc-frontend-styles' ];
    }

    protected function register_controls() {
    $is_pro_installed = $this->is_pro_installed();
    $is_pro_valid = $is_pro_installed;
    $locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
    $locale = is_string( $locale ) ? strtolower( $locale ) : '';

    $section_form_texts_label = __( 'Form Texts', 'hostingforall-domain-checker' );
    $placeholder_label = _x( 'Placeholder Text', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $placeholder_default = __( 'Enter your desired domain name...', 'hostingforall-domain-checker' );
    $button_text_label = _x( 'Button Text', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $button_text_default = __( 'Check', 'hostingforall-domain-checker' );
    $section_form_style_label = __( 'Form Styling', 'hostingforall-domain-checker' );
    $search_button_bg_label = _x( 'Search Button Background Color', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $search_button_text_label = _x( 'Search Button Text Color', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $font_size_pro_label = _x( 'Font Size (PRO)', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $input_bg_pro_label = _x( 'Input Field Background Color (PRO)', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $button_hover_pro_label = _x( 'Button Background Color (Hover) (PRO)', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $border_radius_pro_label = _x( 'Border Radius (PRO)', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $border_color_pro_label = _x( 'Field & Button Border Color (PRO)', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $box_shadow_pro_label = _x( 'Activate Box Shadow (PRO)', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $results_styling_pro_label = __( 'Results Styling (PRO)', 'hostingforall-domain-checker' );
    $text_available_pro_label = _x( 'Text Color "Available" (PRO)', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $text_taken_pro_label = _x( 'Text Color "Taken" (PRO)', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $order_bg_pro_label = _x( 'Order Button Background Color (PRO)', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $order_text_pro_label = _x( 'Order Button Text Color (PRO)', 'Elementor widget settings', 'hostingforall-domain-checker' );
    $upsell_section_label = __( 'Upgrade for More Options', 'hostingforall-domain-checker' );
    $upsell_title_no_pro = esc_html__( 'Need more control?', 'hostingforall-domain-checker' );
    $upsell_title_pro_not_valid = esc_html__( 'PRO plugin detected', 'hostingforall-domain-checker' );
    $upsell_text_no_pro = esc_html__( 'The separate PRO plugin adds advanced styling and real-time API checking options.', 'hostingforall-domain-checker' );
    $upsell_text_pro_not_valid = esc_html__( 'The PRO plugin is installed. Manage advanced settings in the PRO plugin.', 'hostingforall-domain-checker' );
    $upsell_primary_label_no_pro = esc_html__( 'View PRO', 'hostingforall-domain-checker' );
    $upsell_primary_label_pro_not_valid = esc_html__( 'Open settings', 'hostingforall-domain-checker' );
    $upsell_demo_label = esc_html__( 'View PRO demo', 'hostingforall-domain-checker' );

    // --- Content Tab ---
    $this->start_controls_section(
        'section_content',
        [ 'label' => $section_form_texts_label ]
    );

    $this->add_control(
        'placeholder_text',
        [
            'label' => $placeholder_label,
            'type' => \Elementor\Controls_Manager::TEXT,
            'default' => $placeholder_default,
        ]
    );

    $this->add_control(
        'button_text',
        [
            'label' => $button_text_label,
            'type' => \Elementor\Controls_Manager::TEXT,
            'default' => $button_text_default,
        ]
    );

    $this->end_controls_section();

    // --- Style Tab ---
    $this->start_controls_section(
        'section_form_style',
        [ 'label' => $section_form_style_label, 'tab' => \Elementor\Controls_Manager::TAB_STYLE, ]
    );

    // --- Gratis Opties ---
    $this->add_control(
        'button_bg_color',
        [
            'label' => $search_button_bg_label,
            'type' => \Elementor\Controls_Manager::COLOR,
            'selectors' => [ '{{WRAPPER}} .hdc-submit-btn' => 'background-color: {{VALUE}}' ],
        ]
    );
    $this->add_control(
        'button_text_color',
        [
            'label' => $search_button_text_label,
            'type' => \Elementor\Controls_Manager::COLOR,
            'selectors' => [ '{{WRAPPER}} .hdc-submit-btn' => 'color: {{VALUE}}' ],
        ]
    );

    if ( $is_pro_valid ) {
        $this->add_control(
            'pro_divider_form',
            [
                'type' => \Elementor\Controls_Manager::DIVIDER,
                'style' => 'thick',
            ]
        );

        $this->add_control(
            'input_font_size_pro',
            [
                'label' => $font_size_pro_label,
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => [ 'px', 'em', 'rem' ],
                'selectors' => [
                    '{{WRAPPER}} .hdc-domain-input, {{WRAPPER}} .hdc-submit-btn' => 'font-size: {{SIZE}}{{UNIT}} !important;',
                ],
            ]
        );

        $this->add_control(
            'input_bg_color_pro',
            [
                'label' => $input_bg_pro_label,
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .hdc-domain-input' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'button_bg_hover_color_pro',
            [
                'label' => $button_hover_pro_label,
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .hdc-submit-btn:hover' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'border_radius_pro',
            [
                'label' => $border_radius_pro_label,
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => [ 'px', '%', 'em' ],
                'selectors' => [
                    '{{WRAPPER}} .hdc-domain-input' => 'border-radius: {{SIZE}}{{UNIT}} 0 0 {{SIZE}}{{UNIT}} !important;',
                    '{{WRAPPER}} .hdc-submit-btn' => 'border-radius: 0 {{SIZE}}{{UNIT}} {{SIZE}}{{UNIT}} 0 !important;',
                ],
            ]
        );

        $this->add_control(
            'input_border_color_pro',
            [
                'label' => $border_color_pro_label,
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .hdc-domain-input, {{WRAPPER}} .hdc-submit-btn' => 'border-color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_control(
            'enable_box_shadow_pro',
            [
                'label' => $box_shadow_pro_label,
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'return_value' => 'yes',
                'selectors' => [
                    '{{WRAPPER}} .hdc-container' => 'box-shadow: 0 5px 20px rgba(0,0,0,0.08); border: 1px solid #EAEAEA; padding: 15px; border-radius: 5px;',
                ],
            ]
        );
    }

    $this->end_controls_section();

    if ( $is_pro_valid ) {
        $this->start_controls_section(
            'section_results_style_pro',
            [ 'label' => $results_styling_pro_label, 'tab' => \Elementor\Controls_Manager::TAB_STYLE ]
        );

        $this->add_control(
            'text_color_available_pro',
            [
                'label' => $text_available_pro_label,
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .hdc-result-item.available p' => 'color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_control(
            'text_color_unavailable_pro',
            [
                'label' => $text_taken_pro_label,
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .hdc-result-item.unavailable p' => 'color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_control(
            'result_button_bg_pro',
            [
                'label' => $order_bg_pro_label,
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .add-to-cart-btn' => 'background-color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_control(
            'result_button_color_pro',
            [
                'label' => $order_text_pro_label,
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .add-to-cart-btn' => 'color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->end_controls_section();
    } else {
        $this->start_controls_section(
            'section_pro_upsell',
            [ 'label' => $upsell_section_label, 'tab' => \Elementor\Controls_Manager::TAB_STYLE ]
        );

        $upsell_title = $is_pro_installed
            ? $upsell_title_pro_not_valid
            : $upsell_title_no_pro;

        $upsell_text = $is_pro_installed
            ? $upsell_text_pro_not_valid
            : $upsell_text_no_pro;

        $primary_button_url = $is_pro_installed
            ? admin_url( 'admin.php?page=hfadc_settings&tab=general' )
            : hfadc_get_pro_product_url();

        $primary_button_label = $is_pro_installed
            ? $upsell_primary_label_pro_not_valid
            : $upsell_primary_label_no_pro;

        $this->add_control(
            'pro_notice',
            [
                'type' => \Elementor\Controls_Manager::RAW_HTML,
                'raw' => '<div style="text-align:center; padding: 15px; background-color: #f9f9f9; border: 1px solid #e0e0e0; border-radius: 4px;">' .
                         '<h4 style="margin-top:0; margin-bottom: 10px;">' . $upsell_title . '</h4>' .
                         '<p style="font-size:13px; margin-bottom:15px;">' . $upsell_text . '</p>' .
                         '<a href="' . esc_url( $primary_button_url ) . '" target="_blank" rel="noopener noreferrer" class="elementor-button elementor-button-default">' .
                         $primary_button_label . '</a>' .
                         ' <a href="https://demo.hostingforall.nl/?demo_login=true" target="_blank" rel="noopener noreferrer" class="elementor-button elementor-button-default" style="margin-left:8px; background:#f56e28; border-color:#d35400; color:#fff;">' .
                         $upsell_demo_label . '</a>' .
                         '</div>',
            ]
        );
        $this->end_controls_section();
    }
}

    protected function render() {
        $settings = $this->get_settings_for_display();
        
        // Generate fresh nonce for this render
        $nonce = wp_create_nonce( 'hfadc_check_domain_nonce' );
        $ajax_data = [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => $nonce,
            'texts'    => [
                'available'    => hfadc_get_option('text_available', __( 'Available', 'hostingforall-domain-checker' )),
                'unavailable'  => hfadc_get_option('text_unavailable', __( 'Unfortunately, taken', 'hostingforall-domain-checker' )),
                'order_button' => hfadc_get_option('text_order_button', __( 'Order for ${price}', 'hostingforall-domain-checker' )),
                'no_domain'    => __( 'Please enter a domain name.', 'hostingforall-domain-checker' ),
                'error'        => __( 'An unknown error occurred.', 'hostingforall-domain-checker' ),
            ],
            'settings' => [
                'result_button_bg'    => hfadc_get_option('result_button_bg', '#28a745'),
                'result_button_color' => hfadc_get_option('result_button_color', '#ffffff'),
            ]
        ];
        $inline_script = 'if (typeof hfadc_ajax_obj === "undefined") { var hfadc_ajax_obj = ' . wp_json_encode( $ajax_data ) . '; }';
        wp_add_inline_script( 'hfadc-elementor-frontend', $inline_script, 'before' );
        ?>
        <div class="hdc-container hdc-elementor-widget-container">
            <div class="hdc-form">
                <input type="text" class="hdc-domain-input" placeholder="<?php echo esc_attr($settings['placeholder_text']); ?>">
                <button type="button" class="hdc-submit-btn">
                    <?php echo esc_html($settings['button_text']); ?>
                </button>
            </div>
            <div class="hdc-results-container hdc-elementor-results" style="display:none;"></div>
        </div>
        <?php
    }
}