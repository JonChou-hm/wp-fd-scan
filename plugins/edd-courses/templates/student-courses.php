<?php

/**
 * Load the Courses for the current logged Student.
 */

global $courses, $student;

if ( ! $courses ) {
    ?>
    <p><?php echo sprintf( __( 'You are not enrolled to any course. Check the courses <a href="%s">here</a>.', 'edd-courses' ), get_post_type_archive_link( 'courses' ) ); ?></p>
    <?php
    return;
}


?>
<ul class="student-courses">
    <?php 
    foreach( $courses as $course ) {
        $course_object = new EDDC_Course( $course );
        $course_object->set_student( $student );
        $items = $course_object->get_trackable_items();
        if ( ! $items ) { $items = array(); }
        ?>
        <li class="student-course">
            <?php 
            if ( has_post_thumbnail( $course ) ) {
                echo get_the_post_thumbnail( $course );
            }
            ?>
            <h2 class="student-course-title"><?php echo get_the_title( $course->ID ); ?></h2>
            <?php do_action( 'eddc_student_before_course_meta', $course_object ); ?>
            <div class="course-meta">
                <ul>
                    <li>
                        <svg class="course-meta-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512"><path d="M336 64h-80c0-35.3-28.7-64-64-64s-64 28.7-64 64H48C21.5 64 0 85.5 0 112v352c0 26.5 21.5 48 48 48h288c26.5 0 48-21.5 48-48V112c0-26.5-21.5-48-48-48zM96 424c-13.3 0-24-10.7-24-24s10.7-24 24-24 24 10.7 24 24-10.7 24-24 24zm0-96c-13.3 0-24-10.7-24-24s10.7-24 24-24 24 10.7 24 24-10.7 24-24 24zm0-96c-13.3 0-24-10.7-24-24s10.7-24 24-24 24 10.7 24 24-10.7 24-24 24zm96-192c13.3 0 24 10.7 24 24s-10.7 24-24 24-24-10.7-24-24 10.7-24 24-24zm128 368c0 4.4-3.6 8-8 8H168c-4.4 0-8-3.6-8-8v-16c0-4.4 3.6-8 8-8h144c4.4 0 8 3.6 8 8v16zm0-96c0 4.4-3.6 8-8 8H168c-4.4 0-8-3.6-8-8v-16c0-4.4 3.6-8 8-8h144c4.4 0 8 3.6 8 8v16zm0-96c0 4.4-3.6 8-8 8H168c-4.4 0-8-3.6-8-8v-16c0-4.4 3.6-8 8-8h144c4.4 0 8 3.6 8 8v16z"/></svg>
                        <?php esc_html_e( 'Items:', 'edd-courses' ); ?>
                        <strong><?php echo count( $items ); ?></strong>
                    </li>
                    <li>
                        <svg class="course-meta-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path d="M208 132h288c8.8 0 16-7.2 16-16V76c0-8.8-7.2-16-16-16H208c-8.8 0-16 7.2-16 16v40c0 8.8 7.2 16 16 16zm0 160h288c8.8 0 16-7.2 16-16v-40c0-8.8-7.2-16-16-16H208c-8.8 0-16 7.2-16 16v40c0 8.8 7.2 16 16 16zm0 160h288c8.8 0 16-7.2 16-16v-40c0-8.8-7.2-16-16-16H208c-8.8 0-16 7.2-16 16v40c0 8.8 7.2 16 16 16zM64 368c-26.5 0-48.6 21.5-48.6 48s22.1 48 48.6 48 48-21.5 48-48-21.5-48-48-48zm92.5-299l-72.2 72.2-15.6 15.6c-4.7 4.7-12.9 4.7-17.6 0L3.5 109.4c-4.7-4.7-4.7-12.3 0-17l15.7-15.7c4.7-4.7 12.3-4.7 17 0l22.7 22.1 63.7-63.3c4.7-4.7 12.3-4.7 17 0l17 16.5c4.6 4.7 4.6 12.3-.1 17zm0 159.6l-72.2 72.2-15.7 15.7c-4.7 4.7-12.9 4.7-17.6 0L3.5 269c-4.7-4.7-4.7-12.3 0-17l15.7-15.7c4.7-4.7 12.3-4.7 17 0l22.7 22.1 63.7-63.7c4.7-4.7 12.3-4.7 17 0l17 17c4.6 4.6 4.6 12.2-.1 16.9z"/></svg>
                        <?php esc_html_e( 'Progress:', 'edd-courses' ); ?>
                        <strong><?php echo $course_object->get_student_progress(); ?></strong>
                    </li>
                    <?php do_action( 'eddc_student_course_meta', $course_object ); ?>
                </ul>
            </div>
            <?php do_action( 'eddc_student_after_course_meta', $course_object ); ?>
            <?php 
                $item = $course_object->get_first_item();
                ?>
                <a class="button blue eddc-button" href="<?php echo $item->get_permalink(); ?>"><?php esc_html_e( 'Learn', 'edd-courses' ); ?></a>
                <?php
            ?>
        </li>
        <?php
    }
    ?>
</ul>