<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class HFADC_Shortcode {
    public function __construct() {
        add_shortcode( 'hfadc_domain_checker', [ $this, 'render_shortcode' ] );
    }

    public function render_shortcode( $atts ) {
        // FREE version: shortcode is always active.


        wp_enqueue_style( 'hfadc-frontend-styles', HFADC_PLUGIN_URL . 'assets/css/hdc-frontend-styles.css', [], HFADC_VERSION );
        wp_enqueue_script( 'hfadc-frontend-script', HFADC_PLUGIN_URL . 'assets/js/hdc-frontend-script.js', [ 'jquery' ], HFADC_VERSION, true );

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
        wp_localize_script( 'hfadc-frontend-script', 'hfadc_ajax_obj', $ajax_data );
        
        // Inline nonce to ensure it's available regardless of script loading order
        $inline_script = 'if (typeof hfadc_ajax_obj === "undefined") { var hfadc_ajax_obj = ' . wp_json_encode( $ajax_data ) . '; }';
        wp_add_inline_script( 'hfadc-frontend-script', $inline_script, 'before' );

        // Get all options
        $placeholder_text = hfadc_translate_string( hfadc_get_option('placeholder_text', __('Enter your desired domain name...', 'hostingforall-domain-checker')), 'placeholder_text' );
        $button_text = hfadc_translate_string( hfadc_get_option('button_text', __('Check', 'hostingforall-domain-checker')), 'button_text' );
        $input_font_size = hfadc_get_option('input_font_size');
        $input_bg_color = hfadc_get_option('input_bg_color');
        $button_bg = hfadc_get_option('button_bg');
        $button_text_color = hfadc_get_option('button_color');
        $button_bg_hover = hfadc_get_option('button_bg_hover');
        $border_radius = hfadc_get_option('border_radius');
        $input_border_color = hfadc_get_option('input_border_color');
        $text_color_available = hfadc_get_option('text_color_available');
        $text_color_unavailable = hfadc_get_option('text_color_unavailable');
        $enable_box_shadow = hfadc_get_option('enable_box_shadow');

        ob_start();

        // Generate dynamic CSS
        $unique_class = sanitize_html_class( 'hdc-container-' . uniqid() );
        $dynamic_css = '';
        if ( !empty($button_bg_hover) ) {
            $dynamic_css .= ".{$unique_class} .hdc-submit-btn:hover { background-color: " . esc_attr($button_bg_hover) . " !important; }";
        }
        if ( !empty($border_radius) ) {
            $dynamic_css .= ".{$unique_class} .hdc-domain-input { border-radius: " . esc_attr($border_radius) . " 0 0 " . esc_attr($border_radius) . " !important; }";
            $dynamic_css .= ".{$unique_class} .hdc-submit-btn { border-radius: 0 " . esc_attr($border_radius) . " " . esc_attr($border_radius) . " 0 !important; }";
        }
        if ( !empty($input_border_color) ) {
            $dynamic_css .= ".{$unique_class} .hdc-domain-input, .{$unique_class} .hdc-submit-btn { border-color: " . esc_attr($input_border_color) . " !important; }";
        }
        if ( !empty($text_color_available) ) {
            $dynamic_css .= ".{$unique_class} .hdc-result-item.available p { color: " . esc_attr($text_color_available) . " !important; }";
        }
        if ( !empty($text_color_unavailable) ) {
            $dynamic_css .= ".{$unique_class} .hdc-result-item.unavailable p { color: " . esc_attr($text_color_unavailable) . " !important; }";
        }
        if ( !empty($input_font_size) ) {
            $dynamic_css .= ".{$unique_class} .hdc-domain-input, .{$unique_class} .hdc-submit-btn { font-size: " . esc_attr($input_font_size) . " !important; }";
        }
        if ( $enable_box_shadow == '1' ) {
            $dynamic_css .= ".{$unique_class} { box-shadow: 0 5px 20px rgba(0,0,0,0.08); border: 1px solid #EAEAEA; padding: 15px; border-radius: 5px; }";
        }
        if ( '' !== $dynamic_css ) {
              wp_add_inline_style( 'hfadc-frontend-styles', wp_strip_all_tags( $dynamic_css ) );
        }
        ?>
        <div class="hdc-container <?php echo esc_attr( $unique_class ); ?>">
            <form id="hdc-domain-checker-form" class="hdc-form" data-nonce="<?php echo esc_attr( $ajax_data['nonce'] ); ?>" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
                <input 
                    type="text" 
                    name="domain_input" 
                    class="hdc-domain-input" 
                    placeholder="<?php echo esc_attr( $placeholder_text ); ?>" 
                    style="<?php echo $input_bg_color ? 'background-color: '.esc_attr($input_bg_color).';' : ''; ?>"
                >
                <button type="submit" class="hdc-submit-btn" style="<?php echo $button_bg ? 'background-color: '.esc_attr($button_bg).';' : ''; ?> <?php echo $button_text_color ? 'color: '.esc_attr($button_text_color).';' : ''; ?>">
                    <?php echo esc_html( $button_text ); ?>
                </button>
            </form>
            <div id="hdc-results-container" class="hdc-results-container"></div>
        </div>
        <?php
        return ob_get_clean();
    }
}