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
class Guestofy_Admin_Post_Types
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
        add_filter( 'months_dropdown_results', array( $this, 'remove_months_dropdown' ), 10, 2 );
        add_filter( 'get_user_option_screen_layout_room', array( $this, 'change_screen_layout' ) );
        add_filter( 'post_updated_messages', array( $this, 'change_post_updated_messages' ) );
    }

    /**
     * Change the screen layout for the room post type.
     * 
     * @since 1.3.0.
     * 
     * @return int
     */
    public function change_screen_layout()
    {
        return 1;
    }

    /**
     * Remove the months dropdown from the post types.
     *
     * @since 1.2.0.
     *
     * @return array  $months;
     * @return string $post_type;
     * @return array  $months;
     */
    public function remove_months_dropdown( $months, $post_type )
    {
        if ( $post_type === 'room' ) {
            return array();
        }

        return $months;
    }

    /**
     * Change the updated messages for custom post types.
     * 
     * @since 1.3.0.
     * 
     * @param  array $messages
     * @return  array $messages
     */
    public function change_post_updated_messages( $messages )
    {
        $messages['room'][4] = __( 'Room saved.', 'guestofy-restaurant-reservations' );

        return $messages;
    }

}

// Start
( new Guestofy_Admin_Post_Types )->init();