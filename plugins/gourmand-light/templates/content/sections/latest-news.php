<?php
	/**
	 *	Front Page Blog / Latest News Section
	 *
	 *  @created    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */


	if( !gourmand_mod::get( 'front-page-content-latest-news' ) )
		return;

	global $post;
?>
	<section id="gourmand-menu-section" class="gourmand-section latest-news">

		<?php gourmand_light_section::background( 'latest-news' ); ?>

		<div class="section-inner">

			<?php gourmand_light_section::header( 'latest-news' ); ?>

			<!--<div class="section-header">
				<h2 class="cursive section-title"><span class="inner">Gourmand <span class="accent-color">News</span></span></h2>
				<big class="accent-color section-subtitle">Latest from Our Blog</big>
			</div>-->

			<?php
				$nr 		= absint( gourmand_mod::get( 'front-page-content-latest-news-nr-articles' ) );
				$cols		= absint( gourmand_mod::get( 'front-page-content-latest-news-nr-cols' ) );
				$masonry	= (bool) gourmand_mod::get( 'front-page-content-latest-news-masonry' );
				$classes    = '';

				if( $masonry )
					$classes = 'masonry-content';

				if( $nr == 0 )
					$nr = $cols = 4;
			?>

			<div class="section-content">
				<div class="content-inner grid-view cols-<?php echo absint( $cols ); ?>"><!-- can be: cols-1, cols-2, cols-3, cols-4, cols-5 -->
					<div class="grid-view-inner <?php echo esc_attr( $classes ); ?>">
						<?php
							$query = new WP_Query(array(
								'post_type'			=> 'post',
								'posts_per_page' 	=> $nr,
								'post_status'		=> 'publish'
							));

							$_post 	= $post;
							$i 		= 0;

							if( count( $query -> posts ) ){
								foreach( $query -> posts as $post ){
									echo '<div class="item-col">';
									gourmand_template::partial( 'templates/article/grid' );
									echo '</div>';

									$i++;

									if( !$masonry ){
										if( $cols == 5 ){
											if( $i % 5 == 0 )
												echo '<div class="del-5-cols"></div>';

											if( $i % 4 == 0 )
												echo '<div class="del-4-cols"></div>';

											if( $i % 3 == 0 )
												echo '<div class="del-3-cols"></div>';
										}

										if( $cols == 4 ){
											if( $i % 4 == 0 )
												echo '<div class="del-4-cols"></div>';

											if( $i % 3 == 0 )
												echo '<div class="del-3-cols"></div>';
										}

										if( $cols == 3 ){
											if( $i % 3 == 0 )
												echo '<div class="del-3-cols"></div>';
										}

										if( $i % 2 == 0 )
											echo '<div class="del-2-cols"></div>';
									}

								}
							}

							$post = $_post;
						?>
					</div>
				</div>
			</div>

		</div>
	</section>
