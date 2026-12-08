<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
	$academy_menu_items = array(
		'reviews' => __( 'Given Reviews', 'academy' ),
	);

	if ( current_user_can( 'manage_academy_instructor' ) ) {
		$academy_menu_items['received-reviews'] = __( 'Received Reviews', 'academy' );
	}

	\Academy\Helper::get_template(
		'frontend-dashboard/pages/partials/sub-menu.php', [
			'menu' => apply_filters( 'academy/templates/frontend-dashboard/given-reviews-content-menu', $academy_menu_items )
		]
	);

	?>

<div class="academy-dashboard-reviews academy-dashboard__content">
		<div class="academy-dashboard-mini-tabs">
			<div id="tab-panel-0-given-view" role="tabpanel" aria-labelledby="tab-panel-0-given" class="components-tab-panel__tab-content" tabindex="0">
				<div class="academy-tab-content">
					<?php if ( ! empty( $reviews ) ) : ?>
						<?php foreach ( $reviews as $academy_review ) : ?>
							<?php
							$academy_post_title     = get_the_title( $academy_review->comment_post_ID );
							$academy_post_permalink = esc_url( get_the_permalink( $academy_review->comment_post_ID ) );
							?>
						<div class="academy-dashboard-reviews__given">
						<div class="academy-dashboard-review">
							<div class="academy-dashboard-review__header"><?php esc_html_e( 'Course:', 'academy' ); ?><a href="<?php echo esc_url( $academy_post_permalink ); ?>"><?php echo esc_html( $academy_post_title ); ?></a></div>
							<div class="academy-dashboard-review__content"><div>
									<?php echo wp_kses_post( \Academy\Helper::star_rating_generator( $academy_review->rating ) ); ?>
								<span class="time"><?php echo esc_html( $academy_review->comment_date ); ?> </span>
							</div>
							<p><?php echo esc_html( $academy_review->comment_content ); ?></p>
						</div>
						</div>
						<?php endforeach; ?>
						<?php else : ?>
						<div class="academy-not-found"><?php echo esc_html__( 'You haven’t reviewed any courses yet.', 'academy' ); ?></div>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
</div>
