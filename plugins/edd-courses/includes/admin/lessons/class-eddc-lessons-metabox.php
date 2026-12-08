<?php
/**
 * Class to define the metaboxes
 */

 class EDDC_Lessons_Metabox extends EDDC_Metabox {

    /**
     * Metaboxes
     */
    public function __construct() {
        parent::__construct();
        add_filter( 'get_terms_args', array( $this, 'terms_args' ), 20, 2 );
        add_action( 'save_post', array( $this, 'save' ), 20, 2 );
    }

    /**
     * Filtering the Module Terms on Lesson Edit Page.
     *
     * @param array $args
     * @return void
     */
    public function terms_args( $args, $taxonomies ) {
        global $post;
        if ( ! is_admin() ) { return $args; }
        if ( ! $post ) { return $args; }
        if ( 'lesson' !== get_post_type( $post ) ) { return $args; }
        $taxonomy = $taxonomies[0];
        if ( 'module' !== $taxonomy ) { return $args; }
        $selected_course = get_post_meta( $post->ID, '_course_id', true );
        if ( $selected_course ) {
            $args['meta_key'] = '_course_id';
            $args['meta_value'] = $selected_course;
            $args['meta_compare'] = '=';
        }
        return $args;
    }

     /**
     * Adding metaboxes
     *
     * @return void
     */
    public function add_meta_boxes() {
        add_meta_box( 'eddc-course', __( 'Course', 'edd-courses' ), array( __CLASS__, 'course_view' ), 'lesson' );
        add_meta_box( 'eddc-resources', __( 'Resources', 'edd-courses' ), array( __CLASS__, 'resources_view' ), 'lesson' );
    }

    /**
     * Lesson Resources
     *
     * @param WP_Post $post
     * @return void
     */
    public static function resources_view( $post ) {
        $post_id = $post->ID;
        $video   = get_post_meta( $post_id, '_video_url', true );
        if ( ! $video ) { $video = ''; }
        self::view( 'lessons/video.php', array( 
            'post_id' => $post_id,
            'video' => $video,
        ));
    }

    /**
     * Lesson Metabox
     *
     * @param WP_Post $post
     * @return void
     */
    public static function course_view( $post ) {
        $post_id = $post->ID;
        $courses = get_posts( array( 
            'post_type' => 'courses',
            'post_status' => 'publish',
            'posts_per_page' => -1 ));
        $selected_course = get_post_meta( $post_id, '_course_id', true );
        self::view( 'lessons/courses.php', array( 
            'post_id' => $post_id,
            'course_selected' => $selected_course ? $selected_course : 0,
            'courses'  => $courses,
        ));
    }

    /**
     * Save the lessons values
     *
     * @param integer $post_id
     * @param WP_Post $post
     * @return void
     */
    public function save( $post_id, $post ) {
        if ( 'lesson' !== get_post_type( $post ) ) {
            return;
        }

        $course_id = isset( $_POST['_course_id'] ) ? absint( $_POST['_course_id'] ) : 0;
        if ( $course_id ) {
            update_post_meta( $post_id, '_course_id', $course_id );
        } else {
            delete_post_meta( $post_id, '_course_id' );
        }

        $video_url = isset( $_POST['eddc_lesson_video'] ) ? $_POST['eddc_lesson_video'] : '';
        update_post_meta( $post_id, '_video_url', $video_url );
    }
 }