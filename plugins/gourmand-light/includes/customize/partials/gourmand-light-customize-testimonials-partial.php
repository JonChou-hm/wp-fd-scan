<?php

	/**
	 *	Testimonials Partial
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !class_exists( 'gourmand_light_customize_testimonials_partial' ) && class_exists( 'gourmand_light_customize_partial' ) ){

		class gourmand_light_customize_testimonials_partial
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
					'label'		=> __( 'Display Testimonials Section', 'gourmand-light' )
				));

				// Section Settings
				$obj = gourmand_light_customize_partial::section( $slug, array(), $obj );

				// Testimonials
				$testimonials = $obj -> add_tab_( "{$slug}-items", array(
					'title'	=> __( 'Testimonials', 'gourmand-light' )
				));

					{	// Testimonials Tabs and Fields

						$args = array(
							'id' 	=> 0,
							'title'	=> __( 'Testimonial 0', 'gourmand-light' )
						);

						for( $i = 0; $i < 5; $i++ ){
							$args[ 'id' ] = $i + 1;
							$args[ 'title' ] = sprintf( __( 'Testimonial %1s', 'gourmand-light' ), $i + 1 );

							$this -> testimonial( $slug, $args, $testimonials );
						}
					}
			}

			public function testimonial( $slug, $args, $obj )
			{
				$args = gourmand_light_customize_partial::parse_args( $args, array(
					'id'				=> '0',
					'title'				=> __( 'Testimonial', 'gourmand-light' ),
					'def-display'		=> false,
					'def-title'			=> null,
					'def-rank'			=> 5,
					'def-desc'			=> null,
					'def-author-url'	=> null,
					'def-author-email'	=> null,
					'def-author-image'	=> null,
					'def-author-name'	=> null,
					'def-author-desc'	=> null
				));

				$id = esc_attr( $args[ 'id' ] );

				$ts = $obj -> add_tab_( "{$slug}-{$id}", array(
					'title'	=> $args[ 'title' ]
				));

				{	// Testimonial Fields

					// Display
					$ts -> add_field( "{$slug}-{$id}", array(
						'type'		=> 'checkbox',
						'label'		=> sprintf( __( 'Display %1s', 'gourmand-light' ), $args[ 'title' ] ),
						'default'	=> $args[ 'def-display' ]
					));

					// Title
					$ts -> add_field( "{$slug}-{$id}-title", array(
						'type'		=> 'text',
						'label'		=> __( 'Title', 'gourmand-light' ),
						'default'	=> $args[ 'def-title' ]
					));

					// Rank
					$ts -> add_field( "{$slug}-{$id}-rank", array(
						'type'		=> 'select',
						'label'		=> __( 'Rank', 'gourmand-light' ),
						'default'	=> $args[ 'def-rank' ],
						'options'	=> array(
							1 => __( '1 Star', 'gourmand-light' ),
							2 => __( '2 Stars', 'gourmand-light' ),
							3 => __( '3 Stars', 'gourmand-light' ),
							4 => __( '4 Stars', 'gourmand-light' ),
							5 => __( '5 Stars', 'gourmand-light' )
						)
					));

					// Description
					$ts -> add_field( "{$slug}-{$id}-desc", array(
						'type'		=> 'editor',
						'label'		=> __( 'Description', 'gourmand-light' ),
						'default'	=> $args[ 'def-desc' ],
						'attrs'		=> array(
							'aligns'	=> false,
							'accent'	=> false,
							'break'		=> true,
							'style'		=> 2
						)
					));

					// Author Url
					$ts -> add_field( "{$slug}-{$id}-author-url", array(
						'type'		=> 'url',
						'label'		=> __( 'Author Url', 'gourmand-light' ),
						'default'	=> $args[ 'def-author-url' ]
					));

					// Author Email | just to get avatar by Email
					$ts -> add_field( "{$slug}-{$id}-author-email", array(
						'type'			=> 'email',
						'label'			=> __( 'Author E-mail', 'gourmand-light' ),
						'description'	=> __( 'Author E-mail is used just to get avatar by Email', 'gourmand-light' ),
						'transport'     => 'refresh',
						'default'		=> $args[ 'def-author-email' ]
					));

					// Author Image
					$ts -> add_field( "{$slug}-{$id}-author-image", array(
						'type'		=> 'uploader',
						'label'		=> __( 'Author Image', 'gourmand-light' ),
						'default'	=> $args[ 'def-author-image' ]
					));

					// Author Name
					$ts -> add_field( "{$slug}-{$id}-author-name", array(
						'type'		=> 'text',
						'label'		=> __( 'Author Name', 'gourmand-light' ),
						'default'	=> $args[ 'def-author-name' ]
					));

					// Author Description
					$ts -> add_field( "{$slug}-{$id}-author-desc", array(
						'type'		=> 'editor',
						'label'		=> __( 'Author Description', 'gourmand-light' ),
						'default'	=> $args[ 'def-author-desc' ],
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
