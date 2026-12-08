<?php
	/**
	 *	Front Page Reservation / Book a Table Section
	 *
	 *  @created    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand
	 *  @since      Gourmand 0.0.2
	 *  @version    0.0.1
	 */

	if( !gourmand_mod::get( 'front-page-content-reservation' ) )
		return;
?>
	<section id="gourmand-menu-section" class="gourmand-section reservation">

		<?php gourmand_light_section::background( 'reservation' ); ?>

		<div class="section-inner">

			<?php gourmand_light_section::header( 'reservation' ); ?>

			<div class="section-content">
				<div class="content-inner">

					<?php
						$form_id = absint( gourmand_mod::get( 'front-page-content-reservation-form' ) );

						if( $form_id > 0 ){
							$form = get_post( $form_id );

							if( isset( $form -> ID ) )
								echo do_shortcode( '[contact-form-7 id="' . absint( $form -> ID ) . '" title="' . esc_attr( $form -> post_title ) . '"]' );
						}
					?>

				</div>
			</div>

		</div>
	</section>
