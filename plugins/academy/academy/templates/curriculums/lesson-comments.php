<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! is_user_logged_in() ) {
	\Academy\Helper::get_template( 'curriculums/partial/alert.php', array( 'message' => 'Login Required To Access Comments Feature.' ) );
	return;
}
$academy_topic_name = get_query_var( 'name' );
$academy_lesson_post = \Academy\Helper::get_lesson_by_slug( $academy_topic_name );
if ( ! $academy_lesson_post ) {
	return;
}
?>
<div class="academy-lesson-tab__body">
	<div class="academy-lesson-browse-comment-wrap">
		<div class="academy-comment-lists">
		<?php
		$academy_child_comments = [];
		if ( ! empty( $comments ) ) {
			foreach ( $comments as $comment ) {// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				if ( $comment->comment_parent ) {
					$academy_child_comments[ $comment->comment_parent ][] = $comment;
					continue;
				}
				?>
				<div class="academy-comment">
					<?php
					\Academy\Helper::get_template( 'curriculums/lesson-comments/comment.php', array( 'comment' => $comment ) );
					if ( array_key_exists( $comment->comment_ID, $academy_child_comments ) ) {
						?>
						<div class="academy-comment__answer">
							<?php
							foreach ( array_reverse( $academy_child_comments[ $comment->comment_ID ] ) as $academy_child_comment ) {
								\Academy\Helper::get_template( 'curriculums/lesson-comments/comment-reply.php', array( 'comment' => $academy_child_comment ) );
							}
							?>
						</div>
						<?php
					}
					\Academy\Helper::get_template( 'curriculums/lesson-comments/comment-form.php', array(
						'comment' => $comment,
						'course_id' => $course_id,
						'lesson_id' => $academy_lesson_post['ID']
					) );
				?>
				</div>
				<?php
			}//end foreach
		}//end if
		\Academy\Helper::get_template( 'curriculums/lesson-comments/comment-form.php', [
			'course_id' => $course_id,
			'lesson_id' => $academy_lesson_post['ID']
		] );
		?>
		</div>
	</div>
</div>
