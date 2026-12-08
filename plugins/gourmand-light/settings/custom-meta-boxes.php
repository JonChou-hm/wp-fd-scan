<?php

	/**
	 *	Custom Meta Boxes
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand Light
	 *  @since      Gourmand Light 0.0.1
	 *  @version    0.0.1
	 */

	/**
	 *	Add new Context
	 */

	function gourmand_light_after_title_meta_context()
	{
		global $post;

		do_meta_boxes( get_current_screen(), 'gourmand_after_title', $post );
	}

	add_action( 'edit_form_after_title', 'gourmand_light_after_title_meta_context' );

	/**
	 *	Collapse MetaBoxes
	 */

	function gourmand_light_closed_meta_boxes( $closed )
	{
		if( !is_array( $closed ) )
			$closed = array();

		if ( !in_array( 'gourmand-additional', $closed ) || get_option( 'gourmand-closed-additiona-meta-boxes' ) ){
			$closed[] = 'gourmand-additional';
			update_option( 'gourmand-closed-additional-meta-boxes', true );
		}

		if ( !in_array( 'gourmand-header', $closed ) || get_option( 'gourmand-closed-header-meta-boxes' ) ){
			$closed[] = 'gourmand-header';
			update_option( 'gourmand-closed-header-meta-boxes', true );
		}

		return $closed;
	}

	add_filter( 'get_user_option_closedpostboxes_page', 'gourmand_light_closed_meta_boxes' );

	/**
	 *	Pages
	 */

	function gourmand_light_meta_save_additional( $post_id )
	{
		if( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
 			return;

 		if( isset( $_POST ) && !empty( $_POST ) ){

			// Gourmand Subtitle
			if( isset( $_POST[ 'gourmand-subtitle' ] ) && !empty( $_POST[ 'gourmand-subtitle' ] ) ){
				gourmand_meta::set( $post_id, 'gourmand-subtitle', gourmand_esc::text( $_POST[ 'gourmand-subtitle' ] ) );
			}

			else{
				gourmand_meta::delete( $post_id, 'gourmand-subtitle' );
			}

			// Gourmand Small Description
			if( isset( $_POST[ 'gourmand-description' ] ) && !empty( $_POST[ 'gourmand-description' ] ) ){
				gourmand_meta::set( $post_id, 'gourmand-description', gourmand_esc::text( $_POST[ 'gourmand-description' ] ) );
			}

			else{
				gourmand_meta::delete( $post_id, 'gourmand-description' );
			}
		}
	}

	function gourmand_light_meta_additional( $post )
	{
		echo gourmand_html::field(array(
			'title'			=> __( 'SubTitle', 'gourmand-light' ),
			'format'    	=> 'across',
			'input'     	=> array(
				'type'      	=> 'text',
				'slug'      	=> 'gourmand-subtitle',
				'theme_mod' 	=> false,
				'value'     	=> sanitize_text_field( gourmand_meta::val( $post -> ID, 'gourmand-subtitle' ) ),
			)
		));

		echo gourmand_html::field(array(
			'title'			=> __( 'Small Description', 'gourmand-light' ),
			'format'    	=> 'across',
			'input'     	=> array(
				'type'      	=> 'text',
				'slug'      	=> 'gourmand-description',
				'theme_mod' 	=> false,
				'value'     	=> sanitize_text_field( gourmand_meta::val( $post -> ID, 'gourmand-description' ) ),
			)
		));
	}

	/**
	 *	Custom Header
	 */

	function gourmand_light_meta_save_header( $post_id )
	{
		if( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			return;

		if( isset( $_POST ) && !empty( $_POST ) ){

			//	Header Type
			if( isset( $_POST[ 'gourmand-header-type' ] ) ){
				gourmand_meta::set( $post_id, 'gourmand-header-type', esc_attr( $_POST[ 'gourmand-header-type' ] ) );
			}

			//	Header Percent Height
			if( isset( $_POST[ 'gourmand-header-percent-height' ] ) ){
				gourmand_meta::set( $post_id, 'gourmand-header-percent-height', gourmand_esc::percent( $_POST[ 'gourmand-header-percent-height' ] ) );
			}

			//	Header Height
			if( isset( $_POST[ 'gourmand-header-height' ] ) ){
				gourmand_meta::set( $post_id, 'gourmand-header-height', absint( $_POST[ 'gourmand-header-height' ] ) );
			}

			/**
			 *	Google Map meta Options
			 */

			//	Zoom
			if( isset( $_POST[ 'gourmand-gmap-zoom' ] ) ){
				gourmand_meta::set( $post_id, 'gourmand-gmap-zoom', absint( $_POST[ 'gourmand-gmap-zoom' ] ) );
			}

			//	Latitude
			if( isset( $_POST[ 'gourmand-gmap-lat' ] ) ){
				gourmand_meta::set( $post_id, 'gourmand-gmap-lat', gourmand_esc::real( $_POST[ 'gourmand-gmap-lat' ] ) );
			}

			//	Longitude
			if( isset( $_POST[ 'gourmand-gmap-lng' ] ) ){
				gourmand_meta::set( $post_id, 'gourmand-gmap-lng', gourmand_esc::real( $_POST[ 'gourmand-gmap-lng' ] ) );
			}

			//	Marker Title
			if( isset( $_POST[ 'gourmand-gmap-marker-title' ] ) ){
				gourmand_meta::set( $post_id, 'gourmand-gmap-marker-title', gourmand_esc::text( $_POST[ 'gourmand-gmap-marker-title' ] ) );
			}

			//	Marker Description
			if( isset( $_POST[ 'gourmand-gmap-marker-description' ] ) ){
				gourmand_meta::set( $post_id, 'gourmand-gmap-marker-description', gourmand_esc::textarea( $_POST[ 'gourmand-gmap-marker-description' ] ) );
			}
		}
	}

	function gourmand_light_meta_header( $post )
	{
		$type = esc_attr( gourmand_meta::get( $post -> ID, 'gourmand-header-type', 'default' ) );

		if( !in_array( $type, array( 'default', 'gmap' ) ) )
			$type = 'default';

		{	/**
			 *	General Wrapper
			 */

			$desc_classes = 'gourmand-featured-image';

			if( $type == 'gmap' )
				$desc_classes = 'gourmand-featured-image hidden';

			$description = '<span class="' . esc_attr( $desc_classes ) . '">' . sprintf( __( 'From Customize &rsaquo; Header &rsaquo; Templates &rsaquo; Single Post options you can set the %1s to be used as %2s.', 'gourmand-light' ), '<strong>' . __( 'Featured Image', 'gourmand-light' ) . '</strong>', '<strong>' . __( 'Custom Header Image', 'gourmand-light' ) . '</strong>' ) . '</span>';

			if( $post -> post_type == 'page' )
				$description = '<span class="' . esc_attr( $desc_classes ) . '">' . sprintf( __( 'From Customize &rsaquo; Header &rsaquo; Templates &rsaquo; Single Page options you can set the %1s to be used as %2s.', 'gourmand-light' ), '<strong>' . __( 'Featured Image', 'gourmand-light' ) . '</strong>', '<strong>' . __( 'Custom Header Image', 'gourmand-light' ) . '</strong>' ) . '</span>';

			echo gourmand_html::$column -> wrapper( 'before' );

			echo gourmand_html::$column -> get(array(
				'layout' => array(
					'lg' 	=> 12
				),
				'boxes' => array(
					array(
						'title'		=> __( 'General Settings', 'gourmand-light' ),
						'fields'	=> array(
							array(
								'title'			=> __( 'Header Type', 'gourmand-light' ),
								'description'	=> $description,
								'format'		=> 'across',
								'input'			=> array(
									'type'      	=> 'select',
									'slug'      	=> 'gourmand-header-type',
									'theme_mod' 	=> false,
									'value'     	=> $type,
									'options'		=> array(
										'default'	=> __( 'Default', 'gourmand-light' ),
										'gmap'		=> __( 'Google Map', 'gourmand-light' ),
									),
									'actions'		=> array(
										'hide'			=> array( '.gourmand-featured-image', '.gourmand-mask-wrapper', '.gourmand-video-wrapper', '.gourmand-gmap-wrapper' ),
										'default'		=> array(
											'show'			=> array( '.gourmand-featured-image', '.gourmand-mask-wrapper' )
										),
										'video'		=> array(
											'show'			=> array( '.gourmand-video-wrapper', '.gourmand-mask-wrapper' )
										),
										'gmap'			=> array(
											'show'			=> array( '.gourmand-gmap-wrapper' )
										)
									)
								)
							),
							array(
								'title'     	=> __( 'Header Height in percents', 'gourmand-light' ),
								'description'	=> __( 'Set Header Height relative to Screen Height.', 'gourmand-light' ),
								'format'    	=> 'across',
								'input'     	=> array(
									'type'      	=> 'percent',
									'name'      	=> 'gourmand-header-percent-height',
									'value'			=> gourmand_esc::percent( gourmand_meta::get( $post -> ID, 'gourmand-header-percent-height', gourmand_mod::get( 'header-percent-height' ) ) ),
									'default'   	=> gourmand_mod::get( 'header-percent-height' ),
									'theme_mod' 	=> false
								)
							),
							array(
								'title'			=> __( 'Or set fix Height in pixels', 'gourmand-light' ),
								'description'	=> __( 'The Height will be calculated automatically and proportionally for each type of device.', 'gourmand-light' ),
								'format'    	=> 'linear',
								'input'     	=> array(
									'type'      	=> 'number',
									'name'      	=> 'gourmand-header-height',
									'value'			=> absint( gourmand_meta::get( $post -> ID, 'gourmand-header-height', gourmand_mod::get( 'header-height' ) ) ),
									'default'   	=> gourmand_mod::get( 'header-height' ),
									'theme_mod' 	=> false,
									'min'			=> 0,
									'step'			=> 1,
									'unit'			=> 'px'
								)
							)
						)
					)
				)
			));

			echo gourmand_html::$column -> wrapper( 'after' );
		}


		{	/**
			 *	Google Map Wrapper
			 */

		 	$gmap_class_wrapper = 'gourmand-gmap-wrapper hidden';

 			if( $type == 'gmap' )
 				$gmap_class_wrapper = 'gourmand-gmap-wrapper';

 			$zoom 			= gourmand_meta::get( $post -> ID, 'gourmand-gmap-zoom', 4 );
 			$lat 			= gourmand_meta::get( $post -> ID, 'gourmand-gmap-lat', 47.772594932483 );
 			$lng 			= gourmand_meta::get( $post -> ID, 'gourmand-gmap-lng', 1.8596535022735 );

 			$title 			= gourmand_meta::get( $post -> ID, 'gourmand-gmap-marker-title', __( 'Marker title' , 'gourmand-light' ) );
 			$description 	= gourmand_meta::get( $post -> ID, 'gourmand-gmap-marker-description', __( 'Google map marker with short description.', 'gourmand-light' ) );

			// Enqueue Scripts
			/*gourmand_modules::set( 'gmap', array(
				'require' => array(
					'api'       => '//maps.googleapis.com/maps/api/js?key=AIzaSyDxdTmx492T0Tb7VTUu0VHRqg9U28XnpUI',
					'module'    => gourmand_light::plugin_uri() . '/assets/theme/js/gmap.js'
				),
				'args' => array(
					'height'			=> 380,
					'canvas'			=> '.gourmand-gmap-canvas-wrapper',
					'form'				=> '',
					'zoom'				=> $zoom,
					'lat'				=> $lat,
					'lng'				=> $lng,
					'marker'    		=> array(
						'title'         	=> $title,
						'description'		=> $description,
						'lat'           	=> $lat,
						'lng'           	=> $lng,
						'icon'          	=> gourmand_light::plugin_uri() . '/assets/theme/img/marker.png'
					)
				)
			));*/

 			echo '<div class="' . $gmap_class_wrapper . '">';

 			echo gourmand_html::$column -> wrapper( 'before' );

 			/*echo gourmand_html::$column -> get(array(
 				'layout' => array(
 					'sm' 	=> 12,
 					'md' 	=> 12,
 					'lg' 	=> 12
 				),
 				'boxes' => array(
 					array(
 						'title'		=> __( 'Google Map Preview', 'gourmand-light' ),
						'content'	=> '<div class="gourmand-gmap-canvas-wrapper" style="height: 380px;"><div class="gourmand-gmap-canvas" style="height: 100%;"></div></div>'
 					)
 				)
 			));*/


			//echo gourmand_html::$column -> wrapper( 'before' );

			//echo '<div id="gourmand-form-wrapper" class="mythemes-column lg-12">';

 			echo gourmand_html::$column -> get(array(
 				'layout' => array(
 					'sm' 	=> 12,
 					'md' 	=> 6,
 					'lg' 	=> 6
 				),
 				'boxes' => array(
 					array(
 						'title'		=> __( 'Google Map Settings', 'gourmand-light' ),
 						'fields'	=> array(
 							array(
 								'title'     	=> __( 'Zoom', 'gourmand-light' ),
 								'format'    	=> 'linear',
 								'input'     		=> array(
 									'id'        	=> 'gourmand-gmap-zoom',
 									'type'      	=> 'number',
 									'name'      	=> 'gourmand-gmap-zoom',
 									'value'			=> absint( $zoom ),
 									'default'   	=> 4,
 									'min'       	=> 1,
 									'max'       	=> 21,
 									'theme_mod' 	=> false
 								)
 							),
 							array(
 								'title'         => __( 'Latitude' , 'gourmand-light' ),
 								'description'   => __( 'the center of the map' , 'gourmand-light' ),
 								'format'        => 'across',
 								'input'         => array(
 									'id'            => 'gourmand-gmap-lat',
 									'type'          => 'text',
 									'name'          => 'gourmand-gmap-lat',
 									'value'       	=> esc_attr( $lat ),
 									'default'		=> 47.772594932483,
 									'theme_mod'     => false
 								)
 							),
 							array(
 								'title'         => __( 'Longitude' , 'gourmand-light' ),
 								'description'   => __( 'the center of the map' , 'gourmand-light' ),
 								'format'        => 'across',
 								'input'         => array(
 									'id'            => 'gourmand-gmap-lng',
 									'type'          => 'text',
 									'name'          => 'gourmand-gmap-lng',
 									'value'       	=> esc_attr( $lng ),
 									'default'		=> 1.8596535022735,
 									'theme_mod'     => false
 								)
 							)
 						)
 					)
 				)
 			));

 			echo gourmand_html::$column -> get(array(
 				'layout' => array(
 					'sm' 	=> 12,
 					'md' 	=> 6,
 					'lg' 	=> 6
 				),
 				'boxes' => array(
 					array(
 						'title'		=> __( 'Marker Settings', 'gourmand-light' ),
 						'fields'	=> array(
 							array(
 								'title'     	=> __( 'Title', 'gourmand-light' ),
 								'format'    	=> 'across',
 								'input'     	=> array(
 									'id'        	=> 'gourmand-gmap-marker-title',
 									'type'      	=> 'text',
 									'name'      	=> 'gourmand-gmap-marker-title',
 									'value'       	=> gourmand_esc::text( $title ),
 									'default'       => __( 'Marker title' , 'gourmand-light' ),
 									'theme_mod' 	=> false
 								)
 							),
 							array(
 								'title'     	=> __( 'Description', 'gourmand-light' ),
 								'format'    	=> 'across',
 								'input'     	=> array(
 									'id'        	=> 'gourmand-gmap-marker-description',
 									'type'      	=> 'textarea',
 									'name'      	=> 'gourmand-gmap-marker-description',
 									'value'       	=> gourmand_esc::textarea( $description ),
 									'default'       => __( 'Google map marker with short description.', 'gourmand-light' ),
 									'theme_mod' 	=> false,
									'style'			=> array(
										'min-height' => '164px'
									),
 								)
 							)
 						)
 					)
 				)
 			));

			//echo '</div>';

			//echo gourmand_html::$column -> wrapper( 'after' );

			echo gourmand_html::$column -> wrapper( 'after' );

 			echo '</div>';
		}
	}



	/**
	 *	Chef Menu Manager
	 */

	function gourmand_light_meta_save_dishes_manager( $post_id )
 	{
 		if( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
 			return;

		$data = array();

 		if( isset( $_POST ) && !empty( $_POST ) ){
			if( isset( $_POST[ 'gourmand-dishes' ] ) && !empty( $_POST[ 'gourmand-dishes' ] ) && is_array( $_POST[ 'gourmand-dishes' ] ) ){
				foreach( $_POST[ 'gourmand-dishes' ] as $i => $args ){

					$data[ $i ] = array();

					if( isset( $args[ 'title' ] ) )
						$data[ $i ][ 'title' ] = sanitize_text_field( $args[ 'title' ] );

					if( isset( $args[ 'dishes' ] ) ){
						$data[ $i ][ 'dishes' ] = array();

						foreach( $args[ 'dishes' ] as $j => $dish ){
							$data[ $i ][ 'dishes' ][ $j ] = array();

							if( isset( $dish[ 'image' ] ) )
								$data[ $i ][ 'dishes' ][ $j ][ 'image' ] 	= esc_url( $dish[ 'image' ] );

							if( isset( $dish[ 'image-id' ] ) )
								$data[ $i ][ 'dishes' ][ $j ][ 'image-id' ] = absint( $dish[ 'image-id' ] );

							if( isset( $dish[ 'title' ] ) )
								$data[ $i ][ 'dishes' ][ $j ][ 'title' ] 	= gourmand_esc::text( $dish[ 'title' ] );

							if( isset( $dish[ 'price' ] ) )
								$data[ $i ][ 'dishes' ][ $j ][ 'price' ] 	= (float)$dish[ 'price' ];

							if( isset( $dish[ 'desc' ] ) )
								$data[ $i ][ 'dishes' ][ $j ][ 'desc' ] 	= gourmand_esc::textarea( $dish[ 'desc' ] );
						}
					}
				}

				gourmand_meta::set( $post_id, 'gourmand-dishes', json_encode( $data ) );
			}

			else{
				gourmand_meta::delete( $post_id, 'gourmand-dishes' );
			}
 		}
 	}

	function gourmand_light_meta_dishes_manager( $post )
	{
		$dishes = json_decode( gourmand_meta::val( $post -> ID, 'gourmand-dishes' ), true );

		if( !is_array( $dishes ) || empty( $dishes ) )
			$dishes = array();

		new gourmand_light_dishes( $dishes );
	}
?>
