<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
$academy_course_id = get_the_ID();
$academy_total_completed_lessons = \Academy\Helper::get_total_number_of_completed_course_topics_by_course_and_student_id( $academy_course_id );
$academy_total_topics = \Academy\Helper::get_total_number_of_course_topics( $academy_course_id );
$academy_percentage = \Academy\Helper::calculate_percentage( $academy_total_topics, $academy_total_completed_lessons );
$academy_continue_learning = apply_filters( 'academy/templates/start_course_url', \Academy\Helper::get_start_course_permalink( $academy_course_id ), $academy_course_id );
$academy_start_course_link_attributes = apply_filters(
	'academy/templates/start_course_link_attributes',
	array(
		'class' => 'academy-btn academy-btn--bg-purple',
		'href'  => $academy_continue_learning,
	),
	$academy_course_id
);
$academy_course_type = \Academy\Helper::get_course_type( $academy_course_id );

?>
<div class="academy-widget-enroll__continue">
	<?php if ( ! empty( $enrolled ) && 'completed' === $enrolled->enrolled_status ) : ?>
		<div class="academy-widget-enroll__head">
			<div class="academy-course-type">
				<?php if ( 'free' === $academy_course_type ) {
					$type = __( 'Free', 'academy' );// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				} elseif ( 'paid' === $academy_course_type ) {
					$type = __( 'Paid', 'academy' );// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				} else {
					$type = __( 'Public', 'academy' );// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				}
				echo esc_attr( $type ); ?>
			</div>
		</div>
	<?php endif;

	if ( ! empty( $enrolled ) ) : ?>
		<div class="academy-widget-enroll__enrolled-info">
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			printf(
				// translators: %s: Enrollment date
				esc_html__( 'You have been enrolled on %s', 'academy' ),
				wp_kses_post('<span>' . date_i18n(
					get_option( 'date_format' ),
					strtotime( $enrolled->post_date )
				) . '</span>')
			);
			if ( $completed ) {
				printf(
					// translators: %s: Completed date
					esc_html__( 'and completed on %s', 'academy' ),
					wp_kses_post('<span> ' . date_i18n(
						get_option( 'date_format' ),
						strtotime( $completed->completion_date )
					) . '</span>')
				);
			}
			?>
		</div>

		<?php if ( $academy_total_topics > 0 ) : ?>
		<div class="academy-widget-enroll__progress">
			<div class="academy-widget-enroll__progress-head">
				<?php esc_html_e( 'Course Progress', 'academy' ); ?>
			</div>
			<div class="academy-widget-enroll__progress-meta">
				<span><?php echo esc_html( $academy_total_completed_lessons . '/' . $academy_total_topics ); ?></span>
				<span><?php echo esc_html( $academy_percentage ); ?>% <?php esc_html_e( 'Complete', 'academy' ); ?></span>
			</div>
			<div class="academy-progress">
				<div class="academy-progress-bar" style="width: <?php echo esc_attr( $academy_percentage ); ?>%;"></div>
			</div>
		</div>
		<?php endif; ?>
	<?php endif; ?>
	<a<?php foreach ( $academy_start_course_link_attributes as $academy_attribute_name => $academy_attribute_value ) :
		if ( '' === $academy_attribute_value || null === $academy_attribute_value || false === $academy_attribute_value ) {
			continue;
		}
		printf(
			' %1$s="%2$s"',
			esc_attr( $academy_attribute_name ),
			'href' === $academy_attribute_name ? esc_url( $academy_attribute_value ) : esc_attr( $academy_attribute_value )
		);
	endforeach; ?>>
		<?php
		if ( $academy_total_completed_lessons ) {
				esc_html_e( 'Continue Learning', 'academy' );
		} else {
			esc_html_e( 'Start Course', 'academy' );
		}
		?>
	</a>
</div>
