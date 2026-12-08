<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use SureCart\Support\Currency;
$academy_integrations = apply_filters( 'academy/surecart/get_course_prices', $course_id );

$academy_price = '';

if ( is_array( $academy_integrations ) && ! empty( $academy_integrations ) ) {
	$academy_prices = array_map(
		fn( $integration ) => (int) ( $integration->amount ?? 0 ),
		$academy_integrations
	);

	$academy_currency = $academy_integrations[0]->price->currency ?? 'USD';

	$academy_min = min( $academy_prices );
	$academy_max = max( $academy_prices );

	$academy_price = $academy_min === $academy_max
		? Currency::format( $academy_min, $academy_currency )
		: Currency::format( $academy_min, $academy_currency ) . ' - ' . Currency::format( $academy_max, $academy_currency );
}

\Academy\Helper::get_template(
	'shortcode/academy-enroll-form/enroll-form.php',
	[
		'price'       => $academy_price,
		'enroll_link' => get_the_permalink( $course_id ),
	]
);
