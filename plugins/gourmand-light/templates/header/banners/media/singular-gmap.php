<?php
	/**
	 *  Singlular Header Media ( post, page, [product, portfolio] )
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017

	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	global $post;

	// Enqueue Scripts
	gourmand_modules::set( 'gmap', array(
		'require' => array(
			'api'       => '//maps.googleapis.com/maps/api/js?key=AIzaSyDxdTmx492T0Tb7VTUu0VHRqg9U28XnpUI',
			'module'    => gourmand_light::plugin_uri() . '/assets/skins/default/js/gmap.js'
		),
		'args' => array(
			array(
				'zoom'				=> gourmand_esc::natural( gourmand_meta::get( $post -> ID, 'gourmand-gmap-zoom', 4 ) ),
				'lat'				=> gourmand_esc::attr( gourmand_meta::get( $post -> ID, 'gourmand-gmap-lat', 47.772594932483 ) ),
				'lng'				=> gourmand_esc::attr( gourmand_meta::get( $post -> ID, 'gourmand-gmap-lng', 1.8596535022735 ) ),
				'markers'    		=> array(
					0 => array(
						'title'         	=> gourmand_esc::text( gourmand_meta::get( $post -> ID, 'gourmand-gmap-marker-title', __( 'Marker title' , 'gourmand-light' ) ) ),
						'description'		=> gourmand_esc::textarea( gourmand_meta::get( $post -> ID, 'gourmand-gmap-marker-description', __( 'Google map marker with short description.', 'gourmand-light' ) ) ),
						'lat'           	=> gourmand_esc::attr( gourmand_meta::get( $post -> ID, 'gourmand-gmap-lat', 47.772594932483 ) ),
						'lng'           	=> gourmand_esc::attr( gourmand_meta::get( $post -> ID, 'gourmand-gmap-lng', 1.8596535022735 ) ),
						'icon'          	=> gourmand_light::plugin_uri() . '/assets/theme/img/marker.png'
					)
				)
			)
		)
	));
?>

	<div class="gourmand-gmap-wrapper">
		<div class="gourmand-gmap-canvas"></div>
	</div>
