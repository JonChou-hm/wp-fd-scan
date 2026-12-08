<?php
  if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
  }
  

// Add Meta Box
function stsm_meta_boxes() {

    $meta_boxes = array(
        array(
            'id'       => 'stsm_reviewer_info',
            'title'    => __( 'Reviewer Information', 'smooth-testimonials' ),
            'callback' => 'stsm_reviewer_info_meta_box_callback',
            'post_type'=> 'stsm-testimonial',
            'context'  => 'normal',
            'priority' => 'high',
        ),
        array(
            'id'       => 'stsm_group_shortcode',
            'title'    => __( 'Group Shortcode', 'smooth-testimonials' ),
            'callback' => 'stsm_group_shortcode_meta_box_callback',
            'post_type'=> 'stsm-group',
            'context'  => 'side',
            'priority' => 'default',
        ),
        array(
            'id'       => 'stsm_layout_meta_box',
            'title'    => __( 'Testimonial Layout', 'smooth-testimonials' ),
            'callback' => 'stsm_layout_meta_box_callback',
            'post_type'=> 'stsm-group',
            'context'  => 'normal',
            'priority' => 'default',
        ),
        array(
            'id'       => 'stsm_settings_tabs_meta_box',
            'title'    => __( 'Settings Tabs', 'smooth-testimonials' ),
            'callback' => 'stsm_settings_tabs_meta_box_callback',
            'post_type'=> 'stsm-group',
            'context'  => 'normal',
            'priority' => 'default',
        ),

    );


    // Register Meta Box
    foreach( $meta_boxes as $metabox ) {
        add_meta_box(
            $metabox['id'], // ID
            $metabox['title'], // Title
            $metabox['callback'], // Callback
            $metabox['post_type'], // Post Type
            $metabox['context'], // Context
            $metabox['priority'] // Priority
        );  
    }
}
add_action( 'add_meta_boxes', 'stsm_meta_boxes' );

// 
// Reviewer Info Callback
// 
function stsm_reviewer_info_meta_box_callback( $post ) {
    wp_nonce_field( 'stsm_save_reviewer_info', 'stsm_reviewer_info_nonce' );

    // Retrieve existing values
    $reviewer_name  = get_post_meta( $post->ID, '_stsm_reviewer_name', true );
    $reviewer_role  = get_post_meta( $post->ID, '_stsm_reviewer_role', true );
    $reviewer_company  = get_post_meta( $post->ID, '_stsm_reviewer_company', true );
    $reviewer_image = get_post_meta( $post->ID, '_stsm_reviewer_image', true );
    ?>
    <div class="stsm-field-wrapper">
      <label for="stsm_reviewer_name"><?php echo esc_html__( 'Full Name', 'smooth-testimonials' ); ?></label>
      <input type="text" id="stsm_reviewer_name" name="stsm_reviewer_name" value="<?php echo esc_attr( $reviewer_name ); ?>" class="widefat">
    </div>
    <div class="stsm-field-wrapper">
      <label for="stsm_reviewer_role"><?php echo esc_html__( 'Designation', 'smooth-testimonials' ); ?></label>
      <input type="text" id="stsm_reviewer_role" name="stsm_reviewer_role" value="<?php echo esc_attr( $reviewer_role ); ?>" class="widefat">
    </div>
    <div class="stsm-field-wrapper">
      <label for="stsm_reviewer_company"><?php echo esc_html__( 'Company', 'smooth-testimonials' ); ?></label>
      <input type="text" id="stsm_reviewer_company" name="stsm_reviewer_company" value="<?php echo esc_attr( $reviewer_company ); ?>" class="widefat">
    </div>
    <div class="stsm-field-wrapper">
      <label for="stsm_reviewer_image"><?php echo esc_html__( 'Image URL', 'smooth-testimonials' ); ?></label>
      <input type="text" id="stsm_reviewer_image" name="stsm_reviewer_image" value="<?php echo esc_url( $reviewer_image ); ?>" class="widefat">
    </div>
    <div class="stsm-field-wrapper">
        <label for="stsm_reviewer_rating"><?php echo esc_html__( 'Rating', 'smooth-testimonials' ); ?></label>
        <div class="rating-group">
            <?php $saved_rating = get_post_meta( $post->ID, '_stsm_reviewer_rating', true ); ?>
            
            <input disabled checked class="rating__input rating__input--none" name="rating" id="rating-none" value="0" type="radio" <?php checked( $saved_rating, 0 ); ?>>
            <label aria-label="1 star" class="rating__label" for="rating-1"><i class="rating__icon rating__icon--star fa fa-star"></i></label>
            <input class="rating__input" name="rating" id="rating-1" value="1" type="radio" <?php checked( $saved_rating, 1 ); ?>>
            <label aria-label="2 stars" class="rating__label" for="rating-2"><i class="rating__icon rating__icon--star fa fa-star"></i></label>
            <input class="rating__input" name="rating" id="rating-2" value="2" type="radio" <?php checked( $saved_rating, 2 ); ?>>
            <label aria-label="3 stars" class="rating__label" for="rating-3"><i class="rating__icon rating__icon--star fa fa-star"></i></label>
            <input class="rating__input" name="rating" id="rating-3" value="3" type="radio" <?php checked( $saved_rating, 3 ); ?>>
            <label aria-label="4 stars" class="rating__label" for="rating-4"><i class="rating__icon rating__icon--star fa fa-star"></i></label>
            <input class="rating__input" name="rating" id="rating-4" value="4" type="radio" <?php checked( $saved_rating, 4 ); ?>>
            <label aria-label="5 stars" class="rating__label" for="rating-5"><i class="rating__icon rating__icon--star fa fa-star"></i></label>
            <input class="rating__input" name="rating" id="rating-5" value="5" type="radio" <?php checked( $saved_rating, 5 ); ?>>
        </div>
    </div>

    <?php
}

// Save Meta Box Data
function stsm_save_reviewer_info( $post_id ) {
    // Check nonce
    if ( ! isset( $_POST['stsm_reviewer_info_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['stsm_reviewer_info_nonce'] ) ), 'stsm_save_reviewer_info' ) ) {
        return;
    }

    // Check autosave
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }

    // Check permissions
    if ( isset( $_POST['post_type'] ) && 'stsm-testimonial' === $_POST['post_type'] ) {
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }
    }

    // Sanitize and save data
    if ( isset( $_POST['stsm_reviewer_name'] ) ) {
        update_post_meta( $post_id, '_stsm_reviewer_name', sanitize_text_field( wp_unslash( $_POST['stsm_reviewer_name'] ) ) );
    }

    if ( isset( $_POST['stsm_reviewer_role'] ) ) {
        update_post_meta( $post_id, '_stsm_reviewer_role', sanitize_text_field( wp_unslash( $_POST['stsm_reviewer_role'] ) ) );
    }

    if ( isset( $_POST['stsm_reviewer_company'] ) ) {
        update_post_meta( $post_id, '_stsm_reviewer_company', sanitize_text_field( wp_unslash( $_POST['stsm_reviewer_company'] ) ) );
    }

    if ( isset( $_POST['stsm_reviewer_image'] ) ) {
        update_post_meta( $post_id, '_stsm_reviewer_image', esc_url_raw( wp_unslash( $_POST['stsm_reviewer_image'] ) ) );
    }

    if ( isset( $_POST['rating'] ) ) {
        update_post_meta( $post_id, '_stsm_reviewer_rating', intval( $_POST['rating'] ) );
    }
}
add_action( 'save_post', 'stsm_save_reviewer_info' );


// 
// Shortcode Callback
// 
function stsm_group_shortcode_meta_box_callback( $post ) {
    // Retrieve the shortcode
    $shortcode = get_post_meta( $post->ID, '_stsm_group_shortcode', true );

    // Display the shortcode with click-to-copy functionality
    if ( $shortcode ) {
        echo '<p>' . esc_html__( 'Click the shortcode below to copy it.', 'smooth-testimonials' ) . '</p>';
        echo '<input type="text" id="stsm-group-shortcode" value="' . esc_attr( $shortcode ) . '" readonly class="widefat" style="cursor: pointer;">';
        echo '<p id="stsm-copy-message" style="color: green; display: none;">' . esc_html__( 'Shortcode copied!', 'smooth-testimonials' ) . '</p>';
    } else {
        echo '<p>' . esc_html__( 'Save the post to generate a shortcode.', 'smooth-testimonials' ) . '</p>';
    }
}


// 
// Testimonial Layout Callback
// 
function stsm_layout_meta_box_callback( $post ) {
    $selected_layout = get_post_meta( $post->ID, '_stsm_group_layout', true );

    wp_nonce_field( 'stsm_save_layout', 'stsm_layout_nonce' );

    $layouts = [
        'grid-1' => __( 'Grid Layout 1', 'smooth-testimonials' ),
        'grid-2' => __( 'Grid Layout 2', 'smooth-testimonials' ),
        'list-1' => __( 'List Layout 1', 'smooth-testimonials' ),
        'list-2' => __( 'List Layout 2', 'smooth-testimonials' ),
        'slider-1' => __( 'Slider Layout 1', 'smooth-testimonials' ),
        'slider-2' => __( 'Slider Layout 2', 'smooth-testimonials' ),
    ];
    
    ?>
    <div class="stsm-settings-item">
        <div class="label">
            <label for="stsm_group_layout"><?php echo esc_html__( 'Select a Layout', 'smooth-testimonials' ); ?></label>
        </div>
        <div class="input">
            <select name="stsm_group_layout" id="stsm_group_layout" class="widvefat">
                <?php
                foreach ( $layouts as $value => $label ) {
                    echo '<option value="' . esc_attr( $value ) . '" ' . selected( $selected_layout, $value, false ) . '>' . esc_html( $label ) . '</option>';
                }
                ?>
            </select>
        </div>
    </div>
    <?php
}

function stsm_save_layout_meta_box( $post_id ) {
    // Check nonce
    if ( ! isset( $_POST['stsm_layout_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['stsm_layout_nonce'] ) ), 'stsm_save_layout' ) ) {
        return;
    }

    // Check for autosave
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }

    // Check user permissions
    if ( isset( $_POST['post_type'] ) && 'stsm-group' === $_POST['post_type'] && ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    // Save the selected layout
    if ( isset( $_POST['stsm_group_layout'] ) ) {
        update_post_meta( $post_id, '_stsm_group_layout', sanitize_text_field( wp_unslash( $_POST['stsm_group_layout'] ) ) );
    }
}
add_action( 'save_post', 'stsm_save_layout_meta_box' );


// 
// Settings Callback Function
// 
function stsm_settings_tabs_meta_box_callback( $post ) {
    wp_nonce_field( 'stsm_save_settings_tabs', 'stsm_settings_tabs_nonce' );
    
    $select_layout = get_post_meta( $post->ID, '_stsm_group_layout', true );
    $selected_layout = preg_replace('/-\d+$/', '', $select_layout);
    ?>
    <div class="stsm-settings-tabs-wrapper">
        <nav class="stsm-settings-tabs-nav">
            <ul>
                <li class="stsm-settings-tab active" data-tab="settings-tab1"><?php echo esc_html__( 'General Settings', 'smooth-testimonials' ); ?></li>
                <li class="stsm-settings-tab" data-tab="settings-tab2"><?php echo esc_html__( 'Display Settings', 'smooth-testimonials' ); ?></li>
                <li class="stsm-settings-tab" data-tab="settings-tab3"><?php echo esc_html__( 'Testimonial Style', 'smooth-testimonials' ); ?></li>
                <?php if( 'slider' === $selected_layout ) { ?>
                <li class="stsm-settings-tab" data-tab="settings-tab4"><?php echo esc_html__( 'Slider Settings', 'smooth-testimonials' ); ?></li>
                <?php } ?>
            </ul>
        </nav>
        <div class="stsm-settings-tabs-content">
            <div id="settings-tab1" class="stsm-settings-tab-content active">
                <?php
                $display_type = get_post_meta( $post->ID, '_stsm_group_display_type', true );
                $specific_ids = get_post_meta( $post->ID, '_stsm_group_specific_ids', true );
                $order_by = get_post_meta( $post->ID, '_stsm_order_by', true );
                $testi_order = get_post_meta( $post->ID, '_stsm_testimonial_order', true );

                $testimonial_options = [
                    'all' => __( 'Display All Testimonials', 'smooth-testimonials' ),
                    'specific' => __( 'Display Specific Testimonials', 'smooth-testimonials' ),
                ];

                $testimonial_order_by = [
                    'title' => __( 'Title', 'smooth-testimonials' ),
                    'date' => __( 'Date', 'smooth-testimonials' ),
                ];

                $testimonial_order = [
                    'ASC' => __( 'Asending', 'smooth-testimonials' ),
                    'DESC' => __( 'Desending', 'smooth-testimonials' ),
                ];
                ?>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Select Testimonials to Display:', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <select name="stsm_group_display_type" id="stsm_group_display_type" class="widefat">
                            <?php foreach ( $testimonial_options as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $display_type, $value ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="stsm-settings-item" id="stsm_specific_ids_container" style="display: <?php echo $display_type === 'specific' ? 'grid' : 'none'; ?>;">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Enter Testimonial IDs:', 'smooth-testimonials' ); ?></h2>
                        <p><?php echo esc_html__( '(separated by comma)', 'smooth-testimonials' ); ?></p>
                    </div>
                    <div class="input">
                        <input type="text" name="stsm_group_specific_ids" id="stsm_group_specific_ids" 
                        value="<?php echo esc_attr( $specific_ids ); ?>" class="widefat">
                    </div>
                </div>

                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Order By:', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <select name="stsm_order_by" id="stsm_order_by" class="widefat">
                            <?php foreach ( $testimonial_order_by as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $order_by, $value ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Order:', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <select name="stsm_testimonial_order" id="stsm_testimonial_order" class="widefat">
                            <?php foreach ( $testimonial_order as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $testi_order, $value ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div id="settings-tab2" class="stsm-settings-tab-content">
                <?php 
                $hide_rating = get_post_meta( $post->ID, '_stsm_hide_rating', true );
                $hide_reviewer_img = get_post_meta( $post->ID, '_stsm_hide_reveiwer_img', true );
                $hide_quote = get_post_meta( $post->ID, '_stsm_hide_quote_img', true );

                ?>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Hide Rating', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <label class="stsm-switch">
                            <input type="checkbox" name="stsm_hide_rating" value="1" <?php checked( $hide_rating, '1' ); ?> />
                            <span class="stsm-slider"></span>
                        </label>
                    </div>
                </div>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Hide Author Image', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <label class="stsm-switch">
                            <input type="checkbox" name="stsm_hide_reveiwer_img" value="1" <?php checked( $hide_reviewer_img, '1' ); ?> />
                            <span class="stsm-slider"></span>
                        </label>
                    </div>
                </div>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Hide Quote Image', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <label class="stsm-switch">
                            <input type="checkbox" name="stsm_hide_quote_img" value="1" <?php checked( $hide_quote, '1' ); ?> />
                            <span class="stsm-slider"></span>
                        </label>
                    </div>
                </div>

            </div>
            <div id="settings-tab3" class="stsm-settings-tab-content">
                <?php
                    $grid_desktop = get_post_meta( $post->ID, '_stsm_grid_desktop_col', true );
                    $grid_laptop = get_post_meta( $post->ID, '_stsm_grid_laptop_col', true );
                    $grid_tablet = get_post_meta( $post->ID, '_stsm_grid_tablet_col', true );
                    $grid_mobile = get_post_meta( $post->ID, '_stsm_grid_mobile_col', true );
                    $desktop_col_gap = get_post_meta( $post->ID, '_stsm_desktop_col_gap', true );
                    $laptop_col_gap = get_post_meta( $post->ID, '_stsm_laptop_col_gap', true );
                    $tablet_col_gap = get_post_meta( $post->ID, '_stsm_tablet_col_gap', true );
                    $mobile_col_gap = get_post_meta( $post->ID, '_stsm_mobile_col_gap', true );
                    $desktop_row_gap = get_post_meta( $post->ID, '_stsm_desktop_row_gap', true );
                    $laptop_row_gap = get_post_meta( $post->ID, '_stsm_laptop_row_gap', true );
                    $tablet_row_gap = get_post_meta( $post->ID, '_stsm_tablet_row_gap', true );
                    $mobile_row_gap = get_post_meta( $post->ID, '_stsm_mobile_row_gap', true );
                ?>

                <?php if( 'grid' === $selected_layout ) { ?>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Grid Column', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="slider-cols">
                        <div class="input">
                            <label><?php echo esc_html__( 'Desktop', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_grid_desktop_col" value="<?php echo esc_attr( $grid_desktop ); ?>" class="widefat">
                        </div>
                        <div class="input">
                            <label><?php echo esc_html__( 'Laptop', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_grid_laptop_col" value="<?php echo esc_attr( $grid_laptop ); ?>" class="widefat">
                        </div>
                        <div class="input">
                            <label><?php echo esc_html__( 'Tablet', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_grid_tablet_col" value="<?php echo esc_attr( $grid_tablet ); ?>" class="widefat">
                        </div>
                        <div class="input">
                            <label><?php echo esc_html__( 'Mobile', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_grid_mobile_col" value="<?php echo esc_attr( $grid_mobile ); ?>" class="widefat">
                        </div>
                    </div>
                </div>

                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Column Gap', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="slider-cols">
                        <div class="input">
                            <label><?php echo esc_html__( 'Desktop', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_desktop_col_gap" value="<?php echo esc_attr( $desktop_col_gap ); ?>" class="widefat">
                        </div>
                        <div class="input">
                            <label><?php echo esc_html__( 'Laptop', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_laptop_col_gap" value="<?php echo esc_attr( $laptop_col_gap ); ?>" class="widefat">
                        </div>
                        <div class="input">
                            <label><?php echo esc_html__( 'Tablet', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_tablet_col_gap" value="<?php echo esc_attr( $tablet_col_gap ); ?>" class="widefat">
                        </div>
                        <div class="input">
                            <label><?php echo esc_html__( 'Mobile', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_mobile_col_gap" value="<?php echo esc_attr( $mobile_col_gap ); ?>" class="widefat">
                        </div>
                    </div>
                </div>
                <?php } ?>

                <?php if( 'slider' != $selected_layout ) { ?>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Row Gap', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="slider-cols">
                        <div class="input">
                            <label><?php echo esc_html__( 'Desktop', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_desktop_row_gap" value="<?php echo esc_attr( $desktop_row_gap ); ?>" class="widefat">
                        </div>
                        <div class="input">
                            <label><?php echo esc_html__( 'Laptop', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_laptop_row_gap" value="<?php echo esc_attr( $laptop_row_gap ); ?>" class="widefat">
                        </div>
                        <div class="input">
                            <label><?php echo esc_html__( 'Tablet', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_tablet_row_gap" value="<?php echo esc_attr( $tablet_row_gap ); ?>" class="widefat">
                        </div>
                        <div class="input">
                            <label><?php echo esc_html__( 'Mobile', 'smooth-testimonials' ); ?></label>
                            <input type="number" name="stsm_mobile_row_gap" value="<?php echo esc_attr( $mobile_row_gap ); ?>" class="widefat">
                        </div>
                    </div>
                </div>
                <?php } ?>

                <h2 class="heading"><?php echo esc_html__( 'Testimonial Item', 'smooth-testimonials' ); ?></h2>
                <hr>
                <?php
                $stsm_item_bgcolor = get_post_meta( $post->ID, '_stsm_item_bgcolor', true );
                ?>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Background Color', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <input type="color" name="stsm_item_bgcolor" value="<?php echo esc_attr( $stsm_item_bgcolor ); ?>">
                    </div>
                </div>

                <!-- Content -->
                <h2 class="heading"><?php echo esc_html__( 'Testimonial Content', 'smooth-testimonials' ); ?></h2>
                <hr>
                <?php
                $tsm_fdb_color = get_post_meta( $post->ID, '_stsm_feedback_color', true );
                ?>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Color', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <input type="color" name="stsm_feedback_color" value="<?php echo esc_attr( $tsm_fdb_color ); ?>">
                    </div>
                </div>

                

                <h2 class="heading"><?php echo esc_html__( 'Rating', 'smooth-testimonials' ); ?></h2>
                <hr>
                <?php $stsm_rating_color = get_post_meta( $post->ID, '_stsm_rating_color', true ); ?>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Color', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <input type="color" name="stsm_rating_color" value="<?php echo esc_attr( $stsm_rating_color ); ?>">
                    </div>
                </div>
                
                <h2 class="heading"><?php echo esc_html__( 'Reviewer Name', 'smooth-testimonials' ); ?></h2>
                <hr>
                <?php $stsm_name_color = get_post_meta( $post->ID, '_stsm_name_color', true ); ?>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Color', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <input type="color" name="stsm_name_color" value="<?php echo esc_attr( $stsm_name_color ); ?>">
                    </div>
                </div>

                <h2 class="heading"><?php echo esc_html__( 'Reviewer Designation', 'smooth-testimonials' ); ?></h2>
                <hr>
                <?php $stsm_role_color = get_post_meta( $post->ID, '_stsm_role_color', true ); ?>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Color', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <input type="color" name="stsm_role_color" value="<?php echo esc_attr( $stsm_role_color ); ?>">
                    </div>
                </div>

                <h2 class="heading"><?php echo esc_html__( 'Reviewer Company', 'smooth-testimonials' ); ?></h2>
                <hr>
                <?php $stsm_company_color = get_post_meta( $post->ID, '_stsm_company_color', true ); ?>
                <div class="stsm-settings-item">
                    <div class="label">
                        <h2 class="title"><?php echo esc_html__( 'Color', 'smooth-testimonials' ); ?></h2>
                    </div>
                    <div class="input">
                        <input type="color" name="stsm_company_color" value="<?php echo esc_attr( $stsm_company_color ); ?>">
                    </div>
                </div>

            </div>
            <?php
            if( 'slider' === $selected_layout ) { ?>
            <div id="settings-tab4" class="stsm-settings-tab-content">
                <div class="stsm-slider-s-tabs-container"> 
                    <nav class="stsm-slider-s-tabs-nav">
                        <ul>
                            <li class="stsm-slider-s-tab active" data-tab="slider-s-tab1"><?php echo esc_html__( 'Slider Options', 'smooth-testimonials' ); ?></li>
                            <li class="stsm-slider-s-tab" data-tab="slider-s-tab2"><?php echo esc_html__( 'Navigation', 'smooth-testimonials' ); ?></li>
                            <li class="stsm-slider-s-tab" data-tab="slider-s-tab3"><?php echo esc_html__( 'Paginaton', 'smooth-testimonials' ); ?></li>
                        </ul>
                    </nav>
                    <div class="stsm-slider-s-tabs-content">
                        <div id="slider-s-tab1" class="stsm-slider-s-tab-content active">
                            <?php
                            $slides_desktop = get_post_meta( $post->ID, '_stsm_slides_desktop', true ) ?: 3;
                            $slides_laptop = get_post_meta( $post->ID, 'stsm_slides_laptop', true ) ?: 3;
                            $slides_tablet  = get_post_meta( $post->ID, '_stsm_slides_tablet', true ) ?: 2;
                            $slides_mobile  = get_post_meta( $post->ID, '_stsm_slides_mobile', true ) ?: 1;

                            $slides_desktop_gap = get_post_meta( $post->ID, '_stsm_slides_desktop_gap', true ) ?: 30;
                            $slides_laptop_gap = get_post_meta( $post->ID, 'stsm_slides_laptop_gap', true ) ?: 25;
                            $slides_tablet_gap  = get_post_meta( $post->ID, '_stsm_slides_tablet_gap', true ) ?: 20;
                            $slides_mobile_gap  = get_post_meta( $post->ID, '_stsm_slides_mobile_gap', true ) ?: 15;

                            $slider_autoplay = get_post_meta( $post->ID, '_stsm_slider_autoplay', true );
                            $slider_loop = get_post_meta( $post->ID, '_stsm_slider_loop', true );
                            ?>
                            <div class="stsm-settings-item">
                                <div class="label">
                                    <h2 class="title"><?php echo esc_html__( 'Slides Per View', 'smooth-testimonials' ); ?></h2>
                                </div>
                                <div class="slider-cols">
                                    <div class="input">
                                        <label><?php echo esc_html__( 'Desktop', 'smooth-testimonials' ); ?></label>
                                        <input type="number" name="stsm_slides_desktop" value="<?php echo esc_attr( $slides_desktop ); ?>" class="widefat">
                                    </div>
                                    <div class="input">
                                        <label><?php echo esc_html__( 'Laptop', 'smooth-testimonials' ); ?></label>
                                        <input type="number" name="stsm_slides_laptop" value="<?php echo esc_attr( $slides_laptop ); ?>" class="widefat">
                                    </div>
                                    <div class="input">
                                        <label><?php echo esc_html__( 'Tablet', 'smooth-testimonials' ); ?></label>
                                        <input type="number" name="stsm_slides_tablet" value="<?php echo esc_attr( $slides_tablet ); ?>" class="widefat">
                                    </div>
                                    <div class="input">
                                        <label><?php echo esc_html__( 'Mobile', 'smooth-testimonials' ); ?></label>
                                        <input type="number" name="stsm_slides_mobile" value="<?php echo esc_attr( $slides_mobile ); ?>" class="widefat">
                                    </div>
                                </div>
                            </div>

                            <div class="stsm-settings-item">
                                <div class="label">
                                    <h2 class="title"><?php echo esc_html__( 'Slides Gap', 'smooth-testimonials' ); ?></h2>
                                </div>
                                <div class="slider-cols">
                                    <div class="input">
                                        <label><?php echo esc_html__( 'Desktop', 'smooth-testimonials' ); ?></label>
                                        <input type="number" name="stsm_slides_desktop_gap" value="<?php echo esc_attr( $slides_desktop_gap ); ?>" class="widefat">
                                    </div>
                                    <div class="input">
                                        <label><?php echo esc_html__( 'Laptop', 'smooth-testimonials' ); ?></label>
                                        <input type="number" name="stsm_slides_laptop_gap" value="<?php echo esc_attr( $slides_laptop_gap ); ?>" class="widefat">
                                    </div>
                                    <div class="input">
                                        <label><?php echo esc_html__( 'Tablet', 'smooth-testimonials' ); ?></label>
                                        <input type="number" name="stsm_slides_tablet_gap" value="<?php echo esc_attr( $slides_tablet_gap ); ?>" class="widefat">
                                    </div>
                                    <div class="input">
                                        <label><?php echo esc_html__( 'Mobile', 'smooth-testimonials' ); ?></label>
                                        <input type="number" name="stsm_slides_mobile_gap" value="<?php echo esc_attr( $slides_mobile_gap ); ?>" class="widefat">
                                    </div>
                                </div>
                            </div>

                            <div class="stsm-settings-item">
                                <div class="label">
                                    <h2 class="title"><?php echo esc_html__( 'AutoPlay', 'smooth-testimonials' ); ?></h2>
                                </div>
                                <div class="input">
                                    <label class="stsm-switch">
                                        <input type="checkbox" name="stsm_slider_autoplay" value="1" <?php checked( $slider_autoplay, '1' ); ?> />
                                        <span class="stsm-slider"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="stsm-settings-item">
                                <div class="label">
                                    <h2 class="title"><?php echo esc_html__( 'Loop', 'smooth-testimonials' ); ?></h2>
                                </div>
                                <div class="input">
                                    <label class="stsm-switch">
                                        <input type="checkbox" name="stsm_slider_loop" value="1" <?php checked( $slider_loop, '1' ); ?> />
                                        <span class="stsm-slider"></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div id="slider-s-tab2" class="stsm-slider-s-tab-content">
                            <?php
                            $slider_navi = get_post_meta( $post->ID, '_stsm_slider_navi', true );

                            ?>
                            <div class="stsm-settings-item">
                                <div class="label">
                                    <h2 class="title"><?php echo esc_html__( 'Show Navigation', 'smooth-testimonials' ); ?></h2>
                                </div>
                                <div class="input">
                                    <label class="stsm-switch">
                                        <input type="checkbox" name="stsm_slider_navi" value="1" <?php checked( $slider_navi, '1' ); ?> />
                                        <span class="stsm-slider"></span>
                                    </label>
                                </div>
                            </div>

                        </div>
                        <div id="slider-s-tab3" class="stsm-slider-s-tab-content">
                        <?php
                            $slider_pagi = get_post_meta( $post->ID, '_stsm_slider_pagi', true );

                            ?>
                            <div class="stsm-settings-item">
                                <div class="label">
                                    <h2 class="title"><?php echo esc_html__( 'Show Pagination', 'smooth-testimonials' ); ?></h2>
                                </div>
                                <div class="input">
                                    <label class="stsm-switch">
                                        <input type="checkbox" name="stsm_slider_pagi" value="1" <?php checked( $slider_pagi, '1' ); ?> />
                                        <span class="stsm-slider"></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php } ?>
        </div>
    </div>
    <?php
}

function stsm_save_settings_tabs( $post_id ) {
    // Check for nonce security
    if ( ! isset( $_POST['stsm_settings_tabs_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['stsm_settings_tabs_nonce'] ) ), 'stsm_save_settings_tabs' ) ) {
        return;
    }

    // Check for autosave
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }

    // Check user permissions
    if ( isset( $_POST['post_type'] ) && 'stsm-group' === $_POST['post_type'] ) {
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }
    }

    // 
    // General Settings
    // 
    
    // Save display type
    if ( isset( $_POST['stsm_group_display_type'] ) ) {
        update_post_meta( $post_id, '_stsm_group_display_type', sanitize_text_field( wp_unslash( $_POST['stsm_group_display_type'] ) ));
    }

    // Save specific IDs
    if ( isset( $_POST['stsm_group_specific_ids'] ) ) {
        update_post_meta( $post_id, '_stsm_group_specific_ids', sanitize_text_field( wp_unslash( $_POST['stsm_group_specific_ids'] ) ) );
    }

    // Save Order by
    if ( isset( $_POST['stsm_order_by'] ) ) {
        update_post_meta( $post_id, '_stsm_order_by', sanitize_text_field( wp_unslash( $_POST['stsm_order_by'] ) ) );
    }

    // Save Order
    if ( isset( $_POST['stsm_testimonial_order'] ) ) {
        update_post_meta( $post_id, '_stsm_testimonial_order', sanitize_text_field( wp_unslash( $_POST['stsm_testimonial_order'] ) ) );
    }

    // 
    // Display Settings
    // 

    // Hide/Show Rating
    if ( isset( $_POST['stsm_hide_rating'] ) ) {
        update_post_meta( $post_id, '_stsm_hide_rating', '1' );
    } else {
        update_post_meta( $post_id, '_stsm_hide_rating', '0' );
    }

    // Hide/Show Reviewer Image
    if ( isset( $_POST['stsm_hide_reveiwer_img'] ) ) {
        update_post_meta( $post_id, '_stsm_hide_reveiwer_img', '1' );
    } else {
        update_post_meta( $post_id, '_stsm_hide_reveiwer_img', '0' );
    }

    // Hide/Show Quote Image
    if ( isset( $_POST['stsm_hide_quote_img'] ) ) {
        update_post_meta( $post_id, '_stsm_hide_quote_img', '1' );
    } else {
        update_post_meta( $post_id, '_stsm_hide_quote_img', '0' );
    }

    // 
    // Testimonial Style
    //
    if( isset( $_POST['stsm_grid_desktop_col'] ) ) {
        update_post_meta( $post_id, '_stsm_grid_desktop_col', sanitize_text_field( wp_unslash($_POST['stsm_grid_desktop_col'] )) );
    }

    if( isset( $_POST['stsm_grid_laptop_col'] ) ) {
        update_post_meta( $post_id, '_stsm_grid_laptop_col', sanitize_text_field( wp_unslash($_POST['stsm_grid_laptop_col'] )) );
    }

    if( isset( $_POST['stsm_grid_tablet_col'] ) ) {
        update_post_meta( $post_id, '_stsm_grid_tablet_col', sanitize_text_field( wp_unslash($_POST['stsm_grid_tablet_col'] )) );
    }

    if( isset( $_POST['stsm_grid_mobile_col'] ) ) {
        update_post_meta( $post_id, '_stsm_grid_mobile_col', sanitize_text_field( wp_unslash($_POST['stsm_grid_mobile_col'] )) );
    }

    if( isset( $_POST['stsm_desktop_col_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_desktop_col_gap', sanitize_text_field( wp_unslash($_POST['stsm_desktop_col_gap'] )) );
    }

    if( isset( $_POST['stsm_laptop_col_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_laptop_col_gap', sanitize_text_field( wp_unslash($_POST['stsm_laptop_col_gap'] )) );
    }

    if( isset( $_POST['stsm_tablet_col_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_tablet_col_gap', sanitize_text_field( wp_unslash($_POST['stsm_tablet_col_gap'] )) );
    }

    if( isset( $_POST['stsm_mobile_col_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_mobile_col_gap', sanitize_text_field( wp_unslash($_POST['stsm_mobile_col_gap'] )) );
    }

    if( isset( $_POST['stsm_desktop_row_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_desktop_row_gap', sanitize_text_field( wp_unslash($_POST['stsm_desktop_row_gap'] )) );
    }

    if( isset( $_POST['stsm_laptop_row_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_laptop_row_gap', sanitize_text_field( wp_unslash($_POST['stsm_laptop_row_gap'] )) );
    }

    if( isset( $_POST['stsm_tablet_row_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_tablet_row_gap', sanitize_text_field( wp_unslash($_POST['stsm_tablet_row_gap'] )) );
    }

    if( isset( $_POST['stsm_mobile_row_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_mobile_row_gap', sanitize_text_field( wp_unslash($_POST['stsm_mobile_row_gap'] )) );
    }


    if( isset( $_POST['stsm_feedback_color'] ) ) {
        update_post_meta( $post_id, '_stsm_feedback_color', sanitize_hex_color( wp_unslash( $_POST['stsm_feedback_color'] ) ) );
    }
    
    if( isset( $_POST['stsm_item_bgcolor'] ) ) {
        update_post_meta( $post_id, '_stsm_item_bgcolor', sanitize_hex_color( wp_unslash( $_POST['stsm_item_bgcolor'] ) ) );
    }

    if( isset( $_POST['stsm_rating_color'] ) ) {
        update_post_meta( $post_id, '_stsm_rating_color', sanitize_hex_color( wp_unslash( $_POST['stsm_rating_color'] ) ) );
    }

    if( isset( $_POST['stsm_name_color'] ) ) {
        update_post_meta( $post_id, '_stsm_name_color', sanitize_hex_color( wp_unslash( $_POST['stsm_name_color'] ) ) );
    }

    if( isset( $_POST['stsm_role_color'] ) ) {
        update_post_meta( $post_id, '_stsm_role_color', sanitize_hex_color( wp_unslash( $_POST['stsm_role_color'] ) ) );
    }

    if( isset( $_POST['stsm_compnay_color'] ) ) {
        update_post_meta( $post_id, '_stsm_compnay_color', sanitize_hex_color( wp_unslash( $_POST['stsm_compnay_color'] ) ) );
    }


    // 
    // Slider Settings
    //
    if ( isset( $_POST['stsm_slides_desktop'] ) ) {
        update_post_meta( $post_id, '_stsm_slides_desktop', sanitize_text_field( wp_unslash( $_POST['stsm_slides_desktop'] ) ) );
    }

    if ( isset( $_POST['stsm_slides_laptop'] ) ) {
        update_post_meta( $post_id, '_stsm_slides_laptop', sanitize_text_field( wp_unslash( $_POST['stsm_slides_laptop'] ) ) );
    }

    if ( isset( $_POST['stsm_slides_tablet'] ) ) {
        update_post_meta( $post_id, '_stsm_slides_tablet', sanitize_text_field( wp_unslash( $_POST['stsm_slides_tablet'] ) ) );
    }

    if ( isset( $_POST['stsm_slides_mobile'] ) ) {
        update_post_meta( $post_id, '_stsm_slides_mobile', sanitize_text_field( wp_unslash( $_POST['stsm_slides_mobile'] ) ) );
    }

    if ( isset( $_POST['stsm_slides_desktop_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_slides_desktop_gap', sanitize_text_field( wp_unslash( $_POST['stsm_slides_desktop_gap'] ) ) );
    }

    if ( isset( $_POST['stsm_slides_laptop_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_slides_laptop_gap', sanitize_text_field( wp_unslash( $_POST['stsm_slides_laptop_gap'] ) ) );
    }

    if ( isset( $_POST['stsm_slides_tablet_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_slides_tablet_gap', sanitize_text_field( wp_unslash( $_POST['stsm_slides_tablet_gap'] ) ) );
    }

    if ( isset( $_POST['stsm_slides_mobile_gap'] ) ) {
        update_post_meta( $post_id, '_stsm_slides_mobile_gap', sanitize_text_field( wp_unslash( $_POST['stsm_slides_mobile_gap'] ) ) );
    }

    if( isset( $_POST['stsm_slider_autoplay'] ) ) {
        update_post_meta( $post_id, '_stsm_slider_autoplay', '1' );
    } else {
        update_post_meta( $post_id, '_stsm_slider_autoplay', '0' );
    }

    if( isset( $_POST['stsm_slider_loop'] ) ) {
        update_post_meta( $post_id, '_stsm_slider_loop', '1' );
    } else {
        update_post_meta( $post_id, '_stsm_slider_loop', '0' );
    }

    // Navigation
    if( isset( $_POST['stsm_slider_navi'] ) ) {
        update_post_meta( $post_id, '_stsm_slider_navi', '1' );
    } else {
        update_post_meta( $post_id, '_stsm_slider_navi', '0' );
    }

    // Pagination
    if( isset( $_POST['stsm_slider_pagi'] ) ) {
        update_post_meta( $post_id, '_stsm_slider_pagi', '1' );
    } else {
        update_post_meta( $post_id, '_stsm_slider_pagi', '0' );
    }

}
add_action( 'save_post', 'stsm_save_settings_tabs' );


