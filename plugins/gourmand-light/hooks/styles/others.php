<?php

	/**
	 *	Custom Style for Header Banner Text Hyphens
	 */

	function gourmand_light_header_case_1_auto_hyphens()
	{
		if( gourmand_mod::is_set( 'header-auto-hyphens' ) && gourmand_mod::get( 'header-auto-hyphens' ) ) : ?>
			div.tempo-header-partial{
				-webkit-hyphens: auto;
				   -moz-hyphens: auto;
						hyphens: auto;
			}
		<?php else : ?>
			div.tempo-header-partial{
				-webkit-hyphens: none;
				   -moz-hyphens: none;
						hyphens: none;
			}
		<?php endif;
	}

	add_action( 'gourmand_header_case_1_auto_hyphens', 'gourmand_light_header_case_1_auto_hyphens' );

	function gourmand_light_header_case_2_auto_hyphens()
	{
		if( gourmand_mod::is_set( 'header-auto-hyphens' ) && gourmand_mod::get( 'header-auto-hyphens' ) ) : ?>
			div.tempo-header-partial{
				-webkit-hyphens: auto;
				   -moz-hyphens: auto;
						hyphens: auto;
			}
		<?php endif;
	}

	add_action( 'gourmand_header_case_2_auto_hyphens', 'gourmand_light_header_case_2_auto_hyphens' );
?>
