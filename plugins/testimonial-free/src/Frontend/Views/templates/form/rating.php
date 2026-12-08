<?php
/**
 * Rating.
 *
 * This template can be overridden by copying it to yourtheme/testimonial-free/templates/form/rating.php
 *
 * @package    Testimonial_Free
 * @subpackage Testimonial_Free/Frontend
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
?>
<div class="sp-tpro-form-field">
<div class="sp-testimonial-label-section">
	<?php if ( $rating_label ) { ?>
		<label for="tpro_client_rating"><?php echo esc_html( $rating_label ); ?></label>
	<?php } ?>
</div> <!-- end of sp-testimonial-label-section -->
<div class="sp-testimonial-input-field">
<?php if ( ! empty( $before ) ) { ?>
	<span class="tpro_client_before tpro-before-rating"><?php echo esc_html( $before ); ?></span>  
<?php } ?>
<div class="sp-tpro-client-rating">
	<input type="radio" name="tpro_client_rating" id="_tpro_rating_5<?php echo esc_attr( $form_id ); ?>" value="five_star">
	<label for="_tpro_rating_5<?php echo esc_attr( $form_id ); ?>" title="<?php esc_attr_e( 'Five Stars', 'testimonial-free' ); ?>"><i class="fa fa-star"></i></label>
	<input type="radio" name="tpro_client_rating" id="_tpro_rating_4<?php echo esc_attr( $form_id ); ?>" value="four_star">
	<label for="_tpro_rating_4<?php echo esc_attr( $form_id ); ?>" title="<?php esc_attr_e( 'Four Stars', 'testimonial-free' ); ?>"><i class="fa fa-star"></i></label>

	<input type="radio" name="tpro_client_rating" id="_tpro_rating_3<?php echo esc_attr( $form_id ); ?>" value="three_star">
	<label for="_tpro_rating_3<?php echo esc_attr( $form_id ); ?>" title="<?php esc_attr_e( 'Three Stars', 'testimonial-free' ); ?>"><i class="fa fa-star"></i></label>

	<input type="radio" name="tpro_client_rating" id="_tpro_rating_2<?php echo esc_attr( $form_id ); ?>" value="two_star">
	<label for="_tpro_rating_2<?php echo esc_attr( $form_id ); ?>" title="<?php esc_attr_e( 'Two Stars', 'testimonial-free' ); ?>"><i class="fa fa-star"></i></label>

	<input type="radio" name="tpro_client_rating" id="_tpro_rating_1<?php echo esc_attr( $form_id ); ?>" value="one_star">
	<label for="_tpro_rating_1<?php echo esc_attr( $form_id ); ?>" title="<?php esc_attr_e( 'One Star', 'testimonial-free' ); ?>"><i class="fa fa-star"></i></label>
</div>
<?php if ( ! empty( $after ) ) { ?>
	<span class="tpro_client_after tpro-after-rating"><?php echo esc_html( $after ); ?></span>
<?php } ?>
</div> <!-- end of sp-testimonial-input-field -->
</div> <!-- end of sp-tpro-form-field -->
