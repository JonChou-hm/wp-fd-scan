<?php

/**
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
class Guestofy_Post_Types
{

    /**
     * Hook the methods to actions.
     *
     * @since 1.2.0.
     *
     * @return void
     */
    public static function init()
    {
        $self = new self();

        add_action( 'init', array( $self, 'register_post_types' ) );
        add_action( 'init', array( $self, 'register_post_statuses' ) );
    }

    /**
     * Register the post statuses.
     * 
     * @since 2.2.0.
     * 
     * @return void
     */
    public function register_post_statuses()
    {
        register_post_status( 'unconfirmed', array(
            'label' => __( 'Unconfirmed', 'guestofy-restaurant-reservations' ),
        ) );

        register_post_status( 'confirmed', array(
            'label' => __( 'Confirmed', 'guestofy-restaurant-reservations' ),
        ) );
    }

    /**
     * Register the post types.
     *
     * @since 1.2.0.
     *
     * @return void
     */
    public function register_post_types()
    {

        // Reservation post type
        register_post_type(
            'reservation',
            array(
                'supports'     => false,
                'show_in_rest' => true,
            )
        );

        // Room post type
        register_post_type(
            'room',
            array(
                'labels'       => array(
                    'name'               => __( 'Rooms', 'guestofy-restaurant-reservations' ),
                    'add_new_item'       => __( 'Add New Room', 'guestofy-restaurant-reservations' ),
                    'featured_image'     => __( 'Room background', 'guestofy-restaurant-reservations' ),
                    'set_featured_image' => __( 'Set room background', 'guestofy-restaurant-reservations' ),
                    'edit_item' => __( 'Edit Room', 'guestofy-restaurant-reservations' ),
                ),
                'show_ui'      => true,
                'show_in_menu' => false,
                'supports'     => array( 'title', 'thumbnail', 'custom-fields' ),
                'show_in_rest' => true,
            )
        );

    }

}

// Start
Guestofy_Post_Types::init();
