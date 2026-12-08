<?php
	/**
	 *	Front Page Features Section
	 *
	 *  @created    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */


	if( !gourmand_mod::get( 'front-page-content-features' ) )
		return;
?>
	<section id="gourmand-features-section" class="gourmand-section features">

		<?php gourmand_light_section::background( 'features' ); ?>

		<div class="section-inner">

			<?php gourmand_light_section::header( 'features' ); ?>

			<?php $cols = absint( gourmand_mod::get( 'front-page-content-features-nr-cols' ) ); ?>

			<div class="section-content cols-<?php echo absint( $cols ); ?>"><!-- can be: cols-3, cols-4, cols-5 -->
				<div class="content-inner">

					<?php
						for( $i = 1; $i < 11; $i ++ ){

							$feature = gourmand_mod::pack( "front-page-content-features-{$i}", array(
								'icon',
								'title',
								'desc'
							), true );

							if( !$feature['display'] )
								continue;

							?>
								<div class="feature item-col">
									<i class="<?php echo esc_attr( $feature['icon'] ); ?> accent-color"></i>
									<strong id="front-page-content-features-<?php echo absint( $i ); ?>-title"><?php echo esc_html( $feature['title'] ); ?></strong>
									<p id="front-page-content-features-<?php echo absint( $i ); ?>-desc"><?php echo gourmand_esc::editor( $feature['desc'] ); ?></p>
								</div>
							<?php
						}
					?>

				</div>
			</div>

		</div>
	</section>
