<?php
	/**
	 *	Front Page Call to Action Section
	 *
	 *  @created    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !gourmand_mod::get( 'front-page-content-call-action' ) )
		return;
?>

	<section id="gourmand-call-action-section" class="gourmand-section call-action">

		<?php gourmand_light_section::background( 'call-action' ); ?>

		<div class="section-inner">

			<?php gourmand_light_section::header( 'call-action' ); ?>

			<div class="section-content">


				<?php
					$has_btns 	= false;

					for( $i = 1; $i <= 3; $i++ ){
						$btns[ $i ] = gourmand_mod::pack( "front-page-content-call-action-btn-{$i}", array(
							'label',
							'description',
							'url',
							'size',
							'style',
							'target',
						), true );

						$has_btns = $has_btns || $btns[ $i ][ 'display' ];
					}
				?>

				<?php if( $has_btns ) : ?>

					<div class="buttons">
						<?php
							foreach( $btns as $i => $btn ){

								if( $btn[ 'display' ] ){
									$title 	= !empty( $btn[ 'description' ] ) ? $btn[ 'description' ] : $btn[ 'label' ];
									$size   = '';
									$target = '';
									$style  = '';

									if( $btn[ 'size' ] )
										$size = esc_attr( $btn[ 'size' ] );

									if( $btn[ 'style' ] )
										$style = 'empty-btn';

									if( $btn[ 'target' ] )
										$target = 'target="_blank"';

									echo '<a id="front-page-content-call-action-btn-' . absint( $i ) . '" href="' . esc_url( $btn[ 'url' ] )  . '" class="button ' . esc_attr( $size ) . ' btn-' . absint( $i ) . ' ' . esc_attr( $style ) . '" title="' . esc_attr( $title ) . '" ' . $target . '>' . esc_html( $btn[ 'label' ] ) . '</a>';
								}
							}
						?>
					</div>

				<?php endif; ?>

				<?php
					$media		= gourmand_mod::get( 'front-page-content-call-action-media' );
					$media_id	= gourmand_mod::get( 'front-page-content-call-action-media-id' );
					$media_url	= gourmand_mod::get( 'front-page-content-call-action-media-url' );

					if( !( empty($media) && empty( $media_id ) && empty( $media_url ) ) ){
				?>

						<div class="content-inner">

							<?php
								$title 			= strip_tags( gourmand_mod::get( 'front-page-content-call-action-title-editor' ) );
								$subtitle 		= gourmand_mod::get( 'front-page-content-call-action-subtitle-text' );
								$url 			= gourmand_mod::get( 'front-page-content-call-action-media-nav-url' );
								$target 		= gourmand_mod::get( 'front-page-content-call-action-media-nav-target' );
								$blank 			= '';

								if( $target )
									$blank = 'target="_blank"';

								// Self Hosted Video
								if( absint( $media_id ) && gourmand_video::is_uploaded( $media_id ) ){
									gourmand_video::embed( $media_id );
								}

								// Responsive Image
								else if( absint( $media_id ) ) {

									$image_markup 	= gourmand_image::picture( absint( $media_id ), array(
										'gourmand-1024',
										'gourmand-860',
										'gourmand-540',
										'gourmand-296',
										'gourmand-225'
									), array(
										'alt'	=> esc_attr( $title . ' - ' . $subtitle )
									));

									if( !empty( $url ) ){
										echo '<a href="' . esc_url( $url ) . '" title="' . esc_attr( $title . ' - ' . $subtitle ) . '" ' . $blank . '>' . $image_markup . '</a>';
									}

									else{
										echo $image_markup;
									}
								}

								// YouTube or Vimeo Url
								else if( !empty( $media_url ) ){
									gourmand_video::url( $media_url );
								}

								else if( !empty( $media ) ){
									if( !empty( $url ) ){
										echo '<a href="' . esc_url( $url ) . '" title="' . esc_attr( $title . ' - ' . $subtitle ) . '" ' . $blank . '>';
										echo '<img src="' . esc_url( $media ) . '" alt="' . esc_attr( $title . ' - ' . $subtitle ) . '"/>';
										echo '</a>';
									}

									else{
										echo '<img src="' . esc_url( $media ) . '" alt="' . esc_attr( $title . ' - ' . $subtitle ) . '"/>';
									}
								}
							?>
						</div>
				<?php
					}
				?>

			</div>

		</div>
	</section>
