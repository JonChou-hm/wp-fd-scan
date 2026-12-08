<?php

	/**
	 *  Section Class.
	 *
	 *	Multiple Settings (adding dynamically)
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */
	if( !class_exists( 'gourmand_light_section' ) ){

		class gourmand_light_section
		{
			public static function background( $section )
			{
				$mods = gourmand_mod::pack( "front-page-content-{$section}", array(
					'bkg-color',
					'bkg-image',
					'bkg-image-id',
					'gradient',
					'gradient-bkg-color',
					'mask',
					'mask-transp'
				));

				if( !empty( $mods[ 'bkg-image' ] ) ){
					$args = array(
						'image-src' => esc_url( $mods[ 'bkg-image' ] )
					);

					if( absint( $mods[ 'bkg-image-id' ] ) )
						$args[ 'image-id' ] = absint( $mods[ 'bkg-image-id' ] );

					gourmand_header::media_markup( $args );
				}
			}

			public static function mask( $section )
			{

			}

			public static function header( $section )
			{
				$title 		= gourmand_mod::get( "front-page-content-{$section}-title" );
				$subtitle 	= gourmand_mod::get( "front-page-content-{$section}-subtitle" );
				$desc 		= gourmand_mod::get( "front-page-content-{$section}-desc" );
				$icon 		= gourmand_mod::get( "front-page-content-{$section}-icon" );

				if( !( $title || $subtitle || $desc || $icon ) )
					return;

				?>
					<div class="section-header">

						<?php self::title( $section ) ?>

						<?php self::subtitle( $section ) ?>

						<?php self::description( $section ) ?>

						<?php self::icon( $section ); ?>

					</div>
				<?php
			}

			public static function title( $section )
			{
				/**
				 *	Get Section Title Pack Mods
				 */

				 $mods = gourmand_mod::pack( "front-page-content-{$section}-title", array(
 					'text'	=> false,
 					'max-width'	=> true,
 					array(
 						'color'		=> true,
 						'transp'	=> true
 					)
 				), true );

 				if( $mods['display'] ){

					$style = '';

					if( !(empty( $mods['color'] ) || empty( $mods['transp'] ) ) ){
						$rgb 	= gourmand_hex2rgb( $mods['color'] );
						$transp = floatval( absint( $mods['transp'] )/100 );
						$style 	= 'color: rgba(' . $rgb . ', ' . $transp . ' );';
					}

					if( !empty( $mods['max-width'] ) )
						$style .= ' max-width: ' . absint( $mods['max-width'] ) . 'px;';

 					?>
 						<h2 class="cursive section-title">
 							<span class="inner" style="<?php esc_attr( trim( $style ) ) ?>"><?php echo gourmand_esc::editor( $mods['text'] ); ?></span>
 						</h2>
 					<?php
 				}
			}

			public static function subtitle( $section )
			{
				/**
				 *	Get Section Subtitle Pack Mods
				 */

				$mods = gourmand_mod::pack( "front-page-content-{$section}-subtitle", array(
					'text'		=> false,
					'max-width'	=> true,
					array(
						'color'		=> true,
						'transp'	=> true
					)
				), true );

				if( $mods['display'] ){

					$style = '';

					if( !(empty( $mods['color'] ) || empty( $mods['transp'] ) ) ){
						$rgb 	= gourmand_hex2rgb( $mods['color'] );
						$transp = floatval( absint( $mods['transp'] )/100 );
						$style 	= 'color: rgba(' . $rgb . ', ' . $transp . ' );';
					}

					if( !empty( $mods['max-width'] ) )
						$style .= ' max-width: ' . absint( $mods['max-width'] ) . 'px;';

					?>
						<big class="accent-color section-subtitle" style="<?php esc_attr( trim( $style ) ) ?>"><?php echo esc_html( $mods['text'] ); ?></big>
					<?php
				}
			}

			public static function description( $section )
			{
				/**
				 *	Get Section Description Pack Mods
				 */

				 $mods = gourmand_mod::pack( "front-page-content-{$section}-desc", array(
 					'text'		=> false,
 					'max-width'	=> true,
 					array(
 						'color'		=> true,
 						'transp'	=> true
 					)
 				), true );

 				if( $mods['display'] ){

 					$style = '';

 					if( !(empty( $mods['color'] ) || empty( $mods['transp'] ) ) ){
 						$rgb 	= gourmand_hex2rgb( $mods['color'] );
 						$transp = floatval( absint( $mods['transp'] )/100 );
 						$style 	= 'color: rgba(' . $rgb . ', ' . $transp . ' );';
 					}

 					if( !empty( $mods['max-width'] ) )
 						$style .= ' max-width: ' . absint( $mods['max-width'] ) . 'px;';

 					?>
						<div class="section-description" style="<?php esc_attr( trim( $style ) ) ?>"><?php echo gourmand_esc::editor_break( $mods['text'] ); ?></div>
 					<?php
 				}
			}

			public static function icon( $section )
			{
				/**
				 *	Get Section Description Pack Mods
				 */

				 $mods = gourmand_mod::pack( "front-page-content-{$section}-icon", array(
 					'image'		=> false,
					'image-id'	=> false,
					'style'		=> true
 				), true );

 				if( $mods['display'] && ( absint( $mods[ 'image-id' ] ) || esc_url( $mods[ 'image' ] ) ) ){

 					$classes 	= $mods['style'];
					$image		= esc_url( $mods[ 'image' ] );

 					if( absint( $mods[ 'image-id' ] ) ){
						$src = array();
						$p = get_post( absint( $mods[ 'image-id' ] ) );

						if( isset( $p -> ID ) && wp_attachment_is( 'image', $p ) )
							$src = wp_get_attachment_image_src( $p -> ID, 'thumbnail' );

						if( isset( $src[ 0 ] ) && esc_url( $src[ 0 ] ) )
							$image = $src[ 0 ];
 					}

					$style = 'background-image: url(' . esc_url( $image ) . ');';
 					?>
						<div class="section-icon-image gourmand-box-shadow <?php echo esc_attr( $classes ) ?>" style="<?php echo esc_attr( $style ); ?>"></div>
 					<?php
 				}
			}

			public static function button()
			{

			}
		}
	}
?>
