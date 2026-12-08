<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Focus Mode attempt review, the PHP render of the React learn page's
 * AttemptReview.js (same markup, shares its review.scss): a score summary,
 * status counts, the answers as expandable rows filtered by status tabs,
 * a question navigator and the instructor's feedback. The tabs, rows and
 * navigator are wired up by utils/phpQuizAttemptReview.js.
 *
 * @var object $quiz_attempt
 * @var array  $attempt_info
 * @var array  $answers             Rows from get_quiz_attempt_answer_details_by_attempt_id(), in quiz order.
 * @var array  $settings            Quiz settings.
 * @var bool   $explanation_enabled
 * @var string $instructor_feedback
 * @var string $back_link           The quiz's attempts list.
 * @var string $quiz_title
 * @var array  $attempt_grade       Grade book grade of this attempt, or null.
 * @var bool   $can_retake
 */

use AcademyQuizzes\Helper as QuizHelper;

$status_order  = array( 'correct', 'incorrect', 'pending', 'skipped' );
$status_labels = array(
	'correct'   => __( 'Correct', 'academy' ),
	'incorrect' => __( 'Incorrect', 'academy' ),
	'pending'   => __( 'In review', 'academy' ),
	'skipped'   => __( 'Skipped', 'academy' ),
);
$tab_labels    = array(
	'all'       => __( 'All', 'academy' ),
	'correct'   => __( 'Correct', 'academy' ),
	'incorrect' => __( 'Incorrect', 'academy' ),
	'pending'   => __( 'Pending review', 'academy' ),
	'skipped'   => __( 'Skipped', 'academy' ),
);

$status_icons = array(
	'correct'   => '<path d="M20 6 9 17l-5-5" />',
	'incorrect' => '<path d="M18 6 6 18M6 6l12 12" />',
	'pending'   => '<circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" />',
	'skipped'   => '<path d="M5 12h14" />',
);
$icon         = static function ( $status, $size = 18 ) use ( $status_icons ) {
	$paths = isset( $status_icons[ $status ] ) ? $status_icons[ $status ] : $status_icons['skipped'];
	return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
};
$chevron      = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6" /></svg>';

// Plain one-line version of an answer, for the collapsed row.
$answer_text = static function ( $items ) {
	$texts = array();
	foreach ( $items as $item ) {
		$text = trim( html_entity_decode( wp_strip_all_tags( $item['title'] ), ENT_QUOTES, 'UTF-8' ) );
		if ( '' !== $text ) {
			$texts[] = $text;
		}
	}
	return implode( ', ', $texts );
};

// The answers, numbered in quiz order.
$items  = array();
$counts = array_fill_keys( $status_order, 0 );
foreach ( array_values( $answers ) as $index => $answer ) {
	$status = QuizHelper::get_attempt_answer_status( $answer );
	++$counts[ $status ];
	$items[] = array(
		'answer'  => $answer,
		'number'  => $index + 1,
		'status'  => $status,
		'given'   => QuizHelper::get_attempt_answer_items( $answer->given_answer ),
		'correct' => QuizHelper::get_attempt_answer_items( $answer->correct_answer ),
		'earned'  => (float) ( isset( $answer->achieved_mark ) ? $answer->achieved_mark : 0 ),
		'total'   => (float) ( isset( $answer->question_score ) ? $answer->question_score : ( isset( $answer->question_mark ) ? $answer->question_mark : 0 ) ),
	);
}

// Open on what most needs a look: the wrong answers, if there are any; the
// first row shown starts open.
$active_filter = $counts['incorrect'] > 0 ? 'incorrect' : 'all';
$visible_count = 'all' === $active_filter ? count( $items ) : $counts[ $active_filter ];
$first_open    = null;
foreach ( $items as $item ) {
	if ( 'all' === $active_filter || $item['status'] === $active_filter ) {
		$first_open = $item['number'];
		break;
	}
}

// Score summary.
$total_marks   = (float) $quiz_attempt->total_marks;
$earned_marks  = (float) $quiz_attempt->earned_marks;
$percent       = $total_marks > 0 ? ( $earned_marks / $total_marks ) * 100 : 0;
$clamped       = min( max( $percent, 0 ), 100 );
$passing_grade = (int) $settings['quiz_passing_grade'];
$pass_marks    = round( ( $total_marks * $passing_grade ) / 100, 2 );
$attempt_status = (string) $quiz_attempt->attempt_status;
$is_passed     = 'passed' === $attempt_status;
$more_marks    = max( $pass_marks - $earned_marks, 0 );
$pending_marks = 0;
foreach ( $items as $item ) {
	if ( 'pending' === $item['status'] ) {
		$pending_marks += $item['total'];
	}
}
// What the answers still in review could add, never past the total.
$pending_share = $total_marks > 0 ? min( ( max( $pending_marks, 0 ) / $total_marks ) * 100, 100 - $clamped ) : 0;

// Time actually spent (excludes time away before a resume); older attempts
// only have start → end.
$time_seconds = isset( $attempt_info['time_spent_seconds'] ) ? (float) $attempt_info['time_spent_seconds'] : 0;
if ( $time_seconds <= 0 && ! empty( $quiz_attempt->attempt_ended_at ) && ! empty( $quiz_attempt->attempt_started_at ) ) {
	$time_seconds = strtotime( $quiz_attempt->attempt_ended_at ) - strtotime( $quiz_attempt->attempt_started_at );
}
$time_seconds = max( (int) $time_seconds, 0 );
$time_limit   = ! empty( $settings['quiz_time'] ) ? QuizHelper::quiz_time_to_seconds( $settings['quiz_time'], $settings['quiz_time_unit'] ) : 0;

$title_badge_icon = array(
	'pending'      => 'pending',
	'passed'       => 'correct',
	'failed'       => 'incorrect',
	'time expired' => 'incorrect',
);
$result_labels    = array(
	'pending'      => __( 'Result pending', 'academy' ),
	'passed'       => __( 'Passed', 'academy' ),
	'failed'       => __( 'Failed', 'academy' ),
	'time expired' => __( 'Time Expired', 'academy' ),
);
?>
<div class="academy-attempt-review" data-academy-attempt-review>
	<?php if ( $quiz_title ) : ?>
		<nav class="academy-attempt-review__breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'academy' ); ?>">
			<a class="academy-attempt-review__breadcrumb-link" href="<?php echo esc_url( $back_link ); ?>"><?php echo wp_kses_post( $quiz_title ); ?></a>
			<span class="academy-attempt-review__breadcrumb-sep" aria-hidden="true"><?php echo $chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
			<span aria-current="page"><?php esc_html_e( 'Attempt Details', 'academy' ); ?></span>
		</nav>
	<?php endif; ?>

	<div class="academy-attempt-review__title-row">
		<?php if ( $quiz_title ) : ?>
			<h1 class="academy-attempt-review__quiz-title"><?php echo wp_kses_post( $quiz_title ); ?></h1>
		<?php endif; ?>
		<span class="academy-attempt-review__badge academy-attempt-review__badge--lg academy-attempt-review__badge--<?php echo esc_attr( $attempt_status ); ?>">
			<?php echo $icon( isset( $title_badge_icon[ $attempt_status ] ) ? $title_badge_icon[ $attempt_status ] : '', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
			<?php echo esc_html( isset( $result_labels[ $attempt_status ] ) ? $result_labels[ $attempt_status ] : $attempt_status ); ?>
		</span>
		<?php if ( $can_retake ) : ?>
			<div class="academy-attempt-review__title-action">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'academy_nonce', 'security' ); ?>
					<input type="hidden" name="action" value="academy_quizzes_start_quiz" />
					<input type="hidden" name="quiz_id" value="<?php echo esc_attr( $quiz_attempt->quiz_id ); ?>" />
					<input type="hidden" name="course_id" value="<?php echo esc_attr( $quiz_attempt->course_id ); ?>" />
					<button type="submit" name="submit" class="academy-btn academy-btn--sm academy-btn--preset-purple">
						<span class="academy-icon academy-icon--refresh-cw"></span>
						<span class="academy-btn--label"><?php esc_html_e( 'Retake quiz', 'academy' ); ?></span>
					</button>
				</form>
			</div>
		<?php endif; ?>
	</div>

	<section class="academy-attempt-review__summary">
		<div class="academy-attempt-review__score-head">
			<div class="academy-attempt-review__score-value-wrap">
				<span class="academy-attempt-review__score-label"><?php esc_html_e( 'Your score', 'academy' ); ?></span>
				<div class="academy-attempt-review__score-value">
					<b><?php echo esc_html( QuizHelper::format_quiz_marks( $earned_marks ) ); ?></b>
					<span>
						<?php
						/* translators: %s: total marks */
						echo esc_html( sprintf( __( '/ %s marks', 'academy' ), QuizHelper::format_quiz_marks( $total_marks ) ) );
						?>
					</span>
					<span class="academy-attempt-review__score-pill"><?php echo esc_html( round( $clamped ) . '%' ); ?></span>
				</div>
			</div>
			<div class="academy-attempt-review__score-need">
				<?php if ( $is_passed ) : ?>
					<b class="is-correct"><?php esc_html_e( 'Passed', 'academy' ); ?></b>
				<?php else : ?>
					<span><?php esc_html_e( 'To pass', 'academy' ); ?></span>
					<b class="is-incorrect">
						<?php
						/* translators: %s: marks still needed to pass */
						echo esc_html( sprintf( __( '%s more marks', 'academy' ), QuizHelper::format_quiz_marks( $more_marks ) ) );
						?>
					</b>
				<?php endif; ?>
				<small>
					<?php
					/* translators: 1: marks to pass, 2: total marks, 3: passing percentage */
					echo esc_html( sprintf( __( 'Pass mark %1$s of %2$s (%3$d%%)', 'academy' ), QuizHelper::format_quiz_marks( $pass_marks ), QuizHelper::format_quiz_marks( $total_marks ), $passing_grade ) );
					?>
				</small>
			</div>
		</div>

		<div class="academy-attempt-review__bar">
			<span class="academy-attempt-review__bar-fill<?php echo $is_passed ? ' is-passed' : ''; ?>" style="width: <?php echo esc_attr( $clamped ); ?>%"></span>
			<?php if ( $pending_share > 0 ) : ?>
				<span class="academy-attempt-review__bar-pending" style="left: <?php echo esc_attr( $clamped ); ?>%; width: <?php echo esc_attr( $pending_share ); ?>%"></span>
			<?php endif; ?>
			<?php if ( $passing_grade > 0 ) : ?>
				<span class="academy-attempt-review__bar-pass" style="left: <?php echo esc_attr( min( $passing_grade, 100 ) ); ?>%">
					<span class="academy-attempt-review__bar-pass-tip">
						<?php
						/* translators: %s: marks to pass */
						echo esc_html( sprintf( __( 'Pass · %s', 'academy' ), QuizHelper::format_quiz_marks( $pass_marks ) ) );
						?>
					</span>
				</span>
			<?php endif; ?>
		</div>
		<div class="academy-attempt-review__bar-legend">
			<span>0</span>
			<span class="academy-attempt-review__bar-legend-you">
				<?php
				/* translators: %s: marks earned */
				echo esc_html( sprintf( __( 'You: %s', 'academy' ), QuizHelper::format_quiz_marks( $earned_marks ) ) );
				?>
			</span>
			<?php if ( $pending_marks > 0 ) : ?>
				<span class="academy-attempt-review__bar-legend-pending">
					<?php
					/* translators: %s: marks that may still be earned */
					echo esc_html( sprintf( __( 'Up to %s after review', 'academy' ), QuizHelper::format_quiz_marks( $pending_marks ) ) );
					?>
				</span>
			<?php endif; ?>
			<span class="academy-attempt-review__bar-legend-total"><?php echo esc_html( QuizHelper::format_quiz_marks( $total_marks ) ); ?></span>
		</div>

		<?php if ( ! empty( $attempt_grade ) ) : ?>
			<div class="academy-attempt-final-grade-wrap">
				<div class="academy-attempt-final-grade">
					<span class="academy-attempt-final-grade__label"><?php esc_html_e( 'Final Grade', 'academy' ); ?></span>
					<span class="academy-attempt-final-grade__color"<?php echo ! empty( $attempt_grade['grade_color'] ) ? ' style="background: ' . esc_attr( $attempt_grade['grade_color'] ) . '"' : ''; ?> aria-hidden="true"></span>
					<?php if ( ! empty( $attempt_grade['grade_name'] ) ) : ?>
						<span class="academy-attempt-final-grade__name"><?php echo esc_html( $attempt_grade['grade_name'] ); ?></span>
					<?php endif; ?>
					<span class="academy-attempt-final-grade__point">(<?php echo esc_html( isset( $attempt_grade['grade_point'] ) ? $attempt_grade['grade_point'] : '' ); ?>)</span>
				</div>
			</div>
		<?php endif; ?>
	</section>

	<div class="academy-attempt-review__stats">
		<?php foreach ( $status_order as $status ) : ?>
			<div class="academy-attempt-review__stat academy-attempt-review__stat--<?php echo esc_attr( $status ); ?>">
				<span class="academy-attempt-review__stat-icon"><?php echo $icon( $status, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
				<span class="academy-attempt-review__stat-text">
					<b class="academy-attempt-review__stat-count"><?php echo esc_html( $counts[ $status ] ); ?></b>
					<span class="academy-attempt-review__stat-label"><?php echo esc_html( $status_labels[ $status ] ); ?></span>
				</span>
			</div>
		<?php endforeach; ?>
		<div class="academy-attempt-review__stat academy-attempt-review__stat--time">
			<span class="academy-attempt-review__stat-icon"><?php echo $icon( 'pending', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
			<span class="academy-attempt-review__stat-text">
				<b class="academy-attempt-review__stat-count"><?php echo esc_html( $time_seconds > 0 ? QuizHelper::format_quiz_duration( $time_seconds ) : '–' ); ?></b>
				<span class="academy-attempt-review__stat-label">
					<?php
					if ( $time_limit ) {
						/* translators: %s: time limit */
						echo esc_html( sprintf( __( 'Time spent · of %s', 'academy' ), QuizHelper::format_quiz_duration( $time_limit ) ) );
					} else {
						esc_html_e( 'Time spent', 'academy' );
					}
					?>
				</span>
			</span>
		</div>
	</div>

	<div class="academy-attempt-review__grid">
		<section class="academy-attempt-review__panel">
			<div class="academy-attempt-review__panel-head">
				<span class="academy-attempt-review__panel-title"><?php esc_html_e( 'Answers', 'academy' ); ?></span>
				<div class="academy-attempt-review__panel-actions">
					<span class="academy-attempt-review__panel-sub" data-showing-template="<?php /* translators: 1: questions shown, 2: total questions */ echo esc_attr__( 'Showing %1$d of %2$d', 'academy' ); ?>">
						<?php
						/* translators: 1: questions shown, 2: total questions */
						echo esc_html( sprintf( __( 'Showing %1$d of %2$d', 'academy' ), $visible_count, count( $items ) ) );
						?>
					</span>
					<button type="button" class="academy-attempt-review__link" data-expand-all data-expand-label="<?php esc_attr_e( 'Expand all', 'academy' ); ?>" data-collapse-label="<?php esc_attr_e( 'Collapse all', 'academy' ); ?>"<?php echo $visible_count ? '' : ' hidden'; ?>>
						<?php 1 === $visible_count ? esc_html_e( 'Collapse all', 'academy' ) : esc_html_e( 'Expand all', 'academy' ); ?>
					</button>
				</div>
			</div>

			<div class="academy-attempt-review__tabs" role="tablist">
				<?php
				foreach ( $tab_labels as $tab => $tab_label ) :
					$is_active = $tab === $active_filter;
					?>
					<button type="button" role="tab" data-filter="<?php echo esc_attr( $tab ); ?>" aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>" class="academy-attempt-review__tab<?php echo $is_active ? ' is-active' : ''; ?>">
						<?php echo esc_html( $tab_label ); ?>
						<span class="academy-attempt-review__tab-count"><?php echo esc_html( 'all' === $tab ? count( $items ) : $counts[ $tab ] ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>

			<p class="academy-attempt-review__empty" data-empty<?php echo $visible_count ? ' hidden' : ''; ?>><?php esc_html_e( 'No questions to show.', 'academy' ); ?></p>

			<div class="academy-attempt-review__rows">
				<?php
				foreach ( $items as $item ) :
					$answer       = $item['answer'];
					$status       = $item['status'];
					$is_visible   = 'all' === $active_filter || $status === $active_filter;
					$is_open      = $item['number'] === $first_open;
					$given_text   = $answer_text( $item['given'] );
					$correct_text = $answer_text( $item['correct'] );
					$has_score    = isset( $answer->question_score );
					?>
					<div class="academy-attempt-review__row academy-attempt-review__row--<?php echo esc_attr( $status ); ?><?php echo $is_open ? ' is-open' : ''; ?>" data-question="<?php echo esc_attr( $item['number'] ); ?>" data-status="<?php echo esc_attr( $status ); ?>"<?php echo $is_visible ? '' : ' hidden'; ?>>
						<button type="button" class="academy-attempt-review__row-head" aria-expanded="<?php echo $is_open ? 'true' : 'false'; ?>">
							<span class="academy-attempt-review__row-main">
								<span class="academy-attempt-review__row-meta">
									<?php
									/* translators: %d: question number */
									echo esc_html( sprintf( __( 'Question %d', 'academy' ), $item['number'] ) . ' · ' . QuizHelper::get_quiz_type_label( $answer->question_type ) );
									?>
								</span>
								<span class="academy-attempt-review__row-title"><?php echo wp_kses_post( $answer->question_title ); ?></span>
								<span class="academy-attempt-review__row-preview"<?php echo $is_open ? ' hidden' : ''; ?>>
									<?php if ( 'skipped' === $status ) : ?>
										<span class="is-muted"><?php esc_html_e( 'Not answered', 'academy' ); ?></span>
									<?php elseif ( '' !== $given_text ) : ?>
										<span class="is-<?php echo esc_attr( $status ); ?>">
											<?php
											$mark = array(
												'incorrect' => '✕ ',
												'correct'   => '✓ ',
											);
											echo esc_html( ( isset( $mark[ $status ] ) ? $mark[ $status ] : '' ) . $given_text );
											?>
										</span>
									<?php endif; ?>
									<?php if ( 'correct' !== $status && '' !== $correct_text ) : ?>
										<span class="is-correct"><?php echo esc_html( '✓ ' . $correct_text ); ?></span>
									<?php endif; ?>
								</span>
							</span>
							<span class="academy-attempt-review__row-side">
								<?php if ( $has_score ) : ?>
									<span class="academy-attempt-review__row-marks">
										<?php
										/* translators: 1: earned marks, 2: question marks */
										echo esc_html( sprintf( __( '%1$s / %2$s marks', 'academy' ), QuizHelper::format_quiz_marks( $item['earned'] ), QuizHelper::format_quiz_marks( $item['total'] ) ) );
										?>
									</span>
								<?php endif; ?>
								<span class="academy-attempt-review__badge academy-attempt-review__badge--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_labels[ $status ] ); ?></span>
							</span>
							<span class="academy-attempt-review__chevron"><?php echo $chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						</button>

						<div class="academy-attempt-review__row-body"<?php echo $is_open ? '' : ' hidden'; ?>>
							<div class="academy-attempt-review__compare">
								<div class="academy-attempt-review__box academy-attempt-review__box--<?php echo esc_attr( $status ); ?>">
									<span class="academy-attempt-review__box-label"><?php esc_html_e( 'Your answer', 'academy' ); ?></span>
									<?php if ( $item['given'] ) : ?>
										<?php foreach ( $item['given'] as $value ) : ?>
											<span class="academy-attempt-review__value">
												<?php if ( $value['image_url'] ) : ?>
													<?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?>
													<img src="<?php echo esc_url( $value['image_url'] ); ?>" alt="" class="academy-attempt-review__value-image" />
												<?php endif; ?>
												<?php if ( '' !== $value['title'] ) : ?>
													<span><?php echo wp_kses_post( $value['title'] ); ?></span>
												<?php endif; ?>
											</span>
										<?php endforeach; ?>
									<?php else : ?>
										<span class="is-muted"><?php esc_html_e( 'Not answered', 'academy' ); ?></span>
									<?php endif; ?>
								</div>
								<?php if ( 'correct' !== $status ) : ?>
									<div class="academy-attempt-review__box academy-attempt-review__box--correct">
										<span class="academy-attempt-review__box-label"><?php esc_html_e( 'Correct answer', 'academy' ); ?></span>
										<?php if ( $item['correct'] ) : ?>
											<?php foreach ( $item['correct'] as $value ) : ?>
												<span class="academy-attempt-review__value">
													<?php if ( $value['image_url'] ) : ?>
														<?php // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?>
														<img src="<?php echo esc_url( $value['image_url'] ); ?>" alt="" class="academy-attempt-review__value-image" />
													<?php endif; ?>
													<?php if ( '' !== $value['title'] ) : ?>
														<span><?php echo wp_kses_post( $value['title'] ); ?></span>
													<?php endif; ?>
												</span>
											<?php endforeach; ?>
										<?php else : ?>
											<span class="is-muted"><?php echo 'pending' === $status ? esc_html__( 'Graded by your instructor', 'academy' ) : '—'; ?></span>
										<?php endif; ?>
									</div>
								<?php endif; ?>
							</div>

							<?php if ( $explanation_enabled && '' !== trim( wp_strip_all_tags( (string) $answer->question_explanation ) ) ) : ?>
								<div class="academy-attempt-review__note">
									<span class="academy-attempt-review__note-label"><?php esc_html_e( 'Explanation', 'academy' ); ?></span>
									<span><?php echo wp_kses_post( $answer->question_explanation ); ?></span>
								</div>
							<?php endif; ?>

							<?php if ( ! empty( $answer->ai_feedback ) ) : ?>
								<div class="academy-attempt-review__note academy-attempt-review__note--ai">
									<span class="academy-attempt-review__note-label"><?php esc_html_e( 'AI Feedback', 'academy' ); ?></span>
									<span><?php echo wp_kses_post( $answer->ai_feedback ); ?></span>
								</div>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</section>

		<aside class="academy-attempt-review__side">
			<section class="academy-attempt-review__card">
				<span class="academy-attempt-review__card-title"><?php esc_html_e( 'Question navigator', 'academy' ); ?></span>
				<div class="academy-attempt-review__map" data-map>
					<?php foreach ( $items as $item ) : ?>
						<button type="button" class="academy-attempt-review__map-item academy-attempt-review__map-item--<?php echo esc_attr( $item['status'] ); ?>" data-question="<?php echo esc_attr( $item['number'] ); ?>" data-status="<?php echo esc_attr( $item['status'] ); ?>" title="<?php echo esc_attr( $item['number'] . '. ' . $status_labels[ $item['status'] ] ); ?>">
							<?php echo esc_html( $item['number'] ); ?>
							<?php echo $icon( $item['status'], 12 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						</button>
					<?php endforeach; ?>
				</div>
				<div class="academy-attempt-review__legend">
					<?php foreach ( $status_order as $status ) : ?>
						<span class="academy-attempt-review__legend-item academy-attempt-review__legend-item--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_labels[ $status ] ); ?></span>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="academy-attempt-review__card">
				<span class="academy-attempt-review__card-title"><?php esc_html_e( 'Instructor feedback', 'academy' ); ?></span>
				<?php if ( '' !== trim( wp_strip_all_tags( (string) $instructor_feedback ) ) ) : ?>
					<p class="academy-attempt-review__feedback"><?php echo wp_kses_post( $instructor_feedback ); ?></p>
				<?php else : ?>
					<div class="academy-attempt-review__feedback-empty">
						<span class="academy-attempt-review__feedback-icon"><?php echo $icon( 'pending' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<b><?php esc_html_e( 'No feedback yet', 'academy' ); ?></b>
						<span><?php esc_html_e( "Your instructor's comments will appear here after grading.", 'academy' ); ?></span>
					</div>
				<?php endif; ?>
			</section>
		</aside>
	</div>
</div>
