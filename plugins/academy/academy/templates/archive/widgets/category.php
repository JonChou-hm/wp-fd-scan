<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}


$academy_queried_object = get_queried_object();
$academy_selected_category = ( $academy_queried_object && isset( $academy_queried_object->slug ) ) ? $academy_queried_object->slug : '';

if ( count( $categories ) ) :
	?>
<div class="academy-archive-course-widget academy-archive-course-widget--category">
	<h4 class="academy-archive-course-widget__title"><?php esc_html_e( 'Category', 'academy' ); ?>
	</h4>
	<div class="academy-archive-course-widget__body">
		<?php
		foreach ( $categories as $academy_parent_category ) :
			?>
		<label class="parent-term">
			<img class="academy-archive-course-widget__category-thumb" src="<?php echo esc_url( \Academy\Helper::get_the_course_category_image_url( $academy_parent_category->term_id ) ); ?>" alt="" />
			<span><?php echo esc_html( $academy_parent_category->name ); ?></span>
			<input class="academy-archive-course-filter" type="checkbox" name="category"
				value="<?php echo esc_attr( urldecode( $academy_parent_category->slug ) ); ?>" <?php checked( urldecode( $academy_parent_category->slug ), $academy_selected_category, true ); ?> />
			<span class="checkmark"></span>
		</label>
			<?php
			if ( count( $academy_parent_category->children ) ) :
				foreach ( $academy_parent_category->children as $academy_child_category ) :
					?>
					<label class="child-term">
					<img class="academy-archive-course-widget__category-thumb" src="<?php echo esc_url( \Academy\Helper::get_the_course_category_image_url( $academy_child_category->term_id ) ); ?>" alt="" />
					<span><?php echo esc_html( $academy_child_category->name ); ?></span>
						<input class="academy-archive-course-filter" type="checkbox" name="category"
							value="<?php echo esc_attr( urldecode( $academy_child_category->slug ) ); ?>" <?php checked( urldecode( $academy_child_category->slug ), $academy_selected_category, true ); ?> />
						<span class="checkmark"></span>
					</label>
					<?php
				endforeach;
		endif;
		endforeach;
		?>
	</div>
</div>
	<?php
endif;
