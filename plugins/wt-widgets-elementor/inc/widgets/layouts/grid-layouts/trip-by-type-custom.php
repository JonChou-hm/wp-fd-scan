<div class="wtwe-trips-by-type-wrapper wtwe-trips-layout-grid custom-design">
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
                <?php 
                    $template_id = absint( $settings['template_id'] );

					if ( $template_id ) {

						// Load Elementor template CSS.
						if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
							$css_file = new \Elementor\Core\Files\CSS\Post( $template_id );
							$css_file->enqueue();
						}

						// Render Elementor template with CSS.
						echo \Elementor\Plugin::instance()
							->frontend
							->get_builder_content_for_display( $template_id, true );
					}
                ?>
            </div>
    <?php
        }
    }
    wp_reset_postdata();
    ?>
</div>