<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Brightery_Conversion_Toolkit_Assets {
    private $settings;

    public function __construct( Brightery_Conversion_Toolkit_Settings $settings ) {
        $this->settings = $settings;
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend' ) );
    }

    public function enqueue_admin( $hook ) {
        if ( ! Brightery_Conversion_Toolkit_Admin::is_brightery_conversion_toolkit_screen( $hook ) ) {
            return;
        }

        wp_enqueue_style(
            'brightery-conversion-toolkit-admin',
            BRIGHTERY_CONVERSION_TOOLKIT_URL . 'assets/admin/admin.css',
            array(),
            BRIGHTERY_CONVERSION_TOOLKIT_VERSION
        );

        wp_enqueue_script(
            'brightery-conversion-toolkit-admin',
            BRIGHTERY_CONVERSION_TOOLKIT_URL . 'assets/admin/admin.js',
            array( 'jquery' ),
            BRIGHTERY_CONVERSION_TOOLKIT_VERSION,
            true
        );
    }

    public function enqueue_frontend() {
        if ( is_admin() ) {
            return;
        }

        if ( ! Brightery_Conversion_Toolkit_Conditions::is_wc_active() ) {
            return;
        }

        if ( ! $this->is_allowed_page() ) {
            return;
        }

        wp_enqueue_style(
            'brightery-conversion-toolkit',
            BRIGHTERY_CONVERSION_TOOLKIT_URL . 'assets/frontend/brightery-conversion-toolkit.css',
            array(),
            BRIGHTERY_CONVERSION_TOOLKIT_VERSION
        );

        wp_enqueue_script(
            'brightery-conversion-toolkit',
            BRIGHTERY_CONVERSION_TOOLKIT_URL . 'assets/frontend/brightery-conversion-toolkit.js',
            array(),
            BRIGHTERY_CONVERSION_TOOLKIT_VERSION,
            true
        );

        $settings = $this->settings->get_all();

        $sales_items = ! empty( $settings['modules']['sales_pop'] ) ? Brightery_Conversion_Toolkit_Sales_Pop::get_items( $settings ) : array();
        $countdown_end = ! empty( $settings['modules']['countdown'] ) ? Brightery_Conversion_Toolkit_Countdown::get_end_time( $settings ) : '';
        $exit_copy = ! empty( $settings['modules']['exit_intent'] ) ? Brightery_Conversion_Toolkit_Exit_Intent::get_copy( $settings ) : array();
        $sticky_atc = ! empty( $settings['modules']['sticky_atc'] ) ? Brightery_Conversion_Toolkit_Sticky_ATC::get_product_data() : array();

        $localized = array(
            'modules'    => $settings['modules'],
            'targeting'  => $settings['targeting'],
            'salesPop'   => $settings['sales_pop'],
            'salesItems' => $sales_items,
            'countdown'  => array(
                'end' => $countdown_end,
            ),
            'exitIntent' => $exit_copy,
            'exitIntentSettings' => array(
                'delay'            => isset( $settings['exit_intent']['delay'] ) ? absint( $settings['exit_intent']['delay'] ) : 3,
                'once_per_session' => ! empty( $settings['exit_intent']['once_per_session'] ) ? 1 : 0,
            ),
            'stickyAtc'  => $sticky_atc,
            'preview'    => $this->is_preview_mode() ? 1 : 0,
        );

        wp_localize_script( 'brightery-conversion-toolkit', 'brighteryConversionToolkitSettings', $localized );
    }

    private function is_allowed_page() {
        $target = $this->settings->get( array( 'targeting', 'pages' ), 'wc_all' );

        if ( 'product_only' === $target ) {
            return Brightery_Conversion_Toolkit_Conditions::is_product_page();
        }

        return Brightery_Conversion_Toolkit_Conditions::is_wc_page();
    }


    private function is_preview_mode() {
        $preview = filter_input( INPUT_GET, 'brightery_conversion_toolkit_preview', FILTER_VALIDATE_INT );

        return ! empty( $preview );
    }
}
