<?php

// FastWP Framework - metabox

// Do not allow directly accessing this file.
if ( ! defined( 'ABSPATH' ) ) {
	die( 'Direct script access denied.' );
}

class cory_core_metabox {

    private static $zones = array();
    private static $fields = array();

    /* Load the plugin */

    public static function prepare_plugin() {
        if ( !defined( 'RWMB_VER' ) ) {
        	require_once CORY_PLUGIN_DIR . '/lib/meta-box/inc/loader.php';
        	$loader = new RWMB_Loader();
        	$loader->init();
        }
    }

    /* Manage metaboxes */

    public static function add_fields( $posts = array(), $zone = array(), $fields = array(), $fields_for_zone = '' ) {
        if( !empty( $fields ) )
        if( !empty( $zone ) && isset( $zone['id'] ) ) {
            self::$zones[$zone['id']]               = $zone;
            self::$zones[$zone['id']]['post_types'] = $posts;
            self::$fields[$zone['id']][]            = $fields;
        } else if( !empty( $fields_for_zone ) ) {
            self::$fields[$fields_for_zone][]       = $fields;
        }
    }

    public static function list_of_zones() {
        return self::$zones;
    }

    public static function build_all_fields( $fields = array() ) {
        $new_fields = array();
        foreach( $fields as $fields1 ) {
            $new_fields = array_merge( $new_fields, $fields1 );
        }
        return $new_fields;
    }

    public static function list_of_fields( $zone = '' ) {
        if( !empty( $zone ) ) {
            if( !empty( self::$fields[$zone] ) )
            return self::build_all_fields( self::$fields[$zone] );
        } else {
            if( !empty( self::$fields[$zone] ) )
            return self::build_all_fields( self::$fields );
        }
        return array();
    }

    public static function register_metaboxes( $reg_zones = array() ) {
        $zones = self::$zones;
        ksort($zones);
        if( !empty( $zones ) )
        foreach( $zones as $zone_id => $zone ) {
            if( !empty( self::$fields[$zone_id] ) ) {
                $zone['fields'] = self::build_all_fields( self::$fields[$zone_id] );
            }
            $reg_zones[] = $zone;
        }
        return $reg_zones;
    }

}

// Init filters & actions

add_filter( 'init', array( 'cory_core_metabox', 'prepare_plugin' ), 10 );
add_filter( 'rwmb_meta_boxes', array( 'cory_core_metabox', 'register_metaboxes' ) );