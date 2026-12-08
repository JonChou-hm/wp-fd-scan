<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>
<div class="academy-single-course__content-item academy-single-course__content-item--instructors">
	<?php
	foreach ( $instructors as $academy_instructor ) :
		$academy_instructor_id = isset( $academy_instructor->ID ) ? $academy_instructor->ID : 0;
		$academy_display_name = isset( $academy_instructor->display_name ) ? $academy_instructor->display_name : '';
		$academy_reviews = \Academy\Helper::get_instructor_ratings( get_the_author_meta( 'ID', $academy_instructor_id ) );
		?>
	<div class="course-single-instructor">
		<div class="instructor-info">
			<div class="instructor-info__thumbnail">
			<?php
			if ( Academy\Helper::get_settings( 'is_show_public_profile' ) ) :
				?>
				<a href="<?php echo esc_url( get_author_posts_url( get_the_author_meta( 'ID', $academy_instructor_id ) ) ); ?>">
				<?php
					// phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
					echo '<img src="' . esc_url( get_avatar_url( $academy_instructor_id ) ) . '" alt="' . esc_attr__( 'profile', 'academy' ) . '">'; ?>
				</a>
				<?php
				else :
					?>
					<?php
						// phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
						echo '<img src="' . esc_url( get_avatar_url( $academy_instructor_id ) ) . '" alt="' . esc_attr__( 'profile', 'academy' ) . '">'; ?>
				<?php endif; ?>
			</div>
			<div class="instructor-info__content">
				<span class="instructor-title"><?php esc_html_e( 'Instructor', 'academy' ); ?></span>
				<h4 class="instructor-name">
				<?php
				if ( Academy\Helper::get_settings( 'is_show_public_profile' ) ) :
					?>
					<a href="<?php echo esc_url( get_author_posts_url( get_the_author_meta( 'ID', $academy_instructor_id ) ) ); ?>">
					<?php echo esc_html( $academy_display_name ); ?>
					</a>
					<?php else : ?>
						<?php echo esc_html( $academy_display_name ); ?>
					<?php endif; ?>
				</h4>
			</div>
		</div>
		<?php
		if ( $instructor_reviews_status ) :
			?>
		<div class="instructor-review">
			<span class="instructor-review__title"><?php esc_html_e( 'Reviews', 'academy' ); ?></span>
			<span class="instructor-review__rating">
			<?php
			echo wp_kses_post( \Academy\Helper::star_rating_generator( $academy_reviews->rating_avg ) );
			?>
				<span class="instructor-review__rating-number"><?php
					/* translators: %s: number of reviews */
					echo esc_html( $academy_reviews->rating_avg ) . ' <span>(' . sprintf( esc_html__( '%s Reviews', 'academy' ), esc_html( $academy_reviews->rating_count ) ) . ')</span>';
					?></span> 
			</span>
		</div>
			<?php
			endif;
		?>
	</div>
	<?php endforeach; ?>
</div>
