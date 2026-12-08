<?php
	/**
	 *	Additioanl Settings
	 */

	function gourmand_light_customize_header_auto_hyphens( $section )
	{
		$section -> add_field( 'header-auto-hyphens', array(
			'type'			=> 'checkbox',
			'label'			=> __( 'Header Auto Hyphens', 'gourmand-light' ),
			'description'	=> __( 'enable / disable Auto Hyphens for Header Text', 'gourmand-light' )
		));

		return $section;
	}

	add_filter( 'gourmand_customize_header_auto_hyphens', 'gourmand_light_customize_header_auto_hyphens' );
?>
