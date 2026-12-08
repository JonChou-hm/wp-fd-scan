<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_product_id = \Academy\Helper::get_course_product_id( $course_id );
$academy_product    = wc_get_product( $academy_product_id );
$academy_price_html = '';
if ( $academy_product ) {
	$academy_price_html = $academy_product->get_price_html();
}

\Academy\Helper::get_template(
	'shortcode/academy-enroll-form/enroll-form.php',
	[
		'price'         => $academy_price_html,
		'enroll_link' => get_the_permalink( $course_id ),
	]
);
