<?php

	/**
	 *	Custom Style for Header Banner on Single Posts and Pages
	 */

	function gourmand_light_sections_style()
	{
		// General Sections Settings
		// Sections Appearance
		// Sections Space ?>
		<style type="text/css" id="gourmand-front-page-content-space">
			<?php if( gourmand_mod::is_set( 'front-page-content-space' ) ) :
				$space = gourmand_mod::get( 'front-page-content-space' ); ?>

				.section-inner{
					padding: <?php echo absint( $space ); ?>px 0px;
				}
				<?php if( absint( $space * 1680 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1680px ){
						.section-inner{
							padding: <?php echo absint( $space * 1680 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1680px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1440 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1440px ){
						.section-inner{
							padding: <?php echo absint( $space * 1440 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1440px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1380 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1380px ){
						.section-inner{
							padding: <?php echo absint( $space * 1380 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1380px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1280 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1280px ){
						.section-inner{
							padding: <?php echo absint( $space * 1280 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1280px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1199 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1199px ){
						.section-inner{
							padding: <?php echo absint( $space * 1199 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1199px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1024 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1024px ){
						.section-inner{
							padding: <?php echo absint( $space * 1024 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1024px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 991 / 1920 ) > 30 ) : ?>
					@media ( max-width: 991px ){
						.section-inner{
							padding: <?php echo absint( $space * 991 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 991px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 768 / 1920 ) > 30 ) : ?>
					@media ( max-width: 768px ){
						.section-inner{
							padding: <?php echo absint( $space * 768 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 768px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 720 / 1920 ) > 30 ) : ?>
					@media ( max-width: 720px ){
						.section-inner{
							padding: <?php echo absint( $space * 720 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 720px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 640 / 1920 ) > 30 ) : ?>
					@media ( max-width: 640px ){
						.section-inner{
							padding: <?php echo absint( $space * 640 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 640px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 540 / 1920 ) > 30 ) : ?>
					@media ( max-width: 540px ){
						.section-inner{
							padding: <?php echo absint( $space * 540 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 540px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 480 / 1920 ) > 30 ) : ?>
					@media ( max-width: 480px ){
						.section-inner{
							padding: <?php echo absint( $space * 480 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 480px ){
						.section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>


				body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
					padding-bottom: <?php echo absint( $space + 80 ); ?>px;
				}
				<?php if( absint( $space * 1680 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1680px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1680 / 1920 + 80 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1680px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 110px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1440 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1440px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1440 / 1920 + 80 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1440px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 110px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1380 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1380px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1380 / 1920 + 80 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1380px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 110px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1280 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1280px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1280 / 1920 + 80 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1280px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 110px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1199 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1199px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1199 / 1920 + 65 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1199px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 95px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1024 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1024px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1024 / 1920 + 65 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1024px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 95px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 991 / 1920 ) > 30 ) : ?>
					@media ( max-width: 991px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 991 / 1920 + 58 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 991px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 88px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 768 / 1920 ) > 30 ) : ?>
					@media ( max-width: 768px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 768 / 1920 + 42 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 768px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 72px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 720 / 1920 ) > 30 ) : ?>
					@media ( max-width: 720px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 720 / 1920 + 42 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 720px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 72px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 640 / 1920 ) > 30 ) : ?>
					@media ( max-width: 640px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 640 / 1920 + 42 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 640px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 72px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 540 / 1920 ) > 30 ) : ?>
					@media ( max-width: 540px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 540 / 1920 + 28 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 540px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 58px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 480 / 1920 ) > 30 ) : ?>
					@media ( max-width: 480px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 480 / 1920 + 28 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 480px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 58px;
						}
					}
				<?php endif; ?>

				body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
					padding-bottom: <?php echo absint( $space + 32 ); ?>px;
				}
				<?php if( absint( $space * 1680 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1680px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1680 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1680px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1440 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1440px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1440 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1440px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1380 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1380px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1380 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1380px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1280 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1280px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1280 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1280px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1199 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1199px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1199 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1199px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1024 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1024px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1024 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1024px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 991 / 1920 ) > 30 ) : ?>
					@media ( max-width: 991px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 991 / 1920 + 30 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 991px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 60px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 768 / 1920 ) > 30 ) : ?>
					@media ( max-width: 768px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 768 / 1920 + 25 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 768px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 55px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 720 / 1920 ) > 30 ) : ?>
					@media ( max-width: 720px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 720 / 1920 + 25 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 720px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 55px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 640 / 1920 ) > 30 ) : ?>
					@media ( max-width: 640px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 640 / 1920 + 25 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 640px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 55px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 540 / 1920 ) > 30 ) : ?>
					@media ( max-width: 540px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 540 / 1920 + 25 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 540px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 55px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 480 / 1920 ) > 30 ) : ?>
					@media ( max-width: 480px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 480 / 1920 + 20 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 480px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section:last-child .section-inner{
							padding-bottom: 50px;
						}
					}
				<?php endif;
			endif; ?>
		</style>

		<?php // Sections Background Color ?>
		<style type="text/css" id="gourmand-front-page-content-bkg-color">
			<?php if( gourmand_mod::is_set( 'front-page-content-bkg-color' ) ) : ?>
				.gourmand-section{
					background: <?php echo gourmand_mod::get( 'front-page-content-bkg-color' ) ?>;
				}
			<?php endif; ?>
		</style>

		<?php // Sections Gradient Background Color ?>
		<?php if( gourmand_mod::get( 'front-page-content-gradient' ) ) : ?>
			<style type="text/css" id="gardener-front-page-content-gradient">
				<?php if( gourmand_mod::is_set( 'front-page-content-bkg-color' ) || gourmand_mod::is_set( 'front-page-content-gradient-bkg-color' ) ) : ?>
					<?php
						$color1 = gourmand_mod::get( 'front-page-content-bkg-color' );
						$color2 = gourmand_mod::get( 'front-page-content-gradient-bkg-color' );
					?>
					.gourmand-section{
						background: -webkit-linear-gradient( <?php echo gourmand_esc::color( $color1 ); ?>, <?php echo gourmand_esc::color( $color2 ); ?> 100% );
						background: -moz-linear-gradient( <?php echo gourmand_esc::color( $color1 ); ?>, <?php echo gourmand_esc::color( $color2 ); ?> 100% );
						background: -ms-linear-gradient( <?php echo gourmand_esc::color( $color1 ); ?>, <?php echo gourmand_esc::color( $color2 ); ?> 100% );
						background: -o-linear-gradient( <?php echo gourmand_esc::color( $color1 ); ?>, <?php echo gourmand_esc::color( $color2 ); ?> 100% );
						background: linear-gradient( <?php echo gourmand_esc::color( $color1 ); ?>, <?php echo gourmand_esc::color( $color2 ); ?> 100% );
					}
				<?php endif; ?>
			</style>
		<?php endif; ?>

		<?php // Sections Titles Decorations ?>
		<?php // Sections Titles Decorations Color ?>
		<style type="text/css" id="gourmand-front-page-content-decors"><?php
		if( gourmand_mod::is_set( 'front-page-content-decors-color' ) || gourmand_mod::is_set( 'front-page-content-decors-transp' ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'front-page-content-decors-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'front-page-content-decors-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			.section-title span.inner:before,
			.section-title span.inner:after{
				border-color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif; ?>
		</style>

		<?php // Sections Titles ?>
		<?php // Sections Titles Color ?>
		<style type="text/css" id="gourmand-front-page-content-titles">
			<?php if( gourmand_mod::is_set( 'front-page-content-titles-color' ) || gourmand_mod::is_set( 'front-page-content-titles-transp' ) ) : ?>
				<?php
					$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'front-page-content-titles-color' ) );
					$transp = number_format( floatval( gourmand_mod::get( 'front-page-content-titles-transp' ) / 100 ), 2 );
					$rgba	= "rgba( {$rgb}, {$transp} )";
				?>
				.section-title{
					color: <?php echo esc_attr( $rgba ); ?>;
				}
			<?php endif; ?>
		</style>

		<?php // Sections Subtitles ?>
		<?php // Sections Subtitles Color ?>
		<style type="text/css" id="gourmand-front-page-content-subtitles">
			<?php if( gourmand_mod::is_set( 'front-page-content-subtitles-color' ) || gourmand_mod::is_set( 'front-page-content-subtitles-transp' ) ) : ?>
				<?php
					$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'front-page-content-subtitles-color' ) );
					$transp = number_format( floatval( gourmand_mod::get( 'front-page-content-subtitles-transp' ) / 100 ), 2 );
					$rgba	= "rgba( {$rgb}, {$transp} )";
				?>
				.accent-color.section-subtitle{
					color: <?php echo esc_attr( $rgba ); ?>;
				}
			<?php endif; ?>
		</style>

		<?php // Sections Descriptions ?>
		<?php // Sections Descriptions Color ?>
		<style type="text/css" id="gourmand-front-page-content-descs">
			<?php if( gourmand_mod::is_set( 'front-page-content-descs-color' ) || gourmand_mod::is_set( 'front-page-content-descs-transp' ) ) : ?>
				<?php
					$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'front-page-content-descs-color' ) );
					$transp = number_format( floatval( gourmand_mod::get( 'front-page-content-descs-transp' ) / 100 ), 2 );
					$rgba	= "rgba( {$rgb}, {$transp} )";
				?>
				.section-description{
					color: <?php echo esc_attr( $rgba ); ?>;
				}
			<?php endif; ?>
		</style><?php


		// Sections
		// Features Section
		gourmand_light_section_style( 'features' );

		// About Section
		gourmand_light_section_style( 'about' );

		gourmand_light_text_style( 'front-page-content-about-col-1-small-title', array( 'max-width' => true ) );
		gourmand_light_text_style( 'front-page-content-about-col-1-strong-title', array( 'max-width' => true ) );
		gourmand_light_text_style( 'front-page-content-about-col-1-desc' );
		gourmand_light_button_style( 'front-page-content-about-col-1-btn', array(
			'color'			=> false,
			'h-color'		=> false,
			'bkg-color'		=> false,
			'bkg-h-color'	=> false
		));

		gourmand_light_text_style( 'front-page-content-about-col-2-title', array(
			'h-color'		=> true,
			'h-transp'		=> true,
		));
		gourmand_light_text_style( 'front-page-content-about-col-2-desc' );

		gourmand_light_text_style( 'front-page-content-about-col-3-title', array(
			'h-color'		=> true,
			'h-transp'		=> true,
		));
		gourmand_light_text_style( 'front-page-content-about-col-3-desc' );

		// Call Action Section
		gourmand_light_section_style( 'call-action' );

		gourmand_light_button_style( 'front-page-content-call-action-btn-1' );
		gourmand_light_button_style( 'front-page-content-call-action-btn-2' );
		gourmand_light_button_style( 'front-page-content-call-action-btn-3' );

		// Services Section
		gourmand_light_section_style( 'services' );

		// Chef Menu Section
		gourmand_light_section_style( 'chef-menu' );

		// Testimonials Section
		gourmand_light_section_style( 'testimonials' );

		// Reservation Section
		gourmand_light_section_style( 'reservation' );

		// Latest News Section
		gourmand_light_section_style( 'latest-news' );

		// Contact Section
		gourmand_light_section_style( 'contact' );
	}

	add_action( 'gourmand_custom_style', 'gourmand_light_sections_style' );

	function gourmand_light_section_style( $section )
	{
		// Sections Space ?>
		<style type="text/css" id="gourmand-front-page-content-<?php echo esc_attr( $section ); ?>-space">
			<?php if( gourmand_mod::is_set( "front-page-content-{$section}-space" ) ) :
				$space = gourmand_mod::get( "front-page-content-{$section}-space" ); ?>

				.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
					padding: <?php echo absint( $space ); ?>px 0px;
				}
				<?php if( absint( $space * 1680 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1680px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 1680 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1680px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1440 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1440px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 1440 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1440px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1380 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1380px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 1380 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1380px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1280 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1280px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 1280 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1280px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1199 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1199px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 1199 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1199px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1024 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1024px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 1024 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1024px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 991 / 1920 ) > 30 ) : ?>
					@media ( max-width: 991px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 991 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 991px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 768 / 1920 ) > 30 ) : ?>
					@media ( max-width: 768px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 768 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 768px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 720 / 1920 ) > 30 ) : ?>
					@media ( max-width: 720px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 720 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 720px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 640 / 1920 ) > 30 ) : ?>
					@media ( max-width: 640px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 640 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 640px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 540 / 1920 ) > 30 ) : ?>
					@media ( max-width: 540px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 540 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 540px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 480 / 1920 ) > 30 ) : ?>
					@media ( max-width: 480px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: <?php echo absint( $space * 480 / 1920 ); ?>px 0px;
						}
					}
				<?php else : ?>
					@media ( max-width: 480px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-inner{
							padding: 30px 0px;
						}
					}
				<?php endif; ?>


				body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
					padding-bottom: <?php echo absint( $space + 80 ); ?>px;
				}
				<?php if( absint( $space * 1680 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1680px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1680 / 1920 + 80 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1680px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 110px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1440 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1440px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1440 / 1920 + 80 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1440px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 110px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1380 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1380px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1380 / 1920 + 80 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1380px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 110px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1280 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1280px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1280 / 1920 + 80 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1280px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 110px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1199 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1199px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1199 / 1920 + 65 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1199px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 95px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1024 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1024px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1024 / 1920 + 65 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1024px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 95px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 991 / 1920 ) > 30 ) : ?>
					@media ( max-width: 991px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 991 / 1920 + 58 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 991px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 88px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 768 / 1920 ) > 30 ) : ?>
					@media ( max-width: 768px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 768 / 1920 + 42 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 768px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 72px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 720 / 1920 ) > 30 ) : ?>
					@media ( max-width: 720px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 720 / 1920 + 42 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 720px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 72px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 640 / 1920 ) > 30 ) : ?>
					@media ( max-width: 640px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 640 / 1920 + 42 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 640px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 72px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 540 / 1920 ) > 30 ) : ?>
					@media ( max-width: 540px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 540 / 1920 + 28 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 540px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 58px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 480 / 1920 ) > 30 ) : ?>
					@media ( max-width: 480px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 480 / 1920 + 28 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 480px ){
						body.footer-social-links.large-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 58px;
						}
					}
				<?php endif; ?>

				body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
					padding-bottom: <?php echo absint( $space + 32 ); ?>px;
				}
				<?php if( absint( $space * 1680 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1680px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1680 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1680px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1440 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1440px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1440 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1440px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1380 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1380px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1380 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1380px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1280 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1280px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1280 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1280px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1199 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1199px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1199 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1199px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1024 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1024px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 1024 / 1920 + 32 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1024px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 62px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 991 / 1920 ) > 30 ) : ?>
					@media ( max-width: 991px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 991 / 1920 + 30 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 991px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 60px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 768 / 1920 ) > 30 ) : ?>
					@media ( max-width: 768px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 768 / 1920 + 25 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 768px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 55px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 720 / 1920 ) > 30 ) : ?>
					@media ( max-width: 720px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 720 / 1920 + 25 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 720px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 55px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 640 / 1920 ) > 30 ) : ?>
					@media ( max-width: 640px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 640 / 1920 + 25 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 640px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 55px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 540 / 1920 ) > 30 ) : ?>
					@media ( max-width: 540px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 540 / 1920 + 25 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 540px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 55px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 480 / 1920 ) > 30 ) : ?>
					@media ( max-width: 480px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: <?php echo absint( $space * 480 / 1920 + 20 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 480px ){
						body.footer-social-links.medium-social-links #gourmand-content-wrapper.front-page.sections .gourmand-section.<?php echo esc_attr( $section ); ?>:last-child .section-inner{
							padding-bottom: 50px;
						}
					}
				<?php endif;
			endif; ?>
		</style>

		<?php // Space Between ?>
		<style type="text/css" id="gourmand-front-page-content-<?php echo esc_attr( $section ); ?>-between-space">
			<?php if( gourmand_mod::is_set( "front-page-content-{$section}-between-space" ) ) :
				$space = gourmand_mod::get( "front-page-content-{$section}-between-space" ); ?>

				.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
					margin-bottom: <?php echo absint( $space ); ?>px;
				}
				.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
					margin-top: <?php echo absint( $space ); ?>px;
				}
				<?php if( absint( $space * 1680 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1680px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 1680 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 1680 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1680px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: 30px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1440 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1440px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 1440 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 1440 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1440px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: 30px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1380 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1380px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 1380 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 1380 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1380px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: 30px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1280 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1280px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 1280 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 1280 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1280px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: 30px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1199 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1199px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 1199 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 1199 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1199px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: 30px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 1024 / 1920 ) > 30 ) : ?>
					@media ( max-width: 1024px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 1024 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 1024 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 1024px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: 30px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 991 / 1920 ) > 30 ) : ?>
					@media ( max-width: 991px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 991 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 991 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 991px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: 30px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 768 / 1920 ) > 30 ) : ?>
					@media ( max-width: 768px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 768 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 768 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 768px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: 30px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 720 / 1920 ) > 30 ) : ?>
					@media ( max-width: 720px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 720 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top:  <?php echo absint( $space * 720 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 720px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top:  30px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 640 / 1920 ) > 30 ) : ?>
					@media ( max-width: 640px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 640 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 640 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 640px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: 30px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 540 / 1920 ) > 30 ) : ?>
					@media ( max-width: 540px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 540 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 540 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 540px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 540 / 1920 ); ?>px;
						}
					}
				<?php endif; ?>

				<?php if( absint( $space * 480 / 1920 ) > 30 ) : ?>
					@media ( max-width: 480px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: <?php echo absint( $space * 480 / 1920 ); ?>px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: <?php echo absint( $space * 540 / 1920 ); ?>px;
						}
					}
				<?php else : ?>
					@media ( max-width: 480px ){
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-header{
							margin-bottom: 30px;
						}
						.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
							margin-top: 30px;
						}
					}
				<?php endif; ?>

			<?php endif; ?>
		</style>

		<?php // Sections Background Color ?>
		<style type="text/css" id="gourmand-front-page-content-<?php echo esc_attr( $section ); ?>-bkg-color">
			<?php if( gourmand_mod::is_set( "front-page-content-{$section}-bkg-color" ) ) : ?>
				.gourmand-section.<?php echo esc_attr( $section ); ?>{
					background: <?php echo gourmand_mod::get( "front-page-content-{$section}-bkg-color" ) ?>;
				}
			<?php endif; ?>
		</style>

		<?php // Sections Gradient Background Color ?>
		<?php if( gourmand_mod::get( "front-page-content-{$section}-gradient" ) ) : ?>
			<style type="text/css" id="gourmand-front-page-content-<?php echo esc_attr( $section ); ?>-gradient">
				<?php if( gourmand_mod::is_set( "front-page-content-{$section}-bkg-color" ) || gourmand_mod::is_set( "front-page-content-{$section}-gradient-bkg-color" ) ) : ?>
					<?php
						$color1 = gourmand_mod::get( "front-page-content-{$section}-bkg-color" );
						$color2 = gourmand_mod::get( "front-page-content-{$section}-gradient-bkg-color" );
					?>
					.gourmand-section.<?php echo esc_attr( $section ); ?>{
						background: <?php echo gourmand_esc::color( $color1 ); ?>;
						background: -webkit-linear-gradient( <?php echo gourmand_esc::color( $color1 ); ?>, <?php echo gourmand_esc::color( $color2 ); ?> 100% );
						background: -moz-linear-gradient( <?php echo gourmand_esc::color( $color1 ); ?>, <?php echo gourmand_esc::color( $color2 ); ?> 100% );
						background: -ms-linear-gradient( <?php echo gourmand_esc::color( $color1 ); ?>, <?php echo gourmand_esc::color( $color2 ); ?> 100% );
						background: -o-linear-gradient( <?php echo gourmand_esc::color( $color1 ); ?>, <?php echo gourmand_esc::color( $color2 ); ?> 100% );
						background: linear-gradient( <?php echo gourmand_esc::color( $color1 ); ?>, <?php echo gourmand_esc::color( $color2 ); ?> 100% );
					}
				<?php endif; ?>
			</style>
		<?php endif; ?>

		<?php // Section Title Decoration Color ?>
		<style type="text/css" id="gourmand-front-page-content-<?php echo esc_attr( $section ); ?>-decor-color"><?php
		if( gourmand_mod::is_set( "front-page-content-{$section}-decor-color" ) || gourmand_mod::is_set( "front-page-content-{$section}-decor-transp" ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( "front-page-content-{$section}-decor-color" ) );
				$transp = number_format( floatval( gourmand_mod::get( "front-page-content-{$section}-decor-transp" ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			.gourmand-section.<?php echo esc_attr( $section ); ?> .section-title span.inner:before,
			.gourmand-section.<?php echo esc_attr( $section ); ?> .section-title span.inner:after{
				border-color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif; ?>
		</style>

		<?php // Section Title Color ?>
		<style type="text/css" id="gourmand-front-page-content-<?php echo esc_attr( $section ); ?>-title-color">
			<?php if( gourmand_mod::is_set( "front-page-content-{$section}-title-color" ) || gourmand_mod::is_set( "front-page-content-{$section}-title-transp" ) ) : ?>
				<?php
					$rgb 	= gourmand_hex2rgb( gourmand_mod::get( "front-page-content-{$section}-title-color" ) );
					$transp = number_format( floatval( gourmand_mod::get( "front-page-content-{$section}-title-transp" ) / 100 ), 2 );
					$rgba	= "rgba( {$rgb}, {$transp} )";
				?>
				.gourmand-section.<?php echo esc_attr( $section ); ?> .section-title{
					color: <?php echo esc_attr( $rgba ); ?>;
				}
			<?php endif; ?>
		</style>

		<?php // Section Subtitle Color ?>
		<style type="text/css" id="gourmand-front-page-content-<?php echo esc_attr( $section ); ?>-subtitle-color">
			<?php if( gourmand_mod::is_set( "front-page-content-{$section}-subtitle-color" ) || gourmand_mod::is_set( "front-page-content-{$section}-subtitle-transp" ) ) : ?>
				<?php
					$rgb 	= gourmand_hex2rgb( gourmand_mod::get( "front-page-content-{$section}-subtitle-color" ) );
					$transp = number_format( floatval( gourmand_mod::get( "front-page-content-{$section}-subtitle-transp" ) / 100 ), 2 );
					$rgba	= "rgba( {$rgb}, {$transp} )";
				?>
				.gourmand-section.<?php echo esc_attr( $section ); ?> .accent-color.section-subtitle{
					color: <?php echo esc_attr( $rgba ); ?>;
				}
			<?php endif; ?>
		</style>

		<?php // Section Description Max Width ?>
		<style type="text/css" id="gourmand-front-page-content-<?php echo esc_attr( $section ); ?>-desc-max-width">
			<?php if( gourmand_mod::is_set( "front-page-content-{$section}-desc-max-width" ) ) : ?>
				.gourmand-section.<?php echo esc_attr( $section ); ?> .section-description{
					max-width: <?php echo absint( gourmand_mod::get( "front-page-content-{$section}-desc-max-width" ) ); ?>px;
				}
			<?php endif; ?>
		</style>

		<?php // Section Description Color ?>
		<style type="text/css" id="gourmand-front-page-content-<?php echo esc_attr( $section ); ?>-desc-color">
			<?php if( gourmand_mod::is_set( "front-page-content-{$section}-desc-color" ) || gourmand_mod::is_set( "front-page-content-{$section}-desc-transp" ) ) : ?>
				<?php
					$rgb 	= gourmand_hex2rgb( gourmand_mod::get( "front-page-content-{$section}-desc-color" ) );
					$transp = number_format( floatval( gourmand_mod::get( "front-page-content-{$section}-desc-transp" ) / 100 ), 2 );
					$rgba	= "rgba( {$rgb}, {$transp} )";
				?>
				.gourmand-section.<?php echo esc_attr( $section ); ?> .section-description{
					color: <?php echo esc_attr( $rgba ); ?>;
				}
			<?php endif; ?>
		</style>

		<?php // Section Icon Size ?>
		<style type="text/css" id="gourmand-front-page-content-<?php echo esc_attr( $section ); ?>-icon-size">
			<?php if( gourmand_mod::is_set( "front-page-content-{$section}-icon-size" ) ) : ?>
				.gourmand-section.<?php echo esc_attr( $section ); ?> .section-icon-image{
					width: <?php echo absint( gourmand_mod::get( "front-page-content-{$section}-icon-size" ) ); ?>px;
					height: <?php echo absint( gourmand_mod::get( "front-page-content-{$section}-icon-size" ) ); ?>px;
				}
			<?php endif; ?>
		</style><?php
	}

	function gourmand_light_text_style( $slug, $args = array() )
	{
		$args = wp_parse_args( $args, array(
			'max-width' => false,
			'color' 	=> true,
			'h-color' 	=> false,
			'transp' 	=> true,
			'h-transp' 	=> false
		));

		// Max Width
		if( $args[ 'max-width' ] ) : ?>
			<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-max-width">
				<?php if( gourmand_mod::is_set( "{$slug}-max-width" ) ) : ?>
					#<?php echo esc_attr( $slug ); ?>{
						max-width: <?php echo gourmand_mod::get( "{$slug}-max-width" ); ?>px;
					}
				<?php endif; ?>
			</style>
		<?php endif;

		// Color & Transparency
		if( $args[ 'color' ] && $args[ 'transp' ] ) : ?>
			<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-color">
				<?php if( gourmand_mod::is_set( "{$slug}-color" ) || gourmand_mod::is_set( "{$slug}-transp" ) ) : ?>
					<?php
						$rgb 	= gourmand_hex2rgb( gourmand_mod::get( "{$slug}-color" ) );
						$transp = number_format( floatval( gourmand_mod::get( "{$slug}-transp" ) / 100 ), 2 );
						$rgba	= "rgba( {$rgb}, {$transp} )";
					?>
					#<?php echo esc_attr( $slug ); ?>,
					#<?php echo esc_attr( $slug ); ?> a{
						color: <?php echo esc_attr( $rgba ); ?>;
					}
				<?php endif; ?>
			</style>

		<?php // Color ?>
		<?php elseif( $args[ 'color' ] ) : ?>
			<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-color">
				<?php if( gourmand_mod::is_set( "{$slug}-color" ) ) : ?>
					#<?php echo esc_attr( $slug ); ?>,
					#<?php echo esc_attr( $slug ); ?> a{
						color: <?php echo gourmand_mod::get( "{$slug}-color" ); ?>;
					}
				<?php endif; ?>
			</style>

		<?php // Transparency ?>
		<?php elseif( $args[ 'transp' ] ) : ?>
			<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-transp">
				<?php if( gourmand_mod::is_set( "{$slug}-transp" ) ) : ?>
					#<?php echo esc_attr( $slug ); ?>{
						opacity: <?php echo number_format( floatval( gourmand_mod::get( "{$slug}-transp" ) / 100 ), 2 ); ?>;
					}
				<?php endif; ?>
			</style>
		<?php endif;

		// Effect Color & Transparency
		if( $args[ 'h-color' ] && $args[ 'h-transp' ] ) : ?>
			<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-h-color">
				<?php
					$rgb 	= gourmand_hex2rgb( gourmand_mod::get( "{$slug}-h-color" ) );
					$transp = number_format( floatval( gourmand_mod::get( "{$slug}-h-transp" ) / 100 ), 2 );
					$rgba	= "rgba( {$rgb}, {$transp} )";
				?>
				#<?php echo esc_attr( $slug ); ?> a:hover{
					color: <?php echo esc_attr( $rgba ); ?>;
				}
			</style>

		<?php // Color ?>
		<?php elseif( $args[ 'h-color' ] ) : ?>
			<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-h-color">
				#<?php echo esc_attr( $slug ); ?> a:hover{
					color: <?php echo gourmand_mod::get( "{$slug}-h-color" ); ?>;
				}
			</style>

		<?php // Transparency ?>
		<?php elseif( $args[ 'h-transp' ] ) : ?>
			<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-h-transp">
				#<?php echo esc_attr( $slug ); ?> a:hover{
					opacity: <?php echo number_format( floatval( gourmand_mod::get( "{$slug}-h-transp" ) / 100 ), 2 ); ?>;
				}
			</style>
		<?php endif;
	}

	function gourmand_light_button_style( $slug, $args = array() )
	{
		$args = wp_parse_args( $args, array(
			'color' 			=> true,
			'h-color' 			=> true,
			'bkg-color' 		=> true,
			'bkg-h-color' 		=> true,
			'bordered-color' 	=> true,
			'bordered-h-color' 	=> true,
		));

		if( gourmand_mod::get( $slug ) ) : ?>

			<?php if( $args[ 'bordered-color' ] && $args[ 'bordered-h-color' ] && !( $args[ 'color' ] || $args[ 'h-color' ] || $args[ 'bkg-color' ] || $args[ 'bkg-h-color' ] ) ) : ?>
				<?php // Bordered Color ?>
				<?php if( $args[ 'bordered-color' ] ) : ?>
					<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-bordered-color">
						<?php $rgb = gourmand_hex2rgb( gourmand_mod::get( "{$slug}-bordered-color" ) ); ?>
						#<?php echo esc_attr( $slug ); ?>{
							border-color: <?php echo gourmand_mod::get( "{$slug}-bordered-color" ); ?>;
							color: <?php echo gourmand_mod::get( "{$slug}-bordered-color" ); ?>;

							-webkit-box-shadow: 0px 6px 24px rgba( <?php echo esc_attr( $rgb ); ?>, 0.3 );
							   -mox-box-shadow: 0px 6px 24px rgba( <?php echo esc_attr( $rgb ); ?>, 0.3 );
									box-shadow: 0px 6px 24px rgba( <?php echo esc_attr( $rgb ); ?>, 0.3 );
						}
					</style>
				<?php endif; ?>

				<?php // Bordered Effect Color ?>
				<?php if( $args[ 'bordered-h-color' ] ) : ?>
					<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-bordered-h-color">
						<?php $rgb = gourmand_hex2rgb( gourmand_mod::get( "{$slug}-bordered-h-color" ) ); ?>
						#<?php echo esc_attr( $slug ); ?>:hover{
							border-color: <?php echo gourmand_mod::get( "{$slug}-bordered-h-color" ); ?>;
							color: <?php echo gourmand_mod::get( "{$slug}-bordered-h-color" ); ?>;

							-webkit-box-shadow: 0 4px 18px -3px rgba( <?php echo esc_attr( $rgb ); ?>, 0.18 );
							   -moz-box-shadow: 0 4px 18px -3px rgba( <?php echo esc_attr( $rgb ); ?>, 0.18 );
									box-shadow: 0 4px 18px -3px rgba( <?php echo esc_attr( $rgb ); ?>, 0.18 );
						}
					</style>
				<?php endif; ?>
			<?php endif; ?>

			<?php if( gourmand_mod::get( "{$slug}-style" ) ) : ?>
				<?php // Bordered Color ?>
				<?php if( $args[ 'bordered-color' ] ) : ?>
					<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-bordered-color">
						<?php $rgb = gourmand_hex2rgb( gourmand_mod::get( "{$slug}-bordered-color" ) ); ?>
						#<?php echo esc_attr( $slug ); ?>{
							border-color: <?php echo gourmand_mod::get( "{$slug}-bordered-color" ); ?>;
							color: <?php echo gourmand_mod::get( "{$slug}-bordered-color" ); ?>;

							-webkit-box-shadow: 0px 6px 24px rgba( <?php echo esc_attr( $rgb ); ?>, 0.3 );
							   -mox-box-shadow: 0px 6px 24px rgba( <?php echo esc_attr( $rgb ); ?>, 0.3 );
									box-shadow: 0px 6px 24px rgba( <?php echo esc_attr( $rgb ); ?>, 0.3 );
						}
					</style>
				<?php endif; ?>

				<?php // Bordered Effect Color ?>
				<?php if( $args[ 'bordered-h-color' ] ) : ?>
					<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-bordered-h-color">
						<?php $rgb = gourmand_hex2rgb( gourmand_mod::get( "{$slug}-bordered-h-color" ) ); ?>
						#<?php echo esc_attr( $slug ); ?>:hover{
							border-color: <?php echo gourmand_mod::get( "{$slug}-bordered-h-color" ); ?>;
							color: <?php echo gourmand_mod::get( "{$slug}-bordered-h-color" ); ?>;

							-webkit-box-shadow: 0 4px 18px -3px rgba( <?php echo esc_attr( $rgb ); ?>, 0.18 );
							   -moz-box-shadow: 0 4px 18px -3px rgba( <?php echo esc_attr( $rgb ); ?>, 0.18 );
									box-shadow: 0 4px 18px -3px rgba( <?php echo esc_attr( $rgb ); ?>, 0.18 );
						}
					</style>
				<?php endif; ?>
			<?php else : ?>

				<?php // Label Color ?>
				<?php if( $args[ 'color' ] ) : ?>
					<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-color">
						#<?php echo esc_attr( $slug ); ?>{
							color: <?php echo gourmand_mod::get( "{$slug}-color" ); ?>;
						}
					</style>
				<?php endif; ?>

				<?php // Label Effect Color ?>
				<?php if( $args[ 'h-color' ] ) : ?>
					<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-h-color">
						#<?php echo esc_attr( $slug ); ?>:hover{
							color: <?php echo gourmand_mod::get( "{$slug}-h-color" ); ?>;
						}
					</style>
				<?php endif; ?>

				<?php // Background Color ?>
				<?php if( $args[ 'bkg-color' ] ) : ?>
					<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-bkg-color">
						<?php $rgb = gourmand_hex2rgb( gourmand_mod::get( "{$slug}-bkg-color" ) ); ?>
						#<?php echo esc_attr( $slug ); ?>{
							background-color: <?php echo gourmand_mod::get( "{$slug}-bkg-color" ); ?>;

							-webkit-box-shadow: 0px 6px 24px rgba( <?php echo esc_attr( $rgb ); ?>, 0.3 );
							   -mox-box-shadow: 0px 6px 24px rgba( <?php echo esc_attr( $rgb ); ?>, 0.3 );
									box-shadow: 0px 6px 24px rgba( <?php echo esc_attr( $rgb ); ?>, 0.3 );
						}
					</style>
				<?php endif; ?>

				<?php // Background Effect Color ?>
				<?php if( $args[ 'bkg-h-color' ] ) : ?>
					<style  type="text/css" id="gourmand-<?php echo esc_attr( $slug ); ?>-bkg-h-color">
						<?php $rgb = gourmand_hex2rgb( gourmand_mod::get( "{$slug}-bkg-h-color" ) ); ?>
						#<?php echo esc_attr( $slug ); ?>:hover{
							background-color: <?php echo gourmand_mod::get( "{$slug}-bkg-h-color" ); ?>;

							-webkit-box-shadow: 0 4px 18px -3px rgba( <?php echo esc_attr( $rgb ); ?>, 0.18 );
							   -moz-box-shadow: 0 4px 18px -3px rgba( <?php echo esc_attr( $rgb ); ?>, 0.18 );
									box-shadow: 0 4px 18px -3px rgba( <?php echo esc_attr( $rgb ); ?>, 0.18 );

						}
					</style>
				<?php endif; ?>

			<?php endif; ?>

		<?php endif;
	}


?>
