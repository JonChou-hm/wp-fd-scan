<?php

	/**
	 *	Customize Section - Navigation
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	function gourmand_light_navigation_section( $section )
	{

		$over_header = $section -> add_tab_( 'gourmand-nav-over-header', array(
			'title'			=> __( 'Navigation over Header Banner', 'gourmand-light' ),
			'description'	=> __( 'if you enable the option "Navigation over Header Banner" ( Header Appearance Options ) then for a better contrast you can Customize the Navigation Elements Appearance.', 'gourmand-light' )
		));

			{	// Navigation Over Header Banner Tabs and Fields
				$over_header -> add_field( 'nav-over-header-bkg', array(
					'type'			=> 'checkbox',
					'label' 		=> __( 'Use Background Color', 'gourmand-light' ),
				));

				$over_header -> add_field( 'nav-over-header-bkg-color', array(
					'type'	=> 'color',
					'label' => __( 'Background Color', 'gourmand-light' )
				));

				$over_header -> add_field( 'nav-over-header-bkg-transp', array(
					'type'	=> 'percent',
					'label' => __( 'Background Transparency', 'gourmand-light' )
				));

				$over_header -> add_field( 'nav-over-header-delimiter', array(
					'type'			=> 'checkbox',
					'label' 		=> __( 'Display Bottom Delimiter', 'gourmand-light' ),
					'description'	=> __( 'enable / disable bottom Navigation Delimiter. Delimiter is one of the decorations elements', 'gourmand-light' )
				));

				$over_header -> add_field( 'nav-over-header-decor-color', array(
					'type'			=> 'color',
					'label' 		=> __( 'Decorations Color', 'gourmand-light' ),
					'description'	=> __( 'Decorations are the separators between Menu and others Elements', 'gourmand-light' )
				));

				$over_header -> add_field( 'nav-over-header-decor-transp', array(
					'type'	=> 'percent',
					'label' => __( 'Decorations Transparency', 'gourmand-light' )
				));

				$site_identity = $over_header -> add_tab_( 'nav-over-header-site-identity', array(
					'title' => __( 'Site Identity', 'gourmand-light' )
				));

				{	// Site Identity Tabs and Fields

					$site_title = $site_identity -> add_tab_( 'nav-over-header-site-title', array(
						'title' 		=> __( 'Site Title', 'gourmand-light' ),
						'description' 	=> __( 'WebSite Title', 'gourmand-light' ),
					));

						{
							$site_title -> add_field( 'nav-over-header-site-title-color', array(
								'type'			=> 'color',
								'label' 		=> __( 'Color', 'gourmand-light' )
							));

							$site_title -> add_field( 'nav-over-header-site-title-transp', array(
								'type'			=> 'percent',
								'label' 		=> __( 'Transparency', 'gourmand-light' )
							));

							$site_title -> add_field( 'nav-over-header-site-title-h-color', array(
								'type'			=> 'color',
								'label' 		=> __( 'Effect Color', 'gourmand-light' ),
								'description'	=> __( 'the Color when the mouse cursor is over the WebSite Title', 'gourmand-light' )
							));

							$site_title -> add_field( 'nav-over-header-site-title-h-transp', array(
								'type'			=> 'percent',
								'label' 		=> __( 'Effect Transparency', 'gourmand-light' ),
								'description'	=> __( 'the Transparency when the mouse cursor is over the WebSite Title', 'gourmand-light' )
							));
						}

					$tagline = $site_identity -> add_tab_( 'nav-over-header-tagline', array(
						'title' 		=> __( 'Tagline', 'gourmand-light' ),
						'description' 	=> __( 'WebSite Description', 'gourmand-light' )
					));

						{
							$tagline -> add_field( 'nav-over-header-tagline-color', array(
								'type'			=> 'color',
								'label' 		=> __( 'Color', 'gourmand-light' )
							));

							$tagline -> add_field( 'nav-over-header-tagline-transp', array(
								'type'			=> 'percent',
								'label' 		=> __( 'Transparency', 'gourmand-light' )
							));

							$tagline -> add_field( 'nav-over-header-tagline-h-color', array(
								'type'			=> 'color',
								'label' 		=> __( 'Effect Color', 'gourmand-light' ),
								'description'	=> __( 'the Color when the mouse cursor is over the WebSite Description', 'gourmand-light' )
							));

							$tagline -> add_field( 'nav-over-header-tagline-h-transp', array(
								'type'			=> 'percent',
								'label' 		=> __( 'Effect Transparency', 'gourmand-light' ),
								'description'	=> __( 'the Transparency when the mouse cursor is over the WebSite Description', 'gourmand-light' )
							));
						}

				}

				$menu = $over_header -> add_tab_( 'nav-over-header-menu', array(
					'title' => __( 'Menu', 'gourmand-light' )
				));

					{
						$menu -> add_field( 'nav-over-header-link-color', array(
							'type'			=> 'color',
							'label' 		=> __( 'Link Color', 'gourmand-light' )
						));

						$menu -> add_field( 'nav-over-header-link-transp', array(
							'type'			=> 'percent',
							'label' 		=> __( 'Link Transparency', 'gourmand-light' )
						));

						$menu -> add_field( 'nav-over-header-link-h-color', array(
							'type'			=> 'color',
							'label' 		=> __( 'Link Effect Color', 'gourmand-light' ),
							'description'	=> __( 'the Color when the mouse cursor is over the Menu Link', 'gourmand-light' ),
						));

						$menu -> add_field( 'nav-over-header-link-h-transp', array(
							'type'			=> 'percent',
							'label' 		=> __( 'Link Effect Transparency', 'gourmand-light' ),
							'description'	=> __( 'the Transparency when the mouse cursor is over the Menu Link', 'gourmand-light' )
						));

						$menu -> add_field( 'nav-over-header-current-link-color', array(
							'type'			=> 'color',
							'label' 		=> __( 'Current Link Color', 'gourmand-light' )
						));

						$menu -> add_field( 'nav-over-header-current-link-transp', array(
							'type'			=> 'percent',
							'label' 		=> __( 'Current Link Transparency', 'gourmand-light' )
						));
					}
			}

		return $section;
	}

	add_action( 'gourmand_navigation_section', 'gourmand_light_navigation_section' );
?>
