<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Brightery_Conversion_Toolkit {
    private static $instance = null;

    public $settings;
    public $assets;
    public $admin;
    public $frontend;
    public $countdown;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {
        $this->includes();
        add_action( 'plugins_loaded', array( $this, 'init' ) );
    }

    private function includes() {
        require_once BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'includes/class-brightery-conversion-toolkit-conditions.php';
        require_once BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'includes/class-brightery-conversion-toolkit-settings.php';
        require_once BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'includes/class-brightery-conversion-toolkit-assets.php';
        require_once BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'includes/class-brightery-conversion-toolkit-frontend.php';
        require_once BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'includes/admin/class-brightery-conversion-toolkit-admin.php';
        require_once BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'includes/modules/class-brightery-conversion-toolkit-sales-pop.php';
        require_once BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'includes/modules/class-brightery-conversion-toolkit-sticky-atc.php';
        require_once BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'includes/modules/class-brightery-conversion-toolkit-countdown.php';
        require_once BRIGHTERY_CONVERSION_TOOLKIT_PATH . 'includes/modules/class-brightery-conversion-toolkit-exit-intent.php';
    }

    public function init() {
        load_plugin_textdomain( 'brightery-conversion-toolkit', false, dirname( plugin_basename( BRIGHTERY_CONVERSION_TOOLKIT_FILE ) ) . '/languages' );

        $this->settings = new Brightery_Conversion_Toolkit_Settings();
        $this->assets   = new Brightery_Conversion_Toolkit_Assets( $this->settings );
        $this->frontend = new Brightery_Conversion_Toolkit_Frontend( $this->settings );
        $this->countdown = new Brightery_Conversion_Toolkit_Countdown();
        add_action( 'before_woocommerce_init', function() {
            if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BRIGHTERY_CONVERSION_TOOLKIT_FILE, true );
            }
        } );

        if ( is_admin() ) {
            $this->admin = new Brightery_Conversion_Toolkit_Admin( $this->settings );
        }
    }
}
