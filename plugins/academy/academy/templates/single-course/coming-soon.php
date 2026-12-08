<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

$academy_countdown_items = [
	'days'    => __( 'Days', 'academy' ),
	'hours'   => __( 'Hours', 'academy' ),
	'minutes' => __( 'Minutes', 'academy' ),
	'seconds' => __( 'Seconds', 'academy' ),
];

?>

<div class="academy-enroll-widget__coming-soon">

	<div class="academy-enroll-widget__coming-soon--status">
		<?php esc_html_e( 'Coming Soon', 'academy' ); ?>
	</div>

	<div class="academy-enroll-widget__coming-soon--countdown">
		<?php foreach ( $academy_countdown_items as $academy_key => $academy_label ) : ?>
			<div class="countdown-box">
				<strong class="academy-js-<?php echo esc_attr( $academy_key ); ?>">00</strong>
				<span><?php echo esc_html( $academy_label ); ?></span>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="academy-enroll-widget__coming-soon--date">
		<span class="academy-icon academy-icon--calender"></span>
		<span class="academy-js-available-date"></span>
	</div>
</div>
