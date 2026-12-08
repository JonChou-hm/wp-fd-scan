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
class Guestofy_Admin_Dashboard {

    /**
     * Render the page.
     * 
     * @since 1.2.0.
     * 
     * @return void
     */
    public static function output() {
        include plugin_dir_path( __FILE__ ) . 'pages/views/dashboard.php';
    }

}