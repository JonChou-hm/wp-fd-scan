<?php
/**
 * Plugin Name: Five Awesome
 * Plugin URI: http://github.com/bomb/fontawesome-five
 * Description: Add Font Awesome 5 to WordPress
 * Version: 1.0
 * Author: Chris McCoy
 * Author URI: http://github.com/chrismccoy

 * @copyright 2018
 * @author Chris McCoy
 * @license http://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @package Font_Awesome_Five
 */

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Initiate Font Awesome Five Class on plugins_loaded
 *
 * @since 1.0
 */

if ( !function_exists( 'fontawesome_five' ) ) {

	function fontawesome_five() {
		$fontawesome_five = new Font_Awesome_Five();
	}

	add_action( 'plugins_loaded', 'fontawesome_five' );
}

/**
 * Font Awesome Five Class for scripts, defer, and shortcode
 *
 * @since 1.0
 */

if( !class_exists( 'Font_Awesome_Five' ) ) {

	class Font_Awesome_Five {

		/**
 		* Hooks for styles, defer, and shortcode
 		*
 		* @since 1.0
 		*/

		function __construct() {
        		add_action( 'wp_enqueue_scripts', array( $this, 'wp_enqueue_scripts' ) );
        		add_filter( 'script_loader_tag', array( $this, 'script_loader_tag'), 10, 2 );
        		add_shortcode('fa', array( $this, 'fa' ));
		}

		/**
		 * enqueue font awesome, and v4 shim for fallback
		 *
		 * @since 1.0
		 */

		function wp_enqueue_scripts() {
            		wp_register_script( 'font-awesome-five', 'https://use.fontawesome.com/releases/v5.0.6/js/all.js', array(), '5.0.6', 'all' );
            		wp_enqueue_script( 'font-awesome-v4-shim', 'https://use.fontawesome.com/releases/v5.0.6/js/v4-shims.js', array( 'font-awesome-five' ), '5.0.6', true );
			//wp_enqueue_style('font-awesome-five', 'https://use.fontawesome.com/releases/v5.0.6/css/all.css', array(), '5.0.6', 'all');
        	}

		/**
		 * add defer for fontawesome javascripts
		 *
		 * @since 1.0
		 */

    		function script_loader_tag( $tag, $handle ) {
      			$scripts_to_defer = array( 'font-awesome-five', 'font-awesome-v4-shim' );

      			foreach ( $scripts_to_defer as $defer_script ) {
        			if ( $defer_script === $handle ) {
          				return str_replace( ' src', ' defer src', $tag );
        			}
      			}
      			return $tag;
    		}

        	/**
         	* font awesome shortcode
         	*
         	* @since 1.0
         	*/

    		function fa($atts, $content = null) {
      			$atts = shortcode_atts( array(
          			"type" => '',
          			"size" => false,
          			"pull" => false,
          			"border" => false,
          			"spin" => false,
          			"list_item" => false,
          			"fixed_width" => false,
          			"rotate" => false,
          			"flip" => false,
          			"stack_size" => false,
          			"inverse" => false,
          			"xclass" => false
    			), $atts );

      			$class  = 'fab';
      			$class .= ( $atts['type'] )         ? ' fa-' . $atts['type'] : '';
      			$class .= ( $atts['size'] )         ? ' fa-' . $atts['size'] : '';
      			$class .= ( $atts['pull'] )         ? ' pull-' . $atts['pull'] : '';
      			$class .= ( $atts['border'] )       ? ' fa-border' : '';
      			$class .= ( $atts['spin'] )         ? ' fa-spin' : '';
      			$class .= ( $atts['list_item'] )    ? ' fa-li' : '';
      			$class .= ( $atts['fixed_width'] )  ? ' fa-fw' : '';
      			$class .= ( $atts['rotate'] )       ? ' fa-rotate-' . $atts['rotate'] : '';
      			$class .= ( $atts['flip'] )         ? ' fa-flip-' . $atts['flip'] : '';
      			$class .= ( $atts['stack_size'] )   ? ' fa-stack-' . $atts['stack_size'] : '';
      			$class .= ( $atts['inverse'] )      ? ' fa-inverse' : '';
      			$class .= ( $atts['xclass'] )   ? ' ' . $atts['xclass'] : '';

      			return sprintf(
        			'<i class="%s"></i>',
        			esc_attr( $class )
      			);
    		}
	}
}
