<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Classic attempt answers (Focus Mode off): the answers grouped into
 * Correct / Incorrect / Pending / Skipped accordions of answer cards, then
 * the instructor's feedback. Same markup as the React view
 * (QuizContent/component/attempt-modal/classic/answers-table.js).
 *
 * @var array  $answers             Rows from get_quiz_attempt_answer_details_by_attempt_id(), in quiz order.
 * @var bool   $explanation_enabled
 * @var string $instructor_feedback
 */

$groups = array(
	'correct'   => array(),
	'incorrect' => array(),
	'pending'   => array(),
	'skipped'   => array(),
);
foreach ( $answers as $answer ) {
	$groups[ \AcademyQuizzes\Helper::get_attempt_answer_status( $answer ) ][] = $answer;
}

$group_labels  = array(
	'correct'   => __( 'Correct Answers', 'academy' ),
	'incorrect' => __( 'Incorrect Answers', 'academy' ),
	'pending'   => __( 'Pending Answers', 'academy' ),
	'skipped'   => __( 'Skipped Questions', 'academy' ),
);
$status_labels = array(
	'correct'   => __( 'Correct', 'academy' ),
	'incorrect' => __( 'Incorrect', 'academy' ),
	'pending'   => __( 'Pending', 'academy' ),
	'skipped'   => __( 'Skipped', 'academy' ),
);

$read_more = array( '\AcademyQuizzes\Helper', 'render_attempt_read_more' );
?>
<div class="academy-classic-quiz-attempt-answer-details">
	<h3 class="academy-classic-quiz-attempt-entry-title">
		<?php esc_html_e( 'Attempt Answers Details', 'academy' ); ?>
	</h3>
	<div class="academy-classic-answer-cards">
		<?php foreach ( $groups as $type => $group_answers ) : ?>
			<?php
			if ( empty( $group_answers ) ) {
				continue;
			}
			?>
			<details class="academy-classic-answer-accordion academy-classic-answer-accordion--<?php echo esc_attr( $type ); ?>"<?php echo 'correct' === $type ? ' open' : ''; ?>>
				<summary class="academy-classic-answer-accordion__summary">
					<div class="academy-classic-answer-accordion__title-wrapper">
						<span class="academy-classic-answer-accordion__count"><?php echo esc_html( count( $group_answers ) ); ?></span>
						<span class="academy-classic-answer-accordion__title"><?php echo esc_html( $group_labels[ $type ] ); ?></span>
					</div>
				</summary>
				<div class="academy-classic-answer-accordion__content">
					<div class="academy-classic-answer-cards__segmented-cards">
						<?php
						foreach ( $group_answers as $answer ) :
							$show_full = ! empty( $answer->academy_quiz_show_full_answer_content );
							?>
							<div class="academy-classic-answer-card academy-classic-answer-card--<?php echo esc_attr( $type ); ?>">
								<div class="academy-classic-answer-card__header">
									<div class="academy-classic-answer-card__question-type">
										<?php echo esc_html( \AcademyQuizzes\Helper::get_quiz_type_label( $answer->question_type ) ); ?>
									</div>
									<div class="academy-classic-answer-card__status">
										<span class="academy-classic-answer-card__status-<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $status_labels[ $type ] ); ?></span>
									</div>
								</div>

								<div class="academy-classic-answer-card__body">
									<div class="academy-classic-answer-card__section">
										<div class="academy-classic-answer-card__label"><?php esc_html_e( 'Question', 'academy' ); ?></div>
										<div class="academy-classic-answer-card__content">
											<?php echo call_user_func( $read_more, $answer->question_title, 30, $show_full ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by render_attempt_read_more(). ?>
										</div>
									</div>

									<?php
									foreach ( array(
										__( 'Correct Answer', 'academy' ) => $answer->correct_answer,
										__( 'Given Answer', 'academy' )   => $answer->given_answer,
									) as $label => $value ) :
										?>
										<div class="academy-classic-answer-card__section">
											<div class="academy-classic-answer-card__label"><?php echo esc_html( $label ); ?></div>
											<div class="academy-classic-answer-card__answers">
												<?php foreach ( \AcademyQuizzes\Helper::get_attempt_answer_items( $value ) as $item ) : ?>
													<div class="academy-classic-answer-card__answer-item">
														<?php if ( $item['image_url'] ) : ?>
															<?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?>
															<img width="50" src="<?php echo esc_url( $item['image_url'] ); ?>" alt="" />
														<?php endif; ?>
														<div class="academy-flex">
															<?php echo call_user_func( $read_more, $item['title'], 40, $show_full ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by render_attempt_read_more(). ?>
														</div>
													</div>
												<?php endforeach; ?>
											</div>
										</div>
									<?php endforeach; ?>

									<?php if ( $explanation_enabled && '' !== trim( wp_strip_all_tags( (string) $answer->question_explanation ) ) ) : ?>
										<div class="academy-classic-answer-card__section academy-classic-answer-card__section--explanation">
											<div class="academy-classic-answer-card__label"><?php esc_html_e( 'Explanation', 'academy' ); ?></div>
											<div class="academy-classic-answer-card__content academy-classic-answer-card__content--explanation">
												<?php echo call_user_func( $read_more, $answer->question_explanation, 30, $show_full ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by render_attempt_read_more(). ?>
											</div>
										</div>
									<?php endif; ?>

									<?php if ( ! empty( $answer->ai_feedback ) ) : ?>
										<div class="academy-classic-answer-card__section academy-classic-answer-card__section--ai-feedback">
											<div class="academy-classic-answer-card__label"><?php esc_html_e( 'AI Feedback', 'academy' ); ?></div>
											<div class="academy-classic-answer-card__content academy-classic-answer-card__content--ai-feedback">
												<?php echo call_user_func( $read_more, $answer->ai_feedback, 30, $show_full ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by render_attempt_read_more(). ?>
											</div>
										</div>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</details>
		<?php endforeach; ?>
	</div>
</div>
<div class="academy-classic-quiz-attempt-feedback">
	<h3 class="academy-classic-quiz-attempt-entry-title">
		<?php esc_html_e( 'Instructor Feedback', 'academy' ); ?>
	</h3>
	<div class="academy-classic-quiz-attempt-feedback__message">
		<?php
		if ( '' !== trim( wp_strip_all_tags( (string) $instructor_feedback ) ) ) {
			echo wp_kses_post( $instructor_feedback );
		} else {
			esc_html_e( 'No Feedback given', 'academy' );
		}
		?>
	</div>
</div>
