<?php
  if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
  }
  
  // Shortcode
  function stsm_render_testimonials_shortcode( $atts ) {
    $atts = shortcode_atts(
        array(
          'id' => '',
        ),
        $atts,
        'stsm_testimonial'
    );

    $group_id = intval( $atts['id'] );

    if ( ! $group_id ) {
        return '';
    }

    $group_post = get_post( $group_id );

    if ( ! $group_post || $group_post->post_type !== 'stsm-group' ) {
      return '';
    }

    $display_type = get_post_meta( $group_id, '_stsm_group_display_type', true );
    $specific_ids = get_post_meta( $group_id, '_stsm_group_specific_ids', true );
    $order_by = get_post_meta( $group_id, '_stsm_order_by', true );
    $testi_order = get_post_meta( $group_id, '_stsm_testimonial_order', true );
    $hide_rating = get_post_meta( $group_id, '_stsm_hide_rating', true );
    $hide_reviewer_img = get_post_meta( $group_id, '_stsm_hide_reveiwer_img', true );
    $hide_quote = get_post_meta( $group_id, '_stsm_hide_quote_img', true );

    // Slider Settings
    $slides_desktop = get_post_meta( $group_id, '_stsm_slides_desktop', true );
    $slides_laptop = get_post_meta( $group_id, '_stsm_slides_laptop', true );
    $slides_tablet  = get_post_meta( $group_id, '_stsm_slides_tablet', true );
    $slides_mobile  = get_post_meta( $group_id, '_stsm_slides_mobile', true );
    $slides_desktop_gap = get_post_meta( $group_id, '_stsm_slides_desktop_gap', true );
    $slides_laptop_gap = get_post_meta( $group_id, '_stsm_slides_laptop_gap', true );
    $slides_tablet_gap  = get_post_meta( $group_id, '_stsm_slides_tablet_gap', true );
    $slides_mobile_gap  = get_post_meta( $group_id, '_stsm_slides_mobile_gap', true );
    $slider_autoplay = get_post_meta( $group_id, '_stsm_slider_autoplay', true );
    $slider_loop = get_post_meta( $group_id, '_stsm_slider_loop', true );
    $slider_navi = get_post_meta( $group_id, '_stsm_slider_navi', true );
    $slider_pagi = get_post_meta( $group_id, '_stsm_slider_pagi', true );

    // CSS
    $grid_desktop_col = get_post_meta( $group_id, '_stsm_grid_desktop_col', true );
    $grid_laptop_col = get_post_meta( $group_id, '_stsm_grid_laptop_col', true );
    $grid_tablet_col = get_post_meta( $group_id, '_stsm_grid_tablet_col', true );
    $grid_mobile_col = get_post_meta( $group_id, '_stsm_grid_mobile_col', true );
    
    $desktop_col_gap = get_post_meta( $group_id, '_stsm_desktop_col_gap', true );
    $laptop_col_gap = get_post_meta( $group_id, '_stsm_laptop_col_gap', true );
    $tablet_col_gap = get_post_meta( $group_id, '_stsm_tablet_col_gap', true );
    $mobile_col_gap = get_post_meta( $group_id, '_stsm_mobile_col_gap', true );

    $desktop_row_gap = get_post_meta( $group_id, '_stsm_desktop_row_gap', true );
    $laptop_row_gap = get_post_meta( $group_id, '_stsm_laptop_row_gap', true );
    $tablet_row_gap = get_post_meta( $group_id, '_stsm_tablet_row_gap', true );
    $mobile_row_gap = get_post_meta( $group_id, '_stsm_mobile_row_gap', true );

    $tsm_fdb_color = get_post_meta( $group_id, '_stsm_feedback_color', true );
    $stsm_item_bgcolor = get_post_meta( $group_id, '_stsm_item_bgcolor', true );
    $stsm_rating_color = get_post_meta( $group_id, '_stsm_rating_color', true );
    $stsm_name_color = get_post_meta( $group_id, '_stsm_name_color', true );
    $stsm_role_color = get_post_meta( $group_id, '_stsm_role_color', true );
    $stsm_company_color = get_post_meta( $group_id, '_stsm_company_color', true );

    $dynamic_css = '';
    $colors = [
      '--desktop-col' => $grid_desktop_col,
      '--laptop-col' => $grid_laptop_col,
      '--tablet-col' => $grid_tablet_col,
      '--mobile-col' => $grid_mobile_col,

      '--desktop-col-gap' => $desktop_col_gap,
      '--laptop-col-gap' => $laptop_col_gap,
      '--tablet-col-gap' => $tablet_col_gap,
      '--mobile-col-gap' => $mobile_col_gap,

      '--desktop-row-gap' => $desktop_row_gap,
      '--laptop-row-gap' => $laptop_row_gap,
      '--tablet-row-gap' => $tablet_row_gap,
      '--mobile-row-gap' => $mobile_row_gap,

      '--feedback-color' => $tsm_fdb_color,
      '--item-bgcolor' => $stsm_item_bgcolor,
      '--rating-color' => $stsm_rating_color,
      '--name-color' => $stsm_name_color,
      '--company-color' => $stsm_company_color,
      '--role-color' => $stsm_role_color,
    ];

    foreach ($colors as $key => $value) {
      if (!empty($value)) {
        $dynamic_css .= $key . ':' . esc_attr($value) . ';';
      }
    }


    // Slider Arguments
    $slider_settings = [
      'speed' => 1500,
      'breakpoints' => [
        1400 => [
          'slidesPerView' => $slides_desktop,
          'spaceBetween' => $slides_desktop_gap,
        ],
        1200 => [
          'slidesPerView' => $slides_laptop,
          'spaceBetween' => $slides_laptop_gap,
        ],
        768 => [
          'slidesPerView' => $slides_tablet,
          'spaceBetween' => $slides_tablet_gap,
        ],
        200 => [
          'slidesPerView' => $slides_mobile,
          'spaceBetween' => $slides_mobile_gap,
        ],
      ],
    ];

    if( '1' === $slider_loop ) {
      $slider_settings['loop'] = true;
    }

    if( '1' === $slider_autoplay ) {
      $slider_settings['autoplay'] = [
        'delay' => 2500,
        'disableOnInteraction' => false,
      ];
    }

    if( '1' === $slider_navi ) {
      $slider_settings['navigation'] = [
        'nextEl' => '.swiper-button-next',
        'prevEl' => '.swiper-button-prev',
      ];
    }

    if( '1' === $slider_pagi ) {
      $slider_settings['pagination'] = [
        'el' => '.swiper-pagination',
        'clickable' => true,
      ];
    }

    $slider_data = wp_json_encode( $slider_settings );


    // Arguments for WP_Query
    $query_args = array(
      'post_type'      => 'stsm-testimonial',
      'post_status'    => 'publish',
      'order' => $testi_order,
      'orderby' => $order_by,
    );

    if( 'all' === $display_type ) {
      $query_args['posts_per_page'] = -1;
    } else {
      $specific_ids_array = array_map( 'trim', explode( ',', $specific_ids ) );
      $query_args['post__in'] = $specific_ids_array;
    }

    // Fetch testimonials
    $query = new WP_Query( $query_args );
    $selected_layout = get_post_meta( $group_id, '_stsm_group_layout', true );

    if ( ! $query->have_posts() ) {
      return '<p>' . __( 'No testimonials found.', 'smooth-testimonials' ) . '</p>';
    }

    // Output
    ob_start();

    include STSM_FRONTEND_PATH . 'templates/'. $selected_layout .'.php';

    wp_reset_postdata();
    
    return ob_get_clean();
  }
  add_shortcode( 'stsm_testimonial', 'stsm_render_testimonials_shortcode' );
?>