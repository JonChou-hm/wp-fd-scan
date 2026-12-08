<?php

/**
 * Define Columns for Lessons
 */

class EDDC_Modules_Columns extends EDDC_Columns {

    /**
     * Taxonomy for which we are changing the columns
     *
     * @var string
     */
    protected $taxonomy = 'module';
    
    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
        $this->include_columns = array(
            'posts'  => __( 'Lessons', 'edd-courses' ),
            'course' => __( 'Course', 'edd-courses' )
        );
    }

    /**
     * Show which course it belongs to.
     *
     * @param integer $post_id
     * @return void
     */
    public function column_term_course( $post_id, $content = '' ) {
        $course_id = get_term_meta( $post_id, '_course_id', true );
        if ( $course_id ) {
            return '<a href="' . admin_url('post.php?post=' . $course_id . '&action=edit') . '">' . get_the_title( $course_id ) . '</a>';
        } else {
            return '<em>' . __( 'No Course', 'edd-courses' ) . '</em>';
        }
    }
}