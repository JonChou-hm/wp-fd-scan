<?php
/**
 * Plugin Name: Smooth Testimonials
 * Plugin URI: https://wordpress.org/plugins/smooth-testimonials/
 * Author: devmizan
 * Author URI: https://github.com/sinhamizan/
 * Version: 1.0.1
 * Description: This a smoonth testimonial plugin.
 * Requires at least: 5.2
 * Requires PHP:      7.2
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smooth-testimonials
 * Domain Path:     /languages
 */

  if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
  }

  // Constant Varibales
  define( 'STSM_DIR_PATH', plugin_dir_path( __FILE__ ) );
  define( 'STSM_DIR_URL', plugin_dir_url( __FILE__ ) );
  define( 'STSM_ASSETS_PATH', plugin_dir_path( __FILE__ ) . 'assets/' );
  define( 'STSM_INC_PATH', plugin_dir_path( __FILE__ ) . 'inc/' );
  define( 'STSM_ADMIN_PATH', plugin_dir_path( __FILE__ ) . 'admin/' );
  define( 'STSM_FRONTEND_PATH', plugin_dir_path( __FILE__ ) . 'frontend/' );
  define( 'STSM_BASENAME', plugin_basename( __FILE__ ) );


  // CPT
  include_once STSM_INC_PATH . 'cpt/cpt.php';

  // Metabox
  include_once STSM_INC_PATH . 'metabox/meta-box.php';

  // Shortcode
  include_once STSM_INC_PATH . 'shortcode/shortcode.php';
  
  // Load Admin CSS
  include_once STSM_INC_PATH . 'admin-scripts.php';

  // Load Frontend CSS
  include_once STSM_FRONTEND_PATH . 'inc/scripts.php';

  // Shortcode Template
  include_once STSM_FRONTEND_PATH . 'templates/template.php';



?>