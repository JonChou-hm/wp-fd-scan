<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_quiz = \AcademyQuizzes\Helper::render_quiz_by_course_and_quiz_id( $course_id, $quiz_id );
$academy_questions_with_options = \AcademyQuizzes\Helper::get_questions_with_options_from_quiz_array( $academy_quiz );
$academy_layout = isset( $academy_quiz['settings']['quiz_questions_layout'] ) ? $academy_quiz['settings']['quiz_questions_layout'] : 'single';
?>

<form id="academy_quiz_player" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method='post'>
	<?php wp_nonce_field( 'academy_nonce', 'security' ); ?>
	<input type="hidden" name="action" value="academy_quizzes_submit_quiz" />
	<input type="hidden" name="course_id" value="<?php echo esc_attr( $course_id ); ?>" />
	<input type="hidden" name="quiz_id" value="<?php echo esc_attr( $quiz_id ); ?>" />
	<?php // Submitted even when every question is skipped (no attempt[...] inputs get posted then). ?>
	<input type="hidden" name="attempt_id" value="<?php echo esc_attr( ! empty( $last_attempt ) ? $last_attempt->attempt_id : 0 ); ?>" />
	<div class="academy-lesson-quiz">
		<div class="academy-lesson-quiz__inner" data-quiz-layout="<?php echo esc_attr( $academy_layout ); ?>">
			<?php
			// Render the header (question number, attempts, timer) once, outside the
			// question wrappers: it carries unique IDs the JS timer and question
			// counter target, and a copy per question left every copy but the first
			// stuck on 00:00.
			if ( ! empty( $academy_questions_with_options ) ) {
				\Academy\Helper::get_template( 'curriculums/quiz/questions/question-top.php', array(
					'quiz_id'        => $quiz_id,
					'course_id'      => $course_id,
					'question_count' => 1,
				) );
			}
			$academy_question_count = 0;
			foreach ( $academy_questions_with_options as $academy_question_with_option ) :
				++$academy_question_count;
				$academy_question_type   = $academy_question_with_option['question']->question_type;
				$academy_answer_settings = json_decode( $academy_question_with_option['question']->question_settings );
				$academy_is_required = $academy_answer_settings->answer_required ?? false;
				?>

					<div 
						class="academy-quiz-single-question__wrapper  academy-quiz-question academy-quiz-question-no-<?php echo esc_html( $academy_question_count ); ?>"
						id="academy-quiz-question-no-<?php echo esc_html( $academy_question_count ); ?>"
						data-answer-required="<?php echo ( $academy_is_required ) ? 'true' : 'false'; ?>"
						style="display: <?php echo esc_attr( ( 0 === $academy_question_count ? 'block' : 'none' ) ); ?>;"
					>
						<span class="academy-quiz-question__type academy-quiz-<?php echo esc_attr( $academy_question_with_option['question']->question_type ); ?> academy-quiz-ans-required_<?php echo ( $academy_is_required ) ? 'true' : 'false'; ?>" id="academy-quiz-ans-required_<?php echo ( $academy_is_required ) ? 'true' : 'false'; ?>"></span>

					<?php
						$academy_template_paths = array( 'curriculums/quiz/question-body.php' );
						$academy_template_args  = array(
							'quiz_id'           => $quiz_id,
							'course_id'         => $course_id,
							'question_count'    => $academy_question_count,
							'question_with_option' => $academy_question_with_option,
							'last_attempt' => $last_attempt,
							'is_required' => $academy_is_required,
						);
						// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
						foreach ( $academy_template_paths as $path ) {
							\Academy\Helper::get_template( $path, $academy_template_args );
						}
						?>

					</div>

					<?php
					endforeach;
					\Academy\Helper::get_template( 'curriculums/quiz/single-form-control.php' );
			?>
		</div>
	</div>
</form>
