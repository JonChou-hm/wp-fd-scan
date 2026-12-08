<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! $is_completed_course ) :
	$academy_course_id = get_the_ID();
	?>
<form id="academy_course_complete_form" 
	class="academy-widget-enroll__complete-form" 
	method="post" 
	action="#"
	data-is-enabled-course-popup-review="<?php echo esc_attr( \Academy\Helper::get_settings( 'is_enabled_course_popup_review', false ) ); ?>"
	<?php // Despite its name, this attribute is set when reviews are OFF (globally or for this course): no review popup then. ?>
	data-is-enabled-single-course-review="<?php echo ( ! \Academy\Helper::get_settings( 'is_enabled_course_review', true ) || get_post_meta( $academy_course_id, 'academy_is_disabled_course_review', true ) ) ? '1' : ''; ?>"
>
	<?php wp_nonce_field( 'academy_nonce', 'security' ); ?>
	<input type="hidden" name="course_id" value="<?php echo esc_attr( $academy_course_id ); ?>">
	<button type="submit" class="academy-btn academy-btn--preset-light-purple ">
		<?php esc_html_e( 'Complete Course', 'academy' ); ?>
	</button>
</form>
<?php endif; ?>

<?php
	do_action( 'academy/templates/single_course/enroll_complete_form', $is_completed_course )
?>
