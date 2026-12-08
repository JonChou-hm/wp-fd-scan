<?php
	/**
	 *	Front Page Testimonials Section
	 *
	 *  @created    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !gourmand_mod::get( 'front-page-content-testimonials' ) )
		return;
?>
	<section id="gourmand-testimonials-section" class="gourmand-section testimonials">

		<?php gourmand_light_section::background( 'testimonials' ); ?>

		<div class="section-inner">

			<?php gourmand_light_section::header( 'testimonials' ); ?>

			<div class="section-content">
				<div class="content-inner">

					<?php
						for( $i = 1; $i < 6; $i++ ){

							if( !gourmand_mod::get( "front-page-content-testimonials-{$i}" ) )
								continue;

							$mods = gourmand_mod::pack( "front-page-content-testimonials-{$i}", array(
								'title',
								'rank',
								'desc',
								'author-url',
								'author-email',
								'author-image',
								'author-image-id',
								'author-name',
								'author-desc'
							));

							$author = $mods[ 'author-name' ];

							if( !empty( $mods[ 'author-desc' ] ) ){
								if( !empty( $author ) ){
									$author .= ' - ' . strip_tags( $mods[ 'author-desc' ] );
								}

								else{
									$author = strip_tags( $mods[ 'author-desc' ] );
								}
							}
					?>
							<blockquote>
								<div class="testimonial-wrapper">
									<h4 id="front-page-content-testimonials-<?php echo absint( $i ); ?>-title"><?php echo esc_html( $mods[ 'title' ] ); ?></h4>

									<span class="rank">
										<?php
											for( $j = 1; $j < absint( $mods[ 'rank' ] ) + 1; $j++ ){
												echo '<i class="gourmand-icon-star"></i>';
											}
										?>
									</span>


									<div id="front-page-content-testimonials-<?php echo absint( $i ); ?>-desc" class="testimonials-content">
										<?php echo $mods[ 'desc' ]; ?>
									</div>

								</div>

								<?php
									$src 		= esc_url( $mods[ 'author-image' ] );
									$id 		= absint( $mods[ 'author-image-id' ] );

									if( $id ){
										$thumb      = get_post( $id );
									    $is_attach	= isset( $thumb -> ID ) && wp_attachment_is( 'image', $thumb );

										if( $is_attach ){
											$params	= gourmand_image::attachment( $thumb -> ID, 'icon' );
											$src 	= esc_url( $params[ 'src' ] );
										}
									}

									$has_avatar = !empty( $mods[ 'author-email' ] ) && is_email( $mods[ 'author-email' ] ) || !empty( $src );

									$classes = '';

									if( $has_avatar )
										$classes = 'has-avatar';
								?>

								<div class="testimonial-identity <?php echo esc_attr( $classes ); ?>">

									<?php if( $has_avatar ) : ?>
										<div class="avatar">

											<?php if( !empty( $mods[ 'author-url' ] ) ) : ?>
												<a href="<?php echo esc_url( $mods[ 'author-url' ] ); ?>" target="_blank" title="<?php echo esc_attr( $author ); ?>">
													<?php if( !empty( $src ) ) : ?>
														<img src="<?php echo esc_url( $src ); ?>" alt="<?php echo esc_attr( $author ); ?>"/>
													<?php else : ?>
														<?php echo get_avatar( $mods[ 'author-email' ], 66, get_template_directory_uri() . '/assets/skins/default/img/default-avatar.png' ); ?>
													<?php endif; ?>
												</a>
											<?php else : ?>
												<?php if( !empty( $src ) ) : ?>
													<img src="<?php echo esc_url( $src ); ?>" alt="<?php echo esc_attr( $author ); ?>"/>
												<?php else : ?>
													<?php echo get_avatar( $mods[ 'author-email' ], 66, get_template_directory_uri() . '/assets/skins/default/img/default-avatar.png' ); ?>
												<?php endif; ?>
											<?php endif; ?>

										</div>
									<?php endif; ?>

									<cite id="front-page-content-testimonials-<?php echo absint( $i ); ?>-author-name">
										<?php if( !empty( $mods[ 'author-url' ] ) ) : ?>
											<a href="<?php echo esc_url( $mods[ 'author-url' ] ); ?>" target="_blank" title="<?php echo esc_attr( $author ); ?>">
												<?php echo esc_html( $mods[ 'author-name' ] ); ?>
											</a>
										<?php else : ?>
											<?php echo esc_html( $mods[ 'author-name' ] ); ?>
										<?php endif; ?>
									</cite>

									<span id="front-page-content-testimonials-<?php echo absint( $i ); ?>-author-desc">
										<?php echo esc_html( $mods[ 'author-desc' ] ); ?>
									</span>

								</div>
							</blockquote>
					<?php
						}
					?>
				</div>
			</div>

		</div>
	</section>
