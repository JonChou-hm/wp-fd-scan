<?php

	/**
	 *	Article Thumbnail List
	 */

    global $post;

	$thumbnail          = get_post( get_post_thumbnail_id( $post ) );
    $has_post_thumbnail = has_post_thumbnail( $post ) && isset( $thumbnail -> ID ) && wp_attachment_is( 'image', $thumbnail );

    if( !$has_post_thumbnail )
        return;

    echo '<div class="thumbnail-wrapper">';
    echo '<div class="image-wrapper overflow-wrapper">';

		// picture responsive image
		echo gourmand_image::picture( $thumbnail -> ID, array(
			'gourmand-296',
		),
		array(
			'alt'	=> esc_attr( get_the_title( $post ) )
		));

	    echo '<a href="' . esc_url( get_permalink( $post ) ) . '" class="thumbnail-mask" title="' . esc_attr( strip_tags( get_the_title( $post ) ) ) . '"></a>';

        echo '<a href="' . esc_url( get_permalink( $post ) ) . '" class="thumbnail-read-more" title="' . esc_attr( strip_tags( get_the_title( $post ) ) ) . '">&#8594;</a>';


    echo '</div>';
    echo '</div>';
?>
