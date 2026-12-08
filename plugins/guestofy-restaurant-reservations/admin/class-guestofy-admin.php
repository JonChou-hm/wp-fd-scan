<?php

/**
 * @link       http://southcorner.io/
 * @since      1.0.0
 *
 * @package    Guestofy
 * @subpackage Guestofy/admin
 */

defined( 'ABSPATH' ) || exit;

/**
 * @package    Guestofy
 * @subpackage Guestofy/admin
 * @author     Southcorner Web Development <mike@southcorner.io>
 */
class Guestofy_Admin
{

    /**
     * @since 1.0.0
     */
    public function __construct()
    {

        $this->load_dependencies();

    }

    /**
     * Load the required dependencies for the admin facing functionality.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function load_dependencies()
    {
        require_once plugin_dir_path( __FILE__ ) . 'class-guestofy-admin-woocommerce.php';
        require_once plugin_dir_path( __FILE__ ) . 'class-guestofy-admin-menus.php';
        require_once plugin_dir_path( __FILE__ ) . 'class-guestofy-admin-dashboard.php';
        require_once plugin_dir_path( __FILE__ ) . 'class-guestofy-admin-settings.php';
        require_once plugin_dir_path( __FILE__ ) . 'class-guestofy-admin-meta-boxes.php';
        require_once plugin_dir_path( __FILE__ ) . 'class-guestofy-admin-assets.php';
        require_once plugin_dir_path( __FILE__ ) . 'class-guestofy-admin-post-types.php';

    }

}