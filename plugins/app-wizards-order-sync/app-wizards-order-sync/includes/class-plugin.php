<?php

/**
 * Plugin bootstrap.
 *
 * @package AppWizards\OrdersToGoogleSheets
 */
namespace AppWizards\OrdersToGoogleSheets;

defined( 'ABSPATH' ) || exit;
/**
 * Main plugin class. Wires every component together.
 */
final class Plugin {
    /**
     * Singleton instance.
     *
     * @var Plugin|null
     */
    private static $instance = null;

    /**
     * Get or create the instance.
     *
     * @return Plugin
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Hook everything up.
     */
    private function __construct() {
        if ( !Compat::woocommerce_ok() ) {
            add_action( 'admin_notices', array(Compat::class, 'missing_notice') );
            return;
        }
        if ( is_admin() ) {
            new Admin();
        }
        $this->init_features();
    }

    /**
     * Register the feature classes this plugin ships.
     * Add one line per feature; keep features in includes/class-*.php.
     */
    private function init_features() {
        new Sync();
        $this->init_pro();
        if ( is_admin() ) {
            new AdminPage();
        }
        do_action( 'otgs_init', $this );
    }

    /**
     * Pro features. The free version is built without them, so there this loads nothing.
     */
    private function init_pro() {
        if ( !otgs_fs() ) {
            return;
        }
    }

}
