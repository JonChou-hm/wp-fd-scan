<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! is_user_logged_in() ) {
	\Academy\Helper::get_template( 'curriculums/partial/alert.php', array( 'message' => 'Login Required To Access Q&A Feature.' ) );
	return;
}


?>
<div class="academy-lesson-browseqa-wrap">
	<div class="academy-question-lists">
		<?php
		if ( empty( $qas ) ) {
			\Academy\Helper::get_template( 'curriculums/question-answer/no-question-message.php' );
		}
		$academy_child_comments = [];
		foreach ( $qas as $academy_qa ) {
			if ( $academy_qa->comment_parent ) {
				$academy_child_comments[ $academy_qa->comment_parent ][] = $academy_qa;
				continue;
			}
			?>
			<div class="academy-qa">
				<?php
				\Academy\Helper::get_template( 'curriculums/question-answer/questions.php', array( 'qa' => $academy_qa ) );
				if ( array_key_exists( $academy_qa->comment_ID, $academy_child_comments ) ) {
					?>
					<div class="academy-qa__answer">
						<?php
						foreach ( array_reverse( $academy_child_comments[ $academy_qa->comment_ID ] ) as $academy_child_comment ) {
							\Academy\Helper::get_template( 'curriculums/question-answer/answers.php', array( 'comment' => $academy_child_comment ) );
						}
						?>
					</div>
					<?php
				}
				\Academy\Helper::get_template( 'curriculums/question-answer/answer-form.php', array( 'qa' => $academy_qa ) );
				?>
			</div>
			<?php
		}//end foreach
		\Academy\Helper::get_template( 'curriculums/question-answer/question-asking-form.php' );
		?>
		</div>
	</div>
