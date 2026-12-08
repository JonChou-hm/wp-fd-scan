<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! is_user_logged_in() ) {
	\Academy\Helper::get_template( 'curriculums/partial/login-alert.php', array( 'message' => 'Login Required To Unlock Quiz Features' ) );
	return;
}

// Only the latest attempt decides which screen to show.
$academy_attempts = \AcademyQuizzes\Classes\Query::get_quiz_attempt_details_by_quiz_id( array(
	'course_id' => $course_id,
	'quiz_id' => $quiz_id,
	'per_page' => 1,
));

$academy_is_retry_mode_enabled = false;
$academy_default_template_path = 'curriculums/quiz/quiz-start-before-attempt.php';
$academy_default_template_args = array(
	'course_id' => $course_id,
	'quiz_id' => $quiz_id,
);

if ( $academy_attempts && count( $academy_attempts ) ) {
	$academy_last_attempt            = ( ! empty( $academy_attempts ) ) ? current( $academy_attempts ) : '';
	$academy_last_attempt_status     = ( ! empty( $academy_last_attempt ) ) ? $academy_last_attempt->attempt_status : '';
	$academy_last_attempt_id         = ( ! empty( $academy_last_attempt ) ) ? $academy_last_attempt->attempt_id : 0;
	$academy_is_already_attempt      = \AcademyQuizzes\Classes\Query::get_total_pending_attempt_by_attempt_id( $academy_last_attempt_id );
	$academy_is_time_expired         = \AcademyQuizzes\Helper::check_if_quiz_time_is_expired_by_quiz_id_and_attempt_id( $course_id, $quiz_id, $academy_last_attempt_id );
	$academy_layout                  = get_post_meta( $quiz_id, 'academy_quiz_questions_layout', true );
	$academy_layout                  = $academy_layout ? $academy_layout : 'single';

	if ( 'pending' === $academy_last_attempt_status && ! $academy_is_already_attempt ) {
		if ( ! $academy_is_time_expired ) {
			if ( 'single' === $academy_layout ) {
				$academy_default_template_path = 'curriculums/quiz/single-question-form.php';
			} else {
				$academy_default_template_path = 'curriculums/quiz/all-question-form.php';
			}
			$academy_default_template_args = wp_parse_args( array( 'last_attempt' => $academy_last_attempt ), $academy_default_template_args );

		} else {
			$academy_quiz_attempt_data = array(
				'course_id'                => $course_id,
				'quiz_id'                  => $quiz_id,
				'attempt_id'               => $academy_last_attempt_id,
				'total_questions'          => 0,
				'total_answered_questions' => 0,
				'total_marks'              => 0,
				'earned_marks'             => 0,
				'attempt_status'           => 'time expired',
			);
			\AcademyQuizzes\Classes\Query::quiz_attempt_insert( $academy_quiz_attempt_data );
			$academy_default_template_path = 'curriculums/quiz/time-expired.php';
		}//end if
	} else {
		$academy_default_template_path = 'curriculums/quiz/attempts/results.php';
	}//end if
}//end if

echo '<div class="academy-lessons-content__quiz">';
\Academy\Helper::get_template( $academy_default_template_path, $academy_default_template_args );
echo '</div>';
