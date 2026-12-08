<?php
/*
 * Plugin Name: Google Maps Click'n Load for Divi (GDPR)
 * Description: Load the Divi Maps Module only when your visitors really wants to.
 * Tags: divi, google-maps, gdpr, dsgvo, datenschutz, privacy, compliance
 * Usage: No configuration needed, just activate it.
 * Version: 1.0.0
 * Author: 4ley
 * Author URI: https://github.com/4ley
 * Text Domain: gmaps-clickn-load-for-divi
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 */

defined( 'ABSPATH' ) or die( 'You shall not pass!' );

if ( ! class_exists( 'GMapsClicknLoadDivi_Core' ) ):

class GMapsClicknLoadDivi_Core {

  /**
	 * Plugin settings.
	 */
	public static $settings;

	/**
	 * Magic starts here.
	 *
	 * @param  string  $plugin_file File path
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init( $plugin_file ) {

		self::$settings = array(
			'plugin_file' => $plugin_file,

		);

    add_action( 'plugins_loaded', array( 'GMapsClicknLoadDivi_Core', 'on_plugins_loaded' ) );
		add_filter( 'script_loader_tag', array( 'GMapsClicknLoadDivi_Core', 'on_script_loader_tag' ), 999, 3 );
	}

	/**
	 * hook.
	 *
	 * @since 1.0.0
	 * @return void
	 */
  public static function on_plugins_loaded() {
    load_plugin_textdomain( 'gmaps-clickn-load-for-divi', false, basename( dirname( self::$settings['plugin_file'] ) ) . '/languages/' );
  }

	/**
	 * hook.
	 *
	 * @since 1.0.0
	 * @return string
	 */
  function on_script_loader_tag( $tag, $handle, $src ) {
    if ( 'google-maps-api' == $handle && ! isset( $_GET['et_fb'] ) && ! is_admin() ) {
      return '<script type="text/javascript">
      jQuery(document).ready(function($){window.et_pb_init_maps_deferred = function() { $(".et_pb_map_container").each(function() { window.et_pb_map_init($(this)) }); };
      $(".et_pb_map_container .et_pb_map").html(\'<div style="position:relative;width:100%;height:100%;text-align:center;background:linear-gradient(rgba(255,255,255,0.5),rgba(255,255,255,0.5)),url(' . plugins_url( 'map.svg', __FILE__ ) . ');"><div style="position:absolute;top:50%;margin-top:-30px;width:100%;"><h4 style="margin:0 0 15px;padding:0;text-decoration:underline;cursor:pointer;">' . __( 'Load Google Maps Now', 'gmaps-clickn-load-for-divi' ) . '</h4>' . __( 'The Google <a href="https://policies.google.com/privacy?hl=en">Privacy Policy</a> applies.', 'gmaps-clickn-load-for-divi' ) . '</div></div>\').find("h4").click(function() { $.getScript("' . str_replace( '#038;', '', esc_url_raw( $src ) ) . '&callback=et_pb_init_maps_deferred"); });
      });</script>';
    }
    return $tag;
  }
}

GMapsClicknLoadDivi_Core::init( __FILE__ );

endif;
