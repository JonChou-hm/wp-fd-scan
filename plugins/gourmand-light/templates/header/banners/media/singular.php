<?php
	/**
	 *  Singlular Header Media ( post, page, [product, portfolio] )
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017

	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	global $post;

	$post_args 		= gourmand_light_header::singular_media_args( $post );
	$has_post_media = gourmand_light_header::has_image( $post_args ) || gourmand_light_header::has_video( $post_args );

	// Header Markup
	if( $has_post_media ){
		gourmand_light_header::media_markup( $post_args );
	}

	else{
		gourmand_light_header::media_markup();
	}

	// Header Mask
	if( gourmand_mod::get( 'header-mask' ) ) : ?>

		<div class="mask"></div>

	<?php endif;
?>
