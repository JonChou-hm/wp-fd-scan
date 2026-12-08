<?php

	/**
	 *	Customize Section - Comments
	 *
	 *  @creaded    May 31, 2018
	 *  @updated    May 31, 2018
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.3
	 *  @version    0.0.1
	 */

	function gourmand_light_customize_section__comments( $wp_customize )
	{
		$section = new gourmand_customize_section( 'gourmand-comments', array(
			'title'		=> __( 'Comments', 'gourmand-light' ),
			'priority'	=> 46
		), $wp_customize );

			{	// Comments Fields

				$section -> add_field( 'comments-type', array(
					'type'			=> 'select',
					'label'			=> __( 'Comments Type', 'gourmand-light' ),
					'description'	=> __( 'you can choose from WordPress Classic, Facebook and DISQUS.', 'gourmand-light' ),
					'options'		=> array(
						'classic'		=> __( 'WordPress Classic Comments', 'gourmand-light' ),
						'facebook'		=> __( 'Facebook Comments', 'gourmand-light' ),
						'disqus'		=> __( 'DISQUS Comments', 'gourmand-light' )
					)
				));

				$section -> add_field( 'fb-nr-comments', array(
					'type'			=> 'natural',
					'label'			=> __( 'Facebook number of comments', 'gourmand-light' ),
					'description'	=> __( 'the number of comments in the thread.', 'gourmand-light' ),
					'callback'		=> function(){
						$type = esc_attr( gourmand_mod::get( 'comments-type' ) );

						return $type == 'facebook';
					}
				));

				$section -> add_field( 'fb-app-id', array(
					'type'			=> 'text',
					'label'			=> __( 'Facebook Application ID', 'gourmand-light' ),
					'description'	=> __( 'Necessary to manage the Facebook comments.', 'gourmand-light' ),
					'callback'		=> function(){
						$type = esc_attr( gourmand_mod::get( 'comments-type' ) );

						return $type == 'facebook';
					}
				));

				$section -> add_field( 'disqus-shortname', array(
					'type'			=> 'text',
					'label'			=> __( 'Disqus Shortname', 'gourmand-light' ),
					'description'	=> __( 'is strictly necessary to display the Disqus comments.', 'gourmand-light' ),
					'transport'		=> 'refresh',
					'callback'		=> function(){
						$type = esc_attr( gourmand_mod::get( 'comments-type' ) );

						return $type == 'disqus';
					}
				));
			}
	}

	add_action( 'customize_register', 'gourmand_light_customize_section__comments' );
?>
