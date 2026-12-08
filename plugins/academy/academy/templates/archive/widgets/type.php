<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>
<div class="academy-archive-course-widget academy-archive-course-widget--type">
	<h4 class="academy-archive-course-widget__title"><?php esc_html_e( 'Type', 'academy' ); ?>
	</h4>
	<div class="academy-archive-course-widget__body">
		<?php
		foreach ( $type as $academy_key => $academy_type_name ) :
			?>
		<label>
			<span><?php echo esc_html( $academy_type_name ); ?></span>
			<input class="academy-archive-course-filter" type="checkbox" name="type"
				value="<?php echo esc_attr( $academy_key ); ?>" />
			<span class="checkmark"></span>
		</label>
			<?php
			endforeach;
		?>
	</div>
</div>
