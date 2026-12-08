<?php

	/**
	 *	About Partial
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !class_exists( 'gourmand_light_customize_call_action_partial' ) && class_exists( 'gourmand_light_customize_partial' ) ){

		class gourmand_light_customize_call_action_partial
		{
			private $slug;
			private $obj;

			public function __construct( $slug = null, $obj = null )
			{
				if( !empty( $slug ) )
					$this -> slug = $slug;

				if( !empty( $obj ) )
					$this -> obj = $obj;
			}

			public function add( $slug = null, $obj = null )
			{
				if( empty( $slug ) )
					$slug = $this -> slug;

				if( empty( $obj ) )
					$obj = $this -> obj;

				if( empty( $slug ) || empty( $obj ) )
					return;


				$obj -> add_field( $slug, array(
					'type'		=> 'checkbox',
					'label'		=> __( 'Display Call Action Section', 'gourmand-light' ),
				));

				// Settings
				$obj = gourmand_light_customize_partial::section( $slug, array(), $obj );


				// Buttons
				$buttons = $obj -> add_tab_( "{$slug}-btns", array(
					'title'	=> __( 'Buttons', 'gourmnad' ),
				));

					{	// Buttons Tabs and Fields

						$buttons = gourmand_light_customize_partial::button_tab( $slug, array(
							'id'			=> 'btn-1',
							'title'			=> __( 'Button 1', 'gourmand-light' )
						), $buttons );

						$buttons = gourmand_light_customize_partial::button_tab( $slug, array(
							'id'			=> 'btn-2',
							'title'			=> __( 'Button 2', 'gourmand-light' ),
						), $buttons );

						$buttons = gourmand_light_customize_partial::button_tab( $slug, array(
							'id'			=> 'btn-3',
							'title'			=> __( 'Button 3', 'gourmand-light' ),
						), $buttons );
					}


				// Media: Image, Video to do: Slideshow
				$media = $obj -> add_tab_( "{$slug}-media", array(
					'title' => __( 'Media', 'gourmand-light' )
				));

					{	// Media Fields

						$media -> add_field( "{$slug}-media-nav-url", array(
							'type'			=> 'url',
							'label'			=> __( 'Navigation Url', 'gourmand-light' ),
							'description'	=> __( 'Setup the navigation url used when clicking on the Media Image. This feature is available just for Image Media.', 'gourmand-light' )
						));

						$media -> add_field( "{$slug}-media-nav-target", array(
							'type'			=> 'checkbox',
							'label'			=> __( 'Open the Nav Url in new Window', 'gourmand-light' ),
							'description'	=> __( 'enable / disable link attribut target="_blank"', 'gourmand-light' ),
						));

						$media -> add_field( "{$slug}-media", array(
							'type'			=> 'uploader',
							'label'			=> __( 'Upload Video or Image', 'gourmand-light' )
						));

						$media -> add_field( "{$slug}-media-url", array(
							'type'			=> 'url',
							'description'	=> __( 'Or use YouTube or Vimeo Video URL', 'gourmand-light' )
						));
					}
			}
		}
	}
?>
