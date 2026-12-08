<?php

/**
 * Shortcode for group restirction
 */
if( ! defined( 'ABSPATH' ) ) exit;

/**
 * Class FGR_Shorcode
 */
class FGR_Shorcode {
    
    /**
     * @var self
     */
    private static $instance = null;

    /**
     * @since 1.0
     * @return $this
     */
    public static function instance() {

        if ( is_null( self::$instance ) && ! ( self::$instance instanceof FGR_Shorcode ) ) {
            self::$instance = new self;

            self::$instance->hooks();
        }
        
        return self::$instance;
    }

    /**
     * Plugin hooks
     */
    private function hooks() {
        
        add_shortcode( 'frontend_group_restriction', [ $this, 'fgr_group_leader_access_content' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'fgr_front_enqueue_scripts' ] );
        add_action( 'wp_ajax_fgr_save_restrictions', [ $this, 'fgr_save_fields_values' ] );
        add_action( 'wp_ajax_nopriv_fgr_save_restrictions', [ $this, 'fgr_save_fields_values' ] );
        add_filter( 'learndash_content', [ $this, 'fgr_content_restriction' ] );
    }

    /**
     * Disabled course,lesson,topic content
     *
     * @param $content
     * @return mixed|string|void
     */
    public function fgr_content_restriction( $content ) {

        if( !is_user_logged_in() ) {
            return $content;
        }

        $user_id = get_current_user_id();
        $post_id = get_the_ID();
        $post_type = get_post_type( $post_id );
        if( $post_type == 'sfwd-courses' || 
            $post_type == 'sfwd-lessons' || 
            $post_type == 'sfwd-topic' ) {

            if( FGR_Helper::fgr_display_restriction( $user_id, $post_id ) ) {

                return !empty( get_option( 'fgr_restriction_message' ) ) ? get_option( 'fgr_restriction_message' ) : __( 'The Quiz is restricted.', 'frontend-group-restriction-for-LearnDash' );
            }
        }

        return $content;
    }

    /**
     * Save Restrictions
     */
    public function fgr_save_fields_values() {

        $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
        if( ! intval( $post_id ) ) {
            echo __( 'Post id not found', 'frontend-group-restriction-for-LearnDash' );
            wp_die();
        }

        $group_id = isset( $_POST['group_id'] ) ? (int) $_POST['group_id'] : 0;
        if( ! intval( $group_id ) ) {
            echo __( 'Group id not found', 'frontend-group-restriction-for-LearnDash' );
            wp_die();
        }

        $course_id = isset( $_POST['course_id'] ) ? (int) $_POST['course_id'] : 0;
        if( ! intval( $course_id ) ) {
            echo __( 'Course id not found', 'frontend-group-restriction-for-LearnDash' );
            wp_die();
        }

        $is_retrict = isset( $_POST['is_restrict'] ) ? sanitize_text_field( $_POST['is_restrict'] ) : '';
        if( empty( $is_retrict ) ) {
            echo __( 'Option not found', 'frontend-group-restriction-for-LearnDash' );
            wp_die();
        }

        $name = 'restrict_' . $group_id .'_'. $course_id;

        if( $is_retrict == 'false' ) {
            delete_post_meta( $post_id, $name );
        } else { 
            update_post_meta( $post_id, $name, $is_retrict );
        }

        wp_die();
    }

    /**
     * Enqueue front scripts
     *
     * @return bool
     */
    public function fgr_front_enqueue_scripts() {

        /**
         * enqueue admin css
         */
        wp_enqueue_style( 'fgr-frontend-css', FGR_ASSETS_URL . 'css/frontend.css', [], FGR_VERSION, null );

        wp_enqueue_style( 'dashicons' );

         /**
         * enqueue admin js
         */
        wp_enqueue_script( 'fgr-frontend-js', FGR_ASSETS_URL . 'js/frontend.js', [ 'jquery' ], FGR_VERSION, true );
        wp_localize_script( 'fgr-frontend-js', 'FGR', array( 'ajaxURL' => admin_url( 'admin-ajax.php' ) ) );
    }

    /**
     * Short code display group leader course,lesson etc
     *
     * @return bool|false|string|void
     */
    public function fgr_group_leader_access_content() {

        if( ! is_user_logged_in() ) {

            return __( 'You need to be logged in to access this page.', 'frontend-group-restriction-for-LearnDash' );
        }

        $user_id = get_current_user_id();

        $is_group_learder = learndash_is_group_leader_user( $user_id );
        if( ! $is_group_learder ) {

            return __( 'You need to be a Group Leader to access this page.', 'frontend-group-restriction-for-LearnDash' );
        }

        $group_leader = learndash_get_administrators_group_ids( $user_id );
        if( ! $group_leader ) {

            return __( 'You do not have any active group.', 'frontend-group-restriction-for-LearnDash' );
        }

        ob_start();
        ?> <!-- start html content -->
        <div id="fgr-wrapper">

            <?php
            foreach( $group_leader as $group_id ) {
                
                ?>
                <div class="fgr-group-container fgr-group-container-<?php echo intval( $group_id ); ?>">

                    <!-- group toggler html -->
                    <div class="fgr-group-contents">
                        <h3 class="fgr-titles fgr-group-titles">
                            <?php echo esc_html( get_the_title( $group_id ) ); ?>
                            <span class="dashicons dashicons-insert group-course-open-icn"
                                  data-group_id="<?php echo intval( $group_id ); ?>">
                                </span>
                        </h3>
                    </div>
                    <!-- end group toggler html -->

                    <?php
                    $group_courses = learndash_group_enrolled_courses( $group_id );
                    if( $group_courses ) {

                        foreach( $group_courses as $grp_course_ids ) {
                            ?>
                            <!-- course container -->
                            <div class="fgr-course-container fgr-course-container-<?php echo intval( $group_id ); ?>">

                                <!-- course toggler html -->
                                <div class="fgr-course-contents">
                                    <?php
                                    FGR_Helper::fgr_display_line_item( $group_id, $grp_course_ids, 'data-course_id', 'course-lesson-open-icn', $grp_course_ids );
                                    ?>
                                </div>
                                <!-- end course toggle html -->

                                <?php
                                $lesson_list = learndash_get_lesson_list( $grp_course_ids );
                                ?>
                                <!-- lesson container -->
                                <div class="fgr-lesson-container fgr-lesson-container-<?php echo intval( $grp_course_ids ); ?>">
                                    <?php
                                    if( $lesson_list ) {

                                        foreach( $lesson_list as $lessons ) {
                                            ?>
                                            <!-- lesson toggler html -->
                                            <div class="fgr-lesson-contents">

                                                <?php
                                                FGR_Helper::fgr_display_line_item( $group_id, $lessons->ID, 'data-lesson_id', 'lesson-topic-open-icn', $grp_course_ids );
                                                ?>
                                            </div>
                                            <!-- end lesson toggler html -->
                                            <?php
                                        }
                                    } else {
                                        ?><p class="no-subject-found"><?php echo __( 'No Lesson Found', 'frontend-group-restriction-for-LearnDash' ); ?></p><?php
                                    }
                                    ?>
                                </div>
                                <!-- end lesson container -->

                            </div>
                            <!-- end course container -->
                            <?php
                        }
                    }
                    ?>
                </div>
                <?php
            }
            ?>
        </div>
        <!-- end html content -->

        <?php
        $content = ob_get_contents();
        ob_get_clean();

        return $content;
    }

}

FGR_Shorcode::instance();