<div class="wtwe-trips-by-type-wrapper wtwe-trips-layout-grid design-2">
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
                <div class="wtwe-trips-by-type-img-container 
							<?php
                            if ($settings['show_image'] != 'yes') {
                                echo 'wtwe-hidden';
                            }
                            ?>
					">
                    <a href="<?php esc_url(the_permalink($trip_id)); ?>" class="wtwe-trips-by-type-link">
                        <?php echo wp_kses_post(wptravel_get_post_thumbnail($trip_id, 'wp_travel_thumbnail')); ?>
                        <?php
                        if ($trip_price > 0 && $regular_price > $trip_price) {
                            $save = (1 - ((float) $trip_price / (float) $regular_price)) * 100;
                            $save = number_format($save, 2, '.', ',');
                            if ($settings['show_trip_minimal_badge'] == 'yes') {
                        ?>
                                <div class="wtwe-trips-by-type-discount 
									<?php
                                    if ($settings['show_trip_sale_badge'] != 'yes') {
                                        echo 'wtwe-hidden';
                                    }
                                    ?>
							">
                                    <?php echo esc_html($settings['minimal_badge_custom_text']); ?>
                                </div>
                            <?php } else { ?>
                                <div class="wtwe-trips-by-type-discount 
									<?php
                                    if ($settings['show_trip_sale_badge'] != 'yes') {
                                        echo 'wtwe-hidden';
                                    }
                                    ?>
							">
                                    <?php echo esc_html($save) . esc_html__('% off', 'wt-widgets-elementor'); ?>
                                </div>
                        <?php
                            }
                        }
                        ?>
                    </a>
                </div>
                <div class="wtwe-trips-by-type-body 
							<?php
                            if ($settings['show_body'] != 'yes') {
                                echo 'wtwe-hidden';
                            }
                            ?>
					">
                    <div class="wtwe-trips-by-type-inner-body">
                        <div class="wtwe-trips-by-type-header">
                            <div class="wtwe-trips-by-type-inner-header">
                                <div class="wtwe-trips-by-type-title-container 
									<?php
                                    if ($settings['show_trip_title'] != 'yes') {
                                        echo 'wtwe-hidden';
                                    }
                                    ?>
									">
                                    
                                        <h2 class="wtwe-trips-by-type-grid-title"><a href="<?php esc_url(the_permalink($trip_id)); ?>" class="wtwe-trips-by-type-link"><?php the_title(); ?> </a></h2>
                                   
                                </div>
                                <div class="wtwe-trips-by-type-grid-trip-rating 
									<?php
                                    if ($settings['show_trip_rating'] != 'yes') {
                                        echo 'wtwe-hidden';
                                    }
                                    ?>
									">
                                    <i class="<?php echo esc_attr($settings['trip_rating_icon']['value']); ?> <?php
                                                                                                                if ($settings['show_trip_rating_icon'] != 'yes') {
                                                                                                                    echo 'wtwe-hidden';
                                                                                                                }
                                                                                                                ?>
										" style="font-size:<?php echo esc_html($settings['trip_rating_icon_size']['size']) . esc_html($settings['trip_rating_icon_size']['unit']); ?>; color:<?php echo esc_html($settings['trip_rating_icon_color']); ?>;"></i>
                                    <?php
                                    echo esc_html(wptravel_get_average_rating($trip_id));
                                    if ($settings['show_trip_max_rating']) {
                                        echo '/5';
                                    }
                                    ?>
                                </div>
                            </div>
                            <div class="wtwe-trips-by-type-trip-category 
								<?php
                                if ($settings['show_tags'] != 'yes') {
                                    echo 'wtwe-hidden';
                                }
                                ?>
								">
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
                        </div>
                        <div class="wtwe-trips-by-type-content 
							<?php
                            if ($settings['show_excerpt'] != 'yes') {
                                echo 'wtwe-hidden';
                            }
                            ?>
							">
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
                        <?php if ($settings['show_trip_details'] == 'yes') { ?>
                            <div class="wtwe-trips-by-type-details">
                                <div class="wtwe-trips-by-type-pax">
                                    <i class="fa fa-user wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html($settings['trip_details_pax_icon_color']); ?>;"></i>
                                    <div class="wtwe-trips-by-type-details-value">
                                        <?php echo esc_html(wptravel_get_group_size($trip_id)); ?>
                                    </div>
                                </div>
                                <div class="wtwe-trips-by-type-datetime">
                                    <?php if ($is_fixed_departure) { ?>
                                        <i class="fa fa-calendar wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html($settings['trip_details_duration_icon_color']); ?>;"></i>
                                        <div class="wtwe-trips-by-type-details-value">
                                            <?php echo wp_kses_post(wptravel_get_fixed_departure_date($trip_id)); ?>
                                        </div>
                                    <?php } else { ?>
                                        <i class="fa fa-clock wtwe-trips-by-type-pax-icon" style="color:<?php echo esc_html($settings['trip_details_duration_icon_color']); ?>;"></i>
                                        <div class="wtwe-trips-by-type-details-value">
                                            <?php echo wp_kses_post(wp_travel_get_trip_durations($trip_id)); ?>
                                        </div>
                                    <?php } ?>
                                </div>
                            </div>
                        <?php } ?>

                        <?php if ($trip_price > 0) { ?>
                            <div class="wtwe-trips-by-type-pricing">
                                <div class="wtwe-trips-by-type-pricing-text 
									<?php
                                    if ($settings['show_price_label'] != 'yes') {
                                        echo 'wtwe-hidden';
                                    }
                                    ?>
									">
                                    <?php echo esc_html($settings['price_label']); ?>
                                </div>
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
                    </div>
                </div>
            </div>
    <?php
        }
    }
    wp_reset_postdata();
    ?>
</div>