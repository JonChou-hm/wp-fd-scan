<?php

	/**
	 *	Customize Section - Single Post
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	function gourmand_light_single_post_settings( $section )
	{
		$section -> add_field( 'post-share', array(
			'type'			=> 'checkbox',
			'label'			=> __( 'Display Social Share', 'gourmand-light' ),
			'description'	=> __( 'enable / disable Social Share for single post template.', 'gourmand-light' )
		));

		return $section;
	}

	add_filter( 'gourmand_single_post_settings', 'gourmand_light_single_post_settings' );
