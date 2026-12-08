<div class="custom wtwe-trips-by-type-wrapper wtwe-trips-layout-grid design-2">
    <?php
    if ($query->have_posts()) {
        while ($query->have_posts()) {
            $query->the_post();

            $trip_id                          = get_the_ID();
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
            <div class="wtwe-trips-by-type">
                <div class="wtwe-trips-by-type-trip-category">
                    <?php
                    $trip_type_list = get_the_terms($trip_id, 'itinerary_types', true);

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
                <div class="wtwe-trips-by-type-header">
                    <div class="wtwe-trips-by-type-inner-header">
                        <div class="wtwe-trips-by-type-title-container">
                            
                                <h2 class="wtwe-trips-by-type-grid-title"><a href="<?php esc_url(the_permalink($trip_id)); ?>" class="wtwe-trips-by-type-link"><?php the_title(); ?> </a></h2>
                            
                        </div>
                        
                    </div>
                    <?php
                    $location_terms = get_the_terms($trip_id, 'travel_locations');
                    if ($location_terms && !is_wp_error($location_terms)) : ?>
                        <div class="custom wptravel-widget-trip-location">
                            <?php 
                            $location_links = array();
                            foreach ($location_terms as $location) {
                                $location_links[] = '<a href="' . esc_url(get_term_link($location)) . '">' . esc_html($location->name) . '</a>';
                            }
                            // Join all locations with a comma
                            echo implode(' ', $location_links);
                            ?>
                        </div>
                    <?php endif; ?>

                    
                </div>
                <div class="wtwe-trips-by-type-img-container">
                    <?php echo wp_kses_post(wptravel_get_post_thumbnail($trip_id, 'wp_travel_thumbnail')); ?>
                    <div class="wp-travel-explore">
                        <a class="" href="<?php the_permalink(); ?>"><?php esc_html_e( 'Læs mere', 'wp-travel' ); ?></a>
                    </div> 

                </div>
                <div class="wtwe-trips-by-type-body">
                    <div class="wtwe-trips-by-type-inner-body">
                        
                        <div class="wtwe-trips-by-type-content">
                            <div class="wtwe-trips-by-type-excerpt">
                                <?php
                                // esc_html( the_excerpt() );
                                $excerpt_length  = ! empty($settings['trip_exerpt_length']) ? $settings['trip_exerpt_length'] : 25;
                                $content         = get_the_excerpt($trip_id);
                                $trimmed_content = wp_trim_words($content, $excerpt_length, '...');
                                ?>
                                <p>
                                    <?php echo esc_html($trimmed_content); ?>

                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="wtwe-trips-by-type-footer">
                       

                        <?php if ($trip_price > 0) { ?>
                            <div class="wtwe-trips-by-type-pricing">
                                <div class="wtwe-trips-by-type-price ">
                                    <?php if (isset($regular_price) && $regular_price > $trip_price) { ?>
                                        <del class="wtwe-trips-by-type-sale-price">
                                            <?php echo wp_kses_post(wptravel_get_formated_price_currency($regular_price)); ?>
                                        </del>

                                        <div class="wtwe-trips-by-type-regular-price">
                                            <?php echo wp_kses_post(wptravel_get_formated_price_currency($trip_price)); ?>
                                        </div>
                                    <?php
                                    } else {
                                    ?>
                                        <div class="wtwe-trips-by-type-regular-price">
                                            <?php echo wp_kses_post(wptravel_get_formated_price_currency($trip_price)); ?>
                                        </div>
                                    <?php } ?>
                                </div>
                            </div>
                        <?php } ?>
                            <div class="wtwe-trips-by-type-details">
                                <div class="wtwe-trips-by-type-datetime">
                                    <?php if ($is_fixed_departure) { 
                                        if( function_exists('wptravel_custom_get_fixed_departure_date') ):    
                                    ?>
                                        
                                        <div class="wtwe-trips-by-type-details-value">
                                           <i class="fa fa-calendar wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html($settings['trip_details_duration_icon_color']); ?>;"></i>
                                            <?php echo wp_kses_post(wptravel_custom_get_fixed_departure_date($trip_id)); ?>
                                        </div>
                                    <?php endif; } else { ?>
                                        <i class="fa fa-clock wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html($settings['trip_details_duration_icon_color']); ?>;"></i>
                                        <div class="wtwe-trips-by-type-details-value">
                                            <?php echo wp_kses_post(wp_travel_get_trip_durations($trip_id)); ?>
                                        </div>
                                    <?php } ?>
                                </div>
                            </div>
                    </div>
                </div>
            </div>
    <?php
        }
    }
    wp_reset_postdata();
    ?>
</div>