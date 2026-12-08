<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_total_attempt = \AcademyQuizzes\Classes\Query::get_total_quiz_attempts_by_quiz_id( array(
	'course_id' => $course_id,
	'quiz_id' => $quiz_id,
));
$academy_quiz           = \AcademyQuizzes\Helper::render_quiz_by_course_and_quiz_id( $course_id, $quiz_id );
$academy_max_attempt    = in_array( $academy_quiz['settings']['quiz_feedback_mode'], array( 'retry', 'resume' ), true ) ? $academy_quiz['settings']['quiz_max_attempts_allowed'] : 1;

?>

<div class="academy-lesson-quiz-start">
	<div class="academy-lesson-quiz__start">
		<div class="academy-quiz-start">
			<div class="academy-quiz-start__top">
				<h5>
					<?php echo esc_html__( 'Quiz', 'academy' ); ?>
				</h5>
				<h3>
					<?php echo esc_html( $academy_quiz['title'] ); ?>
				</h3>
				<?php if ( ! empty( $academy_quiz['content'] ) ) : ?>
					<p>
						<?php echo esc_html__( 'Description: ', 'academy' ); ?>
						<?php echo esc_html( $academy_quiz['content'] ); ?>
					</p>
				<?php endif; ?>
			</div>
			<div class="academy-quiz-start__body">
				<div class="academy-quiz-start__details">
					<p>
						<span>
							<?php echo esc_html__( 'Questions : ', 'academy' ); ?>
						</span>
						<span>
							<?php echo esc_html( count( $academy_quiz['questions'] ) ); ?>
						</span>
					</p>
					<p>
						<span>
							<?php echo esc_html__( 'Total Attempted : ', 'academy' ); ?>
						</span>
						<span>
							<?php echo esc_html( $academy_total_attempt . '/' . $academy_max_attempt ); ?>
						</span>
					</p>
					<p>
						<span>
							<?php echo esc_html__( 'Passing Grade : ', 'academy' ); ?>
						</span>
						<span>
							<?php echo esc_html( $academy_quiz['settings']['quiz_passing_grade'] . '%' ); ?>
						</span>
					</p>
				</div>
				<div class="academy-quiz-start__buttons">
					<?php
						\Academy\Helper::get_template( 'curriculums/quiz/start.php', array( 'quiz_id' => $quiz_id ) );
					?>
				</div>
			</div>
		</div>
	</div>
</div>
