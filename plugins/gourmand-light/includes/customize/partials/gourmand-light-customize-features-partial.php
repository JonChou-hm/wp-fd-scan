<?php

	/**
	 *	Reservation Partial
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !class_exists( 'gourmand_light_customize_features_partial' ) && class_exists( 'gourmand_light_customize_partial' ) ){

		class gourmand_light_customize_features_partial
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


				/**
				 *	Customize Tabs and Fields
				 */

				$obj -> add_field( $slug, array(
					'type'		=> 'checkbox',
					'label'		=> __( 'Display Features Section', 'gourmand-light' )
				));

				// Section Settings
				$obj = gourmand_light_customize_partial::section( $slug, array(), $obj );

				// Features
				$features = $obj -> add_tab_( "{$slug}-wrapper", array(
					'title' => __( 'Features', 'gourmand-light' )
				));

				{	// Features Tabs and Fields

					$features -> add_field( "{$slug}-nr-cols", array(
						'type'		=> 'select',
						'title'		=> __( 'Number of Columns', 'gourmand-light' ),
						'options'	=> array(
							2 	=> __( '2 Columns', 'gourmnad' ),
							3 	=> __( '3 Columns', 'gourmnad' ),
							4 	=> __( '4 Columns', 'gourmnad' ),
							5 	=> __( '5 Columns', 'gourmnad' )
						)
					));

					$args = array(
						'id'	=> '0',
						'title'	=> __( 'Feature 0', 'gourmand-light' )
					);

					for( $i = 0; $i < 10; $i++ ){
						$args[ 'id' ] 		= $i + 1;
						$args [ 'title' ]	= sprintf( __( 'Feature %1s', 'gourmand-light' ), $i + 1 );

						$this -> feature( $slug, $args, $features );
					}
				}
			}

			public function feature( $slug, $args, $obj )
			{
				$args = gourmand_light_customize_partial::parse_args( $args, array(
					'id'				=> '0',
					'title'				=> __( 'Feature', 'gourmand-light' )
				));

				$id = esc_attr( $args[ 'id' ] );

				$feature = $obj -> add_tab_( "{$slug}-{$id}", array(
					'title'	=> $args[ 'title' ]
				));

				{	// Feature Fields

					// Display
					$feature -> add_field( "{$slug}-{$id}", array(
						'type'		=> 'checkbox',
						'label'		=> sprintf( __( 'Display %1s', 'gourmand-light' ), $args[ 'title' ] )
					));

					// Icon
					$feature -> add_field( "{$slug}-{$id}-icon", array(
						'type'			=> 'icon',
						'label'			=> __( 'Icon', 'gourmand-light' ),
						'description'	=> __( 'Click to change the Icon.', 'gourmand-light' )
					));

					// Title
					$feature -> add_field( "{$slug}-{$id}-title", array(
						'type'		=> 'text',
						'label'		=> __( 'Title', 'gourmand-light' )
					));

					// Description
					$feature -> add_field( "{$slug}-{$id}-desc", array(
						'type'		=> 'editor',
						'label'		=> __( 'Description', 'gourmand-light' ),
						'attrs'		=> array(
							'aligns'	=> false,
							'accent'	=> false,
							'break'		=> false,
							'style'		=> 2
						)
					));
				}

				return $obj;
			}
		}
	}
?>
