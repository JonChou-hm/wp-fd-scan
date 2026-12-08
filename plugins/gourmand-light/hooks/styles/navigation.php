<?php

	/**
	 *	Custom Style for Navigation over Header Banner
	 */

	function gourmand_light_nav_over_header()
	{
		$classes = apply_filters( 'gourmand_nav_classes', null );

		// Background
		?><style id="gourmand-nav-over-header-bkg"><?php
		if( $classes == 'nav-over-banner' && gourmand_mod::get( 'nav-over-header-bkg' ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'nav-over-header-bkg-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'nav-over-header-bkg-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			header#gourmand-header div.gourmand-header.nav-over-banner nav.header-navigation{
				background: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Decorations
		?><style id="gourmand-nav-over-header-delimiter"><?php
		if( $classes == 'nav-over-banner' && ( gourmand_mod::is_set( 'nav-over-header-decor-color' ) || gourmand_mod::is_set( 'nav-over-header-decor-transp' ) ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'nav-over-header-decor-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'nav-over-header-decor-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			header#gourmand-header div.gourmand-header.nav-over-banner .col-lg-12.nav-delimiter-wrapper .nav-delimiter{
				border-top: 1px solid <?php echo esc_attr( $rgba ); ?>;
			}
			header#gourmand-header div.gourmand-header.nav-over-banner button.gourmand-btn-search + div.gourmand-menu-phone-wrapper{
				border-left: 1px solid <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Site Identity Title
		?><style id="gourmand-nav-over-header-site-title"><?php
		if( $classes == 'nav-over-banner' && ( gourmand_mod::is_set( 'nav-over-header-site-title-color' ) || gourmand_mod::is_set( 'nav-over-header-site-title-transp' ) ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'nav-over-header-site-title-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'nav-over-header-site-title-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			div.gourmand-header.nav-over-banner div.gourmand-site-identity div.text-wrapper a.site-title{
				color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Site Identity Title Hover Effect
		?><style id="gourmand-nav-over-header-site-title-h"><?php
		if( $classes == 'nav-over-banner' && ( gourmand_mod::is_set( 'nav-over-header-site-title-h-color' ) || gourmand_mod::is_set( 'nav-over-header-site-title-h-transp' ) ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'nav-over-header-site-title-h-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'nav-over-header-site-title-h-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			div.gourmand-header.nav-over-banner div.gourmand-site-identity div.text-wrapper a.site-title:hover{
				color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Site Identity Tagline
		?><style id="gourmand-nav-over-header-tagline"><?php
		if( $classes == 'nav-over-banner' && ( gourmand_mod::is_set( 'nav-over-header-tagline-color' ) || gourmand_mod::is_set( 'nav-over-header-tagline-transp' ) ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'nav-over-header-tagline-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'nav-over-header-tagline-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			div.gourmand-header.nav-over-banner div.gourmand-site-identity div.text-wrapper a.site-description{
				color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Site Identity Tagline Hover Effect
		?><style id="gourmand-nav-over-header-tagline-h"><?php
		if( $classes == 'nav-over-banner' && ( gourmand_mod::is_set( 'nav-over-header-tagline-h-color' ) || gourmand_mod::is_set( 'nav-over-header-tagline-h-transp' ) ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'nav-over-header-tagline-h-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'nav-over-header-tagline-h-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			div.gourmand-header.nav-over-banner div.gourmand-site-identity div.text-wrapper a.site-description:hover{
				color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Menu Link
		?><style id="gourmand-nav-over-header-link"><?php
		if( $classes == 'nav-over-banner' && ( gourmand_mod::is_set( 'nav-over-header-link-color' ) || gourmand_mod::is_set( 'nav-over-header-link-transp' ) ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'nav-over-header-link-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'nav-over-header-link-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			header#gourmand-header div.gourmand-header.nav-over-banner div.gourmand-menu-wrapper > ul > li a,
			header#gourmand-header div.gourmand-header.nav-over-banner button.gourmand-btn-collapse,
			header#gourmand-header div.gourmand-header.nav-over-banner button.gourmand-btn-search{
				color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Menu Link Hover Effect
		?><style id="gourmand-nav-over-header-link-h"><?php
		if( $classes == 'nav-over-banner' && ( gourmand_mod::is_set( 'nav-over-header-link-h-color' ) || gourmand_mod::is_set( 'nav-over-header-link-h-transp' ) ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'nav-over-header-link-h-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'nav-over-header-link-h-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			header#gourmand-header div.gourmand-header.nav-over-banner div.gourmand-menu-wrapper > ul > li:hover > a,
			header#gourmand-header div.gourmand-header.nav-over-banner button.gourmand-btn-collapse:hover,
			header#gourmand-header div.gourmand-header.nav-over-banner button.gourmand-btn-search:hover,
			header#gourmand-header div.gourmand-header.nav-over-banner button.gourmand-btn-collapse:focus,
			header#gourmand-header div.gourmand-header.nav-over-banner button.gourmand-btn-search:focus,
			header#gourmand-header div.gourmand-header.nav-over-banner button.gourmand-btn-collapse:active,
			header#gourmand-header div.gourmand-header.nav-over-banner button.gourmand-btn-search:active,
			header#gourmand-header div.gourmand-header.nav-over-banner div.gourmand-menu-phone-wrapper span,
			header#gourmand-header div.gourmand-header.nav-over-banner div.gourmand-menu-phone-wrapper a{
				color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php

		// Menu Current Link
		?><style id="gourmand-nav-over-header-current-link"><?php
		if( $classes == 'nav-over-banner' && ( gourmand_mod::is_set( 'nav-over-header-current-link-color' ) || gourmand_mod::is_set( 'nav-over-header-current-link-transp' ) ) ) : ?>
			<?php
				$rgb 	= gourmand_hex2rgb( gourmand_mod::get( 'nav-over-header-current-link-color' ) );
				$transp = number_format( floatval( gourmand_mod::get( 'nav-over-header-current-link-transp' ) / 100 ), 2 );
				$rgba	= "rgba( {$rgb}, {$transp} )";
			?>
			header#gourmand-header div.gourmand-header.nav-over-banner div.gourmand-menu-wrapper > ul > li.current-menu-item > a,
			header#gourmand-header div.gourmand-header.nav-over-banner div.gourmand-menu-wrapper > ul > li.current-menu-item:hover > a{
				color: <?php echo esc_attr( $rgba ); ?>;
			}
		<?php endif;
		?></style><?php
	}

	add_action( 'gourmand_custom_style', 'gourmand_light_nav_over_header' );
?>
