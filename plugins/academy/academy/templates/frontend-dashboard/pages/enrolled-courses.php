<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

	\Academy\Helper::get_template(
		'frontend-dashboard/pages/partials/sub-menu.php',
		[
			'menu' => apply_filters('academy/templates/frontend-dashboard/enrolled-courses-content-menu', [
				'enrolled-courses' => __( 'Enrolled Courses', 'academy' ),
				'active-courses' => __( 'Active Courses', 'academy' ),
				'complete-courses' => __( 'Complete Courses', 'academy' ),
			])
		]
	);
	?>

<?php
if ( ! empty( $pending_enrolled_courses ) ) :
	?>
	<div class="academy-dashboard-notice">
		<?php
			$academy_course_links = array_map(function ( $course_id ) {
				return sprintf(
					'<a href="%s" target="_blank" rel="noreferrer">%s</a>',
					esc_url( get_permalink( $course_id ) ),
					esc_html( get_the_title( $course_id ) )
				);
			}, $pending_enrolled_courses);
			$academy_course_links_str = implode( ', ', $academy_course_links );
			printf(
				wp_kses(
					/* translators: 1: pending enrollment count, 2: list of course links. */
					__( 'You have %1$d (%2$s) enrolled courses in pending status. Please wait for admin approval.', 'academy' ),
					array(
						'a' => array(
							'href'   => array(),
							'target' => array(),
							'rel'    => array(),
						),
					)
				),
				(int) count( $pending_enrolled_courses ),
				wp_kses( $academy_course_links_str, array(
					'a' => array(
						'href' => array(),
						'target' => array(),
						'rel' => array()
					)
				) )
			);
		?>
	</div>
	<?php
	endif;
?>

<div class="academy-dashboard-enrolled-courses academy-dashboard__content">		        
	<div class="academy-row"> 
					<?php if ( ! empty( $enrolled_courses ) ) : ?>
						<?php foreach ( $enrolled_courses as $academy_course_id ) : ?>
							<?php
							$academy_course_title = get_the_title( $academy_course_id );
							$academy_thumbnail_url = Academy\Helper::get_the_course_thumbnail_url_by_id( $academy_course_id );
							$academy_course_permalink = apply_filters( 'academy/templates/start_course_url', \Academy\Helper::get_start_course_permalink( $academy_course_id ), $academy_course_id );
							$academy_start_course_link_attributes = apply_filters(
								'academy/templates/start_course_link_attributes',
								array(
									'class' => 'academy-btn academy-btn--bg-purple',
									'href'  => $academy_course_permalink,
								),
								$academy_course_id
							);

							$academy_rating                  = \Academy\Helper::get_course_rating( $academy_course_id );
							$academy_total_topics           = \Academy\Helper::get_total_number_of_course_topics( $academy_course_id );
							$academy_total_completed_topics = \Academy\Helper::get_total_number_of_completed_course_topics_by_course_and_student_id( $academy_course_id );
							$academy_percentage              = \Academy\Helper::calculate_percentage( $academy_total_topics, $academy_total_completed_topics );
							?>
						<div class="academy-col-lg-<?php echo esc_attr( \Academy\FrontendDashboard\Dashboard::course_column() ); ?> academy-col-md-6 academy-col-sm-12">
						<div class="academy-mycourse academy-mycourse-<?php echo esc_html( $academy_course_id ); ?>">
						<div class="academy-mycourse__thumbnail">
							<a href="<?php echo esc_url( $academy_course_permalink ); ?>">
								
							<?php
								// phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
								echo '<img class="academy-course__thumbnail-image" src="' . esc_url( $academy_thumbnail_url ) . '" alt="thumbnail">'; ?>
							</a>
						</div>
					<div class="academy-mycourse__content">
					<div class="academy-course__rating">
								<?php
									echo \Academy\Helper::kses_rendered( \Academy\Helper::star_rating_generator( $academy_rating->rating_avg ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered().
								?>
								<?php echo esc_html( $academy_rating->rating_avg ); ?> <span
								class="academy-course__rating-count"><?php echo esc_html( '(' . $academy_rating->rating_count . ')' ); ?></span>
						</div>
						<h3><a href="<?php echo esc_url( get_permalink( $academy_course_id ) ); ?>"><?php echo esc_html( $academy_course_title ); ?></a></h3>
						<div class="academy-course__meta">
							<div class="academy-course__meta-item"><?php echo esc_html__( 'Total Topics:', 'academy' ); ?><span><?php echo esc_html( $academy_total_topics ); ?></span></div>
							<div class="academy-course__meta-item"><?php echo esc_html__( 'Completed Topics:', 'academy' ); ?><span><?php echo esc_html( $academy_total_completed_topics . '/' . $academy_total_topics ); ?></span>
							</div>
						</div>
							<?php
							// Empty for a normal (non-recurring) enrollment — WooCommerce
							// Subscriptions (academy-pro) hooks this to show the linked
							// subscription's next renewal/expiry date, since a subscription
							// course's access is otherwise never surfaced anywhere in this
							// dashboard (see AcademyProWoocommerceSubscriptions\Subscriptions).
							$academy_access_note = apply_filters( 'academy/templates/frontend-dashboard/course_access_note', '', $academy_course_id, get_current_user_id() );
							if ( $academy_access_note ) :
								?>
							<div class="academy-course__access-note">
								<i class="academy-icon academy-icon--clock" aria-hidden="true"></i>
								<?php echo esc_html( $academy_access_note ); ?>
							</div>
							<?php endif; ?>
						<div class="academy-progress-wrap">
							<div class="academy-progress">
								<div class="academy-progress-bar" style="width: <?php echo esc_attr( $academy_percentage ) . '%'; ?>;">
								</div>
							</div>
							<span class="academy-progress-wrap__percent"><?php echo esc_html( $academy_percentage ) . '%'; ?><?php echo esc_html__( ' Complete', 'academy' ); ?></span>
						</div>
						<div class="academy-widget-enroll__continue">
						<a<?php foreach ( $academy_start_course_link_attributes as $academy_attribute_name => $academy_attribute_value ) :
							if ( '' === $academy_attribute_value || null === $academy_attribute_value || false === $academy_attribute_value ) {
								continue;
							}
							printf(
								' %1$s="%2$s"',
								esc_attr( $academy_attribute_name ),
								'href' === $academy_attribute_name ? esc_url( $academy_attribute_value ) : esc_attr( $academy_attribute_value )
							);
						endforeach; ?>><?php echo $academy_total_completed_topics ? esc_html__( 'Continue Course', 'academy' ) : esc_html__( 'Start Course', 'academy' ); ?></a></div>
						<div class="academy-widget-enroll__view_details" data-id="<?php echo esc_attr( $academy_course_id ); ?>">
							<button class="academy-btn academy-btn--bg-purple">
								<?php
								esc_html_e( 'View Details', 'academy' );
								?>
							</button>
						</div>
					</div>
					</div>
					</div>
					<?php endforeach; ?>
					<?php else : ?>
						<h3 class="academy-not-found"><?php echo esc_html__( 'You have not enrolled any course yet.', 'academy' ); ?></h3>
					<?php endif; ?>
		</div>
	</div>
