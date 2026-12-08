<?php
/**
 * Class to define the metaboxes
 */

 class EDDC_Courses_Metabox extends EDDC_Metabox {

    /**
     * Metaboxes
     */
    public function __construct() {
        parent::__construct();
        add_action( 'save_post', array( $this, 'save' ), 20, 2 );
    }

     /**
     * Adding metaboxes
     *
     * @return void
     */
    public function add_meta_boxes() {
        add_meta_box( 'eddc-lessons', __( 'Curicculum', 'edd-courses' ), array( __CLASS__, 'lessons_view' ), 'courses' );
        add_meta_box( 'eddc-course', __( 'Course', 'edd-courses' ), array( __CLASS__, 'lessons_view' ), 'download' );
        add_meta_box( 'eddc-download', __( 'Download', 'edd-courses' ), array( $this, 'related_download' ), 'courses', 'side' );
    }

    /**
     * Related Download
     *
     * @param WP_Post $post
     * @return void
     */
    public function related_download( $post ) {
        $download_id = eddc_get_download_id_by_course( $post->ID );
        if ( ! $download_id ) { $download_id = 0; }

        $downloads = get_posts( array(
            'post_type' => 'download',
            'post_status' => 'publish',
            'posts_per_page' => -1
        ) );

        self::view( 'courses/download.php', array( 
            'download' => $download_id,
            'downloads' => $downloads
        ));
    }

    /**
     * Lesson Metabox
     *
     * @param WP_Post $post
     * @return void
     */
    public static function lessons_view( $post ) {
        $post_id = $post->ID;
        if ( 'download' === get_post_type( $post ) ) {
            $post_id = eddc_get_course_id_by_download( $post_id );
        }
        self::view( 'courses/lessons.php', array( 'post_id' => $post_id, 'post_type' => get_post_type( $post ) ) );
    }

    /**
     * Save the lessons values
     *
     * @param integer $post_id
     * @param WP_Post $post
     * @return void
     */
    public function save( $post_id, $post ) {
        $post_type = get_post_type( $post );
        if ( 'courses' !== $post_type && 'download' !== $post_type ) {
            return;
        }

        $save_course_items = true;

        // Get the Course ID on the Download.
        if ( 'download' === $post_type ) {
            $download_id = $post_id;
            $post_id   = eddc_get_course_id_by_download( $post_id );
            $course_id = isset( $_POST['_course_id'] ) ? absint( $_POST['_course_id'] ) : 0;
            if ( $course_id !== $post_id ) {
                // This is a different course now, don't save the rendered course items.
                $save_course_items = false;
                delete_post_meta( $post_id, '_download_id', $download_id );
                update_post_meta( $course_id, '_download_id', $download_id );
                update_post_meta( $download_id, '_course_id', $course_id );
            }
        }

        if ( 'courses' === $post_type ) {
            $download_id = isset( $_POST['download_id'] ) ? absint( $_POST['download_id'] ) : 0;
            $old_download = (int) get_post_meta( $post_id, '_download_id', true );
            if ( $download_id ) {
                if ( $download_id !== $old_download ) {
                    update_post_meta( $post_id, '_download_id', $download_id );
                    update_post_meta( $download_id, '_course_id', $post_id );
                }
            } else {
                delete_post_meta( $post_id, '_download_id' );
                delete_post_meta( $old_download, '_course_id' );
            }
        }

        if ( $save_course_items ) {

            $course_items = isset( $_POST['courseItems'] ) ? $_POST['courseItems'] : array();
            
            if ( $course_items ) {
                update_post_meta( $post_id, '_course_items', $course_items );
            } else {
                delete_post_meta( $post_id, '_course_items' );
            }
        }
    }
 }