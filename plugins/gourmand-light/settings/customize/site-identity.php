<?php

	/**
	 *	Customize Section - Site Identity
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	function gourmand_light_site_identity_section( $section )
	{
		$section -> add_field( 'light-logo', array(
			'type'			=> 'uploader',
			'label'			=> __( 'Light Logo', 'gourmand-light' ),
			'description'	=> __( 'if you enable the option "Navigation over Header Banner" ( Header Appearance Options ) then for a better contrast you can upload your Light Logo Version.', 'gourmand-light' )
		));

		return $section;
	}

	add_action( 'gourmand_site_identity_section', 'gourmand_light_site_identity_section' );


	function gourmand_light_after_site_identity_section( $section )
	{
		$section -> add_field( 'dish-currency', array(
			'type'			=> 'text',
			'transport'		=> 'refresh',
			'label'			=> __( 'Dish Currency', 'gourmand-light' ),
			'description'	=> __( 'The Currency will be displayed in Chef Menu Section near price.', 'gourmand-light' )
		));

		$section -> add_field( 'currency-before', array(
			'type'			=> 'checkbox',
			'label'			=> __( 'Currency First', 'gourmand-light' ),
			'description'	=> __( 'display currency before price.', 'gourmand-light' )
		));

		return $section;
	}

	add_action( 'gourmand_after_site_identity_section', 'gourmand_light_after_site_identity_section' );
?>
