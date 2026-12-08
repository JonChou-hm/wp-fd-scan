<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// Expects: $attempt_id, $question_id, $options (array of answer rows).
/**
 * A "Dropdown" question: the answers in a select box, one chosen.
 *
 * @var int   $attempt_id  Attempt ID.
 * @var int   $question_id Question ID.
 * @var array $options     The question's answers.
 *
 * @package Academy
 */


?>

<div class="academy-quiz-answer academy-quiz-answer--dropdown">
	<select
		class="academy-quiz-dropdown"
		name="attempt[<?php echo esc_attr( $attempt_id ); ?>][quiz_question][<?php echo esc_attr( $question_id ); ?>]"
	>
		<option value=""><?php echo esc_html__( 'Select an answer', 'academy' ); ?></option>
		<?php foreach ( $options as $option ) : ?>
			<option value="<?php echo esc_attr( $option->answer_id ); ?>">
				<?php echo esc_html( wp_strip_all_tags( (string) $option->answer_title ) ); ?>
			</option>
		<?php endforeach; ?>
	</select>
</div>
