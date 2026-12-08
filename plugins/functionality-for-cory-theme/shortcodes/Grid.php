<?php

// Do not allow directly accessing this file.
if ( ! defined( 'ABSPATH' ) ) {
	die( 'Direct script access denied.' );
}

class cory_grid extends cory_main {

	function __construct() {
        self::add_new_shortcode( 'row', array( __CLASS__, 'row' ) );
        self::add_new_shortcode( 'col-1', array( __CLASS__, 'col1' ) );
        self::add_new_shortcode( 'col-2', array( __CLASS__, 'col2' ) );
        self::add_new_shortcode( 'col-3', array( __CLASS__, 'col3' ) );
        self::add_new_shortcode( 'col-4', array( __CLASS__, 'col4' ) );
        self::add_new_shortcode( 'col-5', array( __CLASS__, 'col5' ) );
        self::add_new_shortcode( 'col-6', array( __CLASS__, 'col6' ) );
        self::add_new_shortcode( 'col-7', array( __CLASS__, 'col7' ) );
        self::add_new_shortcode( 'col-8', array( __CLASS__, 'col8' ) );
        self::add_new_shortcode( 'col-9', array( __CLASS__, 'col9' ) );
        self::add_new_shortcode( 'col-10', array( __CLASS__, 'col10' ) );
        self::add_new_shortcode( 'col-11', array( __CLASS__, 'col11' ) );
        self::add_new_shortcode( 'col-12', array( __CLASS__, 'col12' ) );
	}

	public static function row( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="row' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col1( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-1' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col2( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-2' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col3( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-3' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col4( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-4' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col5( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-5' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col6( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-6' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col7( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-7' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col8( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-8' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col9( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-9' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col10( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-10' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col11( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-11' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

	public static function col12( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        if( !empty( $extra_class ) ) {
            $class[] = esc_attr( $extra_class );
        }

        $shortcode = do_shortcode( $content );
        if( substr( $shortcode, 0, 4 ) == '</p>' ) {
            $shortcode = substr( $shortcode, 4 );
        }
        if( substr( $shortcode, -3 ) == '<p>' )  {
            $shortcode = substr( $shortcode, 0, -4 );
        }

        return '<div class="column col-12' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '">' . $shortcode . '</div>';
    }

}

?>