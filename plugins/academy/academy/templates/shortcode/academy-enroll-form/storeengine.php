<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$academy_prices_args = apply_filters( 'academy/shortcode/storeengine_enroll_form_prices_args', $course_id );

\Academy\Helper::get_template(
	'shortcode/academy-enroll-form/enroll-form.php',
	[
		'price'       => $academy_prices_args['price'],
		'enroll_link' => get_the_permalink( $course_id ),
	]
);
