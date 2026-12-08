<?php
	/**
	 *	Front Page Services Section
	 *
	 *  @created    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !gourmand_mod::get( 'front-page-content-services' ) )
		return;
?>
	<section id="gourmand-services-section" class="gourmand-section services">

		<?php gourmand_light_section::background( 'services' ); ?>

		<div class="section-inner">

			<?php gourmand_light_section::header( 'services' ); ?>

			<?php $cols = absint( gourmand_mod::get( 'front-page-content-services-nr-cols' ) ); ?>

			<div class="section-content cols-<?php echo absint( $cols ); ?>">

				<div class="content-inner">

					<?php
						$blank 	= '';
						$target = gourmand_mod::get( 'front-page-content-services-target' );

						if( $target )
							$blank = 'target="_blank"';

						for( $i = 1; $i < 11; $i++ ){
							if( !gourmand_mod::get( "front-page-content-services-{$i}" ) )
								continue;
					?>
							<div class="service item-col">

								<?php $url = gourmand_mod::get( "front-page-content-services-{$i}-url" ); ?>

								<?php
									$src 		= gourmand_mod::get( "front-page-content-services-{$i}-image" );
									$id 		= gourmand_mod::get( "front-page-content-services-{$i}-image-id" );

									if( $id ){
										$thumb      = get_post( $id );
									    $is_attach	= isset( $thumb -> ID ) && wp_attachment_is( 'image', $thumb );

										if( $is_attach ){
											$params	= gourmand_image::attachment( $thumb -> ID, 'gourmand-225' );
											$src 	= esc_url( $params[ 'src' ] );
										}
									}
								?>

								<?php if( !empty( $src ) ) : ?>

									<?php if( !empty( $url ) ) : ?>
										<a href="<?php echo esc_url( $url ); ?>" class="service-thumbnail-link" title="<?php echo esc_attr( gourmand_mod::get( "front-page-content-services-{$i}-title" ) ); ?>" <?php echo $blank; ?>>
											<img src="<?php echo esc_url( $src ); ?>" class="service-thumbnail" alt="<?php echo esc_attr( gourmand_mod::get( "front-page-content-services-{$i}-title" ) ); ?>"/>
										</a>
									<?php else : ?>
										<img src="<?php echo esc_url( $src ); ?>" class="service-thumbnail" alt="<?php echo esc_attr( gourmand_mod::get( "front-page-content-services-{$i}-title" ) ); ?>"/>
									<?php endif; ?>

								<?php endif; ?>

								<?php $title = gourmand_mod::get( "front-page-content-services-{$i}-title" ); ?>

								<?php if( !empty( $title ) ) :  ?>
									<strong id="front-page-content-services-<?php echo absint( $i ); ?>-title" class="title">
										<?php if( !empty( $url ) ) : ?>
											<a href="<?php echo esc_url( $url ); ?>" title="<?php echo esc_attr( $title ); ?>" <?php echo $blank; ?>>
												<?php echo esc_html( $title ); ?>
											</a>
										<?php else : ?>
											<?php echo esc_html( $title ); ?>
										<?php endif; ?>
									</strong>
								<?php endif; ?>

								<div id="front-page-content-services-<?php echo absint( $i ); ?>-desc" class="desc">
									<?php echo gourmand_mod::get( "front-page-content-services-{$i}-desc" ); ?>
								</div>

							</div>
					<?php
						}
					?>

				</div>
			</div>

		</div>
	</section>
