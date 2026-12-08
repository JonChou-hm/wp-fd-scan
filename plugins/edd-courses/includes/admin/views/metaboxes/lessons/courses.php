<p>
<label for="_course_id"><?php esc_html_e( 'Course:', 'edd-courses' ); ?></label>
<select id="_course_id" name="_course_id">
    <option <?php selected( absint( $data['course_selected'] ), 0, true ); ?> value="0"><?php esc_html_e( 'Select a Course for this Lesson', 'edd-courses' ); ?></option>
    <?php
    if ( $data['courses'] ) {
        foreach( $data['courses'] as $course ) {
            ?>
            <option <?php selected( $data['course_selected'], $course->ID, true ); ?> value="<?php echo esc_attr( $course->ID ); ?>"><?php echo $course->post_title; ?></option>
            <?php
        }
    }
    ?>
</select>