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

	if( !class_exists( 'gourmand_light_customize_about_partial' ) && class_exists( 'gourmand_light_customize_partial' ) ){

		class gourmand_light_customize_about_partial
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
					'label'		=> __( 'Display About Section', 'gourmand-light' )
				));

				// Section Settings
				$obj = gourmand_light_customize_partial::section( $slug, array(), $obj );

				// Column 1
				$col_1 = $obj -> add_tab_( "{$slug}-col-1", array(
					'title' => __( 'Column 1', 'gourmand-light' ),
				));

				{	// Column 1 Tabs

					$col_1 -> add_field( "{$slug}-col-1", array(
						'type'		=> 'checkbox',
						'label'		=> __( 'Display Column 1', 'gourmand-light' )
					));

					// Small Title
					$col_1 = gourmand_light_customize_partial::text_tab( "{$slug}-col-1", array(
						'id' 		=> 'small-title',
						'title'		=> __( 'Small Title', 'gourmand-light' ),
						'display' 	=> array(
							'label'	=> __( 'Display Small Title', 'gourmand-light' )
						),
						'text'		=> array(
							'label'		=> __( 'Small Title', 'gourmand-light' ),
						)

					), $col_1 );

					// Strong Title
					$col_1 = gourmand_light_customize_partial::text_tab( "{$slug}-col-1", array(
						'id' 		=> 'strong-title',
						'title'		=> __( 'Strong Title', 'gourmand-light' ),
						'display' 	=> array(
							'label'	=> __( 'Display Strong Title', 'gourmand-light' )
						),
						'text'		=> array(
							'label'		=> __( 'Strong Title', 'gourmand-light' ),
						)
					), $col_1 );

					// Description
					$col_1 = gourmand_light_customize_partial::text_tab( "{$slug}-col-1", array(
						'id' 		=> 'desc',
						'title'		=> __( 'Description', 'gourmand-light' ),
						'display' 	=> array(
							'label'	=> __( 'Display Description', 'gourmand-light' )
						),
						'editor'	=> array(
							'label'		=> __( 'Description', 'gourmand-light' ),
							'attrs'		=> array(
								'aligns'	=> false,
								'accent'	=> false,
								'break'		=> true,
								'style'		=> 2
							)
						),
						'max-width'	=> array(
							'use'		=> false
						),
					), $col_1 );

					// Button
					$args = array(
						'id'		=> 'btn',
						'title'		=> __( 'Button', 'gourmand-light' ),
						'style'		=> array(
							'use'	=> false
						),
						'color'	=> array(
							'use'	=> false
						),
						'h-color'	=> array(
							'use'	=> false
						),
						'bkg-color'	=> array(
							'use'	=> false
						),
						'bkg-h-color'	=> array(
							'use'	=> false
						)
					);

					$col_1 = gourmand_light_customize_partial::button_tab( "{$slug}-col-1", $args, $col_1 );
				}


				// Column 2
				$col_2 = $obj -> add_tab_( "{$slug}-col-2", array(
					'title'	=> __( 'Column 2', 'gourmand-light' )
				));

				{	// Column 2 Tabs

					$col_2 -> add_field( "{$slug}-col-2", array(
						'type'		=> 'checkbox',
						'label'		=> __( 'Display Column 2', 'gourmand-light' )
					));

					$col_2 -> add_field( "{$slug}-col-2-image", array(
						'type'		=> 'uploader',
						'label'		=> __( 'Image', 'gourmand-light' )
					));

					// Title
					$args = array(
						'id'		=> 'title',
						'title'		=> __( 'Title', 'gourmand-light' ),
						'display' 	=> array(
							'label'		=> __( 'Display Title', 'gourmand-light' ),
						),
						'text'		=> array(
							'label'		=> __( 'Title', 'gourmand-light' ),
						),
						'url'		=> array(
							'use'		=> true,
						),
						'max-width'	=> array(
							'use'		=> false
						),
						'h-color'	=> array(
							'use'		=> true
						),
						'h-transp'	=> array(
							'use'		=> true
						),
					);

					$col_2 = gourmand_light_customize_partial::text_tab( "{$slug}-col-2", $args, $col_2 );

					// Description
					$args = array(
						'id'		=> 'desc',
						'title'		=> __( 'Description', 'gourmand-light' ),
						'display' 	=> array(
							'label'		=> __( 'Display Description', 'gourmand-light' ),
						),
						'editor'	=> array(
							'label'		=> __( 'Description', 'gourmand-light' ),
							'attrs'		=> array(
								'aligns'	=> true,
								'accent'	=> false,
								'break'		=> true,
								'style'		=> 2
							)
						),
						'max-width'	=> array(
							'use'	=> false,
						)
					);

					$col_2 = gourmand_light_customize_partial::text_tab( "{$slug}-col-2", $args, $col_2 );
				}


				// Column 3
				$col_3 = $obj -> add_tab_( "{$slug}-col-3", array(
					'title'	=> __( 'Column 3', 'gourmand-light' )
				));

				{	// Column 2 Tabs

					$col_3 -> add_field( "{$slug}-col-3", array(
						'type'		=> 'checkbox',
						'label'		=> __( 'Display Column 3', 'gourmand-light' )
					));

					$col_3 -> add_field( "{$slug}-col-3-image", array(
						'type'		=> 'uploader',
						'label'		=> __( 'Image', 'gourmand-light' )
					));

					// Title
					$args = array(
						'id'		=> 'title',
						'title'		=> __( 'Title', 'gourmand-light' ),
						'display' 	=> array(
							'label'		=> __( 'Display Title', 'gourmand-light' ),
						),
						'text'		=> array(
							'label'		=> __( 'Title', 'gourmand-light' ),
						),
						'url'		=> array(
							'use'		=> true,
						),
						'max-width'	=> array(
							'use'		=> false
						),
						'h-color'	=> array(
							'use'		=> true
						),
						'h-transp'	=> array(
							'use'		=> true
						),
					);

					$col_3 = gourmand_light_customize_partial::text_tab( "{$slug}-col-3", $args, $col_3 );

					// Description
					$args = array(
						'id'		=> 'desc',
						'title'		=> __( 'Description', 'gourmand-light' ),
						'display' 	=> array(
							'label'		=> __( 'Display Description', 'gourmand-light' ),
						),
						'editor'	=> array(
							'label'		=> __( 'Description', 'gourmand-light' ),
							'attrs'		=> array(
								'aligns'	=> true,
								'accent'	=> false,
								'break'		=> true,
								'style'		=> 2
							)
						),
						'max-width'	=> array(
							'use'	=> false,
						)
					);

					$col_3 = gourmand_light_customize_partial::text_tab( "{$slug}-col-3", $args, $col_3 );
				}
			}
		}
	}
?>
