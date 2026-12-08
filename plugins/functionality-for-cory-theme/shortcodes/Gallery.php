<?php

// Do not allow directly accessing this file.
if ( ! defined( 'ABSPATH' ) ) {
	die( 'Direct script access denied.' );
}

class cory_gallery extends cory_main {

	function __construct() {
        self::add_new_shortcode( 'fastwp_cory_gallery', array( __CLASS__, 'shortcode' ) );
	}

	public static function shortcode( $atts = array(), $content = '' ) {

        extract( shortcode_atts( array(
            'attachments'   => array(),
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( empty( $attachments ) ) {
            return '';
        }

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        echo '<div class="project-images' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">';

        foreach( $attachments as $attachment ) {
            $large_image_url = wp_get_attachment_image_src( $attachment, 'full' );

            echo '<div class="row reveal">
            	<div class="column col-12">
            		<img src="' . $large_image_url[0] . '" alt="" />
            	</div>
            </div>';
        }

        echo '</div>';
    }

}

?>