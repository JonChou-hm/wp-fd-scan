<?php

	if( !class_exists( 'gourmand_light_header' ) ){
		class gourmand_light_header
		{
			public static function singular_media_args( $post, $args = array() )
			{
				$thumbnail          = get_post( get_post_thumbnail_id( $post ) );
				$has_post_thumbnail = has_post_thumbnail( $post ) && isset( $thumbnail -> ID ) && wp_attachment_is( 'image', $thumbnail );

				// check attached video
				// check YouTube URL

				/**
				 *	get Image ARGS
				 *
				 *	can be hooked to add video url or video attachment id
				 */

				return wp_parse_args( $args, apply_filters( 'gourmand_singular_media', array(
					'image-id'	=> $has_post_thumbnail ? $thumbnail -> ID : null,
					'image-src'	=> null,
					'video-id'	=> null,
					'video-url'	=> null,
					'alt'		=> get_the_title( $post )
				)));
			}

			public static function media_args( $args = array() )
			{
				/**
				 *	get Image ARGS
				 */

				$image_src 	= gourmand_mod::get( 'header-image' );
				$image_id 	= gourmand_mod::get( 'header-image-id' );

				/**
				 *	get Video ARGS
				 */

				$video_url 	= gourmand_mod::get( 'header-video-url' );
				$video_id 	= gourmand_mod::get( 'header-video-id' );

				return wp_parse_args( $args, array(
					'image-id' 	=> $image_id,
					'image-src' => $image_src,
					'video-id' 	=> $video_id,
					'video-url' => $video_url,
					'alt'		=> null,
					'class'		=> null
				));
			}

			public static function media_markup( $args = array() )
			{
				$args = wp_parse_args( $args, self::media_args() );

				$markup = self::image_markup( $args );

				if( !empty( $markup ) ){
					echo $markup;

					self::video_markup( $args );
				}
			}

			private static function image_markup( $args )
			{
				$rett = null;

				if( self::has_video( $args ) )
					$rett = '<div id="wp-custom-header" class="wp-custom-header"></div>';

				if( esc_url( $args[ 'image-src' ] ) ) {
					$rett  = '<div id="wp-custom-header" class="wp-custom-header">';
					$rett .= '<img src="' . esc_url( $args[ 'image-src' ] ) . '" alt="' . esc_attr( $args[ 'alt' ] ) . '" class="' . esc_attr( $args[ 'class' ] ) . '"/>';
					$rett .= '</div>';
				}

				if( absint( $args[ 'image-id' ] ) ){
					$rett  = '<div id="wp-custom-header" class="wp-custom-header">';
					$rett .= gourmand_image::header( $args[ 'image-id' ], array(
						'alt' 	=> esc_attr( $args[ 'alt' ] ),
						'class' => esc_attr( $args[ 'class' ] )
					));
					$rett .= '</div>';
				}

				return $rett;
			}

			private static function video_markup( $args )
			{
				if( self::has_video( $args ) || is_customize_preview() ){
					$url = self::get_video_url( $args );

					wp_enqueue_script( 'wp-custom-header' );
					wp_localize_script( 'wp-custom-header', '_wpCustomHeaderSettings', self::get_video_settings( $url ) );
				}
			}

			public static function has_image( $args )
			{
				$id 	= isset( $args[ 'image-id' ] ) ? absint( $args[ 'image-id' ] ) : null;
				$src 	= isset( $args[ 'image-src' ] ) ? esc_url( $args[ 'image-src' ] ) : null;

				$thumbnail          = get_post( $id );
				$has_post_thumbnail = isset( $thumbnail -> ID ) && wp_attachment_is( 'image', $thumbnail );

				return $has_post_thumbnail || !empty( $src );
			}

			public static function has_video( $args )
			{
				$rett 	= false;
				$url 	= self::get_video_url( $args );

				if( !empty( $url ) )
					$rett = true;

				return $rett;
			}

			private static function get_video_url( $args )
			{
				$args = wp_parse_args( $args, array(
					'video-id' 	=> null,
					'video-url'	=> null
				));

				$id 	= $args[ 'video-id' ];
				$url 	= $args[ 'video-url' ];

				if ( !empty( $id ) )
					$url = wp_get_attachment_url( $id );

				if( empty( $url ) )
					return null;

				return esc_url_raw( set_url_scheme( $url ) );
			}

			public static function get_video_settings( $video_url )
			{
				$header     = get_custom_header();
				$video_type = wp_check_filetype( $video_url, wp_get_mime_types() );

				$settings = array(
					'mimeType'  => '',
					'posterUrl' => get_header_image(),
					'videoUrl'  => $video_url,
					'width'     => absint( $header -> width ),
					'height'    => absint( $header -> height ),
					'minWidth'  => 900,
					'minHeight' => 500,
					'l10n'      => array(
						'pause'      => __( 'Pause', 'gourmand-light' ),
						'play'       => __( 'Play', 'gourmand-light' ),
						'pauseSpeak' => __( 'Video is paused.', 'gourmand-light' ),
						'playSpeak'  => __( 'Video is playing.', 'gourmand-light' ),
					),
				);

				if ( preg_match( '#^https?://(?:www\.)?(?:youtube\.com/watch|youtu\.be/)#', $video_url ) ) {
					$settings['mimeType'] = 'video/x-youtube';
				} elseif ( ! empty( $video_type['type'] ) ) {
					$settings['mimeType'] = $video_type['type'];
				}

				return $settings;
			}

			public static function singular_has_header( $post )
			{
				$rett		= false;
				$post_type 	= $post -> post_type;

				if( gourmand_mod::get( "header-{$post_type}" ) ){
					$rett			= true;
					$post_args 		= self::singular_media_args( $post );
					$has_post_media = self::has_image( $post_args ) || self::has_video( $post_args );

					if( gourmand_mod::get( "header-{$post_type}-media" ) && gourmand_mod::get( "header-{$post_type}-no-media" ) ){
						$rett = $has_post_media;
					}
				}

				$type = esc_attr( gourmand_meta::val( $post -> ID, 'gourmand-header-type' ) );

				if( !empty( $type ) && $type == 'gmap' )
					$rett = true;

				return (bool)apply_filters( 'gourmand_light_singular_has_header', $rett, $post );
			}

			public static function has_header()
			{
				$rett = false;

				if( is_page() && is_front_page() ){
					//	Break if Header is disabled
					$rett = gourmand_mod::get( 'header-front-page' );
				}

				// for WordPress template - index.php OR front-page.php
				else if( is_home() ){
					//	Break if Header is disabled
					$rett = gourmand_mod::get( 'header-blog' );
				}

				// for WordPress templates - single.php OR page.php
				else if( is_singular() ){
					global $post;

					$post_type = $post -> post_type;

					//	Break if Header is disabled
					$rett = gourmand_light_header::singular_has_header( $post );
				}

				// for WordPress template - category.php
				else if( is_category() ){
					//	Break if Header is disabled
					$rett = gourmand_mod::get( 'header-category' );
				}

				// for WordPress template - tag.php
				else if( is_tag() ){
					//	Break if Header is disabled
					$rett = gourmand_mod::get( 'header-tag' );
				}

				// for WordPress template - search.php
				else if( is_search() ){
					//	Break if Header is disabled
					$rett = gourmand_mod::get( 'header-search' );
				}

				// for WordPress template - author.php
				else if( is_author() ){
					//	Break if Header is disabled
					$rett = gourmand_mod::get( 'header-author' );
				}

				// for WordPress template - 404.php
				else if( is_404() ){
					//	Break if Header is disabled
					$rett = gourmand_mod::get( 'header-404' );
				}

				// for WordPress template - archive.php
				else{
					//	Break if Header is disabled
					$rett = gourmand_mod::get( 'header-archive' );
				}

				return (bool)$rett;
			}

			public static function is_nav_over_banner()
			{
				$nav_over_banner = gourmand_mod::get( 'header-nav-over-banner' );

				if( is_home() || is_front_page() ){

					// Front Page Template
					if( is_page() && is_front_page() ){
						$nav_over_banner &= gourmand_mod::get( 'header-front-page' );
					}

					// Blog Template
					else{
						$nav_over_banner &= gourmand_mod::get( 'header-blog' );
					}
			 	}

				// for WordPress template - single OR page.php
				else if( is_singular() ){
					global $post;

					$nav_over_banner &= self::singular_has_header( $post );

					$type = esc_attr( gourmand_meta::val( $post -> ID, 'gourmand-header-type' ) );

					if( !empty( $type ) ){
						if( $type == 'gmap' )
							$nav_over_banner = false;
					}
				}

			 	// for WordPress template - category.php
			 	else if( is_category() ){
					$nav_over_banner &= gourmand_mod::get( 'header-category' );
			 	}

			 	// for WordPress template - tag.php
			 	else if( is_tag() ){
			 		$nav_over_banner &= gourmand_mod::get( 'header-tag' );
			 	}

			 	// for WordPress template - search.php
			 	else if( is_search() ){
			 		$nav_over_banner &= gourmand_mod::get( 'header-search' );
			 	}

				// for WordPress template - author.php
			 	else if( is_author() ){
			 		$nav_over_banner &= gourmand_mod::get( 'header-author' );
			 	}

				// for WordPress template - 404.php
			 	else if( is_404() ){
			 		$nav_over_banner &= gourmand_mod::get( 'header-404' );
			 	}

				// for WordPress template - archive.php
			 	else{
			 		$nav_over_banner &= gourmand_mod::get( 'header-archive' );
			 	}

				return (bool)$nav_over_banner;
			}

			public static function nav_classes( $classes )
			{
				if( self::is_nav_over_banner() )
					$classes .= " nav-over-banner";

				return trim( esc_attr( $classes ) );
			}
		}
	}
?>
