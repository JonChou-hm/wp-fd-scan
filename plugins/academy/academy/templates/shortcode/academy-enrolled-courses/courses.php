<?php
/**
 * Course grid for the [academy_enrolled_courses] shortcode.
 *
 * Loops over the WP_Query the shortcode passes in as $courses_query (falls back to the main query).
 *
 * This template can be overridden by copying it to
 * yourtheme/academy/shortcode/academy-enrolled-courses/courses.php
 *
 * @var string $grid_class     Responsive column classes for each card.
 * @var bool   $has_pagination Whether to render pagination below the grid.
 * @var int      $paged          Current page number.
 * @var WP_Query $courses_query  The enrolled-courses query.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

// Callers that don't pass a query (older add-ons, theme code) get the main loop, as before.
$academy_courses_query = isset( $courses_query ) && $courses_query instanceof WP_Query ? $courses_query : $GLOBALS['wp_query'];
?>
<div class="academy-courses academy-courses--grid academy-enrolled-courses">
	<div class="academy-courses__body">
		<div class="academy-row">
			<?php
			do_action( 'academy/templates/before_enrolled_course_loop' );

			if ( $academy_courses_query->have_posts() ) {
				while ( $academy_courses_query->have_posts() ) {
					$academy_courses_query->the_post();
					\Academy\Helper::get_template( 'content-course.php', array( 'grid_class' => $grid_class ) );
				}
				wp_reset_postdata();

				if ( $has_pagination ) {
					\Academy\Helper::get_template( 'archive/pagination.php', array(
						'paged'         => $paged,
						'max_num_pages' => $academy_courses_query->max_num_pages,
					) );
				}
			} else {
				\Academy\Helper::get_template( 'archive/course-none.php' );
			}

			do_action( 'academy/templates/after_enrolled_course_loop' );
			?>
		</div>
	</div>
</div>
