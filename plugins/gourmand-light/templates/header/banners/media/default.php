<?php
	/**
	 *  Custom Header Media
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017

	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	// Header Markup
	gourmand_light_header::media_markup();

	// Header Mask
	if( gourmand_mod::get( 'header-mask' ) ) : ?>

		<div class="mask"></div>

	<?php endif;
?>
