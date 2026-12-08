<?php

/**
 * Define Columns for Lessons
 */

class EDDC_Lessons_Columns extends EDDC_Columns {

    /**
     * Post Type for which we are changing the columns
     *
     * @var string
     */
    protected $post_type = 'lesson';

    /**
     * Columns to be removed.
     *
     * @var array
     */
    protected $exclude_columns = array( 'date' );

    /**
     * Column Filters
     *
     * @var array
     */
    protected $column_filters = true;
    
    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
        $this->include_columns = array(
            'course' => __( 'Course', 'edd-courses' )
        );
    }

    /**
     * Show which course it belongs to.
     *
     * @param integer $post_id
     * @return void
     */
    public function column_course( $post_id ) {
        $course_id = get_post_meta( $post_id, '_course_id', true );
        if ( $course_id ) {
            echo '<a href="' . admin_url('post.php?post=' . $course_id . '&action=edit') . '">' . get_the_title( $course_id ) . '</a>';
        } else {
            echo '<em>' . __( 'No Course', 'edd-courses' ) . '</em>';
        }
    }

    /**
     * Render the column filters
     *
     * @return void
     */
    public function column_filters() {
        $courses = get_posts( array( 
            'post_type' => 'courses',
            'post_status' => 'publish',
            'posts_per_page' => -1
        ));
        $selected_course = isset( $_GET['eddc_course_filter'] ) ? $_GET['eddc_course_filter'] : '0';
        ?>
        <select name="eddc_course_filter">
            <option value="0" <?php selected( $selected_course, '0', true ); ?>><?php _e( 'Any Course', 'edd-courses' ); ?></option>
            <option value="no" <?php selected( $selected_course, 'no', true ); ?>><?php _e( 'Without a Course', 'edd-courses' ); ?></option>
            <?php
                foreach( $courses as $course ) {
                    ?>
                    <option <?php selected( absint( $selected_course ), $course->ID, true ); ?> value="<?php echo esc_attr( $course->ID ); ?>"><?php echo $course->post_title; ?></option>
                    <?php
                }
            ?>
        </select>
        <?php
    }
    
    /**
     * Add Filters to the Query
     *
     * @param WP_Query $query
     * @return void
     */
    public function parse_filters( $query ) {
        if ( isset( $_GET['eddc_course_filter'] ) && '0' !== $_GET['eddc_course_filter'] ) {
            $query->query_vars['meta_key'] = '_course_id';
            if ( 'no' === $_GET['eddc_course_filter'] ) {
                $query->query_vars['meta_compare'] = 'NOT EXISTS';
            } else {
                $query->query_vars['meta_value'] = $_GET['eddc_course_filter'];
            }
        }
    }
}