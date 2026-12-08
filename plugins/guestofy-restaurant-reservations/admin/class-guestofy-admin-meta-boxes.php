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
class Guestofy_Admin_Meta_Boxes
{

    private static $saved_meta_boxes = false;

    /**
     * Hook the methods to actions.
     *
     * @since 1.3.0.
     *
     * @return void
     */
    public function init()
    {
        $this->includes();

        add_action( 'add_meta_boxes', array( $this, 'remove_meta_boxes' ) );
        add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
        add_action( 'save_post', array( $this, 'save_meta_boxes' ), 10, 3 );

        add_action( 'reservation_process_room_meta', 'Guestofy_Meta_Box_Room_Editor::save', 10, 3 );
    }

    /**
     * Include files.
     *
     * @since 1.3.0.
     *
     * @return void
     */
    private function includes()
    {
        include __DIR__ . '/meta-boxes/class-rv-meta-box-room-editor.php';
    }

    /**
     * Remove meta boxes.
     *
     * @since 1.3.0.
     *
     * @return void
     */
    public function remove_meta_boxes()
    {
        remove_meta_box( 'submitdiv', array( 'room' ), 'side' );
        remove_meta_box( 'postimagediv', array( 'room' ), 'side' );
        remove_meta_box( 'slugdiv', array( 'room' ), 'normal' );
        remove_meta_box( 'postcustom', array( 'room' ), 'normal' );
    }

    /**
     * Add meta boxes.
     *
     * @since 1.3.0.
     *
     * @return void
     */
    public function add_meta_boxes()
    {
        add_meta_box( 'room-editor', __( 'Room editor', 'guestofy-restaurant-reservations' ), 'Guestofy_Meta_Box_Room_Editor::output', 'room' );
    }

    /**
     * Dispatch hooks for saving the meta boxes.
     * 
     * @param int     $post_id
     * @param WP_Post $post
     * @param bool    $update
     * @return void
     */
    public function save_meta_boxes( $post_id, $post, $update )
    {
        if ( empty( $post_id ) || empty( $post ) || self::$saved_meta_boxes ) {
			return;
		}

        self::$saved_meta_boxes = true;

        do_action( 'reservation_process_' . $post->post_type . '_meta', $post_id, $post, $update );
    }

}

// Start
( new Guestofy_Admin_Meta_Boxes() )->init();
