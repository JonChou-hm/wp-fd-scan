<?php
	/**
	 *	Front Page About Section
	 *
	 *  @created    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !gourmand_mod::get( 'front-page-content-about' ) )
		return;
?>
	<section id="gourmand-about-section" class="gourmand-section about">

		<?php gourmand_light_section::background( 'about' ); ?>

		<div class="section-inner">

			<?php gourmand_light_section::header( 'about' ); ?>

			<?php
				$cols = 0;

				if( gourmand_mod::get( 'front-page-content-about-col-1' ) )
					$cols++;

				if( gourmand_mod::get( 'front-page-content-about-col-2' ) )
					$cols++;

				if( gourmand_mod::get( 'front-page-content-about-col-3' ) )
					$cols++;
			?>

			<div class="section-content cols-<?php echo absint( $cols ); ?>"><!-- can be: cols-1, cols-2, cols-3 -->
				<div class="content-inner">

					<?php if( gourmand_mod::get( 'front-page-content-about-col-1' ) ) : ?>

						<div class="about item-col">

							<?php if( gourmand_mod::get( 'front-page-content-about-col-1-small-title' ) ) : ?>
								<small id="front-page-content-about-col-1-small-title" class="small-title"><?php echo esc_html( gourmand_mod::get( 'front-page-content-about-col-1-small-title-text' ) ); ?></small>
							<?php endif; ?>

							<?php if( gourmand_mod::get( 'front-page-content-about-col-1-strong-title' ) ) : ?>
								<h3 id="front-page-content-about-col-1-strong-title" class="strong-title"><?php echo esc_html( gourmand_mod::get( 'front-page-content-about-col-1-strong-title-text' ) ); ?></h3>
							<?php endif; ?>

							<?php if( gourmand_mod::get( 'front-page-content-about-col-1-desc' ) ) : ?>
								<div id="front-page-content-about-col-1-desc" class="desc">
									<?php echo gourmand_mod::get( 'front-page-content-about-col-1-desc-text' ); ?>
								</div>
							<?php endif; ?>

							<?php if( gourmand_mod::get( 'front-page-content-about-col-1-btn' ) ) : ?>
								<?php $target = gourmand_mod::get( 'front-page-content-about-col-1-btn-target' ); ?>
								<a id="front-page-content-about-col-1-btn" href="<?php echo esc_url( gourmand_mod::get( 'front-page-content-about-col-1-btn-url' ) ); ?>" class="button <?php echo esc_attr( gourmand_mod::get( 'front-page-content-about-col-1-btn-size' ) ); ?> empty-btn" <?php echo $target ? 'target="_blank"' : ''; ?>><?php echo esc_html( gourmand_mod::get( 'front-page-content-about-col-1-btn-label' ) ); ?></a>
							<?php endif; ?>
						</div>

					<?php endif; ?>

					<?php if( gourmand_mod::get( 'front-page-content-about-col-2' ) ) : ?>
						<?php
							//gourmand-540
							$src 		= gourmand_mod::get( "front-page-content-about-col-2-image" );
							$id 		= gourmand_mod::get( "front-page-content-about-col-2-image-id" );

							if( $id ){
								$thumb      = get_post( $id );
								$is_attach	= isset( $thumb -> ID ) && wp_attachment_is( 'image', $thumb );

								if( $is_attach ){
									$params	= gourmand_image::attachment( $thumb -> ID, 'gourmand-540' );
									$src 	= esc_url( $params[ 'src' ] );
								}
							}
						?>
						<div class="about item-col">
							<?php if( !empty( $src ) ) : ?>
								<img src="<?php echo esc_url( $src ); ?>" title="<?php echo esc_attr( gourmand_mod::get( 'front-page-content-about-col-2-title-text' ) ); ?>"/>
							<?php endif; ?>

							<?php if( gourmand_mod::get( 'front-page-content-about-col-2-title' ) ) : ?>

								<?php $url = gourmand_mod::get( 'front-page-content-about-col-2-title-url' ); ?>

								<?php if( !empty( $url ) ) : ?>
									<strong id="front-page-content-about-col-2-title" class="title">
										<a href="<?php echo esc_url( $url ); ?>">
											<?php echo esc_html( gourmand_mod::get( 'front-page-content-about-col-2-title-text' ) ); ?>
										</a>
									</strong>
								<?php else : ?>
									<strong id="front-page-content-about-col-2-title" class="title"><?php echo esc_html( gourmand_mod::get( 'front-page-content-about-col-2-title-text' ) ); ?></strong>
								<?php endif; ?>

							<?php endif; ?>

							<?php if( gourmand_mod::get( 'front-page-content-about-col-2-desc' ) ) : ?>
								<div id="front-page-content-about-col-2-desc" class="desc">
									<?php echo gourmand_mod::get( 'front-page-content-about-col-2-desc-text' ); ?>
								</div>
							<?php endif; ?>
						</div>

					<?php endif; ?>

					<?php if( gourmand_mod::get( 'front-page-content-about-col-3' ) ) : ?>

						<?php
							//gourmand-540
							$src 		= gourmand_mod::get( "front-page-content-about-col-3-image" );
							$id 		= gourmand_mod::get( "front-page-content-about-col-3-image-id" );

							if( $id ){
								$thumb      = get_post( $id );
								$is_attach	= isset( $thumb -> ID ) && wp_attachment_is( 'image', $thumb );

								if( $is_attach ){
									$params	= gourmand_image::attachment( $thumb -> ID, 'gourmand-540' );
									$src 	= esc_url( $params[ 'src' ] );
								}
							}
						?>

						<div class="about item-col">
							<?php if( !empty( $src ) ) : ?>
								<img src="<?php echo esc_url( $src ); ?>" title="<?php echo esc_attr( gourmand_mod::get( 'front-page-content-about-col-3-title-text' ) ); ?>"/>
							<?php endif; ?>

							<?php if( gourmand_mod::get( 'front-page-content-about-col-3-title' ) ) : ?>

								<?php $url = gourmand_mod::get( 'front-page-content-about-col-3-title-url' ); ?>

								<?php if( !empty( $url ) ) : ?>
									<strong id="front-page-content-about-col-3-title" class="title">
										<a href="<?php echo esc_url( $url ); ?>">
											<?php echo esc_html( gourmand_mod::get( 'front-page-content-about-col-3-title-text' ) ); ?>
										</a>
									</strong>
								<?php else : ?>
									<strong id="front-page-content-about-col-3-title" class="title"><?php echo esc_html( gourmand_mod::get( 'front-page-content-about-col-3-title-text' ) ); ?></strong>
								<?php endif; ?>

							<?php endif; ?>

							<?php if( gourmand_mod::get( 'front-page-content-about-col-3-desc' ) ) : ?>
								<div id="front-page-content-about-col-3-desc" class="desc">
									<?php echo gourmand_mod::get( 'front-page-content-about-col-3-desc-text' ); ?>
								</div>
							<?php endif; ?>
						</div>

					<?php endif; ?>

				</div>
			</div>

		</div>
	</section>
