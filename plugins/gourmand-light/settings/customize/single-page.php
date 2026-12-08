<?php

	/**
	 *	Customize Section - Single Page
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	function gourmand_light_single_page_settings( $section )
	{
		$section -> add_field( 'page-share', array(
			'type'			=> 'checkbox',
			'label'			=> __( 'Display Social Share', 'gourmand-light' ),
			'description'	=> __( 'enable / disable Social Share for page template.', 'gourmand-light' )
		));

		return $section;
	}

	add_filter( 'gourmand_single_page_settings', 'gourmand_light_single_page_settings' );
