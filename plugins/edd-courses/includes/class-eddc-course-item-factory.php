<?php

/**
 * Course Item Factory.
 */

class EDDC_Course_Item_Factory {
    
    /**
     * Get the course item
     *
     * @param WP_Post|integer $post
     * @return void
     */
    public static function get_item( $post ) {
        $post_type = get_post_type( $post );

        $class = self::get_item_class( $post_type );
        return new $class( $post );
    }

    /**
     * Get the Item class to be used.
     *
     * @param [type] $post_type
     * @return void
     */
    public static function get_item_class( $post_type = '' ) {
        $classname = 'EDDC_' . ucfirst( $post_type );
        if ( ! $post_type || ! class_exists( $classname ) ) {
            $classname = 'EDDC_Course_Item';
        }

        return apply_filters( 'eddc_course_item_class', $classname, $post_type );
    }
}