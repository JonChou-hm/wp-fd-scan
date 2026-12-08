<?php

	/**
	 *	Services Partial
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !class_exists( 'gourmand_light_customize_services_partial' ) && class_exists( 'gourmand_light_customize_partial' ) ){

		class gourmand_light_customize_services_partial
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
					'label'		=> __( 'Display Services Section', 'gourmand-light' )
				));

				// Section Settings
				$obj = gourmand_light_customize_partial::section( $slug, array(), $obj );

				$services = $obj -> add_tab_( "{$slug}-wrapper", array(
					'title'	=> __( 'Services', 'gourmand-light' )
				));

				{	// Services Tabs and Fields

					$services -> add_field( "{$slug}-nr-cols", array(
						'type'		=> 'select',
						'title'		=> __( 'Number of Columns', 'gourmand-light' ),
						'options'	=> array(
							2 	=> __( '2 Columns', 'gourmnad' ),
							3 	=> __( '3 Columns', 'gourmnad' ),
							4 	=> __( '4 Columns', 'gourmnad' ),
							5 	=> __( '5 Columns', 'gourmnad' )
						)
					));

					$services -> add_field( "{$slug}-target", array(
						'type'			=> 'checkbox',
						'label'			=> __( 'Open Service Url in new Window', 'gourmand-light' ),
						'description'	=> __( 'enable / disable link attribut target="_blank"', 'gourmand-light' )
					));

					$args = array(
						'id' 	=> 0,
						'title'	=> __( 'Service 0', 'gourmand-light' )
					);

					for( $i = 0; $i < 10; $i++ ){
						$args[ 'id' ]		= $i + 1;
						$args[ 'title' ] 	= sprintf( __( 'Service %1s', 'gourmand-light' ), $i + 1 );

						$this -> service( $slug, $args, $services );
					}
				}
			}

			public function service( $slug, $args, $obj )
			{
				$args = gourmand_light_customize_partial::parse_args( $args, array(
					'id'				=> '0',
					'title'				=> __( 'Service', 'gourmand-light' )
				));

				$id = esc_attr( $args[ 'id' ] );

				$service = $obj -> add_tab_( "{$slug}-{$id}", array(
					'title'	=> $args[ 'title' ]
				));

				{	// Testimonial Fields

					// Display
					$service -> add_field( "{$slug}-{$id}", array(
						'type'		=> 'checkbox',
						'label'		=> sprintf( __( 'Display %1s', 'gourmand-light' ), $args[ 'title' ] )
					));

					// Image
					$service -> add_field( "{$slug}-{$id}-image", array(
						'type'		=> 'uploader',
						'label'		=> __( 'Image', 'gourmand-light' )
					));

					// Url
					$service -> add_field( "{$slug}-{$id}-url", array(
						'type'		=> 'url',
						'label'		=> __( 'Url', 'gourmand-light' )
					));

					// Title
					$service -> add_field( "{$slug}-{$id}-title", array(
						'type'		=> 'text',
						'label'		=> __( 'Title', 'gourmand-light' )
					));

					// Description
					$service -> add_field( "{$slug}-{$id}-desc", array(
						'type'		=> 'editor',
						'label'		=> __( 'Description', 'gourmand-light' ),
						'attrs'		=> array(
							'aligns'	=> true,
							'accent'	=> false,
							'break'		=> true,
							'style'		=> 2
						)
					));
				}

				return $obj;
			}
		}
	}
?>
