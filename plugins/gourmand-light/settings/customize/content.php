<?php

	/**
	 *	Content Tabs (Partials)
	 *
	 *	Tabs:
	 *
	 *	features
	 *	content
	 *	about
	 *	daily-dishes
	 *	call-action
	 *	services
	 *	menu
	 *	testimonials
	 *	reservation
	 *	contact
	 *	latest-news
	 *
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	function gourmand_light_customize_section__front_page_content( $wp_customize )
	{
		/**
		 *	Front Page Content Section
		 */

		$section = new gourmand_customize_section( 'gourmand-front-page-sections', array(
			'title'	=> __( 'Front Page Sections', 'gourmand-light' ),
			'priority'	=> 35,
			'callback'	=> function(){
				return absint( get_option( 'page_on_front' ) ) && (bool)get_option( 'show_on_front' ) && is_front_page();
			}
		), $wp_customize);


			/**
			 *	Front Page Content - Sections
			 */

			gourmand_light_customize_front_page_content( 'front-page-content', $section );
	}

	add_action( 'customize_register', 'gourmand_light_customize_section__front_page_content' );


	function gourmand_light_customize_front_page_content( $slug, $section )
	{
		{	//	Settings

			$section -> add_field( $slug, array(
				'type'			=> 'checkbox',
				'label'			=> __( 'Custom Sections', 'gourmand-light' ),
				'description'	=> __( 'Overwrite default Front Page Content with Gourmand Custom Sections.', 'gourmand-light' )
			));

			/*$section -> add_field( "{$slug}-landing-nav", array(
				'type'			=> 'checkbox',
				'label'			=> __( 'Landing Page Navigation', 'gourmand-light' ),
				'description'	=> __( '...', 'gourmand-light' ),
				'default'		=> true
			));*/

			{	// Settings Tab

				$settings = $section -> add_tab_( "{$slug}-settings", array(
					'title' 		=> __( 'Sections Settings', 'gourmand-light' ),
					'description' 	=> __( 'General settings for all sections', 'gourmand-light' )
				));

				{	// Appearance Tab

					$appearance = $settings -> add_tab_( "{$slug}-appearance", array(
						'title' 		=> __( 'Appearance', 'gourmand-light' ),
						'description' 	=> __( 'General appearance settings for all Sections.', 'gourmand-light' )
					));

					{	// Appearance fields

						$appearance -> add_field( "$slug-space", array(
							'type'			=> 'number',
							'label'			=> __( 'Space', 'gourmand-light' ),
							'description'	=> __( 'Top and Bottom inner Sections Space.', 'gourmand-light' ),
							'attrs'			=> array(
								'min'	=> 40,
								'max'	=> 200,
								'unit'	=> 'px'
							)
						));

						$appearance -> add_field( "$slug-bkg-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Background Color', 'gourmand-light' )
						));

						$appearance -> add_field( "$slug-gradient", array(
							'type'			=> 'checkbox',
							'label'			=> __( 'Use Gradient', 'gourmand-light' ),
							'description'	=> __( 'Use background color as a linear gradient', 'gourmand-light' )
						));

						$appearance -> add_field( "$slug-gradient-bkg-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Gradient Background Color', 'gourmand-light' )
						));
					}

					$decors = $settings -> add_tab_( "{$slug}-decors", array(
						'title' 		=> __( 'Decorations', 'gourmand-light' ),
						'description' 	=> __( 'General decorations settings for all Sections.', 'gourmand-light' ),
					));

					{	// Decorations Fields

						$decors -> add_field( "{$slug}-decors", array(
							'type'			=> 'checkbox',
							'label'			=> __( 'Display Decorations', 'gourmand-light' )
						));

						$decors -> add_field( "{$slug}-decors-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Color', 'gourmand-light' )
						));

						$decors -> add_field( "{$slug}-decors-transp", array(
							'type'			=> 'percent',
							'label'			=> __( 'Transparency', 'gourmand-light' )
						));

					}

					$titles = $settings -> add_tab_( "{$slug}-titles", array(
						'title' 		=> __( 'Titles', 'gourmand-light' ),
						'description' 	=> __( 'General titles settings for all Sections.', 'gourmand-light' ),
					));

					{	// Titles fields

						$titles -> add_field( "{$slug}-titles-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Color', 'gourmand-light' )
						));

						$titles -> add_field( "{$slug}-titles-transp", array(
							'type'			=> 'percent',
							'label'			=> __( 'Transparency', 'gourmand-light' )
						));

					}

					$subtitle = $settings -> add_tab_( "{$slug}-subtitles", array(
						'title' 		=> __( 'Subtitles', 'gourmand-light' ),
						'description' 	=> __( 'General subtitles settings for all Sections.', 'gourmand-light' )
					));

					{	// Subtitles fields

						$subtitle -> add_field( "{$slug}-subtitles-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Color', 'gourmand-light' )
						));

						$subtitle -> add_field( "{$slug}-subtitles-transp", array(
							'type'			=> 'percent',
							'label'			=> __( 'Transparency', 'gourmand-light' )
						));

					}

					$desc = $settings -> add_tab_( "{$slug}-descs", array(
						'title' 		=> __( 'Descriptions', 'gourmand-light' ),
						'description' 	=> __( 'General descriptions settings for all Sections.', 'gourmand-light' )
					));

					{	// Descriptions fields

						$desc -> add_field( "{$slug}-descs-color", array(
							'type'			=> 'color',
							'label'			=> __( 'Color', 'gourmand-light' )
						));

						$desc -> add_field( "{$slug}-descs-transp", array(
							'type'			=> 'percent',
							'label'			=> __( 'Transparency', 'gourmand-light' )
						));

					}
				}
			}
		}

		/**
		 *	Content Tabs
		 */

		{
			/**
			 *	Features Tab
			 */

			if( apply_filters( 'gourmand_settings_features_section', true ) ){
				$features = $section -> add_tab_( "{$slug}-features", array(
					'title'			=> __( 'Features Section', 'gourmand-light' ),
					'priority'		=> 15,
				));

					$partial = new gourmand_light_customize_features_partial( "{$slug}-features", $features );
					$partial -> add();
			}

			/**
			 *	About Tab
			 */

			if( apply_filters( 'gourmand_settings_about_section', true ) ){
				$about = $section -> add_tab_( "{$slug}-about", array(
					'title'			=> __( 'About Section', 'gourmand-light' ),
					'priority'		=> 20,
				));

					$partial = new gourmand_light_customize_about_partial( "{$slug}-about", $about );
					$partial -> add();
			}


			/**
			 *	Call Action Tab
			 */

			if( apply_filters( 'gourmand_settings_call_action_section', true ) ){
				$call_action = $section -> add_tab_( "{$slug}-call-action", array(
 					'title'			=> __( 'Call Action Section', 'gourmand-light' ),
					'priority'		=> 30,
 				));

 					$partial = new gourmand_light_customize_call_action_partial( "{$slug}-call-action", $call_action );
					$partial -> add();
			}


			/**
			 *	Services Tab
			 */

			if( apply_filters( 'gourmand_settings_services_section', true ) ){
				$services = $section -> add_tab_( "{$slug}-services", array(
 					'title'			=> __( 'Services Section', 'gourmand-light' ),
					'priority'		=> 35,
 				));

 					$partial = new gourmand_light_customize_services_partial( "{$slug}-services", $services );
					$partial -> add();
			}

			/**
			 *	Chef Menu
			 */

			if( apply_filters( 'gourmand_settings_chef_menu_section', true ) ){
				$menu = $section -> add_tab_( "{$slug}-chef-menu", array(
					'title'			=> __( 'Chef Menu Section', 'gourmand-light' ),
					'priority'		=> 40,
				));

					$partial = new gourmand_light_customize_chef_menu_partial( "{$slug}-chef-menu", $menu );
					$partial -> add();
			}


			/**
			 *	Testimonials Tab
			 */

			if( apply_filters( 'gourmand_settings_testimonials_section', true ) ){
				$testimonials = $section -> add_tab_( "{$slug}-testimonials", array(
 					'title'			=> __( 'Testimonials Section', 'gourmand-light' ),
					'priority'		=> 45,
 				));

 					$partial = new gourmand_light_customize_testimonials_partial( "{$slug}-testimonials", $testimonials );
					$partial -> add();
			}


			/**
			 *	Reservation Tab
			 */

			if( apply_filters( 'gourmand_settings_reservation_section', true ) ){
				$reservation = $section -> add_tab_( "{$slug}-reservation", array(
 					'title'			=> __( 'Reservation Section', 'gourmand-light' ),
					'priority'		=> 50,
 				));

 					$partial = new gourmand_light_customize_reservation_partial( "{$slug}-reservation", $reservation );
					$partial -> add();
			}


			/**
			 *	Latest News Tab
			 */

			if( apply_filters( 'gourmand_settings_latest_news_section', true ) ){
				$latest_news = $section -> add_tab_( "{$slug}-latest-news", array(
 					'title'			=> __( 'Latest News Section', 'gourmand-light' ),
					'priority'		=> 55,
 				));

 					$partial = new gourmand_light_customize_latest_news_partial( "{$slug}-latest-news", $latest_news );
					$partial -> add();
			}


			/**
			 *	Contact Tab
			 */

			if( apply_filters( 'gourmand_settings_contact_section', true ) ){
				$contact = $section -> add_tab_( "{$slug}-contact", array(
 					'title'			=> __( 'Contact Section', 'gourmand-light' ),
					'priority'		=> 60,
 				));

 					$partial = new gourmand_light_customize_contact_partial( "{$slug}-contact", $contact );
					$partial -> add();
			}


			/**
			 *	Add Others Tab / Partials
			 */

			do_action( 'gourmand_page_content_section', $slug, $section );
		}
	}
?>
