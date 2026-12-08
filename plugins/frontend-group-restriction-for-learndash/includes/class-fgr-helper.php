<?php

/**
 * Admin template for group restirction
 */
if( ! defined( 'ABSPATH' ) ) exit;

/**
 * Class FGR_Helper
 */
class FGR_Helper {
    
    /**
     * Check if parent post id disabled
     *
     * @param $post_id
     * @param $group_id
     * @param $post_type
     * @return bool|mixed
     */
    public static function fgr_parent_restriction( $post_id, $group_id, $post_type ) {

        if( 'sfwd-lessons' == $post_type ) {

            $course_id = learndash_get_course_id( $post_id );
            return get_post_meta( $course_id, 'restrict_' . $group_id.'_'. $course_id, true );

        } else if( 'sfwd-topic' == $post_type ) {

            $lesson_id = learndash_get_lesson_id( $post_id );
            $course_id = learndash_get_course_id( $post_id );
            if( $lesson_id ) {
                $return = get_post_meta( $lesson_id, 'restrict_' . $group_id.'_'. $course_id, true );

                if( ! $return ) {
                    $return = get_post_meta( $course_id, 'restrict_' . $group_id.'_'. $course_id, true );
                }
            }

            return empty( $return ) ? false : $return;

        } else if( 'sfwd-quiz' == $post_type ) {

            $lesson_id = learndash_get_lesson_id( $post_id );
            $course_id = learndash_get_course_id( $post_id );
            if( $lesson_id ) {
                $return = get_post_meta( $lesson_id, 'restrict_' . $group_id.'_'. $course_id, true );

                if( ! $return ) {

                    if( 'sfwd-topic' == get_post_type( $lesson_id ) ) {
                        $lesson_id_c = (int) learndash_get_lesson_id( $lesson_id );
                        $return = get_post_meta( $lesson_id_c, 'restrict_' . $group_id.'_'. $course_id, true );

                        if( ! $return ) {
                            $return = get_post_meta( $course_id, 'restrict_' . $group_id.'_'. $course_id, true );
                        }
                    } else {
                        if( ! $return ) {
                            $return = get_post_meta( $course_id, 'restrict_' . $group_id.'_'. $course_id, true );
                        }
                    }
                }
            } else {
                $return = get_post_meta( $course_id, 'restrict_' . $group_id.'_'. $course_id, true );
            }

            return empty( $return ) ? false : $return;
        }
    }

    /**
     * Checked whether post is restricted
     *
     * @param $course_id
     * @param $user_id
     * @param $post_id
     * @return bool
     */
    public static function fgr_is_restricted( $course_id, $user_id, $post_id, $post_type ) {

        $group_ids = learndash_get_course_groups( $course_id, false );
        if( $group_ids ) {
            foreach( $group_ids as $group_id ) {

                if( ! learndash_is_user_in_group( $user_id, $group_id ) ) {
                    continue;
                }

                if( empty( get_post_meta( $post_id, 'restrict_' . $group_id.'_'. $course_id, true ) ) ) {
                    if( $post_type != 'sfwd-courses' ) {

                        return FGR_Helper::fgr_parent_restriction( $post_id, $group_id, $post_type );
                    }

                    return false;
                } else {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check Restrictions
     *
     * @param $user_id
     * @param $post_id
     * @return bool
     */
    public static function fgr_display_restriction( $user_id, $post_id ) {

        $post_type = get_post_type( $post_id );
        if( 'sfwd-courses' == $post_type ) {
            
            $return = FGR_Helper::fgr_is_restricted( $post_id, $user_id, $post_id, 'sfwd-courses' );
        } else if( 'sfwd-lessons' == $post_type ) {

            $course_id = learndash_get_course_id( $post_id );
            $return = FGR_Helper::fgr_is_restricted( $course_id, $user_id, $post_id, 'sfwd-lessons' );
        } else if( 'sfwd-topic' == $post_type ) {

            $course_id = learndash_get_course_id( $post_id );
            $return = FGR_Helper::fgr_is_restricted( $course_id, $user_id, $post_id, 'sfwd-topic' );
        } else if( 'sfwd-quiz' == $post_type ) {

            $course_id = learndash_get_course_id( $post_id );
            $return = FGR_Helper::fgr_is_restricted( $course_id, $user_id, $post_id, 'sfwd-quiz' );
        }

        return $return;
    }

    /**
     * Display Line Items
     *
     * @param $post_id
     * @param $name
     * @param $target
     */
    public static function fgr_display_line_item( $group_id, $target, $target2, $target3, $course_id ) {

        $is_current_checked = ( get_post_meta( $target, 'restrict_' . $group_id.'_'. $course_id, true ) ) ? true : false ;
        
        $post_type = get_post_type( $target );

        switch ( $post_type ) {
          case 'sfwd-courses':
            $tag = 'h4';
            $class = 'fgr-course-title';
            break;
          case 'sfwd-lessons':
            $tag = 'h5';
            $class = 'fgr-lesson-title';
            break;
        }

        ?>
        <div class="switch-wrapper">
            <label class="switch">
                <input type="checkbox"
                       data-course_id="<?php echo intval( $course_id ); ?>"
                       data-group_id="<?php echo intval( $group_id ); ?>"
                       id="fgr_<?php echo intval( $target ); ?>"
                       <?php checked( $is_current_checked , true , true ); ?>
                >
                <span class="slider round"></span>
            </label>
        </div>
        <div class="suject-titles">
            <<?php echo esc_html( $tag ); ?> class="fgr-titles <?php echo sanitize_html_class( $class ); ?>">
                <?php echo esc_html( get_the_title( $target ) ); ?>
                <?php if( !empty( $target2 ) && 'sfwd-courses' == $post_type ) {

                    ?>
                    <span class="dashicons dashicons-insert <?php echo sanitize_html_class( $target3 ); ?>"
                    <?php echo esc_attr( $target2 ); ?>="<?php echo intval( $target ); ?>"
                    ></span>
                    <?php
                }
                ?>
            </<?php echo esc_html( $tag ); ?>>
        </div>
        <div class="fgr-normalize"></div>
        <?php
    }    

}