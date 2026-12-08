<?php

	/**
	 *	Custom Style for Header Banner on Single Posts and Pages
	 */

	function gourmand_light_header_custom_style()
	{
		?><style type="text/css" id="gourmand-header-height"><?php

		$percent 	= gourmand_mod::get( 'header-percent-height' );
		$pixels 	= gourmand_mod::get( 'header-height' );

		if( gourmand_mod::is_set( 'header-height' ) ) : ?>
			div.header-topper + div.gourmand-header .header-partial,
			.header-partial{
				height: <?php echo gourmand_esc::natural( $pixels ); ?>px;
			}

			@media ( max-width: 1600px ){
				div.header-topper + div.gourmand-header .header-partial,
				.header-partial{
					height: <?php echo gourmand_esc::natural( $pixels * 1600 / 1920 ); ?>px;
				}
			}
			@media ( max-width: 1440px ){
				div.header-topper + div.gourmand-header .header-partial,
				.header-partial{
					height: <?php echo gourmand_esc::natural( $pixels * 1440 / 1920 ); ?>px;
				}
			}
			@media ( max-width: 1380px ){
				div.header-topper + div.gourmand-header .header-partial,
				.header-partial{
					height: <?php echo gourmand_esc::natural( $pixels * 1380 / 1920 ); ?>px;
				}
			}
			@media ( max-width: 1280px ){
				div.header-topper + div.gourmand-header .header-partial,
				.header-partial{
					height: <?php echo gourmand_esc::natural( $pixels * 1280 / 1920 ); ?>px;
				}
			}
			@media ( max-width: 1199px ){
				div.header-topper + div.gourmand-header .header-partial,
				.header-partial{
					height: <?php echo gourmand_esc::natural( $pixels * 1199 / 1920 ); ?>px;
				}
			}
			@media ( max-width: 1024px ){
				div.header-topper + div.gourmand-header .header-partial,
				.header-partial{
					height: <?php echo gourmand_esc::natural( $pixels * 1024 / 1920 ); ?>px;
				}
			}
			@media ( max-width: 991px ){
				div.header-topper + div.gourmand-header .header-partial,
				.header-partial{
					height: <?php echo gourmand_esc::natural( $pixels * 991 / 1920 ); ?>px;
				}
			}
			@media ( max-width: 767px ){
				div.header-topper + div.gourmand-header .header-partial,
				.header-partial{
					height: <?php echo gourmand_esc::natural( $pixels * 767 / 1920 ); ?>px;
				}
			}
			@media ( max-width: 540px ){
				div.header-topper + div.gourmand-header .header-partial,
				.header-partial{
					height: <?php echo gourmand_esc::natural( $pixels * 540 / 1920 ); ?>px;
				}
			}

		<?php else : ?>
			<?php if( gourmand_mod::is_set( 'header-percent-height' ) ) : ?>
				div.header-topper + div.gourmand-header .header-partial {
					height: -webkit-calc( <?php echo gourmand_esc::percent( $percent ); ?>vh - 52px );
					height: -moz-calc( <?php echo gourmand_esc::percent( $percent ); ?>vh - 52px );
					height: calc( <?php echo gourmand_esc::percent( $percent ); ?>vh - 52px );
				}
				.header-partial{
					height: <?php echo gourmand_esc::percent( $percent ); ?>vh;
				}
			<?php endif; ?>
		<?php endif;
		?></style><?php

		?><style type="text/css" id="gourmand-header-bkg-color"><?php
		if( gourmand_mod::is_set( 'header-bkg-color' ) ) : ?>
			header#gourmand-header div.gourmand-header.nav-over-banner section.header-partial{
				background-color: <?php echo gourmand_mod::get( 'header-bkg-color' ); ?>;
			}
		<?php endif;
		?></style><?php

		if( gourmand_mod::get( 'header-mask' ) ) : ?>
		<style type="text/css" id="gourmand-header-mask">
			<?php if( gourmand_mod::is_set( 'header-mask-color' ) || gourmand_mod::is_set( 'header-mask-transp' ) ) : ?>
				<?php
					$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'header-mask-color' ) );
					$transp = number_format( floatval( gourmand_mod::get( 'header-mask-transp' ) / 100 ), 2 );
					$rgba	= "rgba( {$rgb}, {$transp} )";
				?>
				.header-partial .mask{
					background-color: <?php echo esc_attr( $rgba ); ?>;
				}
			<?php endif;
		?></style>
		<?php endif;

		// Small Title Color
		?><style type="text/css" id="gourmand-header-small-title"><?php
		if( gourmand_mod::is_set( 'header-small-title-color' ) || gourmand_mod::is_set( 'header-small-title-transp' ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'header-small-title-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'header-small-title-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			.header-partial #gourmand-header-wrapper small{
				color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Small Title Max Width
		?><style type="text/css" id="gourmand-header-small-title-max-width"><?php
		if( gourmand_mod::is_set( 'header-small-title-max-width' ) ) : ?>
			.header-partial #gourmand-header-wrapper small{
				max-width: <?php echo gourmand_mod::get( 'header-small-title-max-width' ); ?>px;
			}
		<?php endif;
		?></style><?php

		// Strong Title Color
		?><style type="text/css" id="gourmand-header-strong-title"><?php
		if( gourmand_mod::is_set( 'header-strong-title-color' ) || gourmand_mod::is_set( 'header-strong-title-transp' ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'header-strong-title-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'header-strong-title-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			.header-partial #gourmand-header-wrapper h1{
				color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Strong Title Max Width
		?><style type="text/css" id="gourmand-header-strong-title-max-width"><?php
		if( gourmand_mod::is_set( 'header-strong-title-max-width' ) ) : ?>
			.header-partial #gourmand-header-wrapper h1{
				max-width: <?php echo gourmand_mod::get( 'header-strong-title-max-width' ); ?>px;
			}
		<?php endif;
		?></style><?php

		// Description Color
		?><style type="text/css" id="gourmand-header-description"><?php
		if( gourmand_mod::is_set( 'header-description-color' ) || gourmand_mod::is_set( 'header-description-transp' ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'header-description-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'header-description-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			.header-partial #gourmand-header-wrapper p{
				color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Description Max Width
		?><style type="text/css" id="gourmand-header-description-max-width"><?php
		if( gourmand_mod::is_set( 'header-description-max-width' ) ) : ?>
			.header-partial #gourmand-header-wrapper p{
				max-width: <?php echo gourmand_mod::get( 'header-description-max-width' ); ?>px;
			}
		<?php endif;
		?></style><?php

		// Buttons
		gourmand_light_header_btn( 1 );
		gourmand_light_header_btn( 2 );
		gourmand_light_header_btn( 3 );
	}

	add_action( 'gourmand_custom_style', 'gourmand_light_header_custom_style' );

	function gourmand_light_header_btn( $index )
	{
		if( !gourmand_mod::get( 'header-btn-' . absint( $index ) ) )
			return;

		// Bordered Style
		if( gourmand_mod::get( 'header-btn-' . absint( $index ) . '-style' ) ) :
			?><style type="text/css" id="gourmand-header-btn-<?php echo absint( $index ); ?>-bordered-color"><?php
			if( gourmand_mod::is_set( 'header-btn-' . absint( $index ) . '-bordered-color' ) ) : ?>
				.header-partial #gourmand-header-wrapper a.button.empty-btn.btn-<?php echo absint( $index ); ?>{
					color: <?php echo gourmand_mod::get( 'header-btn-' . absint( $index ) . '-bordered-color' ); ?>;
					border-color: <?php echo gourmand_mod::get( 'header-btn-' . absint( $index ) . '-bordered-color' ); ?>;
				}
			<?php endif;
			?></style><?php

			?><style type="text/css" id="gourmand-header-btn-<?php echo absint( $index ); ?>-bordered-h-color"><?php
			if( gourmand_mod::is_set( 'header-btn-' . absint( $index ) . '-bordered-h-color' ) ) : ?>
				.header-partial #gourmand-header-wrapper a.button.empty-btn.btn-<?php echo absint( $index ); ?>:hover{
					color: <?php echo gourmand_mod::get( 'header-btn-' . absint( $index ) . '-bordered-h-color' ); ?>;
					border-color: <?php echo gourmand_mod::get( 'header-btn-' . absint( $index ) . '-bordered-h-color' ); ?>;
				}
			<?php endif;
			?></style><?php

		// Default Style
		else :
			?><style type="text/css" id="gourmand-header-btn-<?php echo absint( $index ); ?>-color"><?php
			if( gourmand_mod::is_set( 'header-btn-' . absint( $index ) . '-color' ) ) : ?>
				.header-partial #gourmand-header-wrapper a.button.btn-<?php echo absint( $index ); ?>{
					color: <?php echo gourmand_mod::get( 'header-btn-' . absint( $index ) . '-color' ); ?>;
				}
			<?php endif;
			?></style><?php

			?><style type="text/css" id="gourmand-header-btn-<?php echo absint( $index ); ?>-h-color"><?php
			if( gourmand_mod::is_set( 'header-btn-' . absint( $index ) . '-h-color' ) ) : ?>
				.header-partial #gourmand-header-wrapper a.button.btn-<?php echo absint( $index ); ?>:hover{
					color: <?php echo gourmand_mod::get( 'header-btn-' . absint( $index ) . '-h-color' ); ?>;
				}
			<?php endif;
			?></style><?php

			?><style type="text/css" id="gourmand-header-btn-<?php echo absint( $index ); ?>-bkg-color"><?php
			if( gourmand_mod::is_set( 'header-btn-' . absint( $index ) . '-bkg-color' ) ) : ?>
				.header-partial #gourmand-header-wrapper a.button.btn-<?php echo absint( $index ); ?>{
					background-color: <?php echo gourmand_mod::get( 'header-btn-' . absint( $index ) . '-bkg-color' ); ?>;
				}
			<?php endif;
			?></style><?php

			?><style type="text/css" id="gourmand-header-btn-<?php echo absint( $index ); ?>-bkg-h-color"><?php
			if( gourmand_mod::is_set( 'header-btn-' . absint( $index ) . '-bkg-h-color' ) ) : ?>
				.header-partial #gourmand-header-wrapper a.button.btn-<?php echo absint( $index ); ?>:hover{
					background-color: <?php echo gourmand_mod::get( 'header-btn-' . absint( $index ) . '-bkg-h-color' ); ?>;
				}
			<?php endif;
			?></style><?php
		endif;
	}

	/**
	 *	Custom Style for Header Banner on Single Posts and Pages
	 */

	function gourmand_light_header_singular_custom_style()
	{
		if( is_singular() ){
			global $post;

			$deff_percent 	= gourmand_mod::get( 'header-percent-height' );
			$deff_pixels	= gourmand_mod::get( 'header-height' );

			$percent	= gourmand_esc::natural( gourmand_meta::get( $post -> ID, 'gourmand-header-percent-height', $deff_percent ) );
			$pixels		= gourmand_esc::natural( gourmand_meta::get( $post -> ID, 'gourmand-header-height', $deff_pixels ) );

			?><style type="text/css" id="gourmand-header-singular-height"><?php
			if( empty( $pixels ) ){
				if( $percent !== $deff_percent ) : ?>
					div.header-topper + div.gourmand-header .header-partial{
						height: -webkit-calc( <?php echo gourmand_esc::percent( $percent ); ?>vh - 52px );
						height: -moz-calc( <?php echo gourmand_esc::percent( $percent ); ?>vh - 52px );
						height: calc( <?php echo gourmand_esc::percent( $percent ); ?>vh - 52px );
					}
					.header-partial{
						height: <?php echo gourmand_esc::percent( $percent ); ?>vh;
					}
				<?php endif;
			}

			else{
				if( $pixels ) : ?>
					div.header-topper + div.gourmand-header .header-partial,
					.header-partial{
						height: <?php echo gourmand_esc::natural( $pixels ); ?>px;
					}

					@media ( max-width: 1600px ){
						div.header-topper + div.gourmand-header .header-partial,
						.header-partial{
							height: <?php echo gourmand_esc::natural( $pixels * 1600 / 1920 ); ?>px;
						}
					}
					@media ( max-width: 1440px ){
						div.header-topper + div.gourmand-header .header-partial,
						.header-partial{
							height: <?php echo gourmand_esc::natural( $pixels * 1440 / 1920 ); ?>px;
						}
					}
					@media ( max-width: 1380px ){
						div.header-topper + div.gourmand-header .header-partial,
						.header-partial{
							height: <?php echo gourmand_esc::natural( $pixels * 1380 / 1920 ); ?>px;
						}
					}
					@media ( max-width: 1280px ){
						div.header-topper + div.gourmand-header .header-partial,
						.header-partial{
							height: <?php echo gourmand_esc::natural( $pixels * 1280 / 1920 ); ?>px;
						}
					}
					@media ( max-width: 1199px ){
						div.header-topper + div.gourmand-header .header-partial,
						.header-partial{
							height: <?php echo gourmand_esc::natural( $pixels * 1199 / 1920 ); ?>px;
						}
					}
					@media ( max-width: 1024px ){
						div.header-topper + div.gourmand-header .header-partial,
						.header-partial{
							height: <?php echo gourmand_esc::natural( $pixels * 1024 / 1920 ); ?>px;
						}
					}
					@media ( max-width: 991px ){
						div.header-topper + div.gourmand-header .header-partial,
						.header-partial{
							height: <?php echo gourmand_esc::natural( $pixels * 991 / 1920 ); ?>px;
						}
					}
					@media ( max-width: 767px ){
						div.header-topper + div.gourmand-header .header-partial,
						.header-partial{
							height: <?php echo gourmand_esc::natural( $pixels * 767 / 1920 ); ?>px;
						}
					}
					@media ( max-width: 540px ){
						div.header-topper + div.gourmand-header .header-partial,
						.header-partial{
							height: <?php echo gourmand_esc::natural( $pixels * 540 / 1920 ); ?>px;
						}
					}
				<?php endif;
			}
			?></style><?php
		}
	}

	add_action( 'gourmand_custom_style', 'gourmand_light_header_singular_custom_style' );
?>
