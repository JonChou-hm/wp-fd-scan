<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Brightery_Conversion_Toolkit_Admin {
    private $settings;
    private static $screen_id = '';

    public function __construct( Brightery_Conversion_Toolkit_Settings $settings ) {
        $this->settings = $settings;

        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_notices', array( $this, 'maybe_show_wc_notice' ) );
    }

    public static function is_brightery_conversion_toolkit_screen( $hook ) {
        return ! empty( self::$screen_id ) && $hook === self::$screen_id;
    }

    public function register_menu() {
        $capability = $this->get_capability();
        $parent     = Brightery_Conversion_Toolkit_Conditions::is_wc_active() ? 'woocommerce' : 'options-general.php';

        self::$screen_id = add_submenu_page(
            $parent,
            __( 'Brightery Conversion Toolkit for WooCommerce', 'brightery-conversion-toolkit' ),
            __( 'Brightery Conversion Toolkit for WooCommerce', 'brightery-conversion-toolkit' ),
            $capability,
            'brightery-conversion-toolkit',
            array( $this, 'render_page' )
        );
    }

    public function register_settings() {
        register_setting(
            'brightery_conversion_toolkit',
            Brightery_Conversion_Toolkit_Settings::OPTION_KEY,
            array( $this, 'sanitize_settings' )
        );
    }

    public function render_page() {
        if ( ! current_user_can( $this->get_capability() ) ) {
            return;
        }

        $settings  = $this->settings->get_all();
        $templates = $this->get_templates();

        echo '<div class="wrap brightery-conversion-toolkit-admin">';
        echo '<h1>' . esc_html__( 'Brightery Conversion Toolkit for WooCommerce', 'brightery-conversion-toolkit' ) . '</h1>';

        echo '<form method="post" action="options.php">';
        settings_fields( 'brightery_conversion_toolkit' );

        echo '<div class="brightery-conversion-toolkit-grid">';

        $this->render_card_open( __( 'Modules', 'brightery-conversion-toolkit' ) );
        $this->render_toggle( 'sales_pop', __( 'Sales Pop (Social Proof)', 'brightery-conversion-toolkit' ), $settings );
        $this->render_toggle( 'sticky_atc', __( 'Sticky Add to Cart', 'brightery-conversion-toolkit' ), $settings );
        $this->render_toggle( 'countdown', __( 'Countdown (Urgency)', 'brightery-conversion-toolkit' ), $settings );
        $this->render_toggle( 'exit_intent', __( 'Exit Intent', 'brightery-conversion-toolkit' ), $settings );
        $this->render_card_close();

        $this->render_card_open( __( 'Display & Templates', 'brightery-conversion-toolkit' ) );
        $this->render_select(
            'sales_pop[template]',
            __( 'Sales Pop Template', 'brightery-conversion-toolkit' ),
            $settings['sales_pop']['template'],
            $templates
        );
        $this->render_select(
            'sales_pop[position]',
            __( 'Sales Pop Position', 'brightery-conversion-toolkit' ),
            $settings['sales_pop']['position'],
            array(
                'bottom_left'  => __( 'Bottom Left', 'brightery-conversion-toolkit' ),
                'bottom_right' => __( 'Bottom Right', 'brightery-conversion-toolkit' ),
                'top_left'     => __( 'Top Left', 'brightery-conversion-toolkit' ),
                'top_right'    => __( 'Top Right', 'brightery-conversion-toolkit' ),
            )
        );
        echo '<div class="brightery-conversion-toolkit-template-preview" data-preview="sales-pop">';
        echo '<div class="brightery-conversion-toolkit-toast brightery-conversion-toolkit-template-' . esc_attr( $settings['sales_pop']['template'] ) . '">';
        echo esc_html__( 'Someone purchased Sample Product 5 minutes ago', 'brightery-conversion-toolkit' );
        echo '</div>';
        echo '</div>';
        $this->render_card_close();

        $this->render_card_open( __( 'Sales Pop', 'brightery-conversion-toolkit' ) );
        $this->render_number(
            'sales_pop[interval]',
            __( 'Toast Interval (seconds)', 'brightery-conversion-toolkit' ),
            $settings['sales_pop']['interval'],
            3,
            60
        );
        $this->render_number(
            'sales_pop[max_toasts]',
            __( 'Max Toasts per Session', 'brightery-conversion-toolkit' ),
            $settings['sales_pop']['max_toasts'],
            1,
            20
        );
        $this->render_card_close();

        $this->render_card_open( __( 'Countdown', 'brightery-conversion-toolkit' ) );
        $this->render_text(
            'countdown[global_end]',
            __( 'Global End Time (ISO 8601)', 'brightery-conversion-toolkit' ),
            $settings['countdown']['global_end'],
            '2026-12-31T23:59'
        );
        echo '<p class="description">' . esc_html__( 'Per-product override can be set on the product edit screen.', 'brightery-conversion-toolkit' ) . '</p>';
        $this->render_card_close();

        $this->render_card_open( __( 'Exit Intent', 'brightery-conversion-toolkit' ) );
        $this->render_text(
            'exit_intent[title]',
            __( 'Title', 'brightery-conversion-toolkit' ),
            $settings['exit_intent']['title']
        );
        $this->render_textarea(
            'exit_intent[message]',
            __( 'Message', 'brightery-conversion-toolkit' ),
            $settings['exit_intent']['message']
        );
        $this->render_text(
            'exit_intent[button_text]',
            __( 'Button Text', 'brightery-conversion-toolkit' ),
            $settings['exit_intent']['button_text']
        );
        $this->render_number(
            'exit_intent[delay]',
            __( 'Delay Before Trigger (seconds)', 'brightery-conversion-toolkit' ),
            $settings['exit_intent']['delay'],
            0,
            30
        );
        $this->render_checkbox(
            'exit_intent[once_per_session]',
            __( 'Show Once per Session', 'brightery-conversion-toolkit' ),
            ! empty( $settings['exit_intent']['once_per_session'] )
        );
        $this->render_checkbox(
            'exit_intent[exclude_checkout]',
            __( 'Exclude Cart and Checkout', 'brightery-conversion-toolkit' ),
            ! empty( $settings['exit_intent']['exclude_checkout'] )
        );
        $this->render_card_close();

        $this->render_card_open( __( 'Targeting Rules', 'brightery-conversion-toolkit' ) );
        $this->render_select(
            'targeting[pages]',
            __( 'Pages', 'brightery-conversion-toolkit' ),
            $settings['targeting']['pages'],
            array(
                'product_only' => __( 'Product Pages Only', 'brightery-conversion-toolkit' ),
                'wc_all'       => __( 'All WooCommerce Pages', 'brightery-conversion-toolkit' ),
            )
        );
        $this->render_select(
            'targeting[devices]',
            __( 'Devices', 'brightery-conversion-toolkit' ),
            $settings['targeting']['devices'],
            array(
                'all'     => __( 'All Devices', 'brightery-conversion-toolkit' ),
                'desktop' => __( 'Desktop Only', 'brightery-conversion-toolkit' ),
                'mobile'  => __( 'Mobile Only', 'brightery-conversion-toolkit' ),
            )
        );
        $this->render_card_close();

        $this->render_card_open( __( 'License', 'brightery-conversion-toolkit' ) );
        echo '<p class="description">' . esc_html__( 'License management will appear here in the Pro release.', 'brightery-conversion-toolkit' ) . '</p>';
        $this->render_card_close();

        $this->render_card_open( __( 'Troubleshooting', 'brightery-conversion-toolkit' ) );
        echo '<p class="description">' . esc_html__( 'Use ?brightery_conversion_toolkit_preview=1 on any product page to force modules to display for testing.', 'brightery-conversion-toolkit' ) . '</p>';
        $this->render_card_close();

        echo '</div>';

        submit_button( __( 'Save Changes', 'brightery-conversion-toolkit' ) );
        echo '</form>';
        echo '</div>';
    }

    public function sanitize_settings( $input ) {
        $defaults = $this->settings->get_defaults();
        $clean    = $defaults;
        $input    = is_array( $input ) ? $input : array();

        $clean['modules']['sales_pop']  = ! empty( $input['modules']['sales_pop'] ) ? 1 : 0;
        $clean['modules']['sticky_atc'] = ! empty( $input['modules']['sticky_atc'] ) ? 1 : 0;
        $clean['modules']['countdown']  = ! empty( $input['modules']['countdown'] ) ? 1 : 0;
        $clean['modules']['exit_intent']= ! empty( $input['modules']['exit_intent'] ) ? 1 : 0;

        $pages = isset( $input['targeting']['pages'] ) ? sanitize_text_field( $input['targeting']['pages'] ) : $defaults['targeting']['pages'];
        $clean['targeting']['pages'] = in_array( $pages, array( 'product_only', 'wc_all' ), true ) ? $pages : $defaults['targeting']['pages'];

        $devices = isset( $input['targeting']['devices'] ) ? sanitize_text_field( $input['targeting']['devices'] ) : $defaults['targeting']['devices'];
        $clean['targeting']['devices'] = in_array( $devices, array( 'all', 'desktop', 'mobile' ), true ) ? $devices : $defaults['targeting']['devices'];

        $clean['sales_pop']['interval']   = isset( $input['sales_pop']['interval'] ) ? max( 3, min( 60, absint( $input['sales_pop']['interval'] ) ) ) : $defaults['sales_pop']['interval'];
        $clean['sales_pop']['max_toasts'] = isset( $input['sales_pop']['max_toasts'] ) ? max( 1, min( 20, absint( $input['sales_pop']['max_toasts'] ) ) ) : $defaults['sales_pop']['max_toasts'];

        $template = isset( $input['sales_pop']['template'] ) ? sanitize_text_field( $input['sales_pop']['template'] ) : $defaults['sales_pop']['template'];
        $templates = array_keys( $this->get_templates() );
        $clean['sales_pop']['template'] = in_array( $template, $templates, true ) ? $template : $defaults['sales_pop']['template'];

        $position = isset( $input['sales_pop']['position'] ) ? sanitize_text_field( $input['sales_pop']['position'] ) : $defaults['sales_pop']['position'];
        $positions = array( 'bottom_left', 'bottom_right', 'top_left', 'top_right' );
        $clean['sales_pop']['position'] = in_array( $position, $positions, true ) ? $position : $defaults['sales_pop']['position'];

        $clean['countdown']['global_end'] = '';
        if ( ! empty( $input['countdown']['global_end'] ) ) {
            $normalized = $this->normalize_iso( sanitize_text_field( $input['countdown']['global_end'] ) );
            $clean['countdown']['global_end'] = $normalized;
        }

        $clean['exit_intent']['title']       = isset( $input['exit_intent']['title'] ) ? sanitize_text_field( $input['exit_intent']['title'] ) : $defaults['exit_intent']['title'];
        $clean['exit_intent']['message']     = isset( $input['exit_intent']['message'] ) ? sanitize_textarea_field( $input['exit_intent']['message'] ) : $defaults['exit_intent']['message'];
        $clean['exit_intent']['button_text'] = isset( $input['exit_intent']['button_text'] ) ? sanitize_text_field( $input['exit_intent']['button_text'] ) : $defaults['exit_intent']['button_text'];
        $clean['exit_intent']['delay']       = isset( $input['exit_intent']['delay'] ) ? max( 0, min( 30, absint( $input['exit_intent']['delay'] ) ) ) : $defaults['exit_intent']['delay'];
        $clean['exit_intent']['once_per_session'] = ! empty( $input['exit_intent']['once_per_session'] ) ? 1 : 0;
        $clean['exit_intent']['exclude_checkout'] = ! empty( $input['exit_intent']['exclude_checkout'] ) ? 1 : 0;

        return $clean;
    }

    private function normalize_iso( $value ) {
        $timestamp = strtotime( $value );
        if ( ! $timestamp ) {
            return '';
        }

        return wp_date( 'Y-m-d\TH:i', $timestamp );
    }

    private function render_card_open( $title ) {
        echo '<div class="brightery-conversion-toolkit-card">';
        echo '<h2>' . esc_html( $title ) . '</h2>';
    }

    private function render_card_close() {
        echo '</div>';
    }

    private function render_toggle( $key, $label, $settings ) {
        $checked = ! empty( $settings['modules'][ $key ] );
        $name    = 'brightery_conversion_toolkit_settings[modules][' . $key . ']';

        echo '<label class="brightery-conversion-toolkit-toggle">';
        echo '<input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . ' />';
        echo '<span>' . esc_html( $label ) . '</span>';
        echo '</label>';
    }

    private function render_checkbox( $key, $label, $checked ) {
        $name = $this->build_name( $key );
        echo '<label class="brightery-conversion-toolkit-toggle">';
        echo '<input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . ' />';
        echo '<span>' . esc_html( $label ) . '</span>';
        echo '</label>';
    }

    private function render_text( $key, $label, $value, $placeholder = '' ) {
        $name = $this->build_name( $key );
        echo '<label class="brightery-conversion-toolkit-field">';
        echo '<span>' . esc_html( $label ) . '</span>';
        echo '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '" />';
        echo '</label>';
    }

    private function render_textarea( $key, $label, $value ) {
        $name = $this->build_name( $key );
        echo '<label class="brightery-conversion-toolkit-field">';
        echo '<span>' . esc_html( $label ) . '</span>';
        echo '<textarea name="' . esc_attr( $name ) . '" rows="3">' . esc_textarea( $value ) . '</textarea>';
        echo '</label>';
    }

    private function render_number( $key, $label, $value, $min, $max ) {
        $name = $this->build_name( $key );
        echo '<label class="brightery-conversion-toolkit-field">';
        echo '<span>' . esc_html( $label ) . '</span>';
        echo '<input type="number" min="' . esc_attr( $min ) . '" max="' . esc_attr( $max ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
        echo '</label>';
    }

    private function render_select( $key, $label, $value, $options ) {
        $name = $this->build_name( $key );
        echo '<label class="brightery-conversion-toolkit-field">';
        echo '<span>' . esc_html( $label ) . '</span>';
        echo '<select name="' . esc_attr( $name ) . '">';

        foreach ( $options as $option_value => $option_label ) {
            echo '<option value="' . esc_attr( $option_value ) . '" ' . selected( $value, $option_value, false ) . '>' . esc_html( $option_label ) . '</option>';
        }

        echo '</select>';
        echo '</label>';
    }

    private function build_name( $key ) {
        $key = str_replace( '[', '][', $key );
        return 'brightery_conversion_toolkit_settings[' . $key . ']';
    }

    private function get_templates() {
        $path = BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'assets/templates/templates.json';
        if ( ! file_exists( $path ) ) {
            return array(
                'classic' => __( 'Classic', 'brightery-conversion-toolkit' ),
            );
        }

        $raw = file_get_contents( $path );
        if ( ! $raw ) {
            return array(
                'classic' => __( 'Classic', 'brightery-conversion-toolkit' ),
            );
        }

        $json = json_decode( $raw, true );
        if ( ! is_array( $json ) ) {
            return array(
                'classic' => __( 'Classic', 'brightery-conversion-toolkit' ),
            );
        }

        $templates = array();
        foreach ( $json as $template ) {
            if ( empty( $template['id'] ) || empty( $template['label'] ) ) {
                continue;
            }
            $templates[ $template['id'] ] = $template['label'];
        }

        if ( empty( $templates ) ) {
            $templates['classic'] = __( 'Classic', 'brightery-conversion-toolkit' );
        }

        return $templates;
    }

    private function get_capability() {
        return Brightery_Conversion_Toolkit_Conditions::is_wc_active() ? 'manage_woocommerce' : 'manage_options';
    }

    public function maybe_show_wc_notice() {
        if ( Brightery_Conversion_Toolkit_Conditions::is_wc_active() ) {
            return;
        }

        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || 'plugins' !== $screen->id ) {
            return;
        }

        echo '<div class="notice notice-warning">';
        echo '<p>' . esc_html__( 'Brightery Conversion Toolkit for WooCommerce requires WooCommerce to enable storefront modules. Activate WooCommerce to unlock all features.', 'brightery-conversion-toolkit' ) . '</p>';
        echo '</div>';
    }
}
