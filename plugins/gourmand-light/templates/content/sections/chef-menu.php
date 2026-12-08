<?php
	/**
	 *	Front Page Menu Section
	 *
	 *  @created    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !gourmand_mod::get( 'front-page-content-chef-menu' ) )
		return;
?>

	<section id="gourmand-chef-menu-section" class="gourmand-section gourmand-dishes chef-menu">

		<?php gourmand_light_section::background( 'chef-menu' ); ?>

		<div class="section-inner">

			<?php gourmand_light_section::header( 'chef-menu' ); ?>

			<div class="section-content">

				<?php
					$food_menu_post_id 	= gourmand_mod::get( 'front-page-content-chef-menu-1-food-menu' );
					$food_menu_post 	= get_post( absint( $food_menu_post_id ) );

					if( isset( $food_menu_post -> ID ) && $food_menu_post -> post_type == 'gourmand-food-menu' ){
						$food_menu = json_decode( gourmand_meta::val( $food_menu_post -> ID, 'gourmand-dishes' ), true );

						if( is_array( $food_menu ) && !empty( $food_menu ) ){

							$count = gourmand_light_dishes::count_sections( $food_menu );

							$cols = 'cols-3';

							if( $count < 3 && $count > 0 )
								$cols = 'cols-' . absint( $count );


							echo '<div class="content-inner cols ' . esc_attr( $cols ) . '">';

							foreach( $food_menu as $section_id => $section ){
								?>
									<div class="item-col">
										<div class="header">
											<strong><?php echo isset( $section['title'] ) ? esc_html( $section['title'] ) : ''; ?></strong>
										</div>

										<!-- food menu wrapper -->
										<div class="item-menu-wrapper">

											<?php
												$dishes = isset( $section['dishes'] ) ? $section['dishes'] : array();


												if( is_array( $dishes ) && !empty( $dishes ) ) {

													echo '<ul class="item-menu">';

													foreach( $dishes as $dishe_id => $dish ){

														$title	= isset( $dish['title'] ) ? esc_html( $dish['title'] ) : '';
														$image	= isset( $dish['image'] ) ? esc_url( $dish['image'] ) : '';
														$price	= isset( $dish['price'] ) ? (float)$dish['price'] : null;
														$desc	= isset( $dish['desc'] ) ? esc_html( $dish['desc'] ) : '';

														?>
															<li class="dish">
																<?php if( !empty( $image ) ) : ?>
																	<img src="<?php echo esc_url( $image ); ?>" class="dish-thumbnail" alt="<?php echo esc_attr( $title ) ?>"/>
																<?php else : ?>
																	<img src="<?php echo get_template_directory_uri() . '/assets/skins/default/img/default-dish.png'; ?>" class="dish-thumbnail" alt="<?php echo esc_attr( $title ) ?>"/>
																<?php endif; ?>
																<div>
																	<strong><?php echo esc_html( $title ); ?></strong>
																	<span class="description"><?php echo esc_html( $desc ); ?></span>

																	<?php if( !empty( $price )  ) : ?>
																		<span class="others <?php echo esc_attr( $classes ); ?>">
																			<?php if( gourmand_mod::get( 'currency-before' ) ) : ?>
																				<span class="price"><?php echo gourmand_mod::get( 'dish-currency' ); ?> <?php echo (float)$price; ?></span>
																			<?php else : ?>
																				<span class="price"><?php echo (float)$price; ?> <?php echo gourmand_mod::get( 'dish-currency' ); ?></span>
																			<?php endif; ?>
																		</span>
																	<?php endif; ?>
																</div>
															</li>

														<?php
													}

													echo '</ul>';
												}
											?>
										</div>
									</div>
								<?php
							}

							echo '</div>';
						}
					}
				?>

			</div>

		</div>
	</section>
