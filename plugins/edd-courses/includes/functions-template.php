<?php

if ( ! defined( 'ABSPATH' ) ) { return; }

/**
 * Returns the path to the EDD templates directory
 *
 * @since 0.1.0
 * @return string
 */
function eddc_get_templates_dir() {
	return EDDC_PLUGIN_DIR . 'templates';
}

/**
 * Returns the URL to the EDD templates directory
 *
 * @since 0.1.0
 * @return string
 */
function eddc_get_templates_url() {
	return EDDC_PLUGIN_URL . 'templates';
}

/**
 * Create a hook for each item.
 *
 * @param array $item
 * @return void
 */
function eddc_render_course_item( $item ) {
    $item_class = array(
        'edd-course-item',
        'edd-course-item-' . $item['type'],
    );

    $linkable = eddc_is_item_linkable( $item );

    $item_classes = apply_filters( 'eddc_course_item_classes', $item_class, eddc_get_course_item( $item['id'] ), $item );
    ?>
    <div class="<?php echo implode( ' ', $item_classes ); ?>">
        <?php do_action( 'eddc_curriculum_item_before_title_' . $item['type'], $item ); ?>
        <h4 class="edd-course-item-title">
            <?php do_action( 'eddc_curriculum_item_inside_title', $item ); ?>
            <?php
            if ( $linkable ) {
               echo '<a href="' . get_permalink( $item['id'] ) . '">';
            }
            
            echo $item['text']; 
            
            if ( $linkable ) {
                echo '</a>';
            }

            do_action( 'eddc_curriculum_item_title_' . $item['type'], $item );
            ?>
        </h4>
        <?php do_action( 'eddc_curriculum_item_after_title_' . $item['type'], $item ); ?>
    </div>
    <?php
}

/**
 * Return if item is linkable or not.
 *
 * @param string $item_type
 * @param array $item
 * @return void
 */
function eddc_is_item_linkable( $item = array() ) {
    $check = apply_filters( 'eddc_is_item_linkable', null, $item );

    if ( null !== $check ) {
        return $check;
    }

    $not_allowed = apply_filters( 'eddc_non_linkable_items', array( 'module' ) );

    if ( in_array( $item['type'], $not_allowed, true ) ) {
        return false;
    }

    return true;
}

/**
 * Adding file paths to this plugin for related templates.
 *
 * @param [type] $file_paths
 * @return void
 */
function eddc_template_paths( $file_paths ) {

    $file_paths[101] = eddc_get_templates_dir();

    return $file_paths;
}
add_filter( 'edd_template_paths', 'eddc_template_paths' );

/**
 * Showing the Course Content
 *
 * @param string $content
 * @return void
 */
function eddc_course_content( $content ) {
    global $post;

    if ( is_singular( 'courses' ) && 'courses' === get_post_type( $post ) ) {
        ob_start();
        edd_get_template_part( 'course-curriculum' );
        edd_get_template_part( 'course-button' );
        $content .= ob_get_clean();
    }
    return $content;
}
add_filter( 'the_content', 'eddc_course_content' );

/**
 * Showing the Course Content
 *
 * @param string $content
 * @return void
 */
function eddc_lesson_content( $content ) {
    global $post;
 
    if ( is_singular( 'lesson' ) && 'lesson' === get_post_type( $post ) ) {
        $lesson = new EDDC_Lesson( $post );
        ob_start();
        $lesson->content( $content );
        $content = ob_get_clean();
    }
    return $content;
}
add_filter( 'the_content', 'eddc_lesson_content' );

/**
 * Render the Curriculum module.
 *
 * @param [type] $item
 * @return void
 */
function eddc_curriculum_item_module( $item ) {
    if ( isset( $item['items'] ) && $item['items'] ) {
        echo '<div class="edd-course-module-items">';
        foreach( $item['items'] as $_item ) {
            eddc_render_course_item( $_item );
        }
        echo '</div>';
    }
}
add_action( 'eddc_curriculum_item_after_title_module', 'eddc_curriculum_item_module' );

/**
 * Lesson Title
 *
 * @param array $item
 * @return void
 */
function eddc_curriculum_item_title_lesson( $item ) {
    if ( eddc_is_lesson_free_for_preview( $item['id'] ) ) {
        echo '<a href="' . get_permalink( $item['id'] ) . '" class="eddc-free-preview">' . __( 'Preview', 'edd-courses' ) . '</a>';
    }
}
add_action( 'eddc_curriculum_item_title_lesson', 'eddc_curriculum_item_title_lesson' );

/**
 * Adding a note in the cart for related products.
 *
 * @param array $item
 * @return void
 */
function eddc_checkout_cart_item_title_after( $item ) {
    if ( isset( $item['options'] ) && isset( $item['options']['course_id'] ) && absint( $item['options']['course_id'] ) ) {
        ?>
        <em class="eddc-cart-description"><?php echo sprintf( esc_html__( 'This will give you access to the course "%s"', 'edd-courses' ), get_the_title( $item['options']['course_id'] ) );?></em>
        <?php
    }
}
add_action( 'edd_checkout_cart_item_title_after', 'eddc_checkout_cart_item_title_after' );

function eddc_receipt_files( $item_id, $payment_id, $meta, $price_id ) {
    $downloads = $meta['downloads'];
    $courses   = array();
    foreach( $downloads as $download ) {
        if ( $download['id'] !== $item_id ) {
            continue;
        }

        if ( isset( $download['options'] ) && isset( $download['options']['course_id'] ) ) {
            $courses[] = absint( $download['options']['course_id'] );
        }
    }
    
    $courses = array_unique( $courses );
    if ( $courses ) {
        echo '<ul class="edd_purchase_receipt_files">';
        foreach( $courses as $course_id ) {
            echo '<li><a href="' . get_permalink( $course_id ) . '">' . get_the_title( $course_id ) . '</a></li>';
        }
        echo '</ul>';
    }
}
add_action( 'edd_purchase_receipt_after_files', 'eddc_receipt_files', 20, 4 );

/**
 * Return if the download can be purchased.
 * We are checking if the download is related to download.
 * If it is, check if it's a visitor or not.
 *
 * @param [type] $can_purchase
 * @param [type] $download
 * @return void
 */
function eddc_can_purchase_download( $can_purchase, $download ) {
    if ( ! $can_purchase ) {
        return $can_purchase;
    }

    $course_id = eddc_get_course_id_by_download( $download->get_id() );
    if ( $course_id ) {
        $student = new EDDC_Student();
        $can_purchase = $student->is_visitor() ? false : true;
        if ( ! $can_purchase ) {
            edd_set_error( 'logged-in', __( 'You have to be logged-in to purchase a course', 'edd-courses' ) );
        }
    }

    return $can_purchase;
}
add_action( 'edd_can_purchase_download', 'eddc_can_purchase_download', 20, 2 );