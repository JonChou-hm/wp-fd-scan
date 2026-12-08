<?php

/**
 * Course Template
 */

$site_layout = (bool) edd_get_option( 'eddc_use_header_footer', 0 );

if ( $site_layout ) {
    get_header( 'course' );
} else {
    edd_get_template_part( 'course', 'header' );
}
global $post;

$item = eddc_get_course_item( $post );
$course = $item->get_course();
$course->set_current_item( $item->get_id() );
$course->start();
$items = $course->get_prepared_items();

setup_postdata( $post );
?>
<div class="edd-course">
    <div class="edd-course-info">
        <h1><?php echo get_the_title( $course->get_id() ); ?></h1>
        <div class="edd-course-progress">
            <?php esc_html_e( 'Progress: ', 'edd-courses' ); ?>
            <?php echo $course->get_student_progress(); ?>
        </div>
        <div class="edd-course-curriculum">
            <?php
            foreach( $items as $item ) {
                eddc_render_course_item( $item );
            }
            ?>
        </div>
    </div>
    
    <div class="edd-course-item-content">
        <div class="edd-course-item-content-header">
            <button id="eddcToggleCurriculum" type="button" class="toggle-curriculum" aria-label="<?php esc_html_e( 'Toggle Course Curicculum', 'edd-courses' ); ?>">
                <span class="bar"></span>
                <span class="bar"></span>
                <span class="bar"></span>
            </button>
            <?php the_title( '<h2>', '</h2>' ); ?>
        </div>
        <?php
            the_content();
        ?>
    </div>
</div>
<?php

if ( $site_layout ) {
    get_footer( 'course' );
} else {
    edd_get_template_part( 'course', 'footer' );
}