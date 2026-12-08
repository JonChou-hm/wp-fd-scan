<?php

	/**
	 *	Customize Section - Blog
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	function gourmand_light_blog_settings( $section )
	{
		$section -> add_field( 'blog-share', array(
			'type'			=> 'checkbox',
			'label'			=> __( 'Display Social Share', 'gourmand-light' ),
			'description'	=> __( 'enable / disable Social Share for blog and archives templates.', 'gourmand-light' )
		));

		return $section;
	}

	add_filter( 'gourmand_blog_settings', 'gourmand_light_blog_settings' );
?>
