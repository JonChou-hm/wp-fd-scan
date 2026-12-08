<?php

	/**
	 *	Testimonials Config Section
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	$cfgs = gourmand_config::merge( (array)gourmand_config::get( 'theme-mods' ), array(

		'front-page-content-testimonials' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),

		//	Appearance
		'front-page-content-testimonials-space' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-space' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-testimonials-between-space' => array(
			'default'	=> 20,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-testimonials-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-testimonials-gradient' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-testimonials-gradient-bkg-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-gradient-bkg-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		/*'front-page-content-testimonials-mask' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-testimonials-mask-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-testimonials-mask-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-mask-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),*/

		//	Decoration
		'front-page-content-testimonials-decor' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors' ),
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-testimonials-decor-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-testimonials-decor-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-decors-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	Title
		'front-page-content-testimonials-title' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-testimonials-title-text' => array(
			'default'	=> sprintf( __( 'What %1s', 'gourmand-light' ), '<span class="accent-color">' . __( 'People Say', 'gourmand-light' ) . '</span>' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),
		'front-page-content-testimonials-title-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-testimonials-title-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-titles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),

		//	SubTitle
		'front-page-content-testimonials-subtitle' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-testimonials-subtitle-text' => array(
			'default'	=> __( 'Testimonials', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-testimonials-subtitle-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-testimonials-subtitle-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-testimonials-subtitle-max-width'  => array(
			'default'	=> gourmand_mod::get( 'front-page-content-subtitles-max-width' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),

		//	Description
		'front-page-content-testimonials-desc' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-testimonials-desc-text' => array(
			'default'	=> '<em>' . __( 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Quisque venenatis lectus non purus dignissim faucibus vestibulum a commodo massa.', 'gourmand-light' ) . '</em>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
		'front-page-content-testimonials-desc-color' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-color' ),
			'sanitize'	=> array( 'gourmand_esc', 'color' )
		),
		'front-page-content-testimonials-desc-transp' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-transp' ),
			'sanitize'	=> array( 'gourmand_esc', 'percent' )
		),
		'front-page-content-testimonials-desc-max-width' => array(
			'default'	=> gourmand_mod::get( 'front-page-content-descs-max-width' ),
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),

		// Section Icon
		'front-page-content-testimonials-icon-size' => array(
			'default'	=> 120,
			'sanitize'	=> array( 'gourmand_esc', 'natural' )
		),
		'front-page-content-testimonials-icon-style' => array(
			'default'	=> 'circled',
			'sanitize'	=> array( 'gourmand_esc', 'figures' )
		),

		//	Testimonials
		//	Testimonials 1
		'front-page-content-testimonials-1' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-testimonials-1-title' => array(
			'default'	=> __( 'Lorem ipsum dolor sit amet, consectetur', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-testimonials-1-rank' => array(
			'default'	=> 5,
			'sanitize'	=> array( 'gourmand_esc', 'rank' )
		),
		'front-page-content-testimonials-1-desc' => array(
			'default'	=> '<p><em>' . __( 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Donec eget enim tortor. In blandit mi eu molestie lobortis. Curabitur nec nibh ut odio condimentum elementum sit amet sed mauris. Curabitur cursus facilisis enim ac sollicitudin. Morbi finibus vel ligula nec scelerisque. Sed urna est, convallis sit amet scelerisque sed, interdum eu odio. Mauris malesuada pretium lobortis.', 'gourmand-light' ) . '</em></p>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
		'front-page-content-testimonials-1-author-url' => array(
			'default'	=> 'http://mythem.es',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-testimonials-1-author-email' => array(
			'default'	=> null,
			'sanitize'	=> array( 'gourmand_esc', 'email' )
		),
		'front-page-content-testimonials-1-author-image' => array(
			'default'	=> get_template_directory_uri() . '/assets/skins/default/img/ts-1.jpg',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-testimonials-1-author-name' => array(
			'default'	=> __( 'Alexei Vakulovsky', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-testimonials-1-author-desc' => array(
			'default'	=> __( 'Master Chef, France, Paris', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),

		//	Testimonials 2
		'front-page-content-testimonials-2' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-testimonials-2-title' => array(
			'default'	=> __( 'Cras pulvinar, elit at facilisis dapibus, magna felis', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-testimonials-2-rank' => array(
			'default'	=> 4,
			'sanitize'	=> array( 'gourmand_esc', 'rank' )
		),
		'front-page-content-testimonials-2-desc' => array(
			'default'	=> '<p><em>' . __( 'Aenean ultrices, orci nec fringilla condimentum, ex sapien ultricies mi, sed pulvinar nulla metus sed arcu. Nunc facilisis et odio ac pharetra. Duis at viverra tortor. Donec nunc augue, sodales eu felis tempus, vehicula ultrices libero. Aliquam ultrices neque id venenatis aliquet.', 'gourmand-light' ) . '</em></p>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
		'front-page-content-testimonials-2-author-url' => array(
			'default'	=> 'http://mythem.es',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-testimonials-2-author-email' => array(
			'default'	=> null,
			'sanitize'	=> array( 'gourmand_esc', 'email' )
		),
		'front-page-content-testimonials-2-author-image' => array(
			'default'	=> get_template_directory_uri() . '/assets/skins/default/img/ts-2.jpg',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-testimonials-2-author-name' => array(
			'default'	=> __( 'Robert Grouwsky', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-testimonials-2-author-desc' => array(
			'default'	=> __( 'Micheline Inspector, Prague', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		),

		//	Testimonials 3
		'front-page-content-testimonials-3' => array(
			'default'	=> true,
			'sanitize'	=> array( 'gourmand_esc', 'logic' )
		),
		'front-page-content-testimonials-3-title' => array(
			'default'	=> __( 'Pellentesque volutpat ante id turpis tincidunt', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-testimonials-3-rank' => array(
			'default'	=> 5,
			'sanitize'	=> array( 'gourmand_esc', 'rank' )
		),
		'front-page-content-testimonials-3-desc' => array(
			'default'	=>	'<p><em>' . __( 'Ut ut dolor libero. Aenean malesuada sit amet neque non sagittis. Morbi mollis tincidunt urna bibendum tincidunt. Nam sed tincidunt odio. Vestibulum fringilla pharetra gravida. Nam sed vestibulum quam.', 'gourmand-light' ) . '</em></p>' .
							'<p><em>' . __( 'Orci varius natoque penatibus et magnis dis parturient montes, nascetur ridiculus mus. In neque nunc, iaculis eget nulla eget, rhoncus bibendum elit', 'gourmand-light' ) . '</em></p>',
			'sanitize'	=> array( 'gourmand_esc', 'editor_break' )
		),
		'front-page-content-testimonials-3-author-url' => array(
			'default'	=> 'http://mythem.es',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-testimonials-3-author-email' => array(
			'default'	=> null,
			'sanitize'	=> array( 'gourmand_esc', 'email' )
		),
		'front-page-content-testimonials-3-author-image' => array(
			'default'	=> get_template_directory_uri() . '/assets/skins/default/img/ts-3.jpg',
			'sanitize'	=> array( 'gourmand_esc', 'url' )
		),
		'front-page-content-testimonials-3-author-name' => array(
			'default'	=> __( 'Gabriela Pozzo', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'text' )
		),
		'front-page-content-testimonials-3-author-desc' => array(
			'default'	=> __( 'Restaurant Owner, Roma', 'gourmand-light' ),
			'sanitize'	=> array( 'gourmand_esc', 'editor' )
		)
	));

	gourmand_config::set( 'theme-mods', $cfgs );
?>
