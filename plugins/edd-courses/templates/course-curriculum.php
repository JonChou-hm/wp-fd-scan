<?php

/**
 * This template is to render the course curriculum.
 */

global $post; 

$course = new EDDC_Course( $post );
$items  = $course->get_prepared_items();

?>
<h3><?php esc_html_e( 'Course Curriculum', 'edd-courses' ); ?></h3>

<section class="edd-course-curriculum">
    <?php
    foreach( $items as $item ) {
        eddc_render_course_item( $item );
    }
    ?>
</section>