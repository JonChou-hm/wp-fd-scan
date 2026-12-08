<div id="wptravel-widget-trips-list" class="wptravel-widget-wrapper wptravel-widget-trips-list layout-three">
    <!-- <div class="wtwe-trips-by-type-wrapper wtwe-trips-layout-grid design-3"> -->
    <div class="wp-travel-itinerary-items wptravel-archive-wrapper  grid-view ">
        <?php
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();

                $trip_id        = get_the_ID();
                $args           = $args_regular = array('trip_id' => $trip_id);
                $trip_price     = WP_Travel_Helpers_Pricings::get_price($args);
                $args_regular   = $args;
                $args_regular['is_regular_price'] = true;
                $regular_price  = WP_Travel_Helpers_Pricings::get_price($args_regular);
                $enable_sale    = WP_Travel_Helpers_Trips::is_sale_enabled([
                    'trip_id' => $trip_id,
                    'from_price_sale_enable' => true,
                ]);
                $is_fixed_departure = WP_Travel_Helpers_Trip_Dates::is_fixed_departure($trip_id);
                $group_size = wptravel_get_group_size($trip_id);
        ?>

                <div class="wptravel-widget-trip-card">
                    <div class="wptravel-widget-trip-card-img-container <?php if ($settings['show_image'] != 'yes') {
                                                                            echo 'wtwe-hidden';
                                                                        } ?> ">
                        <a href="<?php echo esc_url(get_permalink($trip_id)); ?>">
                            <?php echo wp_kses_post(wptravel_get_post_thumbnail($trip_id, 'wp_travel_thumbnail')); ?>
                        </a>
                        <div class="wptravel-widget-img-overlay-base">
                            <div class="wptravel-widget-img-overlay">
                                <?php if (get_post_meta($trip_id, 'is_featured_trip', true) == 'yes') : ?>
                                    <div class="wptravel-widget-trip-featured">
                                        <i class="fas fa-crown"></i> <?php esc_html_e("Featured", "wt-widgets-elementor"); ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="wptravel-widget-trip-meta-container <?php if ($settings['show_meta_design_two'] != 'yes') {
                                                                                echo 'wtwe-hidden';
                                                                            } ?>">
                                <?php
                                $location_terms = get_the_terms($trip_id, 'travel_locations');
                                if ($location_terms && !is_wp_error($location_terms)) {
                                    $location = $location_terms[0];
                                ?>
                                    <div class="wptravel-widget-trip-meta wptravel-widget-trip-location <?php if ($settings['show_trip_meta_location_design_three'] != 'yes') {
                                                                                                            echo 'wtwe-hidden';
                                                                                                        } ?>">
                                        <i class="fas fa-map-marker-alt"></i>
                                        <a href="<?php echo esc_url(get_term_link($location)); ?>">
                                            <?php echo esc_html($location->name); ?>
                                        </a>
                                    </div>
                                <?php } ?>

                                <div class="wptravel-widget-trip-meta wptravel-widget-trip-duration <?php if ($settings['show_trip_meta_duration_design_three'] != 'yes') {
                                                                                                        echo 'wtwe-hidden';
                                                                                                    } ?>">
                       
                                    <?php 
                                        if( apply_filters( 'wp_travel_show_trip_duration_on_trip_cart_design_3', false ) == false ){
                                            ?>
                                                <i class="<?php echo $is_fixed_departure ? 'far fa-calendar-alt' : 'far fa-clock'; ?>"></i>
                                            <?php
                                            echo $is_fixed_departure ? wptravel_get_fixed_departure_date($trip_id) : wp_travel_get_trip_durations($trip_id); 
                                        }else{
                                            ?>
                                             <i class="far fa-clock"></i>
                                            <?php
                                            echo wp_travel_get_trip_durations($trip_id);
                                        }
                                        
                                    ?>
                                </div>

                                <?php if ($group_size) : ?>
                                    <div class="wptravel-widget-trip-meta wptravel-widget-trip-group-size <?php if ($settings['show_trip_meta_pax_design_three'] != 'yes') {
                                                                                                                echo 'wtwe-hidden';
                                                                                                            } ?>">
                                        <i class="fas fa-users"></i> <?php echo ($group_size < 999) ? esc_html($group_size) : esc_html__('No Size Limit', 'wt-widgets-elementor'); ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                        </div>
                    </div>
                    <div class="wptravel-widget-card-body <?php if ($settings['show_body'] != 'yes') {
                                                                echo 'wtwe-hidden';
                                                            } ?>">
                        <div class="wptravel-widgets-card-body-header">
                            <h3 class="wptravel-widget-card-title">
                                <a href="<?php echo esc_url(get_permalink($trip_id)); ?>"><?php the_title(); ?></a>
                            </h3>
                            <?php do_action('wp_travel_after_archive_title', $trip_id); ?>
                        </div>

                        <div class="wptravel-widget-trip-excerpt <?php if ($settings['show_trip_excerpt_design_three'] != 'yes') {
                                                                        echo 'wtwe-hidden';
                                                                    } ?>">
                            <?php echo esc_html(wp_trim_words(get_the_excerpt(), 25, '...')); ?>
                        </div>

                        <div class="wptravel-widget-card-footer">
                            <div class="wptravel-widget-footer-left">
                                <div class="wptravel-widget-trip-rating <?php if ($settings['show_trip_rating_design_three'] != 'yes') {
                                                                            echo 'wtwe-hidden';
                                                                        } ?>">
                                    <?php echo wptravel_single_trip_rating($trip_id); ?>
                                </div>
                                <div class="wptravel-widget-trip-explore">
                                    <a href="<?php echo esc_url(get_permalink($trip_id)); ?>">
                                        <button class="wptravel-widget-explore-btn"><?php esc_html_e('Explore', 'wt-widgets-elementor'); ?></button>
                                    </a>
                                </div>
                            </div>
                            <div class="wptravel-widget-footer-right">
                                <?php if ($enable_sale && $regular_price > $trip_price) : ?>
                                    <div class="wptravel-widget-trip-offer <?php if ($settings['show_trip_save_price_design_three'] != 'yes') {
                                                                                echo 'wtwe-hidden';
                                                                            } ?>">
                                        <?php
                                        $save = (1 - ((int) $trip_price / (int) $regular_price)) * 100;
                                        echo sprintf(esc_html__('Save %s%%', 'wt-widgets-elementor'), number_format($save, 2, '.', ','));
                                        ?>
                                    </div>

                                    <div class="wptravel-widget-trip-original-price">
                                        <del><?php echo wptravel_get_formated_price_currency($regular_price); ?></del>
                                    </div>
                                    <div class="wptravel-widget-trip-offer-price"><?php echo wptravel_get_formated_price_currency($trip_price); ?></div>
                                <?php else : ?>
                                    <div class="wptravel-widget-trip-offer-price">
                                        <?php echo wptravel_get_formated_price_currency($regular_price); ?>
                                    </div>
                                <?php endif; ?>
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
</div>