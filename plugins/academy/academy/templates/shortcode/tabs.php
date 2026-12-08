<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$academy_course_id = \Academy\Helper::get_the_current_course_id();
$academy_qa = get_post_meta( $academy_course_id, 'academy_is_enabled_course_qa', true );
$academy_announcement = get_post_meta( $academy_course_id, 'academy_is_enabled_course_announcements', true );
$academy_is_enable_comments = \Academy\Helper::get_settings( 'is_enabled_academy_lessons_comment', true );
$academy_is_hp_enable = \Academy\Helper::get_settings( 'academy_is_hp_lesson_active', false );
$academy_is_show_comment = $academy_is_enable_comments && ! $academy_is_hp_enable ? true : false;
?>

<div class="academy-lesson-tab__head" data-is-enable-qa="<?php echo esc_attr( $academy_qa ); ?>" data-is-enable-announcement="<?php echo esc_attr( $academy_announcement ); ?>" data-is-enable-lesson-comments="<?php echo esc_attr( $academy_is_show_comment ); ?>">
	<?php foreach ( $title_lists as $academy_key => $academy_label ) :
		$academy_tabClassName = [ 'Course Content', 'QnA', 'Announcement', 'Lesson Comments' ];
		$academy_label = 'Q&A' === $academy_label ? __( 'Q&A', 'academy' ) : $academy_label;
		?>
	<span role="presentation" class="academy-lesson-tab-nav <?php echo esc_attr( 'academy-lesson-tab-' . $academy_tabClassName[ $academy_key ] ); ?>">
		<span class="academy-btn--label">
			<?php echo esc_html( $academy_label ); ?>
		</span>
	</span>
	<?php endforeach; ?>
</div>
<?php
foreach ( $shortcode_lists_with_title as $academy_shortcode_with_title ) {
	$academy_className = 'Q&A' === $academy_shortcode_with_title['title'] ? 'QnA' : $academy_shortcode_with_title['title'];
	?>
<div class="academy-lesson-tab__content <?php echo esc_attr( $academy_className ); ?>">
	<?php
	if ( '' !== $academy_shortcode_with_title['shortcode'] ) {
		echo \Academy\Helper::kses_rendered( do_shortcode( '[' . $academy_shortcode_with_title['shortcode'] . ']' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered().
	}
	?>
</div>
	<?php
}
