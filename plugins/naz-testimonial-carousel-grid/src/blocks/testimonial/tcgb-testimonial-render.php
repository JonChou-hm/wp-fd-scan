<?php
/**
 * Render Testimonial Block
 *
 * @package Gutenium Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
};

if(!function_exists('render_rating')){
    function render_rating($total = 5, $rating = 5) {
        $fraction = round(($rating - floor($rating)) * 10) / 10;
        $filled = floor($rating);
        $empty = $total - ceil($rating);
    
        $output = '<div class="tcgb-star-rating">';
    
        // Filled stars
        if ($filled > 0) {
            for ($i = 0; $i < $filled; $i++) {
                $output .= '<svg id="Layer_1" data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 49.23 48.44">
                    <path d="M49.05,21.06a1.9,1.9,0,0,0,.46-2A1.93,1.93,0,0,0,48,17.8L33.3,15.63,26.74,1.88a1.93,1.93,0,0,0-3.48,0l-6.5,13.71L2,17.8A1.93,1.93,0,0,0,.49,19.1a1.9,1.9,0,0,0,.46,2L11.5,31.66v.86L9.1,47a1.9,1.9,0,0,0,.79,1.88,1.89,1.89,0,0,0,1.11.36,2,2,0,0,0,.92-.23l13-7.14L38.08,49a1.93,1.93,0,0,0,2.82-2l-2.39-14.2V31.69Z" transform="translate(-0.39 -0.78)"/>
                </svg>';
            }
        }
    
        // Fractional star
        if ($fraction > 0) {
            $output .= '<svg id="Layer_1" data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 49.23 48.44">';
            switch ($fraction) {
                case 0.1:
                    $output .= '<path d="M49.51,19.1A1.93,1.93,0,0,0,48,17.8L33.3,15.63,26.74,1.88a1.93,1.93,0,0,0-3.48,0l-6.5,13.71L2,17.8A1.93,1.93,0,0,0,.49,19.1a1.9,1.9,0,0,0,.46,2L11.62,31.78,9.1,47a1.9,1.9,0,0,0,.79,1.88,1.89,1.89,0,0,0,1.11.36,2,2,0,0,0,.92-.23l13-7.14L38.08,49a1.93,1.93,0,0,0,2.82-2L38.36,31.85,49.05,21.06A1.9,1.9,0,0,0,49.51,19.1ZM36.94,30.44a1.89,1.89,0,0,0-.53,1.67l2.49,15-13-7a1.88,1.88,0,0,0-1.84,0l-13,7,2.49-15a1.89,1.89,0,0,0-.53-1.67L7,24.33V19.08l10.05-1.51a1.93,1.93,0,0,0,1.45-1.08L25,2.83,31.5,16.5A1.94,1.94,0,0,0,33,17.57l14.58,2.19Z" transform="translate(-0.39 -0.78)"/>';
                    break;
                case 0.2:
                    $output .= '<path
                    d="M49.51,19.1A1.93,1.93,0,0,0,48,17.8L33.3,15.63,26.74,1.88a1.93,1.93,0,0,0-3.48,0l-6.5,13.71L2,17.8A1.93,1.93,0,0,0,.49,19.1a1.9,1.9,0,0,0,.46,2L11.62,31.78,9.1,47a1.9,1.9,0,0,0,.79,1.88,1.89,1.89,0,0,0,1.11.36,2,2,0,0,0,.92-.23l13-7.14L38.08,49a1.93,1.93,0,0,0,2.82-2L38.36,31.85,49.05,21.06A1.9,1.9,0,0,0,49.51,19.1ZM36.94,30.44a1.89,1.89,0,0,0-.53,1.67l2.49,15-13-7a1.88,1.88,0,0,0-1.84,0L11.5,46.94V44.76l2.09-12.65a1.89,1.89,0,0,0-.53-1.67L11.5,28.86V18.4l5.55-.83a1.93,1.93,0,0,0,1.45-1.08L25,2.83,31.5,16.5A1.94,1.94,0,0,0,33,17.57l14.58,2.19Z"
                    transform="translate(-0.39 -0.78)"
                  />';
                    break;
                case 0.3:
                    $output .= ' <path
                    d="M49.51,19.1A1.93,1.93,0,0,0,48,17.8L33.3,15.63,26.74,1.88a1.93,1.93,0,0,0-3.48,0l-6.5,13.71L2,17.8A1.93,1.93,0,0,0,.49,19.1a1.9,1.9,0,0,0,.46,2L11.5,31.66v.86L9.1,47a1.9,1.9,0,0,0,.79,1.88,1.89,1.89,0,0,0,1.11.36,2,2,0,0,0,.92-.23l13-7.14L38.08,49a1.93,1.93,0,0,0,2.82-2L38.36,31.85,49.05,21.06A1.9,1.9,0,0,0,49.51,19.1ZM36.94,30.44a1.89,1.89,0,0,0-.53,1.67l2.49,15-13-7a1.88,1.88,0,0,0-1.84,0L16,44.49V17.73l1.05-.16a1.93,1.93,0,0,0,1.45-1.08L25,2.83,31.5,16.5A1.94,1.94,0,0,0,33,17.57l14.58,2.19Z"
                    transform="translate(-0.39 -0.78)"
                  />';
                    break;
                case 0.4:
                    $output .= '<path
                    d="M49.51,19.1A1.93,1.93,0,0,0,48,17.8L33.3,15.63,26.74,1.88a1.93,1.93,0,0,0-3.48,0l-6.5,13.71L2,17.8A1.93,1.93,0,0,0,.49,19.1a1.9,1.9,0,0,0,.46,2L11.5,31.66v.86L9.1,47a1.9,1.9,0,0,0,.79,1.88,1.89,1.89,0,0,0,1.11.36,2,2,0,0,0,.92-.23l13-7.14L38.08,49a1.93,1.93,0,0,0,2.82-2L38.36,31.85,49.05,21.06A1.9,1.9,0,0,0,49.51,19.1ZM36.94,30.44a1.89,1.89,0,0,0-.53,1.67l2.49,15-13-7a1.88,1.88,0,0,0-1.84,0L20.5,42V12.28L25,2.83,31.5,16.5A1.94,1.94,0,0,0,33,17.57l14.58,2.19Z"
                    transform="translate(-0.39 -0.78)"
                  />';
                    break;
                case 0.5:
                    $output .= '<path d="M49.51,19.1A1.93,1.93,0,0,0,48,17.8L33.3,15.63,26.74,1.88a1.93,1.93,0,0,0-3.48,0l-6.5,13.71L2,17.8A1.93,1.93,0,0,0,.49,19.1a1.9,1.9,0,0,0,.46,2L11.5,31.66v.86L9.1,47a1.9,1.9,0,0,0,.79,1.88,1.89,1.89,0,0,0,1.11.36,2,2,0,0,0,.92-.23l13-7.14L38.08,49a1.93,1.93,0,0,0,2.82-2L38.36,31.85,49.05,21.06A1.9,1.9,0,0,0,49.51,19.1ZM36.94,30.44a1.89,1.89,0,0,0-.53,1.67l2.49,15-13-7a1.89,1.89,0,0,0-.92-.24v-37L31.5,16.5A1.94,1.94,0,0,0,33,17.57l14.58,2.19Z" transform="translate(-0.39 -0.78)"/>';
                    break;
                case 0.6:
                    $output .= '<path d="M49.51,19.1A1.93,1.93,0,0,0,48,17.8L33.3,15.63,26.74,1.88a1.93,1.93,0,0,0-3.48,0l-6.5,13.71L2,17.8A1.93,1.93,0,0,0,.49,19.1a1.9,1.9,0,0,0,.46,2L11.5,31.66v.86L9.1,47a1.9,1.9,0,0,0,.79,1.88,1.89,1.89,0,0,0,1.11.36,2,2,0,0,0,.92-.23l13-7.14L38.08,49a1.93,1.93,0,0,0,2.82-2L38.36,31.85,49.05,21.06A1.9,1.9,0,0,0,49.51,19.1ZM36.94,30.44a1.89,1.89,0,0,0-.53,1.67l2.49,15-13-7a1.89,1.89,0,0,0-.92-.24v-37L31.5,16.5A1.94,1.94,0,0,0,33,17.57l14.58,2.19Z" transform="translate(-0.39 -0.78)"/>';
                    break;
                case 0.7:
                    $output .= '<path d="M49.51,19.1A1.93,1.93,0,0,0,48,17.8L33.3,15.63,26.74,1.88a1.93,1.93,0,0,0-3.48,0l-6.5,13.71L2,17.8A1.93,1.93,0,0,0,.49,19.1a1.9,1.9,0,0,0,.46,2L11.5,31.66v.86L9.1,47a1.9,1.9,0,0,0,.79,1.88,1.89,1.89,0,0,0,1.11.36,2,2,0,0,0,.92-.23l13-7.14L38.08,49a1.93,1.93,0,0,0,2.82-2L38.36,31.85,49.05,21.06A1.9,1.9,0,0,0,49.51,19.1ZM36.94,30.44a1.89,1.89,0,0,0-.53,1.67l2.49,15-13-7a1.89,1.89,0,0,0-.92-.24v-37L31.5,16.5A1.94,1.94,0,0,0,33,17.57l14.58,2.19Z" transform="translate(-0.39 -0.78)"/>';
                    break;
                case 0.8:
                    $output .= '<path d="M49.51,19.1A1.93,1.93,0,0,0,48,17.8L33.3,15.63,26.74,1.88a1.93,1.93,0,0,0-3.48,0l-6.5,13.71L2,17.8A1.93,1.93,0,0,0,.49,19.1a1.9,1.9,0,0,0,.46,2L11.5,31.66v.86L9.1,47a1.9,1.9,0,0,0,.79,1.88,1.89,1.89,0,0,0,1.11.36,2,2,0,0,0,.92-.23l13-7.14L38.08,49a1.93,1.93,0,0,0,2.82-2L38.36,31.85,49.05,21.06A1.9,1.9,0,0,0,49.51,19.1ZM36.94,30.44a1.89,1.89,0,0,0-.53,1.67l2.49,15-13-7a1.89,1.89,0,0,0-.92-.24v-37L31.5,16.5A1.94,1.94,0,0,0,33,17.57l14.58,2.19Z" transform="translate(-0.39 -0.78)"/>';
                    break;
                case 0.9:
                    $output .= '<path d="M49.51,19.1A1.93,1.93,0,0,0,48,17.8L33.3,15.63,26.74,1.88a1.93,1.93,0,0,0-3.48,0l-6.5,13.71L2,17.8A1.93,1.93,0,0,0,.49,19.1a1.9,1.9,0,0,0,.46,2L11.5,31.66v.86L9.1,47a1.9,1.9,0,0,0,.79,1.88,1.89,1.89,0,0,0,1.11.36,2,2,0,0,0,.92-.23l13-7.14L38.08,49a1.93,1.93,0,0,0,2.82-2L38.36,31.85,49.05,21.06A1.9,1.9,0,0,0,49.51,19.1ZM36.94,30.44a1.89,1.89,0,0,0-.53,1.67l2.49,15-13-7a1.89,1.89,0,0,0-.92-.24v-37L31.5,16.5A1.94,1.94,0,0,0,33,17.57l14.58,2.19Z" transform="translate(-0.39 -0.78)"/>';
                    break;
            }
            $output .= '</svg>';
        }
    
        // Empty stars
        if ($empty > 0) {
            for ($j = 0; $j < $empty; $j++) {
                $output .= '<svg id="Layer_1" data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 49.23 48.44">
                    <path d="M49.62,18.85a1.9,1.9,0,0,0-1.54-1.29L33.4,15.38,26.84,1.63a1.92,1.92,0,0,0-3.47,0L16.86,15.34,2.13,17.56a1.92,1.92,0,0,0-1.08,3.25L11.73,31.53,9.21,46.73A1.93,1.93,0,0,0,11.1,49a2,2,0,0,0,.92-.23L25.07,41.6l13.11,7.14a1.93,1.93,0,0,0,2.82-2L38.46,31.6l10.7-10.79A1.92,1.92,0,0,0,49.62,18.85ZM37,30.19a1.94,1.94,0,0,0-.53,1.67L39,46.9l-13-7a1.88,1.88,0,0,0-1.84,0l-13,7,2.5-15a1.94,1.94,0,0,0-.53-1.67L2.57,19.51l14.59-2.19a2,2,0,0,0,1.45-1.08L25.08,2.58,31.6,16.25a2,2,0,0,0,1.45,1.07l14.58,2.19Z" transform="translate(-0.49 -0.53)"/>
                </svg>';
            }
        }
    
        $output .= '</div>';
    
        return $output;
    }
}
function tcgb_testimonial_render_content( $attributes, $content ) {

    $placeholder_image_url = plugin_dir_url(__FILE__) . '../../../includes/assets/img/placeholder-image.png';
    // $style = isset( $attributes['style'] ) ? $attributes['style'] : 'style-1';
    $unique_id = isset( $attributes['uniqueId'] ) ? $attributes['uniqueId'] : '';
    $additional_class = isset( $attributes['additionalClass'] ) ? $attributes['additionalClass'] : '';
    $id = isset( $attributes['id'] ) ? $attributes['id'] : '';
    $image_url = isset( $attributes['imageUrl'] ) ? $attributes['imageUrl'] : '';
    $container_width = isset( $attributes['containerWidth'] ) ? $attributes['containerWidth'] : 'container';
    $tag_name = isset( $attributes['titleTag'] ) ? $attributes['titleTag'] : 'h2';
    $show_navigation = isset( $attributes['showNavigation'] ) ? $attributes['showNavigation'] : true;
    $show_pagination = isset( $attributes['showSliderPagination'] ) ? $attributes['showSliderPagination'] : true;
    $autoplay = isset( $attributes['autoplay'] ) ? $attributes['autoplay'] : false;
    $hover_pause = isset( $attributes['hoverPause'] ) ? $attributes['hoverPause'] : false;
    $loop = isset( $attributes['loop'] ) ? $attributes['loop'] : true;
    $slides_per_view = isset($attributes['itemNumber']) ? $attributes['itemNumber'] : 3;
    $laptop_slides_per_view = isset($attributes['laptopItemNumber']) ? $attributes['laptopItemNumber'] : 3;
    $tab_land_slides_per_view = isset($attributes['tabLandItemNumber']) ? $attributes['tabLandItemNumber'] : 3;
    $tablet_slides_per_view = isset($attributes['tabletItemNumber']) ? $attributes['tabletItemNumber'] : 2;
    $mob_land_slides_per_view = isset($attributes['mobLandItemNumber']) ? $attributes['mobLandItemNumber'] : 2;
    $mobile_slides_per_view = isset($attributes['mobileItemNumber']) ? $attributes['mobileItemNumber'] : 1;
    $nav_next_text = isset($attributes['navNextText']) ? $attributes['navNextText'] : 'Next';
    $nav_prev_text = isset($attributes['navPrevText']) ? $attributes['navPrevText'] : 'Prev';
    $custom_nav_icon = isset( $attributes['customNavIcon'] ) ? $attributes['customNavIcon'] : false;
    $custom_nav_text = isset( $attributes['customNavText'] ) ? $attributes['customNavText'] : false;
    $navigation_prev_icon = isset( $attributes['navigationPrevIcon'] ) ? $attributes['navigationPrevIcon'] : 'left-arrow';
    $navigation_next_icon = isset( $attributes['navigationNextIcon'] ) ? $attributes['navigationNextIcon'] : 'right-arrow';
    $slides_gap = isset($attributes['itemGap']) ? $attributes['itemGap'] : 30;
    $slider_speed = isset($attributes['sliderSpeed']) ? $attributes['sliderSpeed'] : 1000;
    $autoplay_speed = isset($attributes['autoplaySpeed']) ? $attributes['autoplaySpeed'] : 2500;
    $grab_cursor = isset($attributes['grabCursor']) ? $attributes['grabCursor'] : false;
    $enable_keyboard = isset($attributes['enableKeyboard']) ? $attributes['enableKeyboard'] : false;
    $slider_effect = isset($attributes['sliderEffect']) ? $attributes['sliderEffect'] : 'slide';
    $pagination_type = isset($attributes['paginationType']) ? $attributes['paginationType'] : 'dot';
    $navigation_position = isset($attributes['paginationPosition']) ? $attributes['paginationPosition'] : 'inside';
    $template_type = isset($attributes['templateType']) ? $attributes['templateType'] : 'carousel';
    $testimonial_items = isset( $attributes['testimonialItems'] ) ? $attributes['testimonialItems'] : [[
        'id' => 1,
        'name' => 'John Doe',
        'designation' => 'Web Developer',
        'description' => 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Qui quaerat fugit quas veniam perferendis repudiandae sequi, dolore quisquam illum.',
        'imageUrl' => null,
        'rating' => 5,
    ],
    [
        'id' => 2,
        'name' => 'John Doe',
        'designation' => 'Apps Developer',
        'description' => 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Qui quaerat fugit quas veniam perferendis repudiandae sequi, dolore quisquam illum.',
        'imageUrl' => null,
        'rating' => 5,
    ],
    [
        'id' => 3,
        'name' => 'John Doe',
        'designation' => 'Web Designer',
        'description' => 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Qui quaerat fugit quas veniam perferendis repudiandae sequi, dolore quisquam illum.',
        'imageUrl' => null,
        'rating' => 5,
    ],
    [
        'id' => 4,
        'name' => 'John Doe',
        'designation' => 'Web Designer',
        'description' => 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Qui quaerat fugit quas veniam perferendis repudiandae sequi, dolore quisquam illum.',
        'imageUrl' => null,
        'rating' => 5,
    ],];

    ob_start();
    $allowed_tags = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'span', 'div'];
    echo '<div class="' . esc_attr( $unique_id ) . ' ' . esc_attr( $container_width ) . ( $additional_class ? ' ' . esc_attr( $additional_class ) : '' ) . ' ' . esc_attr( $navigation_position ) . ' wp-block-tcgb-testimonial style-2">';
    if ( ! empty( $testimonial_items ) ) {

        echo '<div class="' . esc_attr( $template_type === 'carousel' ? 'swiper' : '' ) . ' tcgb-testimonial-slider" id="' . esc_attr( $unique_id ) . '"';
        echo ' data-slider-options=\'' . wp_json_encode([
            'autoplay' => $autoplay,
            'hoverPause' => $hover_pause,
            'loop' => $loop,
            'grabCursor' => $grab_cursor,
            'enableKeyboard' => $enable_keyboard,
            'slidesPerView' => $slides_per_view,
            'laptopSlidesPerView' => $laptop_slides_per_view,
            'tabLandSlidesPerView' => $tab_land_slides_per_view,
            'tabletSlidesPerView' => $tablet_slides_per_view,
            'mobLandSlidesPerView' => $mob_land_slides_per_view,
            'mobileSlidesPerView' => $mobile_slides_per_view, 
            'slidesGap' => $slides_gap,
            'sliderSpeed' => $slider_speed,
            'sliderEffect' => $slider_effect,
            'paginationType' => $pagination_type,
            'autoplaySpeed' => $autoplay_speed,
            'templateType' => $template_type
        ]) . '\'>';
        echo '<div class="' . ($template_type === 'carousel' ? 'swiper-wrapper ' : 'grid-wrap') . ' tcgb-testimonial-item-wrapper"' .
             ($id ? ' id="' . esc_attr($id) . '"' : '') . 
             (isset($image_url) && $image_url ? ' style="background-image: url(' . esc_url($image_url) . ');"' : '') . '>';
        
        foreach ( $testimonial_items as $item ) {
            echo '<div class="' . ($template_type === 'carousel' ? 'swiper-slide ' : '') . 'tcgb-testimonial-item">';
            echo '<div class="client-info-wrap">';
            echo '<div class="client-img">';
            if ( isset( $item['imageUrl']['url'] ) && $item['imageUrl']['url'] ) {
                echo '<img src="' . esc_url( $item['imageUrl']['url'] ) . '" alt="' . esc_attr( $item['name'] ) . '">';
            } else {
                echo '<img src="' . esc_url( $placeholder_image_url ) . '" alt="Placeholder Media">';
            }
            echo '</div>';
            echo '<div class="client-info">';
            if (in_array($tag_name, $allowed_tags, true)) {
                echo '<' . esc_html($tag_name) . ' class="testimonial-title">' . esc_html($item['name'] ) . '</' . esc_html($tag_name) . '>';
            }
            echo '<div class="testimonial-designation">'. esc_html( $item['designation'] ) .'</div>';
            echo '</div>';
            echo '</div>';
            echo '<div class="review-info">';
            echo '<div class="star-rating">';
            $allowed_html = array(
                'div' => array('class' => true),
                'span' => array('class' => true),
                'i'    => array('class' => true),
                'svg'  => array(
                    'viewbox'     => true,
                    'aria-hidden' => true,
                ),
                'use'  => array(
                    'href'        => true,
                    'xlink:href'  => true,
                ),
                'path' => array(
                    'd'           => true,
                    'fill'        => true,
                ),
            );
            echo wp_kses( render_rating(), $allowed_html );
            echo '</div>';
            echo '<p class="testimonial-description">'. esc_html( $item['description'] ) .'</p>';
            echo '</div>';
            echo '</div>';
        }
        echo '</div>';
        echo '</div>';
        if($show_navigation && $template_type === 'carousel' && $slider_effect !== 'marquee'){
            echo '<div class="bwdpcb-navigation' . ($custom_nav_icon || $custom_nav_text ? ' bwdpcb-remove-icon' : '') . '">';
            echo '<div class="swiper-button-next swiper-nav ' . esc_attr( $unique_id . '-next' ) . '">';
            if ($custom_nav_text) {
                echo '<span class="swiper-nav-text">' . esc_html( $nav_next_text ) . '</span>';
               }
           if ($custom_nav_icon && !$custom_nav_text) {
               include plugin_dir_path( __FILE__ ) . '../../../includes/blocks/slider-icons.php';
               $value = $slider_icons[$navigation_next_icon];
                echo '<span class="swiper-nav-text">' . esc_html( $value ) . '</span>';
           }
           echo '</div>';
           echo '<div class="swiper-button-prev swiper-nav ' . esc_attr( $unique_id . '-prev' ) . '">';
           if ($custom_nav_text) {
               echo '<span class="swiper-nav-text">' . esc_html( $nav_prev_text ) . '</span>';
           }
           if ($custom_nav_icon && !$custom_nav_text) {
            $value = $slider_icons[$navigation_prev_icon];
               echo '<span class="swiper-nav-text">' . esc_html( $value ) . '</span>';
           }
           echo '</div>';
           echo '</div>';         
       }
   
       if ($template_type === "carousel" && $show_pagination && $slider_effect !== 'marquee') {
           echo '<div class="swiper-pagination ' . esc_attr( $unique_id . '-pagination' ) . '"></div>';
       }
        

    }
    
    
    echo '</div>';

    $markup = ob_get_clean();

    return $markup;
}
