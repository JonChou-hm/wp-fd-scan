<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

$academy_msg = $is_required ? esc_html__( 'required', 'academy' ) : esc_html__( 'optional', 'academy' );
$academy_question_heading = sprintf(
	'%d. %s (%s)',
	$question_count,
	$question_with_option['question']->question_title,
	$academy_msg
);
?>

<div class="academy-lesson-quiz__body question-no-<?php echo esc_html(
	$question_count
); ?>">
	<h3><?php echo wp_kses_post( $academy_question_heading ); ?></h3>
	<?php
	$academy_question_audio_id = $question_with_option['question']->question_audio_id ?? 0;
	if ( $academy_question_audio_id && '0' !== (string) $academy_question_audio_id ) :
		$academy_audio_url = wp_get_attachment_url( $academy_question_audio_id );
		if ( $academy_audio_url ) :
			?>
			<div class="academy-quiz-audio" data-audio-src="<?php echo esc_url( $academy_audio_url ); ?>"></div>
			<?php
		endif;
	endif;
	$academy_question_content = $question_with_option['question']->question_content ?? '';
	if ( '' !== trim( wp_strip_all_tags( (string) $academy_question_content ) ) ) :
		?>
		<span class="academy-quiz-content"><?php echo wp_kses_post( $academy_question_content ); ?></span>
		<?php
	endif;
	$academy_question_image_id = $question_with_option['question']->question_image_id ?? 0;
	if ( $academy_question_image_id && '0' !== (string) $academy_question_image_id ) :
		$academy_question_image_url = wp_get_attachment_url( $academy_question_image_id );
		if ( $academy_question_image_url ) :
			$academy_image_settings = json_decode( $question_with_option['question']->question_settings ?? '' )->image ?? null;
			$academy_allowed_sizes = array( 'small', 'medium', 'large', 'full' );
			$academy_allowed_aligns = array( 'none', 'left', 'center', 'right' );
			$academy_image_size = in_array( $academy_image_settings->size ?? '', $academy_allowed_sizes, true ) ? $academy_image_settings->size : 'full';
			$academy_image_alignment = in_array( $academy_image_settings->alignment ?? '', $academy_allowed_aligns, true ) ? $academy_image_settings->alignment : 'none';
			$academy_image_alt = $academy_image_settings->alt ?? '';
			$academy_image_caption = $academy_image_settings->caption ?? '';
			?>
			<div class="academy-quiz-question-image-wrap academy-quiz-question-image--size-<?php echo esc_attr( $academy_image_size ); ?> academy-quiz-question-image--align-<?php echo esc_attr( $academy_image_alignment ); ?>">
				<img class="academy-quiz-question-image" src="<?php echo esc_url( $academy_question_image_url ); ?>" alt="<?php echo esc_attr( $academy_image_alt ); ?>" />
				<?php if ( '' !== trim( (string) $academy_image_caption ) ) : ?>
					<div class="academy-quiz-question-image-caption"><?php echo esc_html( $academy_image_caption ); ?></div>
				<?php endif; ?>
			</div>
			<?php
		endif;
	endif;
	// load the short-answer if the question type is short-ans
	if ( 'shortAnswer' === $question_with_option['question']->question_type ) {
		\Academy\Helper::get_template(
			'curriculums/quiz/questions/short-answer.php',
			[
				'attempt_id' => $last_attempt->attempt_id,
				'question_id' => $question_with_option['question']->question_id,
			]
		);
	} ?>
	<div class="academy-lesson-quiz-answer">

	<?php
	if ( 'dropDown' === $question_with_option['question']->question_type ) {
		// One <select> holding every option, not a row per option.
		\Academy\Helper::get_template(
			'curriculums/quiz/questions/dropdown.php',
			[
				'attempt_id'  => $last_attempt->attempt_id,
				'question_id' => $question_with_option['question']->question_id,
				'options'     => $question_with_option['options'],
			]
		);
	} else {
		foreach ( $question_with_option['options'] as $academy_option ) {
			$academy_question_type = $question_with_option['question']->question_type;
			$academy_question_id = $question_with_option['question']->question_id;
			$academy_attempt_id = $last_attempt->attempt_id;
			$academy_ans_title = $academy_option->answer_title;
			$academy_ans_id = $academy_option->answer_id;
			$academy_view_format = $academy_option->view_format;

		// handle others type of questions
		$academy_default_template_args = [
			'attempt_id' => $academy_attempt_id,
			'question_id' => $academy_question_id,
			'ans_id' => $academy_ans_id,
			'ans_title' => $academy_ans_title,
			'question_type' => $academy_question_type,
		];
		$academy_default_template_path = '';

		switch ( $academy_view_format ) {
			case 'text':
				$academy_default_template_path = 'curriculums/quiz/questions/text-only.php';
				break;

			case 'textAndImage':
				$academy_url = wp_get_attachment_image_url( $academy_option->image_id );
				$academy_default_template_args = wp_parse_args(
					[ 'url' => $academy_url ],
					$academy_default_template_args
				);
				$academy_default_template_path = 'curriculums/quiz/questions/text-and-image.php';
				break;

			case 'image':
				$academy_url = wp_get_attachment_image_url( $academy_option->image_id );
				$academy_default_template_args = wp_parse_args(
					[ 'url' => $academy_url ],
					$academy_default_template_args
				);
				$academy_default_template_path = 'curriculums/quiz/questions/image-only.php';
				break;

			default:
		}//end switch

		if ( 'fillInTheBlanks' === $academy_question_type ) {
			$academy_process_question = \AcademyQuizzes\Helper::process_the_fill_in_the_blanks_question_title(
				$academy_ans_title,
				$academy_question_id,
				$academy_attempt_id
			);
			$academy_default_template_path =
				'curriculums/quiz/questions/fill-in-the-blanks.php';
			$academy_default_template_args = [ 'processQuestion' => $academy_process_question ];
		} elseif ( 'imageAnswer' === $academy_question_type ) {
			$academy_url = wp_get_attachment_url( $academy_option->image_id );
			$academy_default_template_args = wp_parse_args(
				[ 'url' => $academy_url ],
				$academy_default_template_args
			);
			$academy_default_template_path = 'curriculums/quiz/questions/image-ans.php';
		}

		\Academy\Helper::get_template(
			$academy_default_template_path,
			$academy_default_template_args
		);
	}//end foreach
	}//end if dropDown
	?>

	</div>
</div>
