<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Classic attempt details (Focus Mode off): title + back button, the stat
 * cards and the grade book's Final Grade. Same markup as the React view
 * (QuizContent/component/attempt-modal/classic/AttemptDetails.js and
 * classic/attempt-table.js), so it shares that view's styles.
 *
 * @var object $quiz_attempt
 * @var array  $attempt_info
 * @var string $back_link
 * @var object $grade_details Grade book's current grade, on the latest attempt only.
 */

$total_questions = (int) $quiz_attempt->total_questions;
$total_answered  = (int) $quiz_attempt->total_answered_questions;
$total_correct   = isset( $attempt_info['total_correct_answers'] ) ? (int) $attempt_info['total_correct_answers'] : 0;
// Clamped: older attempts can carry a stale answered count.
$total_incorrect = max( $total_answered - $total_correct, 0 );
$total_marks     = (float) $quiz_attempt->total_marks;
$earned_marks    = (float) $quiz_attempt->earned_marks;
$percentage      = $total_marks > 0 ? round( ( $earned_marks / $total_marks ) * 100 ) : 0;
$attempt_status  = (string) $quiz_attempt->attempt_status;

$status_labels = array(
	'pending'      => __( 'Pending', 'academy' ),
	'passed'       => __( 'Passed', 'academy' ),
	'failed'       => __( 'Failed', 'academy' ),
	'time expired' => __( 'Time Expired', 'academy' ),
);

$stat_rows = array(
	array(
		array( __( 'Total Questions', 'academy' ), $total_questions ),
		array( __( 'Answered', 'academy' ), $total_answered ),
		array( __( 'Correct Answers', 'academy' ), $total_correct ),
		array( __( 'Incorrect Answers', 'academy' ), $total_incorrect ),
	),
	array(
		array( __( 'Total Marks', 'academy' ), \AcademyQuizzes\Helper::format_quiz_marks( $total_marks ) ),
		array( __( 'Earned Marks', 'academy' ), \AcademyQuizzes\Helper::format_quiz_marks( $earned_marks ) ),
		array( __( 'Percentage', 'academy' ), $percentage . '%' ),
	),
);

$grade_config = ! empty( $grade_details->grade_config ) ? maybe_unserialize( $grade_details->grade_config ) : array();
?>
<div class="academy-classic-quiz-attempt-details">
	<div class="academy-classic-quiz-attempt-details__head">
		<a class="academy-btn academy-btn--md academy-btn--preset-transparent academy-btn--border-gray academy-btn--border-rounded" href="<?php echo esc_url( $back_link ); ?>">
			<span class="academy-icon academy-icon--arrow-left"></span>
			<span class="academy-btn--label"><?php esc_html_e( 'Back to results', 'academy' ); ?></span>
		</a>
		<h3 class="academy-classic-quiz-attempt-entry-title">
			<?php esc_html_e( 'Attempt Details', 'academy' ); ?>
		</h3>
	</div>
	<div class="academy-classic-attempt-stat">
		<div class="academy-classic-attempt-stat__card">
			<div class="academy-classic-attempt-stat__card-content">
				<?php foreach ( $stat_rows as $row_index => $row ) : ?>
					<div class="academy-classic-attempt-stat__row">
						<?php foreach ( $row as $item ) : ?>
							<div class="academy-classic-attempt-stat__item">
								<div class="academy-classic-attempt-stat__item-label"><?php echo esc_html( $item[0] ); ?></div>
								<div class="academy-classic-attempt-stat__item-value"><?php echo esc_html( $item[1] ); ?></div>
							</div>
						<?php endforeach; ?>
						<?php if ( 1 === $row_index ) : ?>
							<div class="academy-classic-attempt-stat__item">
								<div class="academy-classic-attempt-stat__item-label"><?php esc_html_e( 'Result', 'academy' ); ?></div>
								<div class="academy-classic-attempt-stat__item-value academy-classic-attempt-stat__item-value--<?php echo esc_attr( $attempt_status ); ?>">
									<?php echo esc_html( isset( $status_labels[ $attempt_status ] ) ? $status_labels[ $attempt_status ] : $attempt_status ); ?>
								</div>
							</div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php if ( ! empty( $grade_details ) ) : ?>
			<div class="academy-classic-attempt-stat__grade-section">
				<div class="academy-classic-attempt-stat__grade-card">
					<div class="academy-classic-attempt-stat__grade-header">
						<div class="academy-classic-attempt-stat__grade-title"><?php esc_html_e( 'Final Grade', 'academy' ); ?></div>
					</div>
					<div class="academy-classic-attempt-stat__grade-content">
						<div class="academy-classic-attempt-stat__grade-info">
							<div class="academy-classic-attempt-stat__grade-color" style="background: <?php echo esc_attr( is_array( $grade_config ) && isset( $grade_config['grade_color'] ) ? $grade_config['grade_color'] : '' ); ?>"></div>
							<div class="academy-classic-attempt-stat__grade-text">
								<span class="academy-classic-attempt-stat__grade-name"><?php echo esc_html( isset( $grade_details->grade_name ) ? $grade_details->grade_name : '' ); ?></span>
								<span class="academy-classic-attempt-stat__grade-point">(<?php echo esc_html( isset( $grade_details->user_grade_point ) ? $grade_details->user_grade_point : '' ); ?>)</span>
							</div>
						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>
