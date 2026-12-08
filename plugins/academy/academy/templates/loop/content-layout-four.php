<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $authordata;
?>

<div class="academy-course__body">
	<?php
	/**
	 * Hook - academy/templates/before_course_loop_content_inner
	 */
	do_action( 'academy/templates/before_course_loop_content_inner' );

	$academy_course_id  = get_the_ID();
	$academy_course = get_post( $academy_course_id );
	$academy_enable_course_excerpt = \Academy\Helper::get_settings( 'is_show_course_excerpt', false );
	$academy_raw_categories = \Academy\Helper::get_the_course_category( $academy_course_id );
	$academy_categories = apply_filters( 'academy/templates/course_categories', ! empty( $academy_raw_categories ) ? array_slice( $academy_raw_categories, 0, 1 ) : '', $academy_course_id, $academy_raw_categories );
	$academy_rating     = \Academy\Helper::get_course_rating( $academy_course_id );
	$academy_reviews_status = Academy\Helper::get_settings( 'is_enabled_course_review', true );

	// Display course category if available
	if ( ! empty( $academy_categories ) ) {
		foreach ( $academy_categories as $academy_category ) {
			$academy_category_link = get_term_link( $academy_category );
			if ( is_wp_error( $academy_category_link ) ) {
				continue;
			}
			echo '<p class="academy-course__meta academy-course__meta--category"><a href="' . esc_url( $academy_category_link ) . '">' . esc_html( $academy_category->name ) . '</a></p>';
		}
	}
	?>

	<div class="academy-course__content">
		<h4 class="academy-course__title">
			<a href="<?php echo esc_url( get_the_permalink() ); ?>">
				<?php the_title(); ?>
			</a>
		</h4>
		<?php if ( $academy_enable_course_excerpt ) { ?>
			<div class="academy-entry-content">
				<?php
					$academy_limit   = 100;
					$academy_excerpt = trim( $academy_course->post_excerpt );
				if ( mb_strlen( $academy_excerpt ) > $academy_limit ) {
					$academy_excerpt = rtrim( mb_substr( $academy_excerpt, 0, $academy_limit ) ) . '...';
				}
					echo esc_html( $academy_excerpt );
				?>
			</div>
		<?php } ?>
		<?php if ( 'alms_course_bundle' !== $academy_course->post_type ) : ?>
			<div class="academy-course__rating">
				<?php
				if ( $academy_reviews_status ) :
					// Display average rating
					echo esc_html( $academy_rating->rating_avg );
					echo wp_kses_post( \Academy\Helper::star_rating_generator( $academy_rating->rating_avg ) );
					?>
					<span class="academy-course__rating-count">
						<?php echo esc_html( '(' . $academy_rating->rating_count . ')' ); ?>
					</span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php
			Academy\Helper::get_template(
				'loop/author.php'
			);
			?>
	</div>

	<?php
	/**
	 * Hook - academy/templates/after_course_loop_content_inner
	 */
	do_action( 'academy/templates/after_course_loop_content_inner' );
	?>
</div>
