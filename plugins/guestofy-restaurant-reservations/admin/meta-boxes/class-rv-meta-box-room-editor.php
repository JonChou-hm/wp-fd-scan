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
class Guestofy_Meta_Box_Room_Editor
{

    /**
	 * Output the metabox.
	 *
     * @since 1.3.0.
     * 
	 * @param WP_Post $post
     * @return void
	 */
	public static function output( $post ) {
        include __DIR__ . '/views/reservations-room-editor-meta-box.php';
	}

    /**
     * Save the meta.
     *
     * @since 1.3.0.
     *
     * @param int     $post_id
     * @param WP_Post $post
     * @param bool    $update
     * @return void
     */
	public function save( $post_id, $post, $update )
	{
		$postarr = array(
			'ID' => $post_id,
			'post_title' => sanitize_text_field( $_POST['name'] ),
			'meta_input' => array(
				'layout'        => sanitize_text_field( $_POST['layout'] ),
				'_thumbnail_id' => absint( $_POST['background_img_id'] ),
			),
		);

		// If it's a new room, set the status to publish.
		if( ! $update ) {
			$postarr['post_status'] = 'publish';
		}

		wp_update_post( $postarr );
		   
        if ( ! metadata_exists( 'post', $post_id, 'reserved_seats' ) ) {
            update_post_meta( $post_id, 'reserved_seats', array() );
        }
	}

}