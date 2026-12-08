<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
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

	$academy_course_type = \Academy\Helper::get_course_type( $academy_course_id );
	$academy_is_paid     = \Academy\Helper::is_course_purchasable( $academy_course_id );
	$academy_reviews_status = Academy\Helper::get_settings( 'is_enabled_course_review', true );
	$academy_price       = '';

	// Check if WooCommerce is active and the course is purchasable
	if ( \Academy\Helper::is_active_woocommerce() && $academy_is_paid ) {
		$academy_product_id = \Academy\Helper::get_course_product_id( $academy_course_id );
		if ( $academy_product_id ) {
			$academy_product = wc_get_product( $academy_product_id );
			if ( $academy_product ) {
				$academy_price = $academy_product->get_price_html();
			}
		}
	}

	// No WooCommerce/EDD product price found (StoreEngine, or no engine
	// configured at all) — fall back to the plain `academy_course_price`
	// meta the course builder writes directly in that case, so a paid
	// course still shows an actual amount instead of just "Paid".
	if ( $academy_is_paid && empty( $academy_price ) ) {
		$academy_price = \Academy\Helper::get_plain_course_price_html( $academy_course_id );
	}

	// Get course rating
	$academy_rating = \Academy\Helper::get_course_rating( $academy_course_id );
	?>
	<?php if ( 'alms_course_bundle' !== $academy_course->post_type ) : ?>
		<div class="academy-d-flex academy-align-items-center academy-justify-content-between">
			<div class="academy-course__rating flex items-center">
				<?php
				if ( $academy_reviews_status ) :
					// Display course rating
					echo wp_kses_post( \Academy\Helper::single_star_rating_generator( $academy_rating->rating_avg ) );
					echo esc_html( $academy_rating->rating_avg );
					?>
					<span class="academy-course__rating-count">
						<?php echo esc_html( '(' . $academy_rating->rating_count . ')' ); ?>
					</span>
				<?php endif; ?>
			</div>
			<div class="flex items-center">
				<?php
				// Load template for price display
				\Academy\Helper::get_template(
					'loop/price.php',
					apply_filters( 'academy/template/loop/price_args', array(
						'price'       => $academy_price,
						'is_paid'     => $academy_is_paid,
						'course_type' => $academy_course_type,
					), $academy_course_id )
				);
				?>
			</div>
		</div>
	<?php endif; ?>
	<h4 class="academy-course__title academy-mt-4">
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
</div>
