<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_items = [];

// Build data array
if ( $skill ) {
	$academy_items[] = [
		'icon'  => 'academy-icon--level',
		'label' => __( 'Course Level', 'academy' ),
		'value' => $skill,
	];
}

if ( $total_lessons ) {
	$academy_items[] = [
		'icon'  => 'academy-icon--video-lesson',
		'label' => __( 'Lessons', 'academy' ),
		'value' => $total_lessons,
	];
}

if ( $duration ) {
	$academy_items[] = [
		'icon'  => 'academy-icon--clock',
		'label' => __( 'Duration', 'academy' ),
		'value' => $duration,
	];
}

if ( $language ) {
	$academy_items[] = [
		'icon'  => 'academy-icon--language',
		'label' => __( 'Language', 'academy' ),
		'value' => $language,
	];
}

if ( $total_enrolled && $total_enroll_count_status ) {
	$academy_items[] = [
		'icon'  => 'academy-icon--group-profile',
		'label' => __( 'Enrolled', 'academy' ),
		'value' => $total_enrolled,
	];
}

if ( $max_students ) {
	$academy_available_seats = max( (int) $max_students - (int) $total_enrolled, 0 );

	$academy_items[] = [
		'icon'  => 'academy-icon--user',
		'label' => __( 'Available Seats', 'academy' ),
		'value' => $academy_available_seats,
	];
}

// Always show
$academy_items[] = [
	'icon'  => 'academy-icon--file',
	'label' => __( 'Additional Resource', 'academy' ),
	'value' => $total_resource ?? 0,
];

if ( $last_update ) {
	$academy_items[] = [
		'icon'  => 'academy-icon--calender',
		'label' => __( 'Last Update', 'academy' ),
		'value' => $last_update,
	];
}

if ( $course_expired_date ) {
	$academy_items[] = [
		'icon'  => 'academy-icon--clock',
		'label' => __( 'Expire Duration', 'academy' ),
		'value' => $course_expired_date,
	];
}

// See the matching comment in enrolled-courses.php — empty unless the
// current viewer is enrolled via a WooCommerce Subscription (academy-pro).
$academy_access_note = get_current_user_id() && ! empty( $course_id )
	? apply_filters( 'academy/templates/frontend-dashboard/course_access_note', '', $course_id, get_current_user_id() )
	: '';
if ( $academy_access_note ) {
	$academy_items[] = [
		'icon'  => 'academy-icon--clock',
		'label' => __( 'Access', 'academy' ),
		'value' => $academy_access_note,
	];
}
?>

<div class="academy-widget-enroll__content">
	<ul class="academy-widget-enroll__content-lists">
		<?php foreach ( $academy_items as $academy_item ) : ?>
			<li>
				<span class="label">
					<i class="academy-icon <?php echo esc_attr( $academy_item['icon'] ); ?>"></i>
					<?php echo esc_html( $academy_item['label'] ); ?>
				</span>
				<span class="data">
					<?php echo esc_html( $academy_item['value'] ); ?>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>

	<?php do_action( 'academy/templates/single_course_enroll_content_after' ); ?>
</div>
