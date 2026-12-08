<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only link from the learner's own results page; access is scoped by ownership check below.
$academy_attempt_id   = isset( $_GET['attempt_id'] ) ? (int) sanitize_text_field( wp_unslash( $_GET['attempt_id'] ) ) : 0;
$academy_quiz_attempt = $academy_attempt_id ? \AcademyQuizzes\Classes\Query::get_quiz_attempt( $academy_attempt_id ) : null;

if ( ! $academy_quiz_attempt ) {
	\Academy\Helper::get_template( 'curriculums/not-found.php' );
	return;
}

// Only the learner who took the attempt, the course instructor, or an admin
// may see the answers and feedback. Any other user — including other
// enrolled students — is denied even if they guess the attempt_id.
$academy_current_user_id = get_current_user_id();
$academy_is_owner        = $academy_current_user_id && (int) $academy_quiz_attempt->user_id === (int) $academy_current_user_id;
$academy_is_privileged   = current_user_can( 'manage_options' ) || (
	current_user_can( 'manage_academy_instructor' ) &&
	\Academy\Helper::is_instructor_of_this_course( $academy_current_user_id, (int) $academy_quiz_attempt->course_id )
);

if ( ! $academy_is_owner && ! $academy_is_privileged ) {
	\Academy\Helper::get_template( 'curriculums/not-found.php' );
	return;
}

$academy_quiz_id       = (int) $academy_quiz_attempt->quiz_id;
$academy_quiz_settings = \AcademyQuizzes\Classes\Query::get_question_settings_by_quiz_id( $academy_quiz_id );
$academy_attempt_info  = json_decode( (string) $academy_quiz_attempt->attempt_info, true );
// Some attempts store the info JSON-encoded twice.
if ( is_string( $academy_attempt_info ) ) {
	$academy_attempt_info = json_decode( $academy_attempt_info, true );
}
$academy_attempt_info = is_array( $academy_attempt_info ) ? $academy_attempt_info : array();

// Answers in the quiz's own question order (the builder order; a random
// quiz has no fixed order, so it uses the builder order too).
$academy_answers        = array_values( \AcademyQuizzes\Helper::get_quiz_attempt_answer_details_by_attempt_id( $academy_attempt_id ) );
$academy_question_order = array_map(
	static function ( $question ) {
		return (int) $question->question_id;
	},
	\AcademyQuizzes\Classes\Query::get_questions_by_quid_id(
		$academy_quiz_id,
		'DESC' === $academy_quiz_settings['quiz_questions_order'] ? 'DESC' : 'ASC'
	)
);
$academy_question_position = array_flip( $academy_question_order );
usort(
	$academy_answers,
	static function ( $a, $b ) use ( $academy_question_position ) {
		$pos_a = isset( $academy_question_position[ (int) $a->question_id ] ) ? $academy_question_position[ (int) $a->question_id ] : PHP_INT_MAX;
		$pos_b = isset( $academy_question_position[ (int) $b->question_id ] ) ? $academy_question_position[ (int) $b->question_id ] : PHP_INT_MAX;
		return $pos_a <=> $pos_b;
	}
);

// This attempt's own grade (Grade Book), the same one the React view shows.
$academy_attempt_scope = array(
	'quiz_id'   => $academy_quiz_id,
	'course_id' => (int) $academy_quiz_attempt->course_id,
	'user_id'   => (int) $academy_quiz_attempt->user_id,
);
$academy_graded_rows   = apply_filters( 'academy_quizzes/api/quiz_attempts_rows', array( clone $academy_quiz_attempt ), $academy_attempt_scope );
$academy_attempt_grade = ! empty( $academy_graded_rows ) && isset( current( $academy_graded_rows )->attempt_grade ) ? (array) current( $academy_graded_rows )->attempt_grade : null;

// Retake, for the learner on their own attempt, under the same max-attempts
// rule as the results page.
$academy_can_retake = false;
if ( $academy_is_owner ) {
	$academy_max_attempt   = in_array( $academy_quiz_settings['quiz_feedback_mode'], array( 'retry', 'resume' ), true ) ? (int) $academy_quiz_settings['quiz_max_attempts_allowed'] : 1;
	$academy_total_attempt = (int) \AcademyQuizzes\Classes\Query::get_total_quiz_attempts_by_quiz_id( array(
		'course_id' => (int) $academy_quiz_attempt->course_id,
		'quiz_id'   => $academy_quiz_id,
	) );
	$academy_can_retake    = 0 === $academy_max_attempt || $academy_total_attempt < $academy_max_attempt;
}

$academy_back_link = \Academy\Helper::get_topic_play_link( array(
	'type' => 'quiz',
	'slug' => get_query_var( 'name' ),
) );

$academy_view_args = array(
	'quiz_attempt'        => $academy_quiz_attempt,
	'attempt_info'        => $academy_attempt_info,
	'answers'             => $academy_answers,
	'settings'            => $academy_quiz_settings,
	'explanation_enabled' => ! empty( $academy_quiz_settings['quiz_explanation_enabled'] ),
	'instructor_feedback' => isset( $academy_attempt_info['instructor_feedback'] ) ? $academy_attempt_info['instructor_feedback'] : '',
	'back_link'           => $academy_back_link,
);

?>
<div class="academy-quiz-attempt-content__wrapper">
	<?php
	// The quiz's Focus Mode setting picks the view, as in the React learn
	// page: the review (attempt-modal/AttemptReview.js) or the classic one
	// (attempt-modal/classic/AttemptDetails.js).
	if ( ! empty( $academy_quiz_settings['quiz_focus_mode'] ) ) {
		\Academy\Helper::get_template( 'curriculums/quiz/attempts/attempt/review.php', $academy_view_args + array(
			'quiz_title'    => get_the_title( $academy_quiz_id ),
			'attempt_grade' => $academy_attempt_grade,
			'can_retake'    => $academy_can_retake,
		) );
	} else {
		// The classic view's Final Grade is the student's current grade
		// (the grade book's `grade_details`), so — like the React view,
		// which only gets it on the newest attempt — show it on the
		// latest attempt only.
		$academy_latest_attempt = \AcademyQuizzes\Classes\Query::get_quiz_attempt_details_by_quiz_id( $academy_attempt_scope + array( 'per_page' => 1 ) );
		$academy_grade_details  = null;
		if ( ! empty( $academy_latest_attempt ) && (int) current( $academy_latest_attempt )->attempt_id === $academy_attempt_id ) {
			$academy_latest_rows = apply_filters( 'academy_quizzes/api/before_quiz_attempts', array( clone $academy_quiz_attempt ) );
			if ( ! empty( $academy_latest_rows ) && ! empty( current( $academy_latest_rows )->grade_details ) ) {
				$academy_grade_details = current( $academy_latest_rows )->grade_details;
			}
		}

		?>
		<div class="academy-classic-quiz-attempt-page">
			<?php
			\Academy\Helper::get_template( 'curriculums/quiz/attempts/attempt/overview.php', $academy_view_args + array(
				'grade_details' => $academy_grade_details,
			) );
			\Academy\Helper::get_template( 'curriculums/quiz/attempts/attempt/answer-details.php', $academy_view_args );
			?>
		</div>
		<?php
	}//end if
	?>
</div>
