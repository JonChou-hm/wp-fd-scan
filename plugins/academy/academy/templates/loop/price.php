<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>
<div class="academy-course__price">
	<?php

	$academy_course_price = '';

	if ( $is_paid && $price ) {
		$academy_course_price = wp_kses_post( $price );
	} elseif ( $is_paid ) {
		$academy_course_price = esc_html__( 'Paid', 'academy' );
	} elseif ( 'public' === $course_type ) {
		$academy_course_price = esc_html__( 'Public', 'academy' );
	} else {
		$academy_course_price = esc_html__( 'Free', 'academy' );
	}

	$academy_course_price = apply_filters( 'academy/templates/loop/price', $academy_course_price, get_the_ID() );
	echo wp_kses_post( $academy_course_price );
	?>
</div>
