<?php

	/**
	 *	Header Partial
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !class_exists( 'gourmand_light_customize_header_partial' ) && class_exists( 'gourmand_light_customize_partial' ) ){

		class gourmand_light_customize_header_partial
		{
			private $slug;
			private $obj;
			private $args;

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
				 *	Templates
				 */

				$obj = $this -> templates( $slug, $obj );

				/**
				 *	Appearance
				 */

				$obj = $this -> appearance( $slug, $obj );

				/**
				 *	Media
				 */

				$obj = $this -> media( $slug, $obj );

				/**
				 *	Logo
				 */

				$obj = $this -> logo( $slug, $obj );

				/**
				 *	Small Title
				 */

				$obj = $this -> small_title( $slug, $obj );


				/**
				 *	Strong Title
				 */

 				$obj = $this -> strong_title( $slug, $obj );


				/**
				 *	Description
				 */

 				$obj = $this -> description( $slug, $obj );


				/**
				 *	Buttons
				 */

				$obj = $this -> buttons( $slug, $obj );

				return $obj;
			}

			/**
			 *	Templates
			 */

			protected function templates( $slug, $obj )
			{
				// Templates
				$templates = $obj -> add_tab_( "{$slug}-templates", array(
					'title'		=> __( 'Templates', 'gourmand-light' )
				));

					{	// Templates Tab and Fields

						// Front Page
						$front_page = $templates -> add_tab_( "{$slug}-front-page", array(
							'title' => __( 'Front Page', 'gourmand-light' )
						));

							{	// Front Page Tab and Fields

								$front_page -> add_field( "{$slug}-front-page", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Header on Front Page', 'gourmand-light' ),
									'description'	=> __( 'enable / disable header on Front Page Template ( Static Home Page )', 'gourmand-light' )
								));
								$front_page -> add_field( "{$slug}-front-page-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Additional Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable additional elements like: Logo, Small Title, Strong Title, Description and Buttons', 'gourmand-light' )
								));
							}

						// Blog
						$blog = $templates -> add_tab_( "{$slug}-blog", array(
							'title' => __( 'Blog', 'gourmand-light' )
						));

							{	// Blog Tab and Fields

								$blog -> add_field( "{$slug}-blog", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Header on Blog', 'gourmand-light' ),
									'description'	=> __( 'enable / disable header on Blog Template', 'gourmand-light' )
								));
								$blog -> add_field( "{$slug}-blog-tmp-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Blog Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable blog elements over header banner', 'gourmand-light' )
								));
								$blog -> add_field( "{$slug}-blog-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Or, Use Additional Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable additional elements like: Logo, Small Title, Strong Title, Description and Buttons', 'gourmand-light' )
								));
							}

						// Categories
						$cat = $templates -> add_tab_( "{$slug}-category", array(
							'title' => __( 'Categories', 'gourmand-light' )
						));

							{	// Categories Tab and Fields

								$cat -> add_field( "{$slug}-category", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Header on Category', 'gourmand-light' ),
									'description'	=> __( 'enabale / disable header on Category WordPress Template', 'gourmand-light' )
								));
								$cat -> add_field( "{$slug}-category-tmp-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Category Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable category elements over header banner', 'gourmand-light' )
								));
								$cat -> add_field( "{$slug}-category-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Or, display Additional Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable additional elements like: Logo, Small Title, Strong Title, Description and Buttons', 'gourmand-light' )
								));
							}

						// Tags
						$tag = $templates -> add_tab_( "{$slug}-tag", array(
							'title' => __( 'Tags', 'gourmand-light' )
						));

							{	// Tags Tab and Fields

								$tag -> add_field( "{$slug}-tag", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Header on Tag', 'gourmand-light' ),
									'description'	=> __( 'enabale / disable header on Tag WordPress Template', 'gourmand-light' )
								));
								$tag -> add_field( "{$slug}-tag-tmp-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Tag Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable tag elements over header banner', 'gourmand-light' )
								));
								$tag -> add_field( "{$slug}-tag-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Or, display Additional Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable additional elements like: Logo, Small Title, Strong Title, Description and Buttons', 'gourmand-light' )
								));
							}

						// Author
						$author = $templates -> add_tab_( "{$slug}-author", array(
							'title'	=> __( 'Author', 'gourmand-light' ),
						));

							{	// Author Tab and Fields

								$author -> add_field( "{$slug}-author", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Header on Author', 'gourmand-light' ),
									'description'	=> __( 'enabale / disable header on Author WordPress Template', 'gourmand-light' )
								));
								$author -> add_field( "{$slug}-author-tmp-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Author Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable author elements over header banner', 'gourmand-light' )
								));
								$author -> add_field( "{$slug}-author-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Or, display Additional Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable additional elements like: Logo, Small Title, Strong Title, Description and Buttons', 'gourmand-light' )
								));
							}

						// Search
						$search = $templates -> add_tab_( "{$slug}-search", array(
							'title'	=> __( 'Search', 'gourmand-light' )
						));

							{	// Search Tab and Fields

								$search -> add_field( "{$slug}-search", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Header on Search', 'gourmand-light' ),
									'description'	=> __( 'enabale / disable header on Search WordPress Template', 'gourmand-light' )
								));
								$search -> add_field( "{$slug}-search-tmp-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Search Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable search elements over header banner', 'gourmand-light' )
								));
								$search -> add_field( "{$slug}-search-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Or, display Additional Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable additional elements like: Logo, Small Title, Strong Title, Description and Buttons', 'gourmand-light' )
								));
							}

						// Archive
						$archive = $templates -> add_tab_( "{$slug}-archive", array(
							'title'	=> __( 'Archives', 'gourmand-light' )
						));

							{	// Archive Tab and Fields

								$archive -> add_field( "{$slug}-archive", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Header on Archive', 'gourmand-light' ),
									'description'	=> __( 'enabale / disable header on Archive WordPress Template', 'gourmand-light' )
								));
								$archive -> add_field( "{$slug}-archive-tmp-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Archive Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable archive elements over header banner', 'gourmand-light' )
								));
								$archive -> add_field( "{$slug}-archive-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Or, display Additional Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable additional elements like: Logo, Small Title, Strong Title, Description and Buttons', 'gourmand-light' )
								));
							}

						// 404
						$t404 = $templates -> add_tab_( "{$slug}-404", array(
							'title'	=> __( '404', 'gourmand-light' )
						));

							{	// 404 Tab and Fields

								$t404 -> add_field( "{$slug}-404", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Header on 404', 'gourmand-light' ),
									'description'	=> __( 'enabale / disable header on 404 WordPress Template', 'gourmand-light' )
								));
								$t404 -> add_field( "{$slug}-404-tmp-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display 404 Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable 404 elements over header banner', 'gourmand-light' )
								));
								$t404 -> add_field( "{$slug}-404-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Or, display Additional Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable additional elements like: Logo, Small Title, Strong Title, Description and Buttons', 'gourmand-light' )
								));
							}

						// Single Post
						$post = $templates -> add_tab_( "{$slug}-post", array(
							'title'	=> __( 'Single Post', 'gourmand-light' )
						));

							{	// Single Post Tab and Fields

								$post -> add_field( "{$slug}-post", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Header on Single Post', 'gourmand-light' ),
									'description'	=> __( 'enabale / disable header on single Post WordPress Template', 'gourmand-light' )
								));
								$post -> add_field( "{$slug}-post-tmp-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Single Post Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable single post elements over header banner', 'gourmand-light' )
								));
								$post -> add_field( "{$slug}-post-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Additional Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable additional elements like: Logo, Small Title, Strong Title, Description and Buttons ( overwrite above option )', 'gourmand-light' )
								));

								$pm = $post -> add_tab_( "{$slug}-post-media", array(
									'title'	=> __( 'Media', 'gourmand-light' )
								));

									{	//	Post Media Fields

										$pm -> add_field( "{$slug}-post-media", array(
											'type'			=> 'checkbox',
											'label'			=> __( 'Display Single Post Media', 'gourmand-light' ),
											'description'	=> __( 'enable / disable single post media ( featured image, video ) instead of default header media', 'gourmand-light' )
										));
										$pm -> add_field( "{$slug}-post-no-media", array(
											'type'			=> 'checkbox',
											'label'			=> __( 'Hide Header ( no Single Media )', 'gourmand-light' ),
											'description'	=> __( 'Hide Header Banner when missing the single post media ( featured image, video )', 'gourmand-light' )
										));
									}
							}

						// Single Page
						$page = $templates -> add_tab_( "{$slug}-page", array(
							'title'	=> __( 'Single Page', 'gourmand-light' )
						));

							{	// Single Page Tab and Fields

								$page -> add_field( "{$slug}-page", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Header on Single Page', 'gourmand-light' ),
									'description'	=> __( 'enabale / disable header on Single Page WordPress Template', 'gourmand-light' )
								));
								$page -> add_field( "{$slug}-page-tmp-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Single Page Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable single page elements over header banner', 'gourmand-light' )
								));
								$page -> add_field( "{$slug}-page-additional", array(
									'type'			=> 'checkbox',
									'label'			=> __( 'Display Additional Elements', 'gourmand-light' ),
									'description'	=> __( 'enable / disable additional elements like: Logo, Small Title, Strong Title, Description and Buttons ( overwrite above option )', 'gourmand-light' )
								));

								$pm = $page -> add_tab_( "{$slug}-page-media", array(
									'title'	=> __( 'Media', 'gourmand-light' )
								));
									{	//	Page Media Fields

										$pm -> add_field( "{$slug}-page-media", array(
											'type'			=> 'checkbox',
											'label'			=> __( 'Display Single Page Media', 'gourmand-light' ),
											'description'	=> __( 'enable / disable single page media ( featured image, video ) instead of default header media', 'gourmand-light' )
										));
										$pm -> add_field( "{$slug}-page-no-media", array(
											'type'			=> 'checkbox',
											'label'			=> __( 'Hide Header ( no Single Media )', 'gourmand-light' ),
											'description'	=> __( 'Hide Header Banner when missing the single page media ( featured image, video )', 'gourmand-light' )
										));
									}
							}
					}

				return $obj;
			}

			/**
			 *	Appearance
			 */

			protected function appearance( $slug, $obj )
			{
				// Appearance
				$appearance = $obj -> add_tab_( "{$slug}-appearance", array(
					'title'			=> __( 'Appearance', 'gourmand-light' )
				));

					{	// Appearance Tab and Fields

						$appearance -> add_field( "{$slug}-nav-over-banner", array(
							'type'			=> 'checkbox',
							'priority'		=> 15,
							'label'			=> __( 'Navigation over Header Banner', 'gourmand-light' ),
							'description'	=> __( 'Display page navigation over the Header Banner ( Website Identity and Menu Elements ).', 'gourmand-light' ),
						));
						$appearance -> add_field( "{$slug}-percent-height", array(
							'type'			=> 'percent',
							'priority'		=> 20,
							'label'			=> __( 'Header Height', 'gourmand-light' ),
							'description'	=> __( 'Set Header Height relative to Screen Height.', 'gourmand-light' ),
						));
						$appearance -> add_field( "{$slug}-height", array(
							'type'			=> 'natural',
							'priority'		=> 20,
							'description'	=> __( 'Or set fix Height in pixels. The Height will be calculated automatically and proportionally for each type of device.', 'gourmand-light' ),
							'attrs'		=> array(
								'min'	=> 200,
								'max'	=> 1800,
								'unit'	=> 'px'
							)
						));
						$appearance -> add_field( "{$slug}-bkg-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Background Color', 'gourmand-light' ),
						));
						$appearance -> add_field( "{$slug}-mask", array(
							'type'			=> 'checkbox',
							'label'			=> __( 'Use Background Mask', 'gourmand-light' ),
							'description'	=> __( 'by default the mask is a dark transparent foil over the header background image.', 'gourmand-light' )
						));
						$appearance -> add_field( "{$slug}-mask-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Mask Color', 'gourmand-light' ),
						));
						$appearance -> add_field( "{$slug}-mask-transp", array(
							'type'			=> 'percent',
							'label'			=> __( 'Mask Opacity', 'gourmand-light' ),
						));
						$appearance -> add_field( "{$slug}-align", array(
							'type'			=> 'select',
							'label'			=> __( 'Horizontal Alignment', 'gourmand-light' ),
							'description'	=> __( 'align elements: Small Title, Headline, Description and Buttons.', 'gourmand-light' ),
							'options'		=> array(
								'left'			=> __( 'Left', 'gourmand-light' ),
								'center'		=> __( 'Center', 'gourmand-light' ),
								'right'			=> __( 'Right', 'gourmand-light' )
							)
						));
						$appearance -> add_field( "{$slug}-v-align", array(
							'type'			=> 'select',
							'label'			=> __( 'Vertical Alignment', 'gourmand-light' ),
							'description'	=> __( 'align elements: Small Title, Headline, Description and Buttons.', 'gourmand-light' ),
							'options'		=> array(
								'top'			=> __( 'Top', 'gourmand-light' ),
								'middle'		=> __( 'Middle', 'gourmand-light' ),
								'bottom'		=> __( 'Bottom', 'gourmand-light' )
							)
						));
					}

				return $obj;
			}

			/**
			 *	Templates
			 */

			protected function media( $slug, $obj )
			{
				// Media
				$media = $obj -> add_tab_( "{$slug}-media", array(
					'title'			=> __( 'Media', 'gourmand-light' )
				));

					{	// Media Tab and Fields

						$media -> add_field( "{$slug}-image", array(
							'type'			=> 'uploader',
							'label'			=> __( 'Image', 'gourmand-light' ),
							'description'	=> __( 'Click “Add new image” to upload an image file from your computer. Your theme works best with an image that matches the size of your video — you’ll be able to crop your image once you upload it for a perfect fit.', 'gourmand-light' ),
						));

						$media -> add_field( "{$slug}-video", array(
							'type'			=> 'uploader',
							'label'			=> __( 'Upload Video', 'gourmand-light' ),
							'description'	=> __( 'Upload your video in .mp4 format and minimize its file size for best results. Your theme recommends dimensions of 2560 × 1440 pixels.', 'gourmand-light' ),
						));

						$media -> add_field( "{$slug}-video-url", array(
							'type'			=> 'url',
							'description'	=> __( 'Or, enter a YouTube URL:', 'gourmand-light' ),
						));
					}

				return $obj;
			}

			/**
			 *	Logo
			 */

			protected function logo( $slug, $obj )
			{
				$logo = $obj -> add_tab_( "{$slug}-logo", array(
					'title'			=> __( 'Logo', 'gourmand-light' ),
					'priority'		=> 40
				));

				{	// Logo Fields

					$logo -> add_field( "{$slug}-logo", array(
						'type'		=> 'uploader',
						'label'		=> __( 'Header Logo', 'gourmand-light' ),
					));

					$logo -> add_field( "{$slug}-logo-max-width", array(
						'type'		=> 'range',
						'label'		=> __( 'Max Width', 'gourmand-light' ),
						'attrs'		=> array(
							'min'	=> 300,
							'max'	=> 900,
							'unit'	=> 'px'
						)
					));
				}

				return $obj;
			}

			/**
			 *	Small Title
			 */

			protected function small_title( $slug, $obj )
			{
				$args = array(
					'id'			=> 'small-title',
					'title'			=> __( 'Small Title', 'gourmand-light' ),
					'priority'		=> 45,
					'display' 		=> array(
						'label'		=> __( 'Display Small Title', 'gourmand-light' )
					),
					'text' 			=> array(
						'label'		=> __( 'Small Title', 'gourmand-light' )
					),
					'max-width'		=> array(
						'label'		=> __( 'Max Width', 'gourmand-light' ),
						'attrs'		=> array(
							'min'	=> 0,
							'step'	=> 1,
							'max'	=> 1600,
							'unit'	=> 'px'
						)
					),
					'color' 		=> array(
						'label'		=> __( 'Color', 'gourmand-light' )
					),
					'transp' 		=> array(
						'label'		=> __( 'Transparency', 'gourmand-light' )
					)
				);

				return gourmand_light_customize_partial::text_tab( $slug, $args, $obj );
			}

			/**
			 *	Strong Title
			 */

			protected function strong_title( $slug, $obj )
			{
				$args = array(
					'id'			=> 'strong-title',
					'title'			=> __( 'Strong Title', 'gourmand-light' ),
					'priority'		=> 50,
					'display' 		=> array(
						'label'		=> __( 'Display Strong Title', 'gourmand-light' )
					),
					'text' 			=> array(
						'label'		=> __( 'Strong Title', 'gourmand-light' )
					),
					'max-width'		=> array(
						'label'		=> __( 'Max Width', 'gourmand-light' ),
						'attrs'		=> array(
							'min'	=> 0,
							'step'	=> 1,
							'max'	=> 1600,
							'unit'	=> 'px'
						)
					),
					'color' 		=> array(
						'label'		=> __( 'Color', 'gourmand-light' )
					),
					'transp' 		=> array(
						'label'		=> __( 'Transparency', 'gourmand-light' )
					)
				);

 				return gourmand_light_customize_partial::text_tab( $slug, $args, $obj );
			}

			/**
			 *	Description
			 */

			protected function description( $slug, $obj )
			{
				$args = array(
					'id'			=> 'description',
					'title'			=> __( 'Description', 'gourmand-light' ),
					'priority'		=> 55,
					'display' 		=> array(
						'label'		=> __( 'Display Description', 'gourmand-light' )
					),
					'editor' 		=> array(
						'label'		=> __( 'Description', 'gourmand-light' ),
						'attrs'		=> array(
							'aligns'	=> false,
							'accent'	=> false,
							'break'		=> false,
							'style'		=> 2
						)
					),
					'max-width'		=> array(
						'label'		=> __( 'Max Width', 'gourmand-light' ),
						'attrs'		=> array(
							'min'	=> 0,
							'step'	=> 1,
							'max'	=> 1600,
							'unit'	=> 'px'
						)
					),
					'color' 		=> array(
						'label'		=> __( 'Color', 'gourmand-light' )
					),
					'transp' 		=> array(
						'label'		=> __( 'Transparency', 'gourmand-light' )
					)
				);

 				return gourmand_light_customize_partial::text_tab( $slug, $args, $obj );
			}

			/**
			 *	Buttons
			 */

			protected function buttons( $slug, $obj )
			{
				$buttons = $obj -> add_tab_( "{$slug}-buttons", array(
					'title'		=> __( 'Buttons', 'gourmnad' ),
					'priority'	=> 60,
				));

				{	// Buttons Tabs and Fields

					$buttons = gourmand_light_customize_partial::button_tab( $slug, array(
						'id'		=> 'btn-1',
						'title'		=> __( 'Button 1', 'gourmand-light' ),
					), $buttons );

					$buttons = gourmand_light_customize_partial::button_tab( $slug, array(
						'id'		=> 'btn-2',
						'title'		=> __( 'Button 2', 'gourmand-light' ),
					), $buttons );

					$buttons = gourmand_light_customize_partial::button_tab( $slug, array(
						'id'		=> 'btn-3',
						'title'		=> __( 'Button 3', 'gourmand-light' ),
					), $buttons );
				}

				return $obj;
			}
		}
	}
?>
