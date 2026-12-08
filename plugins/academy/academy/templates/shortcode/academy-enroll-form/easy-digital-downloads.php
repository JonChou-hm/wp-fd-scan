<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$academy_download_id = Academy\Helper::get_course_download_id( $course_id );
$academy_download = new EDD_Download( $academy_download_id );
$academy_price = 0;
if ( $academy_download ) {
	$academy_price   = edd_price( $academy_download_id, false );
}

\Academy\Helper::get_template(
	'shortcode/academy-enroll-form/enroll-form.php',
	[
		'price'         => $academy_price,
		'enroll_link'   => get_the_permalink( $course_id ),
	]
);
