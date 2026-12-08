<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class IntentWay {

    public function run() {
        add_action( 'init', array( $this, 'load_textdomain' ) );
        require_once INTENTWAY_DIR . 'includes/class-intentway-phone-countries.php';
        if ( is_admin() ) {
            require_once INTENTWAY_DIR . 'admin/class-intentway-admin.php';
            $admin = new IntentWay_Admin();
            $admin->register_hooks();
        }

        require_once INTENTWAY_DIR . 'public/class-intentway-public.php';
        $public = new IntentWay_Public();
        $public->register_hooks();
    }

    public function load_textdomain() {
        load_plugin_textdomain( 'intentway', false, dirname( plugin_basename( INTENTWAY_FILE ) ) . '/languages/' );
    }

}
