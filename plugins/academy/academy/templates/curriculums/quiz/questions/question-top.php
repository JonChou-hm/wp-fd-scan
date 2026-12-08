<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_total_attempt = \AcademyQuizzes\Classes\Query::get_total_quiz_attempts_by_quiz_id( array(
	'course_id' => $course_id,
	'quiz_id' => $quiz_id,
));
$academy_quiz                    = \AcademyQuizzes\Helper::render_quiz_by_course_and_quiz_id( $course_id, $quiz_id );
$academy_questions_with_options  = \AcademyQuizzes\Helper::get_questions_with_options_from_quiz_array( $academy_quiz );
$academy_max_attempt             = in_array( $academy_quiz['settings']['quiz_feedback_mode'], array( 'retry', 'resume' ), true ) ? $academy_quiz['settings']['quiz_max_attempts_allowed'] : 1;
$academy_is_hide_question_number = $academy_quiz['settings']['quiz_hide_question_number'];
$academy_is_quiz_time_enabled    = $academy_quiz['settings']['quiz_time'];
$academy_remaining_seconds       = null;
if ( $academy_is_quiz_time_enabled ) {
	$academy_current_attempt = \AcademyQuizzes\Classes\Query::get_quiz_attempt_details_by_quiz_id( array(
		'course_id' => $course_id,
		'quiz_id'   => $quiz_id,
		'per_page'  => 1,
	));
	if ( $academy_current_attempt ) {
		$academy_remaining_seconds = \AcademyQuizzes\Helper::get_quiz_remaining_seconds( $course_id, $quiz_id, current( $academy_current_attempt )->attempt_id );
	}
}

?>
<div class="academy-lesson-quiz__header">
	<div class="academy-quiz-head-item academy-quiz-head-item--question">

		<?php
			echo esc_html__( 'Question No : ', 'academy' );

		if ( ! $academy_is_hide_question_number ) {
			echo '<span id="academy-quiz-question-number">' . esc_html( $question_count ) . '</span>/' . count( $academy_questions_with_options );
		} else {
			echo esc_html__( 'Hidden', 'academy' );
		}
		?>

	</div>
	<div class="academy-quiz-head-item academy-quiz-head-item--attempts">

		<?php
			echo esc_html__( 'Total Attempted : ', 'academy' );
			echo esc_html( $academy_total_attempt . '/' . $academy_max_attempt );
		?>

	</div>
	<div class="academy-quiz-head-item academy-quiz-head-item--time">

		<?php if ( 0 === $academy_is_quiz_time_enabled ) : ?>

			<span class="academy-quiz-time-no-limit">
				<?php esc_html_e( 'No time limit', 'academy' ); ?>
			</span>

		<?php else : ?>

			<span class="academy-quiz-timer">
				<?php esc_html_e( 'Time Remaining', 'academy' ); ?>
				<span id="academy_quiz_timer" data-time="<?php echo esc_attr( $academy_quiz['settings']['quiz_time'] ); ?>" data-unit="<?php echo esc_attr( $academy_quiz['settings']['quiz_time_unit'] ); ?>"<?php echo null !== $academy_remaining_seconds ? ' data-remaining="' . esc_attr( $academy_remaining_seconds ) . '"' : ''; ?>>00:00</span>
			</span>

		<?php endif; ?>

	</div>
</div>
