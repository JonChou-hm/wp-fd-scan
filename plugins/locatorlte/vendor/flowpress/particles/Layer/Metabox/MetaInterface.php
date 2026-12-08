<?php 
namespace Particles\Layer\Metabox;

if( !interface_exists('Particles\Layer\Metabox\MetaInterface') ):
interface MetaInterface{

	/**
	 * Meta box display callback.
	 *
	 * @param WP_Post $post Current post object.
	 */

	function display( $post );

	/**
	 * Save meta box content.
	 *
	 * @param int $post_id Post ID
	 */
	
	function save( $post_id );


	/**
	 * Register metabox.
	 *
	 */

	function register();

}
endif;
