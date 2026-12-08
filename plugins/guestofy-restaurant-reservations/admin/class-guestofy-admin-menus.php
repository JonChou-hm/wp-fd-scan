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
class Guestofy_Admin_Menus
{

    /**
     * Hook the methods to actions.
     *
     * @since 1.2.0.
     *
     * @return void
     */
    public function init()
    {
        add_action( 'admin_menu', array( $this, 'admin_menu' ) );
        add_action( 'admin_menu', array( $this, 'dashboard_menu' ) );
        add_action( 'admin_menu', array( $this, 'rooms_menu' ) );
        add_action( 'admin_menu', array( $this, 'settings_menu' ), 30 );
    }

    /**
     * Add admin menu page.
     * 
     * @since 2.0.0.
     * 
     * @return void
     */
    public function admin_menu()
    {
        add_menu_page( __( 'Guestofy', 'guestofy-restaurant-reservations' ), __( 'Guestofy', 'guestofy-restaurant-reservations' ), 'manage_options', 'rv-dashboard', '', 'dashicons-smiley', 58 );
    }

    /**
     * Add dashboard submenu page.
     * 
     * @since 2.0.0.
     * 
     * @return void
     */
    public function dashboard_menu()
    {
        add_submenu_page( 'rv-dashboard', __( 'Guestofy Dashboard', 'guestofy-restaurant-reservations' ), __( 'Dashboard', 'guestofy-restaurant-reservations' ), 'manage_options', 'rv-dashboard', 'Guestofy_Admin_Dashboard::output' );
    }

    /**
     * Add settings submenu page.
     * 
     * @since 2.0.0.
     * 
     * @return void
     */
    public function settings_menu()
    {
        add_submenu_page( 'rv-dashboard', __( 'Guestofy Settings', 'guestofy-restaurant-reservations' ), __( 'Settings', 'guestofy-restaurant-reservations' ), 'manage_options', 'rv-settings', 'Guestofy_Admin_Settings::output' );
    }

    /**
     * Add rooms submenu page.
     * 
     * @since 2.0.0.
     * 
     * @return void
     */
    public function rooms_menu()
    {
        add_submenu_page( 'rv-dashboard', '', __( 'Rooms', 'guestofy-restaurant-reservations' ), 'manage_options', 'edit.php?post_type=room', );
    }

}

// Start
( new Guestofy_Admin_Menus )->init();