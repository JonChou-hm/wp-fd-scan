<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       http://southcorner.io/
 * @since      1.0.0
 *
 * @package    Guestofy
 * @subpackage Guestofy/public
 */

defined( 'ABSPATH' ) || exit;

/**
 * @package    Guestofy
 * @subpackage Guestofy/public
 * @author     Southcorner Web Development <mike@southcorner.io>
 */
class Guestofy_Public
{

    /**
     * @since    1.0.0
     */
    public function __construct()
    {

        $this->load_dependencies();

    }

    /**
     * Load the required dependencies for the public facing functionality.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function load_dependencies()
    {

        require_once plugin_dir_path( __FILE__ ) . 'class-guestofy-api.php';
        require_once plugin_dir_path( __FILE__ ) . 'class-guestofy-post-types.php';
        require_once plugin_dir_path( __FILE__ ) . 'class-guestofy-public-assets.php';
        require_once plugin_dir_path( __FILE__ ) . 'shortcodes/class-guestofy-email-reservation-shortcode.php';

    }

}
