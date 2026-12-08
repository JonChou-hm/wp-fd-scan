<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// "Successful" attempts are the finished ones; pending ones count too when the
// quiz waits on manual review (same rule as Helper::get_successful_attempts_from_attempts()).
$attempt_scope           = array(
	'course_id' => $course_id,
	'quiz_id' => $quiz_id,
);
$successful_scope        = $attempt_scope + array(
	'exclude_status' => \AcademyQuizzes\Classes\Query::is_required_manually_reviewed( $quiz_id ) ? '' : 'pending',
);
$attempts_per_page       = 10;
$successful_total        = \AcademyQuizzes\Classes\Query::get_total_quiz_attempts_by_quiz_id( $successful_scope );
$attempts_total_pages    = max( 1, (int) ceil( $successful_total / $attempts_per_page ) );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page number for the learner's own attempt list.
$attempts_page           = isset( $_GET['quiz_attempts_page'] ) ? min( $attempts_total_pages, max( 1, absint( $_GET['quiz_attempts_page'] ) ) ) : 1;
$successful_attempts     = \AcademyQuizzes\Classes\Query::get_quiz_attempt_details_by_quiz_id( $successful_scope + array(
	'per_page' => $attempts_per_page,
	'offset' => ( $attempts_page - 1 ) * $attempts_per_page,
) );
$total_attempt           = \AcademyQuizzes\Classes\Query::get_total_quiz_attempts_by_quiz_id( $attempt_scope );
$quiz                    = \AcademyQuizzes\Helper::render_quiz_by_course_and_quiz_id( $course_id, $quiz_id );
$max_attempt             = in_array( $quiz['settings']['quiz_feedback_mode'], array( 'retry', 'resume' ), true ) ? $quiz['settings']['quiz_max_attempts_allowed'] : 1;
$quiz_time               = $quiz['settings']['quiz_time'];
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Learner's own result link. The included attempt.php scopes the row to the current user (owner / instructor / admin) before rendering anything.
$attempt_id = isset( $_GET['attempt_id'] ) ? (int) sanitize_text_field( wp_unslash( $_GET['attempt_id'] ) ) : 0;

if ( $attempt_id ) {
	\Academy\Helper::get_template( 'curriculums/quiz/attempts/attempt.php',
		array(
			'course_id' => $course_id,
			'quiz_id' => $quiz_id,
		)
	);
	return;
}

?>

<div class="academy-lesson-quiz-attempts">
	<div class="academy-lesson-quiz__result-details">
		<div class="academy-quiz-result">
			<h3 class='academy-quiz-heading'><?php echo esc_html__( 'Quiz', 'academy' ); ?></h3>
			<div class='academy-quiz-result__details'>
				<p>
					<span>
						<?php echo esc_html__( 'Total Question : ', 'academy' ); ?>
					</span>
					<span>
						<?php echo esc_html( count( $quiz['questions'] ) ); ?>
					</span>
				</p>
				<p>
					<span>
						<?php echo esc_html__( 'Quiz Time : ', 'academy' ); ?>
					</span>
					<span>
						<?php if ( 0 === $quiz_time ) : ?>
							<span class="academy-quiz-time-no-limit">
								<?php echo esc_html__( 'No Time Limit ', 'academy' ); ?>
							</span>
						<?php endif; ?>
					</span>
				</p>
				<p>
					<span>
						<?php echo esc_html__( 'Total Attempted : ', 'academy' ); ?>
					</span>
					<span>
						<?php echo esc_html( $successful_total ); ?>
					</span>
				</p>
				<p>
					<span>
						<?php echo esc_html__( 'Passing Grade : ', 'academy' ); ?>
					</span>
					<span>
						<?php echo esc_html( $quiz['settings']['quiz_passing_grade'] . '%' ); ?>
					</span>
				</p>
			</div>


			<div class="academy-quiz-table-wrapper">
				<div class="academy-list-wrap academy-dashboard__content">
					<div class="academy-table academy-table--quiz-result ">
						<div class="academy-table__container">
							<div class="academy-table__table academy-table--has-slider">
								<div class="academy-table__head">
									<div class="academy-table__head-row">
										<div class="academy-table__row-cell academy-table__header-row-cell">
											<?php echo esc_html__( 'Date', 'academy' ); ?>
										</div>
										<div class="academy-table__row-cell academy-table__header-row-cell">
											<?php echo esc_html__( 'Questions', 'academy' ); ?>
										</div>
										<div class="academy-table__row-cell academy-table__header-row-cell">
											<?php echo esc_html__( 'Marks', 'academy' ); ?>
										</div>
										<div class="academy-table__row-cell academy-table__header-row-cell">
											<?php echo esc_html__( 'Answers', 'academy' ); ?>
										</div>
										<div class="academy-table__row-cell academy-table__header-row-cell">
											<?php echo esc_html__( 'Result', 'academy' ); ?>
										</div>
										<div class="academy-table__row-cell academy-table__header-row-cell">
											<?php echo esc_html__( 'Details', 'academy' ); ?>
										</div>
									</div>
								</div>
								<div class="academy-table__body">
									<?php foreach ( $successful_attempts as $successful_attempt ) : ?>
										<div class="academy-table__body-row">
										<div class="academy-table__row-cell academy-table__row-cell__quiz-date">
											<?php
												$attempt_date = new DateTime( $successful_attempt->attempt_started_at );
											?>
											<p>
												<?php echo esc_html( $attempt_date->format( 'F jS, Y' ) ); ?>
											</p>
											<p>
												<?php echo esc_html( $attempt_date->format( 'h:i:s A' ) ); ?>
											</p>
										</div>
											<div class="academy-table__row-cell">
												<div>
													<p>
														<span><?php echo esc_html__( 'Total : ', 'academy' ); ?></span>
														<span><?php echo esc_html( $successful_attempt->total_questions ); ?></span>
													</p>
													<p>
														<span><?php echo esc_html__( 'Answered : ', 'academy' ); ?></span>
														<span><?php echo esc_html( $successful_attempt->total_answered_questions ); ?></span>
													</p>
												</div>
											</div>
											<div class="academy-table__row-cell">
												<div>
													<p>
														<span> <?php echo esc_html__( 'Total : ', 'academy' ); ?> </span>
														<span><?php echo esc_html( $successful_attempt->total_marks ); ?></span>
													</p>
													<p>
														<span><?php echo esc_html__( 'Earned : ', 'academy' ); ?></span>
														<span><?php echo esc_html( $successful_attempt->earned_marks ); ?></span>
													</p>
												</div>
											</div>
											<div class="academy-table__row-cell">
												<div>
													<p>
														<span><?php echo esc_html__( 'Correct : ', 'academy' ); ?> </span>
														<span><?php echo esc_html( $successful_attempt->total_correct_answer ); ?></span>
													</p>
													<p>
														<span><?php echo esc_html__( 'Incorrect : ', 'academy' ); ?></span>
														<span><?php echo esc_html( $successful_attempt->total_answered_questions - $successful_attempt->total_correct_answer ); ?></span>
													</p>
												</div>
											</div>
											<div class="academy-table__row-cell">
												<span class="academy-<?php echo esc_attr( $successful_attempt->attempt_status ); ?>">
													<?php echo esc_html( $successful_attempt->attempt_status ); ?>
												</span>
											</div>
											<div class="academy-table__row-cell">
												<a href="<?php echo esc_url( add_query_arg( array( 'attempt_id' => $successful_attempt->attempt_id ) ) ); ?>">
													<button type="button" class="academy-btn academy-btn--md academy-btn--preset-light-purple academy-btn--border-purple academy-btn--border-rounded">
														<?php echo esc_html__( 'Details', 'academy' ); ?>
													</button>
												</a>
											</div>
										</div>
									<?php endforeach; ?>
								</div>
							</div>
							<?php if ( $attempts_total_pages > 1 ) : ?>
								<div class="academy-table__footer">
									<div class="academy-pagination">
										<ul class="academy-pagination-list">
											<?php for ( $page_number = 1; $page_number <= $attempts_total_pages; $page_number++ ) : ?>
												<li class="academy-pagination-list__item<?php echo $page_number === $attempts_page ? ' academy-pagination-list__item-active' : ''; ?>">
													<?php if ( $page_number === $attempts_page ) : ?>
														<span aria-current="page"><?php echo esc_html( $page_number ); ?></span>
													<?php else : ?>
														<a href="<?php echo esc_url( add_query_arg( 'quiz_attempts_page', $page_number, remove_query_arg( 'attempt_id' ) ) ); ?>"><?php echo esc_html( $page_number ); ?></a>
													<?php endif; ?>
												</li>
											<?php endfor; ?>
										</ul>
									</div>
								</div>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>

			<?php

			if ( 0 === $max_attempt || $total_attempt < $max_attempt ) {
				\Academy\Helper::get_template( 'curriculums/quiz/start.php', array(
					'quiz_id' => $quiz_id,
					'label'   => __( 'Retry Quiz', 'academy' ),
				) );
			}
			?>

		</div>
	</div>
</div>
