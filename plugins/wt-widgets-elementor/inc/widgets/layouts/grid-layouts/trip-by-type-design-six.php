<div class="custom wp-travel-related-posts wp-travel-container-wrap">
    <div class="wp-travel-itinerary-items"> 
    <ul class="wp-travel-itinerary-list">
    <?php
    if ($query->have_posts()) {
        while ($query->have_posts()) {
            $query->the_post();

            $trip_id                          = get_the_ID();
            $post_id     = get_the_ID();
            $args                             = $args_regular = array('trip_id' => $trip_id);
            $trip_price                       = WP_Travel_Helpers_Pricings::get_price($args);
            $args_regular                     = $args;
            $args_regular['is_regular_price'] = true;
            $regular_price                    = WP_Travel_Helpers_Pricings::get_price($args_regular);
            $enable_sale                      = WP_Travel_Helpers_Trips::is_sale_enabled(
                array(
                    'trip_id' => $trip_id,
                    'from_price_sale_enable' => true,
                )
            );
            $is_fixed_departure               = \WP_Travel_Helpers_Trip_Dates::is_fixed_departure($trip_id);

    ?>
            <li>
				<div class="wp-travel-post-item-wrapper">
					<div class="wp-travel-post-wrap-bg">
						<div class="wtwe-trips-by-type-trip-category">
							<?php
							$trip_type_list = get_the_terms($post_id, 'itinerary_types', true);

							if (is_array($trip_type_list) && count($trip_type_list) > 0) {
							?>
								<?php
								foreach ($trip_type_list as $tax) {
									$term_link = get_term_link($tax);
									if (! is_wp_error($term_link)) {
										echo '<a href="' . esc_url($term_link) . '" class="wtwe-trips-by-type-grid-trip-tag">' . esc_html($tax->name) . '</a>';
									} else {
										echo '<span class="wtwe-trips-by-type-grid-trip-tag">' . esc_html($tax->name) . '</span>';
									}
								?>

							<?php
								}
							}
							?>
						</div>
						<div class="wp-travel-post-thumbnail">
							
								<?php echo wp_kses_post( wptravel_get_post_thumbnail( $post_id, 'wp_travel_thumbnail' ) ); ?>
							
							<div class="wp-travel-explore">
								<a class="" href="<?php the_permalink(); ?>"><?php esc_html_e( 'Læs mere', 'wp-travel' ); ?></a>
							</div>
						</div>
						<div class="wp-travel-post-info clearfix">
							<h4 class="post-title">
								<a href="<?php the_permalink(); ?>" >
									<?php the_title(); ?>
								</a>
							</h4>
							<?php do_action( 'wp_travel_after_archive_title', get_the_ID() ); ?>
							<div class="recent-post-bottom-meta">
								<?php wptravel_trip_price( $post_id, true ); ?>
								<div class="wti__trip-locations">
									<?php
										$wptravel_index = 0;
										$wptravel_terms = get_the_terms( get_the_id(), 'travel_locations' );
									if ( is_array( $wptravel_terms ) && count( $wptravel_terms ) > 0 ) {
										foreach ( $wptravel_terms as $wptravel_term ) {
											if ( $wptravel_index > 0 ) {
												break;
											}
											?>
												<span><a href="<?php echo esc_url( get_term_link( $wptravel_term->term_id ) ); ?>"><?php echo esc_html( $wptravel_term->name ); ?></a></span>
												<?php
												$wptravel_index++;
										}
									}
									?>
									</div>
							</div>
						</div>
						<div class="wp-travel-post-content">
							<div class="wtwe-trips-by-type-datetime">
								<?php if ($is_fixed_departure) { 
									if( function_exists('wptravel_custom_get_fixed_departure_date') ):    
								?>
									
									<div class="wtwe-trips-by-type-details-value">
									<i class="fa fa-calendar wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html($settings['trip_details_duration_icon_color']); ?>;"></i>
										<?php echo wp_kses_post(wptravel_custom_get_fixed_departure_date($post_id)); ?>
									</div>
								<?php endif; } else { ?>
									<i class="fa fa-clock wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html($settings['trip_details_duration_icon_color']); ?>;"></i>
									<div class="wtwe-trips-by-type-details-value">
										<?php echo wp_kses_post(wp_travel_get_trip_durations($post_id)); ?>
									</div>
								<?php } ?>
							</div>
							
						</div>
					</div>
				</div>
			</li>
    <?php
        }
    }
    wp_reset_postdata();
    ?>
    </ul>
    </div>
</div>